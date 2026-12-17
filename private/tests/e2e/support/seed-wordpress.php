<?php

/**
 * Insert a published post without triggering save_post or ACF hooks.
 *
 * Some theme hooks make real Salesforce calls, so wp_insert_post() and
 * `wp post create` must not be used by this E2E seed.
 */
function aif_e2e_insert_post(array $overrides): int
{
    global $wpdb;

    $now = current_time('mysql');
    $now_gmt = current_time('mysql', true);
    $defaults = [
        'post_author' => 1,
        'post_date' => $now,
        'post_date_gmt' => $now_gmt,
        'post_content' => '',
        'post_excerpt' => '',
        'post_status' => 'publish',
        'comment_status' => 'closed',
        'ping_status' => 'closed',
        'post_password' => '',
        'to_ping' => '',
        'pinged' => '',
        'post_modified' => $now,
        'post_modified_gmt' => $now_gmt,
        'post_content_filtered' => '',
        'post_parent' => 0,
        'menu_order' => 0,
        'post_type' => 'page',
        'post_mime_type' => '',
        'comment_count' => 0,
    ];

    if (false === $wpdb->insert($wpdb->posts, array_merge($defaults, $overrides))) {
        WP_CLI::error(sprintf(
            'Seed insert failed for %s: %s',
            $overrides['post_name'] ?? '?',
            $wpdb->last_error
        ));
    }

    $post_id = (int) $wpdb->insert_id;
    clean_post_cache($post_id);

    return $post_id;
}

if (get_option('permalink_structure') !== '/%postname%/') {
    update_option('permalink_structure', '/%postname%/');
}

if (!get_page_by_path('mot-de-passe-oublie')) {
    aif_e2e_insert_post([
        'post_title' => 'Mot de passe oublié',
        'post_name' => 'mot-de-passe-oublie',
        'guid' => home_url('/mot-de-passe-oublie/'),
    ]);
}

if (!get_page_by_path('newsletter')) {
    aif_e2e_insert_post([
        'post_title' => 'Newsletter',
        'post_name' => 'newsletter',
        'post_content' => '<!-- wp:pattern {"slug":"amnesty/page-nl-content"} /-->',
        'guid' => home_url('/newsletter/'),
    ]);
}

$front_page = get_page_by_path('accueil-e2e', OBJECT, 'page');
if (!$front_page) {
    $front_page_id = aif_e2e_insert_post([
        'post_title' => 'Accueil (e2e)',
        'post_name' => 'accueil-e2e',
        'post_content' => '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Bienvenue chez Amnesty International France</h1><!-- /wp:heading -->',
        'guid' => home_url('/accueil-e2e/'),
    ]);
} else {
    $front_page_id = (int) $front_page->ID;
}

update_option('show_on_front', 'page');
update_option('page_on_front', $front_page_id);

if (!get_page_by_path('aif-e2e-petition', OBJECT, 'petition')) {
    $petition_id = aif_e2e_insert_post([
        'post_title' => 'Justice pour toustes (e2e)',
        'post_excerpt' => 'Nous demandons la libération immédiate des militant·e·s emprisonné·e·s injustement.',
        'post_name' => 'aif-e2e-petition',
        'post_type' => 'petition',
        'guid' => home_url('/petitions/aif-e2e-petition/'),
    ]);

    update_post_meta($petition_id, 'type', 'petition');
    update_post_meta($petition_id, 'date_de_fin', gmdate('Y-m-d', strtotime('+1 year')));
    update_post_meta($petition_id, 'objectif_signatures', 1000);
}

// The petition signature form's required country <select> gets its options
// exclusively from published fiche_pays posts (cached for an hour in the
// amnesty_fiche_pays_list transient). With none seeded, the form has no valid
// option, HTML5 validation blocks every submit and the spec times out with no
// clue. Do not drop this block.
delete_transient('amnesty_fiche_pays_list');
if (!get_page_by_path('france-e2e', OBJECT, 'fiche_pays')) {
    aif_e2e_insert_post([
        'post_title' => 'France',
        'post_name' => 'france-e2e',
        'post_type' => 'fiche_pays',
        'guid' => home_url('/pays/france-e2e/'),
    ]);
}

