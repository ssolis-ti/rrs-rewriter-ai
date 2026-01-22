<?php
/**
 * AJAX: Memory Handlers
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AJAX: Clear AI Memory
 */
function rss_ai_rewriter_ajax_clear_memory()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    AI_Memory::clear_memory();
    wp_send_json_success('AI Memory cleared successfully');
}
add_action('wp_ajax_rss_ai_rewriter_clear_memory', 'rss_ai_rewriter_ajax_clear_memory');
