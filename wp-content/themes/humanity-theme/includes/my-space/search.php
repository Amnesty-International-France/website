<?php

declare(strict_types=1);

/**
 * AIF-440: full-text search of Mon espace.
 *
 * Two groups of results, each from its own WP_Query:
 * - contents: the pages under "mon-espace", Mon espace news, trainings and the
 *   petitions listed in Mon espace, searched on title and text;
 * - documents: the private documents, searched on title and Extrait.
 *
 * Neither group goes through WordPress' "s" search: the theme narrows every
 * "s" search to the title (search_by_title_only in
 * includes/features/search/class-search-filters.php), and the shared
 * posts_search filter of includes/post-types/document.php does the same for
 * documents, which the Ressources searches rely on. Both groups use their own
 * query vars and posts_where clause instead.
 */

const AIF_MY_SPACE_SEARCH_PER_PAGE = 10;
const AIF_MY_SPACE_SEARCH_MAX_RESULTS = 200;
const AIF_MY_SPACE_SEARCH_QUERY_VAR = 'aif_my_space_search';
const AIF_MY_SPACE_SEARCH_MAX_WORDS = 10;

/** Post types searched in the contents group, with their badge label. */
const AIF_MY_SPACE_SEARCH_CONTENT_TYPES = [
    'page'                 => 'Page',
    'actualities-my-space' => 'Actualité',
    'training'             => 'Formation',
    'petition'             => 'Pétition',
];

/** Taxonomies giving a document its category, in order of precedence. */
const AIF_MY_SPACE_SEARCH_DOCUMENT_TAXONOMIES = [
    'document_militant_type',
    'document_democratic_type',
    'document_instance_type',
    'document_type',
];

/**
 * Pages of Mon espace left out of the search: opening "se-deconnecter" logs
 * the member out (page-se-deconnecter.php), a search result must not.
 */
const AIF_MY_SPACE_SEARCH_EXCLUDED_PAGES = [
    'se-deconnecter',
];

/**
 * Orders of the results, from the "tri" URL parameter, as the public search
 * offers them. The first one is the default.
 */
const AIF_MY_SPACE_SEARCH_SORTS = [
    'pertinence' => 'Pertinence',
    'recent'     => 'Plus récent',
    'ancien'     => 'Plus ancien',
];

/** Access level carried by every result while Mon espace is reserved to members. */
const AIF_MY_SPACE_SEARCH_ACCESS_MEMBER = 'member';

if (!function_exists('aif_my_space_search_limit')) {
    /**
     * Number of results to show in a group, from the "pages" or "documents"
     * URL parameter: a multiple of 10, at least 10, at most 200.
     */
    function aif_my_space_search_limit(mixed $raw): int
    {
        $limit = is_numeric($raw) ? (int) $raw : 0;
        $limit = (int) (ceil($limit / AIF_MY_SPACE_SEARCH_PER_PAGE) * AIF_MY_SPACE_SEARCH_PER_PAGE);

        return max(AIF_MY_SPACE_SEARCH_PER_PAGE, min(AIF_MY_SPACE_SEARCH_MAX_RESULTS, $limit));
    }
}

if (!function_exists('aif_my_space_search_sort')) {
    /**
     * Order of the results, from the "tri" URL parameter: "pertinence" unless
     * it names another known order.
     */
    function aif_my_space_search_sort(mixed $raw): string
    {
        return is_string($raw) && isset(AIF_MY_SPACE_SEARCH_SORTS[$raw]) ? $raw : array_key_first(AIF_MY_SPACE_SEARCH_SORTS);
    }
}

if (!function_exists('aif_my_space_search_page_ids')) {
    /**
     * IDs of the pages of Mon espace: "mon-espace" and all its descendants,
     * but the excluded ones.
     *
     * @return int[]
     */
    function aif_my_space_search_page_ids(): array
    {
        $root = get_page_by_path('mon-espace');
        if (!$root) {
            return [];
        }

        $children = get_pages(
            [
                'child_of'    => $root->ID,
                'post_status' => 'publish',
            ]
        );

        $children = array_filter($children ?: [], 'aif_my_space_search_is_searchable_page');

        return array_merge([(int) $root->ID], array_map(static fn ($page) => (int) $page->ID, array_values($children)));
    }
}

if (!function_exists('aif_my_space_search_is_searchable_page')) {
    /**
     * Whether a page of Mon espace may appear in the results.
     */
    function aif_my_space_search_is_searchable_page(object $page): bool
    {
        return !in_array((string) ($page->post_name ?? ''), AIF_MY_SPACE_SEARCH_EXCLUDED_PAGES, true);
    }
}

