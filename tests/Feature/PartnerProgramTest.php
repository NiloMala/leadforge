<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PartnerProduct;
use App\Models\ReferralCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class PartnerProgramTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    private function superadmin(): User
    {
        $user = User::create(['name' => 'Root', 'email' => 'root@test.local', 'password' => 'secret-password']);
        $user->forceFill(['is_superadmin' => true])->save();

        return $user;
    }

    private function product(array $over = []): PartnerProduct
    {
        return PartnerProduct::create(array_merge([
            'name' => 'BarberFlow', 'slug' => 'barberflow', 'tagline' => 'Gestao para barbearias',
            'segments' => ['barbearia'], 'landing_url' => 'https://barberflow.teatende.online/',
            'price_cents' => 5900, 'commission_percent' => 20, 'active' => true,
        ], $over));
    }

    public function test_only_superadmin_manages_partner_catalog(): void
    {
        [, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/admin/partner-products', ['name' => 'X'])->assertNotFound();
        $this->getJson('/api/v1/admin/referral-conversions')->assertNotFound();

        Sanctum::actingAs($this->superadmin());
        $created = $this->postJson('/api/v1/admin/partner-products', [
            'name' => 'CliniGest', 'landing_url' => 'https://clinigest.teatende.online/', 'commission_percent' => 15.5,
            'segments' => ['clinica'], 'price_cents' => 9900,
        ])->assertCreated()->assertJsonPath('slug', 'clinigest');
        $this->postJson('/api/v1/admin/partner-products', ['name' => 'CliniGest', 'landing_url' => 'https://x.test/', 'commission_percent' => 10])
            ->assertStatus(422);
        $this->postJson('/api/v1/admin/partner-products', ['name' => 'Inseguro', 'landing_url' => 'http://x.test/', 'commission_percent' => 10])
            ->assertStatus(422);
        $this->patchJson('/api/v1/admin/partner-products/'.$created->json('id'), ['commission_percent' => 18])
            ->assertOk()->assertJsonPath('commission_percent', 18);
    }

    public function test_workspace_sees_active_products_with_its_own_referral_link(): void
    {
        $this->product();
        $this->product(['name' => 'Oculto', 'slug' => 'oculto', 'active' => false]);
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [, $ownerB] = $this->makeWorkspace('Beta');

        Sanctum::actingAs($ownerA);
        $first = $this->getJson($this->url($a, 'partners/products'))->assertOk();
        $code = $first->json('referral_code');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code);
        $first->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.referral_url', 'https://barberflow.teatende.online/?ref='.$code)
            ->assertJsonPath('data.0.commission_percent', 20);
        // Estavel entre chamadas.
        $this->getJson($this->url($a, 'partners/products'))->assertJsonPath('referral_code', $code);

        Sanctum::actingAs($ownerB);
        $other = $this->getJson($this->url($a, 'partners/products'));
        $other->assertNotFound(); // workspace alheio nao existe para o usuario
        $this->assertSame(1, ReferralCode::withoutGlobalScopes()->count());
    }

    public function test_roles_without_permission_cannot_see_partner_data(): void
    {
        [$ws] = $this->makeWorkspace();
        $designer = $this->makeMember($ws, 'designer');
        Sanctum::actingAs($designer);
        $this->getJson($this->url($ws, 'partners/products'))->assertForbidden();
        $this->getJson($this->url($ws, 'partners/statement'))->assertForbidden();
    }

    public function test_conversion_computes_commission_is_idempotent_and_isolated(): void
    {
        $product = $this->product();
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        [$b, $ownerB] = $this->makeWorkspace('Beta');
        Sanctum::actingAs($ownerA);
        $codeA = $this->getJson($this->url($a, 'partners/products'))->json('referral_code');

        Sanctum::actingAs($this->superadmin());
        $payload = [
            'referral_code' => strtolower($codeA), 'partner_product_id' => $product->id, 'customer_name' => 'Barbearia do Zé',
            'external_ref' => 'pay_001', 'payment_cents' => 5990, 'paid_on' => now()->toDateString(),
        ];
        $first = $this->postJson('/api/v1/admin/referral-conversions', $payload)->assertCreated()
            ->assertJsonPath('commission_cents', 1198)->assertJsonPath('status', 'pending');
        // Mesmo pagamento nao gera outra comissao.
        $this->postJson('/api/v1/admin/referral-conversions', $payload)->assertOk()->assertJsonPath('id', $first->json('id'));
        $this->postJson('/api/v1/admin/referral-conversions', array_merge($payload, ['referral_code' => 'ZZZZZZZZ', 'external_ref' => 'x']))
            ->assertStatus(422);
        $this->postJson('/api/v1/admin/referral-conversions', array_merge($payload, ['external_ref' => 'y', 'paid_on' => now()->addDay()->toDateString()]))
            ->assertStatus(422);

        // Mudar a regra depois nao altera comissao ja registrada.
        $product->update(['commission_percent' => 50]);

        Sanctum::actingAs($ownerA);
        $statement = $this->getJson($this->url($a, 'partners/statement'))->assertOk();
        $statement->assertJsonPath('summary.pending.count', 1)->assertJsonPath('summary.pending.commission_cents', 1198)
            ->assertJsonPath('to_receive_cents', 1198)
            ->assertJsonPath('conversions.data.0.commission_percent', 20)
            ->assertJsonPath('conversions.data.0.product.name', 'BarberFlow');

        Sanctum::actingAs($ownerB);
        $this->getJson($this->url($b, 'partners/statement'))->assertOk()
            ->assertJsonPath('summary.pending.count', 0)->assertJsonPath('conversions.data', []);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.referral.registered', 'workspace_id' => $a->id]);
    }

    public function test_status_flow_approve_pay_and_reverse(): void
    {
        $product = $this->product();
        [$a, $ownerA] = $this->makeWorkspace('Alfa');
        Sanctum::actingAs($ownerA);
        $code = $this->getJson($this->url($a, 'partners/products'))->json('referral_code');

        Sanctum::actingAs($this->superadmin());
        $make = fn (string $ref) => $this->postJson('/api/v1/admin/referral-conversions', [
            'referral_code' => $code, 'partner_product_id' => $product->id, 'customer_name' => 'Cliente '.$ref,
            'external_ref' => $ref, 'payment_cents' => 10000, 'paid_on' => now()->toDateString(),
        ])->json('id');
        $one = $make('p1');
        $two = $make('p2');
        $url = fn (int $id) => "/api/v1/admin/referral-conversions/$id/transition";

        // Nao pula etapas.
        $this->postJson($url($one), ['action' => 'pay'])->assertStatus(422);
        $this->postJson($url($one), ['action' => 'approve'])->assertOk()->assertJsonPath('status', 'approved');
        $this->postJson($url($one), ['action' => 'approve'])->assertStatus(422);
        $this->postJson($url($one), ['action' => 'pay'])->assertOk()->assertJsonPath('status', 'paid');
        // Estorno exige motivo e vale ate depois de paga.
        $this->postJson($url($two), ['action' => 'reverse'])->assertStatus(422);
        $this->postJson($url($two), ['action' => 'reverse', 'reason' => 'Cliente pediu reembolso'])
            ->assertOk()->assertJsonPath('status', 'reversed');
        $this->postJson($url($two), ['action' => 'approve'])->assertStatus(422);

        $this->getJson('/api/v1/admin/referral-conversions?status=paid')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.workspace_name', 'Alfa');

        Sanctum::actingAs($ownerA);
        $this->getJson($this->url($a, 'partners/statement'))->assertOk()
            ->assertJsonPath('summary.paid.commission_cents', 2000)
            ->assertJsonPath('summary.reversed.count', 1)
            ->assertJsonPath('to_receive_cents', 0);
        $this->getJson($this->url($a, 'partners/statement?status=reversed'))->assertOk()
            ->assertJsonCount(1, 'conversions.data');
        $this->assertGreaterThanOrEqual(5, AuditLog::withoutGlobalScopes()->where('action', 'like', 'admin.referral.%')->count());
    }
}
