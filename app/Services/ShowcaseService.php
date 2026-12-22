<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Product;
use App\Models\Showcase;
use App\Models\ShowcaseView;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Apresentacao rastreavel: cria o link e mede abertura, tempo na pagina, rolagem e clique no botao. */
final class ShowcaseService
{
    private const DEDUPE_MINUTES = 30;
    private const MAX_SECONDS = 4 * 3600;

    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    /** Uma apresentacao por empresa + produto: pedir de novo devolve o mesmo link. */
    public function create(Company $company, Product $product, ?string $senderPhone = null, ?string $intro = null, string $introSource = 'template'): Showcase
    {
        $showcase = Showcase::query()->where('company_id', $company->id)->where('product_id', $product->id)->first();
        if ($showcase === null) {
            $showcase = Showcase::create([
                'company_id' => $company->id,
                'product_id' => $product->id,
                'created_by' => $this->current->userId(),
                'token' => Str::random(32),
                'title' => "{$product->name} para {$company->name}",
            ]);
        }
        $showcase->fill(array_filter([
            'sender_phone' => $senderPhone,
            'intro' => $intro,
            'intro_source' => $intro !== null ? $introSource : null,
        ], fn ($v) => $v !== null))->save();

        return $showcase;
    }

    /** Registra a abertura (mesmo visitante na janela de 30 min reaproveita a linha) e devolve o id publico da visita. */
    public function recordView(Showcase $showcase, Request $request): string
    {
        $hash = hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), (string) config('app.key'));
        $since = now()->subMinutes(self::DEDUPE_MINUTES);

        $existing = ShowcaseView::query()->where('showcase_id', $showcase->id)->where('viewer_hash', $hash)->where('last_seen_at', '>=', $since)->latest('id')->first();
        if ($existing) {
            return $existing->public_id;
        }

        return DB::transaction(function () use ($showcase, $request, $hash) {
            $view = ShowcaseView::create([
                'showcase_id' => $showcase->id,
                'public_id' => Str::random(24),
                'viewer_hash' => $hash,
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 160),
                'referrer' => mb_substr((string) $request->headers->get('referer'), 0, 190) ?: null,
                'started_at' => now(),
                'last_seen_at' => now(),
            ]);
            Showcase::query()->whereKey($showcase->id)->update([
                'views_count' => DB::raw('views_count + 1'),
                'first_viewed_at' => $showcase->first_viewed_at ?? now(),
                'last_viewed_at' => now(),
            ]);

            return $view->public_id;
        });
    }

    /** Batimento da pagina: tempo e rolagem sao absolutos e so crescem; o tempo nunca passa do relogio real. */
    public function ping(Showcase $showcase, string $publicId, int $seconds, int $scroll, bool $cta, int $videoSeconds = 0): void
    {
        $view = ShowcaseView::query()->where('showcase_id', $showcase->id)->where('public_id', $publicId)->first();
        if ($view === null) {
            return;
        }
        $ceiling = min(self::MAX_SECONDS, max(0, abs((int) $view->started_at->diffInSeconds(now())) + 5));
        $seconds = max($view->seconds, min(max(0, $seconds), $ceiling));
        $scroll = max($view->max_scroll, min(100, max(0, $scroll)));
        $delta = $seconds - $view->seconds;
        // Video: segundos assistidos (maior ponto alcancado), limitados ao tempo real na pagina.
        $videoSeconds = max($view->video_seconds, min(max(0, $videoSeconds), $seconds + 5));
        $firstPlay = $view->video_seconds === 0 && $videoSeconds > 0;

        DB::transaction(function () use ($view, $showcase, $seconds, $scroll, $cta, $delta, $videoSeconds, $firstPlay) {
            $view->forceFill(['seconds' => $seconds, 'max_scroll' => $scroll, 'video_seconds' => $videoSeconds, 'last_seen_at' => now(), 'cta_clicked' => $view->cta_clicked || $cta])->save();
            Showcase::query()->whereKey($showcase->id)->update([
                'total_seconds' => DB::raw('total_seconds + '.max(0, $delta)),
                'max_scroll' => max((int) $showcase->max_scroll, $scroll),
                'video_seconds' => max((int) $showcase->video_seconds, $videoSeconds),
                'video_plays' => DB::raw('video_plays + '.($firstPlay ? 1 : 0)),
                'last_viewed_at' => now(),
            ]);
        });
    }

    public function registerClick(Showcase $showcase): void
    {
        $view = ShowcaseView::query()->where('showcase_id', $showcase->id)->latest('id')->first();
        $view?->forceFill(['cta_clicked' => true, 'last_seen_at' => now()])->save();
        Showcase::query()->whereKey($showcase->id)->update(['cta_clicks' => DB::raw('cta_clicks + 1'), 'last_viewed_at' => now()]);
    }
}
