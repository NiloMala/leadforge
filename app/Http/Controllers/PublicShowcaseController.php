<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Product;
use App\Models\Showcase;
use App\Models\Site;
use App\Support\DigitalDiagnosis;
use App\Models\Workspace;
use App\Sales\ShowcaseContent;
use App\Services\OutreachService;
use App\Services\ShowcaseService;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Pagina publica da apresentacao. Sem login e sem cookies: o acesso e o token do link. */
class PublicShowcaseController extends Controller
{
    public function __construct(private readonly ShowcaseService $service, private readonly CurrentWorkspace $current, private readonly OutreachService $outreach)
    {
    }

    public function show(Request $request, string $token): Response
    {
        [$showcase, $workspace] = $this->resolve($token);

        $data = $this->current->run($workspace, function () use ($showcase, $workspace, $request) {
            $company = Company::query()->find($showcase->company_id);
            $product = Product::query()->with('prices')->find($showcase->product_id);
            abort_if($company === null || $product === null, 404);
            $first = $showcase->first_viewed_at === null;
            $viewId = $this->isBot($request) ? null : $this->service->recordView($showcase, $request);
            if ($viewId !== null && $first) {
                // Primeira abertura por uma pessoa: vira tarefa "quente" para quem ainda nao respondeu. Nunca derruba a pagina.
                try {
                    $this->outreach->onShowcaseOpened($showcase);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $partner = $product->partner;

            return [
                'showcase' => $showcase,
                'company' => $company,
                'product' => $product,
                'content' => ShowcaseContent::for($product),
                'seller' => $workspace->name,
                'setup' => $product->priceCents('setup'),
                'monthly' => $product->priceCents('recurring'),
                'trial' => $product->slug === 'hub',
                'hasWhatsapp' => $this->whatsappDigits($showcase->sender_phone) !== null,
                'hasDemo' => (bool) ($partner['demo_url'] ?? null),
                'videoUrl' => $partner['video_url'] ?? null,
                'hasTrial' => (bool) ($partner['referral_url'] ?? null),
                'viewId' => $viewId,
                'diagnosis' => DigitalDiagnosis::findings($company),
                'siteDraft' => $this->siteDraft($company),
            ];
        });

        $nonce = base64_encode(random_bytes(12));
        $html = view('showcase', $data + ['nonce' => $nonce, 'token' => $token])->render();

        return response($html)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; script-src 'nonce-{$nonce}'; img-src 'self' data:; media-src 'self' https:; connect-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'",
        ]);
    }

    /** Link do site-rascunho da empresa (publicado, ou a previa com token), quando a fabrica de sites ja gerou um. */
    private function siteDraft(Company $company): ?string
    {
        $site = Site::query()->where('company_id', $company->id)->whereNotIn('status', ['removed'])->latest('id')->first();

        return $site ? ($site->status === 'published' ? $site->url : $site->preview_url) : null;
    }

    /** Batimento de tempo/rolagem. Responde 204 sempre (nao revela se o token existe). */
    public function ping(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'v' => ['required', 'string', 'size:24'],
            'seconds' => ['required', 'integer', 'min:0', 'max:14400'],
            'scroll' => ['nullable', 'integer', 'min:0', 'max:100'],
            'video' => ['nullable', 'integer', 'min:0', 'max:3600'],
        ]);
        $showcase = Showcase::withoutGlobalScopes()->where('token', $token)->first();
        $workspace = $showcase ? Workspace::query()->find($showcase->workspace_id) : null;
        if ($showcase && $workspace && $workspace->status === 'active') {
            $this->current->run($workspace, fn () => $this->service->ping(Showcase::query()->findOrFail($showcase->id), $data['v'], (int) $data['seconds'], (int) ($data['scroll'] ?? 0), false, (int) ($data['video'] ?? 0)));
        }

        return response()->json(null, 204);
    }

    /** Botoes da pagina: registra o clique e redireciona para um destino calculado no servidor (nunca da URL). */
    public function go(Request $request, string $token, string $to)
    {
        [$showcase, $workspace] = $this->resolve($token);

        $target = $this->current->run($workspace, function () use ($showcase, $to, $request) {
            $product = Product::query()->find($showcase->product_id);
            $company = Company::query()->find($showcase->company_id);
            $partner = $product?->partner;
            if (! $this->isBot($request)) {
                $this->service->registerClick($showcase);
            }

            return match ($to) {
                'whatsapp' => ($d = $this->whatsappDigits($showcase->sender_phone))
                    ? 'https://wa.me/'.$d.'?text='.rawurlencode("Olá! Vi a apresentação do {$product?->name} e quero saber mais (".($company?->name).').')
                    : null,
                'trial' => $partner['referral_url'] ?? null,
                'demo' => $partner['demo_url'] ?? null,
                default => null,
            };
        });
        abort_if($target === null, 404);

        return redirect()->away($target)->withHeaders(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** @return array{0:Showcase,1:Workspace} */
    private function resolve(string $token): array
    {
        $showcase = Showcase::withoutGlobalScopes()->where('token', $token)->first();
        $workspace = $showcase ? Workspace::query()->find($showcase->workspace_id) : null;
        abort_if($showcase === null || $workspace === null || $workspace->status !== 'active', 404);

        return [$showcase, $workspace];
    }

    private function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent === '' || preg_match(config('leadforge.sites.bot_user_agents'), $agent) === 1;
    }

    private function whatsappDigits(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) <= 11) {
            $digits = '55'.$digits;
        }

        return preg_match('/^55\d{10,11}$/', $digits) ? $digits : null;
    }
}
