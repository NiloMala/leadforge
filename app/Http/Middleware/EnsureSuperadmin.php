<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe as rotas /admin ao superadministrador da plataforma. Para os demais usuarios a
 * area admin "nao existe" (404), sem confirmar que ela esta ali.
 * Ser superadmin NAO concede acesso a dados de workspaces: so a operacao da plataforma.
 */
class EnsureSuperadmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_superadmin === true, 404);

        return $next($request);
    }
}
