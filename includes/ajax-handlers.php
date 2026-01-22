<?php
/**
 * AJAX Handlers
 *
 * Handles all AJAX requests from the admin dashboard.
 *
 * @package RSS_AI_Rewriter
 * @author    SaiberAysen
 * @link      https://www.saiberaysen.cl
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * AJAX Handlers Loader
 *
 * AJAX ROUTING: Do not remove file includes.
 * =========================================
 *
 * Includes specialized AJAX handlers from the ajax/ directory.
 */

include_once plugin_dir_path(__FILE__) . 'ajax/settings.php';
include_once plugin_dir_path(__FILE__) . 'ajax/news-actions.php';
include_once plugin_dir_path(__FILE__) . 'ajax/logs.php';
include_once plugin_dir_path(__FILE__) . 'ajax/memory.php';
