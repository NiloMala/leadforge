<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccess();
    }

    public function test_login_returns_token_and_workspaces_with_permissions(): void
    {
        [$workspace, $owner] = $this->makeWorkspace('Alfa');

        $response = $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'secret-password']);

        $response->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email'], 'workspaces' => [['slug', 'name', 'is_demo', 'role', 'permissions']]])
            ->assertJsonPath('workspaces.0.slug', $workspace->slug)
            ->assertJsonPath('workspaces.0.role', 'owner');
        $this->assertContains('catalog.manage', $response->json('workspaces.0.permissions'));
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    public function test_wrong_password_is_rejected(): void
    {
        [, $owner] = $this->makeWorkspace('Alfa');

        $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'errada'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_protected_routes_require_authentication(): void
    {
        [$workspace] = $this->makeWorkspace('Alfa');

        $this->getJson('/api/v1/me')->assertStatus(401);
        $this->getJson($this->url($workspace, 'dashboard'))->assertStatus(401);
    }

    public function test_unauthenticated_request_without_accept_header_is_401_json_not_500(): void
    {
        // Sem "Accept: application/json" (curl, navegador, monitoramento) nao pode redirecionar para um login inexistente.
        $response = $this->call('GET', '/api/v1/me');

        $response->assertStatus(401);
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_workspaces_listing_only_contains_own_memberships(): void
    {
        [, $ownerA] = $this->makeWorkspace('Alfa');
        $this->makeWorkspace('Beta');

        $login = $this->postJson('/api/v1/auth/login', ['email' => $ownerA->email, 'password' => 'secret-password']);

        $this->assertCount(1, $login->json('workspaces'));
    }

    public function test_user_changes_own_password_and_other_sessions_are_revoked(): void
    {
        [, $owner] = $this->makeWorkspace();
        $old = $owner->createToken('outro-dispositivo')->plainTextToken;
        $current = $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'secret-password'])->json('token');
        $auth = ['Authorization' => "Bearer $current"];

        $this->postJson('/api/v1/auth/password', ['current_password' => 'errada', 'password' => 'nova-senha-forte', 'password_confirmation' => 'nova-senha-forte'], $auth)
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->postJson('/api/v1/auth/password', ['current_password' => 'secret-password', 'password' => 'curta', 'password_confirmation' => 'curta'], $auth)
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/auth/password', ['current_password' => 'secret-password', 'password' => 'secret-password', 'password_confirmation' => 'secret-password'], $auth)
            ->assertStatus(422);

        $this->postJson('/api/v1/auth/password', ['current_password' => 'secret-password', 'password' => 'nova-senha-forte', 'password_confirmation' => 'nova-senha-forte'], $auth)
            ->assertNoContent();

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_changed', 'user_id' => $owner->id]);
        $this->assertSame(1, $owner->tokens()->count()); // so a sessao atual sobrevive (o token antigo foi revogado)
        $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'secret-password'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => $owner->email, 'password' => 'nova-senha-forte'])->assertOk();
    }
}
