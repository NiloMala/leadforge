<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tokens de integracao (habilidade "prospecting") so alcancam as rotas de prospeccao.
 * Tokens de login comuns ("*") nao sao afetados. Defesa em profundidade: o papel "prospector" tambem so tem
 * as permissoes de prospeccao.
 */
class EnsureTokenScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();
        if ($token !== null && method_exists($token, 'can') && $token->can('prospecting') && ! $token->can('*')) {
            abort_unless($request->is('api/v1/workspaces/*/prospeccao*'), 403, 'Este token so acessa a API de prospeccao.');
        }

        return $next($request);
    }
}
