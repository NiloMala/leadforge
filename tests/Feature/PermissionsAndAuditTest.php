<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PermissionsAndAuditTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    public function test_salesperson_can_read_catalog_but_cannot_manage_it(): void
    {
        [$ws] = $this->makeWorkspace();
        $seller = $this->makeMember($ws, 'salesperson');
        Sanctum::actingAs($seller);

        $this->getJson($this->url($ws, 'catalog/products'))->assertOk();
        $this->postJson($this->url($ws, 'catalog/products'), ['name' => 'X', 'kind' => 'site'])->assertForbidden();
        $this->postJson($this->url($ws, 'searches'), ['city' => 'Sao Paulo'])->assertForbidden();
        $this->getJson($this->url($ws, 'audit-logs'))->assertForbidden();
        $this->getJson($this->url($ws, 'credits'))->assertForbidden();
    }

    public function test_designer_has_no_access_to_crm_or_companies(): void
    {
        [$ws] = $this->makeWorkspace();
        Sanctum::actingAs($this->makeMember($ws, 'designer'));

        $this->getJson($this->url($ws, 'opportunities'))->assertForbidden();
        $this->getJson($this->url($ws, 'companies'))->assertForbidden();
        $this->getJson($this->url($ws, 'catalog/products'))->assertOk();
    }

    public function test_owner_creates_product_with_prices_and_an_audit_entry_is_recorded(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);

        $response = $this->postJson($this->url($ws, 'catalog/products'), [
            'name' => 'Site para Barbearia',
            'kind' => 'site',
            'segments' => ['barbearia'],
            'direct_cost_cents' => 2500,
            'setup_price_cents' => 149000,
            'monthly_price_cents' => 7900,
        ])->assertCreated()
            ->assertJsonPath('slug', 'site-para-barbearia')
            ->assertJsonMissingPath('workspace_id');

        $prices = collect($response->json('prices'))->pluck('amount_cents', 'kind')->all();
        $this->assertEquals(['setup' => 149000, 'recurring' => 7900], $prices);

        $this->assertDatabaseHas('audit_logs', ['workspace_id' => $ws->id, 'user_id' => $owner->id, 'action' => 'product.created']);
    }

    public function test_product_validation_rejects_unknown_segment_and_duplicate_slug(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $this->postJson($this->url($ws, 'catalog/products'), ['name' => 'Produto', 'kind' => 'site'])->assertCreated();

        $this->postJson($this->url($ws, 'catalog/products'), ['name' => 'Produto', 'kind' => 'site'])
            ->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->postJson($this->url($ws, 'catalog/products'), ['name' => 'Outro', 'kind' => 'site', 'segments' => ['astrologia']])
            ->assertStatus(422)->assertJsonValidationErrors('segments.0');
    }

    public function test_same_slug_is_allowed_in_different_workspaces(): void
    {
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b, $ownerB] = $this->makeWorkspace('Beta');

        Sanctum::actingAs($ownerA);
        $this->postJson($this->url($a, 'catalog/products'), ['name' => 'Produto', 'kind' => 'site'])->assertCreated();
        Sanctum::actingAs($ownerB);
        $this->postJson($this->url($b, 'catalog/products'), ['name' => 'Produto', 'kind' => 'site'])->assertCreated();
    }

    public function test_manager_can_read_audit_log(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $this->postJson($this->url($ws, 'catalog/products'), ['name' => 'P', 'kind' => 'site'])->assertCreated();

        Sanctum::actingAs($this->makeMember($ws, 'sales_manager'));
        $this->getJson($this->url($ws, 'audit-logs'))->assertOk()->assertJsonPath('data.0.action', 'product.created');
    }

    public function test_audit_logs_are_immutable(): void
    {
        $log = AuditLog::create(['action' => 'teste']);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'adulterado']);
    }
}
