<?php

function get_salesforce_petition(string $id)
{
    $url = "services/data/v57.0/sobjects/Petition__c/$id";
    return get_salesforce_data($url);
}

function is_salesforce_id(string $id): bool
{
    return preg_match('/\A[a-zA-Z0-9]{15}(?:[a-zA-Z0-9]{3})?\z/', $id) === 1;
}

function salesforce_petition_ext_id_url(string $external_id): string
{
    // The external ID can be typed in the editor: encode it, dots included, so
    // that it stays a single path segment of the Petition__c resource.
    $segment = str_replace('.', '%2E', rawurlencode($external_id));
    return "services/data/v57.0/sobjects/Petition__c/Ext_ID_Petition__c/$segment";
}

function get_salesforce_petition_by_ext_id(string $external_id)
{
    return get_salesforce_data(salesforce_petition_ext_id_url($external_id));
}

/**
 * Returns the code origine NL of a Salesforce petition, or '' when there is none.
 *
 * Logs why the code is empty: a failed read, a field the API user cannot read and
 * a code Salesforce has not generated yet all leave the same empty field.
 *
 * @param mixed $sf_obj  Response of get_salesforce_petition() or get_salesforce_petition_by_ext_id().
 * @param array $context Identifies the petition in the log (post_id, salesforce_id or salesforce_external_id).
 */
function petition_newsletter_code_from_salesforce(mixed $sf_obj, array $context): string
{
    if (! is_array($sf_obj)) {
        log_petition_salesforce_issue('error', 'Salesforce petition read failed', $context);
        return '';
    }

    // Salesforce answers an error (NOT_FOUND, INVALID_SESSION_ID...) with a list of {errorCode, message}.
    if (array_is_list($sf_obj)) {
        $context['salesforce_errors'] = array_values(array_filter(array_map(
            static fn ($error) => is_array($error) ? ($error['errorCode'] ?? null) : null,
            $sf_obj
        )));
        log_petition_salesforce_issue('error', 'Salesforce petition read failed', $context);
        return '';
    }

    // Salesforce returns every field the API user can read, null ones included.
    if (! array_key_exists('Code_Newsletter__c', $sf_obj)) {
        log_petition_salesforce_issue('warning', 'Code_Newsletter__c missing from the Salesforce response', $context);
        return '';
    }

    $code = $sf_obj['Code_Newsletter__c'];

    if ($code === null || $code === '') {
        log_petition_salesforce_issue('info', 'Code_Newsletter__c still empty in Salesforce', $context);
        return '';
    }

    if (! is_string($code)) {
        log_petition_salesforce_issue('warning', 'Code_Newsletter__c is not a string', $context);
        return '';
    }

    return $code;
}

/**
 * Sends a Salesforce issue met on a petition to Sentry when it is configured,
 * otherwise to the PHP error log.
 *
 * 'info' issues only go to the error log: they are expected, and repeat on every
 * save of the petition.
 *
 * @param string $level 'error', 'warning' or 'info'.
 */
function log_petition_salesforce_issue(string $level, string $message, array $context): void
{
    $sentry_enabled = $level !== 'info'
        && defined('WP_SENTRY_PHP_DSN')
        && ! empty(WP_SENTRY_PHP_DSN)
        && function_exists('Sentry\\withScope')
        && function_exists('Sentry\\captureMessage')
        && class_exists('Sentry\\Severity');

    if ($sentry_enabled) {
        call_user_func('Sentry\\withScope', function ($scope) use ($level, $message, $context) {
            $scope->setContext('salesforce', $context);
            $severity_class = 'Sentry\\Severity';
            $severity = $level === 'error' ? $severity_class::error() : $severity_class::warning();
            call_user_func('Sentry\\captureMessage', $message, $severity);
        });

        return;
    }

    $encoded_context = function_exists('wp_json_encode')
        ? wp_json_encode($context)
        : json_encode($context);

    error_log(sprintf('[%s] %s %s', $level, $message, $encoded_context ?: '{}'));
}

