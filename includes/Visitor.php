<?php

namespace Rijritme;

/**
 * The visitor's IP address, for the plugin's own per-visitor limit and, with a key, for the planner
 * (X-Rijritme-Visitor-Ip). REMOTE_ADDR, unless the site admin ticked that the site is behind a proxy or CDN:
 * then the first public address in X-Forwarded-For, because REMOTE_ADDR is the proxy's.
 */
final class Visitor
{
    /** @param array<string, mixed>|null $server */
    public static function ip(?array $server = null, ?bool $behindProxy = null): string
    {
        $server = $server ?? $_SERVER;
        $behindProxy = $behindProxy ?? Settings::behindProxy();

        if ($behindProxy) {
            foreach (explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')) as $part) {
                $ip = trim($part);
                if (self::isPublic($ip)) {
                    return $ip;
                }
            }
        }

        $remote = trim((string) ($server['REMOTE_ADDR'] ?? ''));

        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : '';
    }

    public static function isPublic(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
