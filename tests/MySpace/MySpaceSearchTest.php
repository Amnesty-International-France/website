<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * AIF-440: full-text search of Mon espace.
 */
final class MySpaceSearchTest extends TestCase
{
    private const DOCUMENT_ID = 4401;

    private mixed $previous_wpdb;

    public static function setUpBeforeClass(): void
    {
        if (!function_exists('current_time')) {
            function current_time(string $type): string
            {
                return date($type);
            }
        }

        if (!function_exists('apply_filters')) {
            function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
            {
                return $value;
            }
        }

        if (!function_exists('home_url')) {
            function home_url(string $path = ''): string
            {
                return 'https://wordpress.example.test' . ($path !== '' ? '/' . ltrim($path, '/') : '');
            }
        }

        if (!function_exists('get_pages')) {
            function get_pages(array $args = []): array
            {
                return [];
            }
        }

        if (!function_exists('get_page_by_path')) {
            function get_page_by_path(string $path): ?object
            {
                return null;
            }
        }

        if (!function_exists('get_the_title')) {
            function get_the_title(int $post_id = 0): string
            {
                return 'Titre ' . $post_id;
            }
        }

        if (!function_exists('get_post_ancestors')) {
            function get_post_ancestors(int|object $post): array
            {
                return $GLOBALS['__phpunit_post_ancestors'][is_object($post) ? $post->ID : $post] ?? [];
            }
        }

        if (!function_exists('size_format')) {
            function size_format(int|string $bytes, int $decimals = 0): string
            {
                return number_format((int) $bytes / 1000000, $decimals, ',', '') . ' Mo';
            }
        }

        if (!function_exists('mysql2date')) {
            function mysql2date(string $format, string $date): string
            {
                return date($format, strtotime($date));
            }
        }

        if (!function_exists('esc_html')) {
            function esc_html(string $text): string
            {
                return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
            }
        }

        if (!function_exists('wp_strip_all_tags')) {
            function wp_strip_all_tags(string $text): string
            {
                return strip_tags($text);
            }
        }

        require_once dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/includes/my-space/search.php';
    }

    protected function setUp(): void
    {
        $this->previous_wpdb = $GLOBALS['wpdb'] ?? null;
        $GLOBALS['wpdb'] = new class () extends wpdb {
            public function esc_like(string $text): string
            {
                return addcslashes($text, '_%\\');
            }
        };
    }

    protected function tearDown(): void
    {
        $GLOBALS['wpdb'] = $this->previous_wpdb;
        unset(
            $GLOBALS['__phpunit_post_terms'][self::DOCUMENT_ID],
            $GLOBALS['__phpunit_post_ancestors'][self::DOCUMENT_ID],
            $GLOBALS['__phpunit_acf_field_values'][self::DOCUMENT_ID],
            $GLOBALS['__phpunit_post_thumbnail_ids'][self::DOCUMENT_ID]
        );
    }

    /**
     * @param array<string,mixed> $vars
     */
    private function query(array $vars): object
    {
        return new class ($vars) {
            /** @param array<string,mixed> $vars */
            public function __construct(private array $vars)
            {
            }

            public function get(string $key): mixed
            {
                return $this->vars[$key] ?? '';
            }
        };
    }

    private function post(string $post_type, array $props = []): object
    {
        return (object) ($props + [
            'ID'            => self::DOCUMENT_ID,
            'post_type'     => $post_type,
            'post_name'     => 'mon-contenu',
            'post_excerpt'  => '',
            'post_date'     => '2026-11-05 10:00:00',
            'post_modified' => '2026-12-01 09:00:00',
        ]);
    }

    public function testLimitIsAMultipleOfTenBetweenTenAndTwoHundred(): void
    {
        self::assertSame(10, aif_my_space_search_limit(null));
        self::assertSame(10, aif_my_space_search_limit('abc'));
        self::assertSame(10, aif_my_space_search_limit('-30'));
        self::assertSame(20, aif_my_space_search_limit('20'));
        self::assertSame(20, aif_my_space_search_limit('15'));
        self::assertSame(200, aif_my_space_search_limit('100000'));
    }

