<?php

declare(strict_types=1);

// Like WordPress (wp-settings.php), whatever the developer's php.ini says.
date_default_timezone_set('UTC');

if (!function_exists('add_query_arg')) {
    /**
     * Minimal URL query handling for tests, including existing queries and
     * fragments. Like WordPress, values already in the URL are re-encoded while
     * newly supplied keys and values are kept as given, and false removes a key.
     */
    function add_query_arg(mixed ...$args): string
    {
        $values = is_array($args[0]) ? $args[0] : [$args[0] => $args[1]];
        $url = (string) (is_array($args[0]) ? ($args[1] ?? '') : ($args[2] ?? ''));
        [$url, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        [$base, $query] = array_pad(explode('?', $url, 2), 2, '');
        parse_str($query, $params);
        $params = array_map(static fn ($value) => is_string($value) ? urlencode($value) : $value, $params);
        $params = array_filter(
            array_replace($params, $values),
            static fn ($value) => $value !== false && $value !== null
        );
        $query = implode('&', array_map(
            static fn ($key, $value) => $value === '' ? (string) $key : $key . '=' . $value,
            array_keys($params),
            $params
        ));

        return $base . ($query !== '' ? '?' . $query : '') . ($fragment !== null ? '#' . $fragment : '');
    }
}

/**
 * Shared stubs for PHP unit tests.
 *
 * These tests do not boot WordPress (no DB, no wp-load.php): business code is
 * required directly and only the WP/plugin functions it calls are stubbed.
 * Keep stubs here limited to ones that are generic and reusable across test
 * suites (e.g. WP_CLI, get_field). Anything specific to one suite's scenario
 * (fake Salesforce responses, in-memory fixtures, ...) belongs in that
 * suite's own test file instead.
 */

if (!defined('ABSPATH')) {
    // Plugin files exit early when loaded outside WordPress.
    define('ABSPATH', dirname(__DIR__) . '/');
}

if (!defined('MINUTE_IN_SECONDS')) {
    // WordPress time constant (wp-includes/default-constants.php).
    define('MINUTE_IN_SECONDS', 60);
}

if (!defined('DAY_IN_SECONDS')) {
    // WordPress time constant (wp-includes/default-constants.php).
    define('DAY_IN_SECONDS', 86_400);
}

if (!class_exists('WP_CLI')) {
    $GLOBALS['__phpunit_wp_cli_messages'] = [];

    /**
     * Records CLI output so tests can verify that logs contain no donor data.
     * Unlike the real WP_CLI::error(), error() does not halt execution.
     */
    class WP_CLI
    {
        public static function log(string $message): void
        {
            $GLOBALS['__phpunit_wp_cli_messages'][] = ['level' => 'log', 'message' => $message];
        }

        public static function error(string $message): void
        {
            $GLOBALS['__phpunit_wp_cli_messages'][] = ['level' => 'error', 'message' => $message];
        }

        public static function success(string $message): void
        {
            $GLOBALS['__phpunit_wp_cli_messages'][] = ['level' => 'success', 'message' => $message];
        }

        public static function warning(string $message): void
        {
            $GLOBALS['__phpunit_wp_cli_messages'][] = ['level' => 'warning', 'message' => $message];
        }

        public static function add_command(string $name, callable|object $callable): void
        {
        }
    }
}

if (!function_exists('get_field')) {
    $GLOBALS['__phpunit_acf_field_values'] = [];

    /**
     * Stub for ACF's get_field(). Tests can seed a return value via
     * $GLOBALS['__phpunit_acf_field_values'][$post_id][$selector]; anything
     * not seeded resolves to an empty string.
     */
    function get_field(string $selector, int $post_id = 0): mixed
    {
        return $GLOBALS['__phpunit_acf_field_values'][$post_id][$selector] ?? '';
    }
}

if (!function_exists('update_field')) {
    /**
     * Stub for ACF's update_field(). Writes into the same in-memory store
     * get_field() (above) reads from.
     */
    function update_field(string $selector, mixed $value, int $post_id): bool
    {
        $GLOBALS['__phpunit_acf_field_values'][$post_id][$selector] = $value;

        return true;
    }
}

if (!function_exists('__')) {
    /**
     * Stub for __(): returns the text untranslated.
     */
    function __(string $text, string $domain = 'default'): string
    {
        return $text;
    }
}

if (!function_exists('wp_date')) {
    /**
     * Stub for wp_date(): formats in the PHP default timezone instead of the
     * site's.
     */
    function wp_date(string $format, ?int $timestamp = null): string
    {
        return date($format, $timestamp ?? time());
    }
}

if (!function_exists('wp_timezone')) {
    /**
     * Stub for wp_timezone(): the site timezone of production.
     */
    function wp_timezone(): DateTimeZone
    {
        return new DateTimeZone('Europe/Paris');
    }
}

if (!function_exists('current_datetime')) {
    /**
     * Stub for current_datetime(). Tests can freeze the clock via
     * $GLOBALS['__phpunit_current_datetime']; otherwise the real time. Like WordPress,
     * always in the site timezone.
     */
    function current_datetime(): DateTimeImmutable
    {
        return ($GLOBALS['__phpunit_current_datetime'] ?? new DateTimeImmutable('now'))->setTimezone(wp_timezone());
    }
}

if (!function_exists('current_time')) {
    /**
     * Stub for current_time(): current_datetime() (above) as a MySQL datetime, a timestamp
     * or in the given date format.
     */
    function current_time(string $type): int|string
    {
        return match ($type) {
            'mysql' => current_datetime()->format('Y-m-d H:i:s'),
            'timestamp', 'U' => current_datetime()->getTimestamp() + current_datetime()->getOffset(),
            default => current_datetime()->format($type),
        };
    }
}

if (!function_exists('wp_unslash')) {
    /**
     * Stub for wp_unslash(): strips the slashes WordPress adds to request data.
     */
    function wp_unslash(mixed $value): mixed
    {
        return is_array($value) ? array_map('wp_unslash', $value) : (is_string($value) ? stripslashes($value) : $value);
    }
}

if (!function_exists('sanitize_text_field')) {
    /**
     * Stub for sanitize_text_field(): strips tags and trims, enough for
     * values that only need to survive sanitization unchanged.
     */
    function sanitize_text_field(string $str): string
    {
        return trim(strip_tags($str));
    }
}

if (!function_exists('wp_generate_uuid4')) {
    /**
     * Same output format as WordPress core, but uses mt_rand().
     */
    function wp_generate_uuid4(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff)
        );
    }
}