if (!function_exists('aif_my_space_search_query_args')) {
    /**
     * WP_Query arguments of a search group.
     *
     * Both groups are ordered by date, the most recent first unless the order
     * is "ancien": the date of a page is its last update
     * (aif_my_space_search_orderby()). With "pertinence", it orders them by its
     * relevance score first.
     *
     * @param string $group 'contents' or 'documents'
     *
     * @return array<string,mixed>
     */
    function aif_my_space_search_query_args(string $term, string $group, int $limit, string $sort = 'pertinence'): array
    {
        $sort = aif_my_space_search_sort($sort);
        $args = [
            'post_status'                 => 'publish',
            'posts_per_page'              => $limit,
            'ignore_sticky_posts'         => true,
            'no_found_rows'               => false,
            'aif_my_space_search_term'    => $term,
            'aif_my_space_search_sort'    => $sort,
            AIF_MY_SPACE_SEARCH_QUERY_VAR => $group,
            'orderby'                     => 'date',
            'order'                       => $sort === 'ancien' ? 'ASC' : 'DESC',
        ];

        if ($group === 'documents') {
            return $args + [
                'post_type'                  => 'document',
                'meta_query'                 => [
                    [
                        'key'   => 'document_private',
                        'value' => '1',
                    ],
                ],
            ];
        }

        return $args + [
            'post_type'                    => array_keys(AIF_MY_SPACE_SEARCH_CONTENT_TYPES),
            'aif_my_space_search_page_ids' => aif_my_space_search_page_ids(),
        ];
    }
}

if (!function_exists('aif_my_space_search_where')) {
    /**
     * posts_where filter restricting a search group to Mon espace.
     *
     * Each word matches in its singular and plural forms
     * (aif_my_space_search_match_sql()).
     *
     * - contents: every word of the term in the title, text or excerpt, in
     *   the title alone for a content protected by a password; pages
     *   of Mon espace only (never the public site), Mon espace news, trainings,
     *   and the petitions still running (as listed in Mon espace);
     * - documents: every word of the term in the title or Extrait
     *   (post_excerpt), never the text of the file.
     *
     * @param WP_Query $query
     */
    function aif_my_space_search_where(string $where, object $query): string
    {
        global $wpdb;

        $group = $query->get(AIF_MY_SPACE_SEARCH_QUERY_VAR);

        if ($group === 'documents') {
            $words = [];
            foreach (aif_my_space_search_terms((string) $query->get('aif_my_space_search_term')) as $stem => $word) {
                // PHP turns a numeric array key ("2026") into an int.
                $stem    = (string) $stem;
                $words[] = '(' . aif_my_space_search_match_sql("{$wpdb->posts}.post_title", $stem, $word)
                    . ' OR ' . aif_my_space_search_match_sql("{$wpdb->posts}.post_excerpt", $stem, $word) . ')';
            }

            return $where . ' AND (' . ($words ? implode(' AND ', $words) : '0 = 1') . ')';
        }

        if ($group !== 'contents') {
            return $where;
        }

        $page_ids = array_filter(array_map('intval', (array) $query->get('aif_my_space_search_page_ids')));
        $pages    = $page_ids
            ? "({$wpdb->posts}.post_type = 'page' AND {$wpdb->posts}.ID IN (" . implode(',', $page_ids) . '))'
            : '0 = 1';

        $petitions = $wpdb->prepare(
            "({$wpdb->posts}.post_type = 'petition' AND EXISTS (
                SELECT 1 FROM {$wpdb->postmeta} aif_pm
                WHERE aif_pm.post_id = {$wpdb->posts}.ID
                AND aif_pm.meta_key = 'date_de_fin'
                AND CAST(aif_pm.meta_value AS DATE) >= %s
            ))",
            current_time('Y-m-d')
        );

        // The text and excerpt of a content protected by a password stay hidden.
        $words = [];
        foreach (aif_my_space_search_terms((string) $query->get('aif_my_space_search_term')) as $stem => $word) {
            $stem    = (string) $stem;
            $words[] = '(' . aif_my_space_search_match_sql("{$wpdb->posts}.post_title", $stem, $word)
                . " OR ({$wpdb->posts}.post_password = '' AND ("
                . aif_my_space_search_match_sql("{$wpdb->posts}.post_content", $stem, $word)
                . ' OR ' . aif_my_space_search_match_sql("{$wpdb->posts}.post_excerpt", $stem, $word) . ')))';
        }
        $text = $words ? implode(' AND ', $words) : '0 = 1';

        return $where . " AND ({$text}) AND ({$pages} OR {$wpdb->posts}.post_type IN ('actualities-my-space', 'training') OR {$petitions})";
    }
}

