<?php
/**
 * AJAX Handler: Clear All Pending
 *
 * Empties the entire pending queue.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Ajax/Handlers
 * @since      1.2.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clear all items from the pending queue.
 *
 * @return void Sends JSON response.
 */
function rss_ai_rewriter_ajax_clear_all_pending()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    update_option('rss_ai_rewriter_pending_items', array());
    rss_ai_rewriter_debug_log('All pending items cleared', 'ajax_clear_all');
    wp_send_json_success('All pending items cleared');
}
add_action('wp_ajax_rss_ai_rewriter_clear_all_pending', 'rss_ai_rewriter_ajax_clear_all_pending');

/**
 * Reset processed GUIDs history.
 * Allows previously fetched news to be re-imported.
 */
function rss_ai_rewriter_ajax_reset_guids()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    update_option('rss_ai_rewriter_processed_guids', array());
    rss_ai_rewriter_debug_log('Processed GUIDs history reset', 'ajax_reset_guids');
    wp_send_json_success('History reset successfully');
}
add_action('wp_ajax_rss_ai_rewriter_reset_guids', 'rss_ai_rewriter_ajax_reset_guids');
