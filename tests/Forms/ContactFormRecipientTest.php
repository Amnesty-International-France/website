<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The Contact page form (a Jetpack form stored in the page content) sends
 * each message to the address matching the chosen subject, through the
 * `wp_mail` filter of includes/jetpack/contact-form.php.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ContactFormRecipientTest extends TestCase
{
    private const CONTACT_PAGE_ID = 42;
    private const FORM_ID = 7;
    private const DEFAULT_RECIPIENT = 'default@example.org';

    protected function setUp(): void
    {
        if (!function_exists('get_page_by_path')) {
            function get_page_by_path(string $path): ?object
            {
                return $path === 'contact' ? (object) ['ID' => 42, 'post_name' => 'contact'] : null;
            }
        }

        if (!function_exists('wp_get_referer')) {
            function wp_get_referer(): string|false
            {
                return $GLOBALS['__phpunit_referer'] ?? false;
            }
        }

        // The filter logs the chosen recipient; keep the test output clean.
        ini_set('error_log', '/dev/null');

        $GLOBALS['__phpunit_post_permalinks'][self::CONTACT_PAGE_ID] = 'https://www.amnesty.fr/contact/';
        $GLOBALS['__phpunit_referer'] = 'https://www.amnesty.fr/contact/';

        require_once dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/includes/jetpack/contact-form.php';
    }

    protected function tearDown(): void
    {
        $_POST = [];
    }

    public static function subjects(): iterable
    {
        yield 'donations' => ['Vos dons, votre adhésion, votre abonnement à la Chronique', 'smd@amnesty.fr'];
        yield 'login issue' => ['Un problème de connexion', 'smd@amnesty.fr'];
        // WordPress slashes $_POST, hence the escaped apostrophe.
        yield 'activism' => ["L\\'engagement militant pour agir avec nous", 'mobilisation@amnesty.fr'];
        yield 'recruitment' => ['Les recrutements / stages', 'rh@amnesty.fr'];
    }

    #[DataProvider('subjects')]
    public function testSubjectSelectsItsRecipient(string $subject, string $expected): void
    {
        self::assertSame($expected, $this->sendFromContactPage($subject)['to']);
    }

    public function testUnknownSubjectKeepsTheFormRecipient(): void
    {
        self::assertSame(self::DEFAULT_RECIPIENT, $this->sendFromContactPage('Autre chose')['to']);
    }

    public function testMailSentFromAnotherPageIsLeftAlone(): void
    {
        $GLOBALS['__phpunit_referer'] = 'https://www.amnesty.fr/autre-page/';

        self::assertSame(self::DEFAULT_RECIPIENT, $this->sendFromContactPage('Les recrutements / stages')['to']);
    }

    /**
     * @return array<string, mixed>
     */
    private function sendFromContactPage(string $subject): array
    {
        $_POST = [
            'contact-form-id' => (string) self::FORM_ID,
            'g' . self::FORM_ID => $subject,
        ];

        $filters = $GLOBALS['__phpunit_registered_filters']['wp_mail'] ?? [];
        self::assertCount(1, $filters);

        return $filters[0](['to' => self::DEFAULT_RECIPIENT, 'subject' => 'Contact', 'message' => '']);
    }
}
