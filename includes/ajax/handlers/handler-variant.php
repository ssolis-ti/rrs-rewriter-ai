<?php
/**
 * AJAX Handler: Generate Variant Post
 *
 * Creates a new post variant from an existing post.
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
 * Generate a variant of an existing post.
 *
 * @return void Sends JSON response.
 */
function rss_ai_rewriter_ajax_generate_variant_post()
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
    $new_post_id = $post_publisher->generate_variant_from_post($post_id);

    if ($new_post_id > 0) {
        rss_ai_rewriter_debug_log("Variant post {$new_post_id} generated from {$post_id}", 'ajax_variant');
        wp_send_json_success('Variant post created successfully');
    } else {
        wp_send_json_error('Failed to generate variant post');
    }
}
add_action('wp_ajax_rss_ai_rewriter_generate_variant_post', 'rss_ai_rewriter_ajax_generate_variant_post');
