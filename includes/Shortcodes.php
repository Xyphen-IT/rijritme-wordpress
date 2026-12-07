<?php

namespace Rijritme;

/**
 * [rijritme_prijs pakket="startpakket" veld="totaal" centen="ja|nee" standaard="op aanvraag"]
 * [rijritme_pakketten pakketten="proefles,startpakket" kop="h3" uurtarief="ja|nee" standaard="..."]
 * Both read only the local copy (Store); output is always escaped.
 */
final class Shortcodes
{
    public const PRICE = 'rijritme_prijs';

    public const LIST = 'rijritme_pakketten';

    public const FIELDS = ['totaal', 'uurtarief', 'uren', 'cbr', 'naam', 'omschrijving'];

    private const HEADINGS = ['h2', 'h3', 'h4', 'p'];

    public static function register(): void
    {
        add_shortcode(self::PRICE, [self::class, 'price']);
        add_shortcode(self::LIST, [self::class, 'packages']);
    }

    /** @param array|string $atts */
    public static function price($atts): string
    {
        $atts = shortcode_atts(['pakket' => '', 'veld' => 'totaal', 'centen' => '', 'standaard' => ''], is_array($atts) ? $atts : [], self::PRICE);

        Refresher::maybeFirstFetch();

        $package = Store::package(self::slug((string) $atts['pakket']));
        $value = $package === null ? null : self::field($package, strtolower(trim((string) $atts['veld'])), self::centsMode((string) $atts['centen']));

        if ($value === null) {
            return esc_html((string) $atts['standaard']);
        }

        return '<span class="rijritme-prijs" data-pakket="'.esc_attr($package['slug']).'">'.esc_html($value).'</span>';
    }

    /** @param array|string $atts */
    public static function packages($atts): string
    {
        $atts = shortcode_atts(['pakketten' => '', 'kop' => 'h3', 'uurtarief' => 'ja', 'centen' => '', 'standaard' => ''], is_array($atts) ? $atts : [], self::LIST);

        Refresher::maybeFirstFetch();

        $packages = self::select((string) $atts['pakketten']);
        if ($packages === []) {
            $fallback = (string) $atts['standaard'];

            return $fallback === '' ? '' : '<p class="rijritme-pakketten__leeg">'.esc_html($fallback).'</p>';
        }

        if (apply_filters('rijritme_load_css', true)) {
            wp_enqueue_style('rijritme', plugins_url('assets/rijritme.css', RIJRITME_FILE), [], RIJRITME_VERSION);
        }

        $heading = in_array(strtolower((string) $atts['kop']), self::HEADINGS, true) ? strtolower((string) $atts['kop']) : 'h3';
        $mode = self::centsMode((string) $atts['centen']);
        $showHourly = strtolower((string) $atts['uurtarief']) !== 'nee';

        $html = '<div class="rijritme-pakketten">';
        foreach ($packages as $package) {
            $html .= self::card($package, $heading, $mode, $showHourly);
        }
        $html .= '</div>';

        if (Store::vatIncluded()) {
            $html .= '<p class="rijritme-pakketten__btw">'.esc_html__('Alle prijzen zijn inclusief btw.', 'rijritme').'</p>';
        }

        return $html;
    }

    /** @param array<string, mixed> $package */
    public static function field(array $package, string $field, string $mode): ?string
    {
        switch ($field) {
            case 'totaal':
            case 'prijs':
                return Money::euro($package['total_cents'], $mode);
            case 'uurtarief':
                return $package['hourly_rate_cents'] === null ? null : Money::euro($package['hourly_rate_cents'], $mode);
            case 'uren':
                return $package['hours'] === null ? null : Money::hours($package['hours']);
            case 'cbr':
            case 'examenkosten':
                return Money::euro($package['cbr_cents'], $mode);
            case 'naam':
                return $package['name'];
            case 'omschrijving':
                return $package['description'];
            default:
                return null;
        }
    }

    /** @param array<string, mixed> $package */
    private static function card(array $package, string $heading, string $mode, bool $showHourly): string
    {
        $details = [];
        if ($package['hours'] !== null) {
            $details[] = sprintf(__('%s uur', 'rijritme'), Money::hours($package['hours']));
        }
        if ($showHourly && $package['hourly_rate_cents'] !== null && $package['hours'] !== null && $package['hours'] > 1) {
            $details[] = sprintf(__('%s per uur', 'rijritme'), Money::euro($package['hourly_rate_cents'], $mode));
        }
        if ($package['cbr_cents'] > 0) {
            $details[] = sprintf(__('Inclusief CBR-examenkosten %s', 'rijritme'), Money::euro($package['cbr_cents'], $mode));
        }

        $html = '<div class="rijritme-pakket" data-pakket="'.esc_attr($package['slug']).'">';
        $html .= '<'.$heading.' class="rijritme-pakket__naam">'.esc_html($package['name']).'</'.$heading.'>';
        if ($package['description'] !== '' && $package['description'] !== $package['name']) {
            $html .= '<p class="rijritme-pakket__omschrijving">'.esc_html($package['description']).'</p>';
        }
        $html .= '<p class="rijritme-pakket__prijs">'.esc_html(Money::euro($package['total_cents'], $mode)).'</p>';
        if ($details !== []) {
            $html .= '<ul class="rijritme-pakket__details">';
            foreach ($details as $detail) {
                $html .= '<li>'.esc_html($detail).'</li>';
            }
            $html .= '</ul>';
        }

        return $html.'</div>';
    }

    /** @return list<array<string, mixed>> All packages, or the given slugs in the given order. */
    private static function select(string $slugs): array
    {
        $wanted = array_values(array_filter(array_map([self::class, 'slug'], explode(',', $slugs))));
        if ($wanted === []) {
            return Store::packages();
        }

        $selected = [];
        foreach ($wanted as $slug) {
            $package = Store::package($slug);
            if ($package !== null) {
                $selected[] = $package;
            }
        }

        return $selected;
    }

    private static function slug(string $value): string
    {
        return trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower(trim($value))), '-');
    }

    /** ja = always cents; nee/auto = drop ",00" on round amounts (an amount with cents keeps them). */
    private static function centsMode(string $attribute): string
    {
        $attribute = strtolower(trim($attribute));
        if ($attribute === 'ja') {
            return 'always';
        }
        if ($attribute === 'nee' || $attribute === 'auto') {
            return 'auto';
        }

        return Settings::centsMode();
    }
}
