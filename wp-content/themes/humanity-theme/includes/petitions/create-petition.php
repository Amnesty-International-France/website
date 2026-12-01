<?php

function create_petition(int $post_id)
{
    $post = get_post($post_id);

    if (! $post || $post->post_type !== 'petition') {
        return;
    }

    // Only create the petition in Salesforce once the post is published, so that
    // draft/autosave "save" actions don't generate duplicate Salesforce records.
    if ($post->post_status !== 'publish') {
        return;
    }

    $ext_id = get_field('uidsf', $post_id);

    if ($ext_id) {
        return;
    }

    $terms = get_the_terms($post, 'combat');

    $data = [
        'Name' => mb_strlen($post->post_title) > 80
            ? rtrim(mb_substr($post->post_title, 0, 80))
            : $post->post_title,
        // Full title, Name being limited to 80 characters by Salesforce.
        // Libelle_long__c is a Text(255) field: a longer value would reject the whole record.
        'Libelle_long__c' => mb_strlen($post->post_title) > 255
            ? rtrim(mb_substr($post->post_title, 0, 255))
            : $post->post_title,
        'RecordTypeId' => '0121o000000kdzmAAA',
        'Date_de_cloture__c' => (new DateTime(get_field('date_de_fin', $post_id)))->format('Y-m-d'),
        'Description_de_la_petition__c' => $post->post_excerpt,
        'Lien_petition__c' => get_post_permalink($post_id),
        'Type_action__c' => get_field('type', $post_id)['value'] === 'petition' ? 'Pétition' : 'Action de soutien',
        'Combats__c' => $terms && !is_wp_error($terms) && count($terms) > 0 ? $terms[0]->name : '',
    ];
    $response = post_salesforce_petition($data);
    if ($response !== false) {
        update_field('sfid', $response, $post_id);
        $sf_obj = get_salesforce_petition($response);
        if ($sf_obj !== false) {
            update_field('uidsf', $sf_obj['Ext_ID_Petition__c'], $post_id);
            update_field('code_origine', $sf_obj['Code_defaut__c'], $post_id);
            update_field(
                'reserved_codeorigine',
                petition_newsletter_code_from_salesforce($sf_obj, ['post_id' => $post_id, 'salesforce_id' => $response]),
                $post_id
            );
        }
    }
}

/**
 * Salesforce may fill Code_Newsletter__c after create_petition() read it, and
 * petitions migrated from Prismic never read it. While the code origine NL is
 * empty, read it again from Salesforce each time the petition is saved.
 *
 * Runs before create_petition(), so a petition created by this same save is not
 * read twice.
 */
function refresh_petition_newsletter_code($post_id)
{
    // acf/save_post also fires for options pages, users and terms ('options', 'user_1'...).
    if (! is_numeric($post_id)) {
        return;
    }

    $post_id = (int) $post_id;
    $post = get_post($post_id);

    if (! $post || $post->post_type !== 'petition') {
        return;
    }

    if ((string) get_field('reserved_codeorigine', $post_id, false) !== '') {
        return;
    }

    $sfid = (string) get_field('sfid', $post_id, false);
    $ext_id = (string) get_field('uidsf', $post_id, false);

    if (is_salesforce_id($sfid)) {
        $sf_obj = get_salesforce_petition($sfid);
        $context = ['post_id' => $post_id, 'salesforce_id' => $sfid];
    } elseif ($ext_id !== '') {
        $sf_obj = get_salesforce_petition_by_ext_id($ext_id);
        $context = ['post_id' => $post_id, 'salesforce_external_id' => $ext_id];
    } else {
        return;
    }

    $code = petition_newsletter_code_from_salesforce($sf_obj, $context);

    if ($code !== '') {
        update_field('reserved_codeorigine', $code, $post_id);
    }
}

add_action('acf/save_post', 'refresh_petition_newsletter_code', 15);

add_action('acf/save_post', 'create_petition', 20);

add_action('publish_future_post', 'create_petition', 20);

function update_petition_end_date($post_id)
{
    $post = get_post($post_id);

    if ($post->post_type !== 'petition') {
        return;
    }

    $new_value = get_field('date_de_fin', $post_id);

    if (empty($new_value)) {
        return;
    }

    $ext_id = get_field('uidsf', $post_id);

    if (! $ext_id) {
        return;
    }

    patch_salesforce_petition($ext_id, [
        'Date_de_cloture__c' => (new DateTime($new_value))->format('Y-m-d'),
    ]);
}

add_action('acf/save_post', 'update_petition_end_date', 20);

/**
 * The editor's ACF metabox isn't re-rendered after a save, so it keeps posting
 * the empty Salesforce ID, code origine and code origine NL it was loaded with,
 * even once create_petition() stored them (on publish, or from WP-Cron). Keep
 * the stored values instead of letting that stale form wipe them, which would
 * make create_petition() create the petition in Salesforce again.
 */
function keep_petition_salesforce_link($value, $post_id, $field)
{
    if ($value !== '' && $value !== null) {
        return $value;
    }

    return get_field($field['name'], $post_id, false) ?: $value;
}

add_filter('acf/update_value/name=uidsf', 'keep_petition_salesforce_link', 10, 3);
add_filter('acf/update_value/name=code_origine', 'keep_petition_salesforce_link', 10, 3);
add_filter('acf/update_value/name=reserved_codeorigine', 'keep_petition_salesforce_link', 10, 3);
