<?php
/**
 * Admin Dashboard
 *
 * --------------------------------------------------------------------------
 * PROPRIETARY ADMIN INTERFACE
 * @authorSaiberAysen
 * --------------------------------------------------------------------------
 *
 * Renders settings form and processed news table with tabs.
 *
 * @package RSS_AI_Rewriter
 * @author    SaiberAysen
 * @link      https://www.saiberaysen.cl
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Renders the admin dashboard page.
 */
function rss_ai_rewriter_admin_page()
{
	if (!current_user_can('manage_options')) {
		wp_die(__('You do not have sufficient permissions to access this page.', 'rss-ai-rewriter'));
	}

	$tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'settings';

	// Preload data for debug
	$pending_items = get_option('rss_ai_rewriter_pending_items', array());
	$logs = get_option('rss_ai_rewriter_logs', array());
	$total_pending = count($pending_items);
	$total_logs = count($logs);

	// Check for invalid/stuck items
	$invalid_pending = 0;
	foreach ($pending_items as $item) {
		if (empty($item['item_id']) || empty($item['guid'])) {
			$invalid_pending++;
		}
	}

	$invalid_logs = 0;
	foreach ($logs as $log) {
		if (empty($log['log_id'])) {
			$invalid_logs++;
		}
	}

	// Display any admin notices
	if (isset($_GET['settings-updated']) && $_GET['settings-updated'] == 'true') {
		add_settings_error('rss_ai_rewriter', 'settings_updated', __('Settings saved successfully.', 'rss-ai-rewriter'), 'updated');
	}
	settings_errors('rss_ai_rewriter');

	echo '<div class="wrap">';
	echo '<h1>' . esc_html(__('RSS AI Rewriter', 'rss-ai-rewriter')) . ' <span style="font-size: 0.5em; color: #666;">v' . RSS_AI_REWRITER_VERSION . '</span>';

	// AUDIT PHASE 3: Emergency Stop Button
	$is_stopped = rss_ai_rewriter_is_emergency_stopped();
	$btn_text = $is_stopped ? 'RESUME SYSTEM' : 'EMERGENCY STOP';
	$btn_class = $is_stopped ? 'button button-large button-primary' : 'button button-large button-link-delete';
	$btn_style = $is_stopped ? 'background-color: #00a32a; border-color: #00a32a;' : 'background-color: #d63638; border-color: #d63638; color: white;';

	echo ' <button type="button" id="rss-ai-emergency-toggle" class="' . $btn_class . '" style="margin-left: 20px; ' . $btn_style . '">' . $btn_text . '</button>';

	if ($is_stopped) {
		echo ' <span style="color: #d63638; font-weight: bold; margin-left: 10px;">⛔ SYSTEM HALTED</span>';
	}

	echo '</h1>';



	// Tabs
	echo '<h2 class="nav-tab-wrapper">';
	$tabs = array(
		'settings' => __('Settings', 'rss-ai-rewriter'),
		'ai-config' => __('AI Configuration', 'rss-ai-rewriter'),
		'processed_news' => __('Processed News', 'rss-ai-rewriter'),
		'debug' => __('Debug Info', 'rss-ai-rewriter'),
	);
	foreach ($tabs as $key => $label) {
		$class = ($tab === $key) ? 'nav-tab nav-tab-active' : 'nav-tab';
		$url = add_query_arg('tab', $key, admin_url('admin.php?page=rss-ai-rewriter'));
		echo '<a href="' . esc_url($url) . '" class="' . esc_attr($class) . '">' . esc_html($label) . '</a>';
	}
	echo '</h2>';

	echo '<div id="rss-ai-rewriter-tabs">';

	// Load only the active tab to save resources (Logic Audit Fix)
	// ===========================================================
	switch ($tab) {
		case 'ai-config':
			include_once plugin_dir_path(__FILE__) . 'partials/tab-ai-config.php';
			break;
		case 'processed_news':
			include_once plugin_dir_path(__FILE__) . 'partials/tab-processed-news.php';
			break;
		case 'debug':
			include_once plugin_dir_path(__FILE__) . 'partials/tab-debug.php';
			break;
		case 'settings':
		default:
			include_once plugin_dir_path(__FILE__) . 'partials/tab-settings.php';
			break;
	}

	echo '</div>'; // Close rss-ai-rewriter-tabs
	echo '</div>'; // Close wrap
}