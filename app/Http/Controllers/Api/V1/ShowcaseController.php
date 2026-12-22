<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Company;
use App\Models\Product;
use App\Models\Showcase;
use App\Models\ShowcaseView;
use App\Models\Workspace;
use App\Services\AiMessageService;
use App\Services\QuickProposalService;
use App\Services\ShowcaseService;
use App\Support\ApproachMessage;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Apresentacoes rastreaveis, engajamento ("quem abriu e por quanto tempo") e mensagens com IA. */
class ShowcaseController extends ApiController
{
    public function __construct(private readonly ShowcaseService $service, private readonly AiMessageService $ai)
    {
    }

    /** Cria (ou reaproveita) a apresentacao da empresa + produto e devolve link e mensagem prontos. */
    public function store(Request $request, int $company, QuickProposalService $quick): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $data = $request->validate([
            'product_id' => ['nullable', 'integer', $this->scopedExists('products')],
            'sender_phone' => ['nullable', 'string', 'max:20'],
            'ai' => ['sometimes', 'boolean'],
            // Envio do video: so com a confirmacao de que o cliente autorizou receber.
            'video' => ['sometimes', 'boolean'],
            'authorized' => ['sometimes', 'boolean'],
        ]);
        $model = Company::query()->findOrFail($company);
        if ($model->do_not_contact) {
            throw ValidationException::withMessages(['company_id' => 'Esta empresa pediu para nao ser contatada.']);
        }
        $product = $this->product($data['product_id'] ?? null, $model, $quick);
        $wantsVideo = ! empty($data['video']);
        if ($wantsVideo) {
            if (empty($product->partner['video_url'])) {
                throw ValidationException::withMessages(['video' => 'Este produto ainda nao tem video de demonstracao cadastrado.']);
            }
            if (empty($data['authorized'])) {
                throw ValidationException::withMessages(['authorized' => 'Confirme que o cliente autorizou receber o video antes de enviar.']);
            }
        }
        $sender = Workspace::query()->find($this->workspaceId())?->name;

        $intro = null;
        $source = 'template';
        $note = null;
        if (! empty($data['ai'])) {
            $r = $this->ai->compose($model, $product, 'intro', null, $sender);
            if ($r['source'] === 'ai') {
                $intro = $r['message'];
                $source = 'ai';
            }
            $note = $r['note'];
        }

        $showcase = $this->service->create($model, $product, $data['sender_phone'] ?? null, $intro, $source);
        if ($wantsVideo) {
            $showcase->forceFill(['video_authorized_at' => now()])->save();
            app(\App\Services\AuditLogger::class)->record('showcase.video_authorized', $showcase, ['company_id' => $model->id, 'product' => $product->name]);
        }
        $message = $wantsVideo
            ? ApproachMessage::video($model, $product, $showcase->url(), $sender)
            : ApproachMessage::showcase($model, $product, $showcase->url(), $sender);

