<?php

namespace Rijritme;

/**
 * Menu Rijritme: Websitecheck (site check and offers) and Instellingen (address, refresh interval, cents,
 * trial lesson page, offers on or off, status, the shortcodes per package and "Nu verversen").
 */
final class Admin
{
    /** Settings group of register_setting(); also the slug of the Websitecheck (the menu's first page). */
    public const PAGE = 'rijritme';

    public const CHECK_PAGE = 'rijritme';

    public const SETTINGS_PAGE = 'rijritme-instellingen';

    public const REFRESH_ACTION = 'rijritme_refresh_now';

    public static function boot(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_init', [self::class, 'registerSetting']);
        add_action('admin_post_'.self::REFRESH_ACTION, [self::class, 'refreshNow']);
        add_action('admin_notices', [self::class, 'staleNotice']);
        add_action('admin_init', [self::class, 'redirectOldSettingsUrl']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('add_option_'.Settings::OPTION, [self::class, 'settingsAdded'], 10, 2);
        add_action('update_option_'.Settings::OPTION, [self::class, 'settingsChanged'], 10, 2);
        add_filter('plugin_action_links_'.plugin_basename(RIJRITME_FILE), [self::class, 'actionLinks']);
    }

    public static function menu(): void
    {
        add_menu_page(__('Websitecheck', 'rijritme'), __('Rijritme', 'rijritme'), 'manage_options', self::CHECK_PAGE, [self::class, 'renderCheck'], 'dashicons-car', 81);
        add_submenu_page(self::CHECK_PAGE, __('Websitecheck', 'rijritme'), __('Websitecheck', 'rijritme'), 'manage_options', self::CHECK_PAGE, [self::class, 'renderCheck']);
        add_submenu_page(self::CHECK_PAGE, __('Rijritme instellingen', 'rijritme'), __('Instellingen', 'rijritme'), 'manage_options', self::SETTINGS_PAGE, [self::class, 'render']);
    }

    public static function settingsUrl(): string
    {
        return admin_url('admin.php?page='.self::SETTINGS_PAGE);
    }

    public static function checkUrl(): string
    {
        return admin_url('admin.php?page='.self::CHECK_PAGE);
    }

    /** Up to 0.2.0 the settings lived under Settings → Rijritme; old bookmarks land on the new page. */
    public static function redirectOldSettingsUrl(): void
    {
        global $pagenow;
        if ($pagenow === 'options-general.php' && isset($_GET['page']) && $_GET['page'] === self::PAGE && current_user_can('manage_options')) {
            wp_safe_redirect(self::settingsUrl());
            exit;
        }
    }

    /** @param string $hook */
    public static function enqueue($hook): void
    {
        if (in_array($hook, ['index.php', 'toplevel_page_'.self::CHECK_PAGE], true) || strpos((string) $hook, self::SETTINGS_PAGE) !== false) {
            wp_enqueue_style('rijritme-admin', plugins_url('assets/admin.css', RIJRITME_FILE), [], RIJRITME_VERSION);
        }
        if (strpos((string) $hook, self::SETTINGS_PAGE) !== false) {
            wp_enqueue_script('rijritme-admin', plugins_url('assets/admin.js', RIJRITME_FILE), [], RIJRITME_VERSION, true);
        }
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
        $trialPage = absint($input['trial_page'] ?? 0);

        // The key is never printed back: an empty field keeps the stored key.
        $siteKey = Settings::normaliseSiteKey((string) ($current['site_key'] ?? '')) ?? '';
        $typedKey = Settings::normaliseSiteKey((string) ($input['site_key'] ?? ''));
        if (! empty($input['site_key_remove'])) {
            $siteKey = '';
        } elseif ($typedKey === null) {
            add_settings_error(self::PAGE, 'site_key', __('Deze sleutel klopt niet. Kopieer hem opnieuw in Rijritme onder Instellingen, Agenda, Proeflesplanner, met de knop Kopiëren.', 'rijritme'));
        } elseif ($typedKey !== '') {
            $siteKey = $typedKey;
        }

        return [
            'url' => $url,
            'interval' => in_array($interval, Settings::INTERVALS, true) ? $interval : 'hourly',
            'cents' => in_array($cents, Settings::CENTS_MODES, true) ? $cents : 'always',
            'offers' => ! empty($input['offers']),
            'trial_page' => $trialPage > 0 && get_post_type($trialPage) === 'page' ? $trialPage : 0,
            'site_key' => $siteKey,
            'behind_proxy' => ! empty($input['behind_proxy']),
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

        // A new key (or address) is tried at once, so the settings page and the Websitecheck say whether it works.
        if (($old['site_key'] ?? '') !== ($new['site_key'] ?? '') || ($old['url'] ?? '') !== ($new['url'] ?? '')) {
            TrialLessons::forget();
            TrialLessons::forgetKeyState();
            if (($new['url'] ?? '') !== '' && ($new['site_key'] ?? '') !== '') {
                TrialLessons::offer(true);
            }
        }

        if (($old['url'] ?? '') !== ($new['url'] ?? '')) {
            Store::clear();
            TrialLessons::forget();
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

        wp_safe_redirect(add_query_arg('rijritme_result', $result, self::settingsUrl()));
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
            esc_url(self::settingsUrl()),
            esc_html__('Naar de instellingen', 'rijritme')
        );
    }

    public static function actionLinks(array $links): array
    {
        array_unshift($links, '<a href="'.esc_url(self::settingsUrl()).'">'.esc_html__('Instellingen', 'rijritme').'</a>');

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
            <h1><?php echo esc_html__('Rijritme instellingen', 'rijritme'); ?></h1>
            <?php self::resultNotice(); settings_errors(); ?>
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
                    <tr>
                        <th scope="row"><label for="rijritme-trial-page"><?php echo esc_html__('Pagina met het proeflesformulier', 'rijritme'); ?></label></th>
                        <td>
                            <?php
                            wp_dropdown_pages([
                                'name' => $option.'[trial_page]',
                                'id' => 'rijritme-trial-page',
                                'selected' => Settings::trialPage(),
                                'show_option_none' => __('Geen pagina gekozen', 'rijritme'),
                                'option_none_value' => '0',
                            ]);
                            ?>
                            <p class="description"><?php echo esc_html__('De knop bij "Eerstvolgende vrije proefles" gaat naar deze pagina. Zet op die pagina de korte code [rijritme_proefles].', 'rijritme'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rijritme-site-key"><?php echo esc_html__('Sleutel van je rijschool', 'rijritme'); ?></label></th>
                        <td>
                            <?php echo self::siteKeyField($option); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in siteKeyField() ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Proxy of CDN', 'rijritme'); ?></th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr($option); ?>[behind_proxy]" value="1" <?php checked(Settings::behindProxy()); ?>> <?php echo esc_html__('Mijn site staat achter een proxy of CDN', 'rijritme'); ?></label>
                            <p class="description"><?php echo esc_html__('Alleen aanvinken als je site achter bijvoorbeeld Cloudflare staat. De plugin leest het adres van de bezoeker dan uit de header X-Forwarded-For.', 'rijritme'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Aanbiedingen', 'rijritme'); ?></th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr($option); ?>[offers]" value="1" <?php checked(Settings::all()['offers']); ?>> <?php echo esc_html__('Aanbiedingen van Rijritme en Hostage tonen in de Websitecheck en op het dashboard', 'rijritme'); ?></label>
                            <p class="description"><?php echo esc_html__('Haal het vinkje weg als je de site voor een rijschool beheert en geen aanbiedingen wilt zien.', 'rijritme'); ?></p>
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
            <p><?php echo esc_html__('Kopieer een korte code en plak die in een pagina. Achter een code kun je extra keuzes zetten, zoals in de voorbeelden.', 'rijritme'); ?></p>
            <table class="widefat striped rijritme-codes" style="max-width:64rem">
                <tbody>
                    <?php foreach (self::shortcodeHelp() as [$code, $explanation]) { ?>
                        <tr>
                            <td><code><?php echo esc_html($code); ?></code></td>
                            <td><?php echo esc_html($explanation); ?></td>
                            <td><?php if ($code[0] === '[') { ?><button type="button" class="button rijritme-kopieer" data-code="<?php echo esc_attr($code); ?>"><?php echo esc_html__('Kopiëren', 'rijritme'); ?></button><?php } ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
            <p class="screen-reader-text" aria-live="polite" id="rijritme-kopieer-status"></p>
        </div>
        <?php
    }

    /**
     * Password field that starts empty (the key is never printed back), a "Tonen" button for what is typed,
     * the last four characters of the stored key and whether Rijritme accepted it.
     */
    public static function siteKeyField(string $option): string
    {
        $hint = Settings::siteKeyHint();
        $state = $hint === '' ? '' : TrialLessons::keyState();

        $html = '<input type="password" id="rijritme-site-key" class="regular-text code" name="'.esc_attr($option).'[site_key]" value="" autocomplete="new-password" spellcheck="false" autocapitalize="off" maxlength="80" aria-describedby="rijritme-site-key-uitleg">';
        $html .= ' <button type="button" class="button rijritme-toon" aria-controls="rijritme-site-key" aria-pressed="false" hidden>'.esc_html__('Tonen', 'rijritme').'</button>';
        $html .= '<p class="description" id="rijritme-site-key-uitleg">';
        if ($hint === '') {
            $html .= esc_html__('Maak de sleutel in Rijritme onder Instellingen, Agenda, Proeflesplanner en plak hem hier. Met de sleutel telt Rijritme proeflesaanvragen per bezoeker in plaats van voor je hele website.', 'rijritme');
        } else {
            $html .= esc_html(sprintf(__('Opgeslagen sleutel eindigt op %s. Laat het veld leeg om hem te houden.', 'rijritme'), $hint));
        }
        $html .= '</p>';

        if ($state === TrialLessons::KEY_REFUSED) {
            $html .= '<p class="rijritme-sleutel rijritme-sleutel--fout"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span> '.esc_html__('Rijritme herkent deze sleutel niet. Maak in Rijritme een nieuwe sleutel en plak die hier.', 'rijritme').'</p>';
        } elseif ($state === TrialLessons::KEY_OK) {
            $html .= '<p class="rijritme-sleutel rijritme-sleutel--goed"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> '.esc_html__('Rijritme herkent de sleutel.', 'rijritme').'</p>';
        }

        if ($hint !== '') {
            $html .= '<label><input type="checkbox" name="'.esc_attr($option).'[site_key_remove]" value="1"> '.esc_html__('Sleutel weghalen', 'rijritme').'</label>';
        }

        return $html;
    }

    /** @return list<array{0: string, 1: string}> code or attribute, explanation */
    public static function shortcodeHelp(): array
    {
        return [
            ['[rijritme_prijs pakket="startpakket"]', __('De prijs van één pakket, inclusief btw.', 'rijritme')],
            ['veld="uurtarief"', __('Ook mogelijk: uren, cbr (examenkosten), naam, omschrijving. Standaard: totaal.', 'rijritme')],
            ['centen="nee"', __('Laat ,00 weg bij een rond bedrag; centen="ja" toont ze altijd.', 'rijritme')],
            ['standaard="op aanvraag"', __('Deze tekst verschijnt als er geen prijs is, bijvoorbeeld als het pakket niet meer op de website staat.', 'rijritme')],
            ['[rijritme_pakketten]', __('Alle pakketten als kaarten, in de volgorde uit Rijritme. Met pakketten="proefles,startpakket" kies je welke en in welke volgorde; kop="h2" bepaalt de koptekst; uurtarief="nee" verbergt het uurtarief.', 'rijritme')],
            ['[rijritme_proefles]', __('Het formulier waarmee een bezoeker een proefles aanvraagt. De bezoeker kiest een dag en een tijd in een kleine agenda. Zet in Rijritme de module Proeflesplanner aan. Staat die uit, dan zien bezoekers niets.', 'rijritme')],
            ['[rijritme_agenda]', __('Een kleine agenda met de vrije proeflessen van de komende twee weken. Een klik op een tijd opent het formulier met dat moment al gekozen. Met dagen="7" toon je minder dagen, met compact="1" één week tegelijk, met link="/proefles" kies je een andere pagina.', 'rijritme')],
            ['[rijritme_volgende_proefles]', __('Eén regel met de eerstvolgende vrije proefles en een knop naar de pagina met het formulier. Met link="/proefles" kies je een andere pagina, met knop="..." een andere tekst op de knop.', 'rijritme')],
        ];
    }

    /** Websitecheck: green, orange or red rows, and the offers under (or, when something needs attention, above) them. */
    public static function renderCheck(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $rows = SiteCheck::rows(SiteCheck::facts());
        $attention = SiteCheck::needsAttention($rows);
        $offers = Settings::showOffers();
        ?>
        <div class="wrap rijritme-check">
            <h1><?php echo esc_html__('Websitecheck', 'rijritme'); ?></h1>
            <p class="rijritme-check__uitleg"><?php echo esc_html($attention
                ? __('Een paar punten hebben aandacht nodig. Bij elk punt staat wat je kunt doen.', 'rijritme')
                : __('Alles ziet er goed uit. Deze check kijkt elke keer opnieuw als je deze pagina opent.', 'rijritme')); ?></p>

            <ul class="rijritme-rijen">
                <?php foreach ($rows as $row) {
                    echo self::checkRow($row); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in checkRow()
                } ?>
            </ul>

            <?php if ($offers) { ?>
                <div class="rijritme-aanbiedingen">
                    <?php
                    // phpcs:disable WordPress.Security.EscapeOutput -- the Offers cards escape their own output
                    echo Offers::maintenanceCard($attention);
                    echo Offers::emailCard((string) get_option('admin_email'));
                    echo Offers::migrationCard();
                    echo Offers::domainRow();
                    // phpcs:enable
                    ?>
                </div>
                <p class="rijritme-check__voetnoot"><?php echo esc_html__('Een knop opent een formulier van Rijritme in een nieuw tabblad. Deze plugin stuurt zelf niets door.', 'rijritme'); ?> <a href="<?php echo esc_url(self::settingsUrl()); ?>"><?php echo esc_html__('Aanbiedingen verbergen', 'rijritme'); ?></a></p>
            <?php } ?>
        </div>
        <?php
    }

    /** @param array{key: string, status: string, title: string, text: string, action: ?array{url: string, label: string}} $row */
    public static function checkRow(array $row): string
    {
        $labels = [
            SiteCheck::GOOD => [__('In orde', 'rijritme'), 'dashicons-yes-alt'],
            SiteCheck::WARNING => [__('Let op', 'rijritme'), 'dashicons-warning'],
            SiteCheck::BAD => [__('Actie nodig', 'rijritme'), 'dashicons-dismiss'],
            SiteCheck::UNKNOWN => [__('Onbekend', 'rijritme'), 'dashicons-editor-help'],
        ];
        [$label, $icon] = $labels[$row['status']] ?? $labels[SiteCheck::UNKNOWN];

        $html = '<li class="rijritme-rij rijritme-rij--'.esc_attr($row['status']).'" data-check="'.esc_attr($row['key']).'">';
        $html .= '<span class="dashicons '.esc_attr($icon).'" aria-hidden="true"></span>';
        $html .= '<span class="rijritme-rij__tekst"><strong>'.esc_html($row['title']).'</strong> <span class="rijritme-rij__status">'.esc_html($label).'</span><br>'.esc_html($row['text']).'</span>';
        if ($row['action'] !== null) {
            $html .= '<a class="button rijritme-rij__knop" href="'.esc_url($row['action']['url']).'">'.esc_html($row['action']['label']).'</a>';
        }

        return $html.'</li>';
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
