<?php
/**
 * Cron Handler - RSS Fetcher
 *
 * Handles the scheduled WP-Cron event for fetching new RSS items.
 * This is the entry point for automatic RSS feed polling.
 *
 * CRON EVENTS:
 * - rss_ai_cron: Main RSS fetcher (runs at configured interval)
 *
 * WORKFLOW:
 * 1. Load RSS_Manager class
 * 2. Validate feeds are configured
 * 3. Fetch new items from all feeds
 * 4. Clean up invalid pending items
 * 5. Add new valid items to pending queue
 *
 * NOTE: This file is included by Plugin_Setup during initialization.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Cron
 * @since      1.0.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Handles the WP-Cron event for RSS AI Rewriter.
 *
 * Fetches new RSS items, filters against existing pending GUIDs, validates items, cleans invalid pending items,
 * and adds valid unmatched items to pending. Preserves feed_source. Enhanced error handling and logging.
 */
function rss_ai_rewriter_cron_callback($force = false)
{
	rss_ai_rewriter_debug_log('Cron callback started' . ($force ? ' (forced)' : ''), 'cron');

	// Check if processing is enabled (unless forced)
	if (!$force && !get_option('rss_ai_rewriter_enabled', 0)) {
		rss_ai_rewriter_debug_log('Cron skipped - processing disabled', 'cron');
		return;
	}

	// AUDIT PHASE 3: Check Emergency Stop
	if (rss_ai_rewriter_is_emergency_stopped()) {
		rss_ai_rewriter_debug_log('CRON ABORTED: Emergency Stop is ACTIVE.', 'cron_warning');
		return;
	}

	try {
		$rss_manager = new RSS_Manager();
		rss_ai_rewriter_debug_log('RSS Manager instantiated', 'cron');

		$new_items = $rss_manager->get_new_items();
		rss_ai_rewriter_debug_log('Found ' . count($new_items) . ' new items from feeds', 'cron');

		if (empty($new_items)) {
			rss_ai_rewriter_debug_log('No new items to process', 'cron');
			return;
		}

		// Get and clean existing pending items - remove invalid ones
		$pending_items = get_option('rss_ai_rewriter_pending_items', array());
		$valid_pending_items = array();
		$cleaned_count = 0;
		foreach ($pending_items as $item) {
			// Validate pending item structure
			if (isset($item['item_id']) && isset($item['guid']) && isset($item['title']) && !empty($item['item_id']) && !empty($item['guid']) && !empty($item['title'])) {
				$valid_pending_items[] = $item;
			} else {
				$cleaned_count++;
			}
		}
		if ($cleaned_count > 0) {
			update_option('rss_ai_rewriter_pending_items', $valid_pending_items);
			rss_ai_rewriter_debug_log("Cleaned {$cleaned_count} invalid pending items", 'cron_cleanup');
		}

		// Re-fetch pending GUIDs from cleaned list
		$pending_guids = array();
		foreach ($valid_pending_items as $item) {
			if (isset($item['guid'])) {
				$pending_guids[] = $item['guid'];
			}
		}
		rss_ai_rewriter_debug_log('Pending items count after cleanup: ' . count($valid_pending_items) . ', pending GUIDs: ' . count($pending_guids), 'cron');

		// Filter and validate new items not already in pending
		$unmatched_items = array();
		$matched_count = 0;
		$invalid_count = 0;
		foreach ($new_items as $item) {
			// Validate item data before considering
			if (empty($item['title']) || empty($item['content']) || empty($item['guid']) || empty($item['link']) || empty($item['feed_source'])) {
				rss_ai_rewriter_debug_log('Invalid new item skipped (missing required fields): ' . ($item['title'] ?? 'no title') . ', GUID: ' . ($item['guid'] ?? 'no guid'), 'cron_invalid');
				$invalid_count++;
				continue;
			}

			if (!in_array($item['guid'], $pending_guids, true)) {
				$unmatched_items[] = $item;
			} else {
				$matched_count++;
			}
		}
		rss_ai_rewriter_debug_log('Valid unmatched items: ' . count($unmatched_items) . ', already pending: ' . $matched_count . ', invalid: ' . $invalid_count, 'cron');

		if (empty($unmatched_items)) {
			rss_ai_rewriter_debug_log('No valid new items to add to pending', 'cron');
			return;
		}

		// Add validated unmatched items to pending with detailed logging
		$added_count = 0;
		$add_failed_count = 0;
		$added_items_with_ids = array();

		foreach ($unmatched_items as $item) {
			try {
				$added_item = rss_ai_rewriter_add_pending($item);
				if ($added_item) {
					$added_count++;
					$added_items_with_ids[] = $added_item;
					rss_ai_rewriter_debug_log('Added to pending: ' . $item['title'], 'cron_add_success');
				} else {
					$add_failed_count++;
				}
			} catch (Exception $e) {
				rss_ai_rewriter_debug_log('Failed to add item to pending (GUID: ' . $item['guid'] . '): ' . $e->getMessage(), 'cron_add_error');
				$add_failed_count++;
			}
		}

		rss_ai_rewriter_debug_log("Cron completed: {$added_count} items added to pending, {$add_failed_count} add failures", 'cron_success');

		return array(
			'added_count' => $added_count,
			'added_items' => $added_items_with_ids // These NOW have item_id
		);

	} catch (Exception $e) {
		rss_ai_rewriter_debug_log('Cron error: ' . $e->getMessage() . ' at line ' . $e->getLine(), 'cron_error');
		return false;
	}
}

/**
 * Wrapper function for the Daily Auto-Publisher cron event.
 * 
 * This function properly instantiates Automation_Manager and calls run_daily_cycle().
 * Required because run_daily_cycle() is an instance method, not static.
 * 
 * @return array Results from the daily cycle execution.
 */
function rss_ai_rewriter_run_daily_cycle()
{
	rss_ai_rewriter_debug_log('=== DAILY CRON EVENT TRIGGERED ===', 'auto_publisher');

	try {
		// Load the Automation Manager class
		require_once plugin_dir_path(__FILE__) . 'services/class-automation-manager.php';

		// Instantiate and run
		$manager = new Automation_Manager();
		$results = $manager->run_daily_cycle();

		rss_ai_rewriter_debug_log('Daily cron completed. Results: ' . json_encode($results), 'auto_publisher');

		return $results;

	} catch (Exception $e) {
		rss_ai_rewriter_debug_log('Daily cron ERROR: ' . $e->getMessage(), 'auto_publisher_error');
		return array('error' => $e->getMessage());
	}
}