<?php

namespace Rijritme\Tests\Unit;

use Brain\Monkey\Functions;
use Rijritme\Agenda;
use Rijritme\TrialLessonForm;
use Rijritme\TrialLessons;
use Rijritme\Tests\TestCase;

class AgendaTest extends TestCase
{
    /** A Thursday far ahead, so the fixed moments are never dropped as past. */
    private const TODAY = '2037-12-10';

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
        $model = Agenda::model($this->days(['2037-12-11' => ['09:00', '10:30', '14:00'], '2037-12-15' => ['10:00']]), self::TODAY);

        $this->assertCount(3, $model['weeks'], 'Mon 7 Dec to Sun 27 Dec covers today + 14 days');
        $this->assertSame('2037-12-07', $model['weeks'][0][0]['date']);
        $this->assertCount(6, $model['weeks'][0], 'Monday to Saturday');
        $this->assertSame('voorbij', $this->dayOf($model, '2037-12-09')['state']);
        $this->assertTrue($this->dayOf($model, '2037-12-10')['today']);
        $this->assertSame('voorbij', $this->dayOf($model, '2037-12-10')['state'], 'today without moments is not "vol"');
        $this->assertSame('geen', $this->dayOf($model, '2037-12-14')['state']);
        $this->assertSame('vrij', $this->dayOf($model, '2037-12-11')['state']);
        $this->assertCount(3, $this->dayOf($model, '2037-12-11')['slots']);
        $this->assertSame('voorbij', $this->dayOf($model, '2037-12-26')['state'], 'after the range');
        $this->assertSame(2, $model['free_days']);
    }

    public function test_sunday_is_hidden_unless_it_has_moments(): void
    {
        $this->assertNull($this->dayOf(Agenda::model($this->days(['2037-12-11' => ['09:00']]), self::TODAY), '2037-12-13'));

        $model = Agenda::model($this->days(['2037-12-13' => ['12:00']]), self::TODAY);
        $this->assertTrue($model['sunday']);
        $this->assertCount(7, $model['weeks'][0]);
        $this->assertSame('vrij', $this->dayOf($model, '2037-12-13')['state']);
    }

    public function test_week_navigation_stays_within_the_range(): void
    {
        $model = Agenda::model($this->days(['2037-12-11' => ['09:00']]), self::TODAY);
        $this->assertSame(2, $model['visible']);
        $this->assertSame(1, $model['max_start'], 'three weeks, two at a time');
        $this->assertSame(0, $model['first_week']);

        $compact = Agenda::model($this->days(['2037-12-22' => ['09:00']]), self::TODAY, 14, true);
        $this->assertSame(1, $compact['visible']);
        $this->assertSame(2, $compact['max_start']);
        $this->assertSame(2, $compact['first_week'], 'opens on the week with the first free moment');

        $short = Agenda::model($this->days(['2037-12-11' => ['09:00']]), self::TODAY, 2);
        $this->assertCount(1, $short['weeks']);
        $this->assertSame(0, $short['max_start'], 'never negative');

        $html = Agenda::render(['slots' => $this->slotsFor(['2037-12-11' => ['09:00']])], Agenda::MODE_STANDALONE, 14, false, '', self::TODAY);
        $this->assertStringContainsString('data-nav="vorige" disabled', $html);
        $this->assertStringNotContainsString('data-nav="volgende" disabled', $html);
        $this->assertStringContainsString('data-week="2" hidden', $html);
        $this->assertStringContainsString('data-max-start="1"', $html);
    }

    public function test_days_and_moments_outside_the_range_are_left_out(): void
    {
        $model = Agenda::model($this->days(['2037-12-11' => ['09:00'], '2037-12-30' => ['09:00']]), self::TODAY, 7);

        $this->assertSame(1, $model['free_days']);
        $this->assertNull($this->dayOf($model, '2037-12-30'));
        $this->assertSame(14, Agenda::days('abc'));
        $this->assertSame(28, Agenda::days('100'));
    }

    public function test_without_javascript_a_list_of_links_to_the_form(): void
    {
        $html = Agenda::render(['slots' => $this->slotsFor(['2037-12-11' => ['09:00', '10:30']])], Agenda::MODE_STANDALONE, 14, false, 'https://rijschooldevaart.example/proefles/', self::TODAY);

        $this->assertStringContainsString('<div class="rijritme-agenda__raster" hidden>', $html, 'the grid waits for the script');
        $this->assertStringContainsString('<div class="rijritme-agenda__lijst"><p><strong>Vrijdag 11 december:</strong> <a href="https://rijschooldevaart.example/proefles/?rijritme_moment=2037-12-11T09%3A00%3A00%2B01%3A00#rijritme-proefles">09:00</a>, <a href=', $html);
        $this->assertStringContainsString('aria-label="vrijdag 11 december, 2 vrije momenten"', $html);
        $this->assertStringContainsString('<span class="rijritme-agenda__aantal">2 vrij</span>', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
        $this->assertStringContainsString('aria-pressed="false"', $html);
    }

    public function test_today_without_moments_is_muted_and_never_full(): void
    {
        $html = Agenda::render(['slots' => $this->slotsFor(['2037-12-11' => ['09:00']])], Agenda::MODE_STANDALONE, 14, false, '', self::TODAY);

        $this->assertStringContainsString('<span class="rijritme-agenda__dag rijritme-agenda__dag--voorbij rijritme-agenda__dag--vandaag" aria-label="vandaag, donderdag 10 december" role="img"><span class="rijritme-agenda__datum">10</span><span class="rijritme-agenda__vandaag">vandaag</span></span>', $html);
        $this->assertStringContainsString('<span class="rijritme-agenda__dag rijritme-agenda__dag--geen" aria-label="maandag 14 december, geen vrije momenten" role="img"><span class="rijritme-agenda__datum">14</span><span class="rijritme-agenda__aantal">vol</span></span>', $html, 'a later day without moments is full');
        $this->assertStringContainsString('<span class="rijritme-agenda__dag rijritme-agenda__dag--voorbij" aria-hidden="true"><span class="rijritme-agenda__datum">9</span></span>', $html);
    }

    public function test_today_with_moments_stays_bookable(): void
    {
        $html = Agenda::render(['slots' => $this->slotsFor(['2037-12-10' => ['16:00', '17:00']])], Agenda::MODE_FORM, 14, false, '', self::TODAY);

        $this->assertStringContainsString('<button type="button" class="rijritme-agenda__dag rijritme-agenda__dag--vrij rijritme-agenda__dag--vandaag" data-date="2037-12-10" aria-pressed="false" aria-label="vandaag, donderdag 10 december, 2 vrije momenten"><span class="rijritme-agenda__datum">10</span><span class="rijritme-agenda__vandaag">vandaag</span><span class="rijritme-agenda__aantal">2 vrij</span></button>', $html);
    }

    public function test_cells_show_the_day_number_and_each_week_its_months(): void
    {
        $html = Agenda::render(['slots' => $this->slotsFor(['2037-12-11' => ['09:00']])], Agenda::MODE_STANDALONE, 14, false, '', self::TODAY);
        $this->assertStringContainsString('<div class="rijritme-agenda__week" data-week="0"><p class="rijritme-agenda__maand" aria-hidden="true" data-nieuw="1">december</p><div class="rijritme-agenda__dagen">', $html);
        $this->assertStringContainsString('<div class="rijritme-agenda__week" data-week="1"><p class="rijritme-agenda__maand" aria-hidden="true" data-nieuw="0" hidden>december</p>', $html, 'same month: no heading');
        $this->assertStringNotContainsString(' dec<', $html, 'no month in the cells');
        $this->assertStringContainsString('aria-label="vrijdag 11 december, 1 vrij moment"', $html, 'the month stays in the cell names');

        $model = Agenda::model($this->days(['2037-12-29' => ['09:00']]), '2037-12-24');
        $this->assertSame('december', Agenda::months($model['weeks'][0]));
        $this->assertSame('december / januari', Agenda::months($model['weeks'][1]), 'Mon 28 Dec to Sat 2 Jan');
        $this->assertSame('januari', Agenda::months($model['weeks'][2]));
        $this->assertTrue(Agenda::startsMonth($model['weeks'], 0));
        $this->assertTrue(Agenda::startsMonth($model['weeks'], 1), 'a week across two months');
        $this->assertFalse(Agenda::startsMonth($model['weeks'], 2), 'the next week in january');

        $february = Agenda::model($this->days(['2038-01-29' => ['09:00']]), '2038-01-28', 7);
        $this->assertTrue(Agenda::startsMonth($february['weeks'], 1), 'Mon 1 Feb after a week that ended in january');
    }

    public function test_a_week_in_view_first_always_has_its_month(): void
    {
        $html = Agenda::render(['slots' => $this->slotsFor(['2037-12-22' => ['09:00']])], Agenda::MODE_STANDALONE, 14, true, '', self::TODAY);

        $this->assertStringContainsString('<div class="rijritme-agenda__week" data-week="2"><p class="rijritme-agenda__maand" aria-hidden="true" data-nieuw="0">december</p>', $html, 'compact opens on week 2');
    }

    public function test_in_the_form_times_are_buttons_and_there_is_no_link_list(): void
    {
        $html = Agenda::render(['slots' => $this->slotsFor(['2037-12-11' => ['09:00']])], Agenda::MODE_FORM, 14, false, '', self::TODAY);

        $this->assertStringNotContainsString('rijritme-agenda__lijst', $html);
        $this->assertStringContainsString('<button type="button" class="rijritme-agenda__tijd" data-start="2037-12-11T09:00:00+01:00"', $html);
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
        $data = ['slots' => $this->slotsFor(['2037-12-11' => ['09:00']])];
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

    public function test_the_calendar_in_the_form_has_a_visible_heading(): void
    {
        $this->respond(200, $this->trialOffer());

        $html = TrialLessonForm::form([]);

        $this->assertStringContainsString('<fieldset class="rijritme-proefles__veld rijritme-proefles__moment" data-veld="start"><legend class="rijritme-proefles__legenda">Kies een dag en tijd</legend><label for="rijritme-start">Moment</label><select id="rijritme-start"', $html);
        $this->assertStringContainsString('<span id="rijritme-start-fout" class="rijritme-proefles__fout"></span></fieldset>', $html);
        $this->assertStringContainsString('<div class="rijritme-proefles__veld" data-veld="email">', $html, 'other fields stay plain');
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
