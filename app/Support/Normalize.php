<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Normalizacao usada na deduplicacao de empresas. */
final class Normalize
{
    /** Dominio sem esquema, "www." e caminho. Retorna null se nao houver. */
    public static function domain(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'http://'.$url;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = strtolower($host);

        return preg_replace('/^www\./', '', $host) ?: null;
    }

    /** Somente digitos; remove o DDI 55 quando o numero tem 12 ou 13 digitos. */
    public static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || $digits === null) {
            return null;
        }
        if (in_array(strlen($digits), [12, 13], true) && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    /** CNPJ com 14 digitos ou null. */
    public static function cnpj(?string $cnpj): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $cnpj);

        return is_string($digits) && strlen($digits) === 14 ? $digits : null;
    }

    /** Texto minusculo, sem acentos e sem pontuacao (comparacao de nomes/enderecos). */
    public static function text(?string $text): string
    {
        $ascii = Str::lower(Str::ascii((string) $text));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }
}
