<?php

namespace App\Services;

use App\Contracts\CompanySearchProvider;
use App\Contracts\SiteDiagnosticProvider;
use InvalidArgumentException;

final class ProviderRegistry
{
    /** @return list<string> */
    public function searchKeys(): array
    {
        return array_keys(config('leadforge.search_providers'));
    }

    public function defaultSearchKey(): string
    {
        return (string) config('leadforge.default_search_provider');
    }

    public function search(string $key): CompanySearchProvider
    {
        $class = config("leadforge.search_providers.$key");
        if (! $class) {
            throw new InvalidArgumentException("Provedor de pesquisa desconhecido: $key");
        }

        return app($class);
    }

    public function diagnostic(): SiteDiagnosticProvider
    {
        return app(config('leadforge.diagnostic_provider'));
    }
}
