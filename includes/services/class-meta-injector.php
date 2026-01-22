<?php
/**
 * Service: Meta Injector
 *
 * Responsibility: Handles metadata assignment for Posts.
 * - SEO Plugins (Yoast, RankMath).
 * - Internal Plugin Meta (Source, Original content).
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
    exit;
}

class Service_Meta_Injector
{
    /**
     * Inject SEO Meta for known plugins.
     * 
     * @param int $post_id
     * @param array $meta_data ['meta_title', 'meta_description']
     */
    public function inject_seo_meta($post_id, $meta_data)
    {
        if ($post_id <= 0 || empty($meta_data)) {
            return;
        }

        $title = isset($meta_data['meta_title']) ? sanitize_text_field($meta_data['meta_title']) : '';
        $desc = isset($meta_data['meta_description']) ? sanitize_text_field($meta_data['meta_description']) : '';

        // 1. Yoast SEO
        if (!empty($title)) {
            update_post_meta($post_id, '_yoast_wpseo_title', $title);
        }
        if (!empty($desc)) {
            update_post_meta($post_id, '_yoast_wpseo_metadesc', $desc);
        }

        // 2. Rank Math (Fallback/Alternative)
        if (!empty($title)) {
            update_post_meta($post_id, 'rank_math_title', $title);
        }
        if (!empty($desc)) {
            update_post_meta($post_id, 'rank_math_description', $desc);
        }
    }

    /**
     * Store original RSS item data for genealogy/debugging.
     * 
     * @param int $post_id
     * @param array $item_data Raw item data from RSS.
     */
    public function store_lineage_meta($post_id, $item_data)
    {
        if ($post_id <= 0 || empty($item_data)) {
            return;
        }

        $mappings = array(
            '_rss_ai_original_link' => isset($item_data['link']) ? esc_url_raw($item_data['link']) : '',
            '_rss_ai_original_title' => isset($item_data['title']) ? sanitize_text_field($item_data['title']) : '',
            '_rss_ai_original_content' => isset($item_data['content']) ? wp_kses_post($item_data['content']) : '',
            '_rss_ai_original_guid' => isset($item_data['guid']) ? sanitize_text_field($item_data['guid']) : '',
            '_rss_ai_feed_source' => isset($item_data['feed_source']) ? esc_url_raw($item_data['feed_source']) : '',
        );

        foreach ($mappings as $key => $value) {
            if (!empty($value)) {
                update_post_meta($post_id, $key, $value);
            }
        }
    }
}
