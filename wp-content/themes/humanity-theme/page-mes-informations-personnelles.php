<?php

$current_user = wp_get_current_user();
$sf_member = aif_get_request_salesforce_member();
$sf_user_ID = $sf_member->Id;

$sf_user = aif_require_salesforce_object(get_salesforce_user_data($sf_user_ID), 'contact', 'Id');
$SEPA_mandates = aif_require_salesforce_records(
    get_salesforce_user_SEPA_mandate($sf_user_ID),
    'sepa_mandates'
);

$actifMandate  = null;
$day_of_payment = null;
$has_error = false;

$action_succeed = false;
$disable_button = false;

$requiredFields = [
    'Salutation', 'LastName', 'Code_Postal__c', 'FirstName', 'Email', 'Adresse_Ligne_4__c', 'Ville__c', 'Pays__c', 'MobilePhone',
];

// Champs texte du formulaire : Salesforce peut refuser une valeur trop longue.
$text_fields = [
    'FirstName', 'LastName', 'Adresse_Ligne_4__c', 'Adresse_Ligne_3__c', 'Adresse_Ligne_5__c', 'Code_Postal__c', 'Ville__c', 'MobilePhone', 'HomePhone',
];
$editable_fields = [...$text_fields, 'Salutation', 'Pays__c'];
$field_errors = [];

$countries = [
    'Afghanistan', 'Afrique du Sud', 'Albanie', 'Algérie', 'Allemagne',
    'Andorre', 'Angola', 'Antigua-et-Barbuda', 'Arabie saoudite', 'Argentine',
    'Arménie', 'Australie', 'Autriche', 'Azerbaïdjan', 'Bahamas', 'Bahreïn',
    'Bangladesh', 'Barbade', 'Belgique', 'Belize', 'Bénin', 'Bhoutan',
    'Biélorussie', 'Birmanie', 'Bolivie', 'Bosnie-Herzégovine', 'Botswana',
    'Brésil', 'Brunei', 'Bulgarie', 'Burkina Faso', 'Burundi', 'Cambodge',
    'Cameroun', 'Canada', 'Cap-Vert', 'Centrafrique', 'Chili', 'Chine',
    'Chypre', 'Colombie', 'Comores', 'Congo-Brazzaville', 'Congo-Kinshasa',
    'Corée du Nord', 'Corée du Sud', 'Costa Rica', "Côte d'Ivoire", 'Croatie',
    'Cuba', 'Danemark', 'Djibouti', 'Dominique', 'Égypte', 'Émirats arabes unis',
    'Équateur', 'Érythrée', 'Espagne', 'Estonie', 'Eswatini', 'États-Unis',
    'Éthiopie', 'Fidji', 'Finlande', 'France', 'Gabon', 'Gambie', 'Géorgie',
    'Ghana', 'Grèce', 'Grenade', 'Guatemala', 'Guinée', 'Guinée-Bissau',
    'Guinée équatoriale', 'Guyana', 'Haïti', 'Honduras', 'Hongrie', 'Inde',
    'Indonésie', 'Irak', 'Iran', 'Irlande', 'Islande', 'Israël', 'Italie',
    'Jamaïque', 'Japon', 'Jordanie', 'Kazakhstan', 'Kenya', 'Kirghizistan',
    'Kiribati', 'Koweït', 'Laos', 'Lesotho', 'Lettonie', 'Liban', 'Libéria',
    'Libye', 'Liechtenstein', 'Lituanie', 'Luxembourg', 'Macédoine du Nord',
    'Madagascar', 'Malaisie', 'Malawi', 'Maldives', 'Mali', 'Malte', 'Maroc',
    'Marshall', 'Maurice', 'Mauritanie', 'Mexique', 'Micronésie', 'Moldavie',
    'Monaco', 'Mongolie', 'Monténégro', 'Mozambique', 'Namibie', 'Nauru',
    'Népal', 'Nicaragua', 'Niger', 'Nigéria', 'Niue', 'Norvège', 'Nouvelle-Zélande',
    'Oman', 'Ouganda', 'Ouzbékistan', 'Pakistan', 'Palaos', 'Palestine',
    'Panama', 'Papouasie-Nouvelle-Guinée', 'Paraguay', 'Pays-Bas', 'Pérou',
    'Philippines', 'Pologne', 'Portugal', 'Qatar', 'Roumanie', 'Royaume-Uni',
    'Russie', 'Rwanda', 'Saint-Christophe-et-Niévès', 'Sainte-Lucie',
    'Saint-Marin', 'Saint-Vincent-et-les-Grenadines', 'Salomon', 'Salvador',
    'Samoa', 'Sao Tomé-et-Principe', 'Sénégal', 'Serbie', 'Seychelles',
    'Sierra Leone', 'Singapour', 'Slovaquie', 'Slovénie', 'Somalie', 'Soudan',
    'Soudan du Sud', 'Sri Lanka', 'Suède', 'Suisse', 'Suriname', 'Syrie',
    'Tadjikistan', 'Tanzanie', 'Tchad', 'Tchéquie', 'Thaïlande', 'Timor oriental',
    'Togo', 'Tonga', 'Trinité-et-Tobago', 'Tunisie', 'Turkménistan', 'Turquie',
    'Tuvalu', 'Ukraine', 'Uruguay', 'Vanuatu', 'Vatican', 'Venezuela',
    'Viêt Nam', 'Yémen', 'Zambie', 'Zimbabwe',
];