if (!function_exists('aif_my_space_search_words')) {
    /**
     * Words of a search term, as WordPress splits them: at most 10, quotes removed.
     *
     * @return string[]
     */
    function aif_my_space_search_words(string $term): array
    {
        $words = preg_split('/\s+/u', trim(str_replace('"', ' ', $term))) ?: [];

        return array_slice(array_values(array_unique(array_filter($words, static fn ($word) => $word !== ''))), 0, AIF_MY_SPACE_SEARCH_MAX_WORDS);
    }
}

if (!function_exists('aif_my_space_search_stem')) {
    /**
     * Root of a search word, lowercase and without its plural mark, so that
     * "discriminations" also finds "discrimination" or "non-discrimination".
     * A final "s" or "x" is dropped from a word of more than 4 letters; the
     * root only matches at the end of a word (aif_my_space_search_match_sql()),
     * so that "temps" does not find "contemporain".
     */
    function aif_my_space_search_stem(string $word): string
    {
        $word = mb_strtolower($word, 'UTF-8');

        return mb_strlen($word, 'UTF-8') > 4 && preg_match('/[sx]$/u', $word) ? mb_substr($word, 0, -1, 'UTF-8') : $word;
    }
}

if (!function_exists('aif_my_space_search_stems')) {
    /**
     * Roots of the words of a search term.
     *
     * @return string[]
     */
    function aif_my_space_search_stems(string $term): array
    {
        return array_map('strval', array_keys(aif_my_space_search_terms($term)));
    }
}

if (!function_exists('aif_my_space_search_terms')) {
    /**
     * Words of a search term, lowercase, by their root: the root is the word
     * itself unless it lost its plural mark ("discrimination" =>
     * "discriminations"). A word typed both ways is kept whole ("droit").
     *
     * PHP turns a numeric root ("2026") into an int key: cast it before use.
     *
     * @return array<int|string,string>
     */
    function aif_my_space_search_terms(string $term): array
    {
        $terms = [];
        foreach (aif_my_space_search_words($term) as $word) {
            $word = mb_strtolower($word, 'UTF-8');
            $stem = aif_my_space_search_stem($word);
            if (($terms[$stem] ?? null) !== $stem) {
                $terms[$stem] = $word;
            }
        }

        return $terms;
    }
}

if (!function_exists('aif_my_space_search_stem_sql_regex')) {
    /**
     * SQL regex (MySQL 8 and MariaDB) of a root at the end of a word, with or
     * without its plural mark: "discrimination" in "non-discrimination" or
     * "discriminations", not "temp" in "contemporain" or "tempête".
     */
    function aif_my_space_search_stem_sql_regex(string $stem): string
    {
        return preg_quote($stem) . '(?=[sx]?(?![[:alnum:]]))';
    }
}

if (!function_exists('aif_my_space_search_match_sql')) {
    /**
     * SQL condition of a column holding a word of the term: the word itself
     * anywhere, as WordPress searches, or its root at the end of a word.
     */
    function aif_my_space_search_match_sql(string $column, string $stem, string $word): string
    {
        global $wpdb;

        $like = $wpdb->prepare("{$column} LIKE %s", '%' . $wpdb->esc_like($word) . '%');

        return $stem === $word ? $like : '(' . $like . $wpdb->prepare(" OR {$column} REGEXP %s", aif_my_space_search_stem_sql_regex($stem)) . ')';
    }
}

/** Stems of at most this many letters only match a whole word, so that "de" does not mark "demande". */
const AIF_MY_SPACE_SEARCH_SHORT_STEM = 3;

/** Weights of the relevance score: where a word is found counts more than how often. */
const AIF_MY_SPACE_SEARCH_SCORE_TERM_IN_TITLE = 20;
const AIF_MY_SPACE_SEARCH_SCORE_WORD_IN_TITLE = 10;
const AIF_MY_SPACE_SEARCH_SCORE_WORD_IN_EXCERPT = 3;
/**
 * At most this many occurrences of a word in the text count, so that a long
 * page does not win on its length, nor on the word in its markup alone (block
 * attributes, image names): the text weighs less than the excerpt.
 */
const AIF_MY_SPACE_SEARCH_SCORE_MAX_OCCURRENCES = 2;

