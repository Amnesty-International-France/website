<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeroHomepageBlockTest extends TestCase
{
    private const SITE_TIMEZONE = 'Europe/Paris';

    protected function setUp(): void
    {
        $this->installWordPressStubs();
        require_once dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/includes/blocks/hero-homepage/render.php';

        $GLOBALS['__phpunit_current_datetime'] = new DateTimeImmutable('2026-12-03 12:00:00', new DateTimeZone(self::SITE_TIMEZONE));
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__phpunit_current_datetime']);
    }

    /**
     * @param array<int|string, mixed> $items
     */
    #[DataProvider('forcedItemCases')]
    public function testForcedItemUntilEndOfYear(array $items, string $now, int|string $expected): void
    {
        $GLOBALS['__phpunit_current_datetime'] = new DateTimeImmutable($now);

        self::assertSame($expected, get_hero_homepage_item_index($items));
    }

    /**
     * @return iterable<string, array{array<int|string, mixed>, string, int|string}>
     */
    public static function forcedItemCases(): iterable
    {
        $items = [['mediaId' => 1], ['mediaId' => 2], ['mediaId' => 3]];

        yield 'during december' => [$items, '2026-12-03 12:00:00 Europe/Paris', 1];
        yield 'last second before the end date' => [$items, '2026-12-31 23:59:59 Europe/Paris', 1];
        yield 'single item' => [[['mediaId' => 1]], '2026-12-03 12:00:00 Europe/Paris', 0];
        yield '2nd item without image' => [[['mediaId' => 1], ['subtitle' => 'Bloc 2'], ['mediaId' => 3]], '2026-12-03 12:00:00 Europe/Paris', 1];
        yield 'non-consecutive keys' => [[3 => ['mediaId' => 1], 7 => ['mediaId' => 2], 9 => ['mediaId' => 3]], '2026-12-03 12:00:00 Europe/Paris', 7];
    }

    #[DataProvider('randomItemCases')]
    public function testRandomItemFromEndDate(string $now): void
    {
        $GLOBALS['__phpunit_current_datetime'] = new DateTimeImmutable($now);
        $items = [['mediaId' => 1], ['mediaId' => 2], ['mediaId' => 3]];

        $drawn = [];
        for ($i = 0; $i < 100; $i++) {
            $drawn[get_hero_homepage_item_index($items)] = true;
        }

        // 100 draws among 3 items: the chance of always getting the same one is negligible.
        self::assertGreaterThan(1, count($drawn));
        self::assertSame([], array_diff(array_keys($drawn), array_keys($items)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function randomItemCases(): iterable
    {
        yield 'end date' => ['2027-01-01 00:00:00 Europe/Paris'];
        // Still 2026-12-31 in UTC, but already 2027 in the site timezone.
        yield 'end date reached in the site timezone only' => ['2026-12-31 23:30:00 UTC'];
        yield 'after the end date' => ['2027-03-15 09:00:00 Europe/Paris'];
    }

    public function testItemWithoutImageRendersContentOnDefaultBackground(): void
    {
        $html = render_hero_homepage_block(['items' => [
            ['mediaId' => 1, 'subtitle' => 'Bloc 1'],
            ['subtitle' => 'Bloc 2', 'buttonLabel' => 'Je donne', 'buttonUrl' => '/don'],
        ]]);

        self::assertStringContainsString('<div class="hero-image-placeholder"></div>', $html);
        self::assertStringNotContainsString('hero-image-wrapper', $html);
        self::assertStringContainsString('<h2 class="hero-subtitle">Bloc 2</h2>', $html);
        self::assertStringContainsString('<div class="button-label">Je donne</div>', $html);
    }

    public function testItemWithImageRendersImagesWithoutPlaceholder(): void
    {
        $html = render_hero_homepage_block(['items' => [
            ['mediaId' => 1],
            ['mediaId' => 2, 'subtitle' => 'Bloc 2'],
        ]]);

        self::assertStringContainsString('<div class="hero-image-wrapper">', $html);
        self::assertStringContainsString('<div class="hero-image-mobile-wrapper">', $html);
        self::assertStringNotContainsString('hero-image-placeholder', $html);
        self::assertStringContainsString('<h2 class="hero-subtitle">Bloc 2</h2>', $html);
    }

    private function installWordPressStubs(): void
    {
        if (! function_exists('wp_timezone')) {
            function wp_timezone(): DateTimeZone
            {
                return new DateTimeZone('Europe/Paris');
            }
        }

        if (! function_exists('current_datetime')) {
            function current_datetime(): DateTimeImmutable
            {
                return $GLOBALS['__phpunit_current_datetime'];
            }
        }

        if (! function_exists('esc_html')) {
            function esc_html(mixed $text): string
            {
                return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }

        if (! function_exists('esc_url')) {
            function esc_url(mixed $url): string
            {
                return htmlspecialchars((string) $url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }

        if (! function_exists('get_post_meta')) {
            function get_post_meta(int $post_id, string $key = '', bool $single = false): mixed
            {
                return '';
            }
        }

        if (! function_exists('wp_get_attachment_image')) {
            function wp_get_attachment_image(int $attachment_id, string|array $size = 'thumbnail', bool $icon = false, string|array $attr = ''): string
            {
                return '<img data-id="' . $attachment_id . '">';
            }
        }

        if (! function_exists('is_internal_link')) {
            function is_internal_link(string $url): bool
            {
                return true;
            }
        }
    }
}
