<?php

namespace Rijritme;

/**
 * Fetches the price list from Rijritme in the background (WP-Cron) with If-None-Match, so an
 * unchanged list costs a 304 without body. Page views never wait for Rijritme, except once when
 * no list has ever been fetched.
 */
final class Refresher
{
    public const HOOK = 'rijritme_refresh';

    public const LOCK = 'rijritme_refresh_lock';

    /** After this, admins see a notice that the prices are not being refreshed. */
    public const STALE_AFTER = 7 * 86400;

    /** A failing first fetch from a page view is retried at most this often. */
    public const FIRST_FETCH_RETRY = 300;

    public const RESULT_UPDATED = 'updated';

    public const RESULT_UNCHANGED = 'unchanged';

    public const RESULT_DISABLED = 'disabled';

    public const RESULT_ERROR = 'error';

    public const RESULT_SKIPPED = 'skipped';

    /** @var bool */
    private static $firstFetchTried = false;

    /** WP-Cron entry point; do_action() would pass an empty string as first argument to refresh(). */
    public static function cron(): void
    {
        self::refresh(10);
    }

    public static function refresh(int $timeout = 5): string
    {
        $endpoint = Settings::endpoint();
        if ($endpoint === '' || get_transient(self::LOCK)) {
            return self::RESULT_SKIPPED;
        }

        set_transient(self::LOCK, 1, 60);

        try {
            return self::fetch($endpoint, max(1, $timeout));
        } finally {
            delete_transient(self::LOCK);
        }
    }

    /** Called from a shortcode: fetch once synchronously when there has never been a list. */
    public static function maybeFirstFetch(): void
    {
        if (self::$firstFetchTried) {
            return;
        }
        self::$firstFetchTried = true;

        $state = Store::get();
        if ($state['data'] !== null || $state['fetched_at'] > 0 || time() - $state['checked_at'] < self::FIRST_FETCH_RETRY) {
            return;
        }

        self::refresh(3);
    }

    public static function resetForTests(): void
    {
        self::$firstFetchTried = false;
    }

    public static function isStale(): bool
    {
        $state = Store::get();
        if (Settings::url() === '') {
            return false;
        }

        return $state['fetched_at'] === 0
            ? $state['checked_at'] > 0 && $state['error'] !== null
            : time() - $state['fetched_at'] > self::STALE_AFTER;
    }

    private static function fetch(string $endpoint, int $timeout): string
    {
        $state = Store::get();
        $headers = ['Accept' => 'application/json'];
        if ($state['etag'] !== null && $state['data'] !== null) {
            $headers['If-None-Match'] = $state['etag'];
        }

        $response = wp_remote_get($endpoint, [
            'timeout' => $timeout,
            'redirection' => 2,
            'headers' => $headers,
            'user-agent' => 'Rijritme-WordPress/'.RIJRITME_VERSION,
            'limit_response_size' => 512 * 1024,
        ]);

        $state['checked_at'] = time();

        if (is_wp_error($response)) {
            return self::fail($state, sprintf(__('Rijritme is niet bereikbaar: %s', 'rijritme'), $response->get_error_message()));
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);

        if ($code === 304) {
            Store::put(array_merge($state, ['fetched_at' => time(), 'error' => null]));

            return self::RESULT_UNCHANGED;
        }

        if ($code === 404 && self::isSwitchedOff($body)) {
            $hadPrices = $state['data'] !== null;
            Store::put(array_merge($state, [
                'data' => null,
                'etag' => null,
                'fetched_at' => time(),
                'error' => __('Prijzen op je website staan uit in Rijritme. Zet de module aan in Instellingen → Modules.', 'rijritme'),
            ]));

            if ($hadPrices) {
                self::changed(null);
            }

            return self::RESULT_DISABLED;
        }

        if ($code !== 200) {
            return self::fail($state, sprintf(__('Rijritme gaf een fout (HTTP %d). Klopt het adres?', 'rijritme'), $code));
        }

        $data = self::validate(json_decode($body, true));
        if ($data === null) {
            return self::fail($state, __('Het antwoord van Rijritme is niet te lezen. Klopt het adres?', 'rijritme'));
        }

        $etag = wp_remote_retrieve_header($response, 'etag');
        $changed = $state['data'] !== $data;

        Store::put(array_merge($state, [
            'data' => $data,
            'etag' => is_string($etag) && $etag !== '' ? $etag : null,
            'fetched_at' => time(),
            'error' => null,
        ]));

        if ($changed) {
            self::changed($data);
        }

        return $changed ? self::RESULT_UPDATED : self::RESULT_UNCHANGED;
    }

    /** Keeps the old list: the site goes on showing the last prices. */
    private static function fail(array $state, string $message): string
    {
        Store::put(array_merge($state, ['error' => $message]));

        return self::RESULT_ERROR;
    }

    private static function changed(?array $data): void
    {
        CachePurger::purge();
        do_action('rijritme_prices_changed', $data);
    }

    /** Rijritme answers 404 with this JSON when the module is off; any other 404 is treated as an error. */
    private static function isSwitchedOff(string $body): bool
    {
        $json = json_decode($body, true);

        return is_array($json) && isset($json['message']) && count($json) === 1;
    }

    /** @return array{school: array{name: string}, currency: string, vat_included: bool, packages: list<array<string, mixed>>}|null */
    public static function validate($json): ?array
    {
        if (! is_array($json) || ($json['version'] ?? null) !== 1 || ! isset($json['packages']) || ! is_array($json['packages'])) {
            return null;
        }

        $packages = [];
        foreach ($json['packages'] as $package) {
            if (! is_array($package)
                || ! isset($package['slug'], $package['name'], $package['total_cents'])
                || ! is_string($package['slug']) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $package['slug'])
                || ! is_string($package['name']) || ! is_int($package['total_cents'])) {
                continue;
            }

            $packages[] = [
                'slug' => $package['slug'],
                'name' => $package['name'],
                'description' => is_string($package['description'] ?? null) ? $package['description'] : $package['name'],
                'hours' => is_int($package['hours'] ?? null) || is_float($package['hours'] ?? null) ? (float) $package['hours'] : null,
                'total_cents' => $package['total_cents'],
                'cbr_cents' => is_int($package['cbr_cents'] ?? null) ? $package['cbr_cents'] : 0,
                'hourly_rate_cents' => is_int($package['hourly_rate_cents'] ?? null) ? $package['hourly_rate_cents'] : null,
            ];
        }

        return [
            'school' => ['name' => is_string($json['school']['name'] ?? null) ? $json['school']['name'] : ''],
            'currency' => is_string($json['currency'] ?? null) ? $json['currency'] : 'EUR',
            'vat_included' => (bool) ($json['vat_included'] ?? true),
            'packages' => $packages,
        ];
    }
}