if (!function_exists('aif_my_space_search_orderby')) {
    /**
     * posts_orderby filter of both groups, ordered by relevance: a score
     * where the whole term in the title weighs most, then each word in the
     * title, then in the excerpt, then, for the contents, how often it
     * appears in the text (up to 2 times, words of more than 3 letters
     * only); the most recent first among equal scores. Only the title of a
     * content protected by a password counts. The "recent" and "ancien"
     * orders keep the date order alone.
     *
     * The date of a page is its last update, as the results show it
     * (aif_my_space_search_date()).
     *
     * @param WP_Query $query
     */
    function aif_my_space_search_orderby(string $orderby, object $query): string
    {
        global $wpdb;

        if (!in_array($query->get(AIF_MY_SPACE_SEARCH_QUERY_VAR), ['contents', 'documents'], true)) {
            return $orderby;
        }

        if ($query->get(AIF_MY_SPACE_SEARCH_QUERY_VAR) === 'contents') {
            $orderby = str_replace(
                "{$wpdb->posts}.post_date",
                "(CASE WHEN {$wpdb->posts}.post_type = 'page' THEN {$wpdb->posts}.post_modified ELSE {$wpdb->posts}.post_date END)",
                $orderby
            );
        }

        if (aif_my_space_search_sort($query->get('aif_my_space_search_sort')) !== 'pertinence') {
            return $orderby;
        }

        // The words joined by a single space, as the title shows them: no quotes nor repeated spaces.
        $term  = implode(' ', aif_my_space_search_words((string) $query->get('aif_my_space_search_term')));
        $score = [
            $wpdb->prepare(
                "({$wpdb->posts}.post_title LIKE %s) * %d",
                '%' . $wpdb->esc_like($term) . '%',
                AIF_MY_SPACE_SEARCH_SCORE_TERM_IN_TITLE
            ),
        ];

        $contents = $query->get(AIF_MY_SPACE_SEARCH_QUERY_VAR) === 'contents';
        $visible  = "{$wpdb->posts}.post_password = ''";

        foreach (aif_my_space_search_terms($term) as $stem => $word) {
            $stem    = (string) $stem;
            $score[] = '(' . aif_my_space_search_match_sql("{$wpdb->posts}.post_title", $stem, $word) . ') * ' . AIF_MY_SPACE_SEARCH_SCORE_WORD_IN_TITLE
                . " + ({$visible} AND " . aif_my_space_search_match_sql("{$wpdb->posts}.post_excerpt", $stem, $word) . ') * ' . AIF_MY_SPACE_SEARCH_SCORE_WORD_IN_EXCERPT;

            // Documents are not searched in their text; a short word is often part of another ("loi" in "emploi").
            if (!$contents || mb_strlen($stem, 'UTF-8') <= AIF_MY_SPACE_SEARCH_SHORT_STEM) {
                continue;
            }
            $removed = $stem === $word
                ? $wpdb->prepare("REPLACE(LOWER({$wpdb->posts}.post_content), %s, '')", $word)
                : $wpdb->prepare("REGEXP_REPLACE(LOWER({$wpdb->posts}.post_content), %s, '')", aif_my_space_search_stem_sql_regex($stem));
            $score[] = "({$visible}) * LEAST(" . AIF_MY_SPACE_SEARCH_SCORE_MAX_OCCURRENCES
                . ", (CHAR_LENGTH({$wpdb->posts}.post_content) - CHAR_LENGTH({$removed})) / " . mb_strlen($stem, 'UTF-8') . ')';
        }

        return '(' . implode(' + ', $score) . ') DESC, ' . $orderby;
    }
}

if (!function_exists('aif_my_space_search_plain_text')) {
    /**
     * Visible text of a content: without its block comments, tags and
     * shortcodes, on a single line.
     */
    function aif_my_space_search_plain_text(string $content): string
    {
        $content = preg_replace('/<!--.*?-->/s', ' ', $content) ?? '';
        if (function_exists('strip_shortcodes')) {
            $content = strip_shortcodes($content);
        }
        $content = html_entity_decode(wp_strip_all_tags($content), ENT_QUOTES, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $content) ?? '');
    }
}

