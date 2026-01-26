<?php
/**
 * RSS Manager Class (Facade)
 *
 * Orchestrates RSS fetching and item filtering (New/Old detection).
 * Delegates HTTP/Parsing to Service_Feed_Fetcher (which fetches max 100 items per feed).
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once plugin_dir_path(__FILE__) . 'services/class-feed-fetcher.php';

class RSS_Manager
{
	/** @var Service_Feed_Fetcher */
	private $fetcher;

	public function __construct()
	{
		$this->fetcher = new Service_Feed_Fetcher();
	}

	/**
	 * Fetches RSS feeds and detects new items based on GUIDs.
	 *
	 * @return array Array of new items.
	 */
	public function get_new_items()
	{
		$feeds = get_option('rss_ai_rewriter_feeds', '');
		if (empty($feeds)) {
			rss_ai_rewriter_debug_log('No feeds configured', 'get_new_items');
			return array();
		}

		$feed_urls = array_map('trim', explode(',', $feeds));
		$processed_guids = get_option('rss_ai_rewriter_processed_guids', array());

		rss_ai_rewriter_debug_log('Fetching ' . count($feed_urls) . ' feeds. GUIDs in memory: ' . count($processed_guids), 'get_new_items');

		$all_new_items = array();

		foreach ($feed_urls as $url) {
			if (empty($url))
				continue;

			rss_ai_rewriter_debug_log('Fetching: ' . $url, 'get_new_items');

			// Use Service to fetch raw items
			$items = $this->fetcher->fetch_feed_items($url);

			// Filter Loop
			$count_new = 0;
			foreach ($items as $item) {
				// Duplicate Check
				if (in_array($item['guid'], $processed_guids, true)) {
					continue;
				}

				// Content Validity Check (Basic)
				if (empty($item['title'])) {
					continue;
				}

				$all_new_items[] = $item;
				$count_new++;
			}

			rss_ai_rewriter_debug_log("Feed result: {$count_new} new items.", 'get_new_items');
		}

		// Sort all new items by date (descending)
		usort($all_new_items, function ($a, $b) {
			return strtotime($b['date']) - strtotime($a['date']);
		});

		rss_ai_rewriter_debug_log('Total unique new items: ' . count($all_new_items), 'get_new_items');
		return $all_new_items;
	}

	/**
	 * Validates a single RSS feed URL.
	 */
	public function validate_feed($feed_url)
	{
		return $this->fetcher->validate_feed($feed_url);
	}

	/**
	 * Marks GUIDs as processed.
	 */
	public function mark_guids_processed($guids)
	{
		if (empty($guids))
			return;

		$processed_guids = get_option('rss_ai_rewriter_processed_guids', array());
		$new_guids = array_diff($guids, $processed_guids);

		if (!empty($new_guids)) {
			$processed_guids = array_merge($processed_guids, $new_guids);

			// FIFO Rotation: Keep last 1000
			if (count($processed_guids) > 1000) {
				$processed_guids = array_slice($processed_guids, -1000);
			}

			update_option('rss_ai_rewriter_processed_guids', $processed_guids);
			rss_ai_rewriter_debug_log('Marked ' . count($new_guids) . ' new GUIDs.', 'mark_guids');
		}
	}
}