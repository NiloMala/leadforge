<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Product;
use App\Services\AuditLogger;
use App\Support\Permissions;
use App\Support\Segments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends ApiController
{
    private const KINDS = ['site', 'system', 'automation', 'service'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeAbility(Permissions::CATALOG_VIEW);

        $query = Product::query()->with('prices')->orderBy('name')
            ->when($request->query('q'), fn ($q, $term) => $q->where('name', 'like', '%'.$term.'%'))
            ->when($request->query('kind'), fn ($q, $kind) => $q->where('kind', $kind))
            ->when($request->query('segment'), fn ($q, $segment) => $q->whereJsonContains('segments', $segment))
            ->when($request->has('available'), fn ($q) => $q->where('available', $request->boolean('available')));

        return $this->page($query->paginate($this->perPage($request)));
    }

    /** Traz os SaaS parceiros para o catalogo deste workspace (cria os que faltam e atualiza os ja trazidos). */
    public function syncPartners(\App\Services\PartnerCatalog $catalog, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::CATALOG_MANAGE);
        $result = $catalog->sync();
        $audit->record('catalog.partner_synced', null, $result);

        return response()->json($result);
    }

    public function show(int $product): JsonResponse
    {
        $this->authorizeAbility(Permissions::CATALOG_VIEW);

        return response()->json(Product::query()->with('prices')->findOrFail($product));
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::CATALOG_MANAGE);
        $request->merge(['slug' => $request->input('slug') ?: Str::slug((string) $request->input('name'))]);
        $data = $request->validate($this->rules(null));

        $product = DB::transaction(function () use ($data, $audit) {
            $product = Product::create(collect($data)->only([
                'name', 'slug', 'kind', 'description', 'segments', 'supplier', 'sla', 'available', 'direct_cost_cents',
            ])->all());
            $this->syncPrices($product, $data);
            $audit->record('product.created', $product, ['name' => $product->name]);

            return $product;
        });

        return response()->json($product->load('prices'), 201);
    }

    public function update(Request $request, int $product, AuditLogger $audit): JsonResponse
    {
        $this->authorizeAbility(Permissions::CATALOG_MANAGE);
        $model = Product::query()->findOrFail($product);
        $data = $request->validate($this->rules($model));

        DB::transaction(function () use ($model, $data, $audit) {
            $model->fill(collect($data)->only([
                'name', 'slug', 'kind', 'description', 'segments', 'supplier', 'sla', 'available', 'direct_cost_cents',
            ])->all())->save();
            $this->syncPrices($model, $data);
            $audit->record('product.updated', $model, ['fields' => array_keys($data)]);
        });

        return response()->json($model->fresh('prices'));
    }

    /** @return array<string,mixed> */
    private function rules(?Product $product): array
    {
        $required = $product ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:120'],
            'slug' => [$product ? 'sometimes' : 'nullable', 'string', 'max:140', 'regex:/^[a-z0-9-]+$/',
                Rule::unique('products', 'slug')->where('workspace_id', $this->workspaceId())->ignore($product?->id)],
            'kind' => [$required, Rule::in(self::KINDS)],
            'description' => ['nullable', 'string', 'max:2000'],
            'segments' => ['nullable', 'array'],
            'segments.*' => [Rule::in(Segments::keys())],
            'supplier' => ['nullable', 'string', 'max:120'],
            'sla' => ['nullable', 'string', 'max:120'],
            'available' => ['sometimes', 'boolean'],
            'direct_cost_cents' => ['nullable', 'integer', 'min:0'],
            'setup_price_cents' => ['nullable', 'integer', 'min:0'],
            'monthly_price_cents' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @param array<string,mixed> $data */
    private function syncPrices(Product $product, array $data): void
    {
        foreach (['setup_price_cents' => 'setup', 'monthly_price_cents' => 'recurring'] as $field => $kind) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            if ($data[$field] === null) {
                $product->prices()->where('kind', $kind)->delete();
            } else {
                $product->prices()->updateOrCreate(['kind' => $kind], ['amount_cents' => $data[$field], 'currency' => 'BRL']);
            }
        }
    }
}
