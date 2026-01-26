<?php
/**
 * Service: Feed Fetcher
 *
 * Responsibility: Handles HTTP requests, Caching, and Parsing of RSS Feeds via SimplePie.
 * - Manages SimplePie lifecycle.
 * - Handles Cache directory.
 * - Retry logic for flaky connections.
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
    exit;
}

class Service_Feed_Fetcher
{
    /**
     * Fetch items from a single feed URL.
     *
     * @param string $feed_url
     * @return array List of raw items or empty array on failure.
     */
    public function fetch_feed_items($feed_url)
    {
        if (!filter_var($feed_url, FILTER_VALIDATE_URL)) {
            rss_ai_rewriter_debug_log('Invalid URL: ' . $feed_url, 'feed_fetcher_error');
            return array();
        }

        require_once ABSPATH . WPINC . '/class-simplepie.php';

        $retry_count = 0;
        $max_retries = 2;
        $items = array();

        while ($retry_count < $max_retries) {

            // 1. Pre-fetch check (HTTP reachability)
            $response = wp_remote_get($feed_url, array(
                'timeout' => 30,
                'user-agent' => 'RSS AI Rewriter/' . RSS_AI_REWRITER_VERSION,
                'headers' => array('Accept' => 'application/rss+xml, application/atom+xml, text/xml'),
            ));

            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                $retry_count++;
                if ($retry_count < $max_retries)
                    sleep(2);
                continue;
            }

            $feed_content = wp_remote_retrieve_body($response);
            if (empty($feed_content)) {
                $retry_count++;
                continue;
            }

            // 2. SimplePie Parsing
            $cache_dir = $this->ensure_cache_dir();
            $feed = new SimplePie();
            $feed->set_cache_location($cache_dir);
            $feed->set_cache_duration(1800); // 30 mins
            $feed->enable_order_by_date(true);
            $feed->set_raw_data($feed_content);
            $feed->init();
            $feed->handle_content_type();

            if ($feed->error()) {
                rss_ai_rewriter_debug_log('SimplePie error: ' . $feed->error(), 'feed_fetcher_error');
                $retry_count++;
                continue;
            }

            // 3. Extract Items (Max 100)
            // We fetch up to 100 items to ensure we don't miss news if the feed is active.
            // Duplicate filtering happens in RSS_Manager based on GUIDs.
            $raw_items = $feed->get_items(0, 100);

            foreach ($raw_items as $item) {
                $items[] = $this->normalize_item($item, $feed_url);
            }

            // Success
            return $items;
        }

        rss_ai_rewriter_debug_log('Failed to fetch feed after retries: ' . $feed_url, 'feed_fetcher_error');
        return array();
    }

    /**
     * Normalizes SimplePie item to array.
     */
    private function normalize_item($item, $source_url)
    {
        $guid = $item->get_id();
        if (empty($guid)) {
            $guid = $item->get_permalink();
        }

        $content = $item->get_content();
        if (empty($content)) {
            $content = $item->get_description();
        }

        $date = $item->get_date('Y-m-d H:i:s');
        if (empty($date)) {
            $date = current_time('Y-m-d H:i:s');
        }

        return array(
            'title' => sanitize_text_field($item->get_title()),
            'content' => wp_kses_post($content),
            'guid' => sanitize_text_field($guid),
            'link' => esc_url_raw($item->get_permalink()),
            'date' => $date,
            'feed_source' => $source_url
        );
    }

    /**
     * Validates a feed.
     * 
     * @return array ['valid' => bool, 'message' => string, 'item_count' => int]
     */
    public function validate_feed($feed_url)
    {
        if (!filter_var($feed_url, FILTER_VALIDATE_URL)) {
            return array('valid' => false, 'message' => 'Invalid URL');
        }

        require_once ABSPATH . WPINC . '/class-simplepie.php';

        // Quick check
        $response = wp_remote_get($feed_url, array('timeout' => 15, 'user-agent' => 'RSS AI Rewriter/' . RSS_AI_REWRITER_VERSION));

        if (is_wp_error($response)) {
            return array('valid' => false, 'message' => $response->get_error_message());
        }

        $cache_dir = $this->ensure_cache_dir();
        $feed = new SimplePie();
        $feed->set_cache_location($cache_dir);
        $feed->set_raw_data(wp_remote_retrieve_body($response));
        $feed->init();

        if ($feed->error()) {
            return array('valid' => false, 'message' => $feed->error());
        }

        return array(
            'valid' => true,
            'message' => 'Valid',
            'item_count' => $feed->get_item_quantity()
        );
    }

    /**
     * Helper: Cache Directory
     */
    private function ensure_cache_dir()
    {
        $cache_dir = WP_CONTENT_DIR . '/cache/rss-ai-rewriter';
        if (!file_exists($cache_dir)) {
            wp_mkdir_p($cache_dir);
        }
        return $cache_dir;
    }
}
