<?php
/**
 * Uninstall RSS AI Rewriter
 *
 * This file runs when the plugin is uninstalled (deleted) from WordPress.
 * It removes all plugin data from the database.
 *
 * @package RSS_AI_Rewriter
 */

// If uninstall not called from WordPress, exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// List of all options used by this plugin
$options_to_delete = array(
    // Core settings
    'rss_ai_rewriter_enabled',
    'rss_ai_rewriter_feeds',
    'rss_ai_rewriter_category',
    'rss_ai_rewriter_post_status',
    'rss_ai_rewriter_cron_interval',
    'rss_ai_rewriter_featured_image',
    'rss_ai_rewriter_enable_memory',
    'rss_ai_rewriter_memory_depth',

    // API Keys
    'rss_ai_rewriter_openai_api_key',
    'rss_ai_rewriter_xai_api_key',
    'rss_ai_rewriter_dalle_api_key',
    'rss_ai_rewriter_pexels_api_key',

    // AI Model Settings
    'rss_ai_rewriter_model',
    'rss_ai_rewriter_prioritization_model',

    // Prompts
    'rss_ai_rewriter_rewrite_title_prompt',
    'rss_ai_rewriter_rewrite_content_prompt',
    'rss_ai_rewriter_generate_meta_prompt',
    'rss_ai_rewriter_extract_tags_prompt',
    'rss_ai_rewriter_dalle_prompt',
    'rss_ai_rewriter_prioritization_prompt',

    // Runtime Data
    'rss_ai_rewriter_pending_items',
    'rss_ai_rewriter_logs',
    'rss_ai_rewriter_processed_guids',
    'rss_ai_rewriter_debug_log',
    'rss_ai_rewriter_recent_memory',
    'rss_ai_rewriter_grok_thread_id',
);

// Delete all options
foreach ($options_to_delete as $option) {
    delete_option($option);
}

// Clear scheduled cron events
$timestamp = wp_next_scheduled('rss_ai_cron');
if ($timestamp) {
    wp_unschedule_event($timestamp, 'rss_ai_cron');
}

// Optional: Delete cache directory
$cache_dir = WP_CONTENT_DIR . '/cache/rss-ai-rewriter';
if (is_dir($cache_dir)) {
    // Recursively delete directory
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cache_dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        if ($file->isDir()) {
            rmdir($file->getRealPath());
        } else {
            unlink($file->getRealPath());
        }
    }
    rmdir($cache_dir);
}
