<?php

namespace Rijritme;

/**
 * Talks to the trial lesson planner of Rijritme: GET {planner}/api/v1/proefles (free moments) and
 * POST {planner}/api/v1/proefles (a request, not an appointment). Visitors never call the planner
 * themselves: WordPress forwards, so caching plugins and CORS play no part.
 */
final class TrialLessons
{
    public const STATE_OK = 'ok';

    public const STATE_OFF = 'off';

    public const STATE_ERROR = 'error';

    public const STATE_UNCONFIGURED = 'unconfigured';

    public const SENT = 'sent';

    public const INVALID = 'invalid';

    public const BUSY = 'busy';

    public const OFF = 'off';

    public const ERROR = 'error';

    /** The planner says the agenda changes: keep the moments only briefly. */
    public const OFFER_CACHE = 'rijritme_trial_offer';

    public const OFFER_TTL = 120;

    public const ERROR_TTL = 30;

    public const NEXT_CACHE = 'rijritme_trial_next';

    public const NEXT_TTL = 600;

    /**
     * The planner allows 3 requests a minute and 10 a day per address. Without a key every request comes from
     * this server's address; with the school's key the planner counts per visitor. This per-visitor limit
     * keeps one visitor from using up the site's share either way.
     */
    public const VISITOR_LIMIT = 3;

    public const VISITOR_WINDOW = 600;

    public const HONEYPOT = 'website';

    /** The school's website key (Settings::siteKey()) and the visitor's address, sent on every planner call. */
    public const KEY_HEADER = 'X-Rijritme-Site-Key';

    public const VISITOR_HEADER = 'X-Rijritme-Visitor-Ip';

    /** Whether the planner accepted the key on the last call: ['state' => ok|refused, 'at' => time]. */
    public const KEY_STATE_OPTION = 'rijritme_site_key_state';

    public const KEY_OK = 'ok';

    public const KEY_REFUSED = 'refused';

    /** Same text as the planner's answer (TrialLessonController::THANKS), used when its answer has none. */
    public const THANKS = 'Bedankt! Je aanvraag is binnen. Het is nog geen vaste afspraak: de rijschool bevestigt je proefles of stelt een ander moment voor, per e-mail.';

    public const FIELDS = ['first_name', 'last_name', 'email', 'phone', 'lesson_type', 'start', 'remark'];

    /** @return array{state: string, data: ?array, message: ?string} */
    public static function offer(bool $fresh = false): array
    {
        $endpoint = Settings::trialEndpoint();
        if ($endpoint === '') {
            return ['state' => self::STATE_UNCONFIGURED, 'data' => null, 'message' => null];
        }

        $cached = $fresh ? false : get_transient(self::OFFER_CACHE);
        if (is_array($cached) && isset($cached['state'])) {
            return $cached;
        }

        $offer = self::fetch($endpoint);
        set_transient(self::OFFER_CACHE, $offer, $offer['state'] === self::STATE_ERROR ? self::ERROR_TTL : self::OFFER_TTL);

        return $offer;
    }

    public static function forget(): void
    {
        delete_transient(self::OFFER_CACHE);
        delete_transient(self::NEXT_CACHE);
    }

    /** ok, refused, or '' when no call with this key has been answered yet. */
    public static function keyState(): string
    {
        $state = get_option(self::KEY_STATE_OPTION, []);

        return is_array($state) && in_array($state['state'] ?? '', [self::KEY_OK, self::KEY_REFUSED], true) ? $state['state'] : '';
    }

    public static function forgetKeyState(): void
    {
        delete_option(self::KEY_STATE_OPTION);
    }

    /**
     * The first free moment, kept for ten minutes; a kept moment that has passed is looked up again.
     *
     * @return array{state: string, slot: ?array}
     */
    public static function next(): array
    {
        $cached = get_transient(self::NEXT_CACHE);
        if (is_array($cached) && isset($cached['state']) && ($cached['slot'] === null || self::upcoming($cached['slot']))) {
            return $cached;
        }

        $offer = self::offer();
        $next = ['state' => $offer['state'], 'slot' => null];
        foreach ($offer['data']['slots'] ?? [] as $slot) {
            if (self::upcoming($slot)) {
                $next['slot'] = $slot;
                break;
            }
        }

        if ($offer['state'] !== self::STATE_UNCONFIGURED) {
            set_transient(self::NEXT_CACHE, $next, $offer['state'] === self::STATE_ERROR ? self::ERROR_TTL : self::NEXT_TTL);
        }

        return $next;
    }

