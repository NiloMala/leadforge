<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PartnerProduct;
use App\Models\ReferralCode;
use App\Models\ReferralConversion;
use App\Models\Workspace;
use App\Services\AuditLogger;
use App\Support\Segments;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Programa de parceiros, lado da plataforma (somente superadmin): catalogo de SaaS parceiros e extrato de
 * comissoes. Comissao so sobre pagamento LIQUIDADO de venda de produto (nunca por recrutar representantes).
 */
class AdminPartnerController extends Controller
{
    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    public function products()
    {
        return JsonResource::collection(PartnerProduct::query()->orderBy('name')->get());
    }

    public function storeProduct(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $this->validateProduct($request);
        $slug = Str::slug($data['slug'] ?? $data['name']);
        if (PartnerProduct::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => 'Ja existe um produto parceiro com este identificador.']);
        }

        $product = PartnerProduct::create(array_merge($data, ['slug' => $slug]));
        $audit->record('admin.partner_product.created', $product, ['name' => $product->name], $request->user()->id);
        app(\App\Services\PartnerCatalog::class)->syncAll();

        return response()->json($product, 201);
    }

    public function updateProduct(Request $request, int $product, AuditLogger $audit): JsonResponse
    {
        $model = PartnerProduct::query()->findOrFail($product);
        $data = $this->validateProduct($request, true);
        unset($data['slug']);
        $model->fill($data)->save();
        $audit->record('admin.partner_product.updated', $model, ['fields' => array_keys($data)], $request->user()->id);
        app(\App\Services\PartnerCatalog::class)->syncAll();

        return response()->json($model->fresh());
    }

    public function conversions(Request $request)
    {
        $request->validate([
            'status' => ['nullable', Rule::in(ReferralConversion::STATUSES)],
            'workspace_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = ReferralConversion::withoutGlobalScopes()->with('product:id,name,slug')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('workspace_id'), fn ($q, $id) => $q->where('workspace_id', (int) $id))
            ->orderByDesc('id')
            ->paginate(max(1, min((int) $request->query('per_page', 25), 100)));

        $names = Workspace::query()->whereIn('id', $page->getCollection()->pluck('workspace_id'))->pluck('name', 'id');
        $page->getCollection()->transform(function (ReferralConversion $c) use ($names) {
            $c->makeVisible('workspace_id');
            $c->setAttribute('workspace_name', $names[$c->workspace_id] ?? null);

            return $c;
        });

        return JsonResource::collection($page);
    }

    public function storeConversion(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'referral_code' => ['required', 'string', 'max:16'],
            'partner_product_id' => ['required', 'integer'],
            'customer_name' => ['required', 'string', 'max:160'],
            'external_ref' => ['nullable', 'string', 'max:120'],
            'payment_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $code = ReferralCode::withoutGlobalScopes()->where('code', Str::upper(trim($data['referral_code'])))->first();
        if (! $code) {
            throw ValidationException::withMessages(['referral_code' => 'Codigo de indicacao nao encontrado.']);
        }
        $product = PartnerProduct::query()->find($data['partner_product_id']);
        if (! $product) {
            throw ValidationException::withMessages(['partner_product_id' => 'Produto parceiro nao encontrado.']);
        }

        // Idempotencia: o mesmo pagamento (produto + referencia externa) nunca gera duas comissoes.
        if (! empty($data['external_ref'])) {
            $existing = ReferralConversion::withoutGlobalScopes()
                ->where('partner_product_id', $product->id)->where('external_ref', $data['external_ref'])->first();
            if ($existing) {
                return response()->json($existing, 200);
            }
        }

        $workspace = Workspace::query()->findOrFail($code->workspace_id);
        $actor = $request->user();

        $conversion = $this->current->run($workspace, function () use ($data, $product, $audit, $actor) {
            $conversion = ReferralConversion::create([
                'partner_product_id' => $product->id,
                'customer_name' => $data['customer_name'],
                'external_ref' => $data['external_ref'] ?? null,
                'payment_cents' => $data['payment_cents'],
                'commission_percent' => $product->commission_percent,
                'commission_cents' => (int) round($data['payment_cents'] * $product->commission_percent / 100),
                'paid_on' => $data['paid_on'],
            ]);
            $conversion->forceFill(['created_by' => $actor->id])->save();
            $audit->record('admin.referral.registered', $conversion, [
                'product' => $product->slug, 'commission_cents' => $conversion->commission_cents,
            ], $actor->id);

            return $conversion;
        });

        return response()->json($conversion->fresh(), 201);
    }

    /** approve (pendente -> aprovada) | pay (aprovada -> paga) | reverse (qualquer -> estornada, com motivo). */
    public function transition(Request $request, int $conversion, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'pay', 'reverse'])],
            'reason' => ['required_if:action,reverse', 'nullable', 'string', 'min:3', 'max:200'],
        ]);

        $item = ReferralConversion::withoutGlobalScopes()->findOrFail($conversion);
        $allowed = ['approve' => ['pending'], 'pay' => ['approved'], 'reverse' => ['pending', 'approved', 'paid']];
        if (! in_array($item->status, $allowed[$data['action']], true)) {
            throw ValidationException::withMessages(['action' => 'Transicao invalida para o status atual ('.$item->status.').']);
        }

        $workspace = Workspace::query()->findOrFail($item->workspace_id);
        $actor = $request->user();

        $this->current->run($workspace, function () use ($item, $data, $audit, $actor) {
            $changes = match ($data['action']) {
                'approve' => ['status' => 'approved', 'approved_at' => now()],
                'pay' => ['status' => 'paid', 'payout_at' => now()],
                'reverse' => ['status' => 'reversed', 'reversed_at' => now(), 'reversal_reason' => $data['reason']],
            };
            $item->forceFill($changes)->save();
            $audit->record('admin.referral.'.$data['action'], $item, ['commission_cents' => $item->commission_cents], $actor->id);
        });

        return response()->json($item->fresh());
    }

    /** @return array<string,mixed> */
    private function validateProduct(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'segments' => ['nullable', 'array', 'max:20'],
            'segments.*' => ['string', Rule::in(Segments::keys())],
            'landing_url' => [$required, 'url:https', 'max:255'],
            'demo_url' => ['nullable', 'url:https', 'max:255'],
            // Video de demonstracao: https ou arquivo deste sistema (/media/videos/arquivo.mp4).
            'video_url' => ['nullable', 'string', 'max:255', 'regex:~^(https://\S+|/media/videos/[A-Za-z0-9._-]+\.(mp4|webm))$~'],
            'price_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'commission_percent' => [$required, 'numeric', 'min:0', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }
}