if (!function_exists('aif_my_space_search_word_regex')) {
    /**
     * Regex, without delimiters, of the words found by a word of the term,
     * whole: a word starting with it ("droit" finds "droits", "climat"
     * finds "climatique"), or ending with its root ("discrimination" for
     * "discriminations"), or equal to a short word and its plural ("de",
     * "des"). With $inside, the part of a word holding it ("bus" in "abus").
     */
    function aif_my_space_search_word_regex(string $stem, string $word, bool $inside = false): string
    {
        $end = '[sx]?(?![\p{L}\p{N}])';
        if ($inside) {
            return $stem === $word ? preg_quote($word, '/') : '(?:' . preg_quote($word, '/') . '|' . preg_quote($stem, '/') . '(?=' . $end . '))';
        }
        if (mb_strlen($stem, 'UTF-8') <= AIF_MY_SPACE_SEARCH_SHORT_STEM) {
            return '(?<![\p{L}\p{N}])' . preg_quote($stem, '/') . $end;
        }
        $regex = preg_quote($word, '/') . '[\p{L}\p{N}]*';

        return '(?<![\p{L}\p{N}])' . ($stem === $word ? $regex : '(?:' . $regex . '|' . preg_quote($stem, '/') . $end . ')');
    }
}

if (!function_exists('aif_my_space_search_longest_first')) {
    /**
     * Words of the term by their root, the longest first, so that a word is
     * not cut by a shorter one it contains.
     *
     * @return array<string,string>
     */
    function aif_my_space_search_longest_first(string $term): array
    {
        $terms = aif_my_space_search_terms($term);
        uksort($terms, static fn ($a, $b): int => mb_strlen((string) $b, 'UTF-8') <=> mb_strlen((string) $a, 'UTF-8'));

        return $terms;
    }
}

/** Characters shown before and after the word found, in a content's snippet. */
const AIF_MY_SPACE_SEARCH_SNIPPET_BEFORE = 80;
const AIF_MY_SPACE_SEARCH_SNIPPET_AFTER = 160;

if (!function_exists('aif_my_space_search_snippet')) {
    /**
     * Passage of a content around the longest word of the term it holds, from
     * its excerpt, else from its text, so that the member sees why it is a
     * result: a word that starts there, else a part of a word. Empty when
     * neither shows the word (it sits in the title alone, or in hidden markup),
     * and for a content protected by a password, whose text stays hidden.
     */
    function aif_my_space_search_snippet(object $post, string $term): string
    {
        if (!aif_my_space_search_terms($term) || (string) ($post->post_password ?? '') !== '') {
            return '';
        }

        foreach ([(string) ($post->post_excerpt ?? ''), (string) ($post->post_content ?? '')] as $source) {
            $text = aif_my_space_search_plain_text($source);
            $at   = aif_my_space_search_word_position($text, $term);
            if ($at === null) {
                continue;
            }

            $length = mb_strlen($text, 'UTF-8');
            $start  = max(0, $at - AIF_MY_SPACE_SEARCH_SNIPPET_BEFORE);
            $end    = min($length, $at + AIF_MY_SPACE_SEARCH_SNIPPET_AFTER);
            // Cut on whole words.
            if ($start > 0) {
                $space = mb_strpos($text, ' ', $start - 1, 'UTF-8');
                $start = $space !== false && $space < $at ? $space + 1 : $start;
            }
            if ($end < $length) {
                $space = mb_strrpos(mb_substr($text, 0, $end, 'UTF-8'), ' ', 0, 'UTF-8');
                $end   = $space !== false && $space > $at ? $space : $end;
            }

            return ($start > 0 ? '… ' : '') . mb_substr($text, $start, $end - $start, 'UTF-8') . ($end < $length ? ' …' : '');
        }

        return '';
    }
}

if (!function_exists('aif_my_space_search_word_position')) {
    /**
     * Position, in characters, of the longest word of the term found in a
     * text: a whole word (aif_my_space_search_word_regex()), else the part of
     * a word holding it. Null when the text holds none.
     */
    function aif_my_space_search_word_position(string $text, string $term): ?int
    {
        $terms = aif_my_space_search_longest_first($term);
        foreach ([false, true] as $inside) {
            foreach ($terms as $stem => $word) {
                if (preg_match('/' . aif_my_space_search_word_regex((string) $stem, $word, $inside) . '/iu', $text, $match, PREG_OFFSET_CAPTURE)) {
                    return mb_strlen(substr($text, 0, $match[0][1]), 'UTF-8');
                }
            }
        }

        return null;
    }
}

if (!function_exists('aif_my_space_search_highlight')) {
    /**
     * HTML of a text, escaped, with the words of the term in <mark>: whole
     * (aif_my_space_search_word_regex()), or the part of a word holding one
     * when the text has it in no other way, as the snippet shows it.
     */
    function aif_my_space_search_highlight(string $text, string $term): string
    {
        $terms = aif_my_space_search_longest_first($term);
        if (!$terms) {
            return esc_html($text);
        }

        $regexes = [];
        foreach ($terms as $stem => $word) {
            $regex     = aif_my_space_search_word_regex((string) $stem, $word);
            $regexes[] = preg_match('/' . $regex . '/iu', $text) ? $regex : aif_my_space_search_word_regex((string) $stem, $word, true);
        }
        $pattern = '/(' . implode('|', $regexes) . ')/iu';
        $parts   = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        $html = '';
        foreach ($parts as $index => $part) {
            $html .= $index % 2 === 1 ? '<mark>' . esc_html($part) . '</mark>' : esc_html($part);
        }

        return $html;
    }
}

