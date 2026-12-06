<?php

use App\Services\Providers\DemoCompanyProvider;
use App\Services\Providers\DemoDiagnosticProvider;

return [

    /*
    | Provedores de pesquisa de empresas (adaptadores). Para plugar uma fonte real
    | (ex.: Google Places), implemente App\Contracts\CompanySearchProvider e registre aqui.
    | Enquanto nao houver credenciais/licenca, somente "demo" existe.
    */
    'search_providers' => [
        'demo' => DemoCompanyProvider::class,
    ],
    'default_search_provider' => env('LEADFORGE_SEARCH_PROVIDER', 'demo'),

    // Adaptador de diagnostico digital.
    'diagnostic_provider' => DemoDiagnosticProvider::class,

    // Custos em creditos.
    'costs' => [
        'audit_credits' => 1,
    ],

    'search' => [
        'max_results' => 50,
        'default_results' => 20,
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
    ],

    'finding_labels' => [
        'website_not_found' => 'site nao encontrado na fonte de dados',
        'no_https' => 'site sem HTTPS',
        'missing_cta' => 'site sem chamada para acao clara',
        'missing_seo_metadata' => 'metadados de SEO ausentes',
        'no_online_booking' => 'sem agendamento online',
    ],
];