function post_salesforce_petition(array $data): string|false
{
    $url = 'services/data/v57.0/sobjects/Petition__c/';
    $response = post_salesforce_data($url, $data);
    if ($response !== false && $response['success'] === true) {
        return $response['id'];
    }
    return false;
}

function patch_salesforce_petition(string $external_id, array $data)
{
    return patch_salesforce_data(salesforce_petition_ext_id_url($external_id), $data);
}

function get_salesforce_petition_counter(string $ext_id)
{
    $url = "services/data/v57.0/query/?q=SELECT+Nb_signatures_total__c+FROM+Petition__c+WHERE+Ext_ID_Petition__c+=+'$ext_id'";
    return get_salesforce_data($url);
}

function sync_signatures_to_salesforce($signatures)
{
    $sync_date = date('Y-m-d H:i:s');

    // Create bulk job
    $job = create_bulk_job_signatures();
    if (! $job) {
        WP_CLI::error('Error creating bulk job');
        return;
    }

    $job_id = $job['id'];
    $url_upload = $job['contentUrl'];

    // Prepare data
    $csv_data = prepare_bulk_data($signatures);

    if (! upload_bulk_data($url_upload, $csv_data)) {
        WP_CLI::error('Error uploading bulk data');
        return;
    }

    // Launch the job
    if (! close_bulk_job($job_id)) {
        WP_CLI::error('Error closing bulk job');
        return;
    }

    // Set all signatures in pending
    foreach ($signatures as $signature) {
        update_signature_status($signature['petition_id'], $signature['user_id'], 1, $signature['is_synched'], $sync_date);
    }

    // Job is processing
    $job_data = poll_job_state($job_id);
    $job_state = $job_data['state'] ?? '';

    if (! in_array($job_state, ['JobComplete', 'Aborted', 'Failed'], true)) {
        WP_CLI::error("Bulk job {$job_id} did not reach a terminal state");
        return;
    }

    // Results
    $processed_signatures = process_job_results($job_id);

    if ($processed_signatures === false) {
        if (in_array($job_state, ['Aborted', 'Failed'], true) && bulk_job_has_no_processed_records($job_data)) {
            mark_unprocessed_signatures_batch_as_failed($signatures, []);
            WP_CLI::error("Bulk job {$job_id} failed before processing records; all signatures were marked as retryable");
            return;
        }

        WP_CLI::error("Error getting bulk job {$job_id} results");
        return;
    }

    if (in_array($job_state, ['Aborted', 'Failed'], true)) {
        mark_unprocessed_signatures_batch_as_failed($signatures, $processed_signatures);
        WP_CLI::error("Bulk job {$job_id} failed; unmatched signatures were marked as retryable");
        return;
    }
}

function create_bulk_job_signatures()
{
    $url = 'services/data/v57.0/jobs/ingest';
    return post_salesforce_data($url, [
        'object' => 'Signature_de_petition__c',
        'operation' => 'insert',
        'contentType' => 'CSV',
        'lineEnding' => 'CRLF',
    ]);
}

function prepare_bulk_data($signatures)
{
    $fp = fopen('php://temp', 'r+');
    $csv_header = ['Ext_ID_WP__c', 'Petition__r.Ext_ID_Petition__c', 'Civilite__c', 'Prenom__c', 'Nom__c',
        'Email__c', 'Date_signature_petition__c', 'Pays__c', 'Code_Postal__c',
        'Mobile__c', 'Type_signature__c', 'Code_Marketing_Prestataire__c', 'Lien_annulation__c', 'Message__c'];
    fputcsv($fp, $csv_header, ',', '"', '', "\r\n");

    foreach ($signatures as $signature) {
        $uidsf = get_field('uidsf', $signature['petition_id']);
        $message = stripslashes((string) $signature['message']);
        $line = [$signature['petition_id'], $uidsf, $signature['civility'], $signature['firstname'], $signature['lastname'],
            $signature['email'], $signature['date_signature'], $signature['country'], $signature['postal_code'],
            $signature['phone'], 'W', $signature['code_origine'], '', $message];
        fputcsv($fp, $line, ',', '"', '', "\r\n");
    }
    rewind($fp);
    $csv_data = stream_get_contents($fp);
    fclose($fp);

    WP_CLI::log(sprintf('Prepared bulk CSV for %d signature(s)', count($signatures)));

    return $csv_data;
}

