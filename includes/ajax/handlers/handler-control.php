<?php
/**
 * AJAX Handler: Emergency Stop Toggle
 *
 * Toggles the global execution lock.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Ajax/Handlers
 * @since      1.3.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

function rss_ai_rewriter_ajax_toggle_emergency_stop()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    $current_state = rss_ai_rewriter_is_emergency_stopped();
    $new_state = !$current_state;

    update_option('rss_ai_rewriter_emergency_stop', $new_state ? 1 : 0);

    rss_ai_rewriter_debug_log(
        "EMERGENCY STOP " . ($new_state ? 'ACTIVATED' : 'DEACTIVATED') . " by user " . get_current_user_id(),
        'system_control'
    );

    wp_send_json_success(array(
        'message' => 'System state updated',
        'is_stopped' => $new_state
    ));
}
add_action('wp_ajax_rss_ai_rewriter_toggle_emergency_stop', 'rss_ai_rewriter_ajax_toggle_emergency_stop');