add_filter('posts_orderby', 'aif_my_space_search_orderby', 10, 2);

add_filter('posts_where', 'aif_my_space_search_where', 10, 2);

/**
 * Pages giving the location of a training, a petition or an actuality in
 * Mon espace, under the result's title (same trail as their breadcrumb).
 */
const AIF_MY_SPACE_SEARCH_LOCATIONS = [
    'training'             => ['mon-espace/boite-a-outils', 'mon-espace/boite-a-outils/se-former'],
    'petition'             => ['mon-espace/agir-et-se-mobiliser', 'mon-espace/agir-et-se-mobiliser/nos-petitions'],
    'actualities-my-space' => ['mon-espace/actualites'],
];

if (!function_exists('aif_my_space_search_badges')) {
    /**
     * Badges shown above a result's title: its type, or the categories of a
     * document (none when it has no category, as on the Ressources pages).
     *
     * @return list<string>
     */
    function aif_my_space_search_badges(object $post): array
    {
        if ($post->post_type === 'document') {
            $badges = [];
            foreach (AIF_MY_SPACE_SEARCH_DOCUMENT_TAXONOMIES as $taxonomy) {
                $terms = get_the_terms((int) $post->ID, $taxonomy);
                foreach (is_array($terms) ? $terms : [] as $term) {
                    $badges[] = (string) $term->name;
                }
            }

            return array_values(array_unique($badges));
        }

        $label = (string) apply_filters(
            'amnesty_search_post_type_badge_label',
            AIF_MY_SPACE_SEARCH_CONTENT_TYPES[$post->post_type] ?? '',
            $post->post_type
        );

        return $label === '' ? [] : [$label];
    }
}

if (!function_exists('aif_my_space_search_location')) {
    /**
     * Where a content sits in Mon espace, below Mon espace itself: the parent
     * pages of a page, or the list page of a training, a petition or an actuality.
     *
     * @return list<string>
     */
    function aif_my_space_search_location(object $post): array
    {
        if ($post->post_type === 'page') {
            $root     = get_page_by_path('mon-espace');
            $root_id  = $root ? (int) $root->ID : 0;
            $location = [];
            foreach (array_reverse(get_post_ancestors((int) $post->ID)) as $ancestor_id) {
                if ((int) $ancestor_id !== $root_id) {
                    $location[] = html_entity_decode(wp_strip_all_tags(get_the_title((int) $ancestor_id)), ENT_QUOTES, 'UTF-8');
                }
            }

            return $location;
        }

        $location = [];
        foreach (AIF_MY_SPACE_SEARCH_LOCATIONS[$post->post_type] ?? [] as $path) {
            $page = get_page_by_path($path);
            if ($page) {
                $location[] = html_entity_decode(wp_strip_all_tags(get_the_title((int) $page->ID)), ENT_QUOTES, 'UTF-8');
            }
        }

        return $location;
    }
}

if (!function_exists('aif_my_space_search_file')) {
    /**
     * Type and size of a document's file, as the Ressources pages show them.
     *
     * @return array{type:string,size:string}|null
     */
    function aif_my_space_search_file(object $post): ?array
    {
        if ($post->post_type !== 'document' || !function_exists('get_field')) {
            return null;
        }

        $file = get_field('upload_du_document', (int) $post->ID);
        if (!is_array($file) || empty($file['filesize'])) {
            return null;
        }

        return [
            'type' => strtoupper((string) ($file['subtype'] ?? '')),
            'size' => (string) size_format((int) $file['filesize'], 1),
        ];
    }
}

if (!function_exists('aif_my_space_search_date')) {
    /**
     * Date of a result, so that every result shows one: the publication date,
     * as the public search shows it, or the date of the last update for a
     * page. The sections of Mon espace are fixed pages: their publication
     * date means nothing to a member, their last update does.
     *
     * @return array{iso:string,label:string,updated:bool}|null
     */
    function aif_my_space_search_date(object $post): ?array
    {
        $updated = $post->post_type === 'page';
        $date    = (string) ($updated ? ($post->post_modified ?? '') : ($post->post_date ?? ''));
        if ($date === '' || str_starts_with($date, '0000-00-00')) {
            return null;
        }

        return [
            'iso'     => (string) mysql2date('Y-m-d', $date),
            'label'   => (string) mysql2date('j F Y', $date),
            'updated' => $updated,
        ];
    }
}

