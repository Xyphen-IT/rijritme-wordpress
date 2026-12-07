<?php

namespace Rijritme\Tests\Unit;

use Rijritme\Money;
use Rijritme\Settings;
use Rijritme\Tests\TestCase;

class MoneyAndSettingsTest extends TestCase
{
    public function test_amounts_are_written_the_dutch_way(): void
    {
        $this->assertSame("€\u{00A0}1.499,00", Money::euro(149900));
        $this->assertSame("€\u{00A0}74,65", Money::euro(7465));
        $this->assertSame("€\u{00A0}0,05", Money::euro(5));
        $this->assertSame("€\u{00A0}1.499", Money::euro(149900, 'auto'));
        $this->assertSame("€\u{00A0}74,65", Money::euro(7465, 'auto'), 'an amount with cents keeps them');
    }

    public function test_hours_drop_trailing_zeros(): void
    {
        $this->assertSame('17', Money::hours(17.0));
        $this->assertSame('1,5', Money::hours(1.5));
        $this->assertSame('0,75', Money::hours(0.75));
    }

    public function test_address_is_reduced_to_scheme_and_host(): void
    {
        $this->assertSame('https://agenda.example.nl', Settings::normaliseUrl(' agenda.example.nl/admin/login '));
        $this->assertSame('https://agenda.example.nl', Settings::normaliseUrl('https://Agenda.Example.nl/api/v1/prijzen'));
        $this->assertSame('http://localhost:8123', Settings::normaliseUrl('http://localhost:8123'));
        $this->assertSame('http://rijritme.test', Settings::normaliseUrl('http://rijritme.test'));
        $this->assertSame('', Settings::normaliseUrl(''));
        $this->assertNull(Settings::normaliseUrl('http://agenda.example.nl'), 'plain http only for local hosts');
        $this->assertNull(Settings::normaliseUrl('ftp://agenda.example.nl'));
        $this->assertNull(Settings::normaliseUrl('https://'));
    }

    public function test_endpoint_follows_the_address(): void
    {
        $this->assertSame('', Settings::endpoint());

        $this->configure('https://agenda.example.nl');
        $this->assertSame('https://agenda.example.nl/api/v1/prijzen', Settings::endpoint());
        $this->assertSame('hourly', Settings::interval());
    }
}
