<?php

namespace App\Sites;

use Illuminate\Support\Facades\View;

/**
 * Catalogo de templates de site. A view e resolvida por convencao:
 * resources/views/sites/templates/{key}.blade.php, com fallback para "default".
 * O contrato do conteudo esta em docs/PROMPT_FRONT_GPT_FASE3.md.
 */
final class TemplateRegistry
{
    public const FALLBACK = 'negocio-local';

    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        return [
            'negocio-local' => [
                'name' => 'Negócio local',
                'description' => 'Template versátil para comércio, serviços, escolas e imobiliárias.',
                'segments' => ['comercio', 'prestador_servico'],
                'palette' => ['bg' => '#f7f8fb', 'ink' => '#111827', 'accent' => '#2563eb', 'accent_ink' => '#ffffff', 'soft' => '#e8efff'],
            ],
            'salao-beleza' => [
                'name' => 'Salão de beleza e estética',
                'description' => 'Elegante e acolhedor, foco em agendamento pelo WhatsApp.',
                'segments' => ['salao_beleza'],
                'palette' => ['bg' => '#fff7f8', 'ink' => '#2a1620', 'accent' => '#be185d', 'accent_ink' => '#ffffff', 'soft' => '#fde7ef'],
            ],
            'pet-shop' => [
                'name' => 'Pet shop e veterinária',
                'description' => 'Alegre e amigável, para pet shops, banho e tosa e clínicas veterinárias.',
                'segments' => ['pet_shop'],
                'palette' => ['bg' => '#fffaf0', 'ink' => '#1f2a37', 'accent' => '#ea8a00', 'accent_ink' => '#1b1200', 'soft' => '#ffefcf'],
            ],
            'academia' => [
                'name' => 'Academia e esportes',
                'description' => 'Energético e forte, para academias, estúdios e escolas de esporte.',
                'segments' => ['academia'],
                'palette' => ['bg' => '#0c0f14', 'ink' => '#f2f5f9', 'accent' => '#c6f432', 'accent_ink' => '#10140a', 'soft' => '#171c24'],
            ],
            'oficina' => [
                'name' => 'Oficina mecânica',
                'description' => 'Robusto e confiável, para oficinas, autopeças e estética automotiva.',
                'segments' => ['oficina_mecanica'],
                'palette' => ['bg' => '#f3f4f6', 'ink' => '#111827', 'accent' => '#dc2626', 'accent_ink' => '#ffffff', 'soft' => '#e5e7eb'],
            ],
            'advocacia' => [
                'name' => 'Advocacia e contabilidade',
                'description' => 'Sóbrio e confiável, para escritórios de advocacia, contabilidade e consultoria.',
                'segments' => ['advocacia_contabilidade'],
                'palette' => ['bg' => '#f8f7f4', 'ink' => '#1c2430', 'accent' => '#1e3a5f', 'accent_ink' => '#ffffff', 'soft' => '#e9e6df'],
            ],
            'escola' => [
                'name' => 'Escola',
                'description' => 'Acolhedor e organizado, para escolas, cursos e creches.',
                'segments' => ['escola_privada'],
                'palette' => ['bg' => '#f5f9ff', 'ink' => '#14233b', 'accent' => '#2563eb', 'accent_ink' => '#ffffff', 'soft' => '#e0ecff'],
            ],
            'imobiliaria' => [
                'name' => 'Imobiliária',
                'description' => 'Sofisticado e claro, para imobiliárias e corretores.',
                'segments' => ['imobiliaria'],
                'palette' => ['bg' => '#fafaf8', 'ink' => '#17211c', 'accent' => '#0f6b4a', 'accent_ink' => '#ffffff', 'soft' => '#e4efe9'],
            ],
            'barbearia' => [
                'name' => 'Barbearia',
                'description' => 'Visual escuro com detalhes dourados, foco em agendamento pelo WhatsApp.',
                'segments' => ['barbearia'],
                'palette' => ['bg' => '#0f0f10', 'ink' => '#f4efe6', 'accent' => '#d4a24c', 'accent_ink' => '#16120a', 'soft' => '#1b1b1d'],
            ],
            'saude' => [
                'name' => 'Saúde e bem-estar',
                'description' => 'Visual limpo e acolhedor para odontologia e clínicas.',
                'segments' => ['odontologia', 'clinica'],
                'palette' => ['bg' => '#f4fbfa', 'ink' => '#0f2a2e', 'accent' => '#0d9488', 'accent_ink' => '#ffffff', 'soft' => '#dff5f2'],
            ],
            'restaurante' => [
                'name' => 'Restaurante',
                'description' => 'Visual quente e apetitoso para restaurantes e lanchonetes.',
                'segments' => ['restaurante'],
                'palette' => ['bg' => '#fff8f1', 'ink' => '#2b1a10', 'accent' => '#c2410c', 'accent_ink' => '#ffffff', 'soft' => '#ffe9d6'],
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string,mixed> */
    public static function get(string $key): array
    {
        return self::all()[$key] ?? self::all()[self::FALLBACK];
    }

    public static function forSegment(?string $segment): string
    {
        foreach (self::all() as $key => $template) {
            if ($segment !== null && in_array($segment, $template['segments'], true)) {
                return $key;
            }
        }

        return self::FALLBACK;
    }

    public static function view(string $key): string
    {
        $candidate = 'sites.templates.'.$key;

        return View::exists($candidate) ? $candidate : 'sites.templates.default';
    }
}
