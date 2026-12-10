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

    /** @var bool */
    protected $isAdmin = false;

    /** @var array<string, int> */
    protected $ttls = [];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Store::flushMemo();
        Refresher::resetForTests();
        \Rijritme\TrialLessonForm::resetForTests();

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
        Functions\when('set_transient')->alias(function ($name, $value, $ttl = 0) {
            $this->transients[$name] = $value;
            $this->ttls[$name] = $ttl;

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
        Functions\when('wp_remote_post')->alias(function ($url, $args = []) {
            $this->requests[] = ['url' => $url, 'args' => $args, 'method' => 'POST'];

            return array_shift($this->responses) ?? new \WP_Error('none', 'no response queued');
        });
        Functions\when('wp_json_encode')->alias('json_encode');
        Functions\when('wp_date')->alias(function ($format, $timestamp = null) {
            return gmdate($format, $timestamp ?? time());
        });
        Functions\when('wp_hash')->alias('md5');
        Functions\when('home_url')->alias(function ($path = '') {
            return 'https://rijschooldevaart.example'.$path;
        });
        Functions\when('admin_url')->alias(function ($path = '') {
            return 'https://rijschooldevaart.example/wp-admin/'.$path;
        });
        Functions\when('rest_url')->alias(function ($path = '') {
            return 'https://rijschooldevaart.example/wp-json/'.$path;
        });
        Functions\when('current_user_can')->alias(function () {
            return $this->isAdmin;
        });
        Functions\when('wp_verify_nonce')->alias(function ($nonce) {
            return $nonce === 'goede-nonce' ? 1 : false;
        });
        Functions\when('wp_create_nonce')->justReturn('goede-nonce');
        Functions\when('wp_nonce_field')->justReturn('<input type="hidden" name="_rijritme_nonce" value="goede-nonce">');
        Functions\when('get_privacy_policy_url')->justReturn('');
        Functions\when('wp_enqueue_script')->justReturn(null);
        Functions\when('get_permalink')->alias(function ($id) {
            return 'https://rijschooldevaart.example/?page_id='.$id;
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

    protected function configure(string $url = 'https://agenda.example.test', string $cents = 'always', array $extra = []): void
    {
        $this->options['rijritme_settings'] = array_merge(['url' => $url, 'interval' => 'hourly', 'cents' => $cents], $extra);
    }

    /** The planner's GET /api/v1/proefles answer, with moments tomorrow and the day after. */
    protected function trialOffer(array $overrides = []): array
    {
        return array_merge([
            'version' => 1,
            'school' => ['name' => 'Rijschool De Vaart'],
            'duration_minutes' => 60,
            'whatsapp' => false,
            'lesson_types' => [['value' => 'car_lesson', 'label' => 'Autorijles']],
            'slots' => [
                $this->slot(1, '10:00'),
                $this->slot(1, '14:30'),
                $this->slot(2, '09:00'),
            ],
        ], $overrides);
    }

    protected function slot(int $daysAhead, string $time): array
    {
        $date = gmdate('Y-m-d', time() + $daysAhead * 86400);

        return [
            'start' => $date.'T'.$time.':00+01:00',
            'end' => $date.'T'.$time.':00+01:00',
            'date' => $date,
            'time' => $time,
            'label' => 'x',
        ];
    }

    /** A valid request for the first moment of trialOffer(). */
    protected function trialInput(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Sanne',
            'last_name' => 'de Boer',
            'email' => 'Sanne@example.nl',
            'phone' => '06 12345678',
            'lesson_type' => 'car_lesson',
            'start' => $this->slot(1, '10:00')['start'],
            'remark' => '',
            'website' => '',
        ], $overrides);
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
