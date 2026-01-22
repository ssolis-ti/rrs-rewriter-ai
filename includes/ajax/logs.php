<?php
/**
 * AJAX: Logs Handlers
 *
 * Handles cleanup and maintenance of the history of processed articles.
 * Includes purge and individual deletion logic.
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AJAX: Delete Log Entry
 */
function rss_ai_rewriter_ajax_delete_log()
{
    ob_start();
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        ob_end_clean();
        wp_send_json_error('Insufficient permissions');
    }

    $log_id = isset($_POST['log_id']) ? sanitize_text_field($_POST['log_id']) : '';
    if (empty($log_id)) {
        ob_end_clean();
        wp_send_json_error('No log ID provided');
    }

    $logs = get_option('rss_ai_rewriter_logs', array());
    $found = false;

    foreach ($logs as $key => $log) {
        if (isset($log['log_id']) && $log['log_id'] === $log_id) {
            unset($logs[$key]);
            $found = true;
            break;
        }
    }

    if ($found) {
        $logs = array_values($logs);
        update_option('rss_ai_rewriter_logs', $logs);
        rss_ai_rewriter_debug_log("Log entry deleted: {$log_id}", 'ajax_delete_log');
        ob_end_clean();
        wp_send_json_success('Log entry deleted');
    } else {
        ob_end_clean();
        wp_send_json_error('Log not found');
    }
    wp_die();
}
add_action('wp_ajax_rss_ai_rewriter_ajax_delete_log', 'rss_ai_rewriter_ajax_delete_log');

/**
 * AJAX: Purge Logs (Stuck or All)
 */
function rss_ai_rewriter_purge_logs()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');
    if (!current_user_can('manage_options'))
        wp_send_json_error('Forbidden');

    $mode = isset($_POST['mode']) ? sanitize_text_field($_POST['mode']) : 'stuck';
    $logs = get_option('rss_ai_rewriter_logs', array());
    $initial_count = count($logs);

    if ($mode === 'all') {
        update_option('rss_ai_rewriter_logs', array());
        rss_ai_rewriter_debug_log("Purged ALL logs ($initial_count items)", 'logs');
        wp_send_json_success("All logs purged.");
    } else {
        // Mode 'stuck': Remove logs without ID or Title
        $cleaned_logs = array_filter($logs, function ($log) {
            return !empty($log) && is_array($log) && (!empty($log['log_id']) || !empty($log['title']));
        });
        $cleaned_logs = array_values($cleaned_logs);
        update_option('rss_ai_rewriter_logs', $cleaned_logs);

        $removed = $initial_count - count($cleaned_logs);
        rss_ai_rewriter_debug_log("Purged $removed stuck/ghost logs.", 'logs');
        wp_send_json_success("Cleaned $removed stuck logs.");
    }
    wp_die();
}
add_action('wp_ajax_rss_ai_rewriter_purge_logs', 'rss_ai_rewriter_purge_logs');