function upload_bulk_data($url_upload, $data)
{
    $access_token = get_salesforce_access_token();

    if (is_wp_error($access_token)) {
        echo 'Erreur : ' . $access_token->get_error_message();
        return false;
    }

    $response = wp_remote_request(getenv('AIF_SALESFORCE_URL') . $url_upload, [
        'method'    => 'PUT',
        'body'      => $data,
        'timeout'   => 60,
        'headers'   => [
            'Content-Type' => 'text/csv',
            'Authorization' => 'Bearer ' . $access_token,
        ],
    ]);

    if (is_wp_error($response)) {
        echo 'Erreur de requête Salesforce : ' . $response->get_error_message() . PHP_EOL;
        return false;
    }

    if (wp_remote_retrieve_response_code($response) >= 300) {
        // Only log Salesforce error codes: the raw body may echo uploaded records.
        $error_codes = [];
        foreach ((array) json_decode(wp_remote_retrieve_body($response), true) as $error) {
            $error_code = is_array($error) ? ($error['errorCode'] ?? null) : null;
            if (is_string($error_code) && preg_match('/\A[A-Z][A-Z0-9_]{0,63}\z/D', $error_code) === 1) {
                $error_codes[] = $error_code;
            }
        }
        echo 'Erreur de requête Salesforce : HTTP ' . wp_remote_retrieve_response_code($response) . ($error_codes ? ' ' . implode(', ', $error_codes) : '') . PHP_EOL;
        return false;
    }

    return true;
}

function close_bulk_job($job_id)
{
    $url = "services/data/v57.0/jobs/ingest/$job_id";
    return patch_salesforce_data($url, [
        'state' => 'UploadComplete',
    ]);
}

const SECONDS_BETWEEN_CHECKS = 30;

function poll_job_state($job_id)
{
    $ecoule = 0;
    $state = '';
    $job_data = null;

    while (! in_array($state, ['JobComplete', 'Aborted', 'Failed'])) {
        sleep(SECONDS_BETWEEN_CHECKS);
        $ecoule += SECONDS_BETWEEN_CHECKS;

        $access_token = get_salesforce_access_token();

        if (is_wp_error($access_token)) {
            WP_CLI::error('Erreur : ' . $access_token->get_error_message());
            return;
        }

        $response = wp_remote_get(getenv('AIF_SALESFORCE_URL') . "services/data/v57.0/jobs/ingest/$job_id", [
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
            ],
            'timeout' => 30,
        ]);

        if (! is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $job_data = json_decode(wp_remote_retrieve_body($response), true);
            $state = $job_data['state'];
            $processed = (int) ($job_data['numberRecordsProcessed'] ?? 0);
            $failed = (int) ($job_data['numberRecordsFailed'] ?? 0);
            $error_reported = ! empty($job_data['errorMessage']) ? ' Salesforce reported a job error.' : '';
            WP_CLI::log("Statut du job {$job_id} après {$ecoule}s : {$state}. Records processed: {$processed}, failed: {$failed}.{$error_reported}");
        } else {
            WP_CLI::error('Error getting bulk job status');
            break;
        }
    }

    return $job_data;
}

function mark_unprocessed_signatures_batch_as_failed($signatures, array $processed_signatures): void
{
    foreach ($signatures as $signature) {
        if (in_array(get_signature_sync_key($signature['petition_id'], $signature['email']), $processed_signatures, true)) {
            continue;
        }

        update_signature_status($signature['petition_id'], $signature['user_id'], 0, 0, date('Y-m-d H:i:s'), true);
    }
}

function bulk_job_has_no_processed_records(array $job_data): bool
{
    return ((int) ($job_data['numberRecordsProcessed'] ?? 0)) === 0
        && ((int) ($job_data['numberRecordsFailed'] ?? 0)) === 0;
}

