<?php

namespace Rijritme\Tests\Unit;

use Brain\Monkey\Functions;
use Rijritme\Admin;
use Rijritme\Settings;
use Rijritme\SiteCheck;
use Rijritme\Tests\TestCase;
use Rijritme\TrialLessons;
use Rijritme\Visitor;

class SiteKeyTest extends TestCase
{
    private const KEY = 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789wxyz';

    /** @var list<string> */
    private $settingsErrors = [];

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['REMOTE_ADDR'] = '84.1.2.3';
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);

        Functions\when('add_settings_error')->alias(function ($setting, $code, $message) {
            $this->settingsErrors[] = $message;
        });
        Functions\when('absint')->alias(function ($value) {
            return abs((int) $value);
        });
        Functions\when('get_post_type')->justReturn('page');
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);
        parent::tearDown();
    }

    private function withKey(array $extra = []): void
    {
        $this->configure('https://agenda.example.test', 'always', array_merge(['site_key' => self::KEY], $extra));
    }

    public function test_without_a_key_no_key_or_address_is_sent(): void
    {
        $this->configure();
        $this->respond(200, $this->trialOffer());

        TrialLessons::offer();

        $this->assertArrayNotHasKey(TrialLessons::KEY_HEADER, $this->requests[0]['args']['headers']);
        $this->assertArrayNotHasKey(TrialLessons::VISITOR_HEADER, $this->requests[0]['args']['headers']);
        $this->assertSame('', TrialLessons::keyState());
    }

    public function test_with_a_key_the_key_and_the_visitors_address_go_along(): void
    {
        $this->withKey();
        $this->respond(200, $this->trialOffer());
        $this->respond(201, ['message' => 'Bedankt!']);

        TrialLessons::offer();
        $result = TrialLessons::submit($this->trialInput(), Visitor::ip());

        $this->assertSame(TrialLessons::SENT, $result['status']);
        foreach ($this->requests as $request) {
            $this->assertSame(self::KEY, $request['args']['headers'][TrialLessons::KEY_HEADER]);
            $this->assertSame('84.1.2.3', $request['args']['headers'][TrialLessons::VISITOR_HEADER]);
        }
        $this->assertSame(TrialLessons::KEY_OK, TrialLessons::keyState());
    }

    public function test_a_refused_key_is_remembered_and_the_call_repeated_without_it(): void
    {
        $this->withKey();
        $this->respond(401, ['message' => 'De sleutel van de website klopt niet.']);
        $this->respond(200, $this->trialOffer());

        $offer = TrialLessons::offer();

        $this->assertSame(TrialLessons::STATE_OK, $offer['state'], 'visitors still see the moments');
        $this->assertCount(2, $this->requests);
        $this->assertArrayNotHasKey(TrialLessons::KEY_HEADER, $this->requests[1]['args']['headers']);
        $this->assertArrayNotHasKey(TrialLessons::VISITOR_HEADER, $this->requests[1]['args']['headers']);
        $this->assertSame(TrialLessons::KEY_REFUSED, TrialLessons::keyState());
    }

    public function test_a_request_with_a_refused_key_still_reaches_the_planner(): void
    {
        $this->withKey();
        $this->respond(200, $this->trialOffer());
        $this->respond(401, ['message' => 'De sleutel van de website klopt niet.']);
        $this->respond(201, ['message' => 'Bedankt!']);

        $result = TrialLessons::submit($this->trialInput(), '84.1.2.3');

        $this->assertSame(TrialLessons::SENT, $result['status']);
        $this->assertSame('POST', $this->requests[2]['method']);
        $this->assertArrayNotHasKey(TrialLessons::KEY_HEADER, $this->requests[2]['args']['headers']);
        $this->assertSame($this->requests[1]['args']['body'], $this->requests[2]['args']['body']);
        $this->assertSame(TrialLessons::KEY_REFUSED, TrialLessons::keyState());
    }

    public function test_the_key_state_is_written_only_when_it_changes(): void
    {
        $this->withKey();
        $this->options[TrialLessons::KEY_STATE_OPTION] = ['state' => TrialLessons::KEY_OK, 'at' => 123];
        $this->respond(200, $this->trialOffer());

        TrialLessons::offer();

        $this->assertSame(123, $this->options[TrialLessons::KEY_STATE_OPTION]['at']);
    }

    public function test_a_server_error_says_nothing_about_the_key(): void
    {
        $this->withKey();
        $this->respond(502, 'Bad Gateway');

        TrialLessons::offer();

        $this->assertSame('', TrialLessons::keyState());
    }

    public function test_visitor_address_and_the_proxy_setting(): void
    {
        $server = ['REMOTE_ADDR' => '172.16.0.5', 'HTTP_X_FORWARDED_FOR' => '10.0.0.8, 84.1.2.3, 162.158.1.1'];

        $this->assertSame('172.16.0.5', Visitor::ip($server, false), 'X-Forwarded-For is not trusted without the setting');
        $this->assertSame('84.1.2.3', Visitor::ip($server, true), 'the first public address');
        $this->assertSame('172.16.0.5', Visitor::ip(['REMOTE_ADDR' => '172.16.0.5', 'HTTP_X_FORWARDED_FOR' => '10.0.0.8, onzin'], true));
        $this->assertSame('2a02:a400::1', Visitor::ip(['REMOTE_ADDR' => '2a02:a400::1'], false));
        $this->assertSame('', Visitor::ip(['REMOTE_ADDR' => 'onzin'], false));

        $this->withKey(['behind_proxy' => true]);
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '84.9.9.9';
        $this->assertSame('84.9.9.9', Visitor::ip());
    }

    public function test_a_pasted_key_is_cleaned_and_checked(): void
    {
        $this->assertSame(self::KEY, Settings::normaliseSiteKey("  AbCdEfGhIjKlMnOpQrSt\nUvWxYz0123456789wxyz "));
        $this->assertSame('', Settings::normaliseSiteKey('   '));
        $this->assertNull(Settings::normaliseSiteKey('te-kort'));
        $this->assertNull(Settings::normaliseSiteKey(self::KEY.'x'));
    }

    public function test_saving_keeps_replaces_or_removes_the_key(): void
    {
        $this->withKey();
        $base = ['url' => 'https://agenda.example.test', 'interval' => 'hourly', 'cents' => 'always'];

        $this->assertSame(self::KEY, Admin::sanitize($base + ['site_key' => ''])['site_key'], 'an empty field keeps the key');

        $other = str_repeat('Z', 40);
        $this->assertSame($other, Admin::sanitize($base + ['site_key' => ' '.$other])['site_key']);

        $this->assertSame(self::KEY, Admin::sanitize($base + ['site_key' => 'mijn-wachtwoord'])['site_key']);
        $this->assertSame(['Deze sleutel klopt niet. Kopieer hem opnieuw in Rijritme onder Instellingen, Agenda, Proeflesplanner, met de knop Kopiëren.'], $this->settingsErrors);

        $this->assertSame('', Admin::sanitize($base + ['site_key' => '', 'site_key_remove' => '1'])['site_key']);

        $this->assertTrue(Admin::sanitize($base + ['behind_proxy' => '1'])['behind_proxy']);
        $this->assertFalse(Admin::sanitize($base)['behind_proxy']);

        // WordPress runs the callback a second time on a new option, with the saved array as input.
        $saved = Admin::sanitize($base + ['site_key' => self::KEY, 'behind_proxy' => '1']);
        $this->assertSame($saved, Admin::sanitize($saved));
    }

    public function test_the_field_never_shows_the_whole_key(): void
    {
        $this->withKey();
        $this->options[TrialLessons::KEY_STATE_OPTION] = ['state' => TrialLessons::KEY_REFUSED, 'at' => time()];

        $html = Admin::siteKeyField('rijritme_settings');

        $this->assertStringNotContainsString(self::KEY, $html);
        $this->assertStringContainsString('type="password"', $html);
        $this->assertStringContainsString('value=""', $html);
        $this->assertStringContainsString('Opgeslagen sleutel eindigt op wxyz.', $html);
        $this->assertStringContainsString('Rijritme herkent deze sleutel niet.', $html);
        $this->assertStringContainsString('Sleutel weghalen', $html);

        $this->configure();
        $this->assertStringContainsString('Maak de sleutel in Rijritme onder Instellingen, Agenda, Proeflesplanner', Admin::siteKeyField('rijritme_settings'));
    }

    public function test_a_new_key_is_tried_at_once(): void
    {
        $this->withKey();
        $this->options[TrialLessons::KEY_STATE_OPTION] = ['state' => TrialLessons::KEY_REFUSED, 'at' => 1];
        $this->transients[TrialLessons::OFFER_CACHE] = ['state' => TrialLessons::STATE_OK, 'data' => null, 'message' => null];
        $this->respond(200, $this->trialOffer());

        Admin::settingsChanged(['url' => 'https://agenda.example.test', 'site_key' => ''], ['url' => 'https://agenda.example.test', 'site_key' => self::KEY]);

        $this->assertCount(1, $this->requests);
        $this->assertSame(self::KEY, $this->requests[0]['args']['headers'][TrialLessons::KEY_HEADER]);
        $this->assertSame(TrialLessons::KEY_OK, TrialLessons::keyState());
    }

    /** @return array<string, array> */
    private function rows(array $trialKey): array
    {
        $facts = [
            'trial_key' => $trialKey + ['configured' => true, 'module_on' => true, 'hint' => '', 'refused' => false],
            'planner' => ['configured' => true, 'has_prices' => true, 'switched_off' => false, 'stale' => false, 'error' => null, 'fetched' => '10 december 2026 09:00'],
            'core' => ['current' => true, 'version' => '7.1', 'latest' => '7.1'],
            'updates' => ['plugins' => 0, 'themes' => 0],
            'php' => ['version' => '8.3.14', 'check' => ['recommended_version' => '8.3', 'is_supported' => true, 'is_secure' => true, 'is_acceptable' => true, 'is_lower_than_future_minimum' => false]],
            'https' => true,
            'backup' => 'UpdraftPlus',
            'security' => 'Wordfence',
            'cron' => ['disabled' => false, 'late_minutes' => 0],
        ];

        $rows = [];
        foreach (SiteCheck::rows($facts) as $row) {
            $rows[$row['key']] = $row;
        }

        return $rows;
    }

    public function test_websitecheck_row_for_the_key(): void
    {
        $missing = $this->rows([]);
        $this->assertSame(['planner', 'trial_key', 'core'], array_slice(array_keys($missing), 0, 3), 'right under the link with Rijritme');
        $this->assertSame(SiteCheck::WARNING, $missing['trial_key']['status']);
        $this->assertSame('Proefles-sleutel', $missing['trial_key']['title']);
        $this->assertStringContainsString('Instellingen, Agenda, Proeflesplanner', $missing['trial_key']['text']);
        $this->assertStringContainsString('page=rijritme-instellingen', $missing['trial_key']['action']['url']);

        $refused = $this->rows(['hint' => 'wxyz', 'refused' => true])['trial_key'];
        $this->assertSame(SiteCheck::BAD, $refused['status']);
        $this->assertStringContainsString('Rijritme herkent de sleutel niet', $refused['text']);

        $good = $this->rows(['hint' => 'wxyz'])['trial_key'];
        $this->assertSame(SiteCheck::GOOD, $good['status']);
        $this->assertSame('De sleutel is ingesteld (eindigt op wxyz). Aanvragen tellen per bezoeker.', $good['text']);

        $this->assertArrayNotHasKey('trial_key', $this->rows(['module_on' => false]), 'no row while the planner is off and there is no key');
        $this->assertArrayNotHasKey('trial_key', $this->rows(['configured' => false]));
    }

    public function test_facts_read_the_key_state_after_asking_for_the_moments(): void
    {
        $this->withKey();
        $this->respond(401, ['message' => 'De sleutel van de website klopt niet.']);
        $this->respond(200, $this->trialOffer());
        Functions\when('get_site_transient')->justReturn(false);
        Functions\when('get_bloginfo')->justReturn('7.1');

        $facts = SiteCheck::facts();

        $this->assertTrue($facts['trial_key']['refused']);
        $this->assertTrue($facts['trial_key']['module_on']);
        $this->assertSame('wxyz', $facts['trial_key']['hint']);
    }
}