if (!function_exists('wp_is_uuid')) {
    /**
     * Same validation as WordPress core (version 4 or any version).
     */
    function wp_is_uuid(mixed $uuid, ?int $version = null): bool
    {
        if (!is_string($uuid)) {
            return false;
        }

        $regex = 4 === $version
            ? '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/'
            : '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

        return (bool) preg_match($regex, $uuid);
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error(mixed $thing): bool
    {
        return $thing instanceof WP_Error;
    }
}

if (!function_exists('get_post')) {
    $GLOBALS['__phpunit_posts'] = [];

    /**
     * Stub for get_post(). Tests seed a post via
     * $GLOBALS['__phpunit_posts'][$post_id] = (object) ['ID' => $post_id, ...];
     * anything not seeded resolves to null (matching WordPress when the ID
     * doesn't exist). Without an ID, returns the current post from
     * $GLOBALS['post'], like WordPress.
     */
    function get_post(?int $post_id = null): ?object
    {
        if ($post_id === null) {
            return $GLOBALS['post'] ?? null;
        }

        return $GLOBALS['__phpunit_posts'][$post_id] ?? null;
    }
}

if (!function_exists('get_the_terms')) {
    $GLOBALS['__phpunit_post_terms'] = [];

    /**
     * Stub for get_the_terms(). Tests seed terms via
     * $GLOBALS['__phpunit_post_terms'][$post_id][$taxonomy] = [...]; anything
     * not seeded resolves to false (matching WordPress when there are none).
     */
    function get_the_terms(object|int $post, string $taxonomy): mixed
    {
        $post_id = is_object($post) ? $post->ID : $post;

        return $GLOBALS['__phpunit_post_terms'][$post_id][$taxonomy] ?? false;
    }
}

if (!function_exists('get_post_permalink')) {
    $GLOBALS['__phpunit_post_permalinks'] = [];

    /**
     * Stub for get_post_permalink(). Tests seed a value via
     * $GLOBALS['__phpunit_post_permalinks'][$post_id].
     */
    function get_post_permalink(int $post_id): string|false
    {
        return $GLOBALS['__phpunit_post_permalinks'][$post_id] ?? false;
    }
}

if (!function_exists('get_permalink')) {
    /**
     * Stub for get_permalink(), reading the same seeds as get_post_permalink()
     * (above): $GLOBALS['__phpunit_post_permalinks'][$post_id].
     */
    function get_permalink(object|int $post = 0): string|false
    {
        $post_id = is_object($post) ? $post->ID : $post;

        return $GLOBALS['__phpunit_post_permalinks'][$post_id] ?? false;
    }
}

if (!function_exists('get_post_thumbnail_id')) {
    $GLOBALS['__phpunit_post_thumbnail_ids'] = [];

    /**
     * Stub for get_post_thumbnail_id(). Tests seed an attachment ID via
     * $GLOBALS['__phpunit_post_thumbnail_ids'][$post_id]; anything not seeded
     * resolves to 0 (matching WordPress when the post has no thumbnail).
     */
    function get_post_thumbnail_id(object|int|null $post = null): int|false
    {
        $post_id = is_object($post) ? $post->ID : (int) $post;

        return $GLOBALS['__phpunit_post_thumbnail_ids'][$post_id] ?? 0;
    }
}

if (!function_exists('sanitize_email')) {
    /**
     * Simplified stand-in for WordPress's sanitize_email() (which strips
     * disallowed characters via a stricter local-part/domain regex) - good
     * enough for tests that pass already-clean or obviously-invalid strings.
     */
    function sanitize_email(string $email): string
    {
        return trim($email);
    }
}

if (!function_exists('wp_unslash')) {
    function wp_unslash(string $value): string
    {
        return stripslashes($value);
    }
}

if (!function_exists('is_email')) {
    /**
     * Like WordPress, rejects addresses shorter than 6 characters, which
     * FILTER_VALIDATE_EMAIL alone would accept (e.g. "a@b.c").
     */
    function is_email(string $email): string|false
    {
        if (strlen($email) < 6) {
            return false;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : false;
    }
}

if (!function_exists('is_user_logged_in')) {
    $GLOBALS['__phpunit_current_user_id'] = 0;

    /**
     * Stub for is_user_logged_in()/get_current_user_id(). Tests seed the
     * "logged in" state via $GLOBALS['__phpunit_current_user_id'] (0 = logged out,
     * matching WordPress's own convention).
     */
    function is_user_logged_in(): bool
    {
        return $GLOBALS['__phpunit_current_user_id'] > 0;
    }

    function get_current_user_id(): int
    {
        return $GLOBALS['__phpunit_current_user_id'];
    }
}

if (!function_exists('update_user_meta')) {
    $GLOBALS['__phpunit_user_meta'] = [];

    /**
     * In-memory stub for the WP user-meta API. Not a faithful reimplementation
     * (e.g. no meta_id, no support for non-unique keys) - just enough for
     * business code that reads/writes a single value per user/key.
     */
    function update_user_meta(int $user_id, string $key, mixed $value): bool
    {
        $GLOBALS['__phpunit_user_meta'][$user_id][$key] = $value;

        return true;
    }

    function get_user_meta(int $user_id, string $key = '', bool $single = false): mixed
    {
        $value = $GLOBALS['__phpunit_user_meta'][$user_id][$key] ?? '';

        return $single ? $value : [$value];
    }

    function delete_user_meta(int $user_id, string $key): bool
    {
        unset($GLOBALS['__phpunit_user_meta'][$user_id][$key]);

        return true;
    }
}

if (!defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}

if (!function_exists('get_transient')) {
    // Values in __phpunit_transients; the expiry timestamp of a transient set
    // with an expiration in __phpunit_transient_expirations.
    $GLOBALS['__phpunit_transients'] = [];
    $GLOBALS['__phpunit_transient_expirations'] = [];

    function get_transient(string $transient): mixed
    {
        $expires_at = $GLOBALS['__phpunit_transient_expirations'][$transient] ?? null;
        if (null !== $expires_at && $expires_at <= time()) {
            return false;
        }

        return $GLOBALS['__phpunit_transients'][$transient] ?? false;
    }

    function set_transient(string $transient, mixed $value, int $expiration = 0): bool
    {
        $GLOBALS['__phpunit_transients'][$transient] = $value;

        if ($expiration > 0) {
            $GLOBALS['__phpunit_transient_expirations'][$transient] = time() + $expiration;
        } else {
            unset($GLOBALS['__phpunit_transient_expirations'][$transient]);
        }

        return true;
    }

    function delete_transient(string $transient): bool
    {
        unset($GLOBALS['__phpunit_transients'][$transient], $GLOBALS['__phpunit_transient_expirations'][$transient]);

        return true;
    }
}

if (!function_exists('wp_verify_nonce')) {
    $GLOBALS['__phpunit_valid_nonces'] = [];

    /**
     * Stub for wp_verify_nonce(). Tests seed accepted nonces via
     * $GLOBALS['__phpunit_valid_nonces']; anything else is rejected.
     */
    function wp_verify_nonce(string $nonce, int|string $action = -1): int|false
    {
        return in_array($nonce, $GLOBALS['__phpunit_valid_nonces'], true) ? 1 : false;
    }
}

if (!function_exists('add_action')) {
    $GLOBALS['__phpunit_registered_actions'] = [];
    $GLOBALS['__phpunit_registered_action_priorities'] = [];
    $GLOBALS['__phpunit_registered_actions_by_priority'] = [];

    /**
     * No-op recorder for add_action(). Only records the registration so that
     * requiring a file which calls add_action() at the top level (e.g. to
     * register a REST route on 'rest_api_init') doesn't fatal; it does NOT
     * invoke the callback, so tests call the registered function directly.
     * The priorities are recorded apart, as [callback, priority] pairs.
     */
    function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): void
    {
        $GLOBALS['__phpunit_registered_actions'][$hook][] = $callback;
        $GLOBALS['__phpunit_registered_actions_by_priority'][$hook][$priority][] = $callback;
        $GLOBALS['__phpunit_registered_action_priorities'][$hook][] = [$callback, $priority];
    }
}

if (!function_exists('add_filter')) {
    $GLOBALS['__phpunit_registered_filters'] = [];

    /**
     * No-op recorder for add_filter(), mirroring the add_action() stub above:
     * requiring a file which registers filters at the top level must not fatal,
     * and tests call the filtered function directly.
     */
    function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): void
    {
        $GLOBALS['__phpunit_registered_filters'][$hook][] = $callback;
    }
}

