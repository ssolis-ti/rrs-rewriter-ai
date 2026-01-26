<?php
/**
 * Partial: Processed News Tab
 * 
 * CONTEXT: Loaded inside admin-dashboard.php.
 * PURPOSE: Main workflow table. Integrates "Pending Items" (to-be-rewritten) 
 * and "Processed Logs" (already published).
 */

if (!defined('ABSPATH')) {
    exit;
}

$pending_items = get_option('rss_ai_rewriter_pending_items', array());
$logs = get_option('rss_ai_rewriter_logs', array());
$total_pending = count($pending_items);
$total_logs = count($logs);

$processed_news_style = ($tab === 'processed_news') ? 'display:block;' : 'display:none;';
?>
<div class="rss-ai-tab-content" data-tab="processed_news" style="<?php echo esc_attr($processed_news_style); ?>">

    <?php
    // Pending Items section
    $per_page_pending = 25;
    $pending_paged = isset($_GET['pending_paged']) ? max(1, intval($_GET['pending_paged'])) : 1;
    $offset_pending = ($pending_paged - 1) * $per_page_pending;

    // Sort pending items: prioritized first (9-10), then others
    usort($pending_items, function ($a, $b) {
        $score_a = isset($a['ai_score']) ? intval($a['ai_score']) : 0;
        $score_b = isset($b['ai_score']) ? intval($b['ai_score']) : 0;
        if ($score_a === $score_b) {
            return ($b['fetch_date'] ?? '') <=> ($a['fetch_date'] ?? '');
        }
        return $score_b <=> $score_a;
    });

    $paginated_pending = array_slice($pending_items, $offset_pending, $per_page_pending);
    ?>

    <h3><?php esc_html_e('Pending Items', 'rss-ai-rewriter'); ?> <span id="stats-pending-count"
            class="rss-ai-badge"><?php echo esc_html($total_pending); ?></span></h3>

    <div class="rss-ai-bulk-actions" style="<?php echo ($total_pending > 0 ? '' : 'display:none;'); ?>">
        <button type="button" id="rss-ai-analyze-priority"
            class="button button-primary"><?php esc_html_e('Analyze Importance (AI)', 'rss-ai-rewriter'); ?></button>
        <button type="button" id="bulk-process-pending" class="button button-primary rss-ai-action-btn"
            disabled><?php esc_html_e('Process Selected', 'rss-ai-rewriter'); ?></button>
        <button type="button" id="bulk-delete-pending" class="button button-secondary rss-ai-action-btn"
            disabled><?php esc_html_e('Delete Selected', 'rss-ai-rewriter'); ?></button>
        <button type="button" id="clear-all-pending"
            class="button button-link-delete"><?php esc_html_e('Clear All Pending', 'rss-ai-rewriter'); ?></button>
    </div>

    <table class="wp-list-table widefat fixed striped rss-ai-table prioritization-table"
        style="<?php echo ($total_pending > 0 ? '' : 'display:none;'); ?>">
        <thead>
            <tr>
                <th class="manage-column column-cb check-column"><input type="checkbox" id="select-all-pending-table">
                </th>
                <th><?php esc_html_e('Title', 'rss-ai-rewriter'); ?></th>
                <th><?php esc_html_e('Priority', 'rss-ai-rewriter'); ?></th>
                <th><?php esc_html_e('Original URL', 'rss-ai-rewriter'); ?></th>
                <th><?php esc_html_e('Actions', 'rss-ai-rewriter'); ?></th>
            </tr>
        </thead>
        <tbody id="pending-items-list">
            <?php if ($total_pending > 0): ?>
                <?php foreach ($paginated_pending as $item):
                    $item_id = $item['item_id'] ?? '';
                    $score = intval($item['ai_score'] ?? 0);
                    $reason = $item['ai_reason'] ?? '';

                    $priority_label = '-';
                    $priority_emoji = '';
                    $score_class = '';

                    if ($score > 0) {
                        // AUDIT PHASE 3: Use AI Category if available for better visibility
                        $ai_cat = isset($item['ai_category']) ? strtoupper($item['ai_category']) : '';

                        if ($ai_cat === 'URGENT' || $score >= 9) {
                            $priority_label = __('URGENTE', 'rss-ai-rewriter');
                            $priority_emoji = '🚨';
                            $score_class = 'score-urgent';
                        } elseif ($ai_cat === 'IMPORTANT' || $score >= 7) {
                            $priority_label = __('IMPORTANTE', 'rss-ai-rewriter');
                            $priority_emoji = '⭐';
                            $score_class = 'score-high';
                        } elseif ($score >= 4) {
                            $priority_label = __('Normal', 'rss-ai-rewriter');
                            $priority_emoji = '📝';
                            $score_class = 'score-medium';
                        } else {
                            $priority_label = __('Baja', 'rss-ai-rewriter');
                            $priority_emoji = '📉';
                            $score_class = 'score-low';
                        }
                    }
                    ?>
                    <tr data-item-id="<?php echo esc_attr($item_id); ?>" class="<?php echo esc_attr($score_class); ?>">
                        <td class="check-column"><input type="checkbox" class="pending-select"
                                data-item-id="<?php echo esc_attr($item_id); ?>"></td>
                        <td class="ai-reason-container">
                            <strong><?php echo esc_html($item['title'] ?? ''); ?></strong>
                            <?php if ($reason): ?>
                                <br><small class="ai-reason" style="color:#666;"><?php echo esc_html($reason); ?></small>
                            <?php else: ?>
                                <div class="ai-reason"></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="ai-score-badge <?php echo $score_class; ?>">
                                <?php echo ($score > 0 ? $score : '-'); ?>
                            </div>
                            <span class="rss-ai-score-label" style="display:block; margin-top:2px;">
                                <?php echo $priority_emoji . ' ' . $priority_label; ?>
                            </span>
                        </td>
                        <td><a href="<?php echo esc_url($item['link'] ?? ''); ?>" target="_blank" rel="noopener"
                                class="rss-ai-link"><?php echo esc_html($item['link'] ?? ''); ?></a></td>
                        <td>
                            <a href="#" class="rss-ai-process-pending button button-small button-primary"
                                data-item-id="<?php echo esc_attr($item_id); ?>"><?php esc_html_e('Process', 'rss-ai-rewriter'); ?></a>
                            <a href="#" class="rss-ai-delete-pending button button-small rss-ai-delete-btn"
                                data-item-id="<?php echo esc_attr($item_id); ?>"><?php esc_html_e('Discard', 'rss-ai-rewriter'); ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" class="rss-ai-empty-state">
                        <p><?php esc_html_e('No pending items. ', 'rss-ai-rewriter'); ?><strong><?php esc_html_e('Try:', 'rss-ai-rewriter'); ?></strong><br>1.
                            <?php esc_html_e('Add RSS feeds in Settings tab', 'rss-ai-rewriter'); ?><br>2.
                            <?php esc_html_e('Click "Run Manual Import"', 'rss-ai-rewriter'); ?><br>3.
                            <?php esc_html_e('Check Debug section above for issues', 'rss-ai-rewriter'); ?>
                        </p>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="tablenav" style="<?php echo ($total_pending > 0 ? '' : 'display:none;'); ?>">
        <?php
        $pending_pagination_args = array(
            'base' => add_query_arg('pending_paged', '%#%', admin_url('admin.php?page=rss-ai-rewriter&tab=processed_news')),
            'format' => '',
            'total' => ceil($total_pending / $per_page_pending),
            'current' => $pending_paged,
            'add_args' => array('tab' => 'processed_news'),
        );
        ?>
        <div class="tablenav-pages"><?php echo paginate_links($pending_pagination_args); ?></div>
    </div>

    <hr>

    <?php
    // Processed News table
    // Processed News table
    $per_page_logs = 50;
    $log_paged = isset($_GET['log_paged']) ? max(1, intval($_GET['log_paged'])) : 1;
    $offset_logs = ($log_paged - 1) * $per_page_logs;

    // Filter ghost logs FIRST, before pagination logic
    $valid_logs = array_filter($logs, function ($log) {
        // Must be an array and have at least a title or ID to be valid
        if (!is_array($log))
            return false;
        return !empty($log['log_id']) || !empty($log['title']) || !empty($log['link']);
    });

    $total_logs = count($valid_logs); // Recalculate based on valid items
    $reversed_logs = array_reverse($valid_logs);
    $paginated_logs = array_slice($reversed_logs, $offset_logs, $per_page_logs);
    ?>

    <h3><?php esc_html_e('Processed News', 'rss-ai-rewriter'); ?> <span id="stats-processed-count"
            class="rss-ai-badge"><?php echo esc_html($total_logs); ?></span>
        <button type="button" id="rss-ai-clear-stuck-logs" class="button button-small button-secondary"
            style="margin-left: 10px;"><?php esc_html_e('Clear Stuck Logs', 'rss-ai-rewriter'); ?></button>
        <button type="button" id="rss-ai-purge-all-logs" class="button button-small button-link-delete"
            style="margin-left: 10px; color: #a00;"><?php esc_html_e('Purge All Logs', 'rss-ai-rewriter'); ?></button>
    </h3>

    <div class="rss-ai-bulk-actions logs-bulk-actions">
        <button type="button" id="bulk-delete-logs" class="button button-secondary rss-ai-action-btn"
            disabled><?php esc_html_e('Delete Selected Logs', 'rss-ai-rewriter'); ?></button>
    </div>

    <table class="wp-list-table widefat fixed striped rss-ai-table">
        <thead>
            <tr>
                <th class="manage-column column-cb check-column"><input type="checkbox" id="select-all-logs-table"></th>
                <th><?php esc_html_e('Title', 'rss-ai-rewriter'); ?></th>
                <th><?php esc_html_e('Priority', 'rss-ai-rewriter'); ?></th> <!-- Added Priority Column -->
                <th><?php esc_html_e('Original URL', 'rss-ai-rewriter'); ?></th>
                <th><?php esc_html_e('Post Status', 'rss-ai-rewriter'); ?></th>
                <th><?php esc_html_e('Date', 'rss-ai-rewriter'); ?></th>
                <th><?php esc_html_e('Actions', 'rss-ai-rewriter'); ?></th>
            </tr>
        </thead>
        <tbody id="processed-logs-list">
            <?php if (empty($paginated_logs)): ?>
                <tr>
                    <td colspan="7" class="rss-ai-empty-state">
                        <?php esc_html_e('No processed news yet. Process pending items to see results here.', 'rss-ai-rewriter'); ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($paginated_logs as $log):
                    // Strict validation to prevent "ghost" logs
                    if (empty($log) || (empty($log['title']) && empty($log['link']))) {
                        continue;
                    }
                    $log_id = $log['log_id'] ?? '';
                    $post_id = intval($log['post_id'] ?? 0);
                    $status_class = isset($log['status']) ? esc_attr('status-' . $log['status']) : 'status-error';

                    // Priority Logic
                    $score = intval($log['score'] ?? 0);
                    $category = strtoupper($log['category'] ?? '');
                    $priority_emoji = '';
                    $priority_class = 'score-low';

                    if ($category === 'URGENT' || $score >= 9) {
                        $priority_emoji = '🚨';
                        $priority_class = 'score-urgent';
                    } elseif ($category === 'IMPORTANT' || $score >= 7) {
                        $priority_emoji = '⭐';
                        $priority_class = 'score-high';
                    } elseif ($score >= 4 || $category === 'NORMAL') {
                        $priority_emoji = '📝';
                        $priority_class = 'score-medium';
                    } else {
                        $priority_emoji = '📉';
                    }
                    ?>
                    <tr data-log-id="<?php echo esc_attr($log_id); ?>">
                        <td class="check-column"><input type="checkbox" class="log-select"
                                data-log-id="<?php echo esc_attr($log_id); ?>"></td>
                        <td><strong><?php echo esc_html($log['title'] ?? ''); ?></strong></td>
                        <!-- Added Priority Cell -->
                        <td>
                            <span class="<?php echo $priority_class; ?>"
                                style="padding: 2px 6px; border-radius: 4px; font-weight: bold;">
                                <?php echo $priority_emoji . ' ' . ($score > 0 ? $score : '-'); ?>
                                <?php if ($category && $category !== '-')
                                    echo ' <small>(' . esc_html($category) . ')</small>'; ?>
                            </span>
                        </td>
                        <td><a href="<?php echo esc_url($log['link'] ?? ''); ?>" target="_blank" rel="noopener"
                                class="rss-ai-link"><?php echo esc_html($log['link'] ?? ''); ?></a></td>
                        <td><span
                                class="rss-ai-status <?php echo $status_class; ?>"><?php echo esc_html(isset($log['status']) ? ucfirst($log['status']) : 'Error'); ?></span>
                        </td>
                        <td><?php echo esc_html($log['date'] ?? ''); ?></td>
                        <td>
                            <?php if ($post_id > 0): ?>
                                <a href="<?php echo esc_url(get_permalink($post_id)); ?>" target="_blank" rel="noopener"
                                    class="button button-small"><?php esc_html_e('View', 'rss-ai-rewriter'); ?></a>
                                <a href="<?php echo esc_url(admin_url('post.php?action=edit&post=' . $post_id)); ?>"
                                    class="button button-small"><?php esc_html_e('Edit', 'rss-ai-rewriter'); ?></a>
                                <a href="#" class="rss-ai-reprocess button button-small"
                                    data-post-id="<?php echo esc_attr($post_id); ?>"><?php esc_html_e('Reprocess', 'rss-ai-rewriter'); ?></a>
                            <?php else: ?>
                                <span class="rss-ai-status status-error"><?php esc_html_e('Error', 'rss-ai-rewriter'); ?></span>
                            <?php endif; ?>
                            <a href="#" class="rss-ai-delete-log button button-small rss-ai-delete-btn"
                                data-log-id="<?php echo esc_attr($log_id); ?>"><?php esc_html_e('Delete', 'rss-ai-rewriter'); ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <?php
    $log_pagination_args = array(
        'base' => add_query_arg('log_paged', '%#%', admin_url('admin.php?page=rss-ai-rewriter&tab=processed_news')),
        'format' => '',
        'total' => ceil($total_logs / $per_page_logs),
        'current' => $log_paged,
        'add_args' => array('tab' => 'processed_news'),
    );
    ?>
    <div class="tablenav">
        <div class="tablenav-pages"><?php echo paginate_links($log_pagination_args); ?></div>
    </div>
</div>