<?php

$email = '';
$title = 'Une erreur est survenue';

$reset_email_url = '';

if (!isset($_GET['user'])) {
    $error_message = "Nous ne pouvons récupérer l'utilisateur associé à l'identifiant.";

} else {
    // Prefill only: looking the account up would tell whether the address is known.
    $prefill_email = is_string($_GET['user']) ? sanitize_email(wp_unslash($_GET['user'])) : '';
    if (is_email($prefill_email)) {
        $email = $prefill_email;
    }
}

$error_message = '';

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email']) && isset($_POST['password'])) {
    $email = sanitize_email($_POST['email']);
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only hashed, sanitizing would change the password.
    $password = $_POST['password'];

    // Checked before anything looks at the address, so a blocked client gets
    // the same answer whether or not the address has an account.
    $blocked_for = aif_login_blocked_for_seconds();
    if ($blocked_for > 0) {
        status_header(429);
        header('Retry-After: ' . $blocked_for);
        $title = 'Une erreur est survenue';
        $error_message = AIF_LOGIN_RATE_LIMIT_MESSAGE;
    } elseif (($turnstile_error = verify_turnstile(switchable: true)) !== null) {
        $title = 'Une erreur est survenue';
        $error_message = turnstile_friendly_error($turnstile_error);
    } else {
        $stored_user = get_user_by('email', $email);

        // Unknown address and wrong password get the same answer; account
        // details are only shown once the password is known to be right.
        // Hash the password even for an unknown address, so both cases take
        // about the same time.
        $password_matches = $stored_user
            ? aif_check_login_password($stored_user, $password)
            : wp_check_password($password, wp_hash_password('aif-unknown-account'));
        if (!$stored_user || !$password_matches) {
            aif_register_failed_login_from_ip();
            $error_message = 'Mauvais email ou mot de passe';
        } elseif (!aif_is_subscriber($stored_user)) {
            $error_message = "Ce compte ne permet pas d'accéder à la rubrique Mes dons.";
        } else {
            // Staff accounts are verified by administrators; only subscribers
            // use the self-registration email verification flow.
            if (!aif_is_unverified_subscriber($stored_user)) {

                $creds = [
                    'user_login' => $email,
                    'user_password' => $password,
                    'remember' => true,
                ];

                $sf_member = aif_validate_salesforce_member(get_salesforce_member_data($email));
                if (is_wp_error($sf_member)) {
                    aif_log_salesforce_error($sf_member);
                    $error_message = AIF_SALESFORCE_SERVICE_UNAVAILABLE_MESSAGE;
                } elseif (aif_is_salesforce_contact_absent($sf_member) || !has_access_to_donation_space($sf_member)) {
                    $error_message = "L'adresse email renseignée ne trouve pas de correspondance dans notre système";
                } else {
                    store_SF_user_ID($stored_user->ID, $sf_member->Id);
                    $user = wp_signon($creds, true);

                    if (!is_wp_error($user)) {
                        wp_set_current_user($user->ID);
                        $verification_url = get_permalink(get_page_by_path('mon-espace'));
                        // redirect_to comes from the URL: only follow it to this site, and
                        // fall back to the donor space rather than wp_safe_redirect()'s wp-admin.
                        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_validate_redirect() is the sanitizer.
                        $redirect_to = wp_validate_redirect(wp_unslash($_GET['redirect_to'] ?? ''), $verification_url);
                        wp_safe_redirect($redirect_to ?: $verification_url);
                        exit;
                    } else {
                        $error_message = 'Mauvais email ou mot de passe';
                    }
                }

            } else {
                $verification_url = esc_url(add_query_arg([
                    'user' => rawurlencode($email),
                ], get_permalink(get_page_by_path('verifier-votre-email'))));

                $title = 'Votre email ne semble pas encore vérifié';
                $error_message = "Pour le faire veuillez vous rendre sur la page <a class='aif-link--primary' href='{$verification_url}'> Vérifier mon email</a>.";
            }
        }
    }
}

$image_url = get_template_directory_uri() . '/assets/images/login-background.png';
?>

<?php get_header(); ?>

<main class="aif-login-page">
	<div class="login-form-container">
		<div class="login-form-header">
			<span class="login-form-title">Mon espace</span>
			<div class="login-form-logo">
				<?php
                if (function_exists('amnesty_logo')) {
                    amnesty_logo();
                }
?>
			</div>
		</div>
		<div class="login-form">
			<h3 class="login-title">Connexion</h3>
			<form class="aif-form-container" role="form" method="POST" action="">
				<?php $turnstile_site_key = aif_turnstile_site_key(switchable: true); ?>
				<?php if ($turnstile_site_key) : ?>
				<div class="cf-turnstile" data-callback="aifTurnstileSuccess" data-error-callback="aifTurnstileFailure" data-expired-callback="aifTurnstileFailure" data-timeout-callback="aifTurnstileFailure" data-unsupported-callback="aifTurnstileFailure" data-sitekey="<?php echo esc_attr($turnstile_site_key); ?>"></div>
				<?php endif; ?>
				<label for="email" class="sr-only">Votre adresse email (obligatoire)</label>
				<input placeholder="Email"
				       value="<?= esc_attr($email) ?>" class="aif-input" type="email" name="email" id="email"
				       autocomplete="email" required="true">
				<div class="aif-password-container">
					<label class="aif-password-container__label sr-only" for="password">Votre mot de passe
						(obligatoire)</label>
					<div class="aif-password-container__input-wrapper">
						<input placeholder="Mot de passe" class="aif-password-container__input aif-input"
						       name="password" aria-describedby="passwordHelp passphraseRequirements" type="password"
						       id="password" autocomplete="new-password" required aria-required="true"
						       oninput="checkPassphraseStrength()">
					</div>
					<?php
    if (!empty($error_message)) {
        aif_include_partial('alert', [
            'state' => 'error',
            'title' => $title,
            'content' => $error_message]);

    };
?>
				</div>
				<div class="aif-flex aif-justify-end">
					<div>
						<a class="aif-link--primary aif-block"
						   href="<?= esc_url(get_permalink(get_page_by_path('mot-de-passe-oublie'))) ?>">
							Mot de passe oublié ?
						</a>
						<a class="aif-link--primary aif-block"
						   href="<?= esc_url(get_permalink(get_page_by_path('probleme-connexion'))) ?>">
							Un problème de connexion ?
						</a>
					</div>
				</div>
				<div class="custom-button-block center">
					<button type="submit" class="custom-button">
						<div class='content bg-yellow medium'>
							<div class="icon-container">
								<svg
									xmlns="http://www.w3.org/2000/svg"
									fill="none"
									viewBox="0 0 24 24"
									strokeWidth="1.5"
									stroke="currentColor"
								>
									<path
										strokeLinecap="round"
										strokeLinejoin="round"
										d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"
									/>
								</svg>
							</div>
							<div class="button-label">Se connecter</div>
						</div>
					</button>
				</div>
			</form>
			<div class="no-account-section">
				<span class="first-connection">Première connexion ?</span>
				<p class="description">La création de votre espace n’est pas automatique lorsque vous faites un don. Si
					vous n’avez jamais créé votre espace, merci de cliquer sur “Créer votre compte”.</p>
				<a href="<?= esc_url(get_permalink(get_page_by_path('creer-votre-compte'))) ?>"
				   class="aif-link--primary create-account aif-block">Créer votre compte</a>
			</div>
		</div>
		<div class="login-form-decorative-image-wrapper">
			<div class="login-form-decorative-image"></div>
		</div>
	</div>
</main>

<?php get_footer(); ?>
