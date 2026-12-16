<?php

/**
 * AIF-440: results page of the Mon espace search (/mon-espace/recherche/).
 *
 * Contents and documents are listed apart, 10 at a time; « En afficher plus »
 * reloads the page with 10 more in that section, without JavaScript. The
 * results are ordered by relevance, or by date with the "tri" links.
 */

// Safety net: auth_my_space() already keeps non-members out of this page.
if (!aif_my_space_search_is_available()) {
    wp_safe_redirect(home_url('/mon-espace/'));
    exit;
}

$aif_term    = aif_my_space_search_current_term();
$aif_sort    = aif_my_space_search_current_sort();
$aif_limits  = [
    'pages'     => aif_my_space_search_current_limit('pages'),
    'documents' => aif_my_space_search_current_limit('documents'),
];
$aif_results = aif_my_space_search($aif_term, $aif_limits['pages'], $aif_limits['documents'], $aif_sort);
// URL parameters of a results page: the default order stays out of the URL.
$aif_url_args = static fn (string $sort, array $limits = []): array => array_merge(
    ['q' => $aif_term],
    $sort !== array_key_first(AIF_MY_SPACE_SEARCH_SORTS) ? ['tri' => $sort] : [],
    $limits
);
$aif_total   = $aif_results['pages']['total'] + $aif_results['documents']['total'];
// French: singular for 0 and 1 ("0 page"), unlike the English rule of _n().
$aif_count_of = static fn (int $count, string $one, string $many): string => sprintf('%d %s', $count, $count > 1 ? $many : $one);
$aif_count    = sprintf(
    '%s : %s et %s',
    $aif_count_of($aif_total, 'résultat', 'résultats'),
    $aif_count_of($aif_results['pages']['total'], 'page', 'pages'),
    $aif_count_of($aif_results['documents']['total'], 'document', 'documents')
);

$aif_sections = [
    'pages'     => [
        'title' => 'Pages',
        'empty' => 'Aucune page ne correspond à votre recherche.',
    ],
    'documents' => [
        'title' => 'Documents',
        'empty' => 'Aucun document ne correspond à votre recherche.',
    ],
];

get_header();