if (!function_exists('aif_my_space_search_image_id')) {
    /**
     * Main image of a content, shown on the right of the result. None for a
     * document, which shows its download icon there.
     */
    function aif_my_space_search_image_id(object $post): int
    {
        return $post->post_type === 'document' ? 0 : (int) get_post_thumbnail_id((int) $post->ID);
    }
}

if (!function_exists('aif_my_space_search_url')) {
    /**
     * URL of a result. Trainings and petitions open in Mon espace, not on the public site.
     */
    function aif_my_space_search_url(object $post): string
    {
        if ($post->post_type === 'training') {
            return home_url('/mon-espace/boite-a-outils/militants-se-former/' . $post->post_name . '/');
        }

        if ($post->post_type === 'petition') {
            return home_url('/mon-espace/agir-et-se-mobiliser/nos-petitions/' . $post->post_name . '/');
        }

        return (string) get_permalink((int) $post->ID);
    }
}

if (!function_exists('aif_my_space_search_result')) {
    /**
     * A result as the results page displays it.
     *
     * The excerpt is a document's Extrait, or the passage of a content where
     * the term appears (aif_my_space_search_snippet()).
     *
     * The access level is "member" for every content while Mon espace is
     * reserved to members. It lets the opening of Mon espace show a padlock on
     * reserved contents without rebuilding the search.
     *
     * @return array{
     *     id:int, title:string, url:string, badges:list<string>, location:list<string>,
     *     excerpt:string, file:array{type:string,size:string}|null,
     *     date:array{iso:string,label:string,updated:bool}|null, image_id:int, access_level:string
     * }
     */
    function aif_my_space_search_result(object $post, string $term = ''): array
    {
        return [
            'id'           => (int) $post->ID,
            'title'        => html_entity_decode(wp_strip_all_tags(get_the_title((int) $post->ID)), ENT_QUOTES, 'UTF-8'),
            'url'          => aif_my_space_search_url($post),
            'badges'       => aif_my_space_search_badges($post),
            'location'     => aif_my_space_search_location($post),
            'excerpt'      => $post->post_type === 'document' ? trim(wp_strip_all_tags((string) $post->post_excerpt)) : aif_my_space_search_snippet($post, $term),
            'file'         => aif_my_space_search_file($post),
            'date'         => aif_my_space_search_date($post),
            'image_id'     => aif_my_space_search_image_id($post),
            'access_level' => AIF_MY_SPACE_SEARCH_ACCESS_MEMBER,
        ];
    }
}

if (!function_exists('aif_my_space_search')) {
    /**
     * Search Mon espace.
     *
     * @return array{
     *     pages: array{items: array<int,array<string,mixed>>, total: int},
     *     documents: array{items: array<int,array<string,mixed>>, total: int}
     * }
     */
    function aif_my_space_search(string $term, int $pages_limit, int $documents_limit, string $sort = 'pertinence'): array
    {
        $results = [
            'pages'     => ['items' => [], 'total' => 0],
            'documents' => ['items' => [], 'total' => 0],
        ];

        $term = trim($term);
        if ($term === '') {
            return $results;
        }

        foreach (['pages' => ['contents', $pages_limit], 'documents' => ['documents', $documents_limit]] as $key => [$group, $limit]) {
            $query = new WP_Query(aif_my_space_search_query_args($term, $group, $limit, $sort));
            if ($group === 'contents') {
                // Loads the main images of the contents in one query, not one per result.
                update_post_thumbnail_cache($query);
            }

            $results[$key] = [
                'items' => array_map(static fn ($post) => aif_my_space_search_result($post, $term), $query->posts),
                'total' => (int) $query->found_posts,
            ];
        }

        return $results;
    }
}

/*
 * Results page: /mon-espace/recherche/?q=<term>[&tri=recent|ancien][&pages=20][&documents=20]
 *
 * Routed to the "mon-espace" page with a flag, so that auth_my_space() keeps
 * guarding it like the rest of Mon espace (a donor is redirected), without a
 * page to create in the back office.
 */

const AIF_MY_SPACE_SEARCH_PATH = 'mon-espace/recherche';
const AIF_MY_SPACE_SEARCH_REGEX = '^mon-espace/recherche/?$';
const AIF_MY_SPACE_SEARCH_PAGE_VAR = 'aif_my_space_search_page';
const AIF_MY_SPACE_SEARCH_TERM_MAX_LENGTH = 200;