    /**
     * Checks what the planner would check (same Dutch messages), then forwards.
     *
     * @param array<string, mixed> $input
     * @return array{status: string, message: string, errors: array<string, string>, moment: string}
     */
    public static function submit(array $input, string $visitor): array
    {
        $data = self::clean($input);

        // A bot that fills the hidden field gets the normal answer and nothing is sent.
        if (trim((string) ($input[self::HONEYPOT] ?? '')) !== '') {
            return self::result(self::SENT, self::THANKS, [], self::momentOf($data['start']));
        }

        $offer = self::offer();
        if ($offer['state'] === self::STATE_OFF || $offer['state'] === self::STATE_UNCONFIGURED) {
            return self::result(self::OFF, __('Proeflessen aanvragen kan op dit moment niet via de website. Neem contact op met de rijschool.', 'rijritme'));
        }
        if ($offer['state'] !== self::STATE_OK) {
            return self::result(self::ERROR, self::unreachable());
        }

        $types = array_column($offer['data']['lesson_types'], 'value');
        if ($data['lesson_type'] === '' && count($types) === 1) {
            $data['lesson_type'] = $types[0];
        }

        $errors = self::validate($data, $types);
        if (! isset($errors['start']) && ! self::offers($offer['data'], $data['start'])) {
            $offer = self::offer(true);
            if ($offer['state'] !== self::STATE_OK || ! self::offers($offer['data'], $data['start'])) {
                $errors['start'] = __('Dit moment is niet meer vrij. Kies een ander moment.', 'rijritme');
            }
        }
        if ($errors !== []) {
            return self::result(self::INVALID, __('Controleer de gegevens en probeer het opnieuw.', 'rijritme'), $errors);
        }

        if (! self::allowVisitor($visitor)) {
            return self::result(self::BUSY, __('Je hebt net al een aanvraag verstuurd. Wacht tien minuten of neem contact op met de rijschool.', 'rijritme'));
        }

        $body = $data;
        if ($body['remark'] === '') {
            unset($body['remark']);
        }
        if (! empty($offer['data']['whatsapp'])) {
            $body['whatsapp_opt_in'] = ! empty($input['whatsapp_opt_in']);
            $body['whatsapp_marketing_opt_in'] = ! empty($input['whatsapp_marketing_opt_in']);
        }

        return self::post($body);
    }

