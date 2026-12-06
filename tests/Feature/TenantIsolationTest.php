<?php

namespace Tests\Feature;

use App\Exceptions\CrossTenantWriteException;
use App\Exceptions\MissingWorkspaceContext;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    public function test_non_member_gets_404_for_another_workspace(): void
    {
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b] = $this->makeWorkspace('Beta');
        Sanctum::actingAs($ownerA);

        $this->getJson($this->url($a, 'dashboard'))->assertOk();
        $this->getJson($this->url($b, 'dashboard'))->assertNotFound();
        $this->getJson($this->url($b, 'catalog/products'))->assertNotFound();
        $this->getJson($this->url($b, 'audit-logs'))->assertNotFound();
    }

    public function test_listings_only_return_current_workspace_records(): void
    {
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b] = $this->makeWorkspace('Beta');
        $this->makeProduct($a, 'Produto A');
        $this->makeProduct($b, 'Produto B');
        $this->makeCompany($a, ['name' => 'Empresa A']);
        $this->makeCompany($b, ['name' => 'Empresa B']);
        Sanctum::actingAs($ownerA);

        $products = $this->getJson($this->url($a, 'catalog/products'))->assertOk()->json('data');
        $companies = $this->getJson($this->url($a, 'companies'))->assertOk()->json('data');

        $this->assertSame(['Produto A'], array_column($products, 'name'));
        $this->assertSame(['Empresa A'], array_column($companies, 'name'));
    }

    public function test_records_of_another_workspace_are_not_reachable_by_id(): void
    {
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b] = $this->makeWorkspace('Beta');
        $productB = $this->makeProduct($b, 'Produto B');
        $companyB = $this->makeCompany($b);
        Sanctum::actingAs($ownerA);

        $this->getJson($this->url($a, "catalog/products/{$productB->id}"))->assertNotFound();
        $this->patchJson($this->url($a, "catalog/products/{$productB->id}"), ['name' => 'Invadido'])->assertNotFound();
        $this->getJson($this->url($a, "companies/{$companyB->id}"))->assertNotFound();
        $this->getJson($this->url($a, "companies/{$companyB->id}/intelligence"))->assertNotFound();
        $this->assertSame('Produto B', Product::withoutGlobalScopes()->find($productB->id)->name);
    }

    public function test_references_to_other_workspace_records_are_rejected_on_write(): void
    {
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b] = $this->makeWorkspace('Beta');
        $companyB = $this->makeCompany($b);
        $productB = $this->makeProduct($b, 'Produto B');
        $companyA = $this->makeCompany($a);
        Sanctum::actingAs($ownerA);

        $this->postJson($this->url($a, 'opportunities'), ['company_id' => $companyB->id, 'title' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors('company_id');
        $this->postJson($this->url($a, 'opportunities'), ['company_id' => $companyA->id, 'product_id' => $productB->id, 'title' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors('product_id');
    }

    public function test_queries_without_workspace_context_fail_closed(): void
    {
        $this->expectException(MissingWorkspaceContext::class);

        Product::query()->get();
    }

    public function test_cannot_create_a_record_for_a_different_workspace(): void
    {
        [$a] = $this->makeWorkspace('Alfa');
        [$b] = $this->makeWorkspace('Beta');

        $this->expectException(CrossTenantWriteException::class);

        $this->inWorkspace($a, function () use ($b) {
            $product = new Product(['name' => 'X', 'slug' => 'x', 'kind' => 'site']);
            $product->workspace_id = $b->id;
            $product->save();
        });
    }

    public function test_composite_foreign_key_blocks_cross_tenant_child_rows(): void
    {
        [$a] = $this->makeWorkspace('Alfa');
        [$b] = $this->makeWorkspace('Beta');
        $productB = $this->makeProduct($b, 'Produto B');

        $this->expectException(QueryException::class);

        // Preco declarado no workspace A apontando para produto do workspace B.
        DB::table('product_prices')->insert([
            'workspace_id' => $a->id,
            'product_id' => $productB->id,
            'kind' => 'setup',
            'amount_cents' => 100,
            'currency' => 'BRL',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_audit_log_listing_only_returns_current_workspace_entries(): void
    {
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b, $ownerB] = $this->makeWorkspace('Beta');

        Sanctum::actingAs($ownerB);
        $this->postJson($this->url($b, 'catalog/products'), ['name' => 'Segredo B', 'kind' => 'site'])->assertCreated();

        Sanctum::actingAs($ownerA);
        $logs = $this->getJson($this->url($a, 'audit-logs'))->assertOk()->json('data');

        $this->assertSame([], array_filter($logs, fn ($l) => ($l['metadata']['name'] ?? null) === 'Segredo B'));
    }
}
