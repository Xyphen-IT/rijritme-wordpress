<?php

namespace Rijritme\Tests\Unit;

use Brain\Monkey\Actions;
use Rijritme\Refresher;
use Rijritme\Store;
use Rijritme\Tests\TestCase;

class RefresherTest extends TestCase
{
    public function test_nothing_happens_without_an_address(): void
    {
        $this->assertSame(Refresher::RESULT_SKIPPED, Refresher::refresh());
        $this->assertSame([], $this->requests);
    }

    public function test_a_new_list_is_stored_and_page_caches_are_emptied(): void
    {
        $this->configure();
        $this->respond(200, $this->priceList(), ['ETag' => '"v1"']);
        Actions\expectDone('rijritme_purge_page_cache')->once();
        Actions\expectDone('rijritme_prices_changed')->once();

        $this->assertSame(Refresher::RESULT_UPDATED, Refresher::refresh());

        $this->assertSame('https://agenda.example.test/api/v1/prijzen', $this->requests[0]['url']);
        $this->assertArrayNotHasKey('If-None-Match', $this->requests[0]['args']['headers'], 'nothing to compare with yet');
        $state = $this->options['rijritme_prices'];
        $this->assertSame('"v1"', $state['etag']);
        $this->assertNull($state['error']);
        $this->assertSame(['proefles', 'startpakket'], array_column($state['data']['packages'], 'slug'));
        $this->assertSame([], $this->transients, 'lock released');
    }

    public function test_unchanged_list_sends_the_etag_and_keeps_the_prices_without_purging(): void
    {
        $this->configure();
        $this->seedStore();
        $this->options['rijritme_prices']['fetched_at'] = 1;
        Store::flushMemo();
        $this->respond(304);
        Actions\expectDone('rijritme_purge_page_cache')->never();

        $this->assertSame(Refresher::RESULT_UNCHANGED, Refresher::refresh());

        $this->assertSame('"abc"', $this->requests[0]['args']['headers']['If-None-Match']);
        $this->assertGreaterThan(1, $this->options['rijritme_prices']['fetched_at']);
        $this->assertCount(2, Store::packages());
    }

    public function test_same_list_with_a_200_does_not_purge(): void
    {
        $this->configure();
        $this->seedStore();
        $this->respond(200, $this->priceList(), ['ETag' => '"abc"']);
        Actions\expectDone('rijritme_purge_page_cache')->never();

        $this->assertSame(Refresher::RESULT_UNCHANGED, Refresher::refresh());
    }

    public function test_when_rijritme_is_down_the_last_prices_stay(): void
    {
        $this->configure();
        $this->seedStore();
        $this->responses[] = new \WP_Error('http_request_failed', 'cURL error 28: timed out');

        $this->assertSame(Refresher::RESULT_ERROR, Refresher::refresh());

        $this->assertCount(2, Store::packages());
        $this->assertStringContainsString('timed out', $this->options['rijritme_prices']['error']);
    }

    public function test_server_error_and_unreadable_answers_keep_the_prices(): void
    {
        $this->configure();
        $this->seedStore();
        $this->respond(500, 'oops');
        $this->respond(200, '<html>login</html>');
        $this->respond(404, '<html>Not Found</html>');

        $this->assertSame(Refresher::RESULT_ERROR, Refresher::refresh());
        $this->assertSame(Refresher::RESULT_ERROR, Refresher::refresh());
        $this->assertSame(Refresher::RESULT_ERROR, Refresher::refresh(), 'a 404 page from elsewhere is an error, not "switched off"');
        $this->assertCount(2, Store::packages());
    }

    public function test_module_switched_off_in_rijritme_clears_the_prices(): void
    {
        $this->configure();
        $this->seedStore();
        $this->respond(404, ['message' => 'Prijzen op de website staan uit.']);
        Actions\expectDone('rijritme_purge_page_cache')->once();

        $this->assertSame(Refresher::RESULT_DISABLED, Refresher::refresh());

        $this->assertSame([], Store::packages());
        $this->assertStringContainsString('staan uit', $this->options['rijritme_prices']['error']);
    }

    public function test_invalid_packages_are_dropped(): void
    {
        $list = $this->priceList([
            ['slug' => 'goed', 'name' => 'Goed', 'total_cents' => 100],
            ['slug' => 'Fout Slug', 'name' => 'Fout', 'total_cents' => 100],
            ['slug' => 'geen-prijs', 'name' => 'Geen prijs', 'total_cents' => '100'],
        ]);

        $this->assertSame(['goed'], array_column(Refresher::validate($list)['packages'], 'slug'));
        $this->assertNull(Refresher::validate(['version' => 2, 'packages' => []]));
    }

    public function test_a_running_refresh_is_not_started_twice(): void
    {
        $this->configure();
        $this->transients[Refresher::LOCK] = 1;

        $this->assertSame(Refresher::RESULT_SKIPPED, Refresher::refresh());
        $this->assertSame([], $this->requests);
    }

    public function test_first_page_view_fetches_once_and_then_waits_for_the_retry_window(): void
    {
        $this->configure();
        $this->responses[] = new \WP_Error('x', 'down');

        Refresher::maybeFirstFetch();
        Refresher::maybeFirstFetch();
        $this->assertCount(1, $this->requests, 'once per request');
        $this->assertSame(3, $this->requests[0]['args']['timeout'], 'short timeout on a page view');

        Refresher::resetForTests();
        Refresher::maybeFirstFetch();
        $this->assertCount(1, $this->requests, 'a failed first fetch is retried after five minutes, not on every view');
    }

    public function test_after_a_list_exists_page_views_never_fetch(): void
    {
        $this->configure();
        $this->seedStore();

        Refresher::maybeFirstFetch();

        $this->assertSame([], $this->requests);
    }

    public function test_stale_after_a_week(): void
    {
        $this->configure();
        $this->seedStore();
        $this->assertFalse(Refresher::isStale());

        $this->options['rijritme_prices']['fetched_at'] = time() - Refresher::STALE_AFTER - 1;
        Store::flushMemo();
        $this->assertTrue(Refresher::isStale());
    }
}
