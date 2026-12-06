<?php

namespace App\Contracts;

/**
 * Adaptador de fonte de dados de empresas (PRD secao 6). Implementacoes reais devem
 * respeitar licenca/TTL do fornecedor e nunca usar mecanismos de evasao de restricoes.
 */
interface CompanySearchProvider
{
    public function key(): string;

    public function label(): string;

    /** Dados fictícios? Fica visivel na API e na interface. */
    public function isDemo(): bool;

    /**
     * Licenca de uso dos dados: ['name'=>string,'ttl_days'=>?int,'storable'=>bool,'fields_allowed'=>list<string>].
     *
     * @return array<string,mixed>
     */
    public function license(): array;

    /** @param array<string,mixed> $filters */
    public function estimateCredits(array $filters, int $limit): int;

    /** Creditos efetivamente consumidos (nunca maior que a estimativa). */
    public function actualCredits(int $resultsFound): int;

    /**
     * Linhas normalizadas: name, external_id, category, segment, website, phone, email,
     * address, neighborhood, city, state, rating, review_count.
     *
     * @param array<string,mixed> $filters
     * @return list<array<string,mixed>>
     */
    public function search(array $filters, int $limit): array;
}
