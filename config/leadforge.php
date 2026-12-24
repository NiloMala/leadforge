<?php

use App\Services\Providers\DemoCompanyProvider;
use App\Services\Providers\DemoDiagnosticProvider;
use App\Services\Providers\SerpApiMapsProvider;
use App\Services\Providers\WebsiteDiagnosticProvider;

return [

    // Fuso do negocio para fechar periodos de relatorios (o banco guarda UTC).
    'timezone' => env('LEADFORGE_TIMEZONE', 'America/Sao_Paulo'),

    /*
    | Provedores de pesquisa de empresas (adaptadores). Para plugar uma fonte real
    | (ex.: Google Places), implemente App\Contracts\CompanySearchProvider e registre aqui.
    | Enquanto nao houver credenciais/licenca, somente "demo" existe.
    */
    'search_providers' => [
        'demo' => DemoCompanyProvider::class,
    ] + (env('SERPAPI_KEY') ? ['serpapi_maps' => SerpApiMapsProvider::class] : []),
    'default_search_provider' => env('LEADFORGE_SEARCH_PROVIDER', 'demo'),

    // Adaptador de diagnostico digital.
    // "web" = diagnostico real e passivo (le a pagina inicial do site); "demo" = achados simulados.
    'diagnostic_provider' => env('LEADFORGE_DIAGNOSTIC_PROVIDER', 'demo') === 'web' ? WebsiteDiagnosticProvider::class : DemoDiagnosticProvider::class,

    // Custos em creditos.
    'costs' => [
        'audit_credits' => 1,
        'ai_message_credits' => 1,
        'ai_site_copy_credits' => 2,
    ],

    // IA para personalizar mensagens de abordagem (API da Anthropic). Sem chave, tudo cai no modelo de texto fixo.
    'ai' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('LEADFORGE_AI_MODEL', 'claude-haiku-5-5'),
        // O modelo raciocina antes de escrever e esse raciocinio conta no max_tokens: teto folgado + esforco baixo.
        'effort' => env('LEADFORGE_AI_EFFORT', 'low'),
        'message_max_tokens' => 4000,
        'timeout' => 25,
        'site_copy_timeout' => 40,
    ],

    /*
    | Fabrica de sites (motor Producao). Os sites de proposta sao servidos por esta mesma aplicacao em
    | {subdominio}.{sites_domain}. app_host e o host do painel/API (nunca e tratado como site).
    */
    'sites' => [
        'domain' => env('LEADFORGE_SITES_DOMAIN', 'teatende.online'),
        'app_host' => env('LEADFORGE_APP_HOST', 'leadforge.teatende.online'),
        'scheme' => env('LEADFORGE_SITES_SCHEME', 'https'),
        'default_template' => 'negocio-local',
        // Subdominios que NUNCA podem virar site (sistemas ja existentes e nomes de infraestrutura).
        'reserved_subdomains' => [
            'www', 'app', 'api', 'admin', 'painel', 'mail', 'smtp', 'ftp', 'webmail', 'hub', 'evo', 'n8n',
            'gestao', 'php', 'webhook', 'ftth', 'barberflow', 'clinigest', 'odontogest', 'sistemaescola',
            'spartan', 'sys-netshark', 'netshark', 'leadforge', 'login', 'conta', 'static', 'assets', 'cdn',
            'ns1', 'ns2', 'status', 'blog', 'docs', 'suporte', 'ajuda', 'teatende',
        ],
        'bot_user_agents' => '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|curl|wget|python|headless|monitor|uptime/i',
        'visit_dedupe_minutes' => 30,
    ],

    // Propostas comerciais (PRD secao 12): validade padrao do link e caminho publico da pagina de aceite.
    'proposals' => [
        'default_validity_days' => 15,
        'public_path' => '/proposta/',
    ],

    'search' => [
        'max_results' => 50,
        'default_results' => 20,
        // Diagnostico automatico opcional (opt-in por pesquisa): teto de empresas diagnosticadas por pesquisa.
        'auto_audit_max' => 25,
    ],

    'import' => [
        'max_rows' => 500,
        'max_kb' => 1024,
    ],

    // Pontuacao de oportunidade (PRD secao 7). Pesos configuraveis.
    'score' => [
        'version' => 1,
        'weights' => [
            'digital_gap' => 30,
            'catalog_fit' => 25,
            'demand' => 15,
            'contactability' => 15,
            'commercial_value' => 15,
        ],
        'incomplete_below_coverage' => 60,
        'bands' => ['high' => 80, 'medium' => 60],
        // Valor de referencia (setup + 12 mensalidades, em centavos) que equivale a 100 pontos.
        'value_reference_cents' => 500000,
    ],

    // Tipo de produto sugerido por tipo de achado do diagnostico.
    'finding_product_kinds' => [
        'website_not_found' => ['site'],
        'no_https' => ['site'],
        'missing_cta' => ['site'],
        'missing_seo_metadata' => ['site'],
        'no_online_booking' => ['system', 'automation'],
        'social_only_presence' => ['site'],
        'site_unreachable' => ['site'],
        'no_mobile_viewport' => ['site'],
        'slow_response' => ['site'],
    ],

    'finding_labels' => [
        'website_not_found' => 'site nao encontrado na fonte de dados',
        'no_https' => 'site sem HTTPS',
        'missing_cta' => 'site sem chamada para acao clara',
        'missing_seo_metadata' => 'metadados de SEO ausentes',
        'no_online_booking' => 'sem agendamento online',
        'social_only_presence' => 'sem site proprio (apenas rede social ou pagina de links)',
        'site_unreachable' => 'site fora do ar ou com erro',
        'no_mobile_viewport' => 'site sem adaptacao para celular',
        'slow_response' => 'site lento',
    ],
];