$actifMandate = get_active_sepa_mandate($SEPA_mandates->records);
$next_payement = '';

$has_member_data = null !== $sf_member;
$has_valid_mandate = $has_member_data && $sf_member->hasMandatActif && null !== $actifMandate;

if ($has_valid_mandate) {
    $day_of_payment = date('d', strtotime($actifMandate->Date_paiement_Avenir__c));
    $ibanBlocks = str_split($actifMandate->Tech_Iban__c, 4);
    $last4IBANDigit = substr($actifMandate->Tech_Iban__c, -4);
    $next_payement = date_format(date_create($actifMandate->Date_paiement_Avenir__c), 'd/m/Y');
}

$user_status = $has_member_data ? aif_get_user_status($sf_member) : '';

function checkKeys($requiredFields, $array_to_check)
{
    foreach ($requiredFields as $key) {
        if (!isset($key, $array_to_check)) {
            return false;
        }
    }
    return true;
}

if (checkKeys($requiredFields, $_POST) && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['personal_info_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['personal_info_nonce'])), 'update_personal_info')) {
        wp_die('Erreur de sécurité : token CSRF invalide.');
    }

    $disable_button = true;

    $partial_data = [
        'Email' => $current_user->user_email,
        'Identifiant_contact__c' => $sf_user->Identifiant_contact__c,
    ];

    // WordPress ajoute des antislashs à $_POST : sans wp_unslash(), ils partent dans Salesforce et rallongent les valeurs.
    // Seuls les champs du formulaire sont envoyés.
    $submitted_fields = array_filter(
        array_intersect_key(wp_unslash($_POST), array_flip($editable_fields)),
        'is_string'
    );
    $data  = array_merge($submitted_fields, $partial_data);
    $patch_result = patch_salesforce_user_data($data, $sf_user_ID);

    if (is_wp_error($patch_result)) {
        $too_long_fields = aif_get_salesforce_too_long_fields($patch_result);

        if ([] === $too_long_fields || [] !== array_diff(array_keys($too_long_fields), $text_fields)) {
            aif_salesforce_service_unavailable($patch_result);
        }

        foreach ($too_long_fields as $field => $max_length) {
            $field_errors[$field] = null === $max_length
                ? 'Ce champ est trop long. Raccourcissez-le et réessayez.'
                : sprintf('Ce champ est trop long : %d caractères maximum.', $max_length);
        }

        // Rien n'a été enregistré : le formulaire garde la saisie.
        foreach ($editable_fields as $field) {
            if (is_string($data[$field] ?? null)) {
                $sf_user->$field = trim($data[$field]);
            }
        }
    } else {
        $sf_user = aif_require_salesforce_object(get_salesforce_user_data($sf_user_ID), 'contact', 'Id');
        $action_succeed = true;
    }
}

