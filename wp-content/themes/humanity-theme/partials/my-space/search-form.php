<?php

/**
 * AIF-440: search form of Mon espace (header on desktop, black bar on mobile).
 *
 * @var array{id?: string, modifier?: string} $args
 */

$aif_search_id       = sanitize_html_class($args['id'] ?? 'aif-my-space-search');
$aif_search_modifier = sanitize_html_class($args['modifier'] ?? 'header');
$aif_search_term     = aif_is_my_space_search_page() ? aif_my_space_search_current_term() : '';

?>
<form
    class="aif-my-space-search aif-my-space-search--<?php echo esc_attr($aif_search_modifier); ?>"
    role="search"
    method="get"
    action="<?php echo esc_url(aif_my_space_search_url_for()); ?>"
>
    <label class="screen-reader-text" for="<?php echo esc_attr($aif_search_id); ?>">Rechercher dans Mon espace</label>
    <input
        type="search"
        id="<?php echo esc_attr($aif_search_id); ?>"
        class="aif-my-space-search__input"
        name="q"
        value="<?php echo esc_attr($aif_search_term); ?>"
        placeholder="Rechercher dans Mon espace"
        maxlength="<?php echo (int) AIF_MY_SPACE_SEARCH_TERM_MAX_LENGTH; ?>"
        autocomplete="off"
        required
    >
    <button type="submit" class="aif-my-space-search__submit">
        <span class="screen-reader-text">Rechercher</span>
        <svg aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path fill="currentColor" d="M21.5 23.25L13.625 15.375C13 15.875 12.2813 16.2708 11.4688 16.5625C10.6563 16.8542 9.79167 17 8.875 17C6.60417 17 4.6825 16.2133 3.11 14.64C1.5375 13.0667 0.750834 11.145 0.750001 8.875C0.749167 6.605 1.53583 4.68333 3.11 3.11C4.68417 1.53667 6.60583 0.75 8.875 0.75C11.1442 0.75 13.0663 1.53667 14.6413 3.11C16.2163 4.68333 17.0025 6.605 17 8.875C17 9.79167 16.8542 10.6562 16.5625 11.4688C16.2708 12.2812 15.875 13 15.375 13.625L23.25 21.5L21.5 23.25ZM8.875 14.5C10.4375 14.5 11.7658 13.9533 12.86 12.86C13.9542 11.7667 14.5008 10.4383 14.5 8.875C14.4992 7.31167 13.9525 5.98375 12.86 4.89125C11.7675 3.79875 10.4392 3.25167 8.875 3.25C7.31083 3.24833 5.98292 3.79542 4.89125 4.89125C3.79958 5.98708 3.2525 7.315 3.25 8.875C3.2475 10.435 3.79458 11.7633 4.89125 12.86C5.98792 13.9567 7.31583 14.5033 8.875 14.5Z"/>
        </svg>
    </button>
</form>
