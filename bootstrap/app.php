<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureSuperadmin;
use App\Http\Middleware\ResolveWorkspace;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Sites de proposta: servidos por Host ({subdominio}.teatende.online), sem sessao/cookies.
            \Illuminate\Support\Facades\Route::middleware([])->group(base_path('routes/sites.php'));
            // Apresentacoes comerciais rastreaveis (host do painel, caminho /apresentacao/{token}).
            \Illuminate\Support\Facades\Route::middleware(['throttle:120,1'])->group(base_path('routes/public.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'workspace' => ResolveWorkspace::class,
            'superadmin' => EnsureSuperadmin::class,
            'token.scope' => \App\Http\Middleware\EnsureTokenScope::class,
        ]);
        $middleware->api(prepend: [AssignRequestId::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Esta aplicacao e uma API: sempre responde JSON em /api/*.
        $exceptions->shouldRenderJsonWhen(
            fn ($request, $e) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
