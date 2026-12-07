<?php

namespace Rijritme;

/** Settings → Rijritme: address, refresh interval, cents, status, the shortcodes per package and "Nu verversen". */
final class Admin
{
    public const PAGE = 'rijritme';

    public const REFRESH_ACTION = 'rijritme_refresh_now';

    public static function boot(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_init', [self::class, 'registerSetting']);
        add_action('admin_post_'.self::REFRESH_ACTION, [self::class, 'refreshNow']);
        add_action('admin_notices', [self::class, 'staleNotice']);
        add_action('add_option_'.Settings::OPTION, [self::class, 'settingsAdded'], 10, 2);
        add_action('update_option_'.Settings::OPTION, [self::class, 'settingsChanged'], 10, 2);
        add_filter('plugin_action_links_'.plugin_basename(RIJRITME_FILE), [self::class, 'actionLinks']);
    }

    public static function menu(): void
    {
        add_options_page(__('Rijritme prijzen', 'rijritme'), __('Rijritme', 'rijritme'), 'manage_options', self::PAGE, [self::class, 'render']);
    }

    public static function registerSetting(): void
    {
        register_setting(self::PAGE, Settings::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [self::class, 'sanitize'],
            'default' => [],
        ]);
    }

    /** @param mixed $input */
    public static function sanitize($input): array
    {
        $current = Settings::all();
        $input = is_array($input) ? $input : [];

        $url = Settings::normaliseUrl((string) ($input['url'] ?? ''));
        if ($url === null) {
            add_settings_error(self::PAGE, 'url', __('Vul het adres van je Rijritme-omgeving in, bijvoorbeeld https://agenda.jouwrijschool.nl. Alleen https is toegestaan.', 'rijritme'));
            $url = $current['url'];
        }

        $interval = (string) ($input['interval'] ?? 'hourly');
        $cents = (string) ($input['cents'] ?? 'always');

        return [
            'url' => $url,
            'interval' => in_array($interval, Settings::INTERVALS, true) ? $interval : 'hourly',
            'cents' => in_array($cents, Settings::CENTS_MODES, true) ? $cents : 'always',
        ];
    }

    /** @param mixed $option */
    public static function settingsAdded($option, $value): void
    {
        self::settingsChanged([], $value);
    }

    /** A new address starts with an empty list and fetches straight away, so the admin sees the result. */
    public static function settingsChanged($old, $new): void
    {
        $old = is_array($old) ? $old : [];
        $new = is_array($new) ? $new : [];

        if (($old['url'] ?? '') !== ($new['url'] ?? '')) {
            Store::clear();
            Plugin::reschedule();
            if (($new['url'] ?? '') !== '') {
                Refresher::refresh(5);
            }

            return;
        }

        if (($old['interval'] ?? '') !== ($new['interval'] ?? '')) {
            Plugin::reschedule();
        }

        if (($old['cents'] ?? '') !== ($new['cents'] ?? '')) {
            CachePurger::purge();
        }
    }

    public static function refreshNow(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Je hebt geen toegang tot deze pagina.', 'rijritme'), '', ['response' => 403]);
        }
        check_admin_referer(self::REFRESH_ACTION);

        $result = Refresher::refresh(10);

        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'rijritme_result' => $result], admin_url('options-general.php')));
        exit;
    }

    public static function staleNotice(): void
    {
        if (! current_user_can('manage_options') || ! Refresher::isStale()) {
            return;
        }

        $state = Store::get();
        $message = $state['fetched_at'] === 0
            ? __('Rijritme prijzen: er zijn nog geen prijzen opgehaald.', 'rijritme')
            : sprintf(__('Rijritme prijzen: de prijzen zijn sinds %s niet bijgewerkt. Je website toont de laatst opgehaalde prijzen.', 'rijritme'), wp_date(get_option('date_format'), $state['fetched_at']));

        printf(
            '<div class="notice notice-warning"><p>%s %s <a href="%s">%s</a></p></div>',
            esc_html($message),
            esc_html((string) $state['error']),
            esc_url(admin_url('options-general.php?page='.self::PAGE)),
            esc_html__('Naar de instellingen', 'rijritme')
        );
    }

    public static function actionLinks(array $links): array
    {
        array_unshift($links, '<a href="'.esc_url(admin_url('options-general.php?page='.self::PAGE)).'">'.esc_html__('Instellingen', 'rijritme').'</a>');

        return $links;
    }

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $settings = Settings::all();
        $state = Store::get();
        $packages = Store::packages();
        $option = Settings::OPTION;
        $intervals = [
            'hourly' => __('Elk uur (aanbevolen)', 'rijritme'),
            'twicedaily' => __('Twee keer per dag', 'rijritme'),
            'daily' => __('Eén keer per dag', 'rijritme'),
        ];
        $centsModes = [
            'always' => __('Altijd met centen (€ 75,00)', 'rijritme'),
            'auto' => __('Zonder ,00 bij ronde bedragen (€ 75, maar € 74,65)', 'rijritme'),
        ];
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Rijritme prijzen', 'rijritme'); ?></h1>
            <?php self::resultNotice(); settings_errors(self::PAGE); ?>
            <p><?php echo esc_html__('Toon de prijzen van je pakketten uit Rijritme op je website. De plugin haalt de prijzen op de achtergrond op en bewaart ze hier; bezoekers wachten nooit op Rijritme.', 'rijritme'); ?></p>

            <form method="post" action="options.php">
                <?php settings_fields(self::PAGE); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="rijritme-url"><?php echo esc_html__('Adres van Rijritme', 'rijritme'); ?></label></th>
                        <td>
                            <input type="text" inputmode="url" autocomplete="off" spellcheck="false" id="rijritme-url" class="regular-text code" name="<?php echo esc_attr($option); ?>[url]" value="<?php echo esc_attr($settings['url']); ?>" placeholder="https://agenda.jouwrijschool.nl">
                            <p class="description"><?php echo esc_html__('Het adres waarop je inlogt in Rijritme. Je vindt het ook in Rijritme onder Instellingen → Modules → Prijzen op je website.', 'rijritme'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rijritme-interval"><?php echo esc_html__('Prijzen bijwerken', 'rijritme'); ?></label></th>
                        <td>
                            <select id="rijritme-interval" name="<?php echo esc_attr($option); ?>[interval]">
                                <?php foreach ($intervals as $value => $label) { ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($settings['interval'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php } ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rijritme-cents"><?php echo esc_html__('Bedragen', 'rijritme'); ?></label></th>
                        <td>
                            <select id="rijritme-cents" name="<?php echo esc_attr($option); ?>[cents]">
                                <?php foreach ($centsModes as $value => $label) { ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($settings['cents'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php } ?>
                            </select>
                        </td>
                    </tr>
                </table>
                <?php submit_button(__('Opslaan', 'rijritme')); ?>
            </form>

            <?php if ($settings['url'] !== '') { ?>
                <h2><?php echo esc_html__('Status', 'rijritme'); ?></h2>
                <table class="widefat striped" style="max-width:48rem">
                    <tbody>
                        <tr><th scope="row"><?php echo esc_html__('Laatst bijgewerkt', 'rijritme'); ?></th><td><?php echo esc_html($state['fetched_at'] > 0 ? wp_date(get_option('date_format').' '.get_option('time_format'), $state['fetched_at']) : __('Nog niet', 'rijritme')); ?></td></tr>
                        <tr><th scope="row"><?php echo esc_html__('Volgende keer', 'rijritme'); ?></th><td><?php $next = wp_next_scheduled(Refresher::HOOK); echo esc_html($next ? wp_date(get_option('time_format'), $next) : __('Niet ingepland', 'rijritme')); ?></td></tr>
                        <?php if ($state['error'] !== null) { ?>
                            <tr><th scope="row"><?php echo esc_html__('Melding', 'rijritme'); ?></th><td><?php echo esc_html($state['error']); ?></td></tr>
                        <?php } ?>
                    </tbody>
                </table>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:1rem">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::REFRESH_ACTION); ?>">
                    <?php wp_nonce_field(self::REFRESH_ACTION); ?>
                    <?php submit_button(__('Nu verversen', 'rijritme'), 'secondary', 'submit', false); ?>
                </form>

                <h2><?php echo esc_html__('Pakketten en korte codes', 'rijritme'); ?></h2>
                <?php if ($packages === []) { ?>
                    <p><?php echo esc_html__('Er staan nog geen pakketten op de website. Vink in Rijritme bij een pakket "Op website tonen" aan en klik daarna op Nu verversen.', 'rijritme'); ?></p>
                <?php } else { ?>
                    <table class="widefat striped" style="max-width:64rem">
                        <thead><tr><th><?php echo esc_html__('Pakket', 'rijritme'); ?></th><th><?php echo esc_html__('Prijs', 'rijritme'); ?></th><th><?php echo esc_html__('Korte code', 'rijritme'); ?></th></tr></thead>
                        <tbody>
                            <?php foreach ($packages as $package) { ?>
                                <tr>
                                    <td><?php echo esc_html($package['name']); ?></td>
                                    <td><?php echo esc_html(Money::euro($package['total_cents'], Settings::centsMode())); ?></td>
                                    <td><input type="text" readonly class="large-text code" onfocus="this.select()" value="<?php echo esc_attr('['.Shortcodes::PRICE.' pakket="'.$package['slug'].'"]'); ?>"></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                <?php } ?>
            <?php } ?>

            <h2><?php echo esc_html__('Zo gebruik je de korte codes', 'rijritme'); ?></h2>
            <table class="widefat striped" style="max-width:64rem">
                <tbody>
                    <tr><td><code>[rijritme_prijs pakket="startpakket"]</code></td><td><?php echo esc_html__('De prijs van één pakket, inclusief btw.', 'rijritme'); ?></td></tr>
                    <tr><td><code>veld="uurtarief"</code></td><td><?php echo esc_html__('Ook mogelijk: uren, cbr (examenkosten), naam, omschrijving. Standaard: totaal.', 'rijritme'); ?></td></tr>
                    <tr><td><code>centen="nee"</code></td><td><?php echo esc_html__('Laat ,00 weg bij een rond bedrag; centen="ja" toont ze altijd.', 'rijritme'); ?></td></tr>
                    <tr><td><code>standaard="op aanvraag"</code></td><td><?php echo esc_html__('Deze tekst verschijnt als er geen prijs is, bijvoorbeeld als het pakket niet meer op de website staat.', 'rijritme'); ?></td></tr>
                    <tr><td><code>[rijritme_pakketten]</code></td><td><?php echo esc_html__('Alle pakketten als kaarten, in de volgorde uit Rijritme. Met pakketten="proefles,startpakket" kies je welke en in welke volgorde; kop="h2" bepaalt de koptekst; uurtarief="nee" verbergt het uurtarief.', 'rijritme'); ?></td></tr>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function resultNotice(): void
    {
        $result = isset($_GET['rijritme_result']) ? sanitize_key(wp_unslash($_GET['rijritme_result'])) : '';
        $messages = [
            Refresher::RESULT_UPDATED => ['success', __('De prijzen zijn bijgewerkt.', 'rijritme')],
            Refresher::RESULT_UNCHANGED => ['success', __('De prijzen zijn opgehaald; er is niets veranderd.', 'rijritme')],
            Refresher::RESULT_DISABLED => ['warning', __('Prijzen op je website staan uit in Rijritme.', 'rijritme')],
            Refresher::RESULT_ERROR => ['error', __('Ophalen is niet gelukt; je website toont de laatst opgehaalde prijzen.', 'rijritme')],
            Refresher::RESULT_SKIPPED => ['info', __('Er wordt al ververst of er is nog geen adres ingevuld.', 'rijritme')],
        ];

        if (isset($messages[$result])) {
            printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($messages[$result][0]), esc_html($messages[$result][1]));
        }
    }
}
