<?php

namespace Rijritme;

/**
 * [rijritme_proefles]: the trial lesson form. Works without JavaScript (a normal POST to the same page,
 * handled on template_redirect, then a redirect to a thank-you state); with JavaScript the visitor picks a
 * day and then a time, and the form posts to the plugin's REST route. Either way WordPress forwards to
 * the planner. Nothing the visitor types is stored in WordPress.
 *
 * [rijritme_volgende_proefles link="/proefles" knop="Plan je proefles" standaard=""]: one line with the
 * first free moment.
 */
final class TrialLessonForm
{
    public const FORM = 'rijritme_proefles';

    public const NEXT = 'rijritme_volgende_proefles';

    public const NONCE = 'rijritme_proefles';

    public const NONCE_FIELD = '_rijritme_nonce';

    /** Marks a POST of this form; also the query argument of the thank-you state. */
    public const MARKER = 'rijritme_proefles';

    public const DONE_CACHE = 'rijritme_trial_done_';

    public const REST_NAMESPACE = 'rijritme/v1';

    public const REST_ROUTE = '/proefles';

    /** @var array{status: string, message: string, errors: array<string, string>, moment: string}|null */
    private static $result;

    /** @var array<string, mixed> */
    private static $old = [];

    public static function boot(): void
    {
        add_action('init', [self::class, 'register']);
        add_action('template_redirect', [self::class, 'handlePost']);
        add_action('rest_api_init', [self::class, 'registerRoutes']);
    }

    public static function register(): void
    {
        add_shortcode(self::FORM, [self::class, 'form']);
        add_shortcode(self::NEXT, [self::class, 'next']);
        Agenda::register();
    }

    public static function resetForTests(): void
    {
        self::$result = null;
        self::$old = [];
    }

