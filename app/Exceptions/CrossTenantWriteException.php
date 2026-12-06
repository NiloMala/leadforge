<?php

namespace App\Exceptions;

use RuntimeException;

class CrossTenantWriteException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Tentativa de gravar registro em workspace diferente do contexto ativo.');
    }
}