$print_field_error_attributes = static function (string $field) use ($field_errors): void {
    if (isset($field_errors[$field])) {
        echo ' aria-invalid="true" aria-describedby="' . esc_attr($field) . '-error"';
    }
};
$print_field_error = static function (string $field) use ($field_errors): void {
    if (isset($field_errors[$field])) {
        aif_include_partial('info-message', ['id' => $field . '-error', 'content' => $field_errors[$field]]);
    }
};

?>

<?php get_header(); ?>

<div class="aif-donor-space-layout">
	<?php echo render_block(['blockName' => 'core/pattern', 'attrs' => ['slug' => 'amnesty/my-space-sidebar'] ]); ?>
	<main class="aif-donor-space-content">
		<?php echo render_block(['blockName' => 'core/pattern', 'attrs' => ['slug' => 'amnesty/my-space-header'] ]); ?>
		<section class="aif-container--form">
			<header>
				<h1>Mes informations</h1>
			</header>
			<?php
            if ($action_succeed === true) {
                aif_include_partial('alert', [
                    'state' => 'success',
                    'title' => "Votre demande de changement d'informations a bien été prise en compte",
                    'content' => "Les changements seront effectifs d'ici quelques minutes"]);

            }

if ([] !== $field_errors) {
    aif_include_partial('alert', [
        'state' => 'error',
        'title' => "Vos modifications n'ont pas été enregistrées",
        'content' => 'Un ou plusieurs champs sont trop longs. Corrigez les champs signalés ci-dessous, puis validez à nouveau.']);
}
?>
			<h2>Mes informations personnelles</h2>
			<?php if ($has_valid_mandate) : ?>
				<p>Vous êtes <span class='aif-text-bold aif-uppercase'> <?php echo esc_html($user_status); ?> </span> d’Amnesty International France sous le numéro : <?php echo esc_html($sf_user->Identifiant_contact__c); ?> en prélèvement automatique avec une périodicité <span class='aif-lowercase'> <?php echo esc_html($actifMandate->Periodicite__c) ?> </span> d'un montant de <?php echo esc_html($actifMandate->Montant__c); ?> €. Votre prochain prélèvement sera effectué le <?php echo esc_html($next_payement); ?>.</p>
			<?php else : ?>
				<p>Vous êtes <span class='aif-text-bold aif-uppercase'> <?php echo esc_html($user_status); ?> </span> d’Amnesty International France sous le numéro : <?php echo esc_html($sf_user->Identifiant_contact__c); ?></p>
			<?php endif ?>

			<form class="" onsubmit="disablePersonalInformationsButtons()" role="form" method="POST" action="">
				<?php wp_nonce_field('update_personal_info', 'personal_info_nonce'); ?>
				<label for="email">Adresse email (obligatoire)</label>
				<input class="aif-input aif-input--disabled" id="email" readonly read type="email"
					value="<?php echo esc_attr($current_user->user_email) ?>"
					name="Email"
				/>
				<?php

    $url = esc_url(add_query_arg([
        'subject' =>  'Modifier mon e-mail',
    ], get_permalink(get_page_by_path('nous-contacter'))));
