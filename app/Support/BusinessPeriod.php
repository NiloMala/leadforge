<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * Periodo de relatorios no fuso do negocio (config leadforge.timezone, padrao America/Sao_Paulo).
 * O banco guarda UTC; o navegador envia datas locais (YYYY-MM-DD). Sem esta conversao, depois das 21h em
 * Brasilia a data local e anterior a data UTC e os registros do dia ficam fora do periodo.
 */
final class BusinessPeriod
{
    public static function timezone(): string
    {
        return (string) config('leadforge.timezone', 'America/Sao_Paulo');
    }

    /**
     * Limites em UTC (para consultar o banco). Padrao: ultimos $defaultDays dias ate o fim de hoje (fuso do negocio).
     *
     * @return array{0:Carbon,1:Carbon}
     */
    public static function fromRequest(Request $request, int $defaultDays = 29): array
    {
        $tz = self::timezone();
        $to = $request->query('to')
            ? Carbon::createFromFormat('Y-m-d', (string) $request->query('to'), $tz)->endOfDay()
            : Carbon::now($tz)->endOfDay();
        $from = $request->query('from')
            ? Carbon::createFromFormat('Y-m-d', (string) $request->query('from'), $tz)->startOfDay()
            : $to->copy()->subDays($defaultDays)->startOfDay();

        return [$from->setTimezone('UTC'), $to->setTimezone('UTC')];
    }

    /** Data (YYYY-MM-DD) de um limite UTC, no fuso do negocio, para devolver ao cliente. */
    public static function date(CarbonInterface $utc): string
    {
        return $utc->copy()->setTimezone(self::timezone())->toDateString();
    }
}
