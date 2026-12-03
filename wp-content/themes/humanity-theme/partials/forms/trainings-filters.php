<?php
/**
 * Training CPT filters partial
 *
 * @package Amnesty\Partials
 */

global $wpdb;

$active_category = isset($_GET['qcategories']) ? sanitize_text_field($_GET['qcategories']) : '';
$category_options = ['' => 'Toutes les catégories'];
$cat_field_obj = get_field_object('field_688344d2380a3');
if ($cat_field_obj && isset($cat_field_obj['choices'])) {
    $category_options += $cat_field_obj['choices'];
}

$active_location = isset($_GET['qlieu']) ? sanitize_text_field($_GET['qlieu']) : '';
$location_options = ['' => 'Tous les formats'];
$lieu_field_obj = get_field_object('field_6883319051ddc');
if ($lieu_field_obj && isset($lieu_field_obj['choices'])) {
    $location_options += $lieu_field_obj['choices'];
}
// AIF-386: groups digital self-training and booklets (target of the "à distance" sliders).
$location_options[AIF_TRAINING_AUTOFORMATIONS_FILTER] = 'Toutes les autoformations';

// AIF-386: "qlieu" may list the autoformation formats in any order
// (e.g. "autoformations-livrets,a-distance"). Normalise $active_location so the
// option above is still selected and its label shown on the filter button.
$active_formats = array_values(array_unique(array_filter(array_map('trim', explode(',', $active_location)))));
$autoformation_formats = AIF_TRAINING_AUTOFORMATION_FORMATS;
sort($active_formats);
sort($autoformation_formats);
if ($active_formats === $autoformation_formats) {
    $active_location = AIF_TRAINING_AUTOFORMATIONS_FILTER;
}

$active_period = isset($_GET['qperiod']) ? sanitize_text_field($_GET['qperiod']) : '';
// A fixed prefix (session_N_date_de_debut) lets MySQL use the meta_key index instead of scanning the whole postmeta table.
$session_start_key_pattern = $wpdb->esc_like('session_') . '%' . $wpdb->esc_like('_date_de_debut');
$periods_query = $wpdb->get_col($wpdb->prepare(
    "SELECT DISTINCT DATE_FORMAT(pm.meta_value, '%%Y-%%m')
    FROM {$wpdb->postmeta} pm
    INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
    WHERE p.post_type = 'training'
    AND p.post_status = 'publish'
    AND pm.meta_key LIKE %s
    AND pm.meta_value IS NOT NULL
    AND pm.meta_value != ''
    ORDER BY pm.meta_value ASC",
    $session_start_key_pattern
));
$period_options = ['' => 'Toutes les périodes'];
if (!empty($periods_query)) {
    foreach ($periods_query as $period) {
        if (empty($period)) {
            continue;
        }
        try {
            $date_obj = new DateTime($period . '-01');
            $formatter = new IntlDateFormatter('fr_FR', IntlDateFormatter::NONE, IntlDateFormatter::NONE, null, null, 'MMMM yyyy');
            $label = ucfirst($formatter->format($date_obj));
            $period_options[$period] = $label;
        } catch (Exception $e) {
            continue;
        }
    }
}
?>

<div class="taxonomyArchive-filters taxonomyArchive-filters--trainings">
    <?php
    amnesty_render_custom_select([
        'label' => 'Catégorie',
        'show_label' => true,
        'name' => 'qcategories',
        'active' => $active_category,
        'options' => $category_options,
    ]);
amnesty_render_custom_select([
    'label' => 'Format',
    'show_label' => true,
    'name' => 'qlieu',
    'active' => $active_location,
    'options' => $location_options,
]);
amnesty_render_custom_select([
    'label' => 'Date',
    'show_label' => true,
    'name' => 'qperiod',
    'active' => $active_period,
    'options' => $period_options,
]);
?>
</div>
<a type="button" id="training-filters-submit" href="<?php echo esc_url($form_url)?>" class="filter-button">Réinitialiser</a>
