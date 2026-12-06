<?php

namespace App\Exceptions;

use RuntimeException;

/** Consulta a dado de tenant sem workspace definido: falha fechada, nunca vaza dados. */
class MissingWorkspaceContext extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Nenhum workspace ativo no contexto desta operacao.');
    }
}
