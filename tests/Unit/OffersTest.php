<?php

namespace Rijritme\Tests\Unit;

use Brain\Monkey\Filters;
use Rijritme\Dashboard;
use Rijritme\Offers;
use Rijritme\SiteCheck;
use Rijritme\Tests\TestCase;
use Rijritme\TrialLessons;

class OffersTest extends TestCase
{
    public function test_links_carry_topic_source_and_encoded_site(): void
    {
        $this->assertSame(
            'https://platform.rijritme.nl/hulp?onderwerp=wordpress_maintenance&bron=wordpress&site=https%3A%2F%2Frijschooldevaart.example',
            Offers::url(Offers::MAINTENANCE)
        );
        foreach (Offers::TOPICS as $topic) {
            $this->assertStringContainsString('onderwerp='.$topic.'&', Offers::url($topic));
        }
    }

    public function test_base_url_can_be_changed(): void
    {
        Filters\expectApplied('rijritme_help_url')->once()->andReturn('https://platform.example.test/hulp?taal=nl');

        $this->assertSame('https://platform.example.test/hulp?taal=nl&onderwerp=business_email&bron=wordpress&site=https%3A%2F%2Frijschooldevaart.example', Offers::url(Offers::EMAIL));
    }

    public function test_buttons_open_a_new_tab_and_send_nothing_themselves(): void
    {
        $html = Offers::maintenanceCard(false);

        $this->assertStringContainsString('target="_blank" rel="noopener"', $html);
        $this->assertStringContainsString('vanaf € 39 per maand (excl. btw)', $html);
        $this->assertStringContainsString('beveiliging met Imunify360', $html);
        $this->assertStringNotContainsString('·', $html.Offers::migrationCard().Offers::emailCard('a@b.nl').Offers::domainRow());
    }

    public function test_maintenance_card_stands_out_when_the_check_found_something(): void
    {
        $this->assertStringContainsString('rijritme-aanbod--uitgelicht', Offers::maintenanceCard(true));
        $this->assertStringContainsString('button-primary', Offers::maintenanceCard(true));
        $this->assertStringNotContainsString('rijritme-aanbod--uitgelicht', Offers::maintenanceCard(false));
    }

    public function test_free_mail_addresses_get_the_email_card_in_front(): void
    {
        $this->assertSame('gmail.com', Offers::freeMailDomain('rijschool.devaart@Gmail.com'));
        $this->assertSame('ziggo.nl', Offers::freeMailDomain('info@ziggo.nl'));
        $this->assertNull(Offers::freeMailDomain('info@rijschooldevaart.example'));
        $this->assertNull(Offers::freeMailDomain('geen-adres'));

        $free = Offers::emailCard('rijschool.devaart@hotmail.com');
        $this->assertStringContainsString('rijritme-aanbod--uitgelicht', $free);
        $this->assertStringContainsString('Je site gebruikt nu een adres van hotmail.com.', $free);
        $this->assertStringContainsString('onderwerp=business_email', $free);

        $own = Offers::emailCard('info@rijschooldevaart.example');
        $this->assertStringNotContainsString('uitgelicht', $own);
        $this->assertStringContainsString('E-mail op je eigen domein, zoals info@jouwrijschool.nl', $own);
    }

    public function test_dashboard_shows_one_button_for_the_most_important_point(): void
    {
        $row = function (string $key, string $status, ?array $action = null, bool $hosting = false) {
            return ['key' => $key, 'status' => $status, 'title' => ucfirst($key), 'text' => 'Uitleg.', 'action' => $action, 'hosting' => $hosting];
        };
        $planner = $row('planner', SiteCheck::GOOD);

        $html = Dashboard::html([$planner, $row('backup', SiteCheck::WARNING, null, true), $row('updates', SiteCheck::BAD, ['url' => 'https://rijschooldevaart.example/wp-admin/update-core.php', 'label' => 'Naar Updates'])], null, true);
        $this->assertSame(1, substr_count($html, 'class="button'));
        $this->assertStringContainsString('Naar Updates', $html);

        $html = Dashboard::html([$planner, $row('backup', SiteCheck::WARNING, null, true)], ['state' => TrialLessons::STATE_OK, 'slot' => ['date' => '2026-12-15', 'time' => '10:00', 'start' => '2026-12-15T10:00:00+01:00']], true);
        $this->assertStringContainsString('Eerstvolgende vrije proefles: dinsdag 15 december om 10:00.', $html);
        $this->assertStringContainsString('onderwerp=wordpress_maintenance', $html);
        $this->assertSame(1, substr_count($html, 'class="button'));

        $html = Dashboard::html([$planner, $row('backup', SiteCheck::WARNING, null, true)], null, false);
        $this->assertStringNotContainsString('platform.rijritme.nl', $html, 'offers hidden');
        $this->assertStringContainsString('Naar de websitecheck', $html);

        $this->assertStringContainsString('Je website is in orde.', Dashboard::html([$planner], null, true));
    }

    public function test_offers_setting_defaults_to_shown(): void
    {
        $this->assertTrue(\Rijritme\Settings::showOffers());
        $this->configure('https://agenda.example.test', 'always', ['offers' => false]);
        $this->assertFalse(\Rijritme\Settings::showOffers());
    }
}
