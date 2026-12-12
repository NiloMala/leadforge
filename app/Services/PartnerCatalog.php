<?php

namespace App\Services;

use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\Workspace;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Leva os SaaS parceiros (dado da plataforma) para o CATALOGO de cada workspace como produtos do tipo "system",
 * para que o motor de recomendacao, o score e as propostas os tratem como qualquer solucao ofertavel.
 * Idempotente (chave: workspace + partner_product_id). Nunca reativa um produto que o usuario desligou.
 */
final class PartnerCatalog
{
    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    /**
     * Sincroniza o workspace do contexto atual.
     *
     * @return array{created:int,updated:int}
     */
    public function sync(): array
    {
        $created = 0;
        $updated = 0;

        foreach (PartnerProduct::query()->orderBy('id')->get() as $partner) {
            DB::transaction(function () use ($partner, &$created, &$updated) {
                $product = Product::query()->where('partner_product_id', $partner->id)->first();
                $description = trim(collect([$partner->tagline, $partner->description])->filter()->implode(' — '));

                if ($product === null) {
                    if (! $partner->active) {
                        return;
                    }
                    $product = Product::create([
                        'name' => $partner->name,
                        'slug' => $this->uniqueSlug($partner->slug),
                        'kind' => 'system',
                        'description' => $description ?: null,
                        'segments' => $partner->segments ?? [],
                        'supplier' => 'SaaS parceiro',
                        'available' => true,
                        'partner_product_id' => $partner->id,
                    ]);
                    $created++;
                } else {
                    $product->fill([
                        'name' => $partner->name,
                        'description' => $description ?: null,
                        'segments' => $partner->segments ?? [],
                    ]);
                    if (! $partner->active) {
                        $product->available = false; // parceiro desativado sai da oferta; reativar e decisao do usuario
                    }
                    if ($product->isDirty()) {
                        $product->save();
                        $updated++;
                    }
                }

                if ($partner->price_cents !== null) {
                    $product->prices()->updateOrCreate(['kind' => 'recurring'], ['amount_cents' => $partner->price_cents, 'currency' => 'BRL']);
                }
            });
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /** Sincroniza todos os workspaces (apos o superadmin criar/alterar um SaaS parceiro). */
    public function syncAll(): void
    {
        Workspace::query()->get()->each(fn (Workspace $workspace) => $this->current->run($workspace, fn () => $this->sync()));
    }

    private function uniqueSlug(string $base): string
    {
        $slug = Str::slug($base);
        if (! Product::query()->where('slug', $slug)->exists()) {
            return $slug;
        }

        return Str::slug($base.'-saas');
    }
}
