<?php

namespace Rijritme;

/** Dashboard widget "Rijritme": prices, next free trial lesson and the one thing to do first, with one button. */
final class Dashboard
{
    public const WIDGET = 'rijritme';

    public static function boot(): void
    {
        add_action('wp_dashboard_setup', [self::class, 'register']);
    }

    public static function register(): void
    {
        if (current_user_can('manage_options')) {
            wp_add_dashboard_widget(self::WIDGET, __('Rijritme', 'rijritme'), [self::class, 'render']);
        }
    }

    public static function render(): void
    {
        $rows = SiteCheck::rows(SiteCheck::facts());
        echo self::html($rows, Settings::url() !== '' ? TrialLessons::next() : null, Settings::showOffers()); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in html()
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array{state: string, slot: ?array}|null $next
     */
    public static function html(array $rows, ?array $next, bool $offers): string
    {
        $planner = $rows[0];
        $html = '<ul class="rijritme-rijen rijritme-rijen--klein">'.self::line($planner['status'], $planner['text']);

        if ($next !== null) {
            if ($next['state'] === TrialLessons::STATE_OK && $next['slot'] !== null) {
                $html .= self::line(SiteCheck::GOOD, sprintf(__('Eerstvolgende vrije proefles: %s.', 'rijritme'), Dates::moment($next['slot']['date'], $next['slot']['time'])));
            } elseif ($next['state'] === TrialLessons::STATE_OK) {
                $html .= self::line(SiteCheck::WARNING, __('Er zijn geen vrije momenten voor een proefles.', 'rijritme'));
            } elseif ($next['state'] === TrialLessons::STATE_OFF) {
                $html .= self::line(SiteCheck::UNKNOWN, __('De proeflesplanner staat uit in Rijritme.', 'rijritme'));
            } else {
                $html .= self::line(SiteCheck::UNKNOWN, __('De vrije proeflessen zijn nu niet op te halen.', 'rijritme'));
            }
        }
        $html .= '</ul>';

        $first = SiteCheck::mostImportant($rows);
        if ($first === null) {
            $html .= '<p>'.esc_html__('Je website is in orde.', 'rijritme').'</p>';
            $button = '<a class="button" href="'.esc_url(Admin::checkUrl()).'">'.esc_html__('Websitecheck bekijken', 'rijritme').'</a>';
        } else {
            $html .= '<p class="rijritme-widget__actie"><strong>'.esc_html__('Eerst doen:', 'rijritme').'</strong> '.esc_html($first['title']).'. '.esc_html($first['text']).'</p>';
            if ($first['action'] !== null) {
                $button = '<a class="button button-primary" href="'.esc_url($first['action']['url']).'">'.esc_html($first['action']['label']).'</a>';
            } elseif ($first['hosting'] && $offers) {
                $button = Offers::button(Offers::MAINTENANCE, __('Laat Hostage het regelen', 'rijritme'));
            } else {
                $button = '<a class="button button-primary" href="'.esc_url(Admin::checkUrl()).'">'.esc_html__('Naar de websitecheck', 'rijritme').'</a>';
            }
        }

        return $html.'<p>'.$button.'</p>';
    }

    private static function line(string $status, string $text): string
    {
        $icons = [SiteCheck::GOOD => 'dashicons-yes-alt', SiteCheck::WARNING => 'dashicons-warning', SiteCheck::BAD => 'dashicons-dismiss', SiteCheck::UNKNOWN => 'dashicons-editor-help'];

        return '<li class="rijritme-rij rijritme-rij--'.esc_attr($status).'"><span class="dashicons '.esc_attr($icons[$status] ?? $icons[SiteCheck::UNKNOWN]).'" aria-hidden="true"></span><span class="rijritme-rij__tekst">'.esc_html($text).'</span></li>';
    }
}
