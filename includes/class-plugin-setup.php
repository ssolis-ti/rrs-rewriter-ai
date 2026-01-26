<?php
/**
 * Plugin Setup Class
 *
 * Handles activation, deactivation, and registration of various hooks.
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin_Setup Class
 *
 * This class is the "brains" behind the plugin initialization. It handles 
 * primary WordPress hooks for activation, deactivation, and registration 
 * of admin components.
 * 
 * DESIGN PATTERN: Singleton-like static entry point.
 * 
 * CORE BOOTSTRAP: Do not modify hook registration sequence.
 * ========================================================
 * 
 * @package RSS_AI_Rewriter
 */
class Plugin_Setup
{
    /**
     * Bootstraps the plugin functionality.
     * 
     * Registers all standard WordPress hooks:
     * - Activation: Sets up default DB options and cache folders.
     * - Deactivation: Cleans up CRON schedules.
     * - Admin Menu: Creates the dashboard entry.
     * - Assets: Loads CSS/JS only on the plugin's page.
     */
    public static function init()
    {
        // Activation and Deactivation hooks
        register_activation_hook(RSS_AI_REWRITER_PLUGIN_DIR . 'rss-ai-rewriter.php', array(__CLASS__, 'activate'));
        register_deactivation_hook(RSS_AI_REWRITER_PLUGIN_DIR . 'rss-ai-rewriter.php', array(__CLASS__, 'deactivate'));

        // Admin Menu
        add_action('admin_menu', array(__CLASS__, 'add_admin_menu'));

        // Admin Assets
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_admin_assets'));

        // Cron registration
        add_action('rss_ai_cron', 'rss_ai_rewriter_cron_callback');

        // Auto-Publisher Cron - use wrapper function since method is not static
        add_action('rss_ai_daily_publish_event', 'rss_ai_rewriter_run_daily_cycle');
    }

    /**
     * Plugin Activation logic
     * 
     * Ensures directories exist, default options are set, and 
     * environment requirements are met.
     */
    public static function activate()
    {
        // 1. Environment Check
        if (!function_exists('curl_init') || !function_exists('json_decode')) {
            // We don't die here to avoid blocking admin, but we log a critical error
            rss_ai_rewriter_debug_log('CRITICAL: Required PHP extensions (CURL/JSON) missing.', 'activation_error');
        }

        // 2. Create cache directory for SimplePie
        $cache_dir = WP_CONTENT_DIR . '/cache/rss-ai-rewriter';
        if (!file_exists($cache_dir)) {
            wp_mkdir_p($cache_dir);
            // Create index.php for security
            file_put_contents($cache_dir . '/index.php', '<?php // Silence is golden');
        }

        // 3. Set default options (Add only if not exists)
        $defaults = array(
            'rss_ai_rewriter_feeds' => '',
            'rss_ai_rewriter_openai_api_key' => '',
            'rss_ai_rewriter_xai_api_key' => '',
            'rss_ai_rewriter_google_api_key' => '',
            'rss_ai_rewriter_provider' => 'openai',
            'rss_ai_rewriter_dalle_api_key' => '',
            'rss_ai_rewriter_pexels_api_key' => '',
            'rss_ai_rewriter_cron_interval' => 'hourly',
            'rss_ai_rewriter_post_status' => 'draft',
            'rss_ai_rewriter_category' => 1,
            'rss_ai_rewriter_featured_image' => 0,
            'rss_ai_rewriter_enabled' => 0,
            'rss_ai_rewriter_processed_guids' => array(),
            'rss_ai_rewriter_pending_items' => array(),
            'rss_ai_rewriter_logs' => array(),
            'rss_ai_rewriter_debug_log' => array(),
            'rss_ai_rewriter_prioritization_model' => 'gpt-4o-mini',
            'rss_ai_rewriter_model' => 'gpt-4o-mini',
            'rss_ai_rewriter_enable_memory' => 0,
        );

        foreach ($defaults as $option => $value) {
            add_option($option, $value);
        }

        // 4. Prompts (Default values for initial install)
        $default_content_prompt = 'Write a complete, detailed, and SEO-optimized news article based on the following information. Expand on the topic while remaining factual, improve the structure with headings if necessary, and ensure a professional journalistic tone. Content: {content}';

        add_option('rss_ai_rewriter_rewrite_title_prompt', 'Rewrite the following title to be SEO-optimized and clickbait-y: "{title}"');
        add_option('rss_ai_rewriter_rewrite_content_prompt', $default_content_prompt);
        add_option('rss_ai_rewriter_generate_meta_prompt', 'Generate an SEO meta title and description for the following content: "{content}"');
        add_option('rss_ai_rewriter_extract_tags_prompt', 'Extract 5-10 relevant tags from the following content: "{content}"');
        add_option('rss_ai_rewriter_dalle_prompt', 'Generate an image for: {title}');
        add_option('rss_ai_rewriter_prioritization_prompt', "Analiza la siguiente lista de noticias y califica cada una del 1 al 10 según su relevancia periodística, interés general e impacto. Responde ÚNICAMENTE en formato JSON con la siguiente estructura: [{\"id\": \"ID\", \"score\": 8, \"reason\": \"Breve motivo\"}]. \n\nNiveles sugeridos:\n- 9-10: Urgente 🚨\n- 7-8: Importante ⭐\n- 4-6: Chill 😎\n- 1-3: Sin importancia 🗑️\n\nNoticias:\n{items}");

        // 5. Success Log
        rss_ai_rewriter_debug_log('Plugin activated successfully. Environment: PHP ' . PHP_VERSION, 'activation');
    }

    /**
     * Plugin Deactivation logic
     */
    public static function deactivate()
    {
        $timestamp = wp_next_scheduled('rss_ai_cron');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'rss_ai_cron');
        }
        rss_ai_rewriter_debug_log('Plugin deactivated via Plugin_Setup', 'deactivation');
    }

    /**
     * Add admin menu
     */
    public static function add_admin_menu()
    {
        add_menu_page(
            __('RSS AI Rewriter', 'rss-ai-rewriter'),
            __('RSS AI Rewriter', 'rss-ai-rewriter'),
            'manage_options',
            'rss-ai-rewriter',
            'rss_ai_rewriter_admin_page',
            'dashicons-rss',
            30
        );
    }

    /**
     * Enqueue admin assets
     */
    public static function enqueue_admin_assets($hook)
    {
        if ($hook !== 'toplevel_page_rss-ai-rewriter') {
            return;
        }

        wp_enqueue_style('rss-ai-rewriter-admin', RSS_AI_REWRITER_PLUGIN_URL . 'assets/css/admin.css', array(), RSS_AI_REWRITER_VERSION);

        // 1. Core (Defines Global 'RSS_AI_Admin')
        wp_enqueue_script('rss-ai-rewriter-core', RSS_AI_REWRITER_PLUGIN_URL . 'assets/js/admin-core.js', array('jquery'), RSS_AI_REWRITER_VERSION, true);

        // Localize CORE script
        wp_localize_script('rss-ai-rewriter-core', 'rssAiRewriterAjax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('rss_ai_rewriter_ajax'),
        ));

        // 2. Modules (Depend on Core)
        $modules = array('feeds', 'pending', 'logs', 'settings');
        foreach ($modules as $mod) {
            wp_enqueue_script(
                'rss-ai-rewriter-' . $mod,
                RSS_AI_REWRITER_PLUGIN_URL . 'assets/js/admin-' . $mod . '.js',
                array('jquery', 'rss-ai-rewriter-core'),
                RSS_AI_REWRITER_VERSION,
                true
            );
        }
    }
}
