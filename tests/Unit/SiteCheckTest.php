<?php

namespace Rijritme\Tests\Unit;

use Rijritme\SiteCheck;
use Rijritme\Tests\TestCase;

class SiteCheckTest extends TestCase
{
    private function facts(array $overrides = []): array
    {
        return array_replace_recursive([
            'planner' => ['configured' => true, 'has_prices' => true, 'switched_off' => false, 'stale' => false, 'error' => null, 'fetched' => '10 december 2026 09:00'],
            'core' => ['current' => true, 'version' => '7.1', 'latest' => '7.1'],
            'updates' => ['plugins' => 0, 'themes' => 0],
            'php' => ['version' => '8.3.14', 'check' => ['recommended_version' => '8.3', 'is_supported' => true, 'is_secure' => true, 'is_acceptable' => true, 'is_lower_than_future_minimum' => false]],
            'https' => true,
            'backup' => 'UpdraftPlus',
            'security' => 'Wordfence',
            'cron' => ['disabled' => false, 'late_minutes' => 0],
        ], $overrides);
    }

    /** @return array<string, array> */
    private function rows(array $overrides = []): array
    {
        $rows = [];
        foreach (SiteCheck::rows($this->facts($overrides)) as $row) {
            $rows[$row['key']] = $row;
        }

        return $rows;
    }

    public function test_a_healthy_site_is_all_green(): void
    {
        $rows = $this->rows();

        $this->assertSame(['planner', 'core', 'updates', 'php', 'https', 'backup', 'security', 'cron'], array_keys($rows));
        $this->assertSame([SiteCheck::GOOD], array_values(array_unique(array_column($rows, 'status'))));
        $this->assertFalse(SiteCheck::needsAttention(array_values($rows)));
        $this->assertNull(SiteCheck::mostImportant(array_values($rows)));
        $this->assertSame('Gekoppeld. De prijzen zijn bijgewerkt op 10 december 2026 09:00.', $rows['planner']['text']);
    }

    public function test_planner_rows(): void
    {
        $this->assertSame(SiteCheck::BAD, $this->rows(['planner' => ['configured' => false]])['planner']['status']);
        $this->assertSame(SiteCheck::WARNING, $this->rows(['planner' => ['switched_off' => true, 'has_prices' => false]])['planner']['status']);
        $this->assertSame(SiteCheck::BAD, $this->rows(['planner' => ['stale' => true]])['planner']['status']);
        $this->assertSame(SiteCheck::WARNING, $this->rows(['planner' => ['error' => 'down']])['planner']['status']);
        $this->assertStringContainsString('admin.php?page=rijritme-instellingen', $this->rows(['planner' => ['configured' => false]])['planner']['action']['url']);
    }

    public function test_updates_waiting(): void
    {
        $rows = $this->rows(['core' => ['current' => false, 'latest' => '7.2'], 'updates' => ['plugins' => 2, 'themes' => 1]]);

        $this->assertSame(SiteCheck::WARNING, $rows['core']['status']);
        $this->assertStringContainsString('7.2', $rows['core']['text']);
        $this->assertSame(SiteCheck::WARNING, $rows['updates']['status']);
        $this->assertSame('3 updates wachten. Werk ze bij via Updates.', $rows['updates']['text']);
        $this->assertStringEndsWith('update-core.php', $rows['updates']['action']['url']);
        $this->assertSame(SiteCheck::BAD, $this->rows(['updates' => ['plugins' => 5]])['updates']['status']);
    }

    public function test_unknown_update_state_is_not_alarming(): void
    {
        $facts = $this->facts();
        $facts['core'] = null;
        $facts['updates'] = null;
        $rows = SiteCheck::rows($facts);

        $this->assertSame(SiteCheck::UNKNOWN, $rows[1]['status']);
        $this->assertSame(SiteCheck::UNKNOWN, $rows[2]['status']);
        $this->assertFalse(SiteCheck::needsAttention($rows));
    }

    public function test_php_follows_wordpress_own_check(): void
    {
        $old = $this->rows(['php' => ['version' => '7.4.33', 'check' => ['is_supported' => false]]])['php'];
        $this->assertSame(SiteCheck::WARNING, $old['status']);
        $this->assertSame('PHP 7.4.33 is verouderd. Vraag je hosting om PHP 8.3 of hoger.', $old['text']);
        $this->assertTrue($old['hosting']);

        $this->assertSame(SiteCheck::BAD, $this->rows(['php' => ['check' => ['is_secure' => false]]])['php']['status']);
        $this->assertSame(SiteCheck::WARNING, $this->rows(['php' => ['check' => ['is_lower_than_future_minimum' => true]]])['php']['status']);

        $facts = $this->facts();
        $facts['php']['check'] = false;
        $this->assertSame(SiteCheck::UNKNOWN, SiteCheck::rows($facts)[3]['status']);
    }

    public function test_no_https_backup_or_security_plugin(): void
    {
        $facts = $this->facts(['https' => false]);
        $facts['backup'] = null;
        $facts['security'] = null;
        $rows = SiteCheck::rows($facts);

        $this->assertSame(SiteCheck::BAD, $rows[4]['status']);
        $this->assertSame('Back-ups: onbekend', $rows[5]['title']);
        $this->assertSame(SiteCheck::WARNING, $rows[5]['status']);
        $this->assertSame('Beveiliging: onbekend', $rows[6]['title']);
        $this->assertSame(SiteCheck::WARNING, $rows[6]['status']);
        $this->assertSame('https', SiteCheck::mostImportant($rows)['key'], 'red before orange');
    }

    public function test_cron(): void
    {
        $this->assertSame(SiteCheck::WARNING, $this->rows(['cron' => ['late_minutes' => 30]])['cron']['status']);
        $this->assertSame(SiteCheck::BAD, $this->rows(['cron' => ['late_minutes' => 90]])['cron']['status']);
        $this->assertSame('Geplande taken lopen op tijd, via je hosting.', $this->rows(['cron' => ['disabled' => true]])['cron']['text']);

        $now = 1_800_000_000;
        $this->assertSame(0, SiteCheck::cronLateMinutes([], $now));
        $this->assertSame(0, SiteCheck::cronLateMinutes([$now + 60 => []], $now));
        $this->assertSame(45, SiteCheck::cronLateMinutes([$now - 2700 => [], $now - 60 => [], 'version' => 2], $now));
    }

    public function test_known_plugins_are_recognised_by_folder(): void
    {
        $this->assertSame('UpdraftPlus', SiteCheck::activePlugin(SiteCheck::BACKUP_PLUGINS, ['akismet/akismet.php', 'updraftplus/updraftplus.php']));
        $this->assertSame('Wordfence', SiteCheck::activePlugin(SiteCheck::SECURITY_PLUGINS, ['wordfence/wordfence.php']));
        $this->assertNull(SiteCheck::activePlugin(SiteCheck::BACKUP_PLUGINS, ['hello.php', 'not-updraftplus/x.php']));
    }
}
