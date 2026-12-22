<?php

namespace App\Support;

use App\Models\Company;
use App\Models\SiteAudit;

/**
 * Achados sobre a presenca digital de uma empresa, SOMENTE a partir de dados que o sistema tem
 * (Google, diagnostico do site e o que o agente informou). Nao inventa nada: sem dado, sem achado.
 * Cada achado: kind (good|gap), text (para a pagina), hook (frase curta e prudente para a mensagem).
 */
final class DigitalDiagnosis
{
    /** @return list<array{kind:string,text:string,hook:string}> */
    public static function findings(Company $company): array
    {
        $out = [];

        if ($company->rating !== null && (float) $company->rating >= 4.0 && (int) $company->review_count >= 10) {
            $rating = number_format((float) $company->rating, 1, ',', '');
            $out[] = ['kind' => 'good', 'text' => "Boa reputação no Google: nota {$rating} em {$company->review_count} avaliações.", 'hook' => "vi que vocês têm nota {$rating} no Google ({$company->review_count} avaliações)"];
        }

        if ($company->site_type === 'rede_social') {
            $out[] = ['kind' => 'gap', 'text' => 'A divulgação está só em rede social, sem um site próprio.', 'hook' => 'não achei um site próprio de vocês, só rede social'];
        } elseif (! $company->website) {
            $out[] = ['kind' => 'gap', 'text' => 'Não encontramos um site próprio: quem pesquisa a empresa não acha um endereço oficial.', 'hook' => 'não achei um site de vocês no Google'];
        } elseif ($company->site_quality === 'defasado') {
            $out[] = ['kind' => 'gap', 'text' => 'O site parece desatualizado.', 'hook' => 'o site de vocês parece desatualizado'];
        }

        if ($company->online_booking === false) {
            $out[] = ['kind' => 'gap', 'text' => 'Sem agendamento online: o cliente depende de mensagem ou ligação para marcar.', 'hook' => 'pelo que vi, o agendamento ainda é por mensagem ou ligação'];
        }

        if ($company->instagram_last_post_on !== null) {
            $days = (int) $company->instagram_last_post_on->diffInDays(now());
            if ($days > 30) {
                $out[] = ['kind' => 'gap', 'text' => "O Instagram está sem postagens há {$days} dias.", 'hook' => 'o Instagram está sem postagens recentes'];
            } else {
                $out[] = ['kind' => 'good', 'text' => 'Instagram ativo, com postagens recentes.', 'hook' => 'vi que o Instagram de vocês está ativo'];
            }
        }

        $audit = SiteAudit::query()->where('company_id', $company->id)->where('status', 'succeeded')->latest('id')->first();
        if ($audit) {
            $labels = ['no_https' => 'O site não usa HTTPS (aparece como "não seguro" no navegador).', 'no_mobile_viewport' => 'O site não se adapta bem ao celular.', 'slow_response' => 'O site demora para abrir.', 'missing_cta' => 'O site não tem uma chamada clara para o cliente entrar em contato.', 'site_unreachable' => 'O site estava fora do ar quando verificamos.'];
            foreach ($audit->findings->pluck('type')->unique() as $type) {
                if (isset($labels[$type]) && count($out) < 6) {
                    $out[] = ['kind' => 'gap', 'text' => $labels[$type], 'hook' => strtolower(rtrim($labels[$type], '.'))];
                }
            }
        }

        return array_slice($out, 0, 5);
    }

    /** Frase de abertura prudente (ate 2 achados: um bom e um ponto de melhoria), ou null quando nao ha dados. */
    public static function hook(Company $company): ?string
    {
        $findings = self::findings($company);
        $good = collect($findings)->firstWhere('kind', 'good');
        $gap = collect($findings)->firstWhere('kind', 'gap');
        $parts = array_values(array_filter([$good['hook'] ?? null, $gap['hook'] ?? null]));

        return $parts === [] ? null : implode(' e ', $parts);
    }
}
