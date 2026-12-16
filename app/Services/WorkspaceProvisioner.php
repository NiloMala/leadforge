<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Tenancy\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WorkspaceProvisioner
{
    /** Funil padrao (PRD secao 10). */
    private const STAGES = [
        ['novo', 'Novo', 'open'],
        ['qualificado', 'Qualificado', 'open'],
        ['em_analise', 'Em analise', 'open'],
        ['demonstracao_pronta', 'Demonstracao pronta', 'open'],
        ['contato_realizado', 'Contato realizado', 'open'],
        ['em_negociacao', 'Em negociacao', 'open'],
        ['proposta_enviada', 'Proposta enviada', 'open'],
        ['ganho', 'Ganho', 'won'],
        ['perdido', 'Perdido', 'lost'],
    ];

    public function __construct(private readonly CurrentWorkspace $current)
    {
    }

    public function create(string $name, User $owner, bool $isDemo = false): Workspace
    {
        return DB::transaction(function () use ($name, $owner, $isDemo) {
            $workspace = Workspace::create([
                'name' => $name,
                'slug' => $this->uniqueSlug($name),
                'is_demo' => $isDemo,
            ]);

            $this->addMember($workspace, $owner, 'owner');

            $this->current->run($workspace, function () use ($workspace) {
                $pipeline = Pipeline::create(['name' => 'Funil comercial', 'is_default' => true]);
                foreach (self::STAGES as $i => [$key, $label, $kind]) {
                    PipelineStage::create([
                        'pipeline_id' => $pipeline->id,
                        'key' => $key,
                        'name' => $label,
                        'position' => $i + 1,
                        'kind' => $kind,
                    ]);
                }
                // Catalogo inicial: SaaS parceiros ativos ja entram como solucoes ofertaveis.
                app(PartnerCatalog::class)->sync();
            });

            return $workspace;
        });
    }

    /**
     * Cria o workspace e o proprietario (cria o usuario com senha temporaria se ele nao existir).
     *
     * @return array{workspace: Workspace, owner: User, temporary_password: ?string}
     */
    public function createWithOwner(string $name, string $ownerEmail, ?string $ownerName = null): array
    {
        return DB::transaction(function () use ($name, $ownerEmail, $ownerName) {
            $email = Str::lower(trim($ownerEmail));
            $owner = User::query()->where('email', $email)->first();
            $password = null;

            if (! $owner) {
                $password = Str::password(16, symbols: false);
                $owner = User::create([
                    'name' => $ownerName ?: Str::before($email, '@'),
                    'email' => $email,
                    'password' => $password,
                ]);
            }

            return ['workspace' => $this->create($name, $owner), 'owner' => $owner, 'temporary_password' => $password];
        });
    }

    public function addMember(Workspace $workspace, User $user, string $roleKey): Membership
    {
        $role = Role::query()->where('key', $roleKey)->firstOrFail();

        return Membership::query()->updateOrCreate(
            ['workspace_id' => $workspace->id, 'user_id' => $user->id],
            ['role_id' => $role->id]
        );
    }

    /** Slugs que colidiriam com rotas do SPA (/admin, /login...) ou da infraestrutura. */
    public const RESERVED_SLUGS = ['admin', 'conta', 'login', 'logout', 'api', 'up', 'assets', 'public', 'leadforge', 'app', 'www', 'workspace', 'workspaces', 'apresentacao', 'proposta'];

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'workspace';
        $slug = $base;
        $n = 2;
        while (in_array($slug, self::RESERVED_SLUGS, true) || Workspace::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
