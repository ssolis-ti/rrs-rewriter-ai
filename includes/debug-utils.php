<?php
/**
 * Debug Utilities
 *
 * Helper functions for debugging the plugin.
 *
 * @package RSS_AI_Rewriter
 * @author    SaiberAysen
 * @link      https://www.saiberaysen.cl
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clear all debug logs
 */
function rss_ai_rewriter_clear_debug_logs()
{
    update_option('rss_ai_rewriter_debug_log', array());
    rss_ai_rewriter_debug_log('Debug logs cleared', 'debug_clear');
    return true;
}

/**
 * Get debug logs with optional filtering
 *
 * @param string $context Optional context filter
 * @param int $limit Optional limit of entries to return
 * @return array Debug log entries
 */
function rss_ai_rewriter_get_debug_logs($context = '', $limit = 0)
{
    $logs = get_option('rss_ai_rewriter_debug_log', array());

    // Filter by context if provided
    if (!empty($context)) {
        $logs = array_filter($logs, function ($log) use ($context) {
            return isset($log['context']) && $log['context'] === $context;
        });
    }

    // Limit if provided
    if ($limit > 0) {
        $logs = array_slice($logs, -$limit);
    }

    return $logs;
}

/**
 * Export debug logs as text
 *
 * @return string Debug logs formatted as text
 */
function rss_ai_rewriter_export_debug_logs()
{
    $logs = get_option('rss_ai_rewriter_debug_log', array());
    $output = "RSS AI Rewriter Debug Log Export\n";
    $output .= "Generated: " . current_time('Y-m-d H:i:s') . "\n";
    $output .= str_repeat('=', 80) . "\n\n";

    foreach ($logs as $log) {
        $output .= sprintf(
            "[%s] [%s] %s\n",
            $log['time'] ?? 'Unknown',
            $log['context'] ?? 'general',
            $log['message'] ?? ''
        );
    }

    return $output;
}

/**
 * Get debug statistics
 *
 * @return array Statistics about debug logs
 */
function rss_ai_rewriter_get_debug_stats()
{
    $logs = get_option('rss_ai_rewriter_debug_log', array());
    $contexts = array();

    foreach ($logs as $log) {
        $context = $log['context'] ?? 'unknown';
        if (!isset($contexts[$context])) {
            $contexts[$context] = 0;
        }
        $contexts[$context]++;
    }

    arsort($contexts);

    return array(
        'total_entries' => count($logs),
        'by_context' => $contexts,
        'oldest_entry' => !empty($logs) ? $logs[0]['time'] : null,
        'newest_entry' => !empty($logs) ? end($logs)['time'] : null,
    );
}

/**
 * Factory reset - clears all runtime data but keeps settings
 */
function rss_ai_rewriter_factory_reset()
{
    // Runtime data to clear
    $options_to_clear = array(
        'rss_ai_rewriter_pending_items',
        'rss_ai_rewriter_logs',
        'rss_ai_rewriter_processed_guids',
        'rss_ai_rewriter_debug_log',
        'rss_ai_rewriter_recent_memory',
        'rss_ai_rewriter_grok_thread_id',
    );

    foreach ($options_to_clear as $option) {
        delete_option($option);
    }

    rss_ai_rewriter_debug_log('Factory reset completed', 'factory_reset');
    return true;
}

/**
 * Helper functions are kept here.
 * AJAX handlers have been moved to includes/ajax/handlers/handler-debug.php
 */