aif_include_partial('info-message', [
    'id' => 'email-help-message',
    'content' => "Votre email sert d’identifiant pour votre compte Mon Espace. Pour le modifier, <a class='aif-link--secondary' href='{$url}'>contactez-nous </a>."]); ?>

				<fieldset class="aif-flex aif-fieldset">
					<legend class="aif-fieldset__legend">Civilité (obligatoire)</legend>
					<div class="aif-radio-button-container">
						<div class="aif-radio-button-container__button">
							<input
								<?= $sf_user->Salutation == 'M' ? 'checked' : '' ?>
							type="radio" id="M" name="Salutation" value="M" />
							<label for="M">Monsieur</label>
						</div>
						<div class="aif-radio-button-container__button">
							<input type="radio" id="Mme"
								<?= $sf_user->Salutation == 'MME' ? 'checked' : '' ?>
							name="Salutation" value="MME" />
							<label for="Mme">Madame</label>
						</div>
						<div class="aif-radio-button-container__button">
							<input type="radio" id="Autre"
								<?= $sf_user->Salutation == '' ? 'checked' : '' ?>
							name="Salutation" value=" " />
							<label for="Autre">Autre</label>
						</div>
					</div>
				</fieldset>

				<label for="firstname">Prénom (obligatoire)</label>
				<input placeholder="Prénom" autocomplete="given-name" name="FirstName" class="aif-input<?php echo isset($field_errors['FirstName']) ? ' aif-input-error' : ''; ?>" required
					aria-required="" id="firstname" read type="text"
					value="<?php echo esc_attr($sf_user->FirstName); ?>"<?php $print_field_error_attributes('FirstName'); ?> />
				<?php $print_field_error('FirstName'); ?>
				<label for="lastname">Nom (obligatoire)</label>
				<input placeholder="Nom" autocomplete="lastName" name="LastName" class="aif-input<?php echo isset($field_errors['LastName']) ? ' aif-input-error' : ''; ?>" required aria-required=""
					id="lastname" read type="text"
					value="<?php echo esc_attr($sf_user->LastName); ?>"<?php $print_field_error_attributes('LastName'); ?> />
				<?php $print_field_error('LastName'); ?>
				<label for="street-address">Adresse postale (obligatoire)</label>
				<input placeholder="N° et nom de la rue" autocomplete="street-address" name="Adresse_Ligne_4__c"
					class="aif-input<?php echo isset($field_errors['Adresse_Ligne_4__c']) ? ' aif-input-error' : ''; ?>" required aria-required="" id="street-address" type="text"
					value="<?php echo esc_attr($sf_user->Adresse_Ligne_4__c); ?>"<?php $print_field_error_attributes('Adresse_Ligne_4__c'); ?> />
				<?php $print_field_error('Adresse_Ligne_4__c'); ?>
				<label for="address-level3">Complément d’adresse</label>
				<input placeholder="N° d'appartement, étage, bâtiment" autocomplete="address-level3"
					name="Adresse_Ligne_3__c" class="aif-input<?php echo isset($field_errors['Adresse_Ligne_3__c']) ? ' aif-input-error' : ''; ?>" id="address-level3" type="text"
					value="<?php echo esc_attr($sf_user->Adresse_Ligne_3__c); ?>"<?php $print_field_error_attributes('Adresse_Ligne_3__c'); ?> />
				<?php $print_field_error('Adresse_Ligne_3__c'); ?>

				<label for="address-level5">Lieu dit</label>
				<input autocomplete="address-level5" name="Adresse_Ligne_5__c" class="aif-input<?php echo isset($field_errors['Adresse_Ligne_5__c']) ? ' aif-input-error' : ''; ?>" id="address-level5"
					type="text"
					value="<?php echo esc_attr($sf_user->Adresse_Ligne_5__c); ?>"<?php $print_field_error_attributes('Adresse_Ligne_5__c'); ?> />
				<?php $print_field_error('Adresse_Ligne_5__c'); ?>
				<label for="postal-code">Code Postal (obligatoire)</label>
				<input placeholder="Code Postal" autocomplete="postal-code" name="Code_Postal__c" class="aif-input<?php echo isset($field_errors['Code_Postal__c']) ? ' aif-input-error' : ''; ?>"
					id="postal-code" type="text"
					value="<?php echo esc_attr($sf_user->Code_Postal__c); ?>"<?php $print_field_error_attributes('Code_Postal__c'); ?> />
				<?php $print_field_error('Code_Postal__c'); ?>
				<label for="city">Ville (obligatoire)</label>
				<input placeholder="Ville" autocomplete="address-level3" name="Ville__c" class="aif-input<?php echo isset($field_errors['Ville__c']) ? ' aif-input-error' : ''; ?>" id="city" type="text" value="<?php echo esc_attr($sf_user->Ville__c); ?>"<?php $print_field_error_attributes('Ville__c'); ?> />
				<?php $print_field_error('Ville__c'); ?>

				<div class="aif-dropdown__container">
					<label for="select">Pays</label>
					<button type="button" role="combobox" id="select" id="dropdown-button"
						class="checkboxGroup-button i aif-dropdown__container_button">
						<?php if (isset($sf_user->Pays__c)) {
						    echo esc_html($sf_user->Pays__c);
						} else {
						    echo 'Sélectionnez votre pays';
						} ?>
					</button>

					<ul role="listbox" id="dropdown-list" class="checkboxGroup-list aif-dropdown__container_option-list">
						<?php foreach ($countries as $country): ?>
						<li role="option"
							class="aif-dropdown__container_option-list__item <?= $country === $sf_user->Pays__c ? 'aif-dropdown__container_option-list__item--curent' : ''  ?> ">
							<?php echo esc_html($country); ?>
						</li>
						<?php endforeach ?>
					</ul>
					<div id="announcement" aria-live="assertive" role="alert" class="aif-sr-only"></div>
					<!-- The screen reader will announce the content in this element  -->
				</div>

				<div class="aif-hidden">
					<label for="inputResult">Votre pays</label>
					<input autocomplete="country"
						value="<?php echo esc_attr($sf_user->Pays__c); ?>" name="Pays__c"
						class="aif-input" id="inputResult" type="text"
					/>
				</div>

				<label for="tel">N° de téléphone portable</label>
				<input placeholder="06 00 00 00 00" autocomplete="tel" name="MobilePhone" class="aif-input<?php echo isset($field_errors['MobilePhone']) ? ' aif-input-error' : ''; ?>" id="tel"
					type="text" value="<?php echo esc_attr($sf_user->MobilePhone); ?>"<?php $print_field_error_attributes('MobilePhone'); ?>
				/>
				<?php $print_field_error('MobilePhone'); ?>

				<?php
                if (empty($sf_user->MobilePhone)) {
                    aif_include_partial('info-message', [
                        'id' => 'email-help-message',
                        'content' => 'Nous vous conseillons de renseigner un numéro de téléphone afin de pouvoir vous contacter plus facilement.']);
                }
