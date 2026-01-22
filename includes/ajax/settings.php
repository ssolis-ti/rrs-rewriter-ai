<?php
/**
 * AJAX: Settings Handlers
 *
 * Handles all requests related to saving plugin configuration and
 * verifying connectivity (Validating feeds, API keys).
 *
 * FLOW: JS (admin.js) -> wp_ajax_ -> This File -> Settings_Manager.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AJAX: Manual Cron Trigger
 */
function rss_ai_rewriter_ajax_manual_cron()
{
    ob_start();
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        ob_end_clean();
        wp_send_json_error('Insufficient permissions');
    }

    try {
        set_time_limit(0); // Allow long execution for large feed imports
        rss_ai_rewriter_debug_log('Manual cron triggered via AJAX', 'ajax_manual_cron');
        $result = rss_ai_rewriter_cron_callback(true);

        // Handle case where cron returns false (disabled or no feeds)
        if ($result === false) {
            ob_end_clean();
            wp_send_json_error(__('Import failed. Check that you have configured RSS feeds and that processing is enabled.', 'rss-ai-rewriter'));
            return;
        }

        $pending_count = count(get_option('rss_ai_rewriter_pending_items', array()));
        ob_end_clean();

        $added_count = isset($result['added_count']) ? intval($result['added_count']) : 0;
        $added_items = isset($result['added_items']) ? $result['added_items'] : array();

        wp_send_json_success(array(
            'message' => sprintf(__('Manual import completed. %d new items added. %d items in queue.', 'rss-ai-rewriter'), $added_count, $pending_count),
            'added_count' => $added_count,
            'added_items' => $added_items,
            'total_pending' => $pending_count
        ));
    } catch (Exception $e) {
        rss_ai_rewriter_debug_log('Manual cron error: ' . $e->getMessage(), 'ajax_manual_cron_error');
        ob_end_clean();
        wp_send_json_error(__('Error: ', 'rss-ai-rewriter') . $e->getMessage());
    }
}
add_action('wp_ajax_rss_ai_rewriter_manual_cron', 'rss_ai_rewriter_ajax_manual_cron');

/**
 * AJAX: Validate Feeds
 */
function rss_ai_rewriter_ajax_validate_feeds()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    $feeds = get_option('rss_ai_rewriter_feeds', '');
    if (empty($feeds)) {
        wp_send_json_error('No feeds configured');
    }

    $feed_urls = array_map('trim', explode(',', $feeds));
    $rss_manager = new RSS_Manager();
    $results = array();

    foreach ($feed_urls as $url) {
        if (!empty($url)) {
            $result = $rss_manager->validate_feed($url);
            $result['url'] = $url;
            $results[] = $result;
        }
    }

    wp_send_json_success($results);
}
add_action('wp_ajax_rss_ai_rewriter_validate_feeds', 'rss_ai_rewriter_ajax_validate_feeds');

/**
 * AJAX: Toggle Processing Enabled
 */
function rss_ai_rewriter_ajax_toggle_enabled()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    $current = get_option('rss_ai_rewriter_enabled', 0);
    $new_value = $current ? 0 : 1;
    update_option('rss_ai_rewriter_enabled', $new_value);

    wp_clear_scheduled_hook('rss_ai_cron');
    if ($new_value) {
        $interval = get_option('rss_ai_rewriter_cron_interval', 'hourly');
        wp_schedule_event(time(), $interval, 'rss_ai_cron');
    }

    $message = $new_value ? __('Processing enabled', 'rss-ai-rewriter') : __('Processing paused', 'rss-ai-rewriter');
    $button_text = $new_value ? __('Pause Processing', 'rss-ai-rewriter') : __('Resume Processing', 'rss-ai-rewriter');
    $button_class = $new_value ? 'button-secondary' : 'button-primary';

    rss_ai_rewriter_debug_log('Processing toggled: ' . ($new_value ? 'enabled' : 'paused'), 'ajax_toggle');

    wp_send_json_success(array(
        'enabled' => $new_value,
        'message' => $message,
        'button_text' => $button_text,
        'button_class' => $button_class,
    ));
}
add_action('wp_ajax_rss_ai_rewriter_toggle_enabled', 'rss_ai_rewriter_ajax_toggle_enabled');

