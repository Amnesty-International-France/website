<?php

declare(strict_types=1);

require_once __DIR__ . '/escaping-stubs.php';

final class AccountVerificationRedirect extends RuntimeException
{
}

function wp_redirect(string $location, int $status = 302): never
{
    throw new AccountVerificationRedirect($location);
}

/**
 * Simplified stand-in for WordPress's wp_validate_redirect(): keeps relative
 * paths and http(s) URLs on the test site's host, and returns the fallback for
 * anything else (other hosts, protocol-relative URLs, other schemes).
 */
function wp_validate_redirect(string $location, string $fallback_url = ''): string
{
    $location = trim($location);
    if (str_starts_with($location, '//')) {
        $location = 'http:' . $location;
    }

    $parts = parse_url($location);
    if (false === $parts) {
        return $fallback_url;
    }
    if (isset($parts['scheme']) && !in_array($parts['scheme'], ['http', 'https'], true)) {
        return $fallback_url;
    }
    if (isset($parts['host']) && 'wordpress.example.test' !== $parts['host']) {
        return $fallback_url;
    }

    return $location;
}

function wp_safe_redirect(string $location, int $status = 302): never
{
    $GLOBALS['__phpunit_redirect_status'] = $status;
    wp_redirect(wp_validate_redirect($location, 'https://wordpress.example.test/wp-admin/'), $status);
}

function get_header(): void
{
}

function status_header(int $code, string $description = ''): void
{
    $GLOBALS['__phpunit_status_header'] = $code;
}

function get_footer(): void
{
}

function get_template_directory_uri(): string
{
    return 'https://wordpress.example.test/theme';
}

function aif_include_partial(string $name, array $args = []): void
{
    echo '<div class="partial-' . $name . '">' . ($args['title'] ?? '') . ' | ' . ($args['content'] ?? '') . ' | ' . ($args['additional_content'] ?? '') . '</div>';
}

if (!function_exists('wp_unslash')) {
    function wp_unslash(string $value): string
    {
        return stripslashes($value);
    }
}

function get_page_by_path(string $path): object
{
    // One ID per slug, so get_permalink() (tests/bootstrap.php) resolves each page.
    $id = crc32($path);
    $GLOBALS['__phpunit_post_permalinks'][$id] ??= 'https://wordpress.example.test/' . $path . '/';

    return (object) ['ID' => $id, 'post_name' => $path];
}

/**
 * Gives the page at $path a permalink holding an apostrophe, so a test can
 * tell an escaped link from one cut short at the apostrophe.
 */
function seed_permalink_with_apostrophe(string $path): string
{
    $url = "https://wordpress.example.test/l'espace/{$path}/";
    $GLOBALS['__phpunit_post_permalinks'][get_page_by_path($path)->ID] = $url;

    return $url;
}

/** Empty for a switchable form when a test sets $GLOBALS['__phpunit_turnstile_enabled'] to false. */
function aif_turnstile_site_key(bool $switchable = false): string
{
    return $switchable && false === ($GLOBALS['__phpunit_turnstile_enabled'] ?? true) ? '' : 'site-key';
}

/** A widget holding only the site key; the real markup is tested in tests/Turnstile. */
function aif_turnstile_widget(bool $switchable = false, bool $interaction_only = false): string
{
    $site_key = aif_turnstile_site_key($switchable);

    return '' === $site_key ? '' : '<div class="cf-turnstile" data-sitekey="' . $site_key . '"></div>';
}

function verify_turnstile(bool $switchable = false): ?string
{
    $GLOBALS['__phpunit_turnstile_switchable'][] = $switchable;

    return null;
}

function get_user_by(string $field, string $value): WP_User|false
{
    foreach ($GLOBALS['__phpunit_users'] as $user) {
        if ('email' === $field && 0 === strcasecmp($user->user_email, $value)) {
            return $user;
        }
    }

    return false;
}

function wp_signon(array $credentials = [], bool|string $secure_cookie = ''): WP_User|WP_Error
{
    $GLOBALS['__phpunit_signons'][] = ['credentials' => $credentials, 'secure_cookie' => $secure_cookie];

    return $GLOBALS['__phpunit_signon_result'];
}

if (!function_exists('wp_check_password')) {
    /**
     * Like WordPress, the stored "hash" is the trimmed password (see
     * wp_set_password()), and the check does not trim.
     */
    function wp_check_password(string $password, string $hash, int|string $user_id = ''): bool
    {
        return '' !== $hash && $password === $hash;
    }
}

if (!function_exists('wp_set_password')) {
    function wp_set_password(string $password, int $user_id): void
    {
        $GLOBALS['__phpunit_password_sets'][] = $user_id;
        $GLOBALS['__phpunit_users'][$user_id]->user_pass = trim($password);
    }
}

function wp_set_current_user(int $id, string $name = ''): WP_User
{
    $GLOBALS['__phpunit_current_user_id'] = $id;

    return $GLOBALS['__phpunit_current_user'] = get_userdata($id);
}

function wp_insert_user(array $userdata): int
{
    $GLOBALS['__phpunit_inserted_users'][] = $userdata;
    $GLOBALS['__phpunit_users'][42] = new WP_User(
        [$userdata['role']],
        42,
        $userdata['user_email'],
        $userdata['user_login'],
        '',
        $userdata['user_pass']
    );

    return 42;
}

function wp_generate_password(int $length = 12, bool $special_chars = true, bool $extra_special_chars = false): string
{
    return 'random-password-' . $length;
}

function get_salesforce_access_token_donor_space_donor_space(): string
{
    return 'access-token';
}

function wp_remote_post(string $url, array $args = []): mixed
{
    $GLOBALS['__phpunit_sent_mails'][] = $args['body'];

    return $GLOBALS['__phpunit_mail_response'];
}

/**
 * Like WordPress, a password is checked against the stored hash; here the
 * "hash" is the password itself. Every check is recorded.
 */
function wp_check_password(string $password, string $hash, int|string $user_id = ''): bool
{
    $GLOBALS['__phpunit_password_checks'][] = $hash;

    return '' !== $hash && $password === $hash;
}

function wp_hash_password(string $password): string
{
    return 'hashed:' . $password;
}

function wp_hash(string $data, string $scheme = 'auth'): string
{
    return hash_hmac('md5', $data, 'test-salt');
}

