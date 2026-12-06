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
        'salao_beleza' => 'Salao de beleza e estetica',
        'pet_shop' => 'Pet shop e veterinaria',
        'academia' => 'Academia e esportes',
        'oficina_mecanica' => 'Oficina mecanica',
        'advocacia_contabilidade' => 'Advocacia e contabilidade',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }
}
