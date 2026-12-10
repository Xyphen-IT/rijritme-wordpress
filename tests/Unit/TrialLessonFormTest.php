<?php

namespace Rijritme\Tests\Unit;

use Brain\Monkey\Functions;
use Rijritme\Dates;
use Rijritme\TrialLessonForm;
use Rijritme\TrialLessons;
use Rijritme\Tests\TestCase;

class TrialLessonFormTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->configure();
        Functions\when('sanitize_key')->alias(function ($key) {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
        });
        Functions\when('wp_unslash')->returnArg();
        $_GET = [];
    }

    public function test_module_off_renders_nothing_for_visitors(): void
    {
        $this->respond(404, ['message' => 'De proeflesplanner staat uit.']);

        $this->assertSame('', TrialLessonForm::form([]));
        $this->assertSame('', TrialLessonForm::next([]));
    }

    public function test_module_off_shows_admins_what_to_do(): void
    {
        $this->isAdmin = true;
        $this->respond(404, ['message' => 'De proeflesplanner staat uit.']);

        $html = TrialLessonForm::form([]);

        $this->assertStringContainsString('Alleen jij ziet dit', $html);
        $this->assertStringContainsString('Modules', $html);
    }

    public function test_the_form_works_without_javascript(): void
    {
        $this->respond(200, $this->trialOffer());

        $html = TrialLessonForm::form([]);

        $this->assertStringContainsString('<form id="rijritme-proefles" class="rijritme-proefles" method="post"', $html);
        $this->assertStringContainsString('<optgroup label="'.ucfirst(Dates::day($this->slot(1, '10:00')['date'])).'">', $html);
        $this->assertStringContainsString('value="'.$this->slot(1, '14:30')['start'].'"', $html);
        $this->assertStringContainsString('name="website" tabindex="-1"', $html, 'honeypot field');
        $this->assertStringContainsString('name="_rijritme_nonce"', $html);
        $this->assertStringContainsString('<input type="hidden" name="lesson_type" value="car_lesson">', $html, 'one lesson type needs no choice');
        $this->assertStringContainsString('Een proefles duurt 60 minuten.', $html);
        $this->assertStringContainsString('Rijschool De Vaart gebruikt je gegevens om je proefles te regelen.', $html);
        $this->assertStringNotContainsString('WhatsApp', $html);
    }

    public function test_whatsapp_checkboxes_only_when_the_school_uses_whatsapp(): void
    {
        $this->respond(200, $this->trialOffer(['whatsapp' => true, 'lesson_types' => [['value' => 'car_lesson', 'label' => 'Autorijles'], ['value' => 'mc_avb', 'label' => 'Motorrijles AVB']]]));
        Functions\when('get_privacy_policy_url')->justReturn('https://rijschooldevaart.example/privacy/');

        $html = TrialLessonForm::form([]);

        $this->assertStringContainsString('name="whatsapp_opt_in"', $html);
        $this->assertStringContainsString('name="whatsapp_marketing_opt_in"', $html);
        $this->assertStringNotContainsString(' checked', $html, 'both empty by default');
        $this->assertStringContainsString('<select id="rijritme-lesson_type" name="lesson_type"', $html);
        $this->assertStringContainsString('href="https://rijschooldevaart.example/privacy/"', $html);
    }

    public function test_errors_and_typed_values_come_back_without_javascript(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $this->trialInput(['first_name' => '<b>Sanne</b>', 'email' => 'fout', TrialLessonForm::MARKER => '1', TrialLessonForm::NONCE_FIELD => 'goede-nonce']);
        $this->respond(200, $this->trialOffer());

        TrialLessonForm::handlePost();
        $html = TrialLessonForm::form([]);

        $this->assertStringContainsString('Controleer de gegevens en probeer het opnieuw.', $html);
        $this->assertStringContainsString('aria-invalid="true">', $html);
        $this->assertStringContainsString('<span id="rijritme-email-fout" class="rijritme-proefles__fout">Dit e-mailadres klopt niet.</span>', $html);
        $this->assertStringContainsString('value="&lt;b&gt;Sanne&lt;/b&gt;"', $html);
        $this->assertStringContainsString('selected>', $html, 'chosen moment stays chosen');
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD']);
    }

    public function test_an_old_page_gets_a_clear_message_instead_of_an_error(): void
    {
        $result = TrialLessonForm::process($this->trialInput(), 'verlopen');

        $this->assertSame(TrialLessons::INVALID, $result['status']);
        $this->assertStringContainsString('klik nog een keer op Proefles aanvragen', $result['message']);
        $this->assertSame([], $this->requests);
    }

    public function test_thank_you_state_after_the_redirect(): void
    {
        $this->transients[TrialLessonForm::DONE_CACHE.'abc123'] = ['message' => TrialLessons::THANKS, 'moment' => 'woensdag 16 december om 10:00'];
        $_GET[TrialLessonForm::MARKER] = 'abc123';

        $html = TrialLessonForm::form([]);

        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('Je koos: woensdag 16 december om 10:00.', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertSame([], $this->requests);
    }

    public function test_rest_answers_with_the_right_status_code(): void
    {
        $this->respond(200, $this->trialOffer());

        $response = TrialLessonForm::restSubmit(new \WP_REST_Request($this->trialInput(['email' => '', TrialLessonForm::NONCE_FIELD => 'goede-nonce'])));

        $this->assertSame(422, $response->status);
        $this->assertSame('Vul je e-mailadres in.', $response->data['errors']['email']);
        $this->assertSame('no-store', $response->headers['Cache-Control']);
    }

    public function test_rest_offer_gives_fresh_moments_and_a_fresh_nonce(): void
    {
        $this->respond(200, $this->trialOffer());

        $response = TrialLessonForm::restOffer();

        $this->assertSame('goede-nonce', $response->data['nonce']);
        $this->assertCount(2, $response->data['days']);
        $this->assertSame(Dates::moment($this->slot(1, '10:00')['date'], '10:00'), $response->data['next']);
    }

    public function test_next_free_trial_lesson_line_links_to_the_chosen_page(): void
    {
        $this->configure('https://agenda.example.test', 'always', ['trial_page' => 12]);
        $this->respond(200, $this->trialOffer());

        $html = TrialLessonForm::next([]);

        $this->assertStringContainsString('Eerstvolgende vrije proefles: <strong class="rijritme-volgende-proefles__moment">'.Dates::moment($this->slot(1, '10:00')['date'], '10:00').'</strong>', $html);
        $this->assertStringContainsString('href="https://rijschooldevaart.example/?page_id=12&rijritme_moment='.rawurlencode($this->slot(1, '10:00')['start']).'#rijritme-proefles">Plan je proefles</a>', $html, 'the button preselects that moment');
        $this->assertStringContainsString('href="https://rijschooldevaart.example/proefles">Boek nu</a>', TrialLessonForm::next(['link' => 'https://rijschooldevaart.example/proefles', 'knop' => 'Boek nu']));
    }

    public function test_next_line_without_moments_shows_the_fallback(): void
    {
        $this->respond(200, $this->trialOffer(['slots' => []]));

        $this->assertSame('Bel ons', TrialLessonForm::next(['standaard' => 'Bel ons']));
    }
}