if (!function_exists('wp_parse_url')) {
    /**
     * Stub for WP's wp_parse_url(), which is a thin wrapper around parse_url().
     */
    function wp_parse_url(string $url, int $component = -1): mixed
    {
        return parse_url($url, $component);
    }
}

if (!function_exists('absint')) {
    /**
     * Stub for WP's absint().
     */
    function absint(mixed $value): int
    {
        return abs((int) $value);
    }
}

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        public function __construct(
            public readonly string $code = '',
            public readonly string $message = '',
            public readonly mixed $data = null,
        ) {
        }

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }

        public function get_error_data(): mixed
        {
            return $this->data;
        }
    }
}

if (!class_exists('WP_User')) {
    /**
     * Stand-in for WP_User with the account fields used by donor-space tests.
     */
    class WP_User
    {
        /**
         * @param array<int,string> $roles
         */
        public function __construct(
            public array $roles = [],
            public int $ID = 0,
            public string $user_email = '',
            public string $user_login = '',
            public string $user_activation_key = '',
            public string $user_pass = '',
        ) {
        }
    }
}

if (!class_exists('WP_Session_Tokens')) {
    final class WP_Session_Tokens
    {
        private function __construct(private readonly int $user_id)
        {
        }

        public static function get_instance(int $user_id): self
        {
            return new self($user_id);
        }

        public function destroy_all(): void
        {
            $GLOBALS['__phpunit_destroyed_sessions'][] = $this->user_id;
        }
    }
}

