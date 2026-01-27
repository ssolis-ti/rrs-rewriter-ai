<?php
/**
 * AJAX: News Actions - Loader
 *
 * This file loads all individual AJAX handlers for news item management.
 * Each handler is in its own file for better organization and maintainability.
 *
 * LOADED HANDLERS:
 * - handler-process.php    → Process pending items into posts
 * - handler-delete.php     → Delete selected pending items
 * - handler-clear.php      → Clear all pending items
 * - handler-reprocess.php  → Reprocess existing posts
 * - handler-variant.php    → Generate post variants
 * - handler-prioritize.php → AI-driven prioritization
 *
 * KEY FLOWS:
 * 1. Process: Pending Item -> AI Rewriter -> Post Publisher -> WP Post -> Success Log.
 * 2. Prioritize: Pending List -> AI Analysis -> AI Score/Reasoning -> Re-sorted List.
 * 3. Reprocess/Variant: Existing Post -> New AI Call -> Updated Post or New Variant.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Ajax
 * @since      1.0.0
 * @updated    1.2.0 - Split into individual handler files
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

// ============================================================================
// LOAD INDIVIDUAL HANDLERS
// ============================================================================

require_once __DIR__ . '/handlers/handler-process.php';
require_once __DIR__ . '/handlers/handler-delete.php';
require_once __DIR__ . '/handlers/handler-clear.php';
require_once __DIR__ . '/handlers/handler-reprocess.php';
require_once __DIR__ . '/handlers/handler-variant.php';
require_once __DIR__ . '/handlers/handler-prioritize.php';
require_once __DIR__ . '/handlers/handler-control.php';
require_once __DIR__ . '/handlers/handler-models.php';
require_once __DIR__ . '/handlers/handler-debug.php';