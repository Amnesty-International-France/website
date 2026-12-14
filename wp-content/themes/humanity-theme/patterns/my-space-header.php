<?php

/**
 * Title: My Space header Pattern
 * Description: My Space header
 * Slug: amnesty/my-space-header
 * Inserter: no
 */

?>

<div class="aif-donor-space-content-header">
    <?php if (!is_page('mon-espace') || (function_exists('aif_is_my_space_search_page') && aif_is_my_space_search_page())) :?>
        <div class="yoast-breadcrumb-wrapper">
            <?php
            if (function_exists('yoast_breadcrumb')) {
                yoast_breadcrumb('<nav class="yoast-breadcrumb">', '</nav>');
            }
        ?>
        </div>
    <?php else :?>
        <div class="aif-homepage-title-wrapper">
            <h2 class="aif-homepage-title">Bienvenue sur votre espace</h2>
            <h3 class="aif-homepage-subtitle">sur l’espace des membres d’Amnesty International France</h3>
        </div>
    <?php endif;?>

    <?php if (function_exists('aif_my_space_search_is_available') && aif_my_space_search_is_available()) : ?>
        <?php get_template_part('partials/my-space/search-form', null, ['id' => 'aif-my-space-search-header', 'modifier' => 'header']); ?>
    <?php else : ?>
    <div class='custom-button-block right'>
        <a href="/" target="_blank" rel="noopener noreferrer" class="custom-button">
            <div class='content bg-yellow medium'>
                <div class="icon-container">
                    <svg
                        xmlns="http://www.w3.org/2000/svg"
                        fill="none"
                        viewBox="0 0 24 24"
                        strokeWidth="1.5"
                        stroke="currentColor"
                    >
                        <path strokeLinecap="round" strokeLinejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                    </svg>
                </div>
                <div class="button-label">AMNESTY.FR</div>
            </div>
        </a>
    </div>
    <?php endif; ?>
</div>
