<?php

namespace Rijritme\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Rijritme\Refresher;
use Rijritme\Store;

/** Unit tests against Brain Monkey stubs with options and transients kept in memory. */
abstract class TestCase extends BaseTestCase
{
    /** @var array<string, mixed> */
    protected $options = [];

    /** @var array<string, mixed> */
    protected $transients = [];

    /** @var list<array{url: string, args: array}> */
    protected $requests = [];

    /** @var list<mixed> */
    protected $responses = [];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Store::flushMemo();
        Refresher::resetForTests();

        Functions\stubEscapeFunctions();
        Functions\stubTranslationFunctions();

        Functions\when('get_option')->alias(function ($name, $default = false) {
            return array_key_exists($name, $this->options) ? $this->options[$name] : $default;
        });
        Functions\when('update_option')->alias(function ($name, $value) {
            $this->options[$name] = $value;

            return true;
        });
        Functions\when('delete_option')->alias(function ($name) {
            unset($this->options[$name]);

            return true;
        });
        Functions\when('get_transient')->alias(function ($name) {
            return $this->transients[$name] ?? false;
        });
        Functions\when('set_transient')->alias(function ($name, $value) {
            $this->transients[$name] = $value;

            return true;
        });
        Functions\when('delete_transient')->alias(function ($name) {
            unset($this->transients[$name]);

            return true;
        });
        Functions\when('shortcode_atts')->alias(function (array $defaults, $atts) {
            $atts = (array) $atts;
            $out = [];
            foreach ($defaults as $name => $default) {
                $out[$name] = array_key_exists($name, $atts) ? $atts[$name] : $default;
            }

            return $out;
        });
        Functions\when('is_wp_error')->alias(function ($thing) {
            return $thing instanceof \WP_Error;
        });
        Functions\when('wp_remote_get')->alias(function ($url, $args = []) {
            $this->requests[] = ['url' => $url, 'args' => $args];

            return array_shift($this->responses) ?? new \WP_Error('none', 'no response queued');
        });
        Functions\when('wp_remote_retrieve_response_code')->alias(function ($response) {
            return is_array($response) ? $response['response']['code'] : '';
        });
        Functions\when('wp_remote_retrieve_body')->alias(function ($response) {
            return is_array($response) ? $response['body'] : '';
        });
        Functions\when('wp_remote_retrieve_header')->alias(function ($response, $header) {
            return is_array($response) ? ($response['headers'][strtolower($header)] ?? '') : '';
        });
        Functions\when('plugins_url')->justReturn('https://site.test/wp-content/plugins/rijritme/assets/rijritme.css');
        Functions\when('wp_enqueue_style')->justReturn(null);
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    protected function configure(string $url = 'https://agenda.example.test', string $cents = 'always'): void
    {
        $this->options['rijritme_settings'] = ['url' => $url, 'interval' => 'hourly', 'cents' => $cents];
    }

    protected function respond(int $code, $body = '', array $headers = []): void
    {
        $this->responses[] = [
            'response' => ['code' => $code],
            'body' => is_array($body) ? json_encode($body) : $body,
            'headers' => array_change_key_case($headers, CASE_LOWER),
        ];
    }

    protected function priceList(?array $packages = null): array
    {
        return [
            'version' => 1,
            'school' => ['name' => 'Rijschool Voorbeeld'],
            'currency' => 'EUR',
            'vat_included' => true,
            'packages' => $packages ?? [
                ['slug' => 'proefles', 'name' => 'Proefles', 'description' => 'Proefles', 'hours' => 1, 'total_cents' => 7500, 'cbr_cents' => 0, 'hourly_rate_cents' => 7500],
                ['slug' => 'startpakket', 'name' => 'Startpakket', 'description' => 'Startpakket 17 uur incl. examen AVB en AVD', 'hours' => 17, 'total_cents' => 149900, 'cbr_cents' => 23000, 'hourly_rate_cents' => 7465],
            ],
        ];
    }

    /** Puts a fetched list in the store as if the cron had run. */
    protected function seedStore(?array $list = null): void
    {
        $this->options['rijritme_prices'] = [
            'data' => \Rijritme\Refresher::validate($list ?? $this->priceList()),
            'etag' => '"abc"',
            'fetched_at' => time(),
            'checked_at' => time(),
            'error' => null,
        ];
        Store::flushMemo();
    }
}
