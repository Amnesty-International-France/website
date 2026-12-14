<?php

/**
 * Plugin Name: AIF - Sentry sans dépréciations PHP
 * Description: N'envoie pas à Sentry les avertissements de dépréciation PHP (E_DEPRECATED, E_USER_DEPRECATED).
 *
 * Les dépréciations levées par les extensions tierces (PHP 8.5 : The Events Calendar, Yoast,
 * Nested Pages…) remplissaient le quota Sentry sans rien casser. Équivaut à retirer ces types
 * de WP_SENTRY_ERROR_TYPES, défini dans le wp-config.php du serveur, qui n'est pas versionné :
 *
 * - le filtre wp_sentry_options retire ces types des options du client PHP ; le SDK les relit
 *   à chaque erreur, mais le plugin n'applique ce filtre qu'à after_setup_theme ;
 * - le filtre wp_sentry_before_send écarte celles levées avant (chargement des extensions).
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

const AIF_SENTRY_IGNORED_ERROR_TYPES = E_DEPRECATED | E_USER_DEPRECATED;

/**
 * Types d'erreur PHP à capturer, sans les dépréciations.
 */
function aif_sentry_error_types_without_deprecations(int $error_types): int
{
    return $error_types & ~AIF_SENTRY_IGNORED_ERROR_TYPES;
}

/**
 * Vrai si l'exception est une dépréciation PHP convertie en ErrorException par le SDK.
 */
function aif_sentry_is_deprecation(mixed $exception): bool
{
    return $exception instanceof ErrorException
        && 0 !== ($exception->getSeverity() & AIF_SENTRY_IGNORED_ERROR_TYPES);
}

/**
 * @param \Sentry\Options $options
 */
function aif_sentry_filter_options(mixed $options): mixed
{
    if (is_object($options) && method_exists($options, 'getErrorTypes') && method_exists($options, 'setErrorTypes')) {
        $options->setErrorTypes(aif_sentry_error_types_without_deprecations((int) $options->getErrorTypes()));
    }

    return $options;
}

/**
 * @param \Sentry\Event|null     $event
 * @param \Sentry\EventHint|null $hint
 */
function aif_sentry_filter_before_send(mixed $event, mixed $hint = null): mixed
{
    $exception = is_object($hint) && property_exists($hint, 'exception') ? $hint->exception : null;

    return aif_sentry_is_deprecation($exception) ? null : $event;
}

add_filter('wp_sentry_options', 'aif_sentry_filter_options');
add_filter('wp_sentry_before_send', 'aif_sentry_filter_before_send', 10, 2);
