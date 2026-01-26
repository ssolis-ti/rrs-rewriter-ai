<?php
/**
 * Helper Functions
 *
 * Collection of utility functions used throughout the plugin.
 * These functions handle common tasks like logging, queue management,
 * and processed news tracking.
 *
 * FUNCTIONS:
 * - rss_ai_rewriter_debug_log(): Centralized logging with context
 * - rss_ai_rewriter_add_pending_item(): Add items to queue
 * - rss_ai_rewriter_remove_pending_item(): Remove items from queue
 * - rss_ai_rewriter_add_processed_log(): Log processed items
 *
 * USAGE: These functions are called by AJAX handlers, services, and cron jobs.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Utilities
 * @since      1.0.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Debug logging function.
 *
 * Logs messages to WordPress debug log if WP_DEBUG is enabled.
 * ALWAYS stores in WordPress option for admin display.
 *
 * @param string $message The message to log.
 * @param string $context Context/category for the log entry.
 */
function rss_ai_rewriter_debug_log($message, $context = 'general')
{
    $timestamp = current_time('Y-m-d H:i:s');
    $formatted_message = sprintf('[RSS AI Rewriter][%s][%s] %s', $timestamp, $context, $message);

    // Always log to error_log if WP_DEBUG is enabled
    if (defined('WP_DEBUG') && WP_DEBUG) {
        error_log($formatted_message);
    }

    // ALWAYS store in option for admin display (even if WP_DEBUG is off)
    $debug_logs = get_option('rss_ai_rewriter_debug_log', array());
    $debug_logs[] = array(
        'time' => $timestamp,
        'context' => $context,
        'message' => $message,
    );

    // Keep only last 200 entries (increased from 100)
    if (count($debug_logs) > 200) {
        $debug_logs = array_slice($debug_logs, -200);
    }

    update_option('rss_ai_rewriter_debug_log', $debug_logs);
}

/**
 * Checks if the Emergency Stop is active.
 *
 * @return bool True if stopped, false otherwise.
 */
function rss_ai_rewriter_is_emergency_stopped()
{
    return (bool) get_option('rss_ai_rewriter_emergency_stop', 0);
}

/**
 * Adds an item to the pending queue.
 *
 * @param array $item Item data with 'title', 'content', 'guid', 'link', 'feed_source', etc.
 * @return array|bool The added item with its unique ID on success, false on failure.
 * @note Enforces a strict limit of 500 items (FIFO) to prevent DB bloat.
 */
function rss_ai_rewriter_add_pending($item)
{
    // Validate required fields
    if (empty($item['title']) || empty($item['content']) || empty($item['guid']) || empty($item['link'])) {
        rss_ai_rewriter_debug_log('Cannot add pending item - missing required fields', 'add_pending_error');
        return false;
    }

    $pending_items = get_option('rss_ai_rewriter_pending_items', array());

    // Check if item already exists by GUID
    foreach ($pending_items as $pending_item) {
        if (isset($pending_item['guid']) && $pending_item['guid'] === $item['guid']) {
            rss_ai_rewriter_debug_log('Item already in pending queue: ' . $item['guid'], 'add_pending_duplicate');
            return false;
        }
    }

    // Generate unique item ID
    $item_id = 'item_' . uniqid() . '_' . time();

    // Prepare pending item
    $pending_item = array(
        'item_id' => $item_id,
        'title' => sanitize_text_field($item['title']),
        'content' => wp_kses_post($item['content']),
        'guid' => sanitize_text_field($item['guid']),
        'link' => esc_url_raw($item['link']),
        'feed_source' => isset($item['feed_source']) ? esc_url_raw($item['feed_source']) : '',
        'date' => isset($item['date']) ? $item['date'] : current_time('Y-m-d H:i:s'),
        'fetch_date' => current_time('Y-m-d H:i:s'),
    );

    $pending_items[] = $pending_item;

    // FIFO Rotation: Keep only the last 500 items to prevent DB bloat
    if (count($pending_items) > 500) {
        $pending_items = array_slice($pending_items, -500);
        rss_ai_rewriter_debug_log('Pending items limit reached, oldest items removed', 'add_pending_limit');
    }

    update_option('rss_ai_rewriter_pending_items', $pending_items);

    rss_ai_rewriter_debug_log('Added item to pending: ' . $item['title'] . ' (ID: ' . $item_id . ')', 'add_pending_success');
    return $pending_item;
}

/**
 * Removes an item from the pending queue by item_id.
 *
 * @param string $item_id The item ID to remove.
 * @return bool True on success, false if not found.
 */
function rss_ai_rewriter_remove_pending($item_id)
{
    $pending_items = get_option('rss_ai_rewriter_pending_items', array());
    $found = false;

    foreach ($pending_items as $key => $item) {
        if (isset($item['item_id']) && $item['item_id'] === $item_id) {
            unset($pending_items[$key]);
            $found = true;
            break;
        }
    }

    if ($found) {
        $pending_items = array_values($pending_items); // Re-index array
        update_option('rss_ai_rewriter_pending_items', $pending_items);
        rss_ai_rewriter_debug_log('Removed pending item: ' . $item_id, 'remove_pending');
        return true;
    }

    rss_ai_rewriter_debug_log('Pending item not found: ' . $item_id, 'remove_pending_error');
    return false;
}

/**
 * Adds a log entry to the processed news log.
 *
 * @param array $log_data Log data with 'title', 'link', 'status', 'post_id', etc.
 */
function rss_ai_rewriter_add_log($log_data)
{
    $logs = get_option('rss_ai_rewriter_logs', array());

    $log_entry = array(
        'log_id' => 'log_' . uniqid() . '_' . time(),
        'title' => isset($log_data['title']) ? sanitize_text_field($log_data['title']) : '',
        'link' => isset($log_data['link']) ? esc_url_raw($log_data['link']) : '',
        'status' => isset($log_data['status']) ? sanitize_text_field($log_data['status']) : 'unknown',
        'post_id' => isset($log_data['post_id']) ? intval($log_data['post_id']) : 0,
        'date' => current_time('Y-m-d H:i:s'),
        // AUDIT FIX: Store AI Score and Category in logs
        'score' => isset($log_data['score']) ? intval($log_data['score']) : 0,
        'category' => isset($log_data['category']) ? sanitize_text_field($log_data['category']) : '-',
    );

    $logs[] = $log_entry;

    // Keep only last 500 logs
    if (count($logs) > 500) {
        $logs = array_slice($logs, -500);
    }

    update_option('rss_ai_rewriter_logs', $logs);
    rss_ai_rewriter_debug_log('Added log entry: ' . $log_entry['title'], 'add_log');
}
