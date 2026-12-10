<?php

namespace Rijritme\Tests\Unit;

use Brain\Monkey\Functions;
use Rijritme\Agenda;
use Rijritme\TrialLessonForm;
use Rijritme\TrialLessons;
use Rijritme\Tests\TestCase;

class AgendaTest extends TestCase
{
    /** Thursday. */
    private const TODAY = '2026-12-10';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configure();
        Functions\when('wp_unslash')->returnArg();
        $_GET = [];
    }

    protected function tearDown(): void
    {
        $_GET = [];
        parent::tearDown();
    }

    /** Planner-shaped days on fixed dates (in the future, so none is dropped as past). */
    private function days(array $dates): array
    {
        $days = [];
        foreach ($dates as $date => $times) {
            $slots = [];
            foreach ($times as $time) {
                $slots[] = ['start' => $date.'T'.$time.':00+01:00', 'end' => '', 'date' => $date, 'time' => $time];
            }
            $days[] = ['date' => $date, 'label' => '', 'slots' => $slots];
        }

        return $days;
    }

    private function dayOf(array $model, string $date): ?array
    {
        foreach ($model['weeks'] as $week) {
            foreach ($week as $day) {
                if ($day['date'] === $date) {
                    return $day;
                }
            }
        }

        return null;
    }

    public function test_days_are_grouped_into_weeks_from_monday_with_states(): void
    {
        $model = Agenda::model($this->days(['2026-12-11' => ['09:00', '10:30', '14:00'], '2026-12-15' => ['10:00']]), self::TODAY);

        $this->assertCount(3, $model['weeks'], 'Mon 7 Dec to Sun 27 Dec covers today + 14 days');
        $this->assertSame('2026-12-07', $model['weeks'][0][0]['date']);
        $this->assertCount(6, $model['weeks'][0], 'Monday to Saturday');
        $this->assertSame('voorbij', $this->dayOf($model, '2026-12-09')['state']);
        $this->assertTrue($this->dayOf($model, '2026-12-10')['today']);
        $this->assertSame('geen', $this->dayOf($model, '2026-12-10')['state']);
        $this->assertSame('vrij', $this->dayOf($model, '2026-12-11')['state']);
        $this->assertCount(3, $this->dayOf($model, '2026-12-11')['slots']);
        $this->assertSame('voorbij', $this->dayOf($model, '2026-12-26')['state'], 'after the range');
        $this->assertSame(2, $model['free_days']);
    }

    public function test_sunday_is_hidden_unless_it_has_moments(): void
    {
        $this->assertNull($this->dayOf(Agenda::model($this->days(['2026-12-11' => ['09:00']]), self::TODAY), '2026-12-13'));

        $model = Agenda::model($this->days(['2026-12-13' => ['12:00']]), self::TODAY);
        $this->assertTrue($model['sunday']);
        $this->assertCount(7, $model['weeks'][0]);
        $this->assertSame('vrij', $this->dayOf($model, '2026-12-13')['state']);
    }

    public function test_week_navigation_stays_within_the_range(): void
    {
        $model = Agenda::model($this->days(['2026-12-11' => ['09:00']]), self::TODAY);
        $this->assertSame(2, $model['visible']);
        $this->assertSame(1, $model['max_start'], 'three weeks, two at a time');
        $this->assertSame(0, $model['first_week']);

        $compact = Agenda::model($this->days(['2026-12-22' => ['09:00']]), self::TODAY, 14, true);
        $this->assertSame(1, $compact['visible']);
        $this->assertSame(2, $compact['max_start']);
        $this->assertSame(2, $compact['first_week'], 'opens on the week with the first free moment');

        $short = Agenda::model($this->days(['2026-12-11' => ['09:00']]), self::TODAY, 2);
        $this->assertCount(1, $short['weeks']);
        $this->assertSame(0, $short['max_start'], 'never negative');

        $html = Agenda::render(['slots' => $this->slotsFor(['2026-12-11' => ['09:00']])], Agenda::MODE_STANDALONE, 14, false, '', self::TODAY);
        $this->assertStringContainsString('data-nav="vorige" disabled', $html);
        $this->assertStringNotContainsString('data-nav="volgende" disabled', $html);
        $this->assertStringContainsString('data-week="2" hidden', $html);
        $this->assertStringContainsString('data-max-start="1"', $html);
    }

    public function test_days_and_moments_outside_the_range_are_left_out(): void
    {
        $model = Agenda::model($this->days(['2026-12-11' => ['09:00'], '2026-12-30' => ['09:00']]), self::TODAY, 7);

        $this->assertSame(1, $model['free_days']);
        $this->assertNull($this->dayOf($model, '2026-12-30'));
        $this->assertSame(14, Agenda::days('abc'));
        $this->assertSame(28, Agenda::days('100'));
    }

    public function test_without_javascript_a_list_of_links_to_the_form(): void
    {
        $html = Agenda::render(['slots' => $this->slotsFor(['2026-12-11' => ['09:00', '10:30']])], Agenda::MODE_STANDALONE, 14, false, 'https://rijschooldevaart.example/proefles/', self::TODAY);

        $this->assertStringContainsString('<div class="rijritme-agenda__raster" hidden>', $html, 'the grid waits for the script');
        $this->assertStringContainsString('<div class="rijritme-agenda__lijst"><p><strong>Vrijdag 11 december:</strong> <a href="https://rijschooldevaart.example/proefles/?rijritme_moment=2026-12-11T09%3A00%3A00%2B01%3A00#rijritme-proefles">09:00</a>, <a href=', $html);
        $this->assertStringContainsString('aria-label="vrijdag 11 december, 2 vrije momenten"', $html);
        $this->assertStringContainsString('<span class="rijritme-agenda__aantal">2 vrij</span>', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
        $this->assertStringContainsString('aria-pressed="false"', $html);
    }

    public function test_in_the_form_times_are_buttons_and_there_is_no_link_list(): void
    {
        $html = Agenda::render(['slots' => $this->slotsFor(['2026-12-11' => ['09:00']])], Agenda::MODE_FORM, 14, false, '', self::TODAY);

        $this->assertStringNotContainsString('rijritme-agenda__lijst', $html);
        $this->assertStringContainsString('<button type="button" class="rijritme-agenda__tijd" data-start="2026-12-11T09:00:00+01:00"', $html);
    }

    public function test_empty_state_is_one_sentence(): void
    {
        $html = Agenda::render(['slots' => []], Agenda::MODE_STANDALONE, 14, false, '', self::TODAY);

        $this->assertStringContainsString('<p class="rijritme-agenda__leeg">Er zijn de komende twee weken geen vrije proeflessen. Bel of mail ons voor een ander moment.</p>', $html);
        $this->assertStringNotContainsString('raster', $html);
        $this->assertSame('Er zijn de komende 7 dagen geen vrije proeflessen. Bel of mail ons voor een ander moment.', Agenda::emptyText(7));
    }

    public function test_only_moments_are_shown(): void
    {
        $data = ['slots' => $this->slotsFor(['2026-12-11' => ['09:00']])];
        $data['slots'][0]['instructor'] = 'Piet';

        $this->assertStringNotContainsString('Piet', Agenda::render($data, Agenda::MODE_STANDALONE, 14, false, '', self::TODAY));
    }

    public function test_the_form_preselects_the_moment_from_the_address(): void
    {
        $this->respond(200, $this->trialOffer());
        $start = $this->slot(2, '09:00')['start'];
        $_GET[Agenda::MOMENT_ARG] = str_replace('+', ' ', $start);

        $html = TrialLessonForm::form([]);

        $this->assertStringContainsString('<option value="'.$start.'" data-date="'.$this->slot(2, '09:00')['date'].'" selected>', $html, 'an unencoded + arrives as a space');
        $this->assertStringContainsString('class="rijritme-agenda"', $html);
    }

    public function test_an_unknown_moment_in_the_address_is_ignored(): void
    {
        $this->respond(200, $this->trialOffer());
        $_GET[Agenda::MOMENT_ARG] = '2020-01-01T09:00:00+01:00';

        $this->assertStringNotContainsString(' selected>', TrialLessonForm::form([]));
    }

    public function test_rest_gives_the_calendar_markup_on_request(): void
    {
        $this->respond(200, $this->trialOffer());
        Functions\when('wp_validate_redirect')->alias(function ($url, $fallback) {
            return strpos($url, 'https://rijschooldevaart.example/') === 0 ? $url : $fallback;
        });
        Functions\when('esc_url_raw')->returnArg();

        $response = TrialLessonForm::restOffer(new \WP_REST_Request(['agenda' => '1', 'dagen' => '7', 'compact' => '1', 'link' => 'https://elders.example/']));

        $this->assertStringContainsString('rijritme-agenda--compact', $response->data['agenda']);
        $this->assertStringContainsString('data-link=""', $response->data['agenda'], 'a link to another site is dropped');
        $this->assertArrayNotHasKey('agenda', TrialLessonForm::restOffer(new \WP_REST_Request([]))->data);
    }

    /** Slots as validateOffer() gives them. */
    private function slotsFor(array $dates): array
    {
        return array_merge(...array_column($this->days($dates), 'slots'));
    }
}
