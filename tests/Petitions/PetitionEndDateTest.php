<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * A petition stays open on its end date and closes at midnight that night, in the site
 * timezone: signatures are then refused and the archive no longer lists it.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PetitionEndDateTest extends TestCase
{
    private const PETITION_ID = 42;
    private const PARIS = 'Europe/Paris';

    protected function setUp(): void
    {
        if (!class_exists('WP_Post')) {
            eval('class WP_Post { public int $ID = 0; }');
        }

        if (!class_exists('WP_Query')) {
            eval('class WP_Query { public array $vars = []; public function is_main_query(): bool { return true; } public function set(string $key, mixed $value): void { $this->vars[$key] = $value; } }');
        }

        if (!function_exists('is_admin')) {
            function is_admin(): bool
            {
                return false;
            }
        }

        if (!function_exists('is_post_type_archive')) {
            function is_post_type_archive(string $post_type): bool
            {
                return 'petition' === $post_type;
            }
        }

        if (!function_exists('get_query_var')) {
            function get_query_var(string $key, mixed $default = ''): mixed
            {
                return $default;
            }
        }

        if (!function_exists('sanitize_key')) {
            function sanitize_key(mixed $key): string
            {
                return (string) $key;
            }
        }

        require_once dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/includes/post-types/petitions.php';
        require_once dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/includes/clh/helpers.php';
    }

    #[DataProvider('signatureCases')]
    public function testPetitionAcceptsSignaturesUntilTheEndOfItsEndDate(string $now, string $end_date, bool $accepted): void
    {
        $GLOBALS['__phpunit_current_datetime'] = new DateTimeImmutable($now, new DateTimeZone(self::PARIS));
        $GLOBALS['__phpunit_acf_field_values'][self::PETITION_ID]['date_de_fin'] = $end_date;

        self::assertSame($accepted, amnesty_is_petition_not_expired(self::PETITION_ID));
    }

    /**
     * Times are in Paris. ACF returns the end date as d.m.Y, or as stored (Ymd) for a post
     * without the field reference.
     *
     * @return iterable<string, array{string, string, bool}>
     */
    public static function signatureCases(): iterable
    {
        yield 'ended yesterday' => ['2030-03-15 12:00', '14.03.2030', false];
        yield 'ends today, just after midnight' => ['2030-03-15 00:00:01', '15.03.2030', true];
        yield 'ends today, one second before midnight' => ['2030-03-15 23:59:59', '15.03.2030', true];
        yield 'ended yesterday, exactly at midnight' => ['2030-03-16 00:00:00', '15.03.2030', false];
        yield 'ended yesterday, just after midnight in winter (still yesterday in UTC)' => ['2030-03-16 00:30', '15.03.2030', false];
        yield 'ended yesterday, just after midnight in summer (still yesterday in UTC)' => ['2030-07-16 01:30', '15.07.2030', false];
        yield 'ends on the spring clock change, one second before midnight' => ['2030-03-31 23:59:59', '31.03.2030', true];
        yield 'ended on the spring clock change, exactly at midnight' => ['2030-04-01 00:00:00', '31.03.2030', false];
        yield 'stored value (Ymd), ends today' => ['2030-03-15 23:30', '20300315', true];
        yield 'stored value (Ymd), ended yesterday' => ['2030-03-16 00:30', '20300315', false];
        yield 'impossible stored value (Ymd)' => ['2030-03-15 12:00', '20300231', true];
        yield 'Y-m-d, ends today' => ['2030-03-15 23:30', '2030-03-15', true];
        yield 'Y-m-d, ended yesterday' => ['2030-03-16 00:30', '2030-03-15', false];
        yield 'no end date' => ['2030-03-15 12:00', '', true];
        yield 'invalid end date' => ['2030-03-15 12:00', 'not a date', true];
        yield 'impossible end date' => ['2030-03-15 12:00', '31.02.2030', true];
    }

    public function testArchiveListsPetitionsEndingTodayOrLater(): void
    {
        // Already 15 March in Paris, still 14 March in UTC.
        $GLOBALS['__phpunit_current_datetime'] = new DateTimeImmutable('2030-03-15 00:30', new DateTimeZone(self::PARIS));
        $query = new WP_Query();

        filter_petition_archive($query);

        self::assertSame(
            [
                'relation' => 'AND',
                [
                    'key' => 'date_de_fin',
                    'value' => '2030-03-15',
                    'compare' => '>=',
                    'type' => 'DATE',
                ],
            ],
            $query->vars['meta_query'],
        );
    }
}
