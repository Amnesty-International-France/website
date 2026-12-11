<?php

declare(strict_types=1);

if (!function_exists('esc_attr')) {
    function esc_attr(mixed $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('esc_html')) {
    function esc_html(mixed $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('_e')) {
    function _e(string $text, string $domain = 'default'): void
    {
        echo $text;
    }
}

if (!function_exists('aif_include_partial')) {
    /**
     * Records each call in $GLOBALS['__phpunit_partials'] as [$name, $args].
     */
    function aif_include_partial(string $name, array $args = []): void
    {
        $GLOBALS['__phpunit_partials'][] = [$name, $args];
    }
}

if (!function_exists('sanitize_key')) {
    // Like WordPress: '' for a non-scalar, such as an array from `?key[]=`.
    function sanitize_key(mixed $key): string
    {
        return is_scalar($key) ? (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)) : '';
    }
}

if (!function_exists('get_theme_file_path')) {
    function get_theme_file_path(string $file): string
    {
        return dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/' . ltrim($file, '/');
    }
}

if (!function_exists('get_page_by_path')) {
    function get_page_by_path(string $path): object
    {
        return (object) ['ID' => 1, 'post_name' => $path];
    }
}

if (!function_exists('wp_nonce_field')) {
    function wp_nonce_field(int|string $action = -1, string $name = '_wpnonce'): void
    {
    }
}

if (!function_exists('has_post_thumbnail')) {
    function has_post_thumbnail(): bool
    {
        return false;
    }
}

if (!function_exists('has_block')) {
    function has_block(string $block_name): bool
    {
        return false;
    }
}

if (!function_exists('get_the_title')) {
    /**
     * Tests seed titles via $GLOBALS['__phpunit_post_titles'][$post_id].
     */
    function get_the_title(int $post_id = 0): string
    {
        return $GLOBALS['__phpunit_post_titles'][$post_id] ?? 'FRANCE';
    }
}

if (!function_exists('aif_turnstile_site_key')) {
    /** Empty for a switchable form when a test sets $GLOBALS['__phpunit_turnstile_enabled'] to false. */
    function aif_turnstile_site_key(bool $switchable = false): string
    {
        return $switchable && false === ($GLOBALS['__phpunit_turnstile_enabled'] ?? true) ? '' : 'site-key';
    }
}

if (!function_exists('aif_turnstile_widget')) {
    /** A widget holding only the site key; the real markup is tested in tests/Turnstile. */
    function aif_turnstile_widget(bool $switchable = false, bool $interaction_only = false): string
    {
        $site_key = aif_turnstile_site_key($switchable);

        return '' === $site_key ? '' : '<div class="cf-turnstile" data-sitekey="' . $site_key . '"></div>';
    }
}

if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        return false;
    }
}

if (!function_exists('get_local_user')) {
    function get_local_user(string $email): mixed
    {
        $GLOBALS['__phpunit_signer_lookups'][] = $email;

        return $GLOBALS['__phpunit_local_users'][$email] ?? false;
    }
}

if (!function_exists('get_salesforce_user_with_email')) {
    function get_salesforce_user_with_email(string $email): mixed
    {
        $GLOBALS['__phpunit_signer_lookups'][] = $email;

        return ['totalSize' => 0];
    }
}

if (!function_exists('amnesty_is_petition_not_expired')) {
    /**
     * Open unless a test lists the petition in $GLOBALS['__phpunit_closed_petitions'].
     * The end-date rule itself is tested in tests/Petitions/PetitionEndDateTest.php.
     */
    function amnesty_is_petition_not_expired(int $petition_id): bool
    {
        return !in_array($petition_id, $GLOBALS['__phpunit_closed_petitions'] ?? [], true);
    }
}

if (!function_exists('get_template_directory')) {
    function get_template_directory(): string
    {
        return $GLOBALS['__phpunit_template_directory'];
    }
}