if (!function_exists('get_userdata')) {
    $GLOBALS['__phpunit_users'] = [];

    function get_userdata(int $user_id): WP_User|false
    {
        return $GLOBALS['__phpunit_users'][$user_id] ?? false;
    }
}

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request
    {
        /**
         * @param array<string,mixed> $jsonParams
         * @param array<string,string> $headers
         */
        public function __construct(
            private readonly array $jsonParams = [],
            private readonly array $headers = [],
        ) {
        }

        public function get_json_params(): array
        {
            return $this->jsonParams;
        }

        public function get_header(string $name): ?string
        {
            return $this->headers[$name] ?? null;
        }

        public function get_param(string $key): mixed
        {
            return $this->jsonParams[$key] ?? null;
        }
    }
}

if (!function_exists('__phpunit_next_queued_response')) {
    /**
     * Shared "dequeue a canned response, or fall back to a single one" used
     * by every stub below that fakes an external HTTP call
     * (get/post/patch_salesforce_data(), wp_remote_get()/wp_remote_request()).
     * Each caller passes its own pair of $GLOBALS keys, so unrelated stubs
     * don't share state while still reusing the same lookup logic:
     * seed $GLOBALS[$fallback_key] for a single canned response reused by
     * every call, or $GLOBALS[$queue_key] when a test triggers several calls
     * that must each return something different (e.g. a POST followed by a
     * GET) - one entry per call, consumed in order, falling back to the
     * single response once the queue is empty.
     */
    function __phpunit_next_queued_response(string $queue_key, string $fallback_key): mixed
    {
        if (!empty($GLOBALS[$queue_key])) {
            return array_shift($GLOBALS[$queue_key]);
        }

        return $GLOBALS[$fallback_key];
    }
}

