<?php

namespace App\Services\Providers;

use App\Contracts\SiteDiagnosticProvider;
use App\Models\Company;

/** Diagnostico SIMULADO e deterministico. Nao acessa nenhuma URL real. */
class DemoDiagnosticProvider implements SiteDiagnosticProvider
{
    public function key(): string
    {
        return 'demo';
    }

    public function diagnose(Company $company): array
    {
        $findings = [];

        if (blank($company->website)) {
            $findings[] = $this->finding(
                'website_not_found', 'high', 'medium',
                '[DEMO] A fonte de dados nao informa site para esta empresa. Isso NAO comprova que o site nao exista: indica ausencia de evidencia.',
                null,
                'Sem site visivel na fonte, a empresa pode perder clientes que pesquisam online.',
                'Confirmar com a empresa e, se nao houver site, propor um site institucional.'
            );
        } else {
            $url = $company->website;
            switch ($company->id % 4) {
                case 0:
                    $findings[] = $this->finding('no_https', 'medium', 'high', '[DEMO] O endereco responde sem HTTPS.', $url,
                        'Navegadores sinalizam o site como nao seguro.', 'Habilitar HTTPS/TLS.');
                    $findings[] = $this->finding('missing_cta', 'medium', 'medium', '[DEMO] Nao foi identificada chamada para acao na pagina inicial.', $url,
                        'Visitantes nao sabem como contratar ou agendar.', 'Incluir botao de contato/agendamento em destaque.');
                    break;
                case 1:
                    $findings[] = $this->finding('missing_seo_metadata', 'low', 'high', '[DEMO] Titulo e descricao da pagina ausentes.', $url,
                        'Menor visibilidade em buscas.', 'Definir titulo e meta description.');
                    break;
                case 2:
                    $findings[] = $this->finding('no_online_booking', 'medium', 'medium', '[DEMO] Nao ha agendamento online identificado.', $url,
                        'Atendimento depende de contato manual.', 'Oferecer agendamento online integrado.');
                    break;
                default:
                    // Sem achados: resultado valido ("nada relevante encontrado").
                    break;
            }
        }

        return [
            'checked_url' => $company->website,
            'http_status' => blank($company->website) ? null : 200,
            'summary' => ['demo' => true, 'note' => 'Diagnostico simulado; nenhuma URL real foi acessada.'],
            'findings' => $findings,
        ];
    }

    private function finding(string $type, string $severity, string $confidence, string $evidence, ?string $url, string $impact, string $recommendation): array
    {
        return [
            'type' => $type, 'severity' => $severity, 'confidence' => $confidence, 'evidence' => $evidence,
            'url' => $url, 'commercial_impact' => $impact, 'recommendation' => $recommendation,
        ];
    }
}