        return response()->json([
            'id' => $showcase->id,
            'url' => $showcase->url(),
            'title' => $showcase->title,
            'intro' => $showcase->intro,
            'intro_source' => $showcase->intro_source,
            'product' => ['id' => $product->id, 'name' => $product->name, 'has_video' => ! empty($product->partner['video_url'])],
            'message' => $message,
            'whatsapp_url' => ApproachMessage::whatsappUrl($model->phone, $message),
            'note' => $note,
        ], 201);
    }

    /** Mensagem personalizada com IA (ou modelo fixo quando a IA nao esta disponivel). */
    public function aiMessage(Request $request, int $company, QuickProposalService $quick): JsonResponse
    {
        $this->authorizeAbility(Permissions::CRM_MANAGE);
        $data = $request->validate([
            'product_id' => ['nullable', 'integer', $this->scopedExists('products')],
            'goal' => ['required', Rule::in(AiMessageService::GOALS)],
            'link' => ['nullable', 'string', 'max:300'],
        ]);
        $model = Company::query()->findOrFail($company);
        if ($model->do_not_contact) {
            throw ValidationException::withMessages(['company_id' => 'Esta empresa pediu para nao ser contatada.']);
        }
        $link = $data['link'] ?? null;
        if ($link !== null) {
            $base = config('leadforge.sites.scheme', 'https').'://'.config('leadforge.sites.app_host').'/';
            if (! str_starts_with($link, $base)) {
                throw ValidationException::withMessages(['link' => 'O link deve ser uma apresentacao ou proposta deste sistema.']);
            }
        }
        $product = $this->product($data['product_id'] ?? null, $model, $quick);
        $sender = Workspace::query()->find($this->workspaceId())?->name;

        $result = $this->ai->compose($model, $product, $data['goal'], $link, $sender);

        return response()->json($result + [
            'ai_available' => $this->ai->available(),
            'whatsapp_url' => ApproachMessage::whatsappUrl($model->phone, $result['message']),
        ]);
    }

    /** Engajamento de uma empresa: aberturas, tempo, rolagem e cliques, por apresentacao. */
    public function engagement(int $company): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);
        Company::query()->findOrFail($company);

        $items = Showcase::query()->where('company_id', $company)->with('product:id,name,slug')->orderByDesc('last_viewed_at')->get()
            ->map(fn (Showcase $s) => $this->summary($s) + [
                'views' => ShowcaseView::query()->where('showcase_id', $s->id)->orderByDesc('id')->limit(10)
                    ->get(['started_at', 'seconds', 'max_scroll', 'cta_clicked'])->toArray(),
            ]);

        return response()->json(['data' => $items]);
    }

    /** Quem abriu: apresentacoes com atividade, mais recentes primeiro, com sugestao de follow-up. */
    public function hot(Request $request): JsonResponse
    {
        $this->authorizeAbility(Permissions::COMPANIES_VIEW);
        $sender = Workspace::query()->find($this->workspaceId())?->name;

        $items = Showcase::query()->whereNotNull('last_viewed_at')->with(['product:id,name,slug', 'company:id,name,city,phone,do_not_contact'])
            ->orderByDesc('last_viewed_at')->limit(50)->get()
            ->map(function (Showcase $s) use ($sender) {
                $follow = ApproachMessage::afterViewed($s->company, $s->product, $sender);

                return $this->summary($s) + [
                    'company' => ['id' => $s->company->id, 'name' => $s->company->name, 'city' => $s->company->city],
                    'followup_message' => $follow,
                    'followup_whatsapp_url' => $s->company->do_not_contact ? null : ApproachMessage::whatsappUrl($s->company->phone, $follow),
                ];
            });
        if ($request->boolean('only_hot')) {
            $items = $items->where('hot', true)->values();
        }

        return response()->json(['data' => $items]);
    }

    /** @return array<string,mixed> */
    private function summary(Showcase $s): array
    {
        return [
            'showcase_id' => $s->id,
            'company_id' => $s->company_id,
            'product' => ['id' => $s->product->id, 'name' => $s->product->name],
            'url' => $s->url(),
            'views_count' => $s->views_count,
            'total_seconds' => $s->total_seconds,
            'max_scroll' => $s->max_scroll,
            'cta_clicks' => $s->cta_clicks,
            'video_authorized_at' => $s->video_authorized_at?->toIso8601String(),
            'video_plays' => $s->video_plays,
            'video_seconds' => $s->video_seconds,
            'first_viewed_at' => $s->first_viewed_at?->toIso8601String(),
            'last_viewed_at' => $s->last_viewed_at?->toIso8601String(),
            'hot' => $s->isHot(),
        ];
    }

    private function product(?int $id, Company $company, QuickProposalService $quick): Product
    {
        $product = $id ? Product::query()->where('available', true)->find($id) : $quick->topProduct($company);
        if ($product === null) {
            throw ValidationException::withMessages(['product_id' => 'Nenhum produto disponivel para esta empresa. Defina o segmento ou escolha um produto do catalogo.']);
        }

        return $product;
    }

    private function scopedExists(string $table): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists($table, 'id')->where('workspace_id', $this->workspaceId());
    }
}
