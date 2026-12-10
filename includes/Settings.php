<?php

namespace Rijritme;

final class Settings
{
    public const OPTION = 'rijritme_settings';

    public const ENDPOINT_PATH = '/api/v1/prijzen';

    public const TRIAL_PATH = '/api/v1/proefles';

    /** WP-Cron schedules offered in the settings; hourly keeps a price change within the hour. */
    public const INTERVALS = ['hourly', 'twicedaily', 'daily'];

    /** "always": € 75,00. "auto": € 75 for round amounts, € 74,65 otherwise. */
    public const CENTS_MODES = ['always', 'auto'];

    public const DEFAULTS = ['url' => '', 'interval' => 'hourly', 'cents' => 'always', 'offers' => true, 'trial_page' => 0, 'site_key' => '', 'behind_proxy' => false];

    /** The school's website key from Rijritme (Instellingen, Agenda, Proeflesplanner): 40 letters and digits. */
    public const SITE_KEY_PATTERN = '/^[A-Za-z0-9]{40}$/';

    /** @return array{url: string, interval: string, cents: string, offers: bool, trial_page: int, site_key: string, behind_proxy: bool} */
    public static function all(): array
    {
        $stored = get_option(self::OPTION, []);

        return array_merge(self::DEFAULTS, is_array($stored) ? $stored : []);
    }

    /** Web builders can hide the offers of Rijritme and Hostage; shown by default. */
    public static function showOffers(): bool
    {
        return (bool) apply_filters('rijritme_show_offers', (bool) self::all()['offers']);
    }

    /** The page that holds [rijritme_proefles]; 0 when not chosen. */
    public static function trialPage(): int
    {
        return max(0, (int) self::all()['trial_page']);
    }

    public static function siteKey(): string
    {
        $key = (string) self::all()['site_key'];

        return preg_match(self::SITE_KEY_PATTERN, $key) ? $key : '';
    }

    /** The last four characters, the only part of the key ever shown again. */
    public static function siteKeyHint(): string
    {
        $key = self::siteKey();

        return $key === '' ? '' : substr($key, -4);
    }

    public static function behindProxy(): bool
    {
        return (bool) self::all()['behind_proxy'];
    }

    /** What an admin pastes, without spaces or line breaks. Returns '' for empty input and null when it is no key. */
    public static function normaliseSiteKey(string $raw): ?string
    {
        $key = (string) preg_replace('/\s+/', '', $raw);
        if ($key === '') {
            return '';
        }

        return preg_match(self::SITE_KEY_PATTERN, $key) ? $key : null;
    }

    public static function url(): string
    {
        return (string) self::all()['url'];
    }

    public static function interval(): string
    {
        $interval = self::all()['interval'];

        return in_array($interval, self::INTERVALS, true) ? $interval : 'hourly';
    }

    public static function centsMode(): string
    {
        $mode = self::all()['cents'];

        return in_array($mode, self::CENTS_MODES, true) ? $mode : 'always';
    }

    public static function endpoint(): string
    {
        $url = self::url();

        return $url === '' ? '' : $url.self::ENDPOINT_PATH;
    }

    public static function trialEndpoint(): string
    {
        $url = self::url();

        return $url === '' ? '' : $url.self::TRIAL_PATH;
    }

    /**
     * Reduces what an admin types to scheme://host[:port]. Returns '' for empty input and null when invalid.
     * Plain http is only accepted for local development hosts.
     */
    public static function normaliseUrl(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $raw)) {
            $raw = 'https://'.$raw;
        }

        $parts = parse_url($raw);
        if (! is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);

        if (! preg_match('/^[a-z0-9.-]+$/', $host) && ! preg_match('/^\[[0-9a-f:]+\]$/', $host)) {
            return null;
        }

        if ($scheme !== 'https' && ! ($scheme === 'http' && self::isLocalHost($host))) {
            return null;
        }

        return $scheme.'://'.$host.(isset($parts['port']) ? ':'.(int) $parts['port'] : '');
    }

    private static function isLocalHost(string $host): bool
    {
        return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
            || substr($host, -5) === '.test'
            || substr($host, -10) === '.localhost';
    }
}
