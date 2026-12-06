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
}
