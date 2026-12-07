<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * On mobile, the petition page offers a button to the signature form only while the form
 * is shown, as in the aside (aside-petition-sticky.php).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PetitionContentPatternTest extends TestCase
{
    private const THEME = '/wp-content/themes/humanity-theme';

    protected function setUp(): void
    {
        if (!function_exists('get_the_ID')) {
            function get_the_ID(): int
            {
                return 101;
            }
        }

        if (!function_exists('get_query_var')) {
            function get_query_var(string $key, mixed $default = ''): mixed
            {
                return $default;
            }
        }

        require_once __DIR__ . '/stubs.php';
        require_once dirname(__DIR__) . '/Clh/petitions-stand-ins.php';

        $GLOBALS['__phpunit_template_directory'] = dirname(__DIR__, 2) . self::THEME;
    }

    #[DataProvider('signatureButtonCases')]
    public function testMobileSignatureButtonFollowsTheForm(string $end_date, array $closed_petitions, int $buttons): void
    {
        $GLOBALS['__phpunit_acf_field_values'][0]['date_de_fin'] = $end_date;
        $GLOBALS['__phpunit_closed_petitions'] = $closed_petitions;

        ob_start();
        require dirname(__DIR__, 2) . self::THEME . '/patterns/petition-content.php';
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . ob_get_clean(), LIBXML_NOERROR);

        self::assertSame($buttons, (new DOMXPath($document))->query('//div[@id="go-petitions"]')->length);
    }

    /**
     * @return iterable<string, array{string, list<int>, int}>
     */
    public static function signatureButtonCases(): iterable
    {
        yield 'open petition' => ['31.12.2099', [], 1];
        // The stand-in closes the petition, whatever its date.
        yield 'petition refusing signatures' => ['15.03.2030', [101], 0];
        yield 'petition without end date' => ['', [], 0];
    }
}
