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

    /**
     * Palavras (sem acento, minusculas) das categorias do Google/nome do negocio que indicam cada segmento.
     * A ordem importa: a primeira regra que casar vence, entao os termos especificos vem antes dos genericos.
     * Termo curto entra como palavra inteira (ex.: "bar") para nao casar dentro de outra palavra.
     */
    private const RULES = [
        'barbearia' => ['barbearia', 'barbeiro', 'barber'],
        'odontologia' => ['odonto', 'dentista', 'dentaria', 'ortodont', 'implantodont'],
        'pet_shop' => ['pet shop', 'petshop', 'veterinari', 'banho e tosa', 'clinica vet', 'animais'],
        'salao_beleza' => ['salao', 'cabeleireir', 'manicure', 'nail', 'estetic', 'beleza', 'depilacao', 'sobrancelha', 'maquiag', 'spa', 'studio de beleza'],
        'academia' => ['academia', 'crossfit', 'pilates', 'ginastica', 'fitness', 'musculacao', 'personal trainer', 'artes marciais', 'natacao'],
        'oficina_mecanica' => ['oficina', 'mecanic', 'auto center', 'autocenter', 'funilaria', 'auto pecas', 'borracharia', 'lava jato', 'auto eletrica'],
        'advocacia_contabilidade' => ['advogad', 'advocacia', 'contabil', 'contador'],
        'escola_privada' => ['escola', 'colegio', 'creche', 'educacao infantil', 'curso de', 'cursos', 'ensino', 'idiomas'],
        'imobiliaria' => ['imobiliaria', 'imoveis', 'corretor de imoveis', 'corretora de imoveis'],
        'restaurante' => ['restaurante', 'pizzaria', 'lanchonete', 'hamburguer', 'churrascaria', 'padaria', 'cafeteria', 'sorveteria', 'bar', 'lounge', 'bistro', 'sushi', 'confeitaria'],
        'clinica' => ['clinica', 'medic', 'dermato', 'psicolog', 'terapeut', 'fisioterap', 'nutricion', 'fonoaudiolog', 'pediatr', 'ginecolog', 'oftalmolog', 'saude', 'consultorio', 'laboratorio', 'hospital', 'cardiolog', 'ortoped', 'especializada', 'psiquiatr'],
    ];

    /**
     * Segmento provavel a partir da categoria e do nome. Devolve null quando nao ha indicio claro (nunca chuta).
     * O resultado e uma INFERENCIA: quem grava deve marcar segment_inferred e deixar o usuario corrigir.
     */
    public static function infer(?string $category, ?string $name = null): ?string
    {
        foreach ([$category, $name] as $text) {
            $haystack = ' '.Normalize::text((string) $text).' ';
            if (trim($haystack) === '') {
                continue;
            }
            foreach (self::RULES as $segment => $terms) {
                foreach ($terms as $term) {
                    if (str_contains($haystack, ' '.$term) && (strlen($term) > 3 || str_contains($haystack, ' '.$term.' '))) {
                        return $segment;
                    }
                }
            }
        }

        return null;
    }
}
