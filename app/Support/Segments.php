<?php

namespace App\Support;

/** Segmentos de negocio suportados (PRD secao 8). */
final class Segments
{
    public const LABELS = [
        'barbearia' => 'Barbearia',
        'odontologia' => 'Odontologia',
        'clinica' => 'Clinica',
        'escola_privada' => 'Escola privada',
        'restaurante' => 'Restaurante',
        'imobiliaria' => 'Imobiliaria',
        'comercio' => 'Comercio',
        'prestador_servico' => 'Prestador de servico',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }
}
