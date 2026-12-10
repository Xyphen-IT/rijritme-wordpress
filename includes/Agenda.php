<?php

namespace Rijritme;

/**
 * [rijritme_agenda dagen="14" link="/proefles" compact="1"]: a small calendar of the free trial lesson
 * moments. Only moments are shown (the planner gives nothing else). model() is pure; render() makes both
 * the grid (shown by assets/proefles.js) and, for visitors without JavaScript, a plain list of links.
 * The same component is the moment picker inside [rijritme_proefles].
 */
final class Agenda
{
    public const SHORTCODE = 'rijritme_agenda';

    /** Query argument that preselects a moment in the form. */
    public const MOMENT_ARG = 'rijritme_moment';

    public const DEFAULT_DAYS = 14;

    public const MAX_DAYS = 28;

    public const MODE_STANDALONE = 'los';

    public const MODE_FORM = 'formulier';

    public static function register(): void
    {
        add_shortcode(self::SHORTCODE, [self::class, 'shortcode']);
    }

    /** @param array|string $atts */
    public static function shortcode($atts): string
    {
        $atts = shortcode_atts(['dagen' => (string) self::DEFAULT_DAYS, 'link' => '', 'compact' => ''], is_array($atts) ? $atts : [], self::SHORTCODE);

        $offer = TrialLessons::offer();
        if ($offer['state'] !== TrialLessons::STATE_OK) {
            return TrialLessonForm::unavailable($offer['state']);
        }

        TrialLessonForm::enqueue(true);
        $link = trim((string) $atts['link']);
        if ($link === '' && Settings::trialPage() > 0) {
            $link = (string) get_permalink(Settings::trialPage());
        }

        return self::render($offer['data'], self::MODE_STANDALONE, self::days((string) $atts['dagen']), self::isOn((string) $atts['compact']), $link, self::today());
    }

    public static function days(string $value): int
    {
        $days = (int) $value;

        return $days < 1 ? self::DEFAULT_DAYS : min($days, self::MAX_DAYS);
    }

