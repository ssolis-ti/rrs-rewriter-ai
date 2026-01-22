<?php
/**
 * Partial: Debug Information Tab
 * 
 * CONTEXT: Loaded inside admin-dashboard.php.
 * PURPOSE: Internal system health check (Cache, API connections, Cron status).
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
    exit;
}

$debug_style = ($tab === 'debug') ? 'display:block;' : 'display:none;';
$pending_items = get_option('rss_ai_rewriter_pending_items', array());
$logs = get_option('rss_ai_rewriter_logs', array());
$total_pending = count($pending_items);
$total_logs = count($logs);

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
?>
<div class="rss-ai-tab-content" data-tab="debug" style="<?php echo esc_attr($debug_style); ?>">
    <div class="rss-ai-debug">
        <h4>
            <?php esc_html_e('Debug Information', 'rss-ai-rewriter'); ?>
        </h4>

        <?php
        $cache_dir = WP_CONTENT_DIR . '/cache/rss-ai-rewriter';
        $cache_exists = file_exists($cache_dir) && is_dir($cache_dir) && is_writable($cache_dir);
        ?>
        <p><strong>Cache Directory:</strong>
            <?php echo esc_html($cache_dir); ?>
            <?php echo ($cache_exists ? '<span style="color:green;">✓ Exists & Writable</span>' : '<span style="color:red;">✗ Missing/Issue</span>'); ?>
        </p>

        <?php
        $feeds = get_option('rss_ai_rewriter_feeds', '');
        $feed_count = $feeds ? count(array_filter(array_map('trim', explode(',', $feeds)))) : 0;
        ?>
        <p><strong>Configured Feeds:</strong>
            <?php echo esc_html($feed_count); ?>
            <?php echo (empty($feeds) ? ' <span style="color:orange;">None</span>' : ''); ?>
        </p>

        <?php $openai_key = get_option('rss_ai_rewriter_openai_api_key', ''); ?>
        <p><strong>OpenAI Key:</strong>
            <?php echo (empty($openai_key) ? '<span style="color:red;">Not set</span>' : '<span style="color:green;">Set</span>'); ?>
        </p>

        <?php $xai_key = get_option('rss_ai_rewriter_xai_api_key', ''); ?>
        <p><strong>xAI/Grok Key:</strong>
            <?php echo (empty($xai_key) ? '<span style="color:red;">Not set</span>' : '<span style="color:green;">Set (' . substr($xai_key, 0, 4) . '...)</span>'); ?>
        </p>

        <?php $pexels_key = get_option('rss_ai_rewriter_pexels_api_key', ''); ?>
        <p><strong>Pexels Key:</strong>
            <?php echo (empty($pexels_key) ? '<span style="color:orange;">Not set</span>' : '<span style="color:green;">Set (' . substr($pexels_key, 0, 4) . '...)</span>'); ?>
        </p>

        <?php $next_cron = wp_next_scheduled('rss_ai_cron'); ?>
        <p><strong>RSS Feed Cron:</strong>
            <?php if ($next_cron): ?>
                <span style="color:green;">✓ Scheduled</span> - Next run: <?php echo date('Y-m-d H:i:s', $next_cron); ?>
                <small style="color:#666;">(in <?php echo human_time_diff($next_cron, time()); ?>)</small>
            <?php else: ?>
                <span style="color:orange;">⚠ Not scheduled</span>
                <small style="color:#666;">- Save settings to activate</small>
            <?php endif; ?>
        </p>

        <?php
        $daily_enabled = get_option('rss_ai_rewriter_daily_auto', 0);
        $daily_time = get_option('rss_ai_rewriter_daily_time', '09:00');
        $next_daily = wp_next_scheduled('rss_ai_daily_publish_event');
        ?>
        <p><strong>Daily Auto-Publisher:</strong>
            <?php if ($daily_enabled): ?>
                <span style="color:green;">✓ Enabled</span> (configured for <?php echo esc_html($daily_time); ?>)
                <?php if ($next_daily): ?>
                    <br><small style="margin-left:20px;">Next run: <?php echo date('Y-m-d H:i:s', $next_daily); ?>
                        (in <?php echo human_time_diff($next_daily, time()); ?>)</small>
                <?php else: ?>
                    <br><small style="margin-left:20px; color:orange;">⚠ Not scheduled - Save settings to activate</small>
                <?php endif; ?>
            <?php else: ?>
                <span style="color:#999;">○ Disabled</span>
                <small style="color:#666;">- Enable in settings to activate</small>
            <?php endif; ?>
        </p>

        <p><strong>Pending Items:</strong> <span <?php echo ($total_pending ? 'style="color:blue;"' : 'style="color:green;"'); ?>>
                <?php echo esc_html($total_pending); ?>
            </span></p>
        <p><strong>Invalid Pending:</strong> <span <?php echo ($invalid_pending ? 'style="color:red;"' : 'style="color:green;"'); ?>>
                <?php echo esc_html($invalid_pending); ?>
            </span>
            <?php echo ($invalid_pending ? '<strong>(Check data integrity)</strong>' : ''); ?>
        </p>

        <?php
        $processed_guids = get_option('rss_ai_rewriter_processed_guids', array());
        $guid_count = count($processed_guids);
        ?>
        <p><strong>Processed History (GUIDs):</strong>
            <span style="color:blue;"><?php echo esc_html($guid_count); ?></span> entries
            <button type="button" id="rss-ai-reset-guids" class="button button-small button-secondary"
                style="margin-left: 10px;"
                title="<?php esc_attr_e('Clearing this allows re-importing news that were already processed.', 'rss-ai-rewriter'); ?>">
                <?php esc_html_e('Reset News History', 'rss-ai-rewriter'); ?>
            </button>
        </p>

        <p><strong>Processed Logs:</strong> <span <?php echo ($total_logs ? 'style="color:blue;"' : 'style="color:green;"'); ?>>
                <?php echo esc_html($total_logs); ?>
            </span></p>
        <p><strong>Invalid Logs:</strong> <span <?php echo ($invalid_logs ? 'style="color:red;"' : 'style="color:green;"'); ?>>
                <?php echo esc_html($invalid_logs); ?>
            </span>
            <?php if ($invalid_logs): ?><strong>(Stuck items?)</strong> <button type="button"
                    class="button button-small button-link-delete rss-ai-clear-stuck-btn">
                    <?php esc_html_e('Clear Stuck Logs', 'rss-ai-rewriter'); ?>
                </button>
            <?php endif; ?>
        </p>

        <hr style="margin: 20px 0;">
        <h5 style="color: #d63638;">⚠️ Danger Zone</h5>
        <p>
            <button type="button" id="rss-ai-factory-reset" class="button button-link-delete"
                style="color: #d63638; border-color: #d63638;">
                <?php esc_html_e('🗑️ Factory Reset (Clear ALL Data)', 'rss-ai-rewriter'); ?>
            </button>
            <br><small style="color: #666;">This clears: pending items, logs, processed GUIDs, debug logs, AI memory.
                Does NOT clear API keys or prompts.</small>
        </p>
        <?php
        $debug_logs = get_option('rss_ai_rewriter_debug_log', array());
        $total_logs = count($debug_logs);

        // Calculate context statistics
        $context_stats = array();
        foreach ($debug_logs as $log) {
            $ctx = $log['context'] ?? 'general';
            $context_stats[$ctx] = ($context_stats[$ctx] ?? 0) + 1;
        }
        arsort($context_stats);
        ?>
        <h5 style="margin-top: 20px;">
            📊 Debug Log (<?php echo $total_logs; ?> entries)
            <button type="button" id="rss-ai-clear-debug-log" class="button button-small button-secondary"
                style="margin-left: 10px;">
                <?php esc_html_e('🗑️ Clear Debug Log', 'rss-ai-rewriter'); ?>
            </button>
            <button type="button" id="rss-ai-export-debug-log" class="button button-small" style="margin-left: 5px;">
                <?php esc_html_e('📄 Export to .txt', 'rss-ai-rewriter'); ?>
            </button>
        </h5>

        <?php if (!empty($context_stats)): ?>
            <div style="margin-bottom: 10px; padding: 8px; background: #fff; border: 1px solid #ddd; border-radius: 4px;">
                <strong>📈 Log Statistics:</strong>
                <?php foreach (array_slice($context_stats, 0, 8) as $ctx => $count):
                    $badge_color = '#666';
                    if (strpos($ctx, 'error') !== false)
                        $badge_color = '#d63638';
                    elseif (strpos($ctx, 'success') !== false)
                        $badge_color = '#00a32a';
                    elseif (strpos($ctx, 'ai') !== false)
                        $badge_color = '#0073aa';
                    ?>
                    <span
                        style="display: inline-block; margin: 2px 4px; padding: 2px 8px; background: <?php echo $badge_color; ?>; color: #fff; border-radius: 10px; font-size: 11px;">
                        <?php echo esc_html($ctx); ?>: <?php echo $count; ?>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($debug_logs)): ?>
            <div id="debug-log-container"
                style="max-height: 600px; overflow-y: auto; border: 1px solid #ccc; padding: 10px; background: #1e1e1e; font-family: 'Consolas', 'Monaco', monospace; font-size: 11px; border-radius: 4px;">
                <?php
                // Show last 100 entries in reverse order (newest first)
                $display_logs = array_slice($debug_logs, -100);
                $display_logs = array_reverse($display_logs);
                foreach ($display_logs as $log):
                    $context = $log['context'] ?? 'general';
                    $color = '#aaa';
                    $bg = 'transparent';

                    // Color coding by context
                    if (strpos($context, 'error') !== false) {
                        $color = '#ff6b6b';
                        $bg = 'rgba(255,0,0,0.1)';
                    } elseif (strpos($context, 'success') !== false) {
                        $color = '#51cf66';
                    } elseif (strpos($context, 'warning') !== false) {
                        $color = '#ffd43b';
                    } elseif (strpos($context, 'ai_prompt') !== false) {
                        $color = '#74c0fc';
                    } elseif (strpos($context, 'ai_response') !== false) {
                        $color = '#63e6be';
                    } elseif (strpos($context, 'ai_memory') !== false) {
                        $color = '#da77f2';
                    } elseif (strpos($context, 'ai_config') !== false) {
                        $color = '#ffa94d';
                    } elseif (strpos($context, 'ai') !== false) {
                        $color = '#339af0';
                    } elseif (strpos($context, 'post_publisher') !== false) {
                        $color = '#69db7c';
                    } elseif (strpos($context, 'bulk_process') !== false) {
                        $color = '#e599f7';
                    } elseif (strpos($context, 'ajax') !== false) {
                        $color = '#b197fc';
                    } elseif (strpos($context, 'cron') !== false) {
                        $color = '#ffc078';
                    }
                    ?>
                    <div
                        style="margin-bottom: 3px; padding: 3px 5px; background: <?php echo $bg; ?>; border-radius: 2px; line-height: 1.4;">
                        <span style="color: #888; font-size: 10px;"><?php echo esc_html($log['time'] ?? ''); ?></span>
                        <span
                            style="color: <?php echo esc_attr($color); ?>; font-weight: bold; padding: 0 3px; background: rgba(255,255,255,0.1); border-radius: 2px;">[<?php echo esc_html($context); ?>]</span>
                        <span style="color: #ddd; word-break: break-word;"><?php echo esc_html($log['message'] ?? ''); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p style="margin-top: 5px; color: #666; font-size: 11px;">
                ℹ️ Showing last 100 of <?php echo $total_logs; ?> entries (newest first). Colors:
                <span style="color: #ff6b6b;">●</span> errors
                <span style="color: #51cf66;">●</span> success
                <span style="color: #339af0;">●</span> AI calls
                <span style="color: #da77f2;">●</span> memory
                <span style="color: #69db7c;">●</span> publisher
                <span style="color: #e599f7;">●</span> bulk
            </p>
        <?php else: ?>
            <div
                style="padding: 20px; text-align: center; background: #f9f9f9; border: 1px dashed #ccc; border-radius: 4px;">
                <p style="color: #666; margin: 0;">📭 No debug logs yet.</p>
                <p style="color: #888; margin: 5px 0 0 0; font-size: 12px;">Process a news item to see debug output here.
                </p>
            </div>
        <?php endif; ?>
    </div>
</div>