if (!function_exists('post_salesforce_data')) {
    $GLOBALS['__phpunit_salesforce_data_calls'] = [];
    $GLOBALS['__phpunit_salesforce_data_response'] = [];
    $GLOBALS['__phpunit_salesforce_data_response_queue'] = [];

    /**
     * Generic stub for the theme-level Salesforce REST helpers
     * (includes/salesforce/data.php), shared because several domains
     * (petitions, users, ...) call the *same* functions by name - defining
     * them again per test file would fatal with "cannot redeclare" once
     * more than one such suite runs in the same PHPUnit process.
     *
     * Tests read $GLOBALS['__phpunit_salesforce_data_calls'] to assert on
     * what was sent; see __phpunit_next_queued_response() above for how the
     * canned response(s) are seeded.
     */
    function get_salesforce_data(string $url): mixed
    {
        $GLOBALS['__phpunit_salesforce_data_calls'][] = ['method' => 'GET', 'url' => $url];

        return __phpunit_next_queued_response('__phpunit_salesforce_data_response_queue', '__phpunit_salesforce_data_response');
    }

    function post_salesforce_data(string $url, array $params = []): mixed
    {
        $GLOBALS['__phpunit_salesforce_data_calls'][] = ['method' => 'POST', 'url' => $url, 'params' => $params];

        return __phpunit_next_queued_response('__phpunit_salesforce_data_response_queue', '__phpunit_salesforce_data_response');
    }

    function patch_salesforce_data(string $url, array $params = []): mixed
    {
        $GLOBALS['__phpunit_salesforce_data_calls'][] = ['method' => 'PATCH', 'url' => $url, 'params' => $params];

        return __phpunit_next_queued_response('__phpunit_salesforce_data_response_queue', '__phpunit_salesforce_data_response');
    }
}