    public function testDocumentsAreSearchedWithoutTheSharedTitleOnlySearch(): void
    {
        $args = aif_my_space_search_query_args('rapport', 'documents', 10);

        self::assertSame('document', $args['post_type']);
        self::assertArrayNotHasKey('s', $args, 'The "s" search would go through the title-only posts_search filter of document.php.');
        self::assertSame('rapport', $args['aif_my_space_search_term']);
        self::assertSame([['key' => 'document_private', 'value' => '1']], $args['meta_query']);
        self::assertSame(10, $args['posts_per_page']);
    }

    public function testContentsAreSearchedWithoutTheThemeTitleOnlySearch(): void
    {
        $args = aif_my_space_search_query_args('climat', 'contents', 20);

        self::assertSame(['page', 'actualities-my-space', 'training', 'petition'], $args['post_type']);
        self::assertArrayNotHasKey('s', $args, 'The "s" search would go through the theme\'s search_by_title_only filter.');
        self::assertSame('climat', $args['aif_my_space_search_term']);
        self::assertSame('contents', $args['aif_my_space_search']);
        self::assertSame(20, $args['posts_per_page']);
    }

    public function testContentsMatchEveryWordInTitleTextOrExcerpt(): void
    {
        $where = aif_my_space_search_where('', $this->query([
            'aif_my_space_search'          => 'contents',
            'aif_my_space_search_term'     => 'banquise  fond',
            'aif_my_space_search_page_ids' => [12],
        ]));

        self::assertStringContainsString(
            " AND ((wp_posts.post_title LIKE '%banquise%' OR (wp_posts.post_password = '' AND (wp_posts.post_content LIKE '%banquise%' OR wp_posts.post_excerpt LIKE '%banquise%')))"
            . " AND (wp_posts.post_title LIKE '%fond%' OR (wp_posts.post_password = '' AND (wp_posts.post_content LIKE '%fond%' OR wp_posts.post_excerpt LIKE '%fond%')))) AND (",
            $where
        );
    }

    public function testSearchWordsAreSplitLikeWordPress(): void
    {
        self::assertSame(['vie', 'militante'], aif_my_space_search_words('  "vie   militante" vie '));
        self::assertSame([], aif_my_space_search_words('   '));
        self::assertCount(10, aif_my_space_search_words(implode(' ', range(1, 15))));
    }

    public function testRelevanceScoreWeighsTheTitleFirstThenTheExcerptThenTheText(): void
    {
        $regex = "'discrimination(?=[sx]?(?![[:alnum:]]))'";
        $words = "((wp_posts.post_title LIKE '%Discriminations%') * 20"
            . " + ((wp_posts.post_title LIKE '%discriminations%' OR wp_posts.post_title REGEXP {$regex})) * 10"
            . " + (wp_posts.post_password = '' AND (wp_posts.post_excerpt LIKE '%discriminations%' OR wp_posts.post_excerpt REGEXP {$regex})) * 3";

        self::assertSame(
            $words
            . " + (wp_posts.post_password = '') * LEAST(2, (CHAR_LENGTH(wp_posts.post_content) - CHAR_LENGTH(REGEXP_REPLACE(LOWER(wp_posts.post_content), {$regex}, ''))) / 14)"
            . ") DESC, (CASE WHEN wp_posts.post_type = 'page' THEN wp_posts.post_modified ELSE wp_posts.post_date END) DESC",
            aif_my_space_search_orderby('wp_posts.post_date DESC', $this->query([
                'aif_my_space_search'      => 'contents',
                'aif_my_space_search_term' => ' Discriminations ',
            ]))
        );
        self::assertSame(
            $words . ') DESC, wp_posts.post_date DESC',
            aif_my_space_search_orderby('wp_posts.post_date DESC', $this->query([
                'aif_my_space_search'      => 'documents',
                'aif_my_space_search_term' => ' Discriminations ',
            ])),
            'Documents are not searched in their text: it does not count.'
        );
        self::assertSame('wp_posts.post_date DESC', aif_my_space_search_orderby('wp_posts.post_date DESC', $this->query([])));
    }

    public function testRelevanceScoreAddsEachWord(): void
    {
        $orderby = aif_my_space_search_orderby('wp_posts.post_date DESC', $this->query([
            'aif_my_space_search'      => 'contents',
            'aif_my_space_search_term' => 'vie militante',
        ]));

        self::assertStringContainsString("(wp_posts.post_title LIKE '%vie militante%') * 20 + (wp_posts.post_title LIKE '%vie%') * 10", $orderby);
        self::assertStringContainsString(" + (wp_posts.post_title LIKE '%militante%') * 10", $orderby);
        self::assertStringContainsString("REPLACE(LOWER(wp_posts.post_content), 'militante', '')", $orderby);
        self::assertStringNotContainsString("REPLACE(LOWER(wp_posts.post_content), 'vie', '')", $orderby, 'A short word is not counted in the text.');
    }

