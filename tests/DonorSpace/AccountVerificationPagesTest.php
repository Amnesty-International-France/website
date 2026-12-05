<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/apex-search-fixture.php';

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AccountVerificationPagesTest extends TestCase
{
    private const EMAIL = 'donor+tag@example.test';
    private const RESEND_ANSWER = 'Si votre adresse correspond à un compte, un code arrivera';

    private string $errorLog;
    private string|false $previousErrorLog;

    protected function setUp(): void
    {
        $this->errorLog = tempnam(sys_get_temp_dir(), 'error-log');
        $this->previousErrorLog = ini_set('error_log', $this->errorLog);

        require_once __DIR__ . '/account-verification-page-stubs.php';
        require_once __DIR__ . '/html-helpers.php';
        require_once dirname(__DIR__, 2) . '/wp-content/plugins/aif-donor-space/includes/sales-force/user-data.php';
        require_once dirname(__DIR__, 2) . '/wp-content/plugins/aif-donor-space/includes/authorization.php';
        require_once dirname(__DIR__, 2) . '/wp-content/plugins/aif-donor-space/includes/domain/2FA/index.php';
        require_once dirname(__DIR__, 2) . '/wp-content/plugins/aif-donor-space/includes/domain/email-verification/index.php';
        require_once dirname(__DIR__, 2) . '/wp-content/plugins/aif-donor-space/includes/domain/user-authentification.php';

        $GLOBALS['__phpunit_users'] = [];
        $GLOBALS['__phpunit_user_meta'] = [];
        $GLOBALS['__phpunit_inserted_users'] = [];
        $GLOBALS['__phpunit_current_user_id'] = 0;
        $GLOBALS['__phpunit_signons'] = [];
        $GLOBALS['__phpunit_signon_result'] = new WP_Error('invalid_credentials', 'Invalid credentials');
        $GLOBALS['__phpunit_sent_mails'] = [];
        $GLOBALS['__phpunit_mail_response'] = ['response' => ['code' => 200]];
        $GLOBALS['__phpunit_wp_remote_calls'] = [];
        $this->queueEligibleDonor();
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousErrorLog);
        if (is_file($this->errorLog)) {
            unlink($this->errorLog);
        }
    }

    private function queueEligibleDonor(): void
    {
        $responses = apexSearchFixture();
        $GLOBALS['__phpunit_wp_remote_response_queue'] = [
            ['response' => ['code' => 200], 'body' => json_encode($responses['donor'])],
            ['response' => ['code' => 200], 'body' => '{"FirstName":"Ada","LastName":"Lovelace"}'],
        ];
    }

    private function render(string $page, array $get, array $post, ?string $method = 'POST'): string
    {
        $_GET = $get;
        $_POST = $post;
        if (null === $method) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $method;
        }

        ob_start();
        try {
            require dirname(__DIR__, 2) . '/wp-content/themes/humanity-theme/' . $page;

            return (string) ob_get_contents();
        } catch (AccountVerificationRedirect $redirect) {
            return 'redirect:' . $redirect->getMessage();
        } finally {
            ob_end_clean();
        }
    }

    #[DataProvider('accountStateProvider')]
    public function testFailedDeliveryKeepsSignupRecoverableWithoutCreatingADuplicate(bool $existing): void
    {
        if ($existing) {
            $GLOBALS['__phpunit_users'][42] = new WP_User(['subscriber'], 42, self::EMAIL);
        }
        $GLOBALS['__phpunit_mail_response'] = new WP_Error('http_request_failed', 'Mail service unavailable');

        $html = $this->render('page-creer-votre-compte.php', [], ['email' => self::EMAIL]);

        self::assertStringContainsString('Mailgun failed to send mail with template "2facode": http_request_failed', (string) file_get_contents($this->errorLog));
        self::assertStringContainsString("L'envoi du code de vérification a échoué", $html);
        self::assertStringContainsString('Créer mon compte', $html);
        self::assertFalse(get_email_is_verified(42));
        self::assertCount($existing ? 0 : 1, $GLOBALS['__phpunit_inserted_users']);

        // A second POST can reuse the unverified account and send a fresh code.
        $GLOBALS['__phpunit_mail_response'] = ['response' => ['code' => 200]];
        $this->queueEligibleDonor();
        try {
            aif_handle_account_creation_request();
            self::fail('Successful delivery should redirect to verification.');
        } catch (AccountVerificationRedirect $redirect) {
            self::assertSame('https://wordpress.example.test/verifier-votre-email/?user=donor%2Btag%40example.test', $redirect->getMessage());
        }

        self::assertCount($existing ? 0 : 1, $GLOBALS['__phpunit_inserted_users']);
        self::assertCount(2, $GLOBALS['__phpunit_sent_mails']);
        $mail = $GLOBALS['__phpunit_sent_mails'][1];
        self::assertSame(self::EMAIL, $mail['to']);
        self::assertTrue(is_2fa_code_valid(42, json_decode($mail['t:variables'], true)['code']));
    }

    public static function accountStateProvider(): iterable
    {
        yield 'new account' => [false];
        yield 'existing unverified subscriber' => [true];
    }

    public function testSuccessfulSignupStillRedirectsToVerification(): void
    {
        $result = $this->render('page-creer-votre-compte.php', [], ['email' => self::EMAIL]);

        self::assertSame('redirect:https://wordpress.example.test/verifier-votre-email/?user=donor%2Btag%40example.test', $result);
        self::assertCount(1, $GLOBALS['__phpunit_sent_mails']);
        self::assertFalse(get_email_is_verified(42));
    }

    public function testResendForANonSubscriberAnswersLikeASubscriberWithoutSendingACode(): void
    {
        $GLOBALS['__phpunit_users'][42] = new WP_User(['editor'], 42, self::EMAIL, 'staff', 'native-reset-key', 'existing-password');
        update_user_meta(42, 'email-verfied', '1');

        $html = $this->render('page-verifier-votre-email.php', ['user' => self::EMAIL], ['form_action' => '2FA_send_code']);

        self::assertStringContainsString(self::RESEND_ANSWER, $html);

        // Regression guard: only the login page shows this message. Shown here, it would tell a non-subscriber account apart from a donor.
        self::assertStringNotContainsString('Ce compte ne permet pas d\'accéder à "Mon Espace".', $html);

        self::assertStringNotContainsString('Vous semblez déjà avoir un compte', $html);
        self::assertStringNotContainsString("href='https://wordpress.example.test/connectez-vous/'", $html);
        self::assertStringNotContainsString('Votre compte n\'existe pas', $html);
        self::assertStringNotContainsString("href='/creer-votre-compte'", $html);
        self::assertSame([], $GLOBALS['__phpunit_sent_mails']);
        self::assertSame('1', get_user_meta(42, 'email-verfied', true));
        self::assertSame('', get_user_meta(42, '2fa_code_hash', true));
        self::assertSame('existing-password', get_userdata(42)->user_pass);
        self::assertSame('native-reset-key', get_userdata(42)->user_activation_key);
    }

    public function testResendForAnAbsentAccountGetsTheUsualAnswer(): void
    {
        $html = $this->render('page-verifier-votre-email.php', ['user' => self::EMAIL], ['form_action' => '2FA_send_code']);

        self::assertStringContainsString(self::RESEND_ANSWER, $html);
        self::assertStringNotContainsString("href='/creer-votre-compte'", $html);
        self::assertStringNotContainsString('Votre compte n\'existe pas', $html);
        self::assertSame([], $GLOBALS['__phpunit_sent_mails']);
        self::assertSame([], $GLOBALS['__phpunit_inserted_users']);
    }

    public function testResendForAnEligibleSubscriberStillSendsACode(): void
    {
        $GLOBALS['__phpunit_users'][42] = new WP_User(['subscriber'], 42, self::EMAIL);

        $html = $this->render('page-verifier-votre-email.php', ['user' => self::EMAIL], ['form_action' => '2FA_send_code']);

        self::assertStringContainsString(self::RESEND_ANSWER, $html);
        self::assertCount(1, $GLOBALS['__phpunit_sent_mails']);
        $mail = $GLOBALS['__phpunit_sent_mails'][0];
        self::assertSame(self::EMAIL, $mail['to']);
        self::assertTrue(is_2fa_code_valid(42, json_decode($mail['t:variables'], true)['code']));
    }

    public function testHistoricallyVerifiedSubscriberLogsInWithTheExistingPassword(): void
    {
        $user = new WP_User(['subscriber'], 42, self::EMAIL, self::EMAIL, 'existing-reset-key', 'existing-password');
        $GLOBALS['__phpunit_users'][42] = $user;
        $GLOBALS['__phpunit_signon_result'] = $user;
        update_user_meta(42, 'email-verfied', '1');

        $result = $this->render('page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'existing-password']);

        self::assertSame('redirect:https://wordpress.example.test/mon-espace/', $result);
        self::assertSame([[
            'credentials' => ['user_login' => self::EMAIL, 'user_password' => 'existing-password', 'remember' => true],
            'secure_cookie' => true,
        ]], $GLOBALS['__phpunit_signons']);
        self::assertSame(42, get_current_user_id());
        self::assertSame('1', get_user_meta(42, 'email-verfied', true));
        self::assertSame('existing-password', $user->user_pass);
        self::assertSame('existing-reset-key', $user->user_activation_key);
        self::assertSame([], $GLOBALS['__phpunit_sent_mails']);
        self::assertSame([], $GLOBALS['__phpunit_inserted_users']);
        self::assertSame('', get_user_meta(42, '2fa_code_hash', true));
    }

    public function testOpeningVerificationPageDoesNotSendACode(): void
    {
        $GLOBALS['__phpunit_users'][42] = new WP_User(['subscriber'], 42, self::EMAIL);

        $html = $this->render('page-verifier-votre-email.php', ['user' => self::EMAIL], [], 'GET');

        self::assertStringContainsString('Recevoir un nouveau code', $html);
        self::assertSame([], $GLOBALS['__phpunit_sent_mails']);
        self::assertSame([], $GLOBALS['__phpunit_wp_remote_calls']);
    }

    public static function failedMailResponses(): iterable
    {
        yield 'transport error' => [new WP_Error('http_request_failed', 'Mail service unavailable'), ': http_request_failed (Mail service unavailable)'];
        yield 'HTTP 204' => [['response' => ['code' => 204]], ' and returned HTTP code 204: '];
        yield 'HTTP 400' => [['response' => ['code' => 400]], ' and returned HTTP code 400: '];
        yield 'HTTP 401' => [['response' => ['code' => 401]], ' and returned HTTP code 401: '];
        yield 'HTTP 429' => [['response' => ['code' => 429]], ' and returned HTTP code 429: '];
        yield 'HTTP 500' => [['response' => ['code' => 500]], ' and returned HTTP code 500: '];
        yield 'missing status' => [[], ' and returned HTTP code 0: '];
    }

    #[DataProvider('failedMailResponses')]
    public function testFailedResendDisplaysAnErrorAndAllowsRetry(mixed $response, string $expectedLog): void
    {
        $GLOBALS['__phpunit_users'][42] = new WP_User(['subscriber'], 42, self::EMAIL, '', '', 'existing-password');
        $GLOBALS['__phpunit_mail_response'] = $response;

        $html = $this->render('page-verifier-votre-email.php', ['user' => self::EMAIL], ['form_action' => '2FA_send_code']);

        self::assertStringContainsString("L'envoi du code de vérification a échoué", $html);
        self::assertStringContainsString('Recevoir un nouveau code', $html);
        self::assertStringNotContainsString('Nous avons bien reçu votre demande', $html);
        self::assertStringContainsString('Mailgun failed to send mail with template "2facode"' . $expectedLog, (string) file_get_contents($this->errorLog));
        self::assertCount(1, $GLOBALS['__phpunit_sent_mails']);
        self::assertFalse(get_email_is_verified(42));
        self::assertSame('existing-password', get_userdata(42)->user_pass);
    }

    /**
     * @throws JsonException
     */
    public function testResetPasswordEmailIsSentWithTheAuthenticationUrl(): void
    {
        $url = 'https://wordpress.example.test/mot-de-passe-oublie/?token=reset-token';

        self::assertTrue(send_reset_password_email(self::EMAIL, $url));
        self::assertCount(1, $GLOBALS['__phpunit_sent_mails']);

        $mail = $GLOBALS['__phpunit_sent_mails'][0];
        self::assertSame(self::EMAIL, $mail['to']);
        self::assertSame('espace-don réinitialisation du mot de passe', $mail['template']);
        self::assertSame(['url' => $url], json_decode($mail['t:variables'], true, 512, JSON_THROW_ON_ERROR));
        self::assertSame('', (string) file_get_contents($this->errorLog));
    }

    #[DataProvider('failedMailResponses')]
    public function testFailedResetPasswordEmailIsReportedAndLogged(mixed $response, string $expectedLog): void
    {
        $GLOBALS['__phpunit_mail_response'] = $response;
        self::assertFalse(send_reset_password_email(self::EMAIL, 'https://wordpress.example.test/mot-de-passe-oublie/?token=reset-token'));

        self::assertCount(1, $GLOBALS['__phpunit_sent_mails']);
        self::assertStringContainsString('Mailgun failed to send mail with template "espace-don réinitialisation du mot de passe"' . $expectedLog, (string) file_get_contents($this->errorLog));
    }

    public function testHttpRejectionKeepsSignupOnTheExistingForm(): void
    {
        $GLOBALS['__phpunit_mail_response'] = ['response' => ['code' => 401]];

        $html = $this->render('page-creer-votre-compte.php', [], ['email' => self::EMAIL]);

        self::assertStringContainsString("L'envoi du code de vérification a échoué", $html);
        self::assertStringContainsString('Créer mon compte', $html);
        self::assertCount(1, $GLOBALS['__phpunit_inserted_users']);
        self::assertCount(1, $GLOBALS['__phpunit_sent_mails']);
        self::assertFalse(get_email_is_verified(42));
    }

    public static function deniedContacts(): iterable
    {
        $responses = apexSearchFixture();
        yield 'provider absence' => [$responses['absent']];
        yield 'known ineligible contact' => [$responses['ineligible']];
        yield 'ineligible contact with nullable ancillary flags' => [array_replace($responses['ineligible'], [
            'isAncienMembre' => null,
            'hasMandatActif' => null,
            'hasEspaceDon' => null,
        ])];
        yield 'member without donation space' => [array_replace($responses['member'], ['hasEspaceDon' => false])];
        yield 'donor without hasEspaceDon' => [array_diff_key($responses['donor'], ['hasEspaceDon' => true])];
        yield 'donor with nullable ancillary flags' => [array_replace($responses['donor'], [
            'isAncienMembre' => null,
            'hasMandatActif' => null,
            'hasEspaceDon' => null,
        ])];
    }

    #[DataProvider('deniedContacts')]
    public function testSignupDeniesAbsentAndIneligibleContactsLikeASuccessfulSignup(array $response): void
    {
        $GLOBALS['__phpunit_wp_remote_response_queue'][0]['body'] = json_encode($response);

        $result = $this->render('page-creer-votre-compte.php', [], ['email' => self::EMAIL]);

        self::assertSame('redirect:https://wordpress.example.test/verifier-votre-email/?user=donor%2Btag%40example.test', $result);
        self::assertSame([], $GLOBALS['__phpunit_sent_mails']);
        self::assertSame([], $GLOBALS['__phpunit_inserted_users']);
        self::assertCount(1, $GLOBALS['__phpunit_wp_remote_calls']);
    }

    #[DataProvider('deniedContacts')]
    public function testCodeResendDoesNotSendToAbsentOrIneligibleContacts(array $response): void
    {
        $GLOBALS['__phpunit_users'][42] = new WP_User(['subscriber'], 42, self::EMAIL);
        $GLOBALS['__phpunit_wp_remote_response_queue'][0]['body'] = json_encode($response);

        $html = $this->render('page-verifier-votre-email.php', ['user' => self::EMAIL], ['form_action' => '2FA_send_code']);

        self::assertStringContainsString(self::RESEND_ANSWER, $html);
        self::assertStringNotContainsString('Utilisateur inconnu', $html);
        self::assertStringNotContainsString(AIF_SALESFORCE_SERVICE_UNAVAILABLE_MESSAGE, $html);
        self::assertSame([], $GLOBALS['__phpunit_sent_mails']);
    }

    #[DataProvider('deniedContacts')]
    public function testLoginDoesNotAuthenticateAbsentOrIneligibleContacts(array $response): void
    {
        $GLOBALS['__phpunit_users'][42] = new WP_User(['subscriber'], 42, self::EMAIL, '', '', 'password');
        store_email_is_verified(42);
        $GLOBALS['__phpunit_wp_remote_response_queue'][0]['body'] = json_encode($response);

        $html = $this->render('page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'password']);

        self::assertStringContainsString('ne trouve pas de correspondance', $html);
        self::assertStringNotContainsString(AIF_SALESFORCE_SERVICE_UNAVAILABLE_MESSAGE, $html);
        self::assertSame([], $GLOBALS['__phpunit_signons']);
        self::assertSame(0, get_current_user_id());
        self::assertSame('', get_user_meta(42, 'user_SF_ID', true));
    }

    public static function eligibleContacts(): iterable
    {
        $responses = apexSearchFixture();
        yield 'eligible donor' => [$responses['donor']];
        yield 'eligible donor with nullable ancillary flags' => [array_replace($responses['donor'], [
            'isAncienMembre' => null,
            'hasMandatActif' => null,
        ])];
        yield 'former member with donation space' => [$responses['former_member']];
    }

    #[DataProvider('eligibleContacts')]
    public function testSignupCreatesTheAccountOfEligibleContacts(array $response): void
    {
        $GLOBALS['__phpunit_wp_remote_response_queue'][0]['body'] = json_encode($response);

        $result = $this->render('page-creer-votre-compte.php', [], ['email' => self::EMAIL]);

        self::assertSame('redirect:https://wordpress.example.test/verifier-votre-email/?user=donor%2Btag%40example.test', $result);
        self::assertSame([self::EMAIL], array_column($GLOBALS['__phpunit_inserted_users'], 'user_email'));
        self::assertSame([self::EMAIL], array_column($GLOBALS['__phpunit_sent_mails'], 'to'));
    }

    #[DataProvider('eligibleContacts')]
    public function testCodeResendSendsACodeToEligibleContacts(array $response): void
    {
        $GLOBALS['__phpunit_users'][42] = new WP_User(['subscriber'], 42, self::EMAIL);
        $GLOBALS['__phpunit_wp_remote_response_queue'][0]['body'] = json_encode($response);

        $html = $this->render('page-verifier-votre-email.php', ['user' => self::EMAIL], ['form_action' => '2FA_send_code']);

        self::assertStringContainsString(self::RESEND_ANSWER, $html);
        self::assertSame([self::EMAIL], array_column($GLOBALS['__phpunit_sent_mails'], 'to'));
    }

    #[DataProvider('eligibleContacts')]
    public function testLoginAuthenticatesVerifiedEligibleContacts(array $response): void
    {
        $user = new WP_User(['subscriber'], 42, self::EMAIL, '', '', 'password');
        $GLOBALS['__phpunit_users'][42] = $user;
        $GLOBALS['__phpunit_signon_result'] = $user;
        store_email_is_verified(42);
        $GLOBALS['__phpunit_wp_remote_response_queue'][0]['body'] = json_encode($response);

        $html = $this->render('page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'password']);

        self::assertSame('redirect:https://wordpress.example.test/mon-espace/', $html);
        self::assertSame([[
            'credentials' => ['user_login' => self::EMAIL, 'user_password' => 'password', 'remember' => true],
            'secure_cookie' => true,
        ]], $GLOBALS['__phpunit_signons']);
        self::assertSame(42, get_current_user_id());
        self::assertSame($response['Id'], get_user_meta(42, 'user_SF_ID', true));
    }

    public static function loginRedirects(): iterable
    {
        yield 'page of the site' => ['https://wordpress.example.test/mon-espace/recus-fiscaux/', 'https://wordpress.example.test/mon-espace/recus-fiscaux/'];
        yield 'relative path' => ['/mon-espace/recus-fiscaux/', '/mon-espace/recus-fiscaux/'];
        yield 'external site' => ['https://site-malveillant.example/session-expiree', 'https://wordpress.example.test/mon-espace/'];
        yield 'protocol-relative external site' => ['//site-malveillant.example/session-expiree', 'https://wordpress.example.test/mon-espace/'];
        yield 'external site behind credentials' => ['https://wordpress.example.test@site-malveillant.example/', 'https://wordpress.example.test/mon-espace/'];
        yield 'javascript scheme' => ['javascript:alert(1)', 'https://wordpress.example.test/mon-espace/'];
        yield 'empty value' => ['', 'https://wordpress.example.test/mon-espace/'];
    }

    #[DataProvider('loginRedirects')]
    public function testLoginOnlyFollowsRedirectToWithinTheSite(string $redirectTo, string $expected): void
    {
        $user = new WP_User(['subscriber'], 42, self::EMAIL, '', '', 'password');
        $GLOBALS['__phpunit_users'][42] = $user;
        $GLOBALS['__phpunit_signon_result'] = $user;
        store_email_is_verified(42);

        $result = $this->render('page-connectez-vous.php', ['redirect_to' => $redirectTo], ['email' => self::EMAIL, 'password' => 'password']);

        self::assertSame('redirect:' . $expected, $result);
        self::assertSame(42, get_current_user_id());
    }

    public function testLoginChecksThePasswordAsTyped(): void
    {
        $user = new WP_User(['subscriber'], 42, self::EMAIL, self::EMAIL, '', 'mot  de<passe%41');
        $GLOBALS['__phpunit_users'][42] = $user;
        $GLOBALS['__phpunit_signon_result'] = $user;
        store_email_is_verified(42);

        $this->render('page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'mot  de<passe%41']);

        self::assertSame('mot  de<passe%41', $GLOBALS['__phpunit_signons'][0]['credentials']['user_password']);
    }

    /**
     * Until October 2026, sign-up and login ran the password through
     * sanitize_text_field(): accounts created then hold the hash of that form,
     * here without the tag (MAINT-418).
     */
    public function testPasswordStoredInItsLegacySanitizedFormStillLogsInAndIsRehashedAsTyped(): void
    {
        $user = $this->verifiedSubscriberWithPassword('motpasse');
        $GLOBALS['__phpunit_signon_result'] = $user;

        $result = $this->render('page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'mot<b>passe']);

        self::assertSame('redirect:https://wordpress.example.test/mon-espace/', $result);
        self::assertSame('mot<b>passe', $user->user_pass);
        self::assertSame([42], $GLOBALS['__phpunit_password_sets']);
        self::assertSame('mot<b>passe', $GLOBALS['__phpunit_signons'][0]['credentials']['user_password']);
        self::assertSame(0, aif_login_rate_limit_window()['count']);
    }

    /**
     * WordPress hashes the trimmed password: a right password typed with a
     * trailing space logs in without rehashing the account.
     */
    public function testRightPasswordWithASurroundingSpaceLogsInWithoutRehash(): void
    {
        $user = $this->verifiedSubscriberWithPassword('motdepasse');
        $GLOBALS['__phpunit_signon_result'] = $user;

        $result = $this->render('page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'motdepasse ']);

        self::assertSame('redirect:https://wordpress.example.test/mon-espace/', $result);
        self::assertSame('motdepasse', $user->user_pass);
        self::assertSame([], $GLOBALS['__phpunit_password_sets']);
    }

    public function testWrongPasswordIsNotAcceptedThroughTheLegacySanitizedForm(): void
    {
        $user = $this->verifiedSubscriberWithPassword('motpasse');
        $GLOBALS['__phpunit_signon_result'] = $user;

        $html = $this->render('page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'autre<b>passe']);

        self::assertStringContainsString('Mauvais email ou mot de passe', $html);
        self::assertSame('motpasse', $user->user_pass);
        self::assertSame([], $GLOBALS['__phpunit_password_sets']);
        self::assertSame([], $GLOBALS['__phpunit_signons']);
        self::assertSame(1, aif_login_rate_limit_window()['count']);
    }

    private function verifiedSubscriberWithPassword(string $storedPassword): WP_User
    {
        $user = new WP_User(['subscriber'], 42, self::EMAIL, self::EMAIL, '', $storedPassword);
        $GLOBALS['__phpunit_users'][42] = $user;
        $GLOBALS['__phpunit_password_sets'] = [];
        store_email_is_verified(42);

        return $user;
    }

    public function testLoginFormEscapesTheSubmittedEmail(): void
    {
        $html = $this->render('page-connectez-vous.php', [], ['email' => 'donor"><script>alert(1)</script>@example.test', 'password' => 'password']);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('value="donor&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;@example.test"', $html);
    }

    public function testForgottenPasswordAnswerDoesNotEchoTheSubmittedEmail(): void
    {
        // A submitted request always gets the confirmation instead of the form.
        $html = $this->render('page-mot-de-passe-oublie.php', [], ['email' => 'donor"><script>alert(1)</script>@example.test']);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('alert(1)', $html);
    }

    public static function pageLinks(): iterable
    {
        yield 'login: forgotten password' => ['page-connectez-vous.php', 'mot-de-passe-oublie'];
        yield 'login: connection problem' => ['page-connectez-vous.php', 'probleme-connexion'];
        yield 'login: account creation' => ['page-connectez-vous.php', 'creer-votre-compte'];
        yield 'account creation: login' => ['page-creer-votre-compte.php', 'connectez-vous'];
    }

    #[DataProvider('pageLinks')]
    public function testPageLinksEscapeThePermalink(string $page, string $slug): void
    {
        $GLOBALS['__phpunit_post_permalinks'][get_page_by_path($slug)->ID] = 'https://wordpress.example.test/' . $slug . '/"><script>alert(1)</script>';

        $html = $this->render($page, [], [], 'GET');

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('href="https://wordpress.example.test/' . $slug . '/', $html);
    }

    public static function accountPages(): iterable
    {
        yield 'login' => ['page-connectez-vous.php'];
        yield 'account creation' => ['page-creer-votre-compte.php'];
        yield 'email verification' => ['page-verifier-votre-email.php'];
        yield 'forgotten password' => ['page-mot-de-passe-oublie.php'];
    }

    #[DataProvider('accountPages')]
    public function testPageRendersWithoutRequestMethodOrWarning(string $page): void
    {
        set_error_handler(static function (int $level, string $message): never {
            throw new ErrorException($message, 0, $level);
        }, E_WARNING);
        try {
            $html = $this->render($page, ['user' => self::EMAIL], [], null);
        } finally {
            restore_error_handler();
        }

        self::assertStringContainsString('<form', $html);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, int}>
     */
    public static function turnstileWidgetsWhenSwitchedOff(): iterable
    {
        yield 'login' => ['page-connectez-vous.php', [], 0];
        yield 'account creation' => ['page-creer-votre-compte.php', [], 0];
        yield 'email verification' => ['page-verifier-votre-email.php', ['user' => self::EMAIL], 0];
        yield 'password change' => ['page-modifier-mon-mot-de-passe.php', ['user' => self::EMAIL, 'token' => 'token'], 0];
        yield 'forgotten password' => ['page-mot-de-passe-oublie.php', [], 1];
    }

    /**
     * @param array<string, string> $get
     */
    #[DataProvider('turnstileWidgetsWhenSwitchedOff')]
    public function testSwitchedOffTurnstileOnlyHidesTheWidgetOfSwitchableForms(string $page, array $get, int $widgets): void
    {
        $GLOBALS['__phpunit_turnstile_enabled'] = false;

        $html = $this->render($page, $get, [], 'GET');

        self::assertSame($widgets, parse_html($html)->query('//div[contains(@class, "cf-turnstile")]')->length);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function turnstileWidgetsWhenOn(): iterable
    {
        yield 'login' => ['page-connectez-vous.php', []];
        yield 'account creation' => ['page-creer-votre-compte.php', []];
        yield 'email verification' => ['page-verifier-votre-email.php', ['user' => self::EMAIL]];
        yield 'password change' => ['page-modifier-mon-mot-de-passe.php', ['user' => self::EMAIL, 'token' => 'token']];
        yield 'forgotten password' => ['page-mot-de-passe-oublie.php', []];
    }

    /**
     * @param array<string, string> $get
     */
    #[DataProvider('turnstileWidgetsWhenOn')]
    public function testTurnstileWidgetIsShownWhenOn(string $page, array $get): void
    {
        $html = $this->render($page, $get, [], 'GET');

        self::assertGreaterThan(0, parse_html($html)->query('//div[contains(@class, "cf-turnstile") and @data-sitekey="site-key"]')->length);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, array<string, string>, bool}>
     */
    public static function turnstileSubmissions(): iterable
    {
        yield 'login' => ['page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'password'], true];
        yield 'account creation' => ['page-creer-votre-compte.php', [], ['email' => self::EMAIL], true];
        yield 'code check' => ['page-verifier-votre-email.php', ['user' => self::EMAIL], ['form_action' => '2FA_check', '2FA-code' => '000000'], true];
        yield 'code resend' => ['page-verifier-votre-email.php', ['user' => self::EMAIL], ['form_action' => '2FA_send_code'], true];
        yield 'password change' => ['page-modifier-mon-mot-de-passe.php', ['user' => self::EMAIL, 'token' => 'token'], ['password' => 'Password-1234', 'confirm-password' => 'Password-1234'], true];
        yield 'forgotten password' => ['page-mot-de-passe-oublie.php', [], ['email' => self::EMAIL], false];
    }

    /**
     * Login and every signup step follow TURNSTILE_ENABLED; the forgotten-password form keeps Turnstile.
     *
     * @param array<string, string> $get
     * @param array<string, string> $post
     */
    #[DataProvider('turnstileSubmissions')]
    public function testOnlyLoginAndSignupFollowTheSwitch(string $page, array $get, array $post, bool $switchable): void
    {
        $GLOBALS['__phpunit_turnstile_switchable'] = [];

        $this->render($page, $get, $post);

        self::assertSame([$switchable], $GLOBALS['__phpunit_turnstile_switchable']);
    }

    public function testUnverifiedLoginLinkKeepsTheWholeVerificationUrl(): void
    {
        $GLOBALS['__phpunit_users'][42] = new WP_User(['subscriber'], 42, self::EMAIL, self::EMAIL, '', 'password');
        $verification = seed_permalink_with_apostrophe('verifier-votre-email');

        $html = $this->render('page-connectez-vous.php', [], ['email' => self::EMAIL, 'password' => 'password']);

        self::assertContains($verification . '?user=donor%2Btag%40example.test', link_hrefs(parse_html($html)));
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function pagesTitledMonEspace(): iterable
    {
        yield 'account creation' => ['page-creer-votre-compte.php', []];
        yield 'email verification' => ['page-verifier-votre-email.php', ['user' => self::EMAIL]];
        yield 'forgotten password' => ['page-mot-de-passe-oublie.php', []];
        yield 'password change' => ['page-modifier-mon-mot-de-passe.php', ['user' => self::EMAIL, 'token' => 'token']];
    }

    /**
     * @param array<string, string> $get
     */
    #[DataProvider('pagesTitledMonEspace')]
    public function testPageIsTitledMonEspace(string $page, array $get): void
    {
        $html = $this->render($page, $get, [], 'GET');

        self::assertSame(1, parse_html($html)->query('//h1[normalize-space()="Mon Espace"]')->length);
    }
}