?>
<div class="aif-donor-space-layout">
    <?php echo render_block(['blockName' => 'core/pattern', 'attrs' => ['slug' => 'amnesty/my-space-sidebar']]); ?>
    <main class="aif-donor-space-content">
        <?php echo render_block(['blockName' => 'core/pattern', 'attrs' => ['slug' => 'amnesty/my-space-header']]); ?>

        <section class="aif-my-space-search-results" aria-labelledby="aif-my-space-search-title">
            <h1 id="aif-my-space-search-title" class="aif-my-space-search-results__title">
                <?php if ($aif_term === '') : ?>
                    Recherche
                <?php else : ?>
                    Résultats pour « <?php echo esc_html($aif_term); ?> »
                <?php endif; ?>
            </h1>

            <?php if ($aif_term === '') : ?>
                <p class="aif-my-space-search-results__message">Saisissez un mot dans la recherche pour trouver une page ou un document de Mon espace.</p>
            <?php elseif ($aif_total === 0) : ?>
                <p class="aif-my-space-search-results__message" role="status">Aucun résultat ne correspond à votre recherche.</p>
            <?php else : ?>
                <div class="aif-my-space-search-results__toolbar">
                    <p class="aif-my-space-search-results__count" role="status"><?php echo esc_html($aif_count); ?></p>
                    <nav class="aif-my-space-search-results__sort" aria-label="Trier les résultats">
                        <span class="aif-my-space-search-results__sort-label" aria-hidden="true">Trier par :</span>
                        <ul class="aif-my-space-search-results__sort-list">
                            <?php foreach (AIF_MY_SPACE_SEARCH_SORTS as $aif_sort_key => $aif_sort_label) : ?>
                                <li>
                                    <a
                                        class="aif-my-space-search-results__sort-link"
                                        href="<?php echo esc_url(aif_my_space_search_url_for($aif_url_args($aif_sort_key))); ?>"
                                        <?php echo $aif_sort_key === $aif_sort ? 'aria-current="true"' : ''; ?>
                                    ><?php echo esc_html($aif_sort_label); ?></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </nav>
                </div>

                <?php foreach ($aif_sections as $aif_key => $aif_section) : ?>
                    <?php
                    $aif_group = $aif_results[$aif_key];
                    $aif_shown = count($aif_group['items']);
                    ?>
                    <section
                        id="aif-my-space-search-<?php echo esc_attr($aif_key); ?>"
                        class="aif-my-space-search-results__section"
                        aria-labelledby="aif-my-space-search-<?php echo esc_attr($aif_key); ?>-title"
                    >
                        <h2 id="aif-my-space-search-<?php echo esc_attr($aif_key); ?>-title" class="aif-my-space-search-results__section-title">
                            <?php echo esc_html($aif_section['title']); ?>
                            <span class="aif-my-space-search-results__section-count">(<?php echo (int) $aif_group['total']; ?>)</span>
                        </h2>

                        <?php if ($aif_shown === 0) : ?>
                            <p class="aif-my-space-search-results__empty"><?php echo esc_html($aif_section['empty']); ?></p>
                        <?php else : ?>
                            <ul class="aif-my-space-search-results__list">
                                <?php foreach ($aif_group['items'] as $aif_item) : ?>
                                    <?php $aif_locked = $aif_item['access_level'] !== 'public' && !is_user_logged_in(); ?>
                                    <li class="aif-my-space-search-result<?php echo $aif_locked ? ' is-locked' : ''; ?>">
                                        <div class="aif-my-space-search-result__body">
                                            <?php if ($aif_item['badges'] && !$aif_locked) : ?>
                                                <div class="aif-my-space-search-result__badges">
                                                    <?php foreach ($aif_item['badges'] as $aif_badge) : ?>
                                                        <span class="aif-my-space-search-result__badge"><?php echo esc_html($aif_badge); ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                            <h3 class="aif-my-space-search-result__title">
                                                <a href="<?php echo esc_url($aif_item['url']); ?>"<?php echo $aif_key === 'documents' ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html($aif_item['title']); ?><?php if ($aif_key === 'documents') : ?><span class="screen-reader-text"> (nouvel onglet)</span><?php endif; ?></a>
                                            </h3>
                                            <?php if ($aif_item['location']) : ?>
                                                <p class="aif-my-space-search-result__location">
                                                    <span class="screen-reader-text">Emplacement :</span>
                                                    <?php foreach ($aif_item['location'] as $aif_index => $aif_place) : ?>
                                                        <?php if ($aif_index > 0) : ?>
                                                            <span class="aif-my-space-search-result__separator" aria-hidden="true">›</span>
                                                        <?php endif; ?>
                                                        <span><?php echo esc_html($aif_place); ?></span>
                                                    <?php endforeach; ?>
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($aif_item['date'] && !$aif_locked) : ?>
                                                <p class="aif-my-space-search-result__date">
                                                    <?php if ($aif_item['date']['updated']) : ?>
                                                        Mis à jour le
                                                    <?php else : ?>
                                                        <span class="screen-reader-text">Publié le</span>
                                                    <?php endif; ?>
                                                    <time datetime="<?php echo esc_attr($aif_item['date']['iso']); ?>"><?php echo esc_html($aif_item['date']['label']); ?></time>
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($aif_locked) : ?>
                                                <p class="aif-my-space-search-result__lock">
                                                    <svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                                        <path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M6 11h12v10H6zM8 11V7a4 4 0 0 1 8 0v4"/>
                                                    </svg>
                                                    Réservé aux membres
                                                </p>
                                            <?php else : ?>
                                                <?php if ($aif_item['excerpt'] !== '') : ?>
                                                    <p class="aif-my-space-search-result__excerpt"><?php echo aif_my_space_search_highlight($aif_item['excerpt'], $aif_term); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by aif_my_space_search_highlight().?></p>
                                                <?php endif; ?>
                                                <?php if ($aif_item['file']) : ?>
                                                    <p class="aif-my-space-search-result__file">
                                                        <?php echo esc_html(trim($aif_item['file']['type'] . ' - ' . $aif_item['file']['size'], ' -')); ?>
                                                    </p>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($aif_item['image_id'] && !$aif_locked) : ?>
                                            <div class="aif-my-space-search-result__image">
                                                <?php echo wp_get_attachment_image($aif_item['image_id'], 'medium', false, ['alt' => '', 'loading' => 'lazy']); ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($aif_key === 'documents' && !$aif_locked) : ?>
                                            <a class="aif-my-space-search-result__download" href="<?php echo esc_url($aif_item['url']); ?>" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true">
                                                <svg aria-hidden="true" focusable="false" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                    <path d="M7 12L12 17M12 17L17 12M12 17V4M6 20H18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                                </svg>
                                            </a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <?php if ($aif_group['total'] > $aif_shown && $aif_limits[$aif_key] < AIF_MY_SPACE_SEARCH_MAX_RESULTS) : ?>
                                <?php
                                $aif_more_args            = $aif_url_args($aif_sort, $aif_limits);
                                $aif_more_args[$aif_key] += AIF_MY_SPACE_SEARCH_PER_PAGE;
                                ?>
                                <a
                                    class="aif-my-space-search-results__more"
                                    href="<?php echo esc_url(aif_my_space_search_url_for($aif_more_args) . '#aif-my-space-search-' . $aif_key); ?>"
                                >
                                    En afficher plus
                                </a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>
</div>
<?php

get_footer();
