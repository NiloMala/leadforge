<?php

namespace App\Tenancy;

use App\Exceptions\MissingWorkspaceContext;
use App\Models\Workspace;
use Closure;

/**
 * Contexto de tenant da requisicao/job atual. Registrado como "scoped".
 * Toda consulta de modelo de tenant e filtrada por este contexto (WorkspaceScope).
 */
final class CurrentWorkspace
{
    private ?Workspace $workspace = null;

    /** @var list<string> */
    private array $permissions = [];

    private ?int $userId = null;

    /** @param list<string> $permissions */
    public function set(Workspace $workspace, array $permissions = [], ?int $userId = null): void
    {
        $this->workspace = $workspace;
        $this->permissions = $permissions;
        $this->userId = $userId;
    }

    public function clear(): void
    {
        $this->workspace = null;
        $this->permissions = [];
        $this->userId = null;
    }

    public function get(): ?Workspace
    {
        return $this->workspace;
    }

    public function id(): ?int
    {
        return $this->workspace?->id;
    }

    public function requireId(): int
    {
        return $this->workspace?->id ?? throw new MissingWorkspaceContext();
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return $this->permissions;
    }

    /**
     * Executa $callback dentro do contexto de um workspace (jobs, seeders, comandos, testes)
     * e restaura o contexto anterior ao final.
     *
     * @param list<string> $permissions
     */
    public function run(Workspace $workspace, Closure $callback, array $permissions = [], ?int $userId = null): mixed
    {
        $previous = [$this->workspace, $this->permissions, $this->userId];
        $this->set($workspace, $permissions, $userId);
        try {
            return $callback();
        } finally {
            [$this->workspace, $this->permissions, $this->userId] = $previous;
        }
    }
}
