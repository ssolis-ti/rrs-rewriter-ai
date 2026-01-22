<?php
/**
 * AJAX Handler: Reprocess Post
 *
 * Regenerates AI content for an existing WordPress post.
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
 * Reprocess an existing post with new AI content.
 *
 * @return void Sends JSON response.
 */
function rss_ai_rewriter_ajax_reprocess_post()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if ($post_id <= 0) {
        wp_send_json_error('Invalid post ID');
    }

    $post_publisher = new Post_Publisher();
    $success = $post_publisher->reprocess_post($post_id);

    if ($success) {
        rss_ai_rewriter_debug_log("Post {$post_id} reprocessed", 'ajax_reprocess');
        wp_send_json_success('Post reprocessed successfully');
    } else {
        wp_send_json_error('Failed to reprocess post');
    }
}
add_action('wp_ajax_rss_ai_rewriter_reprocess_post', 'rss_ai_rewriter_ajax_reprocess_post');
