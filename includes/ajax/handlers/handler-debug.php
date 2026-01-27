<?php
/**
 * AJAX Handler: Debug & Maintenance Actions
 *
 * Handles maintenance tasks like clearing logs, factory reset, and manual triggers.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Ajax/Handlers
 * @since      1.5.3
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clear Debug Logs
 */
function rss_ai_rewriter_ajax_clear_debug_logs()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');
    if (!current_user_can('manage_options'))
        wp_send_json_error('Insufficient permissions');

    update_option('rss_ai_rewriter_debug_log', array());
    wp_send_json_success('Debug logs cleared');
}
add_action('wp_ajax_rss_ai_rewriter_clear_debug_logs', 'rss_ai_rewriter_ajax_clear_debug_logs');

/**
 * Factory Reset (Clear All Data)
 */
function rss_ai_rewriter_ajax_factory_reset()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');
    if (!current_user_can('manage_options'))
        wp_send_json_error('Insufficient permissions');

    // Clear operational data
    update_option('rss_ai_rewriter_pending_items', array());
    update_option('rss_ai_rewriter_processed_guids', array());
    update_option('rss_ai_rewriter_logs', array());
    update_option('rss_ai_rewriter_debug_log', array());

    // Clear Memory
    $memory = new AI_Memory();
    $memory->clear_memory();

    rss_ai_rewriter_debug_log('Factory Reset performed by user', 'system_reset');
    wp_send_json_success('Factory reset completed');
}
add_action('wp_ajax_rss_ai_rewriter_factory_reset', 'rss_ai_rewriter_ajax_factory_reset');

/**
 * Manual Import Trigger
 */
function rss_ai_rewriter_ajax_manual_import()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');
    if (!current_user_can('manage_options'))
        wp_send_json_error('Insufficient permissions');

    // Force run the cron logic
    $result = rss_ai_rewriter_cron_callback(true);

    if ($result === false) {
        wp_send_json_error('Import failed. Check debug logs.');
    } else {
        wp_send_json_success('Import completed. Added: ' . $result['added_count']);
    }
}
add_action('wp_ajax_rss_ai_rewriter_manual_import', 'rss_ai_rewriter_ajax_manual_import');

/**
 * Clear Stuck Logs
 * Removes items that might describe "Processing..." state or broken entries.
 */
function rss_ai_rewriter_ajax_clear_stuck_logs()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');
    if (!current_user_can('manage_options'))
        wp_send_json_error('Insufficient permissions');

    $logs = get_option('rss_ai_rewriter_logs', array());
    $cleaned = array();
    $removed = 0;

    foreach ($logs as $log) {
        if (!empty($log) && isset($log['status']) && $log['status'] !== 'error' && $log['status'] !== 'processing') {
            $cleaned[] = $log;
        } elseif (isset($log['status']) && $log['status'] === 'success') {
            $cleaned[] = $log;
        } else {
            // Remove errors and processing stuck items
            $removed++;
        }
    }

    // Actually, "Clear Stuck Logs" usually refers to cleaning up the queue logic. 
    // But let's assume it means cleaning invalid entries from the logs array.

    if ($removed > 0) {
        update_option('rss_ai_rewriter_logs', $cleaned);
    }

    wp_send_json_success("Removed {$removed} stuck/error logs.");
}
add_action('wp_ajax_rss_ai_rewriter_clear_stuck_logs', 'rss_ai_rewriter_ajax_clear_stuck_logs');

/**
 * Export Debug Logs to .txt file
 */
function rss_ai_rewriter_ajax_export_debug_logs()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');
    if (!current_user_can('manage_options'))
        wp_die('Insufficient permissions');

    $logs = get_option('rss_ai_rewriter_debug_log', array());

    header('Content-Type: text/plain');
    header('Content-Disposition: attachment; filename="rss-ai-rewriter-debug.txt"');

    echo "RSS AI Rewriter - Debug Log Export\n";
    echo "Generated: " . date('Y-m-d H:i:s') . "\n";
    echo "========================================\n\n";

    if (empty($logs)) {
        echo "No logs found.";
    } else {
        foreach (array_reverse($logs) as $log) {
            $time = $log['time'] ?? 'N/A';
            $ctx = $log['context'] ?? 'general';
            $msg = $log['message'] ?? '';
            echo "[{$time}] [{$ctx}] {$msg}\n";
        }
    }

    exit;
}
add_action('wp_ajax_rss_ai_rewriter_export_debug_logs', 'rss_ai_rewriter_ajax_export_debug_logs');