$menu_name = 'Main Menu (e2e)';
$menu = wp_get_nav_menu_object($menu_name);
if (!$menu) {
    $menu_id = wp_create_nav_menu($menu_name);
    if (is_wp_error($menu_id)) {
        WP_CLI::error('Seed nav menu failed: ' . $menu_id->get_error_message());
    }

    wp_update_nav_menu_item($menu_id, 0, [
        'menu-item-title' => 'Accueil',
        'menu-item-url' => home_url('/accueil-e2e/'),
        'menu-item-status' => 'publish',
    ]);
    wp_update_nav_menu_item($menu_id, 0, [
        'menu-item-title' => 'Nos pétitions',
        'menu-item-url' => home_url('/petitions/'),
        'menu-item-status' => 'publish',
    ]);
} else {
    $menu_id = (int) $menu->term_id;
}

$locations = get_theme_mod('nav_menu_locations', []);
$locations['main-menu'] = $menu_id;
set_theme_mod('nav_menu_locations', $locations);

if (!get_page_by_path('don')) {
    $donation_page_id = aif_e2e_insert_post([
        'post_title' => 'Faire un don (e2e)',
        'post_name' => 'don',
        'guid' => home_url('/don/'),
    ]);
    update_post_meta($donation_page_id, '_wp_page_template', 'page-don');
}

if (!get_page_by_path('legs')) {
    $legacy_giving_page_id = aif_e2e_insert_post([
        'post_title' => 'Legs et donations (e2e)',
        'post_name' => 'legs',
        'guid' => home_url('/legs/'),
    ]);
    update_post_meta($legacy_giving_page_id, '_wp_page_template', 'page-legs');
}

if (!get_page_by_path('formulaire-legs')) {
    $legacy_giving_form = implode('', [
        '[contact-form to="e2e@example.test" subject="Demande de brochure - legs (e2e)"]',
        '[contact-field label="Civilité" type="radio" options="Madame,Monsieur,Autre" required="1"]',
        '[contact-field label="Nom" type="name" required="1"]',
        '[contact-field label="Prénom" type="name" required="1"]',
        '[contact-field label="Adresse" type="textarea" required="1"]',
        '[contact-field label="Code Postal" type="text" required="1"]',
        '[contact-field label="Ville" type="text" required="1"]',
        '[contact-field label="E-mail" type="email" required="1"]',
        '[contact-field label="Téléphone" type="telephone" required="1"]',
        '[contact-field label="Je souhaite recevoir la brochure" type="checkbox-multiple" options="Par courrier postal,Par email"]',
        // consentType="explicit" renders a real, checkable checkbox. Without it,
        // Jetpack defaults to a hidden, pre-checked "implicit" consent input that
        // always fails client-side validation on submit.
        '[contact-field label="J\'accepte que mes données soient traitées par Amnesty International France" type="consent" consentType="explicit" required="1"]',
        '[/contact-form]',
    ]);

    aif_e2e_insert_post([
        'post_title' => 'Formulaire legs (e2e)',
        'post_name' => 'formulaire-legs',
        'post_content' => $legacy_giving_form,
        'guid' => home_url('/formulaire-legs/'),
    ]);
}

if (!get_page_by_path('fondation')) {
    $foundation_page_id = aif_e2e_insert_post([
        'post_title' => 'Fondation Amnesty International France (e2e)',
        'post_name' => 'fondation',
        'guid' => home_url('/fondation/'),
    ]);
    update_post_meta($foundation_page_id, '_wp_page_template', 'page-fondation');
}

// Note the English spelling: patterns/form-foundation.php looks the page up with
// get_page_by_path('formulaire-foundation'). Renaming it to
// 'formulaire-fondation' empties the form silently and the spec times out.
if (!get_page_by_path('formulaire-foundation')) {
    $foundation_form = implode('', [
        '[contact-form to="e2e@example.test" subject="Contact fondation (e2e)"]',
        '[contact-field label="Civilité" type="radio" options="Madame,Monsieur,Autre"]',
        '[contact-field label="Nom" type="name" required="1"]',
        '[contact-field label="Prénom" type="name" required="1"]',
        '[contact-field label="E-mail" type="email" required="1"]',
        '[contact-field label="Téléphone" type="telephone"]',
        '[contact-field label="Un message à nous laisser ?" type="textarea"]',
        '[contact-field label="Je souhaite recevoir des informations sur la Fondation Amnesty International France par courrier postal." type="checkbox"]',
        '[/contact-form]',
    ]);

    aif_e2e_insert_post([
        'post_title' => 'Formulaire fondation (e2e)',
        'post_name' => 'formulaire-foundation',
        'post_content' => $foundation_form,
        'guid' => home_url('/formulaire-foundation/'),
    ]);
}

if (!get_page_by_path('modifier-mon-mot-de-passe')) {
    aif_e2e_insert_post([
        'post_title' => 'Modifier mon mot de passe',
        'post_name' => 'modifier-mon-mot-de-passe',
        'guid' => home_url('/modifier-mon-mot-de-passe/'),
    ]);
}

// Donor-space accounts. No theme or plugin hook runs on user creation, so
// wp_insert_user() is safe here (unlike wp_insert_post(), see above).
$donor_space_page = get_page_by_path('mon-espace');
if ($donor_space_page && !get_page_by_path('mon-espace/e2e-contact-twice')) {
    aif_e2e_insert_post([
        'post_title' => 'Contact donateur (e2e)',
        'post_name' => 'e2e-contact-twice',
        'post_parent' => $donor_space_page->ID,
        'post_content' => str_repeat('<!-- wp:pattern {"slug":"amnesty/contact-us"} /-->', 2),
        'guid' => home_url('/mon-espace/e2e-contact-twice/'),
    ]);
}

// Mon espace search (AIF-440, my-space-search.spec.mjs). Every searched word
// is a made-up one ("zorglub", "quetzalzorg", "fichezorg") so that no other
// seeded content matches it.
if ($donor_space_page && !get_page_by_path('mon-espace/e2e-recherche-page')) {
    aif_e2e_insert_post([
        'post_title' => 'Page éditoriale (e2e recherche)',
        'post_name' => 'e2e-recherche-page',
        'post_parent' => $donor_space_page->ID,
        'post_content' => '<!-- wp:paragraph --><p>La tournée zorglub des groupes locaux.</p><!-- /wp:paragraph -->',
        'guid' => home_url('/mon-espace/e2e-recherche-page/'),
    ]);

    aif_e2e_insert_post([
        'post_title' => 'Actualité zorglub (e2e recherche)',
        'post_name' => 'e2e-recherche-actualite',
        'post_type' => 'actualities-my-space',
        'guid' => home_url('/?post_type=actualities-my-space&p=e2e-recherche-actualite'),
    ]);

    $aif_e2e_petition = aif_e2e_insert_post([
        'post_title' => 'Pétition zorglub en cours (e2e recherche)',
        'post_name' => 'e2e-recherche-petition',
        'post_type' => 'petition',
        'guid' => home_url('/?post_type=petition&p=e2e-recherche-petition'),
    ]);
    update_post_meta($aif_e2e_petition, 'date_de_fin', gmdate('Y-m-d', strtotime('+1 year')));

    $aif_e2e_ended_petition = aif_e2e_insert_post([
        'post_title' => 'Pétition zorglub terminée (e2e recherche)',
        'post_name' => 'e2e-recherche-petition-terminee',
        'post_type' => 'petition',
        'guid' => home_url('/?post_type=petition&p=e2e-recherche-petition-terminee'),
    ]);
    update_post_meta($aif_e2e_ended_petition, 'date_de_fin', gmdate('Y-m-d', strtotime('-1 year')));

    // Public content: never in the results.
    aif_e2e_insert_post([
        'post_title' => 'Article public zorglub quetzalzorg (e2e recherche)',
        'post_name' => 'e2e-recherche-article-public',
        'post_type' => 'post',
        'post_content' => 'zorglub quetzalzorg',
        'guid' => home_url('/?p=e2e-recherche-article-public'),
    ]);

    $aif_e2e_documents = [
        // Found by its title (CA-440-02) and by its Extrait (CA-440-10).
        'e2e-recherche-proces-verbal' => ['Procès-verbal zorglub (e2e recherche)', 'Compte rendu de la motion quetzalzorg.', true, null],
        // A public document is not searched.
        'e2e-recherche-document-public' => ['Document public zorglub (e2e recherche)', 'quetzalzorg', false, null],
    ];
    // More than 10 private documents for "En afficher plus" (CA-440-12),
    // one a day in January 2026 for the date orders: Fiche 01 is the oldest.
    for ($i = 1; $i <= 12; $i++) {
        $aif_e2e_documents[sprintf('e2e-recherche-fiche-%02d', $i)] = [sprintf('Fiche fichezorg %02d (e2e recherche)', $i), '', true, sprintf('2026-01-%02d 10:00:00', $i)];
    }

    foreach ($aif_e2e_documents as $slug => [$title, $excerpt, $private, $date]) {
        $document_id = aif_e2e_insert_post([
            'post_title' => $title,
            'post_name' => $slug,
            'post_type' => 'document',
            'post_excerpt' => $excerpt,
            'guid' => home_url('/?post_type=document&p=' . $slug),
        ] + ($date ? ['post_date' => $date, 'post_date_gmt' => get_gmt_from_date($date)] : []));
        update_post_meta($document_id, 'document_private', $private ? '1' : '0');
    }
}