// Deliberately NOT stubbing get_local_user()/update_signature_status() here:
// unlike post_salesforce_data() (never required for real anywhere), these
// two have a REAL implementation in petitions/tables.php that
// tests/Petitions/PetitionsTablesTest.php requires directly to test it. A
// blanket stub here would permanently shadow that real function for every
// suite. Any test needing to fake these (because it requires a *different*
// file that only calls them, e.g. salesforce/petition.php) must keep its own
// local stub, scoped to its own testsuite - see
// tests/SalesforceSync/SyncSignaturesToSalesforceTest.php.

if (!function_exists('get_salesforce_access_token')) {
    $GLOBALS['__phpunit_salesforce_access_token'] = 'fake-e2e-access-token';

    /**
     * Stub for includes/salesforce/authentification.php's
     * get_salesforce_access_token(). Bypasses the real OAuth refresh flow
     * entirely (stub the external boundary, not its internals) - seed
     * $GLOBALS['__phpunit_salesforce_access_token'] with a WP_Error instance
     * to simulate a token failure.
     */
    function get_salesforce_access_token(): mixed
    {
        return $GLOBALS['__phpunit_salesforce_access_token'];
    }
}

if (!function_exists('wp_remote_get')) {
    $GLOBALS['__phpunit_wp_remote_calls'] = [];
    $GLOBALS['__phpunit_wp_remote_response'] = ['body' => '', 'response' => ['code' => 200]];
    $GLOBALS['__phpunit_wp_remote_response_queue'] = [];

    /**
     * Generic stubs for wp_remote_get()/wp_remote_request() and their
     * companion accessors. Needed by code that calls the WP HTTP API
     * directly instead of going through the get/post/patch_salesforce_data()
     * wrappers above (e.g. includes/salesforce/petition.php's
     * upload_bulk_data()/poll_job_state()/get_bulk_*_results()).
     *
     * Both functions share one call log and, via
     * __phpunit_next_queued_response() above, one response queue/single-value
     * fallback, since a single orchestration function typically calls them in
     * a known sequence a test can seed responses for in order.
     */
    function wp_remote_get(string $url, array $args = []): mixed
    {
        $GLOBALS['__phpunit_wp_remote_calls'][] = ['method' => 'GET', 'url' => $url, 'args' => $args];

        return __phpunit_next_queued_response('__phpunit_wp_remote_response_queue', '__phpunit_wp_remote_response');
    }

    function wp_remote_request(string $url, array $args = []): mixed
    {
        $GLOBALS['__phpunit_wp_remote_calls'][] = [
            'method' => $args['method'] ?? 'GET',
            'url' => $url,
            'args' => $args,
        ];

        return __phpunit_next_queued_response('__phpunit_wp_remote_response_queue', '__phpunit_wp_remote_response');
    }

    function wp_remote_retrieve_body(mixed $response): string
    {
        return is_array($response) ? (string) ($response['body'] ?? '') : '';
    }

    function wp_remote_retrieve_response_code(mixed $response): int
    {
        return is_array($response) ? (int) ($response['response']['code'] ?? 0) : 0;
    }
}

if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
    define('ARRAY_N', 'ARRAY_N');
    define('OBJECT', 'OBJECT');
    define('OBJECT_K', 'OBJECT_K');
}

