<?php

$sf_member = aif_get_request_salesforce_member();
$sf_user_ID = $sf_member->Id;
$tax_reciept = aif_require_salesforce_array(get_salesforce_user_tax_reciept($sf_user_ID), 'tax_receipts');

$sorted = [];
$groupped = [];

if (count($tax_reciept) > 0) {
    $sorted = sortByDateProp($tax_reciept, 'Debut__c');
    $groupped = groupByYear($sorted, 'Debut__c');
}

?>

<?php get_header(); ?>

<div class="aif-donor-space-layout">
	<?php echo render_block(['blockName' => 'core/pattern', 'attrs' => ['slug' => 'amnesty/my-space-sidebar'] ]); ?>
	<main class="aif-donor-space-content">
		<?php echo render_block(['blockName' => 'core/pattern', 'attrs' => ['slug' => 'amnesty/my-space-header'] ]); ?>
		<div class="aif-container--form">
			<header class=" wp-block-group article-header is-layout-flow wp-block-group-is-layout-flow">
				<h1 class="article-title wp-block-post-title">Mes reçus fiscaux</h1>
			</header>
			<section>
				<h2>Historique de vos reçus fiscaux</h2>
				<p>Retrouvez dans cet espace tous vos reçus fiscaux.</p>

				<?php
                $url = esc_url(add_query_arg([
                    'subject' =>  'Mes dons et adhésions',
                ], get_permalink(get_page_by_path('mon-espace/mes-dons/nous-contacter'))));

aif_include_partial('alert', [
    'content' => "Pour information, les reçus fiscaux annuels seront disponibles à la fin du premier trimestre suivant l'année de vos dons.",
    'additional_content' => "Pour toute question ou modification concernant vos dons et/ou votre adhésion, <a class='aif-link--secondary' href='{$url}'>contactez-nous </a>",
]);
?>

				<?php if (count($tax_reciept) > 0): ?>
				<?php $index = 0 ?>

				<?php foreach ($groupped as $year => $records): ?>
				<details class="wp-block-details" <?= $index < 2 ? 'open' : '' ?>>
					<summary class="">
						<h3><?= esc_html($year) ?></h3>
					</summary>

					<?php foreach ($records as $record): ?>
						<?php $name = $record->Name ?>

						<div class="aif-mb1w">
							<div id="aif-success-message-<?= esc_attr($name) ?>" class="aif-hide">
								<?php
$url = esc_url(get_permalink(get_page_by_path('mon-espace/mes-dons/mes-demandes')));
					    aif_include_partial('alert', [
					        'title' => 'Votre demande a bien été prise en compte',
					        'content' => "L'envoi de votre reçu fiscal n'est pas immédiat. Vous le recevrez d'ici quelques minutes dans votre boîte email.",
					        'additional_content' => "Vous pouvez voir le suivi du traitement de vos demandes sur la page  <a class='aif-link--secondary' href='{$url}'> Mes demandes. </a>",
					        'state' => 'success',
					    ]);
					    ?>
							</div>
							<div id="aif-error-message-<?= esc_attr($name) ?>" class="aif-hide">
								<?php
					    aif_include_partial('alert', [
					        'title' => "Votre demande n'a pas pu être envoyée",
					        'content' => 'Merci de réessayer dans quelques instants. Si le problème persiste, rechargez la page.',
					        'state' => 'error',
					    ]);
					    ?>
							</div>
							<div id="aif-limit-message-<?= esc_attr($name) ?>" class="aif-hide">
								<?php
					    aif_include_partial('alert', [
					        'title' => "Vous avez atteint le nombre maximum de demandes pour aujourd'hui",
					        'content' => 'Merci de réessayer dans 24 heures.',
					        'state' => 'error',
					    ]);
					    ?>
							</div>
							<p class="aif-m0 aif-p0">Du
								<?= esc_html(date('d/m/Y', strtotime($record->Debut__c))); ?>
								au
								<?= esc_html(date('d/m/Y', strtotime($record->Fin__c))); ?>
								-
								<span class="aif-text-bold"><?= esc_html($record->Montant_recu__c) ?> €</span>
							</p>
							<p>Numéro du reçu fiscal : <?= esc_html($name) ?></p>
							<button data-id="get-duplicate-tax-receipt-button"
								onclick="createDuplicateTaxReceiptDemand(<?= esc_attr(wp_json_encode($name)) ?>);"
								aria-label='Demander votre duplicata pour le reçu fiscal numéro <?= esc_attr($name) ?>'
								class="btn btn--large">
								Demander votre duplicata de reçu fiscal
							</button>
						</div>
					<?php endforeach ?>
				</details>

				<?php $index = $index + 1 ?>
				<?php endforeach ?>

				<?php else: ?>
					<p>Vous n'avez pas encore de reçus fiscaux</p>
				<?php endif; ?>

				<?php
                $content = 'Les dons de plus de 5 ans et inférieurs à 7 € ne sont pas affichés dans cet espace';

aif_include_partial('alert', ['content' => $content, ]);
$url = esc_url(add_query_arg([
    'subject' =>  'Mes reçus fiscaux',
], get_permalink(get_page_by_path('mon-espace/mes-dons/nous-contacter'))));
$content2 = "Le montant de votre abonnement au magazine la Chronique n’est pas déductible des impôts. Pour toute autre demande concernant vos reçus fiscaux, <a class='aif-link--secondary' title='contacter le service SMD d’Amnesty France' href='{$url}'>contactez-nous </a>";

aif_include_partial('alert', ['content' => $content2, ]);
?>
			</section>
		</div>
	</main>
</div>

<?php get_footer(); ?>
