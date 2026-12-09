<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Proposal;
use App\Models\Workspace;
use App\Services\ProposalService;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pagina publica de proposta (leitura, aceite e recusa). Sem login: o acesso e o token de 48 caracteres,
 * guardado apenas como hash, revogavel e limitado pela validade. Nunca expoe IDs internos.
 */
class PublicProposalController extends Controller
{
    public function __construct(private readonly ProposalService $service, private readonly CurrentWorkspace $current)
    {
    }

    public function show(string $token): JsonResponse
    {
        return $this->within($token, fn (Proposal $proposal, Workspace $workspace) => $this->payload($proposal, $workspace));
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'agree' => ['accepted'],
        ]);

        return $this->within($token, function (Proposal $proposal, Workspace $workspace) use ($data, $request) {
            $this->service->accept($proposal, [
                'name' => $data['name'], 'email' => $data['email'],
                'ip' => $request->ip(), 'user_agent' => $request->userAgent(),
            ]);

            return $this->payload($proposal->refresh(), $workspace);
        });
    }

    public function decline(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        return $this->within($token, function (Proposal $proposal, Workspace $workspace) use ($data) {
            $this->service->decline($proposal, $data['reason'] ?? null);

            return $this->payload($proposal->refresh(), $workspace);
        });
    }

    /** Resolve token -> proposta/workspace e executa dentro do contexto do tenant. 404 uniforme para qualquer falha. */
    private function within(string $token, \Closure $callback): JsonResponse
    {
        $proposal = Proposal::withoutGlobalScopes()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('token_revoked_at')
            ->first();
        $workspace = $proposal ? Workspace::query()->find($proposal->workspace_id) : null;
        abort_if($proposal === null || $workspace === null || $workspace->status !== 'active', 404);

        $response = $this->current->run($workspace, function () use ($proposal, $workspace, $callback) {
            // Reabre o modelo ja dentro do escopo do tenant (a instancia acima foi lida sem escopo).
            return $callback(Proposal::query()->findOrFail($proposal->id), $workspace);
        });

        return response()->json($response)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }

    /** @return array<string,mixed> */
    private function payload(Proposal $proposal, Workspace $workspace): array
    {
        $version = $proposal->currentVersion();
        $company = Company::query()->find($proposal->company_id);

        return [
            'number' => $proposal->number,
            'title' => $proposal->title,
            'status' => $proposal->isExpired() && $proposal->status === 'sent' ? 'expired' : $proposal->status,
            'company_name' => $company?->name,
            'seller_name' => $workspace->name,
            'valid_until' => $proposal->valid_until?->toDateString(),
            'sent_at' => $proposal->sent_at?->toIso8601String(),
            'accepted_at' => $proposal->accepted_at?->toIso8601String(),
            'declined_at' => $proposal->declined_at?->toIso8601String(),
            'version' => $version->version,
            'content' => $version->content,
            'one_time_cents' => $version->one_time_cents,
            'recurring_cents' => $version->recurring_cents,
            'discount_cents' => $version->discount_cents,
            'can_respond' => $proposal->status === 'sent' && ! $proposal->isExpired(),
            'notice' => 'Aceite simples por nome e e-mail, com registro de data e IP. Nao equivale a assinatura qualificada.',
        ];
    }
}