if (!class_exists('wpdb')) {
    /**
     * Minimal in-memory stand-in for WordPress's $wpdb, covering only the
     * methods this codebase's data-access functions call. It does not run
     * any real SQL - prepare() substitutes %d/%s/%i placeholders itself, and
     * every call is recorded on ->calls so tests can assert on the exact
     * query/params sent. Seed a canned response via ->var_result/->row_result/
     * ->results_result/->insert_result/->update_result/->query_result before
     * calling the code under test. For successive get_row() calls, seed
     * ->row_results; once the queue is empty, ->row_result remains the fallback.
     */
    class wpdb
    {
        public string $prefix = 'wp_';
        public string $options = 'wp_options';
        public string $posts = 'wp_posts';
        public string $postmeta = 'wp_postmeta';
        public int $insert_id = 0;

        /** @var array<int,array<string,mixed>> */
        public array $calls = [];

        public mixed $var_result = null;
        public mixed $row_result = null;
        public array $row_results = [];
        public array $results_result = [];
        public bool|int $insert_result = 1;
        public bool|int $update_result = 1;
        public bool|int $query_result = 1;
        /** @var array<int,bool|int> Consumed one per query() call before falling back to $query_result. */
        public array $query_results = [];
        public string $last_error = '';

        public function get_charset_collate(): string
        {
            return 'CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        }

        public function prepare(string $query, mixed ...$args): string
        {
            if (count($args) === 1 && is_array($args[0])) {
                $args = $args[0];
            }

            $i = 0;

            return preg_replace_callback('/%[dsi]/', function (array $matches) use (&$i, $args): string {
                $value = $args[$i++];

                return match ($matches[0]) {
                    '%d' => (string) (int) $value,
                    '%s' => "'" . addslashes((string) $value) . "'",
                    '%i' => '`' . str_replace('`', '``', (string) $value) . '`',
                };
            }, $query);
        }

        public function get_var(string $query): mixed
        {
            $this->calls[] = ['method' => 'get_var', 'query' => $query];

            return $this->var_result;
        }

        public function get_row(string $query): mixed
        {
            $this->calls[] = ['method' => 'get_row', 'query' => $query];

            if ($this->row_results !== []) {
                return array_shift($this->row_results);
            }

            return $this->row_result;
        }

        public function get_results(string $query, string $output = OBJECT): array
        {
            $this->calls[] = ['method' => 'get_results', 'query' => $query, 'output' => $output];

            return $this->results_result;
        }

        public function insert(string $table, array $data, mixed $format = null): bool|int
        {
            $this->calls[] = ['method' => 'insert', 'table' => $table, 'data' => $data, 'format' => $format];

            return $this->insert_result;
        }

        public function update(string $table, array $data, array $where, mixed $format = null, mixed $where_format = null): bool|int
        {
            $this->calls[] = ['method' => 'update', 'table' => $table, 'data' => $data, 'where' => $where, 'format' => $format, 'where_format' => $where_format];

            return $this->update_result;
        }

        public function query(string $query): bool|int
        {
            $this->calls[] = ['method' => 'query', 'query' => $query];

            if ($this->query_results !== []) {
                return array_shift($this->query_results);
            }

            return $this->query_result;
        }
    }
}

if (!isset($GLOBALS['wpdb'])) {
    $GLOBALS['wpdb'] = new wpdb();
}

if (!function_exists('get_posts')) {
    $GLOBALS['__phpunit_get_posts_calls'] = [];
    $GLOBALS['__phpunit_get_posts_result'] = [];

    /**
     * Stub for get_posts(). Tests seed the return value via
     * $GLOBALS['__phpunit_get_posts_result'] and can inspect the query args
     * passed via $GLOBALS['__phpunit_get_posts_calls'].
     */
    function get_posts(array $args = []): array
    {
        $GLOBALS['__phpunit_get_posts_calls'][] = $args;

        return $GLOBALS['__phpunit_get_posts_result'];
    }
}

if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response
    {
        public function __construct(
            public readonly mixed $data = [],
            public readonly int $status = 200,
        ) {
        }

        public function get_data(): mixed
        {
            return $this->data;
        }

        public function get_status(): int
        {
            return $this->status;
        }
    }
}
