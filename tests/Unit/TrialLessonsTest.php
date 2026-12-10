<?php

namespace Rijritme\Tests\Unit;

use Rijritme\Dates;
use Rijritme\TrialLessons;
use Rijritme\Tests\TestCase;

class TrialLessonsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->configure();
    }

    public function test_dutch_day_names_whatever_the_site_language(): void
    {
        $this->assertSame('dinsdag 15 december', Dates::day('2026-12-15'));
        $this->assertSame('dinsdag 15 december om 10:00', Dates::moment('2026-12-15', '10:00'));
        $this->assertSame('', Dates::day('15-12-2026'));
    }

    public function test_moments_are_kept_briefly_and_fetched_once(): void
    {
        $this->respond(200, $this->trialOffer());

        $first = TrialLessons::offer();
        $second = TrialLessons::offer();

        $this->assertSame(TrialLessons::STATE_OK, $first['state']);
        $this->assertSame($first, $second);
        $this->assertCount(1, $this->requests);
        $this->assertSame('https://agenda.example.test/api/v1/proefles', $this->requests[0]['url']);
        $this->assertSame(TrialLessons::OFFER_TTL, $this->ttls[TrialLessons::OFFER_CACHE]);
        $this->assertSame('Rijschool De Vaart', $first['data']['school']);
    }

    public function test_an_error_is_kept_only_half_a_minute(): void
    {
        $this->responses[] = new \WP_Error('x', 'timed out');

        $this->assertSame(TrialLessons::STATE_ERROR, TrialLessons::offer()['state']);
        $this->assertSame(TrialLessons::ERROR_TTL, $this->ttls[TrialLessons::OFFER_CACHE]);
    }

    public function test_module_off_is_recognised_by_the_planners_404(): void
    {
        $this->respond(404, ['message' => 'De proeflesplanner staat uit.']);
        $this->assertSame(TrialLessons::STATE_OFF, TrialLessons::offer()['state']);

        TrialLessons::forget();
        $this->respond(404, '<html>Not Found</html>');
        $this->assertSame(TrialLessons::STATE_ERROR, TrialLessons::offer()['state'], 'another 404 is an error, not "off"');
    }

    public function test_without_an_address_nothing_is_asked(): void
    {
        $this->configure('');

        $this->assertSame(TrialLessons::STATE_UNCONFIGURED, TrialLessons::offer()['state']);
        $this->assertSame([], $this->requests);
    }

    public function test_days_group_upcoming_moments_and_skip_past_ones(): void
    {
        $offer = TrialLessons::validateOffer($this->trialOffer(['slots' => [$this->slot(-1, '10:00'), $this->slot(1, '10:00'), $this->slot(1, '14:30'), $this->slot(2, '09:00'), ['start' => 'kapot']]]));

        $days = TrialLessons::days($offer);

        $this->assertCount(2, $days);
        $this->assertSame(['10:00', '14:30'], array_column($days[0]['slots'], 'time'));
        $this->assertSame(Dates::day($this->slot(1, '10:00')['date']), $days[0]['label']);
    }

    public function test_next_moment_is_kept_ten_minutes(): void
    {
        $this->respond(200, $this->trialOffer());

        $next = TrialLessons::next();
        TrialLessons::next();

        $this->assertSame('10:00', $next['slot']['time']);
        $this->assertCount(1, $this->requests);
        $this->assertSame(TrialLessons::NEXT_TTL, $this->ttls[TrialLessons::NEXT_CACHE]);
    }

    public function test_a_kept_next_moment_that_has_passed_is_looked_up_again(): void
    {
        $this->transients[TrialLessons::NEXT_CACHE] = ['state' => TrialLessons::STATE_OK, 'slot' => $this->slot(-1, '10:00')];
        $this->respond(200, $this->trialOffer());

        $this->assertSame($this->slot(1, '10:00')['start'], TrialLessons::next()['slot']['start']);
        $this->assertCount(1, $this->requests);
    }

    public function test_honeypot_gives_the_normal_thanks_and_sends_nothing(): void
    {
        $result = TrialLessons::submit($this->trialInput(['website' => 'https://spam.example']), '203.0.113.5');

        $this->assertSame(TrialLessons::SENT, $result['status']);
        $this->assertSame(TrialLessons::THANKS, $result['message']);
        $this->assertSame([], $this->requests);
    }

    public function test_missing_fields_are_checked_here_with_the_planners_words(): void
    {
        $this->respond(200, $this->trialOffer());

        $result = TrialLessons::submit(['first_name' => ' ', 'email' => 'geen-adres', 'phone' => '12', 'start' => ''], '203.0.113.5');

        $this->assertSame(TrialLessons::INVALID, $result['status']);
        $this->assertSame('Vul je voornaam in.', $result['errors']['first_name']);
        $this->assertSame('Vul je achternaam in.', $result['errors']['last_name']);
        $this->assertSame('Dit e-mailadres klopt niet.', $result['errors']['email']);
        $this->assertSame('Dit telefoonnummer klopt niet.', $result['errors']['phone']);
        $this->assertSame('Kies een moment.', $result['errors']['start']);
        $this->assertArrayNotHasKey('lesson_type', $result['errors'], 'the only lesson type is chosen for the visitor');
        $this->assertCount(1, $this->requests, 'only the GET; nothing posted');
    }

    public function test_a_request_is_forwarded_as_json_and_the_planners_thanks_shown(): void
    {
        $this->respond(200, $this->trialOffer());
        $this->respond(201, ['message' => 'Bedankt! Je aanvraag is binnen.', 'request' => []]);

        $result = TrialLessons::submit($this->trialInput(['whatsapp_opt_in' => '1']), '203.0.113.5');

        $this->assertSame(TrialLessons::SENT, $result['status']);
        $this->assertSame('Bedankt! Je aanvraag is binnen.', $result['message']);
        $this->assertSame(Dates::moment($this->slot(1, '10:00')['date'], '10:00'), $result['moment']);

        $post = $this->requests[1];
        $this->assertSame('POST', $post['method']);
        $this->assertSame('https://agenda.example.test/api/v1/proefles', $post['url']);
        $body = json_decode($post['args']['body'], true);
        $this->assertSame('sanne@example.nl', $body['email']);
        $this->assertSame($this->slot(1, '10:00')['start'], $body['start']);
        $this->assertArrayNotHasKey('remark', $body);
        $this->assertArrayNotHasKey('website', $body);
        $this->assertArrayNotHasKey('whatsapp_opt_in', $body, 'no WhatsApp consent when the school does not send WhatsApp');
        $this->assertArrayNotHasKey(TrialLessons::OFFER_CACHE, $this->transients, 'moments fetched again after a request');
    }

    public function test_whatsapp_consent_is_sent_when_the_school_uses_whatsapp(): void
    {
        $this->respond(200, $this->trialOffer(['whatsapp' => true]));
        $this->respond(201, ['message' => 'Bedankt!']);

        TrialLessons::submit($this->trialInput(['whatsapp_opt_in' => '1']), '203.0.113.5');

        $body = json_decode($this->requests[1]['args']['body'], true);
        $this->assertTrue($body['whatsapp_opt_in']);
        $this->assertFalse($body['whatsapp_marketing_opt_in']);
    }

    public function test_the_planners_field_messages_are_passed_through(): void
    {
        $this->respond(200, $this->trialOffer());
        $this->respond(422, [
            'message' => 'Controleer de gegevens en probeer het opnieuw.',
            'errors' => [
                'email' => ['Er loopt al een aanvraag voor een proefles met dit e-mailadres. De rijschool neemt contact met je op.'],
                'start' => ['Dit moment is niet meer vrij. Kies een ander moment.'],
                'onbekend' => ['wordt genegeerd'],
            ],
        ]);

        $result = TrialLessons::submit($this->trialInput(), '203.0.113.5');

        $this->assertSame(TrialLessons::INVALID, $result['status']);
        $this->assertSame('Er loopt al een aanvraag voor een proefles met dit e-mailadres. De rijschool neemt contact met je op.', $result['errors']['email']);
        $this->assertSame(['email', 'start'], array_keys($result['errors']));
        $this->assertArrayNotHasKey(TrialLessons::OFFER_CACHE, $this->transients, 'a taken moment refreshes the list');
    }

    public function test_too_many_requests_shows_the_planners_message(): void
    {
        $this->respond(200, $this->trialOffer());
        $this->respond(429, ['message' => 'Te veel aanvragen achter elkaar. Probeer het later opnieuw.']);

        $result = TrialLessons::submit($this->trialInput(), '203.0.113.5');

        $this->assertSame(TrialLessons::BUSY, $result['status']);
        $this->assertSame('Te veel aanvragen achter elkaar. Probeer het later opnieuw.', $result['message']);
    }

    public function test_module_switched_off_between_showing_and_sending(): void
    {
        $this->respond(200, $this->trialOffer());
        $this->respond(404, ['message' => 'De proeflesplanner staat uit.']);

        $this->assertSame(TrialLessons::OFF, TrialLessons::submit($this->trialInput(), '203.0.113.5')['status']);
    }

    public function test_a_moment_that_is_no_longer_offered_is_checked_once_more_and_refused(): void
    {
        $this->respond(200, $this->trialOffer(['slots' => [$this->slot(2, '09:00')]]));
        $this->respond(200, $this->trialOffer(['slots' => [$this->slot(2, '09:00')]]));

        $result = TrialLessons::submit($this->trialInput(), '203.0.113.5');

        $this->assertSame('Dit moment is niet meer vrij. Kies een ander moment.', $result['errors']['start']);
        $this->assertCount(2, $this->requests, 'two GETs, no POST');
    }

    public function test_one_visitor_cannot_use_up_the_sites_share(): void
    {
        $this->respond(200, $this->trialOffer());
        for ($i = 0; $i < TrialLessons::VISITOR_LIMIT; $i++) {
            $this->respond(422, ['message' => 'x', 'errors' => ['email' => ['Er loopt al een aanvraag.']]]);
            TrialLessons::submit($this->trialInput(), '203.0.113.5');
        }

        $result = TrialLessons::submit($this->trialInput(), '203.0.113.5');

        $this->assertSame(TrialLessons::BUSY, $result['status']);
        $this->assertCount(1 + TrialLessons::VISITOR_LIMIT, $this->requests);
        $this->respond(201, ['message' => 'Bedankt!']);
        $this->assertSame(TrialLessons::SENT, TrialLessons::submit($this->trialInput(), '198.51.100.7')['status'], 'another visitor still can');
    }

    public function test_planner_down_gives_one_plain_sentence(): void
    {
        $this->respond(200, $this->trialOffer());
        $this->responses[] = new \WP_Error('x', 'cURL error 28');

        $result = TrialLessons::submit($this->trialInput(), '203.0.113.5');

        $this->assertSame(TrialLessons::ERROR, $result['status']);
        $this->assertStringNotContainsString('cURL', $result['message']);
    }
}
