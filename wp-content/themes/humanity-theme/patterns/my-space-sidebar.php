<?php
/**
 * Title: My Space Sidebar
 * Slug: amnesty/my-space-sidebar
 */
?>

<div class="aif-mobile-header">
    <?php
    if (function_exists('amnesty_logo')) {
        amnesty_logo(home_url('/mon-espace/'));
    }
?>
    <div class="aif-mobile-header__actions">
        <?php if (function_exists('aif_my_space_search_is_available') && aif_my_space_search_is_available()) : ?>
            <button
                type="button"
                id="aif-my-space-search-toggle"
                class="aif-my-space-search-toggle"
                aria-expanded="false"
                aria-controls="aif-my-space-search-panel"
            >
                <span class="screen-reader-text">Ouvrir la recherche</span>
                <svg class="aif-my-space-search-toggle__open" aria-hidden="true" focusable="false" width="22" height="22" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path fill="currentColor" d="M21.5 23.25L13.625 15.375C13 15.875 12.2813 16.2708 11.4688 16.5625C10.6563 16.8542 9.79167 17 8.875 17C6.60417 17 4.6825 16.2133 3.11 14.64C1.5375 13.0667 0.750834 11.145 0.750001 8.875C0.749167 6.605 1.53583 4.68333 3.11 3.11C4.68417 1.53667 6.60583 0.75 8.875 0.75C11.1442 0.75 13.0663 1.53667 14.6413 3.11C16.2163 4.68333 17.0025 6.605 17 8.875C17 9.79167 16.8542 10.6562 16.5625 11.4688C16.2708 12.2812 15.875 13 15.375 13.625L23.25 21.5L21.5 23.25ZM8.875 14.5C10.4375 14.5 11.7658 13.9533 12.86 12.86C13.9542 11.7667 14.5008 10.4383 14.5 8.875C14.4992 7.31167 13.9525 5.98375 12.86 4.89125C11.7675 3.79875 10.4392 3.25167 8.875 3.25C7.31083 3.24833 5.98292 3.79542 4.89125 4.89125C3.79958 5.98708 3.2525 7.315 3.25 8.875C3.2475 10.435 3.79458 11.7633 4.89125 12.86C5.98792 13.9567 7.31583 14.5033 8.875 14.5Z"/>
                </svg>
                <svg class="aif-my-space-search-toggle__close" aria-hidden="true" focusable="false" width="22" height="22" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="square" d="M4 4l16 16M20 4L4 20"/>
                </svg>
            </button>
        <?php endif; ?>
        <button id="burger-toggle" class="burger-toggle" aria-label="Ouvrir le menu">
            <span></span>
            <span></span>
            <span></span>
        </button>
    </div>
    <?php if (function_exists('aif_my_space_search_is_available') && aif_my_space_search_is_available()) : ?>
        <div id="aif-my-space-search-panel" class="aif-my-space-search-panel" hidden>
            <?php get_template_part('partials/my-space/search-form', null, ['id' => 'aif-my-space-search-mobile', 'modifier' => 'mobile']); ?>
        </div>
    <?php endif; ?>
</div>

<div id="my-space-sidebar" class="aif-donor-space-sidebar">
    <div class="aif-donor-space-sidebar-header">
        <div class="aif-sidebar-top-row">
            <?php amnesty_logo(home_url('/mon-espace/')); ?>
            <button id="close-menu" class="close-menu" aria-label="Fermer le menu">&times;</button>
        </div>
        <h2 class="aif-donor-space-sidebar-title">Mon Espace</h2>
    </div>
    <ul class="aif-donor-space-sidebar-menu">
        <?php
    $is_member = false;

if (is_user_logged_in()) {
    $sf_member = get_query_var('aif_salesforce_member', null);

    if (is_object($sf_member) && !empty($sf_member->isMembre)) {
        $is_member = true;
    }
}

if ($is_member) {
    if (function_exists('amnesty_nav')) {
        amnesty_nav('my-space-member');
    }
} else {
    if (function_exists('amnesty_nav')) {
        amnesty_nav('my-space-non-member');
    }
}
?>
    </ul>
    <ul class="aif-donor-space-sidebar-footer">
        <?php
if (function_exists('amnesty_nav')) {
    amnesty_nav('my-account');
}
?>
    </ul>
</div>

<div id="mobile-menu-overlay" class="mobile-menu-overlay"></div>
