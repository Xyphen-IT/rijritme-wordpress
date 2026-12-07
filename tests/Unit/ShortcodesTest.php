<?php

namespace Rijritme\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Rijritme\Shortcodes;
use Rijritme\Tests\TestCase;

class ShortcodesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->configure();
        $this->seedStore();
    }

    public function test_price_of_a_package(): void
    {
        $this->assertSame(
            "<span class=\"rijritme-prijs\" data-pakket=\"startpakket\">€\u{00A0}1.499,00</span>",
            Shortcodes::price(['pakket' => 'startpakket'])
        );
    }

    public function test_other_fields(): void
    {
        $this->assertStringContainsString("€\u{00A0}74,65", Shortcodes::price(['pakket' => 'startpakket', 'veld' => 'uurtarief']));
        $this->assertStringContainsString('>17<', Shortcodes::price(['pakket' => 'startpakket', 'veld' => 'uren']));
        $this->assertStringContainsString("€\u{00A0}230,00", Shortcodes::price(['pakket' => 'startpakket', 'veld' => 'cbr']));
        $this->assertStringContainsString('>Startpakket 17 uur incl. examen AVB en AVD<', Shortcodes::price(['pakket' => 'startpakket', 'veld' => 'omschrijving']));
    }

    public function test_cents_follow_the_attribute_or_the_setting(): void
    {
        $this->assertStringContainsString("€\u{00A0}75<", Shortcodes::price(['pakket' => 'proefles', 'centen' => 'nee']));
        $this->assertStringContainsString("€\u{00A0}74,65<", Shortcodes::price(['pakket' => 'startpakket', 'veld' => 'uurtarief', 'centen' => 'nee']));

        $this->configure('https://agenda.example.test', 'auto');
        $this->assertStringContainsString("€\u{00A0}75<", Shortcodes::price(['pakket' => 'proefles']));
        $this->assertStringContainsString("€\u{00A0}75,00<", Shortcodes::price(['pakket' => 'proefles', 'centen' => 'ja']));
    }

    public function test_unknown_package_or_field_shows_the_fallback_escaped(): void
    {
        $this->assertSame('op aanvraag', Shortcodes::price(['pakket' => 'bestaat-niet', 'standaard' => 'op aanvraag']));
        $this->assertSame('', Shortcodes::price(['pakket' => 'proefles', 'veld' => 'kleur']));
        $this->assertSame('&lt;b&gt;x&lt;/b&gt;', Shortcodes::price(['pakket' => 'nee', 'standaard' => '<b>x</b>']));
    }

    public function test_slug_is_forgiving_about_case_and_spaces(): void
    {
        $this->assertStringContainsString('data-pakket="proefles"', Shortcodes::price(['pakket' => ' Proefles ']));
    }

    public function test_names_from_rijritme_are_escaped(): void
    {
        $this->seedStore($this->priceList([
            ['slug' => 'x', 'name' => '<script>alert(1)</script>', 'description' => '"quote"', 'hours' => 1, 'total_cents' => 100, 'cbr_cents' => 0, 'hourly_rate_cents' => 100],
        ]));

        $html = Shortcodes::packages([]);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_package_cards_in_order_with_details(): void
    {
        $html = Shortcodes::packages([]);

        $this->assertLessThan(strpos($html, 'data-pakket="startpakket"'), strpos($html, 'data-pakket="proefles"'));
        $this->assertStringContainsString('<h3 class="rijritme-pakket__naam">Startpakket</h3>', $html);
        $this->assertStringContainsString('<li>17 uur</li>', $html);
        $this->assertStringContainsString("<li>€\u{00A0}74,65 per uur</li>", $html);
        $this->assertStringContainsString("<li>Inclusief CBR-examenkosten €\u{00A0}230,00</li>", $html);
        $this->assertStringContainsString('Alle prijzen zijn inclusief btw.', $html);
        $this->assertSame(1, substr_count($html, 'per uur'), 'no hourly rate on a one-hour package');
        $this->assertStringNotContainsString('rijritme-pakket__omschrijving">Proefles', $html, 'description equal to the name is left out');
    }

    public function test_choosing_packages_heading_and_hiding_the_hourly_rate(): void
    {
        $html = Shortcodes::packages(['pakketten' => 'startpakket, proefles, weg', 'kop' => 'h2', 'uurtarief' => 'nee']);

        $this->assertLessThan(strpos($html, 'data-pakket="proefles"'), strpos($html, 'data-pakket="startpakket"'));
        $this->assertStringContainsString('<h2 class="rijritme-pakket__naam">', $html);
        $this->assertStringNotContainsString('per uur', $html);

        $this->assertStringContainsString('<h3 ', Shortcodes::packages(['kop' => 'script']), 'only known heading tags');
    }

    public function test_empty_list_shows_the_fallback_or_nothing(): void
    {
        $this->seedStore($this->priceList([]));

        $this->assertSame('', Shortcodes::packages([]));
        $this->assertSame('<p class="rijritme-pakketten__leeg">Prijzen op aanvraag</p>', Shortcodes::packages(['standaard' => 'Prijzen op aanvraag']));
    }

    public function test_css_can_be_switched_off(): void
    {
        Filters\expectApplied('rijritme_load_css')->once()->andReturn(false);
        Functions\expect('wp_enqueue_style')->never();

        $this->assertStringContainsString('rijritme-pakketten', Shortcodes::packages([]));
    }
}