    public static function isOn(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'ja', 'true', 'yes'], true);
    }

    public static function today(): string
    {
        return function_exists('wp_date') ? (string) wp_date('Y-m-d') : gmdate('Y-m-d');
    }

    /**
     * Weeks from the Monday of today's week up to the week of today + $range days.
     *
     * @param list<array{date: string, label: string, slots: list<array<string, string>>}> $days upcoming moments per day
     * @return array{weeks: list<list<array<string, mixed>>>, sunday: bool, visible: int, max_start: int, first_week: int, free_days: int}
     */
    public static function model(array $days, string $today, int $range = self::DEFAULT_DAYS, bool $compact = false): array
    {
        $timezone = new \DateTimeZone('UTC');
        $todayDate = new \DateTimeImmutable($today, $timezone);
        $last = $todayDate->modify('+'.max(0, $range).' days')->format('Y-m-d');

        $byDate = [];
        foreach ($days as $day) {
            if ($day['date'] >= $today && $day['date'] <= $last && $day['slots'] !== []) {
                $byDate[$day['date']] = $day['slots'];
            }
        }

        $sunday = false;
        foreach (array_keys($byDate) as $date) {
            if ((new \DateTimeImmutable($date, $timezone))->format('N') === '7') {
                $sunday = true;
            }
        }

        $cursor = $todayDate->modify('-'.((int) $todayDate->format('N') - 1).' days');
        $end = (new \DateTimeImmutable($last, $timezone))->modify('+'.(7 - (int) (new \DateTimeImmutable($last, $timezone))->format('N')).' days');
        $weeks = [];
        $firstWeek = null;
        while ($cursor <= $end) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $date = $cursor->modify('+'.$i.' days')->format('Y-m-d');
                $weekday = $i + 1;
                if ($weekday === 7 && ! $sunday) {
                    continue;
                }
                $slots = $byDate[$date] ?? [];
                if ($date < $today || $date > $last) {
                    $state = 'voorbij';
                } else {
                    $state = $slots === [] ? 'geen' : 'vrij';
                }
                if ($state === 'vrij' && $firstWeek === null) {
                    $firstWeek = count($weeks);
                }
                $week[] = ['date' => $date, 'weekday' => $weekday, 'state' => $state, 'today' => $date === $today, 'slots' => $slots];
            }
            $weeks[] = $week;
            $cursor = $cursor->modify('+7 days');
        }

        $visible = $compact ? 1 : 2;
        $maxStart = max(0, count($weeks) - $visible);

        return [
            'weeks' => $weeks,
            'sunday' => $sunday,
            'visible' => $visible,
            'max_start' => $maxStart,
            'first_week' => min($firstWeek ?? 0, $maxStart),
            'free_days' => count($byDate),
        ];
    }

    /** @param array<string, mixed> $data the planner's offer (TrialLessons::validateOffer()) */
    public static function render(array $data, string $mode, int $range, bool $compact, string $link, string $today): string
    {
        $model = self::model(TrialLessons::days($data), $today, $range, $compact);
        $rest = rest_url(TrialLessonForm::REST_NAMESPACE.TrialLessonForm::REST_ROUTE);

        $html = '<div class="rijritme-agenda'.($compact ? ' rijritme-agenda--compact' : '').($model['sunday'] ? ' rijritme-agenda--zondag' : '').'"'
            .' data-rijritme-rest="'.esc_url($rest).'" data-modus="'.esc_attr($mode).'" data-dagen="'.esc_attr((string) $range).'"'
            .' data-compact="'.($compact ? '1' : '0').'" data-link="'.esc_url($link).'"'
            .' data-start="'.esc_attr((string) $model['first_week']).'" data-max-start="'.esc_attr((string) $model['max_start']).'"'
            .' data-zichtbaar="'.esc_attr((string) $model['visible']).'">';

        if ($model['free_days'] === 0) {
            return $html.'<p class="rijritme-agenda__leeg">'.esc_html(self::emptyText($range)).'</p></div>';
        }

        $html .= self::grid($model, $mode, $link);
        if ($mode === self::MODE_STANDALONE) {
            $html .= self::plainList($model, $link);
        }

        return $html.'</div>';
    }

    public static function emptyText(int $range = self::DEFAULT_DAYS): string
    {
        $period = $range === 14 ? __('de komende twee weken', 'rijritme') : sprintf(_n('de komende %d dag', 'de komende %d dagen', $range, 'rijritme'), $range);

        return sprintf(__('Er zijn %s geen vrije proeflessen. Bel of mail ons voor een ander moment.', 'rijritme'), $period);
    }

    /** Link to the form with the moment preselected; '' when there is no page to go to. */
    public static function momentUrl(string $link, string $start): string
    {
        if ($link === '') {
            return '';
        }
        $link = strtok($link, '#');

        return $link.(strpos($link, '?') === false ? '?' : '&').self::MOMENT_ARG.'='.rawurlencode($start).'#rijritme-proefles';
    }

    /** The moment asked for in the address, when it is one of the offered moments. */
    public static function requestedMoment(array $data): string
    {
        $raw = isset($_GET[self::MOMENT_ARG]) && is_string($_GET[self::MOMENT_ARG]) ? wp_unslash($_GET[self::MOMENT_ARG]) : '';
        // A "+" that was not encoded arrives as a space.
        $start = str_replace(' ', '+', trim((string) $raw));
        foreach ($data['slots'] as $slot) {
            if ($slot['start'] === $start && TrialLessons::upcoming($slot)) {
                return $start;
            }
        }

        return '';
    }

    /** The grid, hidden until the script shows it. */
    private static function grid(array $model, string $mode, string $link): string
    {
        $prevDisabled = $model['first_week'] <= 0 ? ' disabled' : '';
        $nextDisabled = $model['first_week'] >= $model['max_start'] ? ' disabled' : '';

        $html = '<div class="rijritme-agenda__raster" hidden>';
        $html .= '<div class="rijritme-agenda__nav">'
            .'<button type="button" class="rijritme-agenda__knop" data-nav="vorige"'.$prevDisabled.'>'.esc_html__('Vorige week', 'rijritme').'</button>'
            .'<button type="button" class="rijritme-agenda__knop" data-nav="volgende"'.$nextDisabled.'>'.esc_html__('Volgende week', 'rijritme').'</button>'
            .'</div>';

        $html .= '<div class="rijritme-agenda__koppen" aria-hidden="true">';
        foreach (range(1, $model['sunday'] ? 7 : 6) as $weekday) {
            $html .= '<span>'.esc_html(Dates::shortWeekday($weekday)).'</span>';
        }
        $html .= '</div>';

        $templates = '';
        foreach ($model['weeks'] as $index => $week) {
            $shown = $index >= $model['first_week'] && $index < $model['first_week'] + $model['visible'];
            $html .= '<div class="rijritme-agenda__week" data-week="'.$index.'"'.($shown ? '' : ' hidden').'>';
            foreach ($week as $day) {
                $html .= self::cell($day);
                if ($day['state'] === 'vrij') {
                    $templates .= self::dayTimes($day, $mode, $link);
                }
            }
            $html .= '</div>';
        }

        $html .= '<p class="rijritme-agenda__hint">'.esc_html__('Kies een dag met vrije momenten.', 'rijritme').'</p>';
        $html .= '<div class="rijritme-agenda__tijden" aria-live="polite"></div>';

        return $html.$templates.'</div>';
    }

    private static function cell(array $day): string
    {
        $classes = 'rijritme-agenda__dag rijritme-agenda__dag--'.$day['state'].($day['today'] ? ' rijritme-agenda__dag--vandaag' : '');
        $date = '<span class="rijritme-agenda__datum">'.esc_html(Dates::short($day['date'])).'</span>';
        $today = $day['today'] ? '<span class="rijritme-agenda__vandaag">'.esc_html__('vandaag', 'rijritme').'</span>' : '';
        $name = $day['today'] ? sprintf(__('vandaag, %s', 'rijritme'), Dates::day($day['date'])) : Dates::day($day['date']);

        if ($day['state'] === 'vrij') {
            $count = count($day['slots']);
            $label = sprintf(_n('%1$s, %2$d vrij moment', '%1$s, %2$d vrije momenten', $count, 'rijritme'), $name, $count);

            return '<button type="button" class="'.$classes.'" data-date="'.esc_attr($day['date']).'" aria-pressed="false" aria-label="'.esc_attr($label).'">'
                .$date.$today.'<span class="rijritme-agenda__aantal">'.esc_html(sprintf(__('%d vrij', 'rijritme'), $count)).'</span></button>';
        }

        if ($day['state'] === 'geen') {
            return '<span class="'.$classes.'" aria-label="'.esc_attr(sprintf(__('%s, geen vrije momenten', 'rijritme'), $name)).'" role="img">'
                .$date.$today.'<span class="rijritme-agenda__aantal">'.esc_html__('vol', 'rijritme').'</span></span>';
        }

        return '<span class="'.$classes.'" aria-hidden="true">'.$date.$today.'</span>';
    }

    /** The free times of one day; the script copies them into the live region when the day is chosen. */
    private static function dayTimes(array $day, string $mode, string $link): string
    {
        $html = '<div class="rijritme-agenda__dagtijden" data-date="'.esc_attr($day['date']).'" hidden>';
        $html .= '<p class="rijritme-agenda__dagkop">'.esc_html(sprintf(__('Vrije tijden op %s', 'rijritme'), Dates::day($day['date']))).'</p><ul>';
        foreach ($day['slots'] as $slot) {
            $html .= '<li>'.self::time($slot, $mode, $link).'</li>';
        }

        return $html.'</ul></div>';
    }

    private static function time(array $slot, string $mode, string $link): string
    {
        $url = $mode === self::MODE_FORM ? '' : self::momentUrl($link, $slot['start']);
        $label = esc_attr(Dates::moment($slot['date'], $slot['time']));
        $attrs = ' class="rijritme-agenda__tijd" data-start="'.esc_attr($slot['start']).'" aria-label="'.$label.'"';

        return $url === ''
            ? '<button type="button"'.$attrs.' aria-pressed="false">'.esc_html($slot['time']).'</button>'
            : '<a href="'.esc_url($url).'"'.$attrs.'>'.esc_html($slot['time']).'</a>';
    }

    /** Without JavaScript: per day the free times, as links to the form. */
    private static function plainList(array $model, string $link): string
    {
        $html = '<div class="rijritme-agenda__lijst">';
        foreach ($model['weeks'] as $week) {
            foreach ($week as $day) {
                if ($day['state'] !== 'vrij') {
                    continue;
                }
                $times = [];
                foreach ($day['slots'] as $slot) {
                    $url = self::momentUrl($link, $slot['start']);
                    $times[] = $url === '' ? esc_html($slot['time']) : '<a href="'.esc_url($url).'">'.esc_html($slot['time']).'</a>';
                }
                $html .= '<p><strong>'.esc_html(ucfirst(Dates::day($day['date']))).':</strong> '.implode(', ', $times).'</p>';
            }
        }

        return $html.'</div>';
    }
}
