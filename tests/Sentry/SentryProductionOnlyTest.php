<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../wp-content/mu-plugins/aif-sentry-production-only.php';

final class SentryProductionOnlyTest extends TestCase
{
    private const DSN = 'https://public@o0.ingest.sentry.io/0';

    public function testKeepsDsnInProduction(): void
    {
        self::assertSame(self::DSN, aif_sentry_dsn_for_environment(self::DSN, 'production'));
    }

    #[DataProvider('nonProductionEnvironments')]
    public function testEmptiesDsnOutsideProduction(?string $environment): void
    {
        self::assertSame('', aif_sentry_dsn_for_environment(self::DSN, $environment));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function nonProductionEnvironments(): iterable
    {
        yield 'preprod' => ['preprod'];
        yield 'staging' => ['staging'];
        yield 'development' => ['development'];
        yield 'local' => ['local'];
        yield 'empty' => [''];
        yield 'unknown' => [null];
    }

    public function testFiltersPhpAndBrowserDsn(): void
    {
        self::assertContains('aif_sentry_filter_dsn', $GLOBALS['__phpunit_registered_filters']['wp_sentry_dsn'] ?? []);
        self::assertContains('aif_sentry_filter_dsn', $GLOBALS['__phpunit_registered_filters']['wp_sentry_public_dsn'] ?? []);
    }

    #[RunInSeparateProcess]
    public function testFilterKeepsDsnWhenSentryEnvironmentIsProduction(): void
    {
        define('WP_SENTRY_ENV', 'production');

        self::assertSame(self::DSN, aif_sentry_filter_dsn(self::DSN));
    }

    #[RunInSeparateProcess]
    public function testFilterEmptiesDsnWhenSentryEnvironmentIsPreprod(): void
    {
        define('WP_SENTRY_ENV', 'preprod');

        self::assertSame('', aif_sentry_filter_dsn(self::DSN));
    }

    #[RunInSeparateProcess]
    public function testFilterFallsBackToWordPressEnvironmentType(): void
    {
        define('WP_SENTRY_ENV', null);

        if (!function_exists('wp_get_environment_type')) {
            function wp_get_environment_type(): string
            {
                return 'production';
            }
        }

        self::assertSame(self::DSN, aif_sentry_filter_dsn(self::DSN));
    }
}
