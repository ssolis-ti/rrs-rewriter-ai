<?php
/**
 * AJAX Handler: Process Pending Items
 *
 * Orchestrates the transformation of raw RSS items into WordPress posts.
 * Uses Post_Publisher to handle AI rewriting and media library integration.
 *
 * FLOW:
 * 1. Validate user permissions and nonce
 * 2. Find item in pending queue by ID
 * 3. Call Post_Publisher->create_post()
 * 4. Remove from pending, add to processed log
 * 5. Return success with new log entries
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
 * Process selected pending items into WordPress posts.
 *
 * @return void Sends JSON response.
 */
function rss_ai_rewriter_ajax_process_pending()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    $item_ids = isset($_POST['item_ids']) ? array_map('sanitize_text_field', (array) $_POST['item_ids']) : array();
    if (empty($item_ids)) {
        wp_send_json_error('No items selected');
    }

    set_time_limit(0); // Crucial for processing multiple AI articles
    $pending_items = get_option('rss_ai_rewriter_pending_items', array());
    $post_publisher = new Post_Publisher();
    $processed_count = 0;
    $errors = array();
    $new_logs = array();

    foreach ($item_ids as $index => $item_id) {
        rss_ai_rewriter_debug_log("=== BULK PROCESSING ITEM " . ($index + 1) . "/" . count($item_ids) . " ===", 'bulk_process');
        rss_ai_rewriter_debug_log("Looking for item_id: {$item_id}", 'bulk_process');

        $item_data = null;
        foreach ($pending_items as $item) {
            if (isset($item['item_id']) && $item['item_id'] == $item_id) {
                $item_data = $item;
                break;
            }
        }

        if (!$item_data) {
            $errors[] = "Item {$item_id} not found in pending list";
            rss_ai_rewriter_debug_log("ERROR: Item {$item_id} not found in pending_items", 'bulk_process_error');
            continue;
        }

        rss_ai_rewriter_debug_log("Found item: " . ($item_data['title'] ?? 'no title'), 'bulk_process');

        try {
            $post_id = $post_publisher->create_post($item_data);
            rss_ai_rewriter_debug_log("create_post returned: {$post_id}", 'bulk_process');

            if ($post_id > 0) {
                rss_ai_rewriter_remove_pending($item_id);
                $log_entry = array(
                    'log_id' => uniqid('log_'),
                    'title' => $item_data['title'],
                    'link' => $item_data['link'],
                    'status' => get_option('rss_ai_rewriter_post_status', 'draft'),
                    'post_id' => $post_id,
                    'date' => current_time('mysql'),
                    'permalink' => get_permalink($post_id),
                    'edit_url' => admin_url('post.php?action=edit&post=' . $post_id),
                );
                rss_ai_rewriter_add_log($log_entry);
                $processed_count++;
                $new_logs[] = $log_entry;
                rss_ai_rewriter_debug_log("SUCCESS: Item {$item_id} -> Post {$post_id}", 'bulk_process');
            } else {
                $errors[] = "Failed to create post for item {$item_id} (returned 0)";
                rss_ai_rewriter_debug_log("FAILED: create_post returned 0 for item {$item_id}", 'bulk_process_error');
            }
        } catch (Exception $e) {
            $errors[] = "Exception processing item {$item_id}: " . $e->getMessage();
            rss_ai_rewriter_debug_log("EXCEPTION: " . $e->getMessage(), 'bulk_process_error');
        }
    }

    if ($processed_count > 0) {
        wp_send_json_success(array(
            'message' => "Successfully processed {$processed_count} items",
            'processed_count' => $processed_count,
            'new_logs' => $new_logs,
            'errors' => $errors,
        ));
    } else {
        wp_send_json_error('No items were processed. Errors: ' . implode(', ', $errors));
    }
}
add_action('wp_ajax_rss_ai_rewriter_process_pending', 'rss_ai_rewriter_ajax_process_pending');
