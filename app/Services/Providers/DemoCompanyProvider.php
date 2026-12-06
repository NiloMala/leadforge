<?php

namespace App\Services\Providers;

use App\Contracts\CompanySearchProvider;
use App\Support\Segments;
use Illuminate\Support\Str;

/**
 * Gera empresas FICTICIAS e deterministicas (mesmos filtros => mesmas empresas), para operar o
 * fluxo completo sem integracoes externas. Todo nome e marcado "(Demo)".
 */
class DemoCompanyProvider implements CompanySearchProvider
{
    private const PREFIXES = ['Aurora', 'Central', 'Premium', 'Vila', 'Imperial', 'Nova Era', 'Prime', 'Estacao', 'Bela Vista', 'Alvorada'];

    private const STREETS = ['Rua das Flores', 'Av. Brasil', 'Rua Sete de Setembro', 'Av. Central', 'Rua XV de Novembro'];

    public function key(): string
    {
        return 'demo';
    }

    public function label(): string
    {
        return 'Dados de demonstracao (ficticios)';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function license(): array
    {
        return ['name' => 'Dados ficticios gerados localmente', 'ttl_days' => null, 'storable' => true, 'fields_allowed' => ['*']];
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
        $city = trim((string) ($filters['city'] ?? 'Cidade'));
        $state = strtoupper(substr((string) ($filters['state'] ?? 'SP'), 0, 2));
        $segment = array_key_exists((string) ($filters['category'] ?? ''), Segments::LABELS)
            ? (string) $filters['category']
            : 'comercio';
        $label = Segments::LABELS[$segment];
        $hasWebsite = array_key_exists('has_website', $filters) && $filters['has_website'] !== null
            ? filter_var($filters['has_website'], FILTER_VALIDATE_BOOLEAN)
            : null;

        $rows = [];
        for ($i = 1; $i <= $limit * 4 && count($rows) < $limit; $i++) {
            $h = crc32("$city|$segment|$i");
            $withSite = $h % 3 !== 0;
            if ($hasWebsite !== null && $withSite !== $hasWebsite) {
                continue;
            }
            $name = $label.' '.self::PREFIXES[$h % count(self::PREFIXES)].' '.$i.' (Demo)';
            $slug = Str::slug($name);
            $rows[] = [
                'name' => $name,
                'external_id' => 'demo-'.dechex($h),
                'category' => $label,
                'segment' => $segment,
                'website' => $withSite ? "https://$slug.example.test" : null,
                'phone' => sprintf('(11) 9%04d-%04d', $h % 10000, intdiv($h, 10000) % 10000),
                'email' => $h % 2 === 0 ? "contato@$slug.example.test" : null,
                'address' => self::STREETS[$h % count(self::STREETS)].', '.(($h % 900) + 10),
                'neighborhood' => 'Centro',
                'city' => $city,
                'state' => $state,
                'rating' => round(3.0 + ($h % 21) / 10, 1),
                'review_count' => $h % 400,
            ];
        }

        return $rows;
    }
}
