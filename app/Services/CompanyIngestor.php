<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySource;
use App\Models\Search;
use App\Models\SearchResult;
use App\Support\Normalize;
use App\Support\Segments;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Normaliza, deduplica e grava empresas (PRD secao 6).
 *  - id externo da mesma fonte ou CNPJ identico  => merge automatico
 *  - dominio/telefone iguais + nome similar (>=80%) ou nome+endereco+cidade iguais => merge automatico
 *  - dominio/telefone iguais mas nome diferente (ex.: filial) => "review" (decisao humana)
 *  - caso contrario => cria
 * Merge nunca sobrescreve dado existente: so preenche campos vazios.
 */
final class CompanyIngestor
{
    private const MERGE_FIELDS = [
        'legal_name', 'cnpj', 'category', 'segment', 'website', 'domain', 'phone', 'email',
        'address', 'neighborhood', 'city', 'state', 'rating', 'review_count',
    ];

    private const NAME_SIMILARITY = 80.0;

    public function __construct(private readonly LeadBlocklist $blocklist)
    {
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    public function normalizeRow(array $row): array
    {
        $segment = isset($row['segment']) ? Normalize::text((string) $row['segment']) : null;
        $segment = $segment !== null ? str_replace(' ', '_', $segment) : null;
        $email = isset($row['email']) ? strtolower(trim((string) $row['email'])) : null;
        $state = isset($row['state']) && trim((string) $row['state']) !== '' ? strtoupper(substr(trim((string) $row['state']), 0, 2)) : null;
        $website = $this->nullable($row['website'] ?? null);
        $segment = in_array($segment, Segments::keys(), true) ? $segment : null;
        $inferred = false;
        if ($segment === null) {
            // Sem segmento declarado: infere pela categoria do Google / nome. E marcado como inferido (corrigivel).
            $segment = Segments::infer($this->nullable($row['category'] ?? null), trim((string) ($row['name'] ?? '')));
            $inferred = $segment !== null;
        }

        return [
            'name' => trim((string) ($row['name'] ?? '')),
            'legal_name' => $this->nullable($row['legal_name'] ?? null),
            'external_id' => $this->nullable($row['external_id'] ?? null),
            'cnpj' => Normalize::cnpj($row['cnpj'] ?? null),
            'category' => $this->nullable($row['category'] ?? null),
            'segment' => $segment,
            'segment_inferred' => $inferred,
            'website' => $website,
            'domain' => Normalize::domain($website),
            'phone' => Normalize::phone($row['phone'] ?? null),
            'email' => $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'address' => $this->nullable($row['address'] ?? null),
            'neighborhood' => $this->nullable($row['neighborhood'] ?? null),
            'city' => $this->nullable($row['city'] ?? null),
            'state' => $state,
            'rating' => isset($row['rating']) && is_numeric($row['rating']) ? round((float) $row['rating'], 1) : null,
            'review_count' => isset($row['review_count']) && is_numeric($row['review_count']) ? (int) $row['review_count'] : null,
        ];
    }

    /** Empresa ja cadastrada que coincide com a linha (merge OU revisao), sem alterar nada. @param array<string,mixed> $row */
    public function findDuplicate(array $row, string $source): ?Company
    {
        return $this->findMatch($this->normalizeRow($row), $source)[0];
    }

    /**
     * @param array<string,mixed> $row linha crua (sera normalizada)
     * @param array<string,mixed> $license
     * @return array{outcome:string,company:?Company,match:?Company,row:array<string,mixed>}
     */
    public function ingest(array $row, string $source, string $dataOrigin, array $license = [], bool $isDemo = false): array
    {
        $normalized = $this->normalizeRow($row);

        $changed = false;
        $result = DB::transaction(function () use ($normalized, $source, $dataOrigin, $license, $isDemo, &$changed) {
            [$match, $kind] = $this->findMatch($normalized, $source);

            if ($match !== null && $kind === 'merged') {
                $changed = $this->merge($match, $normalized);
                $this->recordSource($match, $normalized, $source, $dataOrigin, $license);

                return ['outcome' => 'merged', 'company' => $match, 'match' => $match, 'row' => $normalized];
            }
            if ($match !== null) {
                return ['outcome' => 'review', 'company' => null, 'match' => $match, 'row' => $normalized];
            }

            $company = $this->createCompany($normalized, $source, $isDemo);
            $this->recordSource($company, $normalized, $source, $dataOrigin, $license);
            $changed = true;

            return ['outcome' => 'created', 'company' => $company, 'match' => null, 'row' => $normalized];
        });

        // Pontuacao e recomendacoes automaticas (so dados ja observados; nao gasta credito nem rede).
        if ($changed && $result['company'] !== null) {
            $this->autoScore($result['company']);
        }

        return $result;
    }

    /** Calcula score e recomendacoes de uma empresa recem-gravada/atualizada. Falha de calculo nunca derruba a ingestao. */
    public function autoScore(Company $company): void
    {
        try {
            app(IntelligenceService::class)->refresh($company);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Ingere e registra o resultado na pesquisa/importacao. @param array<string,mixed> $license */
    public function ingestInto(Search $search, array $row, string $source, string $dataOrigin, array $license = [], bool $isDemo = false): SearchResult
    {
        // Lead excluido pelo usuario nao volta por pesquisa nem CSV (se ja existe cadastro, segue o fluxo normal).
        if ($this->blocklist->find($row) !== null && $this->findDuplicate($row, $source) === null) {
            return SearchResult::create([
                'search_id' => $search->id,
                'outcome' => 'blocked',
                'payload' => ['row' => ['name' => trim((string) ($row['name'] ?? ''))]],
            ]);
        }

        $result = $this->ingest($row, $source, $dataOrigin, $license, $isDemo);

        return SearchResult::create([
            'search_id' => $search->id,
            'company_id' => $result['company']?->id,
            'match_company_id' => $result['outcome'] === 'review' ? $result['match']?->id : null,
            'outcome' => $result['outcome'],
            'payload' => $result['outcome'] === 'review'
                ? ['row' => $result['row'], 'source' => $source, 'data_origin' => $dataOrigin, 'license' => $license, 'is_demo' => $isDemo]
                : null,
        ]);
    }

    /** Resolve um resultado "review": $action = merge | create. */
    public function resolveReview(SearchResult $result, string $action): SearchResult
    {
        if ($result->outcome !== 'review' || ! $result->payload) {
            throw new LogicException('Este resultado nao esta pendente de revisao.');
        }
        $p = $result->payload;

        return DB::transaction(function () use ($result, $action, $p) {
            if ($action === 'merge') {
                $company = Company::query()->findOrFail($result->match_company_id);
                $this->merge($company, $p['row']);
                $this->recordSource($company, $p['row'], $p['source'], $p['data_origin'], $p['license'] ?? []);
                $outcome = 'merged';
            } else {
                $company = $this->createCompany($p['row'], $p['source'], (bool) ($p['is_demo'] ?? false));
                $this->recordSource($company, $p['row'], $p['source'], $p['data_origin'], $p['license'] ?? []);
                $outcome = 'created';
            }
            $result->update(['outcome' => $outcome, 'company_id' => $company->id, 'payload' => null]);
            $this->autoScore($company);

            return $result;
        });
    }

    /** @param array<string,mixed> $n @return array{0:?Company,1:?string} */
    private function findMatch(array $n, string $source): array
    {
        if ($n['external_id']) {
            $src = CompanySource::query()->where('provider', $source)->where('external_id', $n['external_id'])->first();
            if ($src && ($company = Company::query()->find($src->company_id))) {
                return [$company, 'merged'];
            }
        }

        if ($n['cnpj'] && ($company = Company::query()->where('cnpj', $n['cnpj'])->first())) {
            return [$company, 'merged'];
        }

        $candidates = collect();
        foreach (['domain', 'phone'] as $field) {
            if ($n[$field]) {
                $candidates = $candidates->merge(Company::query()->where($field, $n[$field])->get());
            }
        }
        $candidates = $candidates->unique('id');
        foreach ($candidates as $candidate) {
            if ($this->nameSimilarity($candidate->name, $n['name']) >= self::NAME_SIMILARITY) {
                return [$candidate, 'merged'];
            }
        }

        if ($n['address'] && $n['city']) {
            $sameName = Company::query()->where('city', $n['city'])->get()
                ->first(fn (Company $c) => $c->address
                    && Normalize::text($c->name) === Normalize::text($n['name'])
                    && Normalize::text($c->address) === Normalize::text($n['address']));
            if ($sameName) {
                return [$sameName, 'merged'];
            }
        }

        // Mesmo dominio/telefone, nome diferente: pode ser filial ou negocio distinto => revisao humana.
        return $candidates->isNotEmpty() ? [$candidates->first(), 'review'] : [null, null];
    }

    private function nameSimilarity(string $a, string $b): float
    {
        similar_text(Normalize::text($a), Normalize::text($b), $percent);

        return $percent;
    }

    /** @param array<string,mixed> $n */
    private function createCompany(array $n, string $source, bool $isDemo): Company
    {
        return Company::create([
            'name' => $n['name'],
            'segment_inferred' => (bool) ($n['segment_inferred'] ?? false),
            'source' => $source,
            'external_id' => $n['external_id'],
            'status' => 'new',
            'validation_state' => 'unverified',
            'is_demo' => $isDemo,
        ] + array_intersect_key($n, array_flip(self::MERGE_FIELDS)));
    }

    /** @param array<string,mixed> $n */
    private function merge(Company $company, array $n): bool
    {
        foreach (self::MERGE_FIELDS as $field) {
            if (blank($company->{$field}) && filled($n[$field] ?? null)) {
                $company->{$field} = $n[$field];
                if ($field === 'segment') {
                    $company->segment_inferred = (bool) ($n['segment_inferred'] ?? false);
                }
            }
        }
        if ($company->isDirty()) {
            $company->save();

            return true;
        }

        return false;
    }

    /** @param array<string,mixed> $n @param array<string,mixed> $license */
    private function recordSource(Company $company, array $n, string $source, string $dataOrigin, array $license): void
    {
        $exists = CompanySource::query()
            ->where('company_id', $company->id)
            ->where('provider', $source)
            ->when($n['external_id'], fn ($q, $ext) => $q->where('external_id', $ext))
            ->exists();
        if ($exists && $n['external_id']) {
            return;
        }

        $ttl = $license['ttl_days'] ?? null;
        CompanySource::create([
            'company_id' => $company->id,
            'provider' => $source,
            'external_id' => $n['external_id'],
            'data_origin' => $dataOrigin,
            'license' => $license ?: null,
            'payload' => $n,
            'fetched_at' => now(),
            'expires_at' => $ttl ? now()->addDays((int) $ttl) : null,
        ]);
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
