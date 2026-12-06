<?php

namespace Tests\Support;

use App\Services\Providers\DemoCompanyProvider;
use RuntimeException;

/** Provedor que sempre falha: valida liberacao da reserva de creditos. */
class ThrowingSearchProvider extends DemoCompanyProvider
{
    public function search(array $filters, int $limit): array
    {
        throw new RuntimeException('Falha simulada do provedor.');
    }
}
