<?php

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Models\Workspace;
use App\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve o workspace pelo slug da rota e confirma, no banco, que o usuario autenticado e membro.
 * Nunca confia em IDs vindos do cliente. Nao-membro e workspace inexistente respondem 404
 * (evita enumeracao de workspaces).
 */
class ResolveWorkspace
{
    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $slug = (string) $request->route('workspace');
        $workspace = Workspace::query()->where('slug', $slug)->where('status', 'active')->first();

        $membership = $workspace === null ? null : Membership::query()
            ->with('role.permissions')
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $user->id)
            ->first();

        abort_if($membership === null, 404, 'Workspace nao encontrado.');

        $this->current->set(
            $workspace,
            $membership->role->permissions->pluck('key')->all(),
            $user->id
        );
        // O parametro ja foi resolvido; controllers nao o recebem.
        $request->route()->forgetParameter('workspace');

        try {
            return $next($request);
        } finally {
            $this->current->clear();
        }
    }
}