add_action(
    'init',
    static function (): void {
        add_rewrite_rule(AIF_MY_SPACE_SEARCH_REGEX, 'index.php?pagename=mon-espace&' . AIF_MY_SPACE_SEARCH_PAGE_VAR . '=1', 'top');
    }
);

add_filter(
    'query_vars',
    static function (array $vars): array {
        $vars[] = AIF_MY_SPACE_SEARCH_PAGE_VAR;

        return $vars;
    }
);

add_action(
    'wp_loaded',
    static function (): void {
        $rules = get_option('rewrite_rules');
        if (is_array($rules) && !isset($rules[AIF_MY_SPACE_SEARCH_REGEX])) {
            flush_rewrite_rules(false);
        }
    }
);

if (!function_exists('aif_is_my_space_search_page')) {
    /**
     * Whether the current request is the results page.
     *
     * The flag is a public query var: anyone can add it to any URL. Only the
     * "mon-espace" page, which auth_my_space() guards, makes it the results page.
     */
    function aif_is_my_space_search_page(): bool
    {
        return (bool) get_query_var(AIF_MY_SPACE_SEARCH_PAGE_VAR) && is_page('mon-espace');
    }
}

if (!function_exists('aif_my_space_search_url_for')) {
    /**
     * URL of the results page.
     *
     * @param array<string,int|string> $args
     */
    function aif_my_space_search_url_for(array $args = []): string
    {
        return add_query_arg(array_map('rawurlencode', array_map('strval', $args)), home_url('/' . AIF_MY_SPACE_SEARCH_PATH . '/'));
    }
}

if (!function_exists('aif_my_space_search_current_term')) {
    /**
     * Term searched on the results page, from the "q" URL parameter.
     */
    function aif_my_space_search_current_term(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search form (GET).
        $term = isset($_GET['q']) && is_string($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';

        return mb_substr(trim($term), 0, AIF_MY_SPACE_SEARCH_TERM_MAX_LENGTH);
    }
}

if (!function_exists('aif_my_space_search_current_limit')) {
    /**
     * Number of results asked for a group ("pages" or "documents" URL parameter).
     */
    function aif_my_space_search_current_limit(string $param): int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search form (GET).
        return aif_my_space_search_limit(isset($_GET[$param]) && is_string($_GET[$param]) ? sanitize_text_field(wp_unslash($_GET[$param])) : null);
    }
}

if (!function_exists('aif_my_space_search_current_sort')) {
    /**
     * Order of the results asked on the results page ("tri" URL parameter).
     */
    function aif_my_space_search_current_sort(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search form (GET).
        return aif_my_space_search_sort(isset($_GET['tri']) && is_string($_GET['tri']) ? sanitize_key(wp_unslash($_GET['tri'])) : null);
    }
}

if (!function_exists('aif_my_space_search_is_available')) {
    /**
     * Whether the header shows the search: members only, as long as Mon espace
     * is reserved to them. A non-member donor does not see it (CA-440-07).
     */
    function aif_my_space_search_is_available(): bool
    {
        if (!is_user_logged_in()) {
            return false;
        }

        $sf_member = get_query_var('aif_salesforce_member', null);

        return is_object($sf_member) && !empty($sf_member->isMembre);
    }
}

add_filter(
    'template_include',
    static function (string $template): string {
        if (!aif_is_my_space_search_page()) {
            return $template;
        }

        return locate_template('template-my-space-search.php') ?: $template;
    },
    99
);

add_filter(
    'wpseo_breadcrumb_links',
    static function (array $links): array {
        if (!aif_is_my_space_search_page()) {
            return $links;
        }

        $root = get_page_by_path('mon-espace');

        return [
            [
                'text' => $root ? get_the_title($root) : 'Mon espace',
                'url'  => home_url('/mon-espace/'),
            ],
            [
                'text' => 'Recherche',
            ],
        ];
    },
    20
);

add_filter(
    'wpseo_title',
    static function ($title) {
        if (!aif_is_my_space_search_page()) {
            return $title;
        }

        $term = aif_my_space_search_current_term();

        return ($term !== '' ? sprintf('Recherche « %s »', $term) : 'Recherche') . ' - ' . get_bloginfo('name');
    },
    20
);

add_filter(
    'wpseo_robots',
    static function ($robots) {
        return aif_is_my_space_search_page() ? 'noindex, nofollow' : $robots;
    },
    20
);

add_filter(
    'wpseo_canonical',
    static function ($canonical) {
        return aif_is_my_space_search_page() ? false : $canonical;
    },
    20
);
