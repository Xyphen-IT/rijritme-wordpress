<?php

namespace Rijritme;

/**
 * Offers of Rijritme and its sister company Hostage. Every button opens the request form on the Rijritme
 * platform in a new tab; the plugin itself never sends anything in the background.
 */
final class Offers
{
    /** Change with the rijritme_help_url filter. */
    public const HELP_URL = 'https://platform.rijritme.nl/hulp';

    public const MAINTENANCE = 'wordpress_maintenance';

    public const MIGRATION = 'website_migration';

    public const DOMAIN = 'domain_registration';

    public const EMAIL = 'business_email';

    public const TOPICS = [self::MAINTENANCE, self::MIGRATION, self::DOMAIN, self::EMAIL];

    /** Free and internet-provider mail domains; an own domain looks more professional. */
    public const FREE_MAIL_DOMAINS = [
        'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.nl', 'outlook.com', 'outlook.nl', 'live.com', 'live.nl',
        'msn.com', 'yahoo.com', 'yahoo.nl', 'ymail.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'gmx.com', 'gmx.net',
        'proton.me', 'protonmail.com', 'ziggo.nl', 'upcmail.nl', 'chello.nl', 'casema.nl', 'home.nl', 'quicknet.nl',
        'kpnmail.nl', 'kpnplanet.nl', 'planet.nl', 'hetnet.nl', 'xs4all.nl', 'telfort.nl', 'tele2.nl', 'online.nl',
        'zeelandnet.nl', 'caiway.nl', 'solcon.nl', 'freedom.nl', 'onsbrabantnet.nl',
    ];

    public static function url(string $topic): string
    {
        $base = (string) apply_filters('rijritme_help_url', self::HELP_URL);
        $query = http_build_query(['onderwerp' => $topic, 'bron' => 'wordpress', 'site' => home_url()], '', '&', PHP_QUERY_RFC3986);

        return $base.(strpos($base, '?') === false ? '?' : '&').$query;
    }

    /** The domain of a free address ("gmail.com"), or null for an own domain. */
    public static function freeMailDomain(string $email): ?string
    {
        $at = strrpos($email, '@');
        if ($at === false) {
            return null;
        }
        $domain = strtolower(trim(substr($email, $at + 1)));

        return in_array($domain, self::FREE_MAIL_DOMAINS, true) ? $domain : null;
    }

    /** A button that opens the request form in a new tab. */
    public static function button(string $topic, string $label, bool $primary = true): string
    {
        return '<a class="button '.($primary ? 'button-primary' : 'button-secondary').' rijritme-aanbod__knop" href="'.esc_url(self::url($topic)).'" target="_blank" rel="noopener">'
            .esc_html($label).'<span class="screen-reader-text"> '.esc_html__('(opent in een nieuw tabblad)', 'rijritme').'</span></a>';
    }

    /**
     * The website maintenance card. Price and content from https://hostage.nl/website-onderhoud and
     * /websites/ as read on 10 Dec 2026 ("Vanaf €39 per maand excl. btw"). Imunify360 comes from the
     * product owner (10 Dec 2026); hostage.nl itself only says "beveiliging".
     */
    public static function maintenanceCard(bool $prominent): string
    {
        $html = '<div class="rijritme-aanbod'.($prominent ? ' rijritme-aanbod--uitgelicht' : '').'">';
        $html .= '<h2>'.esc_html__('Liever geen omkijken naar je website?', 'rijritme').'</h2>';
        if ($prominent) {
            $html .= '<p><strong>'.esc_html__('De check hierboven vond punten die aandacht nodig hebben. Dat kun je ook aan ons overlaten.', 'rijritme').'</strong></p>';
        }
        $html .= '<p>'.esc_html__('Hostage, ons zusterbedrijf, houdt je WordPress-site voor je bij. Updates, back-ups, beveiliging met Imunify360 en hosting in één, vanaf € 39 per maand (excl. btw).', 'rijritme').'</p>';
        $html .= '<p>'.self::button(self::MAINTENANCE, __('Website-onderhoud aanvragen', 'rijritme'), $prominent).'</p>';

        return $html.'</div>';
    }

    public static function migrationCard(): string
    {
        return '<div class="rijritme-aanbod">'
            .'<h2>'.esc_html__('Overstappen naar de Rijritme-website', 'rijritme').'</h2>'
            .'<p>'.esc_html__('De Rijritme-website houden wij voor je bij, dus je hoeft zelf niets bij te werken. Je prijzen komen vanzelf uit je planner en met één klik vraagt een leerling een proefles aan.', 'rijritme').'</p>'
            .'<p>'.self::button(self::MIGRATION, __('Meer weten over overstappen', 'rijritme'), false).'</p>'
            .'</div>';
    }

    /** Wording from https://hostage.nl/email/ (10 Dec 2026): "Mailen vanuit uw eigen domein straalt meer professionaliteit uit". */
    public static function emailCard(string $adminEmail): string
    {
        $free = self::freeMailDomain($adminEmail);
        $html = '<div class="rijritme-aanbod'.($free !== null ? ' rijritme-aanbod--uitgelicht' : '').'">';
        $html .= '<h2>'.esc_html__('E-mail op je eigen domein, zoals info@jouwrijschool.nl', 'rijritme').'</h2>';
        if ($free !== null) {
            $html .= '<p><strong>'.esc_html(sprintf(__('Je site gebruikt nu een adres van %s. Een adres op je eigen domein ziet er professioneler uit dan een gratis adres, en leerlingen zien meteen dat de mail van jouw rijschool komt.', 'rijritme'), $free)).'</strong></p>';
        }
        $html .= '<p>'.esc_html__('Hostage regelt zakelijke e-mail op je eigen domein, met spamfilter.', 'rijritme').'</p>';
        $html .= '<p>'.self::button(self::EMAIL, __('Zakelijke e-mail aanvragen', 'rijritme'), $free !== null).'</p>';

        return $html.'</div>';
    }

    public static function domainRow(): string
    {
        return '<p class="rijritme-aanbod-regel">'
            .esc_html__('Een (extra) domeinnaam nodig? Hostage regelt hem voor je.', 'rijritme').' '
            .'<a href="'.esc_url(self::url(self::DOMAIN)).'" target="_blank" rel="noopener">'.esc_html__('Domeinnaam aanvragen', 'rijritme').'<span class="screen-reader-text"> '.esc_html__('(opent in een nieuw tabblad)', 'rijritme').'</span></a>'
            .'</p>';
    }
}
