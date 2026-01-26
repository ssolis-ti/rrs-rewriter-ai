<?php
/**
 * Automation Manager Service
 *
 * Handles automated workflows like the "Daily Top News Publisher".
 * Implements the Facade pattern to orchestrate multiple services.
 *
 * WORKFLOW STEPS (run_daily_cycle):
 * 1. VALIDATE    → Check if feature is enabled
 * 2. CONFIGURE   → Load user settings (max posts, min score, auto-discard)
 * 3. IMPORT RSS  → Fetch fresh items from configured feeds
 * 4. FETCH       → Get pending items from database
 * 5. PRIORITIZE  → Call AI to rank items by importance
 * 6. FILTER      → Apply strict category-based filtering (URGENT/IMPORTANT/NORMAL)
 * 7. SELECT      → Pick winners based on filter results
 * 8. PUBLISH     → Create WordPress posts for each winner
 * 9. CLEANUP     → Remove published/discarded items from queue
 *
 * DESIGN PATTERN: Facade (Orchestrates AI_Rewriter, Post_Publisher, and WP Options)
 *
 * IMPORTANT: This class is called by WP Cron. All errors must be logged, not displayed.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Services
 * @since      1.0.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

// ============================================================================
// DEPENDENCIES: Load required classes
// ============================================================================
require_once plugin_dir_path(dirname(__FILE__)) . 'class-rss-manager.php';
require_once plugin_dir_path(dirname(__FILE__)) . 'class-ai-rewriter.php';
require_once plugin_dir_path(dirname(__FILE__)) . 'class-post-publisher.php';

/**
 * Class Automation_Manager
 *
 * Orchestrates the daily automated publishing workflow.
 *
 * @since 1.0.0
 */