?>

				<label for="HomePhone">N° de téléphone domicile</label>
				<input placeholder="01 00 00 00 00" name="HomePhone" class="aif-input<?php echo isset($field_errors['HomePhone']) ? ' aif-input-error' : ''; ?>" id="HomePhone" type="text"
					value="<?php echo esc_attr($sf_user->HomePhone); ?>"<?php $print_field_error_attributes('HomePhone'); ?> />
				<?php $print_field_error('HomePhone'); ?>

				<button class="btn aif-mt1w aif-button--full" onclick="this.form.submit(); this.disabled=true;" type="submit">Transmettre les modifications</button>
				<button class="btn btn--dark aif-mt1w aif-button--full" type="reset">Annuler</button>
			</form>
		</section>

		<?php if ($has_valid_mandate) :  ?>

		<section class="aif-container--form">
			<h2>Mes informations bancaires</h2>
			<p>Vous êtes <span class='aif-text-bold aif-uppercase'> <?php echo esc_html($user_status); ?> </span> d’Amnesty International France sous le numéro : <?php echo esc_html($sf_user->Identifiant_contact__c); ?> en prélèvement automatique avec une périodicité <span class='aif-lowercase'> <?php echo esc_html($actifMandate->Periodicite__c); ?> </span> d'un montant de <?php echo esc_html($actifMandate->Montant__c); ?> € le <?php echo esc_html($day_of_payment); ?> de chaque mois.</p>
			<?php aif_include_partial('alert', ['content' => "Prélèvement automatique sur l'IBAN se terminant par ". esc_html($last4IBANDigit)]); ?>

			<p>
				<a href="/mon-espace/mes-dons/modification-coordonnees-bancaire" class="btn btn--white  aif-button--full">Modifier l'IBAN</a>
			</p>
		</section>
		<?php endif ?>
	</main>
</div>

<?php get_footer(); ?>
