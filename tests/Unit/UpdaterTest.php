<?php

namespace Rijritme\Tests\Unit;

use Rijritme\Updater;
use Rijritme\Tests\TestCase;

class UpdaterTest extends TestCase
{
    private const PLUGIN = ['UpdateURI' => Updater::UPDATE_URI, 'Version' => '0.1.0'];

    private function release(string $tag = 'v0.2.0', array $extra = []): array
    {
        $version = ltrim($tag, 'v');

        return $extra + [
            'tag_name' => $tag,
            'html_url' => 'https://github.com/Xyphen-IT/rijritme-wordpress/releases/tag/'.$tag,
            'draft' => false,
            'prerelease' => false,
            'assets' => [[
                'name' => 'rijritme-'.$version.'.zip',
                'browser_download_url' => 'https://github.com/Xyphen-IT/rijritme-wordpress/releases/download/'.$tag.'/rijritme-'.$version.'.zip',
            ]],
        ];
    }

    public function test_offers_the_latest_release_and_caches_it(): void
    {
        $this->respond(200, $this->release());

        $update = Updater::offer(false, self::PLUGIN, 'rijritme/rijritme.php');

        $this->assertSame('0.2.0', $update['version']);
        $this->assertSame('rijritme', $update['slug']);
        $this->assertStringEndsWith('/v0.2.0/rijritme-0.2.0.zip', $update['package']);
        $this->assertSame(Updater::API, $this->requests[0]['url']);

        Updater::offer(false, self::PLUGIN, 'rijritme/rijritme.php');
        $this->assertCount(1, $this->requests, 'second check comes from the transient');
    }

    public function test_leaves_other_plugins_alone(): void
    {
        $this->assertFalse(Updater::offer(false, ['UpdateURI' => 'https://github.com/someone/else'], 'else/else.php'));
        $this->assertSame([], $this->requests);
    }

    public function test_a_failed_check_offers_nothing_and_is_remembered(): void
    {
        $this->respond(503, 'down');

        $this->assertFalse(Updater::offer(false, self::PLUGIN, 'rijritme/rijritme.php'));
        $this->assertFalse(Updater::offer(false, self::PLUGIN, 'rijritme/rijritme.php'));
        $this->assertCount(1, $this->requests);
    }

    public function test_ignores_prereleases_and_foreign_download_urls(): void
    {
        $this->respond(200, $this->release('v0.3.0', ['prerelease' => true]));
        $this->assertNull(Updater::latest());

        $this->transients = [];
        $this->respond(200, $this->release('v0.3.0', ['assets' => [['name' => 'rijritme-0.3.0.zip', 'browser_download_url' => 'https://evil.example/rijritme-0.3.0.zip']]]));
        $this->assertNull(Updater::latest());
    }
}
