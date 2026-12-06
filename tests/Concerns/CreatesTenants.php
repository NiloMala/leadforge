<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CreditService;
use App\Services\WorkspaceProvisioner;
use App\Tenancy\CurrentWorkspace;
use Closure;
use Database\Seeders\AccessSeeder;
use Illuminate\Support\Str;

trait CreatesTenants
{
    protected function seedAccess(): void
    {
        $this->seed(AccessSeeder::class);
    }

    /** @return array{0:Workspace,1:User} */
    protected function makeWorkspace(string $name = 'Alfa'): array
    {
        $owner = User::create([
            'name' => "Dono $name",
            'email' => Str::lower(Str::random(10)).'@test.local',
            'password' => 'secret-password',
        ]);

        return [app(WorkspaceProvisioner::class)->create($name, $owner), $owner];
    }

    protected function makeMember(Workspace $workspace, string $role): User
    {
        $user = User::create([
            'name' => "Membro $role",
            'email' => Str::lower(Str::random(10)).'@test.local',
            'password' => 'secret-password',
        ]);
        app(WorkspaceProvisioner::class)->addMember($workspace, $user, $role);

        return $user;
    }

    protected function inWorkspace(Workspace $workspace, Closure $callback): mixed
    {
        return app(CurrentWorkspace::class)->run($workspace, $callback);
    }

    protected function url(Workspace $workspace, string $path): string
    {
        return "/api/v1/workspaces/{$workspace->slug}/".ltrim($path, '/');
    }

    protected function grantCredits(Workspace $workspace, int $amount): void
    {
        $this->inWorkspace($workspace, fn () => app(CreditService::class)->grant($amount, 'Teste'));
    }

    /** @param list<string> $segments */
    protected function makeProduct(Workspace $workspace, string $name, string $kind = 'site', array $segments = ['barbearia'], ?int $setup = null, ?int $monthly = null): Product
    {
        return $this->inWorkspace($workspace, function () use ($name, $kind, $segments, $setup, $monthly) {
            $product = Product::create([
                'name' => $name, 'slug' => Str::slug($name), 'kind' => $kind,
                'segments' => $segments, 'available' => true,
            ]);
            if ($setup !== null) {
                $product->prices()->create(['kind' => 'setup', 'amount_cents' => $setup, 'currency' => 'BRL']);
            }
            if ($monthly !== null) {
                $product->prices()->create(['kind' => 'recurring', 'amount_cents' => $monthly, 'currency' => 'BRL']);
            }

            return $product;
        });
    }

    /** @param array<string,mixed> $attributes */
    protected function makeCompany(Workspace $workspace, array $attributes = []): Company
    {
        return $this->inWorkspace($workspace, fn () => Company::create($attributes + [
            'name' => 'Empresa '.Str::random(5),
            'source' => 'manual',
            'status' => 'new',
        ]));
    }
}
