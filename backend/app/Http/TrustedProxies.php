<?php

namespace App\Http;

/** Resuelve el valor de TRUSTED_PROXIES: '*', la palabra «cloudflare» (sus rangos publicados) o una lista de IP/CIDR. */
final class TrustedProxies
{
    /**
     * Rangos de Cloudflare (https://www.cloudflare.com/ips). Revisar de vez en cuando: Cloudflare los publica y cambian muy poco.
     *
     * @var list<string>
     */
    public const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * Cada elemento de la lista puede ser «cloudflare»; devuelve null si no hay proxies que confiar.
     *
     * @return list<string>|string|null
     */
    public static function resolve(?string $value): array|string|null
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if ($value === '*') {
            return '*';
        }

        $proxies = [];
        foreach (explode(',', $value) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            array_push($proxies, ...(strtolower($entry) === 'cloudflare' ? self::CLOUDFLARE : [$entry]));
        }

        return array_values(array_unique($proxies));
    }
}