    public function testWordsMatchTheirSingularAndPlural(): void
    {
        self::assertSame('discrimination', aif_my_space_search_stem('Discriminations'));
        self::assertSame('travau', aif_my_space_search_stem('travaux'));
        self::assertSame('bus', aif_my_space_search_stem('bus'), 'A short word keeps its last letter.');
        self::assertSame(['droit', 'femme'], aif_my_space_search_stems('droits Femmes droit'));

        $where = aif_my_space_search_where('', $this->query([
            'aif_my_space_search'      => 'documents',
            'aif_my_space_search_term' => 'rapports',
        ]));
        self::assertSame(
            " AND (((wp_posts.post_title LIKE '%rapports%' OR wp_posts.post_title REGEXP 'rapport(?=[sx]?(?![[:alnum:]]))')"
            . " OR (wp_posts.post_excerpt LIKE '%rapports%' OR wp_posts.post_excerpt REGEXP 'rapport(?=[sx]?(?![[:alnum:]]))')))",
            $where
        );
        self::assertSame(['droit' => 'droit', 'temp' => 'temps'], aif_my_space_search_terms('droits Temps droit'));
    }

    public function testContentSnippetShowsThePassageWhereTheWordIs(): void
    {
        $content = '<!-- wp:paragraph {"className":"discrimination-cachee"} --><p>' . str_repeat('Introduction longue. ', 10)
            . 'Nous luttons contre les <strong>discriminations</strong> au quotidien. ' . str_repeat('Suite du texte. ', 20) . '</p><!-- /wp:paragraph -->';
        $snippet = aif_my_space_search_snippet($this->post('page', ['post_content' => $content]), 'discriminations');

        self::assertStringStartsWith('… ', $snippet);
        self::assertStringEndsWith(' …', $snippet);
        self::assertStringContainsString('Nous luttons contre les discriminations au quotidien.', $snippet);
        self::assertStringNotContainsString('discrimination-cachee', $snippet, 'Block markup is not text.');
        self::assertLessThanOrEqual(AIF_MY_SPACE_SEARCH_SNIPPET_BEFORE + AIF_MY_SPACE_SEARCH_SNIPPET_AFTER + 4, mb_strlen($snippet));
    }

    public function testContentSnippetPrefersTheExcerptAndIsEmptyWithoutTheWord(): void
    {
        $post = $this->post('training', ['post_excerpt' => 'Agir contre la discrimination.', 'post_content' => '<p>Discriminations encore.</p>']);
        self::assertSame('Agir contre la discrimination.', aif_my_space_search_snippet($post, 'discriminations'));

        $post = $this->post('page', ['post_content' => '<!-- wp:pattern {"slug":"amnesty/discriminations"} /-->']);
        self::assertSame('', aif_my_space_search_snippet($post, 'discriminations'));
    }

    public function testHighlightMarksTheWordsAndEscapesTheRest(): void
    {
        self::assertSame(
            'Lutter contre les <mark>Discriminations</mark> &lt;b&gt; et la non-<mark>discrimination</mark>',
            aif_my_space_search_highlight('Lutter contre les Discriminations <b> et la non-discrimination', 'discriminations')
        );
        self::assertSame('&lt;b&gt;', aif_my_space_search_highlight('<b>', '  '));
    }

    public function testContentSnippetHidesTheTextOfAProtectedContent(): void
    {
        $post = $this->post('page', [
            'post_password' => 'secret',
            'post_excerpt'  => 'Agir contre la discrimination.',
            'post_content'  => '<p>Discriminations encore.</p>',
        ]);

        self::assertSame('', aif_my_space_search_snippet($post, 'discriminations'));
    }

    public function testARootWithoutItsPluralOnlyMatchesAtTheEndOfAWord(): void
    {
        self::assertSame(
            'Le <mark>temps</mark> et le contretemps, une température contemporaine',
            aif_my_space_search_highlight('Le temps et le contretemps, une température contemporaine', 'temps')
        );
        self::assertSame(
            'La non-<mark>discrimination</mark> et les <mark>discriminations</mark>',
            aif_my_space_search_highlight('La non-discrimination et les discriminations', 'discriminations')
        );

        $post = $this->post('page', ['post_content' => '<p>Une température contemporaine.</p>']);
        self::assertSame('', aif_my_space_search_snippet($post, 'temps'));
    }

    public function testHighlightMarksThePartOfAWordWhereTheSnippetIs(): void
    {
        $post    = $this->post('page', ['post_content' => '<p>Lutter contre les abus.</p>']);
        $snippet = aif_my_space_search_snippet($post, 'bus');

        self::assertSame('Lutter contre les abus.', $snippet);
        self::assertSame('Lutter contre les a<mark>bus</mark>.', aif_my_space_search_highlight($snippet, 'bus'));
        self::assertSame('Le <mark>bus</mark> et les abus.', aif_my_space_search_highlight('Le bus et les abus.', 'bus'), 'A whole word first.');
    }

    public function testHighlightMarksAShortWordOnlyWhole(): void
    {
        self::assertSame(
            'Une demande <mark>de</mark> soutien, <mark>des</mark> <mark>droits</mark> <mark>climatiques</mark>',
            aif_my_space_search_highlight('Une demande de soutien, des droits climatiques', 'droits de climat')
        );
    }

    public function testContentSnippetShowsTheLongestWordNotAShortOne(): void
    {
        $content = '<p>' . str_repeat('Une demande ancienne. ', 12) . 'Nous défendons les droits humains.</p>';
        $snippet = aif_my_space_search_snippet($this->post('page', ['post_content' => $content]), 'droits de');

        self::assertStringEndsWith('Nous défendons les droits humains.', $snippet);
        self::assertMatchesRegularExpression('/^… (Une|demande|ancienne\.) /u', $snippet, 'The snippet starts on a whole word.');
    }

    public function testRelevanceScoreIgnoresTheQuotesOfTheTerm(): void
    {
        $orderby = aif_my_space_search_orderby('wp_posts.post_date DESC', $this->query([
            'aif_my_space_search'      => 'contents',
            'aif_my_space_search_term' => '"vie   militante"',
        ]));

        self::assertStringStartsWith("((wp_posts.post_title LIKE '%vie militante%') * 20", $orderby);
    }

    public function testPagesAreOrderedByTheirLastUpdate(): void
    {
        self::assertSame(
            "(CASE WHEN wp_posts.post_type = 'page' THEN wp_posts.post_modified ELSE wp_posts.post_date END) DESC",
            aif_my_space_search_orderby('wp_posts.post_date DESC', $this->query([
                'aif_my_space_search'      => 'contents',
                'aif_my_space_search_term' => 'climat',
                'aif_my_space_search_sort' => 'recent',
            ]))
        );
    }

    public function testDateOrdersKeepTheDateAlone(): void
    {
        foreach (['recent', 'ancien'] as $sort) {
            self::assertSame('wp_posts.post_date ASC', aif_my_space_search_orderby('wp_posts.post_date ASC', $this->query([
                'aif_my_space_search'      => 'documents',
                'aif_my_space_search_term' => 'climat',
                'aif_my_space_search_sort' => $sort,
            ])));
        }
    }

    public function testSortIsRelevanceUnlessAnotherKnownOrder(): void
    {
        self::assertSame('pertinence', aif_my_space_search_sort(null));
        self::assertSame('pertinence', aif_my_space_search_sort('title-asc'));
        self::assertSame('recent', aif_my_space_search_sort('recent'));
        self::assertSame('ancien', aif_my_space_search_sort('ancien'));
    }

    public function testBothGroupsAreOrderedByDate(): void
    {
        foreach (['contents', 'documents'] as $group) {
            $args = aif_my_space_search_query_args('climat', $group, 10);
            self::assertSame(['date', 'DESC', 'pertinence'], [$args['orderby'], $args['order'], $args['aif_my_space_search_sort']], $group);

            $args = aif_my_space_search_query_args('climat', $group, 10, 'ancien');
            self::assertSame(['date', 'ASC', 'ancien'], [$args['orderby'], $args['order'], $args['aif_my_space_search_sort']], $group);

            $args = aif_my_space_search_query_args('climat', $group, 10, 'inconnu');
            self::assertSame(['DESC', 'pertinence'], [$args['order'], $args['aif_my_space_search_sort']], $group);
        }
    }

