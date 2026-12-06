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
                'segments' => ['comercio', 'prestador_servico', 'escola_privada', 'imobiliaria'],
                'palette' => ['bg' => '#f7f8fb', 'ink' => '#111827', 'accent' => '#2563eb', 'accent_ink' => '#ffffff', 'soft' => '#e8efff'],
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
