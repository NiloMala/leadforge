<?php

namespace App\Providers;

use App\Support\Permissions;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // A tabela de tokens (personal_access_tokens) esta nas migrations do projeto.
        $this->app->scoped(CurrentWorkspace::class);
    }

    public function boot(): void
    {
        // Uma Gate por permissao, avaliada contra o papel do usuario NO workspace atual.
        foreach (Permissions::keys() as $permission) {
            Gate::define($permission, fn ($user) => app(CurrentWorkspace::class)->can($permission));
        }

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(strtolower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(5)->by((string) $request->user()?->getAuthIdentifier().'|'.$request->ip()));

        // Formulario publico da landing: 5 envios por hora por IP.
        RateLimiter::for('access-request', fn (Request $request) => Limit::perHour(5)->by($request->ip()));

        // Descadastro publico dos sites: evita abuso por IP.
        RateLimiter::for('site-optout', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Pagina publica de proposta: leitura/aceite limitados por IP + token (evita forca bruta e abuso).
        RateLimiter::for('public-proposal', fn (Request $request) => Limit::perMinute(30)->by($request->ip().'|'.substr((string) $request->route('token'), 0, 12)));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
    }
}
