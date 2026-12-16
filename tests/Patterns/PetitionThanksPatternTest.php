<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The thank-you page of a signed petition suggests another petition, among those still open.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PetitionThanksPatternTest extends TestCase
{
    private const THEME = '/wp-content/themes/humanity-theme';

    protected function setUp(): void
    {
        if (!class_exists('WP_Query')) {
            eval('class WP_Query { public static array $instances = []; public function __construct(public array $args) { self::$instances[] = $this; } public function have_posts(): bool { return false; } }');
        }

        if (!function_exists('get_the_ID')) {
            function get_the_ID(): int
            {
                return 101;
            }
        }

        if (!function_exists('get_the_post_thumbnail_url')) {
            function get_the_post_thumbnail_url(int $post_id, string $size): string
            {
                return '';
            }
        }

        if (!function_exists('get_option')) {
            function get_option(string $name, mixed $default = false): mixed
            {
                return $default;
            }
        }

        if (!function_exists('esc_url')) {
            function esc_url(string $url): string
            {
                return htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }

        if (!function_exists('esc_attr_e')) {
            function esc_attr_e(string $text, string $domain = 'default'): void
            {
                echo htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }

        require_once __DIR__ . '/stubs.php';
        require_once dirname(__DIR__) . '/Clh/petitions-stand-ins.php';

        $GLOBALS['__phpunit_template_directory'] = dirname(__DIR__, 2) . self::THEME;
    }

    public function testSuggestsAPetitionEndingTodayOrLater(): void
    {
        // Already 15 March in Paris, still 14 March in UTC.
        $GLOBALS['__phpunit_current_datetime'] = new DateTimeImmutable('2030-03-15 00:30', new DateTimeZone('Europe/Paris'));

        ob_start();
        require dirname(__DIR__, 2) . self::THEME . '/patterns/petition-thanks.php';
        ob_end_clean();

        self::assertCount(1, WP_Query::$instances);
        self::assertSame([101], WP_Query::$instances[0]->args['post__not_in']);
        self::assertSame(
            [
                [
                    'key' => 'date_de_fin',
                    'value' => '2030-03-15',
                    'compare' => '>=',
                    'type' => 'DATE',
                ],
            ],
            WP_Query::$instances[0]->args['meta_query'],
        );
    }
}
