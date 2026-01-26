<?php
/**
 * Service: Post Creator
 *
 * Responsibility: Handles the "Write" operations for WordPress Posts.
 * - Inserting post into DB.
 * - Setting Status.
 * - Assigning Categories and Tags.
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
    exit;
}

class Service_Post_Creator
{
    /**
     * Insert a new post.
     *
     * @param array $data Raw rewritten data (title, content, date).
     * @return int|WP_Error Post ID on success, WP_Error on failure.
     */
    public function insert_post($data)
    {
        $defaults = array(
            'post_title' => '',
            'post_content' => '',
            'post_status' => get_option('rss_ai_rewriter_post_status', 'publish'),
            'post_type' => 'post',
            'post_author' => get_option('rss_ai_rewriter_post_author', get_current_user_id()),
            'post_date' => current_time('mysql'),
            'tags_input' => array(), // Use native WP handling if simple, or separate call
        );

        $args = wp_parse_args($data, $defaults);

        // Sanitization happens here just before insertion for safety
        $insert_args = array(
            'post_title' => sanitize_text_field($args['post_title']),
            'post_content' => wp_kses_post($args['post_content']),
            'post_status' => sanitize_key($args['post_status']),
            'post_type' => sanitize_key($args['post_type']),
            'post_author' => intval($args['post_author']),
            'post_date' => $args['post_date'],
        );

        return wp_insert_post($insert_args, true);
    }

    /**
     * Assign Category to a post.
     * 
     * @param int $post_id
     * @param int $category_id
     */
    public function set_category($post_id, $category_id)
    {
        if ($post_id > 0 && $category_id > 0) {
            wp_set_post_categories($post_id, array($category_id));
        }
    }

    /**
     * Assign Tags to a post.
     * 
     * @param int $post_id
     * @param array $tags Array of string tags.
     */
    public function set_tags($post_id, $tags)
    {
        if ($post_id > 0 && !empty($tags)) {
            wp_set_post_tags($post_id, $tags);
        }
    }

    /**
     * Set Featured Image.
     * 
     * @param int $post_id
     * @param int $attachment_id
     */
    public function set_featured_image($post_id, $attachment_id)
    {
        if ($post_id > 0 && $attachment_id > 0) {
            set_post_thumbnail($post_id, $attachment_id);
        }
    }
}
