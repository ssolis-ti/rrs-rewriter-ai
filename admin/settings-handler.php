<?php
/**
 * Settings Handler
 *
 * Processes settings form, updates options, reschedules cron.
 *
 * @package RSS_AI_Rewriter
 * @author    SaiberAysen
 * @link      https://www.saiberaysen.cl
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Handles the settings form submission.
 */
function rss_ai_rewriter_save_settings()
{
	// HANDLER ERROR PREY: Do not modify redirection logic recklessly
	// =============================================================

	// Check nonce
	if (!wp_verify_nonce($_POST['rss_ai_rewriter_nonce'], 'rss_ai_rewriter_settings')) {
		add_settings_error('rss_ai_rewriter', 'nonce_error', __('Security check failed.', 'rss-ai-rewriter'), 'error');
		$redirect_url = add_query_arg(array('settings-updated' => 'false', 'tab' => 'settings'), admin_url('admin.php?page=rss-ai-rewriter'));
		wp_redirect(esc_url_raw($redirect_url));
		exit;
	}

	// Check capabilities
	if (!current_user_can('manage_options')) {
		add_settings_error('rss_ai_rewriter', 'permissions_error', __('You do not have sufficient permissions to access this page.', 'rss-ai-rewriter'), 'error');
		$redirect_url = add_query_arg(array('settings-updated' => 'false', 'tab' => 'settings'), admin_url('admin.php?page=rss-ai-rewriter'));
		wp_redirect(esc_url_raw($redirect_url));
		exit;
	}

	$tab = isset($_POST['tab']) ? sanitize_text_field($_POST['tab']) : 'settings';

	// Call central manager for unified logic
	$results = Settings_Manager::save_settings($_POST, $tab);

	// Log activity
	if ($results['updated']) {
		rss_ai_rewriter_debug_log("Settings updated via POST on tab: {$tab}", 'settings_save_post');
	}

	// Add standard WordPress settings errors for UI feedback
	if (!empty($results['success_messages'])) {
		foreach ($results['success_messages'] as $msg) {
			add_settings_error('rss_ai_rewriter', 'settings_updated', $msg, 'updated');
		}
	}

	if (!empty($results['error_messages'])) {
		foreach ($results['error_messages'] as $msg) {
			add_settings_error('rss_ai_rewriter', 'settings_error', $msg, 'error');
		}
	}

	// Prepare redirect URL
	$redirect_url = add_query_arg('tab', $tab, admin_url('admin.php?page=rss-ai-rewriter'));
	$redirect_url = add_query_arg('settings-updated', ($results['updated'] ? 'true' : 'false'), $redirect_url);

	wp_redirect(esc_url_raw($redirect_url));
	exit;
}
add_action('admin_post_rss_ai_rewriter_save_settings', 'rss_ai_rewriter_save_settings');