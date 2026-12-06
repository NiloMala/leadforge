<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AdminTest extends TestCase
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

    public function test_admin_routes_do_not_exist_for_regular_users_and_guests(): void
    {
        [, $owner] = $this->makeWorkspace();

        $this->getJson('/api/v1/admin/overview')->assertUnauthorized();

        Sanctum::actingAs($owner); // dono de workspace NAO e superadmin
        foreach (['overview', 'workspaces', 'access-requests'] as $path) {
            $this->getJson("/api/v1/admin/$path")->assertNotFound();
        }
        $this->postJson('/api/v1/admin/workspaces', ['name' => 'X', 'owner_email' => 'x@y.com'])->assertNotFound();
    }

    public function test_superadmin_flag_is_exposed_in_me_and_does_not_grant_workspace_access(): void
    {
        [$ws] = $this->makeWorkspace();
        $root = $this->superadmin();
        Sanctum::actingAs($root);

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.is_superadmin', true);
        // Ser superadmin nao da acesso aos dados do cliente.
        $this->getJson($this->url($ws, 'companies'))->assertNotFound();
        $this->getJson($this->url($ws, 'dashboard'))->assertNotFound();
    }

    public function test_superadmin_creates_workspace_with_new_owner_and_initial_credits(): void
    {
        Sanctum::actingAs($this->superadmin());

        $response = $this->postJson('/api/v1/admin/workspaces', [
            'name' => 'Cliente Novo', 'owner_email' => 'Dono@Cliente.com', 'owner_name' => 'Dona Maria', 'initial_credits' => 25,
        ])->assertCreated();

        $response->assertJsonPath('slug', 'cliente-novo')
            ->assertJsonPath('credits_available', 25)
            ->assertJsonPath('members_count', 1)
            ->assertJsonPath('owner.email', 'dono@cliente.com');
        $temporary = $response->json('temporary_password');
        $this->assertNotEmpty($temporary);

        // A senha temporaria funciona no login e nunca aparece na auditoria.
        $this->postJson('/api/v1/auth/login', ['email' => 'dono@cliente.com', 'password' => $temporary])
            ->assertOk()->assertJsonPath('workspaces.0.role', 'owner')->assertJsonPath('user.is_superadmin', false);
        $this->assertStringNotContainsString($temporary, json_encode(AuditLog::query()->get()->toArray()));
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.workspace.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.credits.granted']);
    }

    public function test_reserved_slugs_never_collide_with_spa_routes(): void
    {
        Sanctum::actingAs($this->superadmin());

        $this->postJson('/api/v1/admin/workspaces', ['name' => 'Admin', 'owner_email' => 'a@x.com'])
            ->assertCreated()->assertJsonPath('slug', 'admin-2');
        $this->postJson('/api/v1/admin/workspaces', ['name' => 'Conta', 'owner_email' => 'b@x.com'])
            ->assertCreated()->assertJsonPath('slug', 'conta-2');
    }

    public function test_creating_workspace_for_existing_user_does_not_reset_password(): void
    {
        [, $existing] = $this->makeWorkspace('Alfa');
        Sanctum::actingAs($this->superadmin());

        $this->postJson('/api/v1/admin/workspaces', ['name' => 'Segundo', 'owner_email' => $existing->email])
            ->assertCreated()->assertJsonPath('temporary_password', null);

        $this->postJson('/api/v1/auth/login', ['email' => $existing->email, 'password' => 'secret-password'])->assertOk();
    }

    public function test_grant_credits_requires_reason_is_idempotent_and_audited(): void
    {
        [$ws] = $this->makeWorkspace();
        $root = $this->superadmin();
        Sanctum::actingAs($root);

        $this->postJson("/api/v1/admin/workspaces/{$ws->id}/credits", ['amount' => 10])->assertStatus(422);
        $this->postJson("/api/v1/admin/workspaces/{$ws->id}/credits", ['amount' => -5, 'reason' => 'x y z'])->assertStatus(422);

        $body = ['amount' => 40, 'reason' => 'Cortesia de onboarding'];
        $this->postJson("/api/v1/admin/workspaces/{$ws->id}/credits", $body, ['Idempotency-Key' => 'k1'])
            ->assertCreated()->assertJsonPath('balance_after', 40)->assertJsonPath('workspace.credits_available', 40);
        $this->postJson("/api/v1/admin/workspaces/{$ws->id}/credits", $body, ['Idempotency-Key' => 'k1'])
            ->assertOk()->assertJsonPath('workspace.credits_available', 40); // sem segunda concessao

        $log = AuditLog::query()->where('action', 'admin.credits.granted')->sole();
        $this->assertSame($ws->id, (int) $log->workspace_id);
        $this->assertSame($root->id, (int) $log->user_id);
        $this->assertSame(40, $log->metadata['amount']);
    }

    public function test_suspending_a_workspace_blocks_its_members_and_hides_it_from_login(): void
    {
        [$ws, $owner] = $this->makeWorkspace();
        Sanctum::actingAs($this->superadmin());
        $this->patchJson("/api/v1/admin/workspaces/{$ws->id}", ['status' => 'suspended'])
            ->assertOk()->assertJsonPath('status', 'suspended');

        $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'secret-password'])
            ->assertOk()->assertJsonCount(0, 'workspaces');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($owner);
        $this->getJson($this->url($ws, 'dashboard'))->assertNotFound();
    }

    public function test_workspace_listing_shows_counts_balance_and_filters(): void
    {
        [$a] = $this->makeWorkspace('Barbearia Alfa');
        $this->makeWorkspace('Padaria Beta');
        $this->grantCredits($a, 7);
        $this->makeCompany($a);
        Sanctum::actingAs($this->superadmin());

        $all = $this->getJson('/api/v1/admin/workspaces')->assertOk();
        $this->assertCount(2, $all->json('data'));

        $one = $this->getJson('/api/v1/admin/workspaces?q=barbearia')->assertOk()->json('data');
        $this->assertCount(1, $one);
        $this->assertSame(7, $one[0]['credits_available']);
        $this->assertSame(1, $one[0]['companies_count']);

        $detail = $this->getJson("/api/v1/admin/workspaces/{$a->id}")->assertOk();
        $detail->assertJsonPath('members.0.role.key', 'owner');
        // Nao expoe dados de negocio do cliente (nomes de empresas, etc.).
        $this->assertStringNotContainsString('Empresa', $detail->getContent());
    }

    public function test_overview_aggregates_platform_numbers(): void
    {
        [$ws] = $this->makeWorkspace();
        $this->grantCredits($ws, 10);
        Sanctum::actingAs($this->superadmin());

        $this->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('workspaces.total', 1)
            ->assertJsonPath('credits.granted_total', 10)
            ->assertJsonPath('access_requests.new', 0);
    }

    public function test_public_access_request_is_stored_deduplicated_and_trap_is_ignored(): void
    {
        $payload = ['name' => 'Joao <b>Silva</b>', 'email' => 'JOAO@Empresa.com', 'company' => 'Barbearia do Joao', 'message' => 'Quero testar'];

        $this->postJson('/api/v1/public/access-requests', $payload)->assertStatus(202);
        $this->postJson('/api/v1/public/access-requests', $payload)->assertStatus(202); // mesma resposta, sem duplicar
        $this->postJson('/api/v1/public/access-requests', ['email' => 'bot@spam.com', 'name' => 'Bot', 'company' => 'Spam', 'website' => 'http://spam'])->assertStatus(202);

        $this->assertSame(1, AccessRequest::query()->count());
        $saved = AccessRequest::query()->sole();
        $this->assertSame('joao@empresa.com', $saved->email);
        $this->assertSame('Joao Silva', $saved->name); // HTML removido
        $this->assertSame('new', $saved->status);

        $this->postJson('/api/v1/public/access-requests', ['name' => 'A'])->assertStatus(422);
    }

    public function test_public_access_request_is_rate_limited_per_ip(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/v1/public/access-requests', ['name' => 'Pessoa', 'email' => "p$i@x.com", 'company' => 'Empresa'])->assertStatus(202);
        }
        $this->postJson('/api/v1/public/access-requests', ['name' => 'Pessoa', 'email' => 'p6@x.com', 'company' => 'Empresa'])->assertStatus(429);
    }

    public function test_superadmin_triages_access_requests(): void
    {
        $this->postJson('/api/v1/public/access-requests', ['name' => 'Ana', 'email' => 'ana@x.com', 'company' => 'Loja da Ana'])->assertStatus(202);
        $root = $this->superadmin();
        Sanctum::actingAs($root);

        $list = $this->getJson('/api/v1/admin/access-requests?status=new')->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertArrayNotHasKey('ip_address', $list->json('data.0'));
        $id = $list->json('data.0.id');

        $this->patchJson("/api/v1/admin/access-requests/$id", ['status' => 'contacted', 'notes' => 'Liguei hoje'])
            ->assertOk()->assertJsonPath('status', 'contacted')->assertJsonPath('handled_by', $root->id);
        $this->patchJson("/api/v1/admin/access-requests/$id", ['status' => 'invalido'])->assertStatus(422);
        $this->assertCount(0, $this->getJson('/api/v1/admin/access-requests?status=new')->json('data'));
    }
}
