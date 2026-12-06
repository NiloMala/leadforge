<?php

namespace App\Contracts;

use App\Models\Company;

/**
 * Adaptador de diagnostico digital. Uma implementacao real deve ser passiva, sem explorar
 * vulnerabilidades, e proteger contra SSRF (redes privadas, metadados cloud, redirecionamentos).
 */
interface SiteDiagnosticProvider
{
    public function key(): string;

    /**
     * @return array{
     *   checked_url: ?string, http_status: ?int, summary: array<string,mixed>,
     *   findings: list<array{type:string,severity:string,confidence:string,evidence:string,url:?string,commercial_impact:?string,recommendation:?string}>
     * }
     */
    public function diagnose(Company $company): array;
}