/**
 * AJAX: Save Settings
 */
function rss_ai_rewriter_ajax_save_settings()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    $tab = isset($_POST['tab']) ? sanitize_text_field($_POST['tab']) : 'settings';

    // Call central manager for unified logic
    $results = Settings_Manager::save_settings($_POST, $tab);

    if ($results['updated']) {
        rss_ai_rewriter_debug_log("Settings updated via AJAX on tab: {$tab}", 'settings_save_ajax');
    }

    // Combine all messages for the frontend
    $messages = array_merge($results['success_messages'], $results['error_messages']);
    $final_msg = !empty($messages) ? implode(' ', $messages) : __('Settings saved.', 'rss-ai-rewriter');

    if (empty($results['error_messages'])) {
        wp_send_json_success($final_msg);
    } else {
        wp_send_json_error($final_msg);
    }
}
add_action('wp_ajax_rss_ai_rewriter_save_settings', 'rss_ai_rewriter_ajax_save_settings');

/**
 * AJAX: Reset Grok Thread
 */
function rss_ai_rewriter_ajax_reset_grok_thread()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    delete_option('rss_ai_rewriter_grok_thread_id');
    rss_ai_rewriter_debug_log('Grok Conversation Thread reset by user', 'ajax_reset_thread');

    wp_send_json_success(__('Grok Conversation Thread has been reset. A new thread will be started on the next call.', 'rss-ai-rewriter'));
}
add_action('wp_ajax_rss_ai_rewriter_reset_grok_thread', 'rss_ai_rewriter_ajax_reset_grok_thread');

/**
 * AJAX: Test Daily Publisher
 * Simplified version with file-based logging for debugging.
 */
function rss_ai_rewriter_ajax_test_daily_publisher()
{
    // File-based log to trace execution (bypasses database)
    $log_file = WP_CONTENT_DIR . '/rss_test_debug.log';
    $log = function ($msg) use ($log_file) {
        file_put_contents($log_file, date('[Y-m-d H:i:s] ') . $msg . "\n", FILE_APPEND);
    };

    $log('=== AJAX TEST STARTED ===');

    // Security checks
    $log('Step 1: Checking nonce...');
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');
    $log('Step 1: Nonce OK');

    $log('Step 2: Checking permissions...');
    if (!current_user_can('manage_options')) {
        $log('Step 2: FAILED - No permissions');
        wp_send_json_error(array('message' => 'No permissions'));
        return;
    }
    $log('Step 2: Permissions OK');

    // Load Automation Manager
    $log('Step 3: Loading Automation_Manager...');
    $automation_file = plugin_dir_path(dirname(__FILE__)) . 'services/class-automation-manager.php';
    $log('Step 3: File path = ' . $automation_file);

    if (!file_exists($automation_file)) {
        $log('Step 3: FAILED - File does not exist!');
        wp_send_json_error(array('message' => 'Automation file not found'));
        return;
    }
    $log('Step 3: File exists');

    require_once $automation_file;
    $log('Step 3: File required');

    if (!class_exists('Automation_Manager')) {
        $log('Step 3: FAILED - Class not defined after require');
        wp_send_json_error(array('message' => 'Class not loaded'));
        return;
    }
    $log('Step 3: Class exists');

    // Run cycle
    $log('Step 4: Creating Automation_Manager instance...');
    $manager = new Automation_Manager();
    $log('Step 4: Instance created');

    $log('Step 5: Running daily cycle with force_run=true...');
    $results = $manager->run_daily_cycle(true);
    $log('Step 5: Cycle completed');
    $log('Step 5: Results = ' . json_encode($results));

    // Send response
    $log('Step 6: Sending success response');
    wp_send_json_success(array(
        'message' => 'Ejecutado: Publicados=' . ($results['published'] ?? 0) . ', Descartados=' . ($results['discarded'] ?? 0)
    ));
}
add_action('wp_ajax_rss_ai_test_daily_publisher', 'rss_ai_rewriter_ajax_test_daily_publisher');