    public function testDocumentsMatchTheirTitleOrTheirExtrait(): void
    {
        $where = aif_my_space_search_where('', $this->query([
            'aif_my_space_search'      => 'documents',
            'aif_my_space_search_term' => '50%_off',
        ]));

        self::assertSame(
            " AND ((wp_posts.post_title LIKE '%50\\\\%\\\\_off%' OR wp_posts.post_excerpt LIKE '%50\\\\%\\\\_off%'))",
            $where
        );
    }

    public function testDocumentsMatchEveryWordInTitleOrExtrait(): void
    {
        $where = aif_my_space_search_where('', $this->query([
            'aif_my_space_search'      => 'documents',
            'aif_my_space_search_term' => 'rapport groupes',
        ]));

        self::assertStringContainsString("wp_posts.post_title LIKE '%rapport%'", $where);
        self::assertStringContainsString(") AND ((wp_posts.post_title LIKE '%groupes%' OR wp_posts.post_title REGEXP 'groupe(?=[sx]?(?![[:alnum:]]))')", $where);
        self::assertStringNotContainsString('rapport groupes', $where);
    }

    public function testANumericWordIsSearchedLikeAnyOther(): void
    {
        foreach (['contents', 'documents'] as $group) {
            $query = $this->query([
                'aif_my_space_search'      => $group,
                'aif_my_space_search_term' => 'rapport 2026',
            ]);

            self::assertStringContainsString("wp_posts.post_title LIKE '%2026%'", aif_my_space_search_where('', $query));
            self::assertStringContainsString("wp_posts.post_title LIKE '%2026%'", aif_my_space_search_orderby('wp_posts.post_date DESC', $query));
        }
    }

    public function testContentsAreRestrictedToMonEspace(): void
    {
        $where = aif_my_space_search_where(' AND 1 = 1', $this->query([
            'aif_my_space_search'          => 'contents',
            'aif_my_space_search_term'     => 'climat',
            'aif_my_space_search_page_ids' => [12, '34', 0],
        ]));

        self::assertStringStartsWith(' AND 1 = 1 AND (', $where);
        self::assertStringContainsString("(wp_posts.post_type = 'page' AND wp_posts.ID IN (12,34))", $where);
        self::assertStringContainsString("wp_posts.post_type IN ('actualities-my-space', 'training')", $where);
        self::assertStringContainsString("aif_pm.meta_key = 'date_de_fin'", $where);
        self::assertStringContainsString("CAST(aif_pm.meta_value AS DATE) >= '" . date('Y-m-d') . "'", $where);
    }

    public function testNoPageMatchesWithoutMonEspace(): void
    {
        $where = aif_my_space_search_where('', $this->query([
            'aif_my_space_search'          => 'contents',
            'aif_my_space_search_term'     => 'climat',
            'aif_my_space_search_page_ids' => [],
        ]));

        self::assertStringContainsString('(0 = 1 OR ', $where);
    }

    public function testLogoutPageIsLeftOutOfTheResults(): void
    {
        self::assertFalse(aif_my_space_search_is_searchable_page((object) ['ID' => 3418, 'post_name' => 'se-deconnecter']));
        self::assertTrue(aif_my_space_search_is_searchable_page((object) ['ID' => 3417, 'post_name' => 'mon-compte']));
        self::assertTrue(aif_my_space_search_is_searchable_page((object) ['ID' => 3412, 'post_name' => 'mes-recus-fiscaux']));
    }

    public function testOtherQueriesAreLeftAlone(): void
    {
        self::assertSame(' AND 1 = 1', aif_my_space_search_where(' AND 1 = 1', $this->query([])));
    }

    public function testContentTypesHaveTheirBadge(): void
    {
        self::assertSame(['Page'], aif_my_space_search_badges($this->post('page')));
        self::assertSame(['Actualité'], aif_my_space_search_badges($this->post('actualities-my-space')));
        self::assertSame(['Formation'], aif_my_space_search_badges($this->post('training')));
        self::assertSame(['Pétition'], aif_my_space_search_badges($this->post('petition')));
    }