    /** @param array<string, string> $body */
    private static function post(array $body): array
    {
        $response = self::send('POST', Settings::trialEndpoint(), [
            'timeout' => 10,
            'redirection' => 0,
            'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
            'body' => wp_json_encode($body),
            'user-agent' => 'Rijritme-WordPress/'.RIJRITME_VERSION,
            'limit_response_size' => 64 * 1024,
        ]);

        if (is_wp_error($response)) {
            return self::result(self::ERROR, self::unreachable());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $json = json_decode((string) wp_remote_retrieve_body($response), true);
        $json = is_array($json) ? $json : [];
        $message = is_string($json['message'] ?? null) && $json['message'] !== '' ? $json['message'] : null;

        if ($code === 201) {
            self::forget();

            return self::result(self::SENT, $message ?? self::THANKS, [], self::momentOf($body['start']));
        }

        if ($code === 422) {
            $errors = [];
            foreach ((array) ($json['errors'] ?? []) as $field => $messages) {
                $first = is_array($messages) ? reset($messages) : $messages;
                if (in_array($field, self::FIELDS, true) && is_string($first)) {
                    $errors[$field] = $first;
                }
            }
            if (isset($errors['start'])) {
                self::forget();
            }

            return self::result(self::INVALID, $message ?? __('Controleer de gegevens en probeer het opnieuw.', 'rijritme'), $errors);
        }

        if ($code === 429) {
            return self::result(self::BUSY, $message ?? __('Te veel aanvragen achter elkaar. Probeer het later opnieuw.', 'rijritme'));
        }

        if ($code === 404 && self::isSwitchedOff($json)) {
            self::forget();

            return self::result(self::OFF, __('Proeflessen aanvragen kan op dit moment niet via de website. Neem contact op met de rijschool.', 'rijritme'));
        }

        return self::result(self::ERROR, self::unreachable());
    }

    /**
     * One call to the planner, with the key and the visitor's address when a key is set. The planner answers
     * 401 to a key it does not know, before it counts anything: that is remembered for the Websitecheck and
     * the call is repeated without the key, so visitors can still ask for a trial lesson.
     *
     * @param array<string, mixed> $args
     * @return array|\WP_Error
     */
    private static function send(string $method, string $url, array $args)
    {
        $key = Settings::siteKey();
        $plain = $args;
        if ($key !== '') {
            $args['headers'][self::KEY_HEADER] = $key;
            $visitor = Visitor::ip();
            if ($visitor !== '') {
                $args['headers'][self::VISITOR_HEADER] = $visitor;
            }
        }

        $response = $method === 'POST' ? wp_remote_post($url, $args) : wp_remote_get($url, $args);
        if ($key === '' || is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 401) {
            self::rememberKeyState(self::KEY_REFUSED);

            return $method === 'POST' ? wp_remote_post($url, $plain) : wp_remote_get($url, $plain);
        }
        if ($code >= 200 && $code < 500) {
            self::rememberKeyState(self::KEY_OK);
        }

        return $response;
    }

    /** Written only when the state changes, not on every call. */
    private static function rememberKeyState(string $state): void
    {
        if (self::keyState() !== $state) {
            update_option(self::KEY_STATE_OPTION, ['state' => $state, 'at' => time()], false);
        }
    }

    /** @return array{state: string, data: ?array, message: ?string} */
    private static function fetch(string $endpoint): array
    {
        $response = self::send('GET', $endpoint, [
            'timeout' => 5,
            'redirection' => 2,
            'headers' => ['Accept' => 'application/json'],
            'user-agent' => 'Rijritme-WordPress/'.RIJRITME_VERSION,
            'limit_response_size' => 256 * 1024,
        ]);

        if (is_wp_error($response)) {
            return ['state' => self::STATE_ERROR, 'data' => null, 'message' => $response->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $json = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($code === 404 && self::isSwitchedOff($json)) {
            return ['state' => self::STATE_OFF, 'data' => null, 'message' => null];
        }

        $data = $code === 200 ? self::validateOffer($json) : null;
        if ($data === null) {
            return ['state' => self::STATE_ERROR, 'data' => null, 'message' => sprintf(__('Rijritme gaf een fout (HTTP %d).', 'rijritme'), $code)];
        }

        return ['state' => self::STATE_OK, 'data' => $data, 'message' => null];
    }

    /** @return array{school: string, duration_minutes: int, whatsapp: bool, lesson_types: list<array{value: string, label: string}>, slots: list<array<string, string>>}|null */
    public static function validateOffer($json): ?array
    {
        if (! is_array($json) || ($json['version'] ?? null) !== 1 || ! is_array($json['slots'] ?? null) || ! is_array($json['lesson_types'] ?? null)) {
            return null;
        }

        $types = [];
        foreach ($json['lesson_types'] as $type) {
            if (is_array($type) && is_string($type['value'] ?? null) && is_string($type['label'] ?? null) && preg_match('/^[a-z0-9_]+$/', $type['value'])) {
                $types[] = ['value' => $type['value'], 'label' => $type['label']];
            }
        }

        $slots = [];
        foreach ($json['slots'] as $slot) {
            if (! is_array($slot) || ! is_string($slot['start'] ?? null) || ! is_string($slot['date'] ?? null) || ! is_string($slot['time'] ?? null)
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot['date']) || ! preg_match('/^\d{2}:\d{2}$/', $slot['time']) || strtotime($slot['start']) === false) {
                continue;
            }
            $slots[] = [
                'start' => $slot['start'],
                'end' => is_string($slot['end'] ?? null) ? $slot['end'] : '',
                'date' => $slot['date'],
                'time' => $slot['time'],
            ];
        }

        return [
            'school' => is_string($json['school']['name'] ?? null) ? $json['school']['name'] : '',
            'duration_minutes' => is_int($json['duration_minutes'] ?? null) ? $json['duration_minutes'] : 0,
            'whatsapp' => ($json['whatsapp'] ?? false) === true,
            'lesson_types' => $types,
            'slots' => $slots,
        ];
    }

    /**
     * Upcoming moments grouped per day, in the planner's order.
     *
     * @return list<array{date: string, label: string, slots: list<array<string, string>>}>
     */
    public static function days(array $data): array
    {
        $days = [];
        foreach ($data['slots'] as $slot) {
            if (! self::upcoming($slot)) {
                continue;
            }
            if (! isset($days[$slot['date']])) {
                $days[$slot['date']] = ['date' => $slot['date'], 'label' => Dates::day($slot['date']), 'slots' => []];
            }
            $days[$slot['date']]['slots'][] = $slot;
        }

        return array_values($days);
    }

    /** @param array<string, string> $slot */
    public static function upcoming(array $slot): bool
    {
        $start = strtotime((string) ($slot['start'] ?? ''));

        return $start !== false && $start > time();
    }

    /** @return array<string, string> */
    private static function clean(array $input): array
    {
        $data = [];
        foreach (self::FIELDS as $field) {
            $value = $input[$field] ?? '';
            $data[$field] = is_scalar($value) ? trim((string) $value) : '';
        }
        $data['email'] = strtolower($data['email']);

        return $data;
    }

    /**
     * The planner's rules and messages (TrialLessonController::store), checked here first so a typo does not
     * use up the site's daily share of requests.
     *
     * @param array<string, string> $data
     * @param list<string> $types
     * @return array<string, string>
     */
    public static function validate(array $data, array $types): array
    {
        $errors = [];
        $required = [
            'first_name' => __('Vul je voornaam in.', 'rijritme'),
            'last_name' => __('Vul je achternaam in.', 'rijritme'),
            'email' => __('Vul je e-mailadres in.', 'rijritme'),
            'phone' => __('Vul je telefoonnummer in.', 'rijritme'),
            'lesson_type' => __('Kies een lestype.', 'rijritme'),
            'start' => __('Kies een moment.', 'rijritme'),
        ];
        foreach ($required as $field => $message) {
            if ($data[$field] === '') {
                $errors[$field] = $message;
            }
        }

        $max = ['first_name' => 100, 'last_name' => 100, 'email' => 190, 'phone' => 40];
        foreach ($max as $field => $length) {
            if (! isset($errors[$field]) && self::length($data[$field]) > $length) {
                $errors[$field] = __('Dit veld is te lang.', 'rijritme');
            }
        }
        if (self::length($data['remark']) > 1000) {
            $errors['remark'] = __('Je opmerking is te lang (maximaal 1000 tekens).', 'rijritme');
        }

        if (! isset($errors['email']) && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = __('Dit e-mailadres klopt niet.', 'rijritme');
        }
        if (! isset($errors['phone']) && ! preg_match('/^[0-9+()\-\s]{8,}$/', $data['phone'])) {
            $errors['phone'] = __('Dit telefoonnummer klopt niet.', 'rijritme');
        }
        if (! isset($errors['lesson_type']) && ! in_array($data['lesson_type'], $types, true)) {
            $errors['lesson_type'] = __('Voor dit lestype kun je geen proefles aanvragen.', 'rijritme');
        }
        if (! isset($errors['start']) && strtotime($data['start']) === false) {
            $errors['start'] = __('Kies een moment uit de lijst.', 'rijritme');
        }

        return $errors;
    }

    private static function offers(array $data, string $start): bool
    {
        foreach ($data['slots'] as $slot) {
            if ($slot['start'] === $start && self::upcoming($slot)) {
                return true;
            }
        }

        return false;
    }

    private static function allowVisitor(string $visitor): bool
    {
        $key = 'rijritme_trial_visitor_'.substr(wp_hash($visitor), 0, 20);
        $count = (int) get_transient($key);
        if ($count >= self::VISITOR_LIMIT) {
            return false;
        }
        set_transient($key, $count + 1, self::VISITOR_WINDOW);

        return true;
    }

    private static function momentOf(string $start): string
    {
        $timestamp = strtotime($start);
        if ($timestamp === false || ! preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/', $start, $m)) {
            return '';
        }

        return Dates::moment($m[1], $m[2]);
    }

    /** The planner answers 404 with only a message when the module is off; any other 404 is an error. */
    private static function isSwitchedOff($json): bool
    {
        return is_array($json) && isset($json['message']) && count($json) === 1;
    }

    private static function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }

    private static function unreachable(): string
    {
        return __('Versturen lukt nu niet. Probeer het over een paar minuten opnieuw of neem contact op met de rijschool.', 'rijritme');
    }

    /** @param array<string, string> $errors */
    private static function result(string $status, string $message, array $errors = [], string $moment = ''): array
    {
        return ['status' => $status, 'message' => $message, 'errors' => $errors, 'moment' => $moment];
    }
}
