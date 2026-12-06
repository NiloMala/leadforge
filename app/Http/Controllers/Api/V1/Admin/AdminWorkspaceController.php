<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Workspace;
use App\Services\AuditLogger;
use App\Services\CreditService;
use App\Services\WorkspaceProvisioner;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Operacao global de workspaces (somente superadmin): listar, criar com dono, suspender e conceder
 * creditos. Toda acao e gravada na trilha de auditoria do workspace afetado, com o autor.
 * Nao le dados de negocio do cliente (empresas, oportunidades): so metadados e contagens.
 */
class AdminWorkspaceController extends Controller
{
    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    public function index(Request $request)
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $this->summaryQuery()
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $request->query('q')).'%';
                $query->where(fn ($w) => $w->where('workspaces.name', 'like', $term)->orWhere('workspaces.slug', 'like', $term));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('workspaces.status', $request->query('status')))
            ->orderByDesc('workspaces.id')
            ->paginate(max(1, min((int) $request->query('per_page', 25), 100)))
            ->through(fn (Workspace $w) => $this->present($w));

        return JsonResource::collection($paginator);
    }

    public function show(int $managedWorkspace): JsonResponse
    {
        $workspace = $this->summaryQuery()->where('workspaces.id', $managedWorkspace)->firstOrFail();

        $members = Membership::query()
            ->with(['user:id,name,email', 'role:id,key,name'])
            ->where('workspace_id', $workspace->id)
            ->get()
            ->map(fn (Membership $m) => [
                'id' => $m->user->id,
                'name' => $m->user->name,
                'email' => $m->user->email,
                'role' => ['key' => $m->role->key, 'name' => $m->role->name],
            ])->values();

        return response()->json($this->present($workspace) + ['members' => $members]);
    }

    public function store(Request $request, WorkspaceProvisioner $provisioner, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'owner_email' => ['required', 'string', 'email:rfc', 'max:190'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'initial_credits' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $created = $provisioner->createWithOwner($data['name'], $data['owner_email'], $data['owner_name'] ?? null);
        $workspace = $created['workspace'];
        $actor = $request->user();
        $initial = (int) ($data['initial_credits'] ?? 0);

        $this->current->run($workspace, function () use ($audit, $workspace, $actor, $created, $initial) {
            $audit->record('admin.workspace.created', $workspace, [
                'owner_user_id' => $created['owner']->id,
                'owner_was_created' => $created['temporary_password'] !== null,
                'initial_credits' => $initial,
            ], $actor->id);

            if ($initial > 0) {
                app(CreditService::class)->grant($initial, 'Concessao inicial (admin)');
                $audit->record('admin.credits.granted', $workspace, ['amount' => $initial, 'reason' => 'Concessao inicial'], $actor->id);
            }
        });

        // A senha temporaria e devolvida UMA vez e nunca fica registrada (nem em log nem em auditoria).
        return response()->json(
            $this->present($this->summaryQuery()->where('workspaces.id', $workspace->id)->firstOrFail()) + [
                'owner' => ['id' => $created['owner']->id, 'name' => $created['owner']->name, 'email' => $created['owner']->email],
                'temporary_password' => $created['temporary_password'],
            ],
            201
        );
    }

    public function update(Request $request, int $managedWorkspace, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
        ]);

        $workspace = Workspace::query()->findOrFail($managedWorkspace);
        $before = $workspace->only(['name', 'status']);
        $workspace->fill($data)->save();

        $this->current->run($workspace, fn () => $audit->record('admin.workspace.updated', $workspace, [
            'before' => $before,
            'after' => $workspace->only(['name', 'status']),
        ], $request->user()->id));

        return response()->json($this->present($this->summaryQuery()->where('workspaces.id', $workspace->id)->firstOrFail()));
    }

    public function grantCredits(Request $request, int $managedWorkspace, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000'],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ]);

        $workspace = Workspace::query()->findOrFail($managedWorkspace);
        $key = $request->header('Idempotency-Key');
        $key = is_string($key) && $key !== '' ? 'admin-grant:'.substr($key, 0, 100) : null;
        $actor = $request->user();

        $entry = $this->current->run($workspace, function () use ($audit, $workspace, $data, $key, $actor) {
            $service = app(CreditService::class);
            $entry = $service->grant((int) $data['amount'], 'Concessao admin: '.$data['reason'], $key);
            if ($entry->wasRecentlyCreated) {
                $audit->record('admin.credits.granted', $workspace, ['amount' => (int) $data['amount'], 'reason' => $data['reason']], $actor->id);
            }

            return $entry;
        });

        return response()->json([
            'granted' => (int) $entry->amount,
            'balance_after' => (int) $entry->balance_after,
            'workspace' => $this->present($this->summaryQuery()->where('workspaces.id', $workspace->id)->firstOrFail()),
        ], $entry->wasRecentlyCreated ? 201 : 200);
    }

    /** Workspaces com contagens e saldo calculados no banco (sem carregar dados de tenant). */
    private function summaryQuery()
    {
        $count = fn (string $table) => DB::table($table)->selectRaw('count(*)')->whereColumn("$table.workspace_id", 'workspaces.id');

        return Workspace::query()
            ->select('workspaces.*')
            ->selectSub($count('memberships'), 'members_count')
            ->selectSub($count('companies'), 'companies_count')
            ->selectSub($count('opportunities'), 'opportunities_count')
            ->selectSub(DB::table('credit_ledger')->selectRaw('coalesce(sum(amount),0)')->whereColumn('credit_ledger.workspace_id', 'workspaces.id'), 'credit_balance')
            ->selectSub(
                DB::table('credit_reservations')->selectRaw('coalesce(sum(amount),0)')
                    ->whereColumn('credit_reservations.workspace_id', 'workspaces.id')->where('status', 'reserved'),
                'credits_reserved'
            );
    }

    /** @return array<string,mixed> */
    private function present(Workspace $w): array
    {
        return [
            'id' => $w->id,
            'name' => $w->name,
            'slug' => $w->slug,
            'status' => $w->status,
            'is_demo' => $w->is_demo,
            'members_count' => (int) $w->members_count,
            'companies_count' => (int) $w->companies_count,
            'opportunities_count' => (int) $w->opportunities_count,
            'credits_available' => (int) $w->credit_balance - (int) $w->credits_reserved,
            'created_at' => $w->created_at,
        ];
    }
}
