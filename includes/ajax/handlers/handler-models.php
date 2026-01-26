<?php
/**
 * AJAX Handler: Fetch Models
 *
 * Fetches available models from the selected AI provider.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Ajax
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_ajax_rss_ai_fetch_models', 'rss_ai_ajax_fetch_models');

function rss_ai_ajax_fetch_models()
{
    check_ajax_referer('rss_ai_rewriter_settings', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => __('Unauthorized', 'rss-ai-rewriter')));
    }

    $provider = isset($_POST['provider']) ? sanitize_text_field($_POST['provider']) : '';

    // Validate provider
    $valid_providers = array('openai', 'xai', 'google');
    if (!in_array($provider, $valid_providers)) {
        wp_send_json_error(array('message' => __('Invalid provider', 'rss-ai-rewriter')));
    }

    // Instantiate AI_Rewriter to get the configured client
    // Note: We need to reload keys from DB or POST? 
    // Ideally we use saved keys. If user just typed a key but didn't save, it won't work.
    // We should tell user to save keys first? Or pass keys in ajax?
    // Security-wise, passing keys in AJAX is risky if not over HTTPS, but admin context is secure.
    // Better to use saved keys.

    $ai_rewriter = new AI_Rewriter();
    // Use reflection or public getter if client is private? 
    // AI_Rewriter facade doesn't expose client publicly.
    // Workaround: Instantiate AI_Client directly with saved keys.

    $openai_key = trim(get_option('rss_ai_rewriter_openai_api_key', ''));
    $xai_key = trim(get_option('rss_ai_rewriter_xai_api_key', ''));
    $google_key = trim(get_option('rss_ai_rewriter_google_api_key', ''));

    $client = new AI_Client($openai_key, $xai_key, $google_key);

    $type = isset($_POST['type']) ? sanitize_text_field($_POST['type']) : 'text'; // 'text' or 'image'
    $models = $client->fetch_models($provider, $type);

    if (isset($models['error'])) {
        wp_send_json_error(array('message' => $models['error']));
    }

    wp_send_json_success(array(
        'models' => $models,
        'provider' => $provider
    ));
}