// Relevance of the Mon espace search: an older actuality holding the
// singular in its title comes before a more recent page holding the plural
// in its text alone.
if ($donor_space_page && !get_page_by_path('mon-espace/e2e-recherche-pertinence')) {
    aif_e2e_insert_post([
        'post_title' => 'Page récente (e2e pertinence)',
        'post_name' => 'e2e-recherche-pertinence',
        'post_parent' => $donor_space_page->ID,
        'post_content' => '<!-- wp:paragraph --><p>' . str_repeat('Un long préambule. ', 8) . 'Nous luttons contre les pertinzorgs au quotidien.</p><!-- /wp:paragraph -->',
        'post_date' => '2026-06-01 10:00:00',
        'post_date_gmt' => get_gmt_from_date('2026-06-01 10:00:00'),
        'guid' => home_url('/mon-espace/e2e-recherche-pertinence/'),
    ]);

    aif_e2e_insert_post([
        'post_title' => 'Actualité contre la non-pertinzorg (e2e pertinence)',
        'post_name' => 'e2e-recherche-pertinence-actualite',
        'post_type' => 'actualities-my-space',
        'post_date' => '2025-01-01 10:00:00',
        'post_date_gmt' => get_gmt_from_date('2025-01-01 10:00:00'),
        'guid' => home_url('/?post_type=actualities-my-space&p=e2e-recherche-pertinence-actualite'),
    ]);
}

$aif_e2e_donors = [
    'e2e-unverified-donor@example.test' => ['password' => 'E2e-Unverified-1!', 'verified' => false],
    'e2e-verified-donor@example.test' => ['password' => 'E2e-Verified-1!', 'verified' => true],
    'e2e-legacy-editor-donor@example.test' => ['password' => 'E2e-Legacy-Editor-1!', 'verified' => false, 'role' => 'editor', 'legacy' => true],
    'e2e-legacy-subscriber@example.test' => ['password' => 'E2e-Legacy-Subscriber-1!', 'verified' => false, 'legacy' => true],
];

foreach ($aif_e2e_donors as $email => $donor) {
    $user = get_user_by('email', $email);
    $user_id = $user ? $user->ID : wp_insert_user([
        'user_login' => $email,
        'user_email' => $email,
        'user_pass' => $donor['password'],
        'role' => $donor['role'] ?? 'subscriber',
    ]);

    if (is_wp_error($user_id)) {
        WP_CLI::error(sprintf('Seed user failed for %s: %s', $email, $user_id->get_error_message()));
    }

    // Verification belongs to the saved address, not to the account forever.
    $donor['verified']
        ? update_user_meta($user_id, 'email-verfied', strtolower(get_userdata($user_id)->user_email))
        : delete_user_meta($user_id, 'email-verfied');

    if (!empty($donor['legacy'])) {
        update_user_meta($user_id, 'email-verfied', '1');
    }
}