class Automation_Manager
{
    /**
     * Main entry point for the daily cron event.
     * 
     * WORKFLOW STEPS:
     * ----------------
     * 1. VALIDATE    → Check if feature is enabled.
     * 2. CONFIGURE   → Load user settings (max posts, min score, auto-discard).
     * 3. FETCH       → Get pending items from database.
     * 4. PRIORITIZE  → Call AI to rank items by importance.
     * 5. FILTER      → Auto-discard low-score items if enabled.
     * 6. SELECT      → Pick top N winners by score.
     * 7. CAP LIMIT   → [CRITICAL] Sort by Score and slice to `max_daily_posts`.
     * 8. PUBLISH     → Create WordPress posts for each winner.
     * 9. CLEANUP     → Remove published items from pending queue.
     * 
     * @return array Summary of results for logging/testing.
     */
    public function run_daily_cycle($force_run = false)
    {
        $results = array(
            'started_at' => current_time('mysql'),
            'published' => 0,
            'discarded' => 0,
            'errors' => array(),
        );

        // =====================================================
        // STEP 1: VALIDATE - Check if feature is enabled
        // =====================================================
        if (!$force_run && !get_option('rss_ai_rewriter_daily_auto', 0)) {
            rss_ai_rewriter_debug_log('Daily Auto-Publish skipped: Disabled in settings. (Use force_run=true to override)', 'auto_publisher');
            return $results;
        }

        if ($force_run) {
            rss_ai_rewriter_debug_log('=== MANUAL TEST MODE (force_run=true) ===', 'auto_publisher');
        }

        rss_ai_rewriter_debug_log('=== STARTING DAILY AUTO-PUBLISHER ===', 'auto_publisher');
        rss_ai_rewriter_debug_log('Timestamp: ' . $results['started_at'], 'auto_publisher');

        // =====================================================
        // STEP 2: CONFIGURE - Load user settings
        // =====================================================
        $max_posts = max(1, min(10, (int) get_option('rss_ai_rewriter_max_daily_posts', 5)));
        $min_score = max(1, min(10, (int) get_option('rss_ai_rewriter_min_score', 8)));
        $auto_discard = (bool) get_option('rss_ai_rewriter_auto_discard', 0);
        $post_status = get_option('rss_ai_rewriter_post_status', 'publish'); // AUDIT: Default to publish

        rss_ai_rewriter_debug_log(sprintf(
            'Config loaded: max_posts=%d, min_score=%d, auto_discard=%s, status=%s',
            $max_posts,
            $min_score,
            $auto_discard ? 'ON' : 'OFF',
            strtoupper($post_status)
        ), 'auto_publisher');

        // =====================================================
        // STEP 2.5: AUTO-IMPORT RSS - Fetch fresh items first
        // =====================================================
        rss_ai_rewriter_debug_log('Importing fresh RSS items...', 'auto_publisher');

        // RSS Manager is already loaded at top of file
        $rss_manager = new RSS_Manager();
        $new_items = $rss_manager->get_new_items();

        if (!empty($new_items)) {
            // Add new items to pending queue
            $pending_items = get_option('rss_ai_rewriter_pending_items', array());

            foreach ($new_items as $new_item) {
                // Generate unique ID if not exists
                if (!isset($new_item['item_id'])) {
                    $new_item['item_id'] = 'item_' . md5($new_item['guid'] ?? $new_item['link']);
                }
                $pending_items[] = $new_item;
            }

            update_option('rss_ai_rewriter_pending_items', $pending_items);

            // IMPORTANTE: NO marcar como procesados todavía.
            // Post_Publisher lo hará al publicar con éxito.
            // Si lo hacemos aquí, Post_Publisher pensará que son duplicados.
            /*
            $guids = array_map(function ($item) {
                return isset($item['guid']) ? $item['guid'] : '';
            }, $new_items);
            $rss_manager->mark_guids_processed(array_filter($guids));
            */

            rss_ai_rewriter_debug_log('Imported ' . count($new_items) . ' new items from RSS.', 'auto_publisher');
        } else {
            rss_ai_rewriter_debug_log('No new RSS items found.', 'auto_publisher');
        }

        // =====================================================
        // STEP 3: FETCH - Get all pending items from database
        // =====================================================
        $pending_items = get_option('rss_ai_rewriter_pending_items', array());

        if (!is_array($pending_items)) {
            rss_ai_rewriter_debug_log('ERROR: pending_items is not an array, resetting.', 'auto_publisher_error');
            $pending_items = array();
            update_option('rss_ai_rewriter_pending_items', $pending_items);
        }

        $pending_count = count($pending_items);
        rss_ai_rewriter_debug_log("Total pending items: {$pending_count}", 'auto_publisher');

        if ($pending_count === 0) {
            rss_ai_rewriter_debug_log('ABORTED: No pending items (even after RSS import).', 'auto_publisher');
            return $results;
        }

        // =====================================================
        // STEP 4: PRIORITIZE - Call AI to rank items
        // =====================================================
        $ai_rewriter = new AI_Rewriter();

        // Limit to 20 items to save API tokens
        // AUDIT PHASE 2 FIX: Batch Size Reduction (20 -> 10)
        // Helps prevent timeouts.
        $items_to_analyze = array_slice($pending_items, 0, 10);

        rss_ai_rewriter_debug_log('Sending ' . count($items_to_analyze) . ' items to AI for prioritization...', 'auto_publisher');

        $priorities = $ai_rewriter->prioritize_items($items_to_analyze);

        // Validate AI response
        if (!is_array($priorities) || empty($priorities)) {
            $error_msg = 'AI Prioritization failed. Switching to Fallback Mode (FIFO).';
            rss_ai_rewriter_debug_log('WARNING: ' . $error_msg, 'auto_publisher_warning');

            // FALLBACK STRATEGY:
            // Select the first N items (up to max_posts) directly from the analyzing list.
            $fallback_count = min(count($items_to_analyze), $max_posts);
            $fallback_items = array_slice($items_to_analyze, 0, $fallback_count);

            // Synthesize "winners" structure
            $winners = array();
            foreach ($fallback_items as $f_item) {
                // Check if 'item_id' exists, otherwise synthesize one or skip
                $id = isset($f_item['item_id']) ? $f_item['item_id'] : (isset($f_item['guid']) ? md5($f_item['guid']) : null);
                if ($id) {
                    $winners[] = array(
                        'id' => $id,
                        'score' => 5, // Neutral score
                        'category' => 'FALLBACK',
                        'reason' => 'AI Failure Fallback'
                    );
                }
            }

            // AUDIT PHASE 2 FIX: Strict Fallback Cleanup
            // Even if AI fails, we MUST discard the items we tried to analyze but didn't select
            // to prevent them from staying in the queue forever ("Accumulation Bug").

            // 1. Identify discard candidates (items in batch but NOT in winners)
            foreach ($items_to_analyze as $analyzed_item) {
                $a_id = isset($analyzed_item['item_id']) ? $analyzed_item['item_id'] : null;

                // Check if this item is a winner
                $is_winner = false;
                foreach ($winners as $winner) {
                    if ($winner['id'] === $a_id) {
                        $is_winner = true;
                        break;
                    }
                }

                // If not a winner, DISCARD IT immediately
                if (!$is_winner && $a_id) {
                    rss_ai_rewriter_remove_pending($a_id);
                    $results['discarded']++;
                    rss_ai_rewriter_debug_log("FALLBACK CLEANUP: Discarded item {$a_id}", 'auto_publisher');
                }
            }

            rss_ai_rewriter_debug_log("Fallback Mode selected " . count($winners) . " items.", 'auto_publisher');

            // Skip the standard strict filter since we manually selected winners
            goto step_publish;
        }

        rss_ai_rewriter_debug_log('AI returned ' . count($priorities) . ' prioritized items.', 'auto_publisher');

        // =====================================================
        // STEP 5 & 6: STRICT FILTER - Use AI Categories
        // =====================================================
        // Rules: URGENT (All) + 1 RANDOM IMPORTANT. DELETE OTHERS.

        $filter_results = $ai_rewriter->filter_items_by_category($priorities);
        $winners = $filter_results['keep']; // These are the prioritized items we want to publish
        $discard_ids = $filter_results['discard_ids'];

        // Immediately remove discarded items from pending queue
        if (!empty($discard_ids)) {
            $discarded_count = 0;
            foreach ($discard_ids as $d_id) {
                if (rss_ai_rewriter_remove_pending($d_id)) {
                    $discarded_count++;
                }
            }
            $results['discarded'] = $discarded_count;
            rss_ai_rewriter_debug_log("AUTO-DISCARD: Cleaned $discarded_count non-urgent/non-selected items.", 'auto_publisher');
        }

        rss_ai_rewriter_debug_log('After Strict Filter: ' . count($winners) . ' items selected for publishing.', 'auto_publisher');

        // We don't need sorting anymore because filter_items_by_category already returns the selected list.
        // But let's sort them just for logging nicely? No need.
        // Also we don't need "Step 6: SELECT" logic below because $winners IS the selection.

        // AUDIT FIX: Save AI Scores for ALL survivors (including those that will be capped)
        // This ensures they show as "Urgent/Important" in the UI instead of "Pending" if not published today.
        $all_pending = get_option('rss_ai_rewriter_pending_items', array());
        $updated_pending = false;

        foreach ($all_pending as &$p_item) {
            foreach ($winners as $winner) {
                // Robust ID Match
                $p_id = isset($p_item['item_id']) ? strval($p_item['item_id']) : '';
                $w_id = isset($winner['id']) ? strval($winner['id']) : '';

                // Clean IDs for match
                $clean_p = preg_replace('/[^a-zA-Z0-9]/', '', $p_id);
                $clean_w = preg_replace('/[^a-zA-Z0-9]/', '', $w_id);

                if ($clean_p === $clean_w && !empty($clean_p)) {
                    $p_item['ai_score'] = isset($winner['score']) ? intval($winner['score']) : 0;
                    $p_item['ai_category'] = isset($winner['category']) ? $winner['category'] : 'NORMAL';
                    $p_item['ai_reason'] = isset($winner['reason']) ? $winner['reason'] : '';
                    $updated_pending = true;
                    break;
                }
            }
        }
        if ($updated_pending) {
            update_option('rss_ai_rewriter_pending_items', $all_pending);
            rss_ai_rewriter_debug_log('Saved AI scores for ' . count($winners) . ' survivor items.', 'auto_publisher');
        }

        // =====================================================
        // STEP 7: SELECT - Enforce Max Posts Limit
        // =====================================================
        // 1. Sort by Score DESC (to ensure we pick the best ones if we must cut)
        usort($winners, function ($a, $b) {
            $score_a = isset($a['score']) ? intval($a['score']) : 0;
            $score_b = isset($b['score']) ? intval($b['score']) : 0;
            return $score_b - $score_a; // DESC
        });

        // 2. Cap at max_posts
        if (count($winners) > $max_posts) {
            rss_ai_rewriter_debug_log(sprintf('Capping selected items from %d to %d (Max Daily Posts).', count($winners), $max_posts), 'auto_publisher');
            $winners = array_slice($winners, 0, $max_posts);
        }

        if (empty($winners)) {
            rss_ai_rewriter_debug_log('No items met minimum score threshold. Nothing to publish.', 'auto_publisher');
            return $results;
        }

        rss_ai_rewriter_debug_log('Selected ' . count($winners) . ' items for publishing.', 'auto_publisher');

        // =====================================================
        // STEP 8: PUBLISH - Create posts for each winner
        // =====================================================
        step_publish:

        // Refresh pending_items in case auto-discard changed them
        $pending_items = get_option('rss_ai_rewriter_pending_items', array());

        $post_publisher = new Post_Publisher();
        $published_count = 0;

        foreach ($winners as $index => $winner_data) {
            $winner_id = isset($winner_data['id']) ? $winner_data['id'] : null;
            $winner_score = isset($winner_data['score']) ? $winner_data['score'] : 0;

            if (!$winner_id) {
                rss_ai_rewriter_debug_log("Winner #{$index} has no ID, skipping.", 'auto_publisher_error');
                continue;
            }

            // Find full item data in pending queue
            $target_item = null;
            foreach ($pending_items as $item) {
                if (isset($item['item_id']) && $item['item_id'] === $winner_id) {
                    $target_item = $item;
                    break;
                }
            }

            if (!$target_item) {
                rss_ai_rewriter_debug_log("Item '{$winner_id}' not found in pending queue, skipping.", 'auto_publisher_error');
                continue;
            }

            $item_title = isset($target_item['title']) ? $target_item['title'] : 'Untitled';
            rss_ai_rewriter_debug_log(sprintf(
                'Publishing #%d: "%s" (Score: %d)',
                $index + 1,
                substr($item_title, 0, 50),
                $winner_score
            ), 'auto_publisher');

            try {
                $post_id = $post_publisher->create_post($target_item);

                if ($post_id && $post_id > 0) {
                    $published_count++;
                    rss_ai_rewriter_debug_log("SUCCESS: Created Post ID {$post_id}", 'auto_publisher_success');

                    // Remove from pending queue
                    rss_ai_rewriter_remove_pending($winner_id);

                    // Add to processed logs
                    rss_ai_rewriter_add_log(array(
                        'log_id' => uniqid('auto_'),
                        'title' => $item_title,
                        'link' => isset($target_item['link']) ? $target_item['link'] : '',
                        'status' => 'published',
                        'post_id' => $post_id,
                        'date' => current_time('mysql'),
                        'date' => current_time('mysql'),
                        'permalink' => get_permalink($post_id),
                        'source' => 'AutoDaily',
                        // AUDIT FIX: Pass AI Score/Category to Log
                        'score' => $winner_score,
                        'category' => isset($winner_data['category']) ? $winner_data['category'] : '-',
                    ));
                } else {
                    $error_msg = "Post Publisher returned 0 for '{$item_title}'";
                    rss_ai_rewriter_debug_log('FAILED: ' . $error_msg, 'auto_publisher_error');
                    $results['errors'][] = $error_msg;
                }
            } catch (Exception $e) {
                $error_msg = 'Exception: ' . $e->getMessage();
                rss_ai_rewriter_debug_log($error_msg, 'auto_publisher_error');
                $results['errors'][] = $error_msg;
            }
        }

        // =====================================================
        // STEP 9: COMPLETE - Final summary & FRESH START CLEANUP
        // =====================================================

        // USER REQUIREMENT: "El resto se descarta... Se requieren noticias frescas diarias."
        // Wipe the pending queue completely to ensure tomorrow's run starts empty.
        update_option('rss_ai_rewriter_pending_items', array());
        rss_ai_rewriter_debug_log('FRESH CLEANUP: Wiped pending queue to prevent stale news accumulation.', 'auto_publisher');

        rss_ai_rewriter_debug_log(sprintf(
            '=== DAILY AUTO-PUBLISHER COMPLETED: %d published, %d discarded (plus remainder wiped) ===',
            $published_count,
            $results['discarded']
        ), 'auto_publisher');

        return $results;
    }
}
