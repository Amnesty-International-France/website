<?php

/**
 * Plugin Name: AIF - Sentry en production uniquement
 * Description: Désactive Sentry (erreurs PHP et JS, traces, profils) hors de l'environnement « production ».
 *
 * Le plugin WP Sentry Integration initialise son client PHP dès son chargement, avant le
 * thème : ce filtre doit donc vivre dans un mu-plugin, chargé avant les plugins, pour
 * couvrir aussi les erreurs levées pendant le chargement des plugins.
 *
 * Un DSN vide n'initialise aucun transport côté PHP et n'enqueue pas le SDK côté navigateur.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Environnement vu par Sentry, résolu comme le fait WP Sentry Integration :
 * la constante WP_SENTRY_ENV, sinon wp_get_environment_type().
 */
function aif_sentry_environment(): ?string
{
    $environment = defined('WP_SENTRY_ENV') ? WP_SENTRY_ENV : null;

    if (null === $environment && function_exists('wp_get_environment_type')) {
        $environment = wp_get_environment_type();
    }

    return null === $environment ? null : (string) $environment;
}

/**
 * Garde le DSN en production, le vide partout ailleurs.
 */
function aif_sentry_dsn_for_environment(mixed $dsn, ?string $environment): mixed
{
    return 'production' === $environment ? $dsn : '';
}

function aif_sentry_filter_dsn(mixed $dsn): mixed
{
    return aif_sentry_dsn_for_environment($dsn, aif_sentry_environment());
}

add_filter('wp_sentry_dsn', 'aif_sentry_filter_dsn');
add_filter('wp_sentry_public_dsn', 'aif_sentry_filter_dsn');