    public function testDocumentBadgesAreItsCategories(): void
    {
        $GLOBALS['__phpunit_post_terms'][self::DOCUMENT_ID]['document_democratic_type'] = [(object) ['name' => 'Assemblée générale']];
        $GLOBALS['__phpunit_post_terms'][self::DOCUMENT_ID]['document_militant_type'] = [(object) ['name' => 'Guide militant']];

        self::assertSame(['Guide militant', 'Assemblée générale'], aif_my_space_search_badges($this->post('document')));
    }

    public function testDocumentWithoutCategoryHasNoBadge(): void
    {
        self::assertSame([], aif_my_space_search_badges($this->post('document')));
    }

    public function testPageLocationIsItsParentsBelowMonEspace(): void
    {
        $GLOBALS['__phpunit_post_ancestors'][self::DOCUMENT_ID] = [12, 11];

        self::assertSame(['Titre 11', 'Titre 12'], aif_my_space_search_location($this->post('page')));
    }

    public function testDocumentHasNoLocation(): void
    {
        self::assertSame([], aif_my_space_search_location($this->post('document')));
    }

    public function testDocumentFileShowsItsTypeAndSize(): void
    {
        $GLOBALS['__phpunit_acf_field_values'][self::DOCUMENT_ID]['upload_du_document'] = ['subtype' => 'pdf', 'filesize' => 1600000];

        self::assertSame(['type' => 'PDF', 'size' => '1,6 Mo'], aif_my_space_search_file($this->post('document')));
    }

    public function testDocumentWithoutFileShowsNoFile(): void
    {
        self::assertNull(aif_my_space_search_file($this->post('document')));
        self::assertNull(aif_my_space_search_file($this->post('page')));
    }

    public function testTrainingsAndPetitionsOpenInMonEspace(): void
    {
        self::assertStringEndsWith(
            '/mon-espace/boite-a-outils/militants-se-former/mon-contenu/',
            aif_my_space_search_url($this->post('training'))
        );
        self::assertStringEndsWith(
            '/mon-espace/agir-et-se-mobiliser/nos-petitions/mon-contenu/',
            aif_my_space_search_url($this->post('petition'))
        );
    }

    public function testDocumentResultCarriesItsExtraitAndAccessLevel(): void
    {
        $result = aif_my_space_search_result($this->post('document', ['post_excerpt' => ' <p>Bilan annuel</p> ']));

        self::assertSame(self::DOCUMENT_ID, $result['id']);
        self::assertSame('Bilan annuel', $result['excerpt']);
        self::assertSame('member', $result['access_level']);
    }

    public function testResultShowsItsPublicationDateOrTheLastUpdateOfAPage(): void
    {
        self::assertSame(['iso' => '2026-11-05', 'label' => '5 November 2026', 'updated' => false], aif_my_space_search_result($this->post('training'))['date']);
        self::assertSame('2026-11-05', aif_my_space_search_result($this->post('document'))['date']['iso']);
        self::assertSame(['iso' => '2026-12-01', 'label' => '1 December 2026', 'updated' => true], aif_my_space_search_result($this->post('page'))['date']);
        self::assertNull(aif_my_space_search_date($this->post('petition', ['post_date' => '0000-00-00 00:00:00'])));
    }

    public function testContentShowsItsMainImageButADocument(): void
    {
        $GLOBALS['__phpunit_post_thumbnail_ids'][self::DOCUMENT_ID] = 77;

        self::assertSame(77, aif_my_space_search_result($this->post('actualities-my-space'))['image_id']);
        self::assertSame(0, aif_my_space_search_result($this->post('document'))['image_id']);
    }

    public function testPageResultShowsWhereTheTermIsNotItsExcerptAlone(): void
    {
        $result = aif_my_space_search_result($this->post('page', ['post_excerpt' => 'Résumé', 'post_content' => '<p>Le climat change.</p>']), 'climat');

        self::assertSame('Le climat change.', $result['excerpt']);
        self::assertSame('', aif_my_space_search_result($this->post('page', ['post_excerpt' => 'Résumé']))['excerpt']);
        self::assertSame(['Page'], $result['badges']);
        self::assertNull($result['file']);
    }

    public function testEmptyTermSearchesNothing(): void
    {
        self::assertSame(
            [
                'pages'     => ['items' => [], 'total' => 0],
                'documents' => ['items' => [], 'total' => 0],
            ],
            aif_my_space_search('   ', 10, 10)
        );
    }
}
