<?php
/**
 * AJAX Handler: Delete Pending Items
 *
 * Removes selected items from the pending queue.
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
 * Delete selected pending items from queue.
 *
 * @return void Sends JSON response.
 */
function rss_ai_rewriter_ajax_delete_pending()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    $item_ids = isset($_POST['item_ids']) ? array_map('sanitize_text_field', (array) $_POST['item_ids']) : array();
    if (empty($item_ids)) {
        wp_send_json_error('No items selected');
    }

    $deleted_count = 0;
    foreach ($item_ids as $item_id) {
        if (rss_ai_rewriter_remove_pending($item_id)) {
            $deleted_count++;
        }
    }

    wp_send_json_success(array(
        'message' => "Deleted {$deleted_count} items",
        'deleted_count' => $deleted_count,
    ));
}
add_action('wp_ajax_rss_ai_rewriter_delete_pending', 'rss_ai_rewriter_ajax_delete_pending');
