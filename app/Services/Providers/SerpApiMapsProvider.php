<?php

namespace App\Services\Providers;

use App\Contracts\CompanySearchProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Empresas do Google Maps via API oficial da SerpApi (engine google_maps). Cada chamada consome a
 * cota do plano SerpApi da conta e devolve ate 20 locais. A chave nunca e registrada em log/erro.
 */
class SerpApiMapsProvider implements CompanySearchProvider
{
    private const ENDPOINT = 'https://serpapi.com/search.json';

    private const PAGE_SIZE = 20;

    private const MAX_CALLS = 5;

    /** Termo de busca por segmento (como as pessoas pesquisam no Maps). */
    private const TERMS = [
        'barbearia' => 'barbearia', 'odontologia' => 'dentista', 'clinica' => 'clínica',
        'escola_privada' => 'escola particular', 'restaurante' => 'restaurante',
        'imobiliaria' => 'imobiliária', 'comercio' => 'loja', 'prestador_servico' => 'serviços',
    ];

    public function key(): string
    {
        return 'serpapi_maps';
    }

    public function label(): string
    {
        return 'Google Maps (via SerpApi)';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function license(): array
    {
        return [
            'name' => 'Google Maps via SerpApi (dados publicos de negocios)',
            'ttl_days' => 30,
            'storable' => true,
            'fields_allowed' => ['name', 'category', 'website', 'phone', 'address', 'rating', 'review_count', 'external_id'],
        ];
    }

    public function estimateCredits(array $filters, int $limit): int
    {
        return max(1, (int) ceil($limit / 10));
    }

    public function actualCredits(int $resultsFound): int
    {
        return (int) ceil($resultsFound / 10);
    }

    public function search(array $filters, int $limit): array
    {
        $key = (string) config('services.serpapi.key');
        if ($key === '') {
            throw new RuntimeException('A fonte Google Maps nao esta configurada.');
        }

        $segment = (string) ($filters['category'] ?? '');
        $term = trim((string) ($filters['keyword'] ?? '')) ?: (self::TERMS[$segment] ?? 'empresas');
        $city = trim((string) ($filters['city'] ?? ''));
        $state = strtoupper(trim((string) ($filters['state'] ?? '')));
        $query = trim($term.' em '.$city.($state !== '' ? ', '.$state : ''));
        $wantsWebsite = array_key_exists('has_website', $filters) && $filters['has_website'] !== null
            ? filter_var($filters['has_website'], FILTER_VALIDATE_BOOLEAN)
            : null;

        $rows = [];
        $seen = [];
        for ($call = 0; $call < self::MAX_CALLS && count($rows) < $limit; $call++) {
            $places = $this->fetch($key, $query, $call * self::PAGE_SIZE);
            if ($places === []) {
                break;
            }
            foreach ($places as $place) {
                $externalId = (string) ($place['place_id'] ?? $place['data_id'] ?? '');
                $name = trim((string) ($place['title'] ?? ''));
                if ($name === '' || ($externalId !== '' && isset($seen[$externalId]))) {
                    continue;
                }
                $website = trim((string) ($place['website'] ?? '')) ?: null;
                if ($wantsWebsite !== null && ($website !== null) !== $wantsWebsite) {
                    continue;
                }
                $seen[$externalId] = true;
                $rows[] = [
                    'name' => $name,
                    'external_id' => $externalId ?: null,
                    'category' => $place['type'] ?? ($place['types'][0] ?? null),
                    'segment' => $segment !== '' ? $segment : null,
                    'website' => $website,
                    'phone' => $place['phone'] ?? null,
                    'address' => $place['address'] ?? null,
                    'city' => $city !== '' ? $city : null,
                    'state' => $state !== '' ? $state : null,
                    'rating' => $place['rating'] ?? null,
                    'review_count' => $place['reviews'] ?? null,
                ];
                if (count($rows) >= $limit) {
                    break;
                }
            }
            if (count($places) < self::PAGE_SIZE) {
                break;
            }
        }

        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private function fetch(string $key, string $query, int $start): array
    {
        try {
            $response = Http::timeout(25)->retry(1, 500, throw: false)->get(self::ENDPOINT, [
                'engine' => 'google_maps', 'type' => 'search', 'q' => $query, 'hl' => 'pt', 'gl' => 'br',
                'start' => $start, 'api_key' => $key,
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Nao foi possivel contatar o Google Maps (SerpApi). Tente novamente.');
        }

        $body = $response->json() ?? [];
        // Sem resultados a SerpApi responde com "error" textual; nao e falha.
        if (is_string($body['error'] ?? null) && stripos($body['error'], "hasn't returned any results") !== false) {
            return [];
        }
        if (! $response->successful() || isset($body['error'])) {
            $status = $response->status();
            throw new RuntimeException(match (true) {
                in_array($status, [401, 403], true) => 'Chave da SerpApi invalida ou sem permissao.',
                $status === 429 => 'Limite de consultas da SerpApi atingido. Verifique seu plano.',
                default => 'A SerpApi nao conseguiu concluir a busca.',
            });
        }

        return array_values(array_filter($body['local_results'] ?? [], 'is_array'));
    }
}
