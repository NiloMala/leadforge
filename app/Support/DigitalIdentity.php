<?php

namespace App\Support;

/** Normalizacao dos dados de identidade digital informados por agentes externos. */
final class DigitalIdentity
{
    /** Dominios que NAO sao site proprio: redes sociais, link-na-bio, WhatsApp e diretorios. */
    private const NOT_OWN_SITE = [
        'instagram.com', 'facebook.com', 'fb.com', 'fb.me', 'm.facebook.com', 'linktr.ee', 'linktree.com', 'beacons.ai', 'bio.site', 'bio.link',
        'wa.me', 'api.whatsapp.com', 'whatsapp.com', 'tiktok.com', 'youtube.com', 'youtu.be', 'twitter.com', 'x.com', 'linkedin.com',
        'ifood.com.br', 'doctoralia.com.br', 'google.com', 'goo.gl', 'maps.app.goo.gl', 'g.page', 'sites.google.com', 'canva.site', 'linkin.bio',
    ];

    /** @return array{0:?string,1:?string} [website a gravar, tipo do site] */
    public static function classifySite(?string $url): array
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '') {
            return [null, null];
        }
        $domain = Normalize::domain($url);
        if ($domain === null) {
            return [null, null];
        }
        foreach (self::NOT_OWN_SITE as $bad) {
            if ($domain === $bad || str_ends_with($domain, '.'.$bad)) {
                return [null, 'rede_social'];
            }
        }

        return [$url, 'proprio'];
    }

    /** "@clinica", "instagram.com/clinica/" ou "https://www.instagram.com/clinica?igsh=..." -> "@clinica". */
    public static function instagramHandle(?string $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return null;
        }
        if (preg_match('~instagram\.com/([A-Za-z0-9._]+)~i', $value, $m)) {
            $value = $m[1];
        }
        $value = ltrim($value, '@');

        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $value) ? '@'.$value : null;
    }

    /** @param mixed $items @return list<string> */
    public static function specialties(mixed $items): array
    {
        $list = is_array($items) ? $items : (is_string($items) ? preg_split('/[;,\n]+/', $items) : []);

        return collect($list)->map(fn ($s) => is_string($s) ? trim($s) : '')->filter()->map(fn ($s) => mb_substr($s, 0, 80))->unique()->take(10)->values()->all();
    }

    /** @param mixed $items @return list<array{tipo:string,url:string}> */
    public static function channels(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return collect($items)->map(function ($c) {
            $tipo = is_array($c) ? trim((string) ($c['tipo'] ?? '')) : '';
            $url = is_array($c) ? trim((string) ($c['url'] ?? '')) : (is_string($c) ? trim($c) : '');

            return $url === '' ? null : ['tipo' => mb_substr($tipo ?: 'outro', 0, 40), 'url' => mb_substr($url, 0, 300)];
        })->filter()->unique('url')->take(10)->values()->all();
    }
}
