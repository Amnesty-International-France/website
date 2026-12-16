<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class AlertBannerVisibilityTest extends TestCase
{
    private const FONDATION_ID = 40802;
    private const CHILD_ID = 35368;
    private const GRANDCHILD_ID = 35349;
    private const OTHER_PAGE_ID = 500;
    private const OTHER_CHILD_ID = 501;

    protected function setUp(): void
    {
        // A warning, such as reading a property on null, fails the test.
        set_error_handler(static function (int $severity, string $message): never {
            throw new ErrorException($message, 0, $severity);
        });

        // Stubs live here, not at file level: each test runs in its own process,
        // so they never clash with the is_page() variants of other test files.
        if (!function_exists('is_page')) {
            function is_page(int|string|array $page = ''): bool
            {
                return $GLOBALS['__phpunit_is_page'];
            }
        }
        if (!function_exists('get_queried_object_id')) {
            function get_queried_object_id(): int
            {
                return $GLOBALS['__phpunit_queried_object_id'];
            }
        }
        if (!function_exists('get_page_by_path')) {
            function get_page_by_path(string $path): ?object
            {
                return $GLOBALS['__phpunit_pages_by_path'][$path] ?? null;
            }
        }
        if (!function_exists('get_post_ancestors')) {
            function get_post_ancestors(int|object $post): array
            {
                $post_id = is_object($post) ? $post->ID : $post;

                return $GLOBALS['__phpunit_post_ancestors'][$post_id] ?? [];
            }
        }

        require_once dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/includes/post-types/alert-banner.php';

        $GLOBALS['__phpunit_post_ancestors'] = [
            self::CHILD_ID => [self::FONDATION_ID],
            self::GRANDCHILD_ID => [self::CHILD_ID, self::FONDATION_ID],
            self::OTHER_CHILD_ID => [self::OTHER_PAGE_ID],
        ];
    }

    protected function tearDown(): void
    {
        restore_error_handler();
    }

    #[DataProvider('visibilityCases')]
    public function testHidesTheBannerOnlyOnTheFondationSection(
        bool $is_page,
        int $queried_object_id,
        bool $fondation_page_exists,
        bool $expected_hidden,
    ): void {
        $GLOBALS['__phpunit_is_page'] = $is_page;
        $GLOBALS['__phpunit_queried_object_id'] = $queried_object_id;
        $GLOBALS['__phpunit_pages_by_path'] = $fondation_page_exists
            ? ['fondation-amnesty-international-france' => (object) ['ID' => self::FONDATION_ID]]
            : [];

        self::assertSame($expected_hidden, amnesty_alert_banner_is_hidden());
    }

    public function testPartialRendersNothingOnTheFondationPage(): void
    {
        $GLOBALS['__phpunit_is_page'] = true;
        $GLOBALS['__phpunit_queried_object_id'] = self::FONDATION_ID;
        $GLOBALS['__phpunit_pages_by_path'] = [
            'fondation-amnesty-international-france' => (object) ['ID' => self::FONDATION_ID],
        ];

        ob_start();
        require dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/partials/alert-banner.php';

        self::assertSame('', ob_get_clean());
    }

    public function testPartialQueriesTheBannerOutsideTheFondation(): void
    {
        // Stands in for WP_Query, to prove the partial reaches its banner query
        // outside the Fondation section. It records the query arguments and
        // returns no banner, so the partial stops before rendering any markup.
        $query_double = new class ([]) {
            public static ?array $last_args = null;
            public ?object $post = null;

            public function __construct(array $args)
            {
                self::$last_args = $args;
            }
        };
        $query_double::$last_args = null;
        class_alias($query_double::class, 'WP_Query');

        $GLOBALS['__phpunit_is_page'] = true;
        $GLOBALS['__phpunit_queried_object_id'] = self::OTHER_PAGE_ID;
        $GLOBALS['__phpunit_pages_by_path'] = [
            'fondation-amnesty-international-france' => (object) ['ID' => self::FONDATION_ID],
        ];

        ob_start();
        require dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/partials/alert-banner.php';
        ob_end_clean();

        self::assertSame('alert-banner', $query_double::$last_args['post_type'] ?? null);
    }

    /**
     * @return iterable<string, array{bool, int, bool, bool}>
     */
    public static function visibilityCases(): iterable
    {
        yield 'Fondation page' => [true, self::FONDATION_ID, true, true];
        yield 'child page of Fondation' => [true, self::CHILD_ID, true, true];
        yield 'grandchild page of Fondation' => [true, self::GRANDCHILD_ID, true, true];
        yield 'page outside Fondation' => [true, self::OTHER_PAGE_ID, true, false];
        yield 'child page outside Fondation' => [true, self::OTHER_CHILD_ID, true, false];
        yield 'Fondation page missing' => [true, self::CHILD_ID, false, false];
        yield 'not a page' => [false, self::CHILD_ID, true, false];
    }
}
