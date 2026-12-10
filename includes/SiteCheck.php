<?php

namespace Rijritme;

/**
 * The "Websitecheck": a few plain checks on this WordPress site. facts() reads WordPress (the PHP check uses
 * core's cached wp_check_php_version(); the trial lesson key uses the moments kept for two minutes, which the
 * dashboard reads too); rows() turns facts into rows and is pure.
 */
final class SiteCheck
{
    public const GOOD = 'good';

    public const WARNING = 'warning';

    public const BAD = 'bad';

    public const UNKNOWN = 'unknown';

    /** Plugin folder (or folder/file) => name shown. */
    public const BACKUP_PLUGINS = [
        'updraftplus' => 'UpdraftPlus',
        'backwpup' => 'BackWPup',
        'duplicator' => 'Duplicator',
        'duplicator-pro' => 'Duplicator Pro',
        'all-in-one-wp-migration' => 'All-in-One WP Migration',
        'blogvault-real-time-backup' => 'BlogVault',
        'jetpack-backup' => 'Jetpack VaultPress Backup',
        'vaultpress' => 'VaultPress',
        'wpvivid-backuprestore' => 'WPvivid',
        'backupbuddy' => 'Solid Backups',
        'boldgrid-backup' => 'Total Upkeep',
        'backupwordpress' => 'BackUpWordPress',
        'xcloner-backup-and-restore' => 'XCloner',
        'backup-backup' => 'Backup Migration',
        'wp-time-capsule' => 'WP Time Capsule',
    ];

    public const SECURITY_PLUGINS = [
        'wordfence' => 'Wordfence',
        'sucuri-scanner' => 'Sucuri Security',
        'better-wp-security' => 'Solid Security',
        'ithemes-security-pro' => 'Solid Security Pro',
        'all-in-one-wp-security-and-firewall' => 'All-In-One Security',
        'jetpack-protect' => 'Jetpack Protect',
        'wp-defender' => 'Defender',
        'defender-security' => 'Defender',
        'malcare-security' => 'MalCare',
        'wp-simple-firewall' => 'Shield Security',
        'ninjafirewall' => 'NinjaFirewall',
        'patchstack' => 'Patchstack',
        'secupress' => 'SecuPress',
        'block-bad-queries' => 'BBQ Firewall',
        'imunify-security' => 'Imunify Security',
    ];

    /** Cron events later than this are "behind" (orange) or "far behind" (red), in minutes. */
    public const CRON_LATE = 15;

    public const CRON_FAR_BEHIND = 60;

    /** From this many waiting plugin and theme updates the row turns red. */
    public const MANY_UPDATES = 5;

