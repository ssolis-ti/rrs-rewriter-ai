<?php
/**
 * RSS AI Rewriter - Main Plugin File
 *
 * Automatically fetch RSS feeds, rewrite content using AI (Grok/OpenAI),
 * generate SEO metadata and images, and publish optimized posts.
 *
 * @package    RSS_AI_Rewriter
 * @version    1.2.0
 * @author     SaiberAysen
 * @link       https://www.saiberaysen.cl/rss-ai-rewriter
 * @license    Proprietary - All Rights Reserved
 * @copyright  2024-2026 SaiberAysen
 *
 * @wordpress-plugin
 * Plugin Name: RSS AI Rewriter
 * Plugin URI:  https://www.saiberaysen.cl/rss-ai-rewriter
 * Description: Automatically fetch RSS feeds, rewrite content using AI, and publish SEO-optimized posts.
 * Version:     1.4.2
 * Author:      SaiberAysen
 * Author URI:  https://www.saiberaysen.cl
 * License:     Proprietary - All Rights Reserved
 * License URI: https://www.saiberaysen.cl/terms
 * Text Domain: rss-ai-rewriter
 */

// ============================================================================
// SECURITY: Prevent direct file access
// ============================================================================
if (!defined('ABSPATH')) {
	exit;
}

// Define plugin constants
define('RSS_AI_REWRITER_VERSION', '1.4.2');
define('RSS_AI_REWRITER_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('RSS_AI_REWRITER_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include helper functions
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/functions.php';
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/debug-utils.php'; // Moved up for safety

// Include core classes
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/class-plugin-setup.php';
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/class-settings-manager.php';
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/class-rss-manager.php';
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/class-ai-memory.php';

// Services (Beta 1.0 Architecture)
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/services/class-ai-client.php';
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/services/class-ai-image-service.php';

require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/class-ai-rewriter.php';
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/class-post-publisher.php';

// Include handlers
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/cron-handler.php';
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'includes/ajax-handlers.php';
// debug-utils.php already included above

// ADMIN: Do not modify load order structure
// =========================================

// Include admin files
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'admin/admin-dashboard.php';
require_once RSS_AI_REWRITER_PLUGIN_DIR . 'admin/settings-handler.php';

// Initialize Plugin
Plugin_Setup::init();