function process_job_results($job_id)
{
    $success = get_bulk_success_results($job_id);
    $failed = get_bulk_failed_results($job_id);
    $unprocessed = get_bulk_unprocessed_results($job_id);

    if ($success === false || $failed === false || $unprocessed === false) {
        return false;
    }

    $processed_signatures = [];

    process_bulk_result_rows($success, 0, 1, true, $processed_signatures);
    process_bulk_result_rows($failed, 0, 0, true, $processed_signatures);
    process_bulk_result_rows($unprocessed, 0, 0, false, $processed_signatures);

    return $processed_signatures;
}

function process_bulk_result_rows(array $results, int $pending, int $is_synched, bool $increment_nb_try, array &$processed_signatures): void
{
    foreach ($results as $result) {
        $petition_id = $result['Ext_ID_WP__c'];
        $email = $result['Email__c'];
        $user_id = get_local_user($email)->id;

        update_signature_status($petition_id, $user_id, $pending, $is_synched, date('Y-m-d H:i:s'), $increment_nb_try);
        $processed_signatures[] = get_signature_sync_key($petition_id, $email);
    }
}

function get_signature_sync_key($petition_id, string $email): string
{
    return $petition_id . '|' . strtolower($email);
}

function get_bulk_success_results($job_id)
{
    $access_token = get_salesforce_access_token();

    if (is_wp_error($access_token)) {
        echo 'Erreur : ' . $access_token->get_error_message();
        return false;
    }

    $url = getenv('AIF_SALESFORCE_URL') . "services/data/v57.0/jobs/ingest/$job_id/successfulResults";
    $reponse = wp_remote_get($url, ['headers' => ['Authorization' => 'Bearer ' . $access_token], 'timeout' => 30]);
    if (!is_wp_error($reponse) && wp_remote_retrieve_response_code($reponse) == 200) {
        $csv_parser = new CsvParser(wp_remote_retrieve_body($reponse));
        return $csv_parser->getRows();
    }
    return false;
}

function get_bulk_failed_results($job_id)
{
    $access_token = get_salesforce_access_token();

    if (is_wp_error($access_token)) {
        echo 'Erreur : ' . $access_token->get_error_message();
        return false;
    }

    $url = getenv('AIF_SALESFORCE_URL') . "services/data/v57.0/jobs/ingest/$job_id/failedResults";
    $reponse = wp_remote_get($url, ['headers' => ['Authorization' => 'Bearer ' . $access_token], 'timeout' => 30]);
    if (!is_wp_error($reponse) && wp_remote_retrieve_response_code($reponse) == 200) {
        $csv_parser = new CsvParser(wp_remote_retrieve_body($reponse));
        return $csv_parser->getRows();
    }
    return false;
}

function get_bulk_unprocessed_results($job_id)
{
    $access_token = get_salesforce_access_token();

    if (is_wp_error($access_token)) {
        echo 'Erreur : ' . $access_token->get_error_message();
        return false;
    }

    $url = getenv('AIF_SALESFORCE_URL') . "services/data/v57.0/jobs/ingest/$job_id/unprocessedrecords";
    $reponse = wp_remote_get($url, ['headers' => ['Authorization' => 'Bearer ' . $access_token], 'timeout' => 30]);
    if (!is_wp_error($reponse) && wp_remote_retrieve_response_code($reponse) == 200) {
        $csv_parser = new CsvParser(wp_remote_retrieve_body($reponse));
        return $csv_parser->getRows();
    }
    return false;
}

class CsvParser
{
    private $rows = [];
    public function __construct($csv_string)
    {
        $lines = str_getcsv($csv_string, "\n", escape: '');
        if (count($lines) < 2) {
            return;
        }
        $header = str_getcsv(array_shift($lines), escape: '');
        foreach ($lines as $line) {
            if (empty(trim($line))) {
                continue;
            }
            $row_data = str_getcsv($line, escape: '');
            if (count($header) == count($row_data)) {
                $this->rows[] = array_combine($header, $row_data);
            }
        }
    }
    public function getRows()
    {
        return $this->rows;
    }
}
