<?php

declare(strict_types=1);

if (!function_exists('amnesty_jetpack_search_post_type_badge_css')) {
    /**
     * Build the CSS that displays the content type in a badge
     *
     * @package Amnesty\Jetpack
     *
     * @return string
     */
    function amnesty_jetpack_search_post_type_badge_css(): string
    {
        $post_types = get_post_types(
            [
                'public'              => true,
                'exclude_from_search' => false,
            ],
            'objects'
        );
        $rules = [];

        foreach ($post_types as $post_type) {
            $label = apply_filters('amnesty_search_post_type_badge_label', $post_type->labels->singular_name, $post_type->name);
            if (!$label) {
                continue;
            }

            $label = addcslashes(wp_strip_all_tags((string) $label, true), '"\\');
            $rules[] = sprintf(
                '.jetpack-instant-search__search-result-expanded--%s .jetpack-instant-search__search-result-expanded__title::before{content:"%s"}',
                sanitize_html_class($post_type->name),
                $label
            );
        }
        return implode('', $rules);
    }
}

add_action(
    'wp_enqueue_scripts',
    function (): void {
        if (!wp_style_is('amnesty-theme', 'enqueued')) {
            return;
        }

        wp_add_inline_style('amnesty-theme', amnesty_jetpack_search_post_type_badge_css());
    },
    20
);
