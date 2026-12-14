<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../wp-content/mu-plugins/aif-sentry-ignore-deprecations.php';

final class SentryIgnoreDeprecationsTest extends TestCase
{
    public function testRemovesDeprecationsFromErrorTypes(): void
    {
        $types = aif_sentry_error_types_without_deprecations(E_ALL & ~E_NOTICE & ~E_USER_NOTICE);

        self::assertSame(0, $types & E_DEPRECATED);
        self::assertSame(0, $types & E_USER_DEPRECATED);
        self::assertSame(0, $types & E_NOTICE);
        self::assertSame(E_WARNING, $types & E_WARNING);
        self::assertSame(E_USER_ERROR, $types & E_USER_ERROR);
        self::assertSame(E_USER_WARNING, $types & E_USER_WARNING);
    }

    public function testUpdatesSentryOptions(): void
    {
        $options = new class {
            public int $errorTypes = E_ALL;

            public function getErrorTypes(): int
            {
                return $this->errorTypes;
            }

            public function setErrorTypes(int $errorTypes): void
            {
                $this->errorTypes = $errorTypes;
            }
        };

        self::assertSame($options, aif_sentry_filter_options($options));
        self::assertSame(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED, $options->errorTypes);
    }

    public function testIgnoresUnexpectedOptions(): void
    {
        self::assertNull(aif_sentry_filter_options(null));
    }

    #[DataProvider('deprecations')]
    public function testDropsDeprecationEvents(int $severity): void
    {
        $event = new stdClass();

        self::assertNull(aif_sentry_filter_before_send($event, self::hint(new ErrorException('Deprecated', 0, $severity))));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function deprecations(): iterable
    {
        yield 'E_DEPRECATED' => [E_DEPRECATED];
        yield 'E_USER_DEPRECATED' => [E_USER_DEPRECATED];
    }

    #[DataProvider('keptHints')]
    public function testKeepsOtherEvents(?object $hint): void
    {
        $event = new stdClass();

        self::assertSame($event, aif_sentry_filter_before_send($event, $hint));
    }

    /**
     * @return iterable<string, array{?object}>
     */
    public static function keptHints(): iterable
    {
        yield 'warning' => [self::hint(new ErrorException('Warning', 0, E_WARNING))];
        yield 'fatal error' => [self::hint(new ErrorException('Fatal', 0, E_ERROR))];
        yield 'exception' => [self::hint(new RuntimeException('Boom'))];
        yield 'message without exception' => [self::hint(null)];
        yield 'no hint' => [null];
    }

    public function testRegistersFilters(): void
    {
        self::assertContains('aif_sentry_filter_options', $GLOBALS['__phpunit_registered_filters']['wp_sentry_options'] ?? []);
        self::assertContains('aif_sentry_filter_before_send', $GLOBALS['__phpunit_registered_filters']['wp_sentry_before_send'] ?? []);
    }

    private static function hint(?Throwable $exception): object
    {
        $hint = new stdClass();
        $hint->exception = $exception;

        return $hint;
    }
}
