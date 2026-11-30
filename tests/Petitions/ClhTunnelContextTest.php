<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The CLH tunnel shows which campaign petitions were already signed. That state
 * must only come from this browser's own signatures, never from an email
 * address read from a cookie or set by the visitor.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ClhTunnelContextTest extends TestCase
{
    private const VICTIM = 'someone@example.test';

    protected function setUp(): void
    {
        require_once __DIR__ . '/clh-tunnel-stand-ins.php';

        if (!function_exists('get_post_meta')) {
            function get_post_meta(int $post_id, string $key = '', bool $single = false): mixed
            {
                return 0;
            }
        }

        if (!function_exists('get_the_excerpt')) {
            function get_the_excerpt(int $post_id = 0): string
            {
                return '';
            }
        }

        if (!function_exists('get_post_thumbnail_id')) {
            function get_post_thumbnail_id(int $post_id = 0): int
            {
                return 0;
            }
        }

        if (!function_exists('get_local_user')) {
            function get_local_user(string $email): object|false
            {
                $GLOBALS['__phpunit_local_user_lookups'][] = $email;

                return (object) ['id' => 7];
            }
        }

        if (!function_exists('have_signed')) {
            function have_signed(int $petition_id, int $user_id): bool
            {
                return true;
            }
        }

        require_once dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/includes/clh/helpers.php';

        if (!function_exists('amnesty_get_clh_petition_tunnel_url')) {
            function amnesty_get_clh_petition_tunnel_url(): string
            {
                return 'https://example.test/campagne/';
            }
        }

        if (!function_exists('verify_turnstile')) {
            function verify_turnstile(bool $switchable = false): ?string
            {
                return null;
            }
        }

        if (!function_exists('wp_json_encode')) {
            function wp_json_encode(mixed $data): string|false
            {
                return json_encode($data);
            }
        }

        require_once dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/includes/post-types/petitions.php';

        $campaign = new WP_Post();
        $campaign->ID = 10;
        $GLOBALS['__phpunit_clh_campaign'] = $campaign;
        $GLOBALS['__phpunit_clh_petitions'] = [$this->petition(101), $this->petition(102), $this->petition(103)];
        $GLOBALS['__phpunit_local_user_lookups'] = [];
        // An active session makes amnesty_start_secure_session() a no-op.
        ini_set('session.use_cookies', '0');
        ini_set('session.save_path', sys_get_temp_dir());
        session_start();
        $_SESSION = [];
        $_COOKIE = [];
    }

    private function petition(int $id): WP_Post
    {
        $petition = new WP_Post();
        $petition->ID = $id;
        $petition->post_title = 'Pétition ' . $id;
        $petition->post_name = 'petition-' . $id;

        return $petition;
    }

    private function tunnelPage(): WP_Post
    {
        $page = new WP_Post();
        $page->ID = 20;
        $page->post_parent = 10;

        return $page;
    }

    /** @return array<int,bool> */
    private function signedStates(array $context): array
    {
        return array_column($context['selected_posts'], 'already_signed', 'id');
    }

    public function testEmailCookieDoesNotRevealSignatures(): void
    {
        $_COOKIE['clh_user_email'] = self::VICTIM;

        $context = amnesty_get_clh_tunnel_context($this->tunnelPage());

        self::assertSame([101 => false, 102 => false, 103 => false], $this->signedStates($context));
        self::assertSame(0, $context['signed_count']);
        self::assertNull($context['last_signer_email']);
        self::assertSame([], $GLOBALS['__phpunit_local_user_lookups']);
    }

    public function testLegacyEmailCookieIsClearedWithoutSigningAgain(): void
    {
        $_COOKIE['clh_user_email'] = self::VICTIM;

        amnesty_expire_clh_legacy_email_cookie();

        self::assertArrayNotHasKey('clh_user_email', $_COOKIE);
    }

    public function testSkippingDoesNotSetTheSignerEmail(): void
    {
        $GLOBALS['__phpunit_valid_nonces'] = ['nonce'];
        $_POST = [
            'skip_petition'  => '',
            'petition_id'    => '101',
            'clh_skip_nonce' => 'nonce',
            'user_email'     => self::VICTIM,
        ];

        try {
            amnesty_handle_petition_skip();
            self::fail('The skip handler should redirect.');
        } catch (ClhRedirect $redirect) {
            self::assertSame('https://example.test/campagne/', $redirect->getMessage());
        }

        self::assertSame([101], amnesty_get_clh_skipped_petitions());
        self::assertArrayNotHasKey('clh_last_signer_email', $_SESSION);
    }

    public function testSessionEmailDoesNotRevealSignatures(): void
    {
        // Set after signing with an address the visitor typed.
        $_SESSION['clh_last_signer_email'] = self::VICTIM;

        $context = amnesty_get_clh_tunnel_context($this->tunnelPage());

        self::assertSame([101 => false, 102 => false, 103 => false], $this->signedStates($context));
        self::assertSame(self::VICTIM, $context['last_signer_email']);
        self::assertSame([], $GLOBALS['__phpunit_local_user_lookups']);
    }

    public function testPetitionsSignedFromThisBrowserAreShownAsSigned(): void
    {
        $_SESSION['clh_last_signer_email'] = self::VICTIM;
        $_COOKIE['clh_tunnel_active'] = '1';
        $_COOKIE['clh_signed_petition_102'] = '1';

        $context = amnesty_get_clh_tunnel_context($this->tunnelPage());

        self::assertSame([101 => false, 102 => true, 103 => false], $this->signedStates($context));
        self::assertSame(1, $context['signed_count']);
        self::assertNotSame(102, $context['next_petition']['id']);
    }

    /**
     * An expired petition stays in the campaign grid but is no longer a tunnel
     * step: it is left out of the step count, the progress and the next petition.
     */
    public function testExpiredPetitionStaysInGridButIsNotATunnelStep(): void
    {
        $GLOBALS['__phpunit_acf_field_values'][103]['date_de_fin'] = '2020-01-01';
        $_COOKIE['clh_tunnel_active'] = '1';
        $_COOKIE['clh_signed_petition_102'] = '1';
        $_COOKIE['clh_signed_petition_103'] = '1';

        $context = amnesty_get_clh_tunnel_context($this->tunnelPage());

        self::assertSame([101, 102, 103], array_column($context['selected_posts'], 'id'));
        self::assertSame(2, $context['total_steps']);
        self::assertSame(1, $context['signed_count']);
        self::assertSame(101, $context['next_petition']['id'] ?? null);
    }

    /**
     * One run per petition: a tunnel ignoring the parameter would pick each one at
     * random, and pass all three runs once in 27.
     */
    #[DataProvider('campaignPetitionIds')]
    public function testRequestedPetitionIsShown(int $petition_id): void
    {
        $_GET['clh_petition'] = (string) $petition_id;

        $context = amnesty_get_clh_tunnel_context($this->tunnelPage());

        self::assertSame($petition_id, $context['next_petition']['id'] ?? null);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function campaignPetitionIds(): iterable
    {
        yield 'first' => [101];
        yield 'second' => [102];
        yield 'third' => [103];
    }

    public function testConcurrentSignatureResponsesKeepBothPetitions(): void
    {
        $initial_cookies = ['clh_tunnel_active' => '1', 'clh_signed_petition_101' => '1'];

        $_COOKIE = $initial_cookies;
        amnesty_set_clh_signed_petition(102);
        $first_response_cookies = array_diff_key($_COOKIE, $initial_cookies);

        $_COOKIE = $initial_cookies;
        amnesty_set_clh_signed_petition(103);
        $second_response_cookies = array_diff_key($_COOKIE, $initial_cookies);

        $_COOKIE = array_merge($initial_cookies, $first_response_cookies, $second_response_cookies);

        $context = amnesty_get_clh_tunnel_context($this->tunnelPage());

        self::assertSame([101 => true, 102 => true, 103 => true], $this->signedStates($context));
        self::assertSame(3, $context['signed_count']);
        self::assertNull($context['next_petition']);
    }

    public function testBrowserProgressIgnoresSignaturesFromOtherDevices(): void
    {
        self::assertSame(0, amnesty_get_clh_signed_petition_count_for_browser());

        $_COOKIE['clh_tunnel_active'] = '1';
        $_COOKIE['clh_signed_petition_102'] = '1';

        self::assertSame(1, amnesty_get_clh_signed_petition_count_for_browser());
    }

    public function testTunnelCookiesExpireAfterFifteenMinutes(): void
    {
        $GLOBALS['__phpunit_clh_cookie_writes'] = [];

        amnesty_set_clh_signed_petition(101);

        $writes = $GLOBALS['__phpunit_clh_cookie_writes'];
        foreach (['clh_signed_petition_101', 'clh_tunnel_active'] as $name) {
            self::assertEqualsWithDelta(time() + 15 * 60, $writes[$name]['expires'], 2, $name);
            self::assertTrue($writes[$name]['httponly'], $name);
            self::assertSame('Strict', $writes[$name]['samesite'], $name);
        }
    }

    public function testProgressWithoutActivityMarkerIsIgnored(): void
    {
        // Cookies left by the former 30-day lifetime, or past the inactivity window.
        $_COOKIE['clh_signed_petition_102'] = '1';
        $_COOKIE['clh_skipped_petitions'] = '[101]';
        $_SESSION['clh_skipped_petitions'] = [101];

        $context = amnesty_get_clh_tunnel_context($this->tunnelPage());

        self::assertSame([101 => false, 102 => false, 103 => false], $this->signedStates($context));
        self::assertSame([], amnesty_get_clh_skipped_petitions());
        self::assertArrayNotHasKey('clh_skipped_petitions', $_SESSION);
    }

    public function testStaleProgressCookiesAreExpired(): void
    {
        $_COOKIE = [
            'clh_signed_petitions'    => '[101]',
            'clh_signed_petition_102' => '1',
            'clh_skipped_petitions'   => '[103]',
            'other_cookie'            => 'kept',
        ];

        amnesty_expire_stale_clh_tunnel_cookies();

        self::assertSame(['other_cookie' => 'kept'], $_COOKIE);
    }

    public function testActiveProgressIsKeptExceptTheLegacyCookie(): void
    {
        $_COOKIE = [
            'clh_tunnel_active'       => '1',
            'clh_signed_petitions'    => '[101]',
            'clh_signed_petition_102' => '1',
        ];

        amnesty_expire_stale_clh_tunnel_cookies();

        self::assertSame(['clh_tunnel_active' => '1', 'clh_signed_petition_102' => '1'], $_COOKIE);
    }

    public function testSigningRefreshesTheWholeProgress(): void
    {
        $_COOKIE = ['clh_tunnel_active' => '1', 'clh_signed_petition_101' => '1'];
        $_SESSION['clh_skipped_petitions'] = [103];

        $GLOBALS['__phpunit_clh_cookie_writes'] = [];

        amnesty_set_clh_signed_petition(102);

        self::assertSame([101, 102], amnesty_get_clh_signed_petitions());
        // The earlier signature gets a new 15-minute expiry too.
        self::assertEqualsWithDelta(
            time() + 15 * 60,
            $GLOBALS['__phpunit_clh_cookie_writes']['clh_signed_petition_101']['expires'],
            2,
        );
        self::assertSame('[103]', $_COOKIE['clh_skipped_petitions']);
        self::assertSame('1', $_COOKIE['clh_tunnel_active']);
    }

    public function testShownPetitionCarriesItsSlug(): void
    {
        $_GET['clh_petition'] = '102';

        $context = amnesty_get_clh_tunnel_context($this->tunnelPage());

        self::assertSame('petition-102', $context['next_petition']['slug']);
    }

    public function testFirstSignatureStartsTheProgress(): void
    {
        amnesty_set_clh_signed_petition(101);

        self::assertTrue(amnesty_is_clh_tunnel_state_active());
        self::assertSame([101], amnesty_get_clh_signed_petitions());
    }
}
