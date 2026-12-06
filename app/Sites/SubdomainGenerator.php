<?php

namespace App\Sites;

use App\Models\Site;
use Illuminate\Support\Str;

final class SubdomainGenerator
{
    public const PATTERN = '/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/';

    public static function isReserved(string $subdomain): bool
    {
        return in_array($subdomain, config('leadforge.sites.reserved_subdomains', []), true);
    }

    public static function isAvailable(string $subdomain): bool
    {
        return preg_match(self::PATTERN, $subdomain) === 1
            && ! self::isReserved($subdomain)
            && ! Site::withoutGlobalScopes()->where('subdomain', $subdomain)->exists();
    }

    public static function generate(string $name, ?string $city = null): string
    {
        $base = Str::slug(Str::limit($name, 30, ''));
        $base = trim(substr($base, 0, 32), '-');
        if (strlen($base) < 3) {
            $base = 'empresa';
        }

        $candidates = [$base];
        if ($city) {
            $candidates[] = substr($base, 0, 24).'-'.substr(Str::slug($city), 0, 12);
        }
        foreach ($candidates as $candidate) {
            $candidate = trim($candidate, '-');
            if (self::isAvailable($candidate)) {
                return $candidate;
            }
        }
        do {
            $candidate = substr($base, 0, 32).'-'.Str::lower(Str::random(5));
        } while (! self::isAvailable($candidate));

        return $candidate;
    }
}
