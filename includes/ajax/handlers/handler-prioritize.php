<?php
/**
 * AJAX Handler: Prioritize Pending Items
 *
 * AI-driven sorting and filtering of pending queue.
 * Sends titles and summaries to AI to rank by relevance/interest.
 *
 * STRICT FILTERING LOGIC:
 * 1. URGENT: Keep ALL items
 * 2. IMPORTANT: Keep 1 random item
 * 3. NORMAL/Others: Discard ALL
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Ajax/Handlers
 * @since      1.2.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Prioritize pending items using AI analysis.
 *
 * @return void Sends JSON response.
 */
function rss_ai_rewriter_ajax_prioritize_pending()
{
    check_ajax_referer('rss_ai_rewriter_ajax', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    $pending_items = get_option('rss_ai_rewriter_pending_items', array());
    if (empty($pending_items)) {
        wp_send_json_error('No pending items to prioritize');
    }

    // AUDIT PHASE 2 FIX: Batch Size Reduction
    // Reduced from 20 to 10 to prevent timeouts during deep reasoning.
    $items_to_prioritize = array_slice($pending_items, 0, 10);

    // AUDIT PHASE 2 FIX: Time Limit Increase
    // Give AI enough time to think without PHP killing the process
    set_time_limit(300);

    $ai_rewriter = new AI_Rewriter();
    $priorities = $ai_rewriter->prioritize_items($items_to_prioritize);

    if ($priorities === false) {
        wp_send_json_error('AI prioritization failed');
    }

    $updated_response_items = array();

    // === STRICT FILTERING LOGIC ===
    $filter_results = $ai_rewriter->filter_items_by_category($priorities);
    $kept_items_meta = $filter_results['keep'];
    $discard_ids = $filter_results['discard_ids'];

    // 1. Clean Pending List (Remove Discarded)
    $cleaned_pending = array();
    $discarded_count = 0;

    foreach ($pending_items as $pending_item) {
        $p_id = $pending_item['item_id'];

        // If it sends to be discarded
        if (in_array($p_id, $discard_ids)) {
            $discarded_count++;
            continue; // Skip, effectively deleting from pending
        }

        // Check if it's in the kept list to update meta
        $is_kept = false;
        foreach ($kept_items_meta as $meta) {
            // 1. ID Matching (Loose)
            $meta_id = isset($meta['id']) ? strval($meta['id']) : '';
            $pending_id = isset($pending_item['item_id']) ? strval($pending_item['item_id']) : '';

            $id_match = ($meta_id && $pending_id) &&
                ($meta_id === $pending_id || strpos($pending_id, $meta_id) !== false || strpos($meta_id, $pending_id) !== false);

            // 2. Title Matching (Fallback) - if IDs are somehow completely different
            $meta_title = isset($meta['title']) ? strtolower(trim($meta['title'])) : ''; // AI might not return title usually, but let's check if my prompt change can help. 
            // Wait, my prompt in AI_Rewriter DOES NOT ask for title in JSON schema.
            // "Return JSON with 'id', 'score', 'reason', and 'category'."
            // So meta['title'] will be empty unless AI hallucinates it.

            // So we rely on IDs.
            // Let's make ID matching even more robust.
            // Remove 'item_', 'id_', '#' and spaces.
            $clean_meta_id = preg_replace('/[^a-zA-Z0-9]/', '', $meta_id);
            $clean_pending_id = preg_replace('/[^a-zA-Z0-9]/', '', $pending_id);

            $robust_id_match = ($clean_meta_id === $clean_pending_id) && !empty($clean_meta_id);

            if ($id_match || $robust_id_match) {
                $pending_item['ai_score'] = isset($meta['score']) ? intval($meta['score']) : 0;
                $pending_item['ai_reason'] = isset($meta['reason']) ? sanitize_text_field($meta['reason']) : '';
                $pending_item['ai_category'] = isset($meta['category']) ? sanitize_text_field($meta['category']) : 'NORMAL';
                // Only add to response if strictly kept (which it is, because we filtered)
                $updated_response_items[] = $pending_item;
                $is_kept = true;
                break;
            }
        }

        // Keep items that were NOT analyzed (safe keep) OR those that were analyzed and kept
        // Implicitly: if it was in analyzed batch (priorities contains it) BUT not in kept_items_meta, it is in discard_ids.
        // User Request Update: "Limpie todo". So un-analyzed items should also be discarded to prevent backlog?
        // "siguiente ronda de noticias mejor" -> suggests we want fresh news, not old ones pending.

        // Logic: 
        // 1. If kept (Urgent/Selected Important) -> KEEP.
        // 2. If explicitly discarded -> DROP.
        // 3. If un-analyzed (not in batch) -> DROP (Aggressive Cleanup).

        // This effectively keeps ONLY what the AI selected this round.
        // Warning: This deletes things we didn't even look at. But ensures no saturation.
        if ($is_kept) {
            $cleaned_pending[] = $pending_item;
        } else {
            $discarded_count++;
        }
    }

    // Save cleaned list
    update_option('rss_ai_rewriter_pending_items', $cleaned_pending);
    rss_ai_rewriter_debug_log("Prioritized & Cleaned. Keep: " . count($updated_response_items) . ", Discarded: $discarded_count", 'ajax_prioritize');

    // NOTE: Removed duplicate update_option that was overwriting cleaned list with original $pending_items

    wp_send_json_success(array(
        'message' => 'Prioritization completed',
        'priorities' => $priorities,
        'updated_items' => $updated_response_items
    ));
}
add_action('wp_ajax_rss_ai_rewriter_prioritize_pending', 'rss_ai_rewriter_ajax_prioritize_pending');