    /** @return array<string, mixed> */
    public static function facts(): array
    {
        if (! function_exists('get_core_updates') && defined('ABSPATH') && is_readable(ABSPATH.'wp-admin/includes/update.php')) {
            require_once ABSPATH.'wp-admin/includes/update.php';
        }
        if (! function_exists('wp_check_php_version') && defined('ABSPATH') && is_readable(ABSPATH.'wp-admin/includes/misc.php')) {
            require_once ABSPATH.'wp-admin/includes/misc.php';
        }

        $state = Store::get();
        $dateFormat = get_option('date_format').' '.get_option('time_format');
        // Asked first: a call with a key that Rijritme refuses changes the key state.
        $trialState = Settings::url() !== '' ? TrialLessons::offer()['state'] : TrialLessons::STATE_UNCONFIGURED;

        return [
            'trial_key' => [
                'configured' => Settings::url() !== '',
                'module_on' => $trialState === TrialLessons::STATE_OK,
                'hint' => Settings::siteKeyHint(),
                'refused' => Settings::siteKey() !== '' && TrialLessons::keyState() === TrialLessons::KEY_REFUSED,
            ],
            'planner' => [
                'configured' => Settings::url() !== '',
                'has_prices' => $state['data'] !== null,
                'switched_off' => $state['data'] === null && $state['fetched_at'] > 0 && $state['error'] !== null,
                'stale' => Refresher::isStale(),
                'error' => $state['error'],
                'fetched' => $state['fetched_at'] > 0 ? wp_date($dateFormat, $state['fetched_at']) : '',
            ],
            'core' => self::coreFacts(),
            'updates' => self::updateCounts(),
            'php' => [
                'version' => PHP_VERSION,
                'check' => function_exists('wp_check_php_version') ? wp_check_php_version() : false,
            ],
            'https' => function_exists('wp_is_using_https') ? wp_is_using_https() : strpos((string) home_url(), 'https://') === 0,
            'backup' => self::activePlugin(self::BACKUP_PLUGINS),
            'security' => self::activePlugin(self::SECURITY_PLUGINS),
            'cron' => [
                'disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,
                'late_minutes' => self::cronLateMinutes(),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $facts
     * @return list<array{key: string, status: string, title: string, text: string, action: ?array{url: string, label: string}, hosting: bool}>
     */
    public static function rows(array $facts): array
    {
        $trialKey = isset($facts['trial_key']) ? self::trialKeyRow($facts['trial_key']) : null;

        return array_merge([self::plannerRow($facts['planner'])], $trialKey !== null ? [$trialKey] : [], [
            self::coreRow($facts['core']),
            self::updatesRow($facts['updates']),
            self::phpRow($facts['php']),
            self::httpsRow((bool) $facts['https']),
            self::backupRow($facts['backup']),
            self::securityRow($facts['security']),
            self::cronRow($facts['cron']),
        ]);
    }

    /** True when at least one row is orange or red. */
    public static function needsAttention(array $rows): bool
    {
        foreach ($rows as $row) {
            if ($row['status'] === self::BAD || $row['status'] === self::WARNING) {
                return true;
            }
        }

        return false;
    }

    /** The first red row, else the first orange row, else null. */
    public static function mostImportant(array $rows): ?array
    {
        foreach ([self::BAD, self::WARNING] as $status) {
            foreach ($rows as $row) {
                if ($row['status'] === $status) {
                    return $row;
                }
            }
        }

        return null;
    }

    private static function plannerRow(array $planner): array
    {
        $title = __('Koppeling met Rijritme', 'rijritme');
        $settings = ['url' => Admin::settingsUrl(), 'label' => __('Naar de instellingen', 'rijritme')];

        if (! $planner['configured']) {
            return self::row('planner', self::BAD, $title, __('Nog niet gekoppeld. Vul het adres van je Rijritme-omgeving in bij de instellingen.', 'rijritme'), $settings);
        }
        if ($planner['switched_off']) {
            return self::row('planner', self::WARNING, $title, __('Gekoppeld, maar Prijzen op je website staat uit in Rijritme. Zet het aan in Rijritme onder Instellingen, Modules.', 'rijritme'));
        }
        if ($planner['stale'] || ! $planner['has_prices']) {
            $text = $planner['fetched'] === ''
                ? __('Er zijn nog geen prijzen opgehaald. Controleer het adres en klik op Nu verversen.', 'rijritme')
                : sprintf(__('De prijzen zijn sinds %s niet bijgewerkt. Klik op Nu verversen bij de instellingen.', 'rijritme'), $planner['fetched']);

            return self::row('planner', self::BAD, $title, $text, $settings);
        }
        if ($planner['error'] !== null) {
            return self::row('planner', self::WARNING, $title, sprintf(__('Het laatste ophalen lukte niet; je site toont de prijzen van %s. Klik op Nu verversen bij de instellingen.', 'rijritme'), $planner['fetched']), $settings);
        }

        return self::row('planner', self::GOOD, $title, sprintf(__('Gekoppeld. De prijzen zijn bijgewerkt op %s.', 'rijritme'), $planner['fetched']));
    }

    /**
     * Only with an address: red when Rijritme refuses the key, orange when the trial lesson planner is on
     * without a key (all visitors then share the site's 10 requests a day), green with a key.
     *
     * @param array{configured: bool, module_on: bool, hint: string, refused: bool} $trial
     */
    private static function trialKeyRow(array $trial): ?array
    {
        $title = __('Proefles-sleutel', 'rijritme');
        $settings = ['url' => Admin::settingsUrl(), 'label' => __('Naar de instellingen', 'rijritme')];

        if (! $trial['configured']) {
            return null;
        }
        if ($trial['refused']) {
            return self::row('trial_key', self::BAD, $title, __('Rijritme herkent de sleutel niet, dus alle bezoekers delen weer 10 aanvragen per dag. Maak in Rijritme een nieuwe sleutel (Instellingen, Agenda, Proeflesplanner) en plak die bij de instellingen.', 'rijritme'), $settings);
        }
        if ($trial['hint'] !== '') {
            return self::row('trial_key', self::GOOD, $title, sprintf(__('De sleutel is ingesteld (eindigt op %s). Aanvragen tellen per bezoeker.', 'rijritme'), $trial['hint']));
        }
        if ($trial['module_on']) {
            return self::row('trial_key', self::WARNING, $title, __('Nog geen sleutel, dus alle bezoekers delen 10 aanvragen per dag. Maak de sleutel in Rijritme onder Instellingen, Agenda, Proeflesplanner en plak hem bij de instellingen.', 'rijritme'), $settings);
        }

        return null;
    }

    /** @param array{current: bool, version: string, latest: string}|null $core */
    private static function coreRow(?array $core): array
    {
        $title = __('WordPress', 'rijritme');
        if ($core === null) {
            return self::row('core', self::UNKNOWN, $title, __('Nog niet bekend. WordPress kijkt vanzelf of er een nieuwe versie is.', 'rijritme'));
        }
        if ($core['current']) {
            return self::row('core', self::GOOD, $title, sprintf(__('WordPress %s is de nieuwste versie.', 'rijritme'), $core['version']));
        }

        return self::row('core', self::WARNING, $title, sprintf(__('Er is een nieuwe versie (%1$s, je hebt %2$s). Werk WordPress bij via Updates.', 'rijritme'), $core['latest'], $core['version']), self::updatesAction(), true);
    }

    /** @param array{plugins: int, themes: int}|null $updates */
    private static function updatesRow(?array $updates): array
    {
        $title = __('Plugins en thema\'s', 'rijritme');
        if ($updates === null) {
            return self::row('updates', self::UNKNOWN, $title, __('Nog niet bekend. WordPress kijkt vanzelf of er updates zijn.', 'rijritme'));
        }

        $count = $updates['plugins'] + $updates['themes'];
        if ($count === 0) {
            return self::row('updates', self::GOOD, $title, __('Alles is bijgewerkt.', 'rijritme'));
        }

        $text = sprintf(_n('%d update wacht. Werk hem bij via Updates.', '%d updates wachten. Werk ze bij via Updates.', $count, 'rijritme'), $count);

        return self::row('updates', $count >= self::MANY_UPDATES ? self::BAD : self::WARNING, $title, $text, self::updatesAction(), true);
    }

    /** @param array{version: string, check: array|false} $php */
    private static function phpRow(array $php): array
    {
        $title = __('PHP-versie', 'rijritme');
        $check = $php['check'];
        $version = self::shortVersion($php['version']);

        if (! is_array($check) || ! isset($check['recommended_version'])) {
            return self::row('php', self::UNKNOWN, $title, sprintf(__('Je site draait op PHP %s. We konden niet nagaan of die versie nog goed is.', 'rijritme'), $version));
        }

        $recommended = (string) $check['recommended_version'];
        if (empty($check['is_secure']) || empty($check['is_acceptable'])) {
            return self::row('php', self::BAD, $title, sprintf(__('PHP %1$s krijgt geen beveiligingsupdates meer. Vraag je hosting om PHP %2$s of hoger.', 'rijritme'), $version, $recommended), null, true);
        }
        if (empty($check['is_supported']) || ! empty($check['is_lower_than_future_minimum'])) {
            return self::row('php', self::WARNING, $title, sprintf(__('PHP %1$s is verouderd. Vraag je hosting om PHP %2$s of hoger.', 'rijritme'), $version, $recommended), null, true);
        }

        return self::row('php', self::GOOD, $title, sprintf(__('PHP %s is een goede versie.', 'rijritme'), $version));
    }

    private static function httpsRow(bool $https): array
    {
        $title = __('Beveiligde verbinding (https)', 'rijritme');

        return $https
            ? self::row('https', self::GOOD, $title, __('Je site gebruikt https.', 'rijritme'))
            : self::row('https', self::BAD, $title, __('Je site gebruikt geen https, dus browsers tonen "Niet veilig". Vraag je hosting om een SSL-certificaat.', 'rijritme'), null, true);
    }

    private static function backupRow(?string $plugin): array
    {
        $title = __('Back-ups', 'rijritme');

        return $plugin !== null
            ? self::row('backup', self::GOOD, $title, sprintf(__('%s is actief. Kijk af en toe of de back-ups lukken.', 'rijritme'), $plugin))
            : self::row('backup', self::WARNING, __('Back-ups: onbekend', 'rijritme'), __('We zien geen back-upplugin. Vraag je hosting of zij elke dag een back-up maken.', 'rijritme'), null, true);
    }

    private static function securityRow(?string $plugin): array
    {
        $title = __('Beveiliging', 'rijritme');

        return $plugin !== null
            ? self::row('security', self::GOOD, $title, sprintf(__('%s is actief.', 'rijritme'), $plugin))
            : self::row('security', self::WARNING, __('Beveiliging: onbekend', 'rijritme'), __('We zien geen beveiligingsplugin. Vraag je hosting hoe je site tegen hackers en malware beschermd is.', 'rijritme'), null, true);
    }

    /** @param array{disabled: bool, late_minutes: int} $cron */
    private static function cronRow(array $cron): array
    {
        $title = __('Geplande taken (WP-Cron)', 'rijritme');
        $late = $cron['late_minutes'];

        if ($late > self::CRON_FAR_BEHIND) {
            return self::row('cron', self::BAD, $title, __('Geplande taken lopen meer dan een uur achter, ook het bijwerken van je prijzen. Vraag je hosting om wp-cron.php elke vijf minuten te laten draaien.', 'rijritme'), null, true);
        }
        if ($late > self::CRON_LATE) {
            return self::row('cron', self::WARNING, $title, sprintf(__('Geplande taken lopen %d minuten achter. Vraag je hosting om wp-cron.php elke vijf minuten te laten draaien.', 'rijritme'), $late), null, true);
        }

        return self::row('cron', self::GOOD, $title, $cron['disabled']
            ? __('Geplande taken lopen op tijd, via je hosting.', 'rijritme')
            : __('Geplande taken lopen op tijd.', 'rijritme'));
    }

    /** @return array{current: bool, version: string, latest: string}|null */
    private static function coreFacts(): ?array
    {
        $transient = get_site_transient('update_core');
        if (! is_object($transient) || ! isset($transient->updates) || ! is_array($transient->updates)) {
            return null;
        }

        $version = (string) get_bloginfo('version');
        foreach ($transient->updates as $update) {
            if (is_object($update) && ($update->response ?? '') === 'upgrade' && version_compare((string) ($update->current ?? ''), $version, '>')) {
                return ['current' => false, 'version' => $version, 'latest' => (string) $update->current];
            }
        }

        return ['current' => true, 'version' => $version, 'latest' => $version];
    }

    /** @return array{plugins: int, themes: int}|null */
    private static function updateCounts(): ?array
    {
        $plugins = get_site_transient('update_plugins');
        $themes = get_site_transient('update_themes');
        if (! is_object($plugins) && ! is_object($themes)) {
            return null;
        }

        return [
            'plugins' => is_object($plugins) && isset($plugins->response) && is_array($plugins->response) ? count($plugins->response) : 0,
            'themes' => is_object($themes) && isset($themes->response) && is_array($themes->response) ? count($themes->response) : 0,
        ];
    }

    /**
     * @param array<string, string> $known folder => name
     */
    public static function activePlugin(array $known, ?array $active = null): ?string
    {
        if ($active === null) {
            $active = (array) get_option('active_plugins', []);
            if (function_exists('is_multisite') && is_multisite()) {
                $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
            }
        }

        foreach ($active as $file) {
            $folder = strtok((string) $file, '/');
            if (isset($known[$folder])) {
                return $known[$folder];
            }
        }

        return null;
    }

    /** How late the most overdue cron event is, in whole minutes. */
    public static function cronLateMinutes(?array $crons = null, ?int $now = null): int
    {
        $crons = $crons ?? (function_exists('_get_cron_array') ? (array) _get_cron_array() : []);
        $now = $now ?? time();
        $oldest = null;
        foreach (array_keys($crons) as $timestamp) {
            if (is_numeric($timestamp) && ($oldest === null || (int) $timestamp < $oldest)) {
                $oldest = (int) $timestamp;
            }
        }

        return $oldest === null || $oldest >= $now ? 0 : intdiv($now - $oldest, 60);
    }

    private static function shortVersion(string $version): string
    {
        return preg_match('/^(\d+\.\d+(?:\.\d+)?)/', $version, $m) ? $m[1] : $version;
    }

    private static function updatesAction(): array
    {
        return ['url' => admin_url('update-core.php'), 'label' => __('Naar Updates', 'rijritme')];
    }

    /** @param array{url: string, label: string}|null $action */
    private static function row(string $key, string $status, string $title, string $text, ?array $action = null, bool $hosting = false): array
    {
        return ['key' => $key, 'status' => $status, 'title' => $title, 'text' => $text, 'action' => $action, 'hosting' => $hosting];
    }
}
