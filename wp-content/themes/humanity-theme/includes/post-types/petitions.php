<?php

require_once dirname(__DIR__) . '/clh/origin-code.php';
require_once dirname(__DIR__) . '/clh/tunnel-selection.php';
require_once dirname(__DIR__) . '/clh/tunnel-form-retry.php';
require_once dirname(__DIR__) . '/petitions/signature-status.php';

function amnesty_register_petitions_cpt()
{
    $labels = [
        'name' => 'Pétitions',
        'singular_name' => 'Pétition',
        'add_new' => 'Ajouter une Pétition',
        'add_new_item' => 'Ajouter une nouvelle Pétition',
        'edit_item' => 'Modifier la Pétition',
        'new_item' => 'Nouvelle Pétition',
        'view_item' => 'Voir la Pétition',
        'search_items' => 'Rechercher une Pétition',
        'not_found' => 'Aucune Pétition trouvée',
        'not_found_in_trash' => 'Aucune Pétition dans la corbeille',
    ];
    $args = [
        'labels' => $labels,
        'public' => true,
        'has_archive' => true,
        'rewrite' => ['slug' => 'petitions'],
        'supports' => ['title', 'editor', 'thumbnail', 'custom-fields'],
        'menu_icon' => 'dashicons-pressthis',
        'show_in_rest' => true,
    ];

    register_post_type('petition', $args);
}
add_action('init', 'amnesty_register_petitions_cpt');

function amnesty_signature_count_permission_check($allowed, $meta_key, $post_id, $user_id, $cap, $caps)
{
    return user_can($user_id, 'edit_post', $post_id);
}

function amnesty_register_petition_signature_count_meta()
{
    register_post_meta('petition', '_amnesty_signature_count', [
        'show_in_rest'  => true,
        'single'        => true,
        'type'          => 'integer',
        'default'       => 0,
        'sanitize_callback' => 'absint',
        'auth_callback'     => 'amnesty_signature_count_permission_check',
    ]);
}
add_action('init', 'amnesty_register_petition_signature_count_meta');

function amnesty_register_petition_type_meta()
{
    register_post_meta('petition', 'type', [
        'show_in_rest'      => true,
        'single'            => true,
        'type'              => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'auth_callback'     => 'amnesty_signature_count_permission_check',
    ]);
}
add_action('init', 'amnesty_register_petition_type_meta');

function amnesty_get_petition_type($post_id = null): string
{
    $post_id = $post_id ?: get_the_ID();
    $type_field = function_exists('get_field') ? get_field('type', $post_id) : null;
    $type = is_array($type_field) ? ($type_field['value'] ?? '') : (string) $type_field;

    if ($type === '') {
        $type = get_post_meta($post_id, 'type', true);
    }

    return (string) $type;
}

function amnesty_get_support_petitions_archive_link(): string
{
    $archive_link = get_post_type_archive_link('petition') ?: home_url('/petitions/');

    return add_query_arg('qtype_petition', 'action-soutien', $archive_link);
}

function amnesty_is_petition_archive_breadcrumb_link(array $link): bool
{
    if (($link['ptarchive'] ?? '') === 'petition') {
        return true;
    }

    if (empty($link['url'])) {
        return false;
    }

    $archive_link = get_post_type_archive_link('petition');

    if (! $archive_link) {
        return false;
    }

    $link_path = wp_parse_url($link['url'], PHP_URL_PATH);
    $archive_path = wp_parse_url($archive_link, PHP_URL_PATH);

    return $link_path && $archive_path && untrailingslashit($link_path) === untrailingslashit($archive_path);
}

function amnesty_custom_support_petition_breadcrumbs($links)
{
    if (! is_singular('petition')) {
        return $links;
    }

    if (get_query_var('is_my_space_petition') || amnesty_get_petition_type() !== 'action-soutien') {
        return $links;
    }

    foreach ($links as $index => $link) {
        if (amnesty_is_petition_archive_breadcrumb_link($link)) {
            $links[$index]['text'] = 'Soutien';
            $links[$index]['url'] = amnesty_get_support_petitions_archive_link();
        }
    }

    return $links;
}
add_filter('wpseo_breadcrumb_links', 'amnesty_custom_support_petition_breadcrumbs', 20);

function amnesty_petition_add_query_vars($vars)
{
    $vars[] = 'qtype_petition';

    return $vars;
}
add_filter('query_vars', 'amnesty_petition_add_query_vars');

function amnesty_get_petition_signature_count($post_id)
{
    $count = get_post_meta($post_id, '_amnesty_signature_count', true);
    return absint($count);
}

if (!function_exists('amnesty_get_clh_petition_tunnel_page')) {
    function amnesty_get_clh_petition_tunnel_page(): ?WP_Post
    {
        // get_page_by_path() issues a DB query every call and is not object-cached by WordPress.
        // This function is called from amnesty_get_clh_petition_tunnel_url(), which is itself called
        // on every petition page load (signature redirect) and on every skip/sign handler.
        // A static variable with a false sentinel (false = not yet evaluated, null = evaluated & not found)
        // ensures the two DB queries run at most once per request regardless of how many call sites invoke it.
        static $cache = false;

        if ($cache !== false) {
            return $cache;
        }

        // The tunnel lives under the "Changez leur histoire" page at the root of the site (CLH-49);
        // the one under the historical page in "Nos combats" is only the fallback while the root
        // tunnel does not exist (preprod still has the historical tree).
        foreach (['changez-leur-histoire/campagne', 'nous-connaitre/nos-combats/changez-leur-histoire/campagne'] as $path) {
            $clh_page = get_page_by_path($path);

            if ($clh_page instanceof WP_Post) {
                return $cache = $clh_page;
            }
        }

        return $cache = null;
    }
}