    /** No-JavaScript route: the form posts to its own page. */
    public static function handlePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ! isset($_POST[self::MARKER])) {
            return;
        }

        $input = wp_unslash($_POST);
        $input = is_array($input) ? $input : [];
        $result = self::process($input, (string) ($input[self::NONCE_FIELD] ?? ''));

        if ($result['status'] === TrialLessons::SENT) {
            $token = strtolower(wp_generate_password(24, false));
            set_transient(self::DONE_CACHE.$token, ['message' => $result['message'], 'moment' => $result['moment']], 600);
            wp_safe_redirect(add_query_arg(self::MARKER, $token, self::pageUrl()).'#rijritme-proefles', 303);
            exit;
        }

        self::$result = $result;
        self::$old = $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{status: string, message: string, errors: array<string, string>, moment: string}
     */
    public static function process(array $input, string $nonce): array
    {
        if (! wp_verify_nonce($nonce, self::NONCE)) {
            return [
                'status' => TrialLessons::INVALID,
                'message' => __('Deze pagina stond al lang open. Controleer je gegevens en klik nog een keer op Proefles aanvragen.', 'rijritme'),
                'errors' => [],
                'moment' => '',
            ];
        }

        return TrialLessons::submit($input, self::visitor());
    }

    public static function registerRoutes(): void
    {
        register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE, [
            [
                'methods' => 'GET',
                'callback' => [self::class, 'restOffer'],
                'permission_callback' => '__return_true',
            ],
            [
                'methods' => 'POST',
                'callback' => [self::class, 'restSubmit'],
                'permission_callback' => '__return_true',
            ],
        ]);
    }

    /**
     * Fresh moments and a fresh nonce, so a page from a page cache still works. With agenda=1 also the
     * calendar's markup, rendered with the same options as on the page.
     *
     * @param \WP_REST_Request|null $request
     */
    public static function restOffer($request = null): \WP_REST_Response
    {
        $offer = TrialLessons::offer();
        $next = TrialLessons::next();
        $body = ['state' => $offer['state'], 'nonce' => wp_create_nonce(self::NONCE)];

        if ($offer['state'] === TrialLessons::STATE_OK) {
            $body['days'] = TrialLessons::days($offer['data']);
            $body['next'] = $next['slot'] === null ? null : Dates::moment($next['slot']['date'], $next['slot']['time']);

            $params = $request !== null ? (array) $request->get_params() : [];
            if (! empty($params['agenda'])) {
                $mode = ($params['modus'] ?? '') === Agenda::MODE_FORM ? Agenda::MODE_FORM : Agenda::MODE_STANDALONE;
                $link = is_string($params['link'] ?? null) ? (string) wp_validate_redirect(esc_url_raw($params['link']), '') : '';
                $body['agenda'] = Agenda::render($offer['data'], $mode, Agenda::days((string) ($params['dagen'] ?? '')), Agenda::isOn((string) ($params['compact'] ?? '')), $link, Agenda::today());
            }
        }

        return self::rest($body, 200);
    }

    /** @param \WP_REST_Request $request */
    public static function restSubmit($request): \WP_REST_Response
    {
        $input = $request->get_params();
        $input = is_array($input) ? $input : [];
        $result = self::process($input, (string) ($input[self::NONCE_FIELD] ?? ''));
        $codes = [TrialLessons::SENT => 201, TrialLessons::INVALID => 422, TrialLessons::BUSY => 429, TrialLessons::OFF => 404];

        return self::rest($result, $codes[$result['status']] ?? 502);
    }

    /** @param array|string $atts */
    public static function form($atts): string
    {
        $atts = shortcode_atts(['knop' => __('Proefles aanvragen', 'rijritme')], is_array($atts) ? $atts : [], self::FORM);

        $done = self::done();
        if ($done !== null) {
            self::enqueue(false);

            return '<div id="rijritme-proefles" class="rijritme-proefles rijritme-proefles--klaar" role="status" tabindex="-1">'
                .'<p class="rijritme-proefles__bedankt">'.esc_html($done['message']).'</p>'
                .($done['moment'] !== '' ? '<p>'.esc_html(sprintf(__('Je koos: %s.', 'rijritme'), $done['moment'])).'</p>' : '')
                .'</div>';
        }

        $offer = TrialLessons::offer();
        if ($offer['state'] !== TrialLessons::STATE_OK) {
            return self::unavailable($offer['state']);
        }

        $data = $offer['data'];
        $days = TrialLessons::days($data);
        self::enqueue(true);

        if ($days === [] || $data['lesson_types'] === []) {
            return '<div id="rijritme-proefles" class="rijritme-proefles"><p>'.esc_html(Agenda::emptyText()).'</p></div>';
        }

        return self::renderForm($data, $days, (string) $atts['knop']);
    }

    /** @param array|string $atts */
    public static function next($atts): string
    {
        $atts = shortcode_atts(['link' => '', 'knop' => __('Plan je proefles', 'rijritme'), 'standaard' => ''], is_array($atts) ? $atts : [], self::NEXT);

        $next = TrialLessons::next();
        if ($next['state'] !== TrialLessons::STATE_OK) {
            return $next['state'] === TrialLessons::STATE_ERROR ? esc_html((string) $atts['standaard']) : self::unavailable($next['state'], true);
        }
        if ($next['slot'] === null) {
            return esc_html((string) $atts['standaard']);
        }

        self::enqueue(true);
        $link = trim((string) $atts['link']);
        if ($link === '' && Settings::trialPage() > 0) {
            $link = Agenda::momentUrl((string) get_permalink(Settings::trialPage()), $next['slot']['start']);
        }

        $html = '<p class="rijritme-volgende-proefles" data-rijritme-rest="'.esc_url(rest_url(self::REST_NAMESPACE.self::REST_ROUTE)).'">';
        $html .= esc_html__('Eerstvolgende vrije proefles:', 'rijritme').' <strong class="rijritme-volgende-proefles__moment">'.esc_html(Dates::moment($next['slot']['date'], $next['slot']['time'])).'</strong>';
        if ($link !== '') {
            $html .= ' <a class="rijritme-knop" href="'.esc_url($link).'">'.esc_html((string) $atts['knop']).'</a>';
        }

        return $html.'</p>';
    }

    /**
     * @param array<string, mixed> $data
     * @param list<array{date: string, label: string, slots: list<array<string, string>>}> $days
     */
    private static function renderForm(array $data, array $days, string $button): string
    {
        $result = self::$result;
        $errors = $result['errors'] ?? [];
        $old = self::$old;
        if (! isset($old['start'])) {
            $old['start'] = Agenda::requestedMoment($data);
        }
        $types = $data['lesson_types'];
        $school = $data['school'] !== '' ? $data['school'] : __('de rijschool', 'rijritme');

        $html = '<form id="rijritme-proefles" class="rijritme-proefles" method="post" action="#rijritme-proefles" data-rijritme-rest="'.esc_url(rest_url(self::REST_NAMESPACE.self::REST_ROUTE)).'">';
        $html .= '<div class="rijritme-proefles__melding" role="alert" tabindex="-1"'.($result === null ? ' hidden' : '').'>'.esc_html($result['message'] ?? '').'</div>';

        $intro = $data['duration_minutes'] > 0
            ? sprintf(__('Een proefles duurt %d minuten. Kies een moment; de rijschool bevestigt je proefles per e-mail.', 'rijritme'), $data['duration_minutes'])
            : __('Kies een moment; de rijschool bevestigt je proefles per e-mail.', 'rijritme');
        $html .= '<p class="rijritme-proefles__uitleg">'.esc_html($intro).'</p>';

        if (count($types) > 1) {
            $options = '<option value="">'.esc_html__('Kies een lestype', 'rijritme').'</option>';
            foreach ($types as $type) {
                $options .= '<option value="'.esc_attr($type['value']).'"'.self::selected($old['lesson_type'] ?? '', $type['value']).'>'.esc_html($type['label']).'</option>';
            }
            $html .= self::field('lesson_type', __('Lestype', 'rijritme'), '<select id="rijritme-lesson_type" name="lesson_type" required%s>'.$options.'</select>', $errors);
        } else {
            $html .= '<input type="hidden" name="lesson_type" value="'.esc_attr($types[0]['value']).'">';
            $html .= '<p class="rijritme-proefles__lestype">'.esc_html(sprintf(__('Lestype: %s', 'rijritme'), $types[0]['label'])).'</p>';
        }

        $moments = '<option value="">'.esc_html__('Kies een moment', 'rijritme').'</option>';
        foreach ($days as $day) {
            $moments .= '<optgroup label="'.esc_attr(ucfirst($day['label'])).'">';
            foreach ($day['slots'] as $slot) {
                $moments .= '<option value="'.esc_attr($slot['start']).'" data-date="'.esc_attr($day['date']).'"'.self::selected($old['start'] ?? '', $slot['start']).'>'.esc_html(Dates::moment($day['date'], $slot['time'])).'</option>';
            }
            $moments .= '</optgroup>';
        }
        $agenda = Agenda::render($data, Agenda::MODE_FORM, Agenda::DEFAULT_DAYS, false, '', Agenda::today());
        $html .= self::field('start', __('Moment', 'rijritme'), '<select id="rijritme-start" name="start" required%s>'.$moments.'</select>', $errors, 'rijritme-proefles__moment', $agenda, __('Kies een dag en tijd', 'rijritme'));

        $inputs = [
            'first_name' => [__('Voornaam', 'rijritme'), 'text', 'given-name', 100],
            'last_name' => [__('Achternaam', 'rijritme'), 'text', 'family-name', 100],
            'email' => [__('E-mailadres', 'rijritme'), 'email', 'email', 190],
            'phone' => [__('Telefoonnummer', 'rijritme'), 'tel', 'tel', 40],
        ];
        foreach ($inputs as $name => [$label, $type, $autocomplete, $max]) {
            $value = is_scalar($old[$name] ?? null) ? (string) $old[$name] : '';
            $html .= self::field($name, $label, '<input id="rijritme-'.$name.'" type="'.$type.'" name="'.$name.'" autocomplete="'.$autocomplete.'" maxlength="'.$max.'" required value="'.esc_attr($value).'"%s>', $errors);
        }

        $remark = is_scalar($old['remark'] ?? null) ? (string) $old['remark'] : '';
        $html .= self::field('remark', __('Opmerking (mag leeg blijven)', 'rijritme'), '<textarea id="rijritme-remark" name="remark" rows="3" maxlength="1000"%s>'.esc_textarea($remark).'</textarea>', $errors);

        // Hidden from people; spam robots fill it in.
        $html .= '<div class="rijritme-proefles__extra" aria-hidden="true"><label for="rijritme-website">'.esc_html__('Laat dit veld leeg', 'rijritme').'</label><input id="rijritme-website" type="text" name="'.TrialLessons::HONEYPOT.'" tabindex="-1" autocomplete="off" value=""></div>';

        if ($data['whatsapp']) {
            $html .= self::checkbox('whatsapp_opt_in', __('Stuur mij de bevestiging en herinneringen ook per WhatsApp', 'rijritme'), ! empty($old['whatsapp_opt_in']));
            $html .= self::checkbox('whatsapp_marketing_opt_in', __('Stuur mij af en toe aanbiedingen en nieuws per WhatsApp', 'rijritme'), ! empty($old['whatsapp_marketing_opt_in']));
        }

        $privacy = sprintf(__('%s gebruikt je gegevens om je proefles te regelen.', 'rijritme'), $school);
        $html .= '<p class="rijritme-proefles__privacy">'.esc_html($privacy);
        $policy = function_exists('get_privacy_policy_url') ? (string) get_privacy_policy_url() : '';
        if ($policy !== '') {
            $html .= ' <a href="'.esc_url($policy).'">'.esc_html__('Lees de privacyverklaring', 'rijritme').'</a>';
        }
        $html .= '</p>';

        $html .= wp_nonce_field(self::NONCE, self::NONCE_FIELD, false, false);
        $html .= '<input type="hidden" name="'.self::MARKER.'" value="1">';
        $html .= '<p><button type="submit" class="rijritme-knop rijritme-proefles__verstuur">'.esc_html($button).'</button></p>';

        return $html.'</form>';
    }

    /**
     * $control holds "%s" in its opening tag for the aria attributes; only that first one is replaced, so a
     * "%" the visitor typed cannot break the form.
     *
     * @param array<string, string> $errors
     * @param string $extra trusted markup placed after the control (the calendar)
     * @param string $legend makes the field a fieldset with this visible legend
     */
    private static function field(string $name, string $label, string $control, array $errors, string $class = '', string $extra = '', string $legend = ''): string
    {
        $error = $errors[$name] ?? '';
        $describedBy = ' aria-describedby="rijritme-'.$name.'-fout"'.($error !== '' ? ' aria-invalid="true"' : '');
        $tag = $legend !== '' ? 'fieldset' : 'div';

        return '<'.$tag.' class="rijritme-proefles__veld'.($class !== '' ? ' '.$class : '').'" data-veld="'.esc_attr($name).'">'
            .($legend !== '' ? '<legend class="rijritme-proefles__legenda">'.esc_html($legend).'</legend>' : '')
            .'<label for="rijritme-'.$name.'">'.esc_html($label).'</label>'
            .substr_replace($control, $describedBy, (int) strpos($control, '%s'), 2)
            .$extra
            .'<span id="rijritme-'.$name.'-fout" class="rijritme-proefles__fout">'.esc_html($error).'</span>'
            .'</'.$tag.'>';
    }

    private static function checkbox(string $name, string $label, bool $checked): string
    {
        return '<p class="rijritme-proefles__vinkje"><label><input type="checkbox" name="'.$name.'" value="1"'.($checked ? ' checked' : '').'> '.esc_html($label).'</label></p>';
    }

    private static function selected($current, string $value): string
    {
        return is_scalar($current) && (string) $current === $value ? ' selected' : '';
    }

    /** Visitors see nothing when the planner is off or not linked; admins see why. */
    public static function unavailable(string $state, bool $inline = false): string
    {
        if ($state === TrialLessons::STATE_ERROR) {
            return '<div id="rijritme-proefles" class="rijritme-proefles"><p>'.esc_html__('Een proefles aanvragen lukt nu even niet. Probeer het later opnieuw of neem contact op met de rijschool.', 'rijritme').'</p></div>';
        }

        if (! current_user_can('manage_options')) {
            return '';
        }

        self::enqueue(false);
        $message = $state === TrialLessons::STATE_OFF
            ? __('Alleen jij ziet dit: de proeflesplanner staat uit in Rijritme. Zet hem aan in Rijritme onder Instellingen, Modules. Tot die tijd zien bezoekers hier niets.', 'rijritme')
            : __('Alleen jij ziet dit: vul eerst het adres van Rijritme in onder Rijritme, Instellingen. Tot die tijd zien bezoekers hier niets.', 'rijritme');
        $tag = $inline ? 'span' : 'p';

        return '<'.$tag.' class="rijritme-beheerder">'.esc_html($message).'</'.$tag.'>';
    }

    /** @return array{message: string, moment: string}|null */
    private static function done(): ?array
    {
        $token = isset($_GET[self::MARKER]) ? sanitize_key(wp_unslash($_GET[self::MARKER])) : '';
        if ($token === '') {
            return null;
        }

        $done = get_transient(self::DONE_CACHE.$token);

        return is_array($done) && isset($done['message'], $done['moment']) ? $done : null;
    }

    public static function enqueue(bool $script): void
    {
        if (apply_filters('rijritme_load_css', true)) {
            wp_enqueue_style('rijritme', plugins_url('assets/rijritme.css', RIJRITME_FILE), [], RIJRITME_VERSION);
        }
        if ($script) {
            wp_enqueue_script('rijritme-proefles', plugins_url('assets/proefles.js', RIJRITME_FILE), [], RIJRITME_VERSION, true);
        }
    }

    private static function pageUrl(): string
    {
        $id = function_exists('get_queried_object_id') ? (int) get_queried_object_id() : 0;
        $url = $id > 0 ? get_permalink($id) : false;

        return is_string($url) && $url !== '' ? $url : home_url('/');
    }

    /** Hashed for the per-visitor limit; never stored. With a key it also goes to the planner (TrialLessons::send()). */
    private static function visitor(): string
    {
        return Visitor::ip();
    }

    /** @param array<string, mixed> $body */
    private static function rest(array $body, int $status): \WP_REST_Response
    {
        $response = new \WP_REST_Response($body, $status);
        $response->header('Cache-Control', 'no-store');

        return $response;
    }
}