if (!function_exists('amnesty_get_clh_petition_tunnel_url')) {
    function amnesty_get_clh_petition_tunnel_url(): string
    {
        $clh_page = amnesty_get_clh_petition_tunnel_page();
        $clh_permalink = $clh_page ? get_permalink($clh_page) : false;

        return $clh_permalink ?: home_url('/changez-leur-histoire/campagne/');
    }
}

if (!function_exists('amnesty_get_clh_petition_tunnel_thanks_url')) {
    function amnesty_get_clh_petition_tunnel_thanks_url(): string
    {
        return trailingslashit(amnesty_get_clh_petition_tunnel_url()) . 'merci/';
    }
}

if (!function_exists('amnesty_is_clh_tunnel_thanks_request')) {
    function amnesty_is_clh_tunnel_thanks_request(): bool
    {
        $request_path = trim((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
        $thanks_path = trim((string) wp_parse_url(amnesty_get_clh_petition_tunnel_thanks_url(), PHP_URL_PATH), '/');

        return $request_path !== '' && $request_path === $thanks_path;
    }
}

function amnesty_register_clh_tunnel_thanks_query_var(array $vars): array
{
    $vars[] = 'clh_final_thanks';

    return $vars;
}
add_filter('query_vars', 'amnesty_register_clh_tunnel_thanks_query_var');

function amnesty_map_clh_tunnel_thanks_request(array $query_vars): array
{
    $pagename = isset($query_vars['pagename']) ? trim((string) $query_vars['pagename'], '/') : '';
    $request_path = trim((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    $thanks_path = trim((string) wp_parse_url(amnesty_get_clh_petition_tunnel_thanks_url(), PHP_URL_PATH), '/');

    if ($pagename !== $thanks_path && $request_path !== $thanks_path) {
        return $query_vars;
    }

    $tunnel_page = amnesty_get_clh_petition_tunnel_page();

    if (!$tunnel_page instanceof WP_Post) {
        return $query_vars;
    }

    $query_vars['pagename'] = get_page_uri($tunnel_page);
    $query_vars['clh_final_thanks'] = '1';
    unset($query_vars['error']);

    return $query_vars;
}
add_filter('request', 'amnesty_map_clh_tunnel_thanks_request');

function amnesty_disable_clh_thanks_canonical($redirect_url)
{
    if (amnesty_is_clh_tunnel_thanks_request()) {
        return false;
    }

    return $redirect_url;
}
add_filter('redirect_canonical', 'amnesty_disable_clh_thanks_canonical');

if (!function_exists('amnesty_get_clh_petition_campaign_page')) {
    function amnesty_get_clh_petition_campaign_page(): ?WP_Post
    {
        // Same caching rationale as amnesty_get_clh_petition_tunnel_page(): get_page_by_path() is an
        // uncached DB query. This function is now called unconditionally on every petition page render
        // (via amnesty_is_clh_petition_tunnel_active() in aside-petition-sticky.php), so without a cache
        // it issues up to 2 DB queries per request regardless of whether a CLH campaign is active.
        // false = not yet evaluated; null = evaluated, page not found in DB.
        static $cache = false;

        if ($cache !== false) {
            return $cache;
        }

        $clh_page = get_page_by_path('nous-connaitre/nos-combats/changez-leur-histoire');

        if ($clh_page instanceof WP_Post) {
            return $cache = $clh_page;
        }

        $clh_page = get_page_by_path('changez-leur-histoire');

        if ($clh_page instanceof WP_Post) {
            return $cache = $clh_page;
        }

        return $cache = null;
    }
}

if (!function_exists('amnesty_get_active_clh_campaign_for_page')) {
    function amnesty_get_active_clh_campaign_for_page(int $page_id): ?WP_Post
    {
        // The CLH campaign fields (highlight_clh, dates, share fields) now live
        // directly on the campaign page itself — there is no longer a dedicated `clh` post. The
        // highlight_clh toggle drives activation; when active and within the date window, the page
        // post IS the campaign, so we return it (consumers read the remaining fields via its ID).
        //
        // This makes up to 3 get_field() calls (highlight_clh, start/end dates). ACF caches field
        // values per post ID within a request, but the function is invoked from multiple call sites
        // on the same page (aside-petition-sticky, slider block render, petition-card partial,
        // tunnel content pattern). A per-page-id static cache avoids redundant ACF lookups.
        // false = not yet evaluated for this page_id; null = evaluated, no active campaign found.
        static $cache = [];

        if (array_key_exists($page_id, $cache)) {
            return $cache[$page_id];
        }

        if (!get_field('highlight_clh', $page_id)) {
            return $cache[$page_id] = null;
        }

        $campaign = get_post($page_id);

        if (!$campaign instanceof WP_Post) {
            return $cache[$page_id] = null;
        }

        $timestamp_now = time();
        ['start' => $timestamp_start, 'end' => $timestamp_end] = amnesty_get_clh_campaign_timestamps($page_id);

        if ($timestamp_start > $timestamp_now) {
            return $cache[$page_id] = null;
        }

        if ($timestamp_end <= $timestamp_now) {
            return $cache[$page_id] = null;
        }

        return $cache[$page_id] = $campaign;
    }
}

if (!function_exists('amnesty_is_clh_petition_tunnel_active')) {
    function amnesty_is_clh_petition_tunnel_active(): bool
    {
        $clh_page = amnesty_get_clh_petition_campaign_page();

        return $clh_page !== null && amnesty_get_active_clh_campaign_for_page($clh_page->ID) !== null;
    }
}

function amnesty_get_active_clh_campaign_petition_ids(): array
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    $clh_page = amnesty_get_clh_petition_campaign_page();
    $active_campaign = $clh_page instanceof WP_Post
        ? amnesty_get_active_clh_campaign_for_page((int) $clh_page->ID)
        : null;
    $list_petitions_clh = $active_campaign ? amnesty_get_clh_campaign_petitions() : [];

    return $cache = array_map(static fn ($petition) => (int) $petition->ID, $list_petitions_clh);
}

function amnesty_get_clh_campaign_petitions(): array
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    $query = new WP_Query([
        'post_type' => 'petition',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'no_found_rows' => true,
        'update_post_term_cache' => false,
        'orderby' => 'menu_order date',
        'order' => 'ASC',
        'meta_query' => [
            [
                'key' => 'clh_petition',
                'value' => '1',
                'compare' => '=',
            ],
        ],
    ]);

    return $cache = $query->posts;
}

function amnesty_is_petition_in_active_clh_campaign(int $petition_id): bool
{
    return in_array($petition_id, amnesty_get_active_clh_campaign_petition_ids(), true);
}

if (!function_exists('amnesty_get_petition_signature_redirect_url')) {
    function amnesty_get_petition_signature_redirect_url(int $petition_id, array $query_args = [], bool $use_clh_tunnel = false): string
    {
        $redirect_url = $use_clh_tunnel && amnesty_is_petition_in_active_clh_campaign($petition_id)
            ? amnesty_get_clh_petition_tunnel_url()
            : trailingslashit(get_permalink($petition_id)) . 'merci/';

        if (! empty($query_args)) {
            $redirect_url = add_query_arg($query_args, $redirect_url);
        }

        return $redirect_url;
    }
}

if (!function_exists('amnesty_is_clh_tunnel_form_submission')) {
    function amnesty_is_clh_tunnel_form_submission(): bool
    {
        return !empty($_POST['from_tunnel']) || !empty($_POST['form_tunnel']);
    }
}

if (!function_exists('amnesty_get_petition_form_fallback_url')) {
    function amnesty_get_petition_form_fallback_url(int $petition_id = 0): string
    {
        $referer = wp_get_referer();

        if ($referer) {
            return $referer;
        }

        if ($petition_id) {
            $permalink = get_permalink($petition_id);

            if ($permalink) {
                return $permalink;
            }
        }

        return home_url('/');
    }
}

/**
 * Ajoute les règles de réécriture et le "flag" pour les pétitions "Mon Espace"
 */
function aif_myspace_petition_rewrite_rules(): void
{
    add_filter('query_vars', function ($vars) {
        $vars[] = 'is_my_space_petition';
        return $vars;
    });

    add_rewrite_rule(
        '^mon-espace/agir-et-se-mobiliser/nos-petitions/([^/]+)/?$',
        'index.php?post_type=petition&name=$matches[1]&is_my_space_petition=1',
        'top'
    );
}
add_action('init', 'aif_myspace_petition_rewrite_rules');

function aif_myspace_petition_template_include($template)
{
    if (get_query_var('is_my_space_petition') && is_singular('petition')) {
        $new_template = get_stylesheet_directory() . '/patterns/single-petition-my-space.php';
        if ('' !== $new_template) {
            return $new_template;
        }
    }
    return $template;
}
add_filter('template_include', 'aif_myspace_petition_template_include', 99);

function amnesty_start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (headers_sent()) {
        return;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    session_start();
}

function amnesty_expire_clh_legacy_email_cookie(): void
{
    if (!isset($_COOKIE['clh_user_email'])) {
        return;
    }

    setcookie('clh_user_email', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    unset($_COOKIE['clh_user_email']);
}
add_action('init', 'amnesty_expire_clh_legacy_email_cookie');

function amnesty_set_clh_signer_email(string $email): void
{
    amnesty_start_secure_session();

    if (empty($_SESSION['clh_last_signer_email'])) {
        $data = $_SESSION;
        session_regenerate_id(true);
        $_SESSION = $data;
    }

    $_SESSION['clh_last_signer_email'] = $email;
}

/**
 * Whether the visitor passed Turnstile in the CLH tunnel less than 30 minutes ago.
 * Always true while TURNSTILE_ENABLED=0, so no check runs and none is remembered.
 */
function amnesty_is_clh_tunnel_turnstile_verified(): bool
{
    if (!aif_turnstile_enabled(switchable: true)) {
        return true;
    }

    amnesty_start_secure_session();

    $verified_at = (int) ($_SESSION['clh_turnstile_verified_at'] ?? 0);

    return $verified_at > time() - 30 * MINUTE_IN_SECONDS;
}

/**
 * Turnstile check of a tunnel submission. A token is single-use, so a successful check
 * is remembered in the session: later tunnel submissions skip it for 30 minutes.
 *
 * @return string|null the error code, or null when the visitor is verified
 */
function amnesty_verify_clh_tunnel_turnstile(): ?string
{
    if (amnesty_is_clh_tunnel_turnstile_verified()) {
        return null;
    }

    $error = verify_turnstile(switchable: true);
    if ($error === null) {
        $_SESSION['clh_turnstile_verified_at'] = time();
    }

    return $error;
}

if (!defined('AMNESTY_CLH_TUNNEL_STATE_TTL')) {
    // The tunnel progress (signed and skipped petitions) is forgotten after this long without signing or skipping.
    define('AMNESTY_CLH_TUNNEL_STATE_TTL', 15 * MINUTE_IN_SECONDS);
}

function amnesty_get_clh_tunnel_cookie_options(int $expires): array
{
    return [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Strict',
    ];
}

if (!function_exists('amnesty_write_clh_tunnel_cookie')) {
    /**
     * Sends a tunnel cookie. A seam for the tests, which record the cookies instead of sending them.
     */
    function amnesty_write_clh_tunnel_cookie(string $name, string $value, array $options): void
    {
        setcookie($name, $value, $options);
    }
}

function amnesty_set_clh_tunnel_cookie(string $name, string $value): void
{
    amnesty_write_clh_tunnel_cookie($name, $value, amnesty_get_clh_tunnel_cookie_options(time() + AMNESTY_CLH_TUNNEL_STATE_TTL));
    $_COOKIE[$name] = $value; // Visible to the rest of the current request.
}

function amnesty_expire_clh_tunnel_cookie(string $name): void
{
    amnesty_write_clh_tunnel_cookie($name, '', amnesty_get_clh_tunnel_cookie_options(time() - 3600));
    unset($_COOKIE[$name]);
}

/**
 * Whether the tunnel progress is still within its inactivity window. The marker cookie is
 * refreshed together with the progress cookies, so progress without it is stale.
 */
function amnesty_is_clh_tunnel_state_active(): bool
{
    return isset($_COOKIE['clh_tunnel_active']) && $_COOKIE['clh_tunnel_active'] === '1';
}

/**
 * Pushes back the expiry of the whole tunnel progress, so it is forgotten
 * AMNESTY_CLH_TUNNEL_STATE_TTL after the last signature or skip, not after the first one.
 *
 * @param int[] $signed_ids
 * @param int[] $skipped_ids
 */
function amnesty_refresh_clh_tunnel_state(array $signed_ids, array $skipped_ids): void
{
    // One cookie per signature: parallel responses write different cookies and keep both.
    foreach ($signed_ids as $petition_id) {
        amnesty_set_clh_tunnel_cookie('clh_signed_petition_' . (int) $petition_id, '1');
    }

    if (!empty($skipped_ids)) {
        amnesty_set_clh_tunnel_cookie('clh_skipped_petitions', (string) wp_json_encode(array_values($skipped_ids)));
    }

    amnesty_set_clh_tunnel_cookie('clh_tunnel_active', '1');
}

function amnesty_expire_stale_clh_tunnel_cookies(): void
{
    // Aggregate progress cookie from before signatures had their own cookies.
    if (isset($_COOKIE['clh_signed_petitions'])) {
        amnesty_expire_clh_tunnel_cookie('clh_signed_petitions');
    }

    if (amnesty_is_clh_tunnel_state_active()) {
        return;
    }

    // Progress without the marker was saved with the former 30-day lifetime.
    foreach (array_keys($_COOKIE) as $name) {
        if ($name === 'clh_skipped_petitions' || str_starts_with((string) $name, 'clh_signed_petition_')) {
            amnesty_expire_clh_tunnel_cookie((string) $name);
        }
    }
}
add_action('init', 'amnesty_expire_stale_clh_tunnel_cookies');

function amnesty_get_clh_skipped_petitions(): array
{
    amnesty_start_secure_session();

    if (!amnesty_is_clh_tunnel_state_active()) {
        // The session lasts until the browser closes: drop skips older than the inactivity window.
        unset($_SESSION['clh_skipped_petitions']);

        return [];
    }

    $session_skipped = $_SESSION['clh_skipped_petitions'] ?? [];

    $cookie_skipped = [];
    if (!empty($_COOKIE['clh_skipped_petitions'])) {
        $decoded = json_decode(stripslashes($_COOKIE['clh_skipped_petitions']), true);
        if (is_array($decoded)) {
            $cookie_skipped = array_map('intval', $decoded);
        }
    }

    return array_values(array_unique(array_merge($session_skipped, $cookie_skipped)));
}

function amnesty_set_clh_skipped_petition(int $petition_id): void
{
    $skipped = amnesty_get_clh_skipped_petitions();
    $skipped[] = $petition_id;
    $skipped = array_values(array_unique($skipped));

    $_SESSION['clh_skipped_petitions'] = $skipped;

    amnesty_refresh_clh_tunnel_state(amnesty_get_clh_signed_petitions(), $skipped);
}

function amnesty_get_clh_signed_petitions(): array
{
    if (!amnesty_is_clh_tunnel_state_active()) {
        return [];
    }

    $signed = [];

    foreach ($_COOKIE as $name => $value) {
        if (!str_starts_with((string) $name, 'clh_signed_petition_') || $value !== '1') {
            continue;
        }

        $petition_id = filter_var(substr((string) $name, strlen('clh_signed_petition_')), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($petition_id !== false) {
            $signed[] = $petition_id;
        }
    }

    return array_values(array_unique($signed));
}

function amnesty_set_clh_signed_petition(int $petition_id): void
{
    $signed = amnesty_get_clh_signed_petitions();
    $signed[] = $petition_id;

    amnesty_refresh_clh_tunnel_state(array_unique($signed), amnesty_get_clh_skipped_petitions());
}

function amnesty_get_clh_tunnel_end_url(): string
{
    // Sera mis à jour dans l'issue "page fin de parcours CLH"
    $campaign_page = amnesty_get_clh_petition_campaign_page();
    return $campaign_page ? (string) get_permalink($campaign_page) : home_url('/');
}

function amnesty_is_clh_tunnel_final_page(): bool
{
    return (bool) get_query_var('clh_final_thanks');
}

function amnesty_get_clh_signed_petition_count_for_browser(): int
{
    return count(array_intersect(
        amnesty_get_active_clh_campaign_petition_ids(),
        amnesty_get_clh_signed_petitions()
    ));
}

function amnesty_is_clh_petition_tunnel_page(?WP_Post $post = null): bool
{
    if (!is_page()) {
        return false;
    }

    $post = $post ?: get_post();

    if (!$post instanceof WP_Post) {
        return false;
    }

    if (amnesty_is_clh_tunnel_final_page()) {
        return true;
    }

    $template_slug = get_page_template_slug($post->ID);
    $tunnel_templates = [
        'page-merci-tunnel-clh.html',
    ];

    if (in_array($template_slug, $tunnel_templates, true)) {
        return true;
    }

    $tunnel_page = amnesty_get_clh_petition_tunnel_page();

    return $tunnel_page instanceof WP_Post && (int) $tunnel_page->ID === (int) $post->ID;
}

function amnesty_get_clh_tunnel_context(?WP_Post $post = null): array
{
    static $contexts = [];

    $post = $post ?: get_post();

    if (!$post instanceof WP_Post) {
        return [];
    }

    if (isset($contexts[$post->ID])) {
        return $contexts[$post->ID];
    }

    amnesty_start_secure_session();

    $campaign_page_id = (int) $post->post_parent;

    if (!$campaign_page_id) {
        $campaign_page = amnesty_get_clh_petition_campaign_page();
        $campaign_page_id = $campaign_page instanceof WP_Post ? (int) $campaign_page->ID : 0;
    }

    $active_campaign = $campaign_page_id ? amnesty_get_active_clh_campaign_for_page($campaign_page_id) : null;
    // The signed state only reflects petitions signed from this browser: it is
    // never looked up from an email address the visitor can set.
    $raw_email = $_SESSION['clh_last_signer_email'] ?? null;
    $last_signer_email = ($raw_email && is_email($raw_email)) ? sanitize_email($raw_email) : null;
    $list_petitions_clh = $active_campaign ? amnesty_get_clh_campaign_petitions() : [];
    $selected_posts = [];
    $skipped_petitions = amnesty_get_clh_skipped_petitions();
    $signed_ids = amnesty_get_clh_signed_petitions();

    foreach ($list_petitions_clh as $petition) {
        $goal = get_field('objectif_signatures', $petition->ID) ?: 200000;
        $current = amnesty_get_petition_signature_count($petition->ID) ?: 0;
        $already_signed = in_array((int) $petition->ID, $signed_ids, true);

        $selected_posts[] = [
            'id' => $petition->ID,
            'slug' => $petition->post_name,
            'title' => amnesty_get_clh_petition_title($petition),
            'description' => get_field('short_description', $petition->ID) ?: get_the_excerpt($petition->ID),
            'image_id' => get_post_thumbnail_id($petition->ID),
            'letter' => get_field('lettre', $petition->ID),
            'link' => get_permalink($petition->ID),
            'goal' => $goal,
            'current' => $current,
            'percentage' => ($goal > 0) ? min(($current / $goal) * 100, 100) : 0,
            'already_signed' => $already_signed,
            'active' => amnesty_is_petition_not_expired($petition->ID),
            'already_skipped' => in_array($petition->ID, $skipped_petitions, true),
        ];
    }

    // Expired petitions stay in the campaign grid but no longer count as tunnel steps.
    $active_posts = array_filter($selected_posts, static fn ($petition) => $petition['active']);
    $total_steps = min(10, count($active_posts));
    $signed_count = count(array_filter($active_posts, static fn ($petition) => $petition['already_signed']));
    $not_signed = array_filter(
        $active_posts,
        static fn ($petition) => !$petition['already_signed'] && !$petition['already_skipped']
    );

    $next_petition = null;

    if ($signed_count < $total_steps && !empty($not_signed)) {
        // Read-only choice, matched against eligible campaign petitions by the selector.
        $next_petition = amnesty_select_clh_tunnel_petition($not_signed, $_GET['clh_petition'] ?? null);
    }

    $contexts[$post->ID] = [
        'active_campaign' => $active_campaign,
        'last_signer_email' => $last_signer_email,
        'list_petitions_clh' => $list_petitions_clh,
        'selected_posts' => $selected_posts,
        'signed_count' => $signed_count,
        'total_steps' => $total_steps,
        'not_signed' => $not_signed,
        'next_petition' => $next_petition,
    ];

    return $contexts[$post->ID];
}

function amnesty_redirect_clh_petition_tunnel_page(): void
{
    if (isset($_POST['sign_petition'], $_POST['petition_id']) || isset($_POST['skip_petition'], $_POST['petition_id'])) {
        return;
    }

    if (!amnesty_is_clh_petition_tunnel_page()) {
        return;
    }

    $context = amnesty_get_clh_tunnel_context();

    if (empty($context['active_campaign'])) {
        wp_redirect('/');
        exit;
    }

    if (empty($context['list_petitions_clh'])) {
        wp_redirect(amnesty_get_clh_tunnel_end_url());
        exit;
    }

    $signed_count = (int) ($context['signed_count'] ?? 0);
    $is_final_page = amnesty_is_clh_tunnel_final_page();
    // The last signature of the tunnel lands here: its form_submit args follow it to the
    // thank-you page.
    $thanks_url = add_query_arg(aif_get_form_submit_tracking_args($_GET), amnesty_get_clh_petition_tunnel_thanks_url());

    if ($signed_count >= 10) {
        if (!$is_final_page) {
            wp_redirect($thanks_url);
            exit;
        }

        return;
    }

    if (empty($context['next_petition']) && (int) ($context['signed_count'] ?? 0) < 10) {
        if ($is_final_page) {
            return;
        }

        wp_redirect($thanks_url);
        exit;
    }

    if ($is_final_page) {
        wp_redirect(amnesty_get_clh_petition_tunnel_url());
        exit;
    }
}
add_action('template_redirect', 'amnesty_redirect_clh_petition_tunnel_page', 20);

function amnesty_handle_petition_skip(): void
{
    if (!isset($_POST['skip_petition'], $_POST['petition_id'])) {
        return;
    }

    if (!wp_verify_nonce($_POST['clh_skip_nonce'] ?? '', 'clh_skip_petition')) {
        wp_die('Action non autorisée.', '', ['response' => 403]);
    }

    $turnstile_error = amnesty_verify_clh_tunnel_turnstile();
    if ($turnstile_error !== null) {
        wp_redirect(add_query_arg('signature_status', 'turnstile', amnesty_get_clh_petition_tunnel_url()));
        exit;
    }

    $petition_id = absint($_POST['petition_id']);
    if (!$petition_id) {
        wp_redirect(amnesty_get_clh_petition_tunnel_url());
        exit;
    }

    amnesty_set_clh_skipped_petition($petition_id);
    // A skip keeps the external origin code as long as the rest of the tunnel progress (AIF-450).
    amnesty_extend_kept_clh_origin_code();

    wp_redirect(amnesty_get_clh_petition_tunnel_url());
    exit;
}
add_action('template_redirect', 'amnesty_handle_petition_skip', 5);

/**
 * A visitor can land on the tunnel itself with an origin code in the URL. The tunnel page is
 * never cached, so the code is kept from here for the tunnel signatures, as a fallback to the
 * code kept by the browser (AIF-450).
 */
function amnesty_keep_clh_origin_code_from_tunnel_url(): void
{
    if (!amnesty_is_clh_petition_tunnel_page()) {
        return;
    }

    $code = amnesty_get_origin_code_from_query(wp_unslash($_GET));
    if ($code === null) {
        return;
    }

    amnesty_start_secure_session();
    amnesty_keep_clh_origin_code($code);
}
add_action('template_redirect', 'amnesty_keep_clh_origin_code_from_tunnel_url', 5);

function amnesty_is_petition_not_expired($petition_id): bool
{
    $end_date = get_field('date_de_fin', $petition_id);
    $end_date_timestamp = !empty($end_date) ? strtotime($end_date) : false;

    return $end_date_timestamp === false || $end_date_timestamp > time();
}

/**
 * Sends a rejected signature back to its form. From the tunnel, the visitor gets the
 * same petition with the fields they typed.
 */
function amnesty_redirect_petition_signature_error(int $petition_id, string $status, bool $is_clh_tunnel_submission): never
{
    if ($is_clh_tunnel_submission) {
        amnesty_start_secure_session();
        amnesty_remember_clh_signature_form($_POST);
        wp_redirect(amnesty_get_clh_tunnel_retry_url($petition_id, $status));
        exit;
    }

    wp_redirect(add_query_arg('signature_status', $status, amnesty_get_petition_form_fallback_url($petition_id)));
    exit;
}

function amnesty_handle_petition_signature(): void
{
    if (!isset($_POST['sign_petition'], $_POST['petition_id'])) {
        return;
    }

    $petition_id = absint($_POST['petition_id']);
    $is_clh_tunnel_submission = amnesty_is_clh_tunnel_form_submission() || amnesty_is_clh_petition_tunnel_page();
    $is_petition_in_active_clh_campaign = amnesty_is_petition_in_active_clh_campaign($petition_id);

    if ($is_clh_tunnel_submission && !$is_petition_in_active_clh_campaign) {
        amnesty_redirect_petition_signature_error($petition_id, 'invalid', true);
    }

    $is_clh_petition = amnesty_is_clh_petition_tunnel_active()
        && $is_petition_in_active_clh_campaign;

    $raw_email = $_POST['user_email'] ?? null;
    if ((!$raw_email && !$is_clh_tunnel_submission) || !$petition_id) {
        amnesty_redirect_petition_signature_error($petition_id, 'invalid', $is_clh_tunnel_submission);
    }

    $turnstile_error = $is_clh_tunnel_submission ? amnesty_verify_clh_tunnel_turnstile() : verify_turnstile(switchable: true);
    if ($turnstile_error !== null) {
        if ($is_clh_tunnel_submission) {
            amnesty_redirect_petition_signature_error($petition_id, 'turnstile', true);
        }

        $GLOBALS['petition_turnstile_error_message'] = turnstile_friendly_error($turnstile_error);
        return;
    }

    if ($is_clh_tunnel_submission) {
        // Once this browser has signed, the tunnel keeps signing with that address only.
        amnesty_start_secure_session();
        $raw_email = $_SESSION['clh_last_signer_email'] ?? $raw_email;
    }

    if (!$raw_email || !is_email($raw_email)) {
        amnesty_redirect_petition_signature_error($petition_id, 'invalid', $is_clh_tunnel_submission);
    }

    $user_email = sanitize_email($raw_email);

    $type = amnesty_get_petition_type($petition_id) ?: 'petition';

    if (!amnesty_is_petition_not_expired($petition_id)) {
        amnesty_redirect_petition_signature_error($petition_id, 'expired', $is_clh_tunnel_submission);
    }

    $firstname = sanitize_text_field($_POST['user_firstname'] ?? '');
    $lastname  = sanitize_text_field($_POST['user_lastname']  ?? '');

    // First and last names are required before the address is looked up, so
    // a known and an unknown address get the same outcome. The only exception
    // is the CLH tunnel's one-click form, which sends the address this browser
    // has already signed with.
    // The tunnel submission already started the session above.
    $is_tunnel_signer = $is_clh_tunnel_submission
        && $user_email === sanitize_email($_SESSION['clh_last_signer_email'] ?? '');

    if (($firstname === '' || $lastname === '') && !$is_tunnel_signer) {
        amnesty_redirect_petition_signature_error($petition_id, 'missing_fields', $is_clh_tunnel_submission);
    }

    $local_user = get_local_user($user_email);
    $already_signed = false;

    // An address that already signed gets the same response as a new
    // signature, so the form never tells whether an address signed.
    if ($local_user !== false) {
        $user_id = $local_user->id;
        $already_signed = have_signed($petition_id, $user_id);
    } else {
        $civility    = sanitize_text_field($_POST['civility']       ?? '');
        $postal_code = sanitize_text_field($_POST['user_zipcode']   ?? '');
        $country     = sanitize_text_field($_POST['user_country']   ?? '');
        $phone       = sanitize_text_field($_POST['user_phone']     ?? '');

        if ($firstname === '' || $lastname === '') {
            // The tunnel's one-click form sent no names for an address that
            // is not (or no longer) a local signer: nothing to sign with.
            amnesty_redirect_petition_signature_error($petition_id, 'missing_fields', $is_clh_tunnel_submission);
        }

        $user_id = insert_user($civility, $firstname, $lastname, $user_email, $country, $postal_code, $phone);

        if ($user_id === false) {
            amnesty_redirect_petition_signature_error($petition_id, 'error', $is_clh_tunnel_submission);
        }
    }

    if ($is_clh_petition) {
        // The external origin code of the CLH tunnel is kept in the session.
        amnesty_start_secure_session();
    }

    $code_origine = amnesty_resolve_petition_origin_code(
        isset($_POST['code_origine']) ? sanitize_text_field(wp_unslash($_POST['code_origine'])) : null,
        get_field('code_origine', $petition_id),
        $is_clh_petition,
        $is_clh_tunnel_submission,
    );
    $message = $type === 'action-soutien' && isset($_POST['user_message']) && !empty($_POST['user_message']) ? sanitize_textarea_field($_POST['user_message']) : '';

    if (!$already_signed) {
        if (insert_petition_signature($petition_id, $user_id, date('Y-m-d'), $code_origine, $message) === false) {
            amnesty_redirect_petition_signature_error($petition_id, 'error', $is_clh_tunnel_submission);
        }

        $current_signatures = amnesty_get_petition_signature_count($petition_id);
        $new_signatures = $current_signatures + 1;
        update_post_meta($petition_id, '_amnesty_signature_count', $new_signatures);
    }

    $gtm_args = [
        'gtm_type' => 'petition',
        'gtm_name' => urlencode(get_the_title($petition_id)),
    ];

    if ($is_clh_petition) {
        amnesty_set_clh_signer_email($user_email);

        amnesty_set_clh_signed_petition($petition_id);

        // Read by the form_submit push of the tag plan. An address that already signed
        // gets them too, so the response never tells whether it signed.
        $gtm_args['gtm_petition_id'] = (string) $petition_id;
        $gtm_args['gtm_context'] = $is_clh_tunnel_submission ? 'tunnel' : 'fiche_petition';
    }

    $redirect_url = $is_clh_petition && amnesty_get_clh_signed_petition_count_for_browser() >= 10
        ? add_query_arg($gtm_args, amnesty_get_clh_petition_tunnel_thanks_url())
        : amnesty_get_petition_signature_redirect_url($petition_id, $gtm_args, $is_clh_petition);

    wp_redirect($redirect_url);
    exit;
}
add_action('template_redirect', 'amnesty_handle_petition_signature', 5);

function filter_petition_archive(WP_Query $query)
{
    if (! $query->is_main_query() || ! is_post_type_archive('petition')) {
        return;
    }

    $meta_query_args = [
        'relation' => 'AND',
        [
            'key' => 'date_de_fin',
            'value' => date('Y-m-d'),
            'compare' => '>=',
            'type' => 'DATE',
        ],
    ];

    $petition_type = sanitize_key((string) get_query_var('qtype_petition'));

    if (in_array($petition_type, [ 'petition', 'action-soutien' ], true)) {
        $meta_query_args[] = [
            'key' => 'type',
            'value' => $petition_type,
            'compare' => '=',
        ];
    }

    $query->set('meta_query', $meta_query_args);


    $query->set('meta_key', 'date_de_fin');
    $query->set('meta_type', 'DATE');
    $query->set('orderby', 'meta_value');
    $query->set('order', 'ASC');
}

if (!is_admin()) {
    add_action('pre_get_posts', 'filter_petition_archive');
}

add_filter('manage_petition_posts_columns', function ($columns) {
    $columns['type_petition'] = 'Type de pétition';
    return $columns;
});

add_action('manage_petition_posts_custom_column', function ($column, $post_id) {
    if ($column === 'type_petition') {
        echo get_field('field_685aca87362cb', $post_id)['label'];
    }
}, 10, 2);

add_action('restrict_manage_posts', function ($post_type) {
    if ($post_type !== 'petition') {
        return;
    }
    $selected = $_GET['type_petition'] ?? '';
    ?>
	<select name="type_petition">
		<option value="">Toutes les pétitions</option>
		<option value="petition" <?php selected($selected, 'petition'); ?>>Pétition</option>
		<option value="action-soutien" <?php selected($selected, 'action-soutien'); ?>>Action de soutien</option>
	</select>
	<?php
});

if (is_admin()) {
    add_action('pre_get_posts', function ($query) {
        global $pagenow;

        if (
            $pagenow !== 'edit.php' ||
            !$query->is_main_query() ||
            $query->get('post_type') !== 'petition'
        ) {
            return;
        }

        $petitionTypeFilter = $_GET['type_petition'] ?? '';
        if ($petitionTypeFilter !== '') {
            $query->set('meta_query', [
                [
                    'key'   => 'type',
                    'value' => $petitionTypeFilter,
                ],
            ]);
        }
    });
}

add_action('acf/include_fields', function () {
    if (! function_exists('acf_add_local_field_group')) {
        return;
    }

    acf_add_local_field_group([
        'key' => 'group_685aca878b4d7',
        'title' => 'Attributs Pétition',
        'fields' => [
            [
                'key' => 'field_685aca87362cb',
                'label' => 'Type',
                'name' => 'type',
                'aria-label' => '',
                'type' => 'select',
                'instructions' => '',
                'required' => 1,
                'conditional_logic' => 0,
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'choices' => [
                    'petition' => 'Pétition',
                    'action-soutien' => 'Action de soutien',
                ],
                'default_value' => 'petition',
                'return_format' => 'array',
                'multiple' => 0,
                'allow_null' => 0,
                'allow_in_bindings' => 0,
                'ui' => 0,
                'ajax' => 0,
                'placeholder' => '',
                'create_options' => 0,
                'save_options' => 0,
            ],
            [
                'key' => 'field_6a154b47c81a1',
                'label' => 'CLH',
                'name' => 'clh_petition',
                'aria-label' => '',
                'type' => 'true_false',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'petition',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'message' => '',
                'default_value' => 0,
                'allow_in_bindings' => 0,
                'ui' => 1,
                'ui_on_text' => '',
                'ui_off_text' => '',
            ],
            [
                'key' => 'field_6a155b0a87p9c',
                'label' => 'Titre CLH',
                'name' => 'short_title',
                'aria-label' => '',
                'type' => 'text',
                'instructions' => '50 caractères maximum conseillés',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'petition',
                        ],
                        [
                            'field' => 'field_6a154b47c81a1',
                            'operator' => '==',
                            'value' => 1,
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'rows' => '',
                'placeholder' => '',
                'new_lines' => '',
            ],
            [
                'key' => 'field_6a155b0a8709c',
                'label' => 'Description CLH',
                'name' => 'short_description',
                'aria-label' => '',
                'type' => 'textarea',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'petition',
                        ],
                        [
                            'field' => 'field_6a154b47c81a1',
                            'operator' => '==',
                            'value' => 1,
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'rows' => '',
                'placeholder' => '',
                'new_lines' => '',
            ],
            [
                'key' => 'field_685acdfe73c83',
                'label' => 'ID SF',
                'name' => 'uidsf',
                'aria-label' => '',
                'type' => 'text',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => 0,
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_685acdfe73c84',
                'label' => 'Code origine site',
                'name' => 'code_origine',
                'aria-label' => '',
                'type' => 'text',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => 0,
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_6915c0e4b7a21',
                'label' => 'Code origine NL',
                'name' => 'reserved_codeorigine',
                'aria-label' => '',
                'type' => 'text',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => 0,
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_685ace6573c85',
                'label' => 'Date de fin',
                'name' => 'date_de_fin',
                'aria-label' => '',
                'type' => 'date_picker',
                'instructions' => '',
                'required' => 1,
                'conditional_logic' => 0,
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'display_format' => 'd/m/Y',
                'return_format' => 'd.m.Y',
                'first_day' => 1,
                'allow_in_bindings' => 0,
            ],
            [
                'key' => 'field_685acd6d73c81',
                'label' => 'Objectif signatures',
                'name' => 'objectif_signatures',
                'aria-label' => '',
                'type' => 'number',
                'instructions' => '',
                'required' => 1,
                'conditional_logic' => 0,
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'min' => 1,
                'max' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'step' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_685acdfe73c82',
                'label' => 'Destinataire',
                'name' => 'destinataire',
                'aria-label' => '',
                'type' => 'text',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'petition',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_685ace1673c83',
                'label' => 'PDF pétition',
                'name' => 'pdf_petition',
                'aria-label' => '',
                'type' => 'file',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'petition',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'return_format' => 'id',
                'library' => 'all',
                'min_size' => '',
                'max_size' => '',
                'mime_types' => 'pdf',
                'allow_in_bindings' => 0,
            ],
            [
                'key' => 'field_685ace4c73c84',
                'label' => 'Punchline',
                'name' => 'punchline',
                'aria-label' => '',
                'type' => 'text',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'petition',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_685acdfe73c86',
                'label' => 'Lettre',
                'name' => 'lettre',
                'aria-label' => '',
                'type' => 'wysiwyg',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'petition',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'allow_in_bindings' => 0,
                'tabs' => 'all',
                'toolbar' => 'full',
                'media_upload' => 0,
                'delay' => 0,
            ],
            [
                'key' => 'field_685acf1b73c86',
                'label' => 'Autoriser message utilisateur',
                'name' => 'autoriser_message_utilisateur',
                'aria-label' => '',
                'type' => 'true_false',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'action-soutien',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'message' => '',
                'default_value' => 1,
                'allow_in_bindings' => 0,
                'ui' => 0,
                'ui_on_text' => '',
                'ui_off_text' => '',
            ],
            [
                'key' => 'field_6867cd3430784',
                'label' => 'Téléphone requis',
                'name' => 'phone_required',
                'aria-label' => '',
                'type' => 'true_false',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'action-soutien',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'message' => '',
                'default_value' => 0,
                'allow_in_bindings' => 0,
                'ui' => 0,
                'ui_on_text' => '',
                'ui_off_text' => '',
            ],
            [
                'key' => 'field_6867ccdb30782',
                'label' => 'Phrase Formulaire',
                'name' => 'form_contenu',
                'aria-label' => '',
                'type' => 'text',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'action-soutien',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_6867cd7130785',
                'label' => 'Texte du bouton',
                'name' => 'button_text',
                'aria-label' => '',
                'type' => 'text',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'action-soutien',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'maxlength' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_6867cd2430783',
                'label' => 'Longueur max commentaire',
                'name' => 'comment_max_length',
                'aria-label' => '',
                'type' => 'number',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'action-soutien',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => 1000,
                'min' => 0,
                'max' => '',
                'allow_in_bindings' => 0,
                'placeholder' => '',
                'step' => '',
                'prepend' => '',
                'append' => '',
            ],
            [
                'key' => 'field_6867cd7c30786',
                'label' => 'Terms',
                'name' => 'terms',
                'aria-label' => '',
                'type' => 'wysiwyg',
                'instructions' => '',
                'required' => 0,
                'conditional_logic' => [
                    [
                        [
                            'field' => 'field_685aca87362cb',
                            'operator' => '==contains',
                            'value' => 'action-soutien',
                        ],
                    ],
                ],
                'wrapper' => [
                    'width' => '',
                    'class' => '',
                    'id' => '',
                ],
                'default_value' => '',
                'allow_in_bindings' => 0,
                'tabs' => 'all',
                'toolbar' => 'full',
                'media_upload' => 0,
                'delay' => 0,
            ],
        ],
        'location' => [
            [
                [
                    'param' => 'post_type',
                    'operator' => '==',
                    'value' => 'petition',
                ],
            ],
        ],
        'menu_order' => 0,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'left',
        'instruction_placement' => 'label',
        'hide_on_screen' => '',
        'active' => true,
        'description' => '',
        'show_in_rest' => 1,
    ]);
});
