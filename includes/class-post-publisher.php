<?php
/**
 * Post Publisher Class (Facade Pattern)
 *
 * --------------------------------------------------------------------------
 * COPYRIGHT NOTICE
 * --------------------------------------------------------------------------
 * @copyright   2024-2026 SaiberAysen
 * @license     Proprietary - All Rights Reserved
 * --------------------------------------------------------------------------
 *
 * Orchestrates the creation and publishing of WordPress posts from RSS items.
 * Coordinates multiple services to transform raw RSS content into polished posts.
 *
 * WORKFLOW:
 * 1. Validation: Check required fields and duplicate GUIDs
 * 2. AI Processing: Rewrite title, content, generate meta tags
 * 3. Image Generation: Create featured image via GPT Image/Pexels
 * 4. Post Creation: Insert into WordPress via Service_Post_Creator
 * 5. Asset Assignment: Categories, tags, featured image
 * 6. Meta Injection: SEO meta and lineage tracking
 * 7. Memory Update: Add to anti-repetition system
 *
 * DELEGATES TO:
 * - AI_Rewriter: All AI text generation tasks
 * - Service_Post_Creator: WordPress post insertion
 * - Service_Meta_Injector: SEO and tracking metadata
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Publishing
 * @since      1.0.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
	exit;
}

// ============================================================================
// DEPENDENCIES: Service classes for post creation and metadata
// ============================================================================
require_once plugin_dir_path(__FILE__) . 'services/class-post-creator.php';
require_once plugin_dir_path(__FILE__) . 'services/class-meta-injector.php';

/**
 * Class Post_Publisher
 *
 * Facade class that orchestrates post creation from RSS items.
 *
 * @since 1.0.0
 */
class Post_Publisher
{
	/** @var AI_Rewriter */
	private $ai_rewriter;

	/** @var Service_Post_Creator */
	private $post_creator;

	/** @var Service_Meta_Injector */
	private $meta_injector;

	public function __construct()
	{
		$this->ai_rewriter = new AI_Rewriter();
		$this->post_creator = new Service_Post_Creator();
		$this->meta_injector = new Service_Meta_Injector();
	}

	/**
	 * Creates a WordPress post from item data.
	 *
	 * @param array $item_data Array with 'title', 'content', 'guid', 'link', 'feed_source', etc.
	 * @return int Post ID on success, 0 on failure.
	 */
	public function create_post($item_data)
	{
		rss_ai_rewriter_debug_log('=== START PROCESSING POST ===', 'post_publisher');

		// 1. Validation
		if (empty($item_data['title']) || empty($item_data['content']) || empty($item_data['guid'])) {
			rss_ai_rewriter_debug_log('ABORT: Missing required fields', 'post_publisher_error');
			return 0;
		}

		// 2. Duplicate Check
		if ($this->is_duplicate($item_data['guid'])) {
			rss_ai_rewriter_debug_log('ABORT: GUID already processed', 'post_publisher_error');
			return 0;
		}

		// 3. AI Rewrite Flow
		$rewritten_title = $this->ai_rewriter->rewrite_title($item_data['title']);
		$rewritten_content = $this->ai_rewriter->rewrite_content($item_data['content']);
		$meta = $this->ai_rewriter->generate_meta($rewritten_content);
		$tags = $this->ai_rewriter->extract_tags($rewritten_content);

		$image_id = 0;
		$use_image = get_option('rss_ai_rewriter_featured_image', 0);
		rss_ai_rewriter_debug_log("Image Generation Option: " . ($use_image ? 'ENABLED' : 'DISABLED'), 'post_publisher');

		if ($use_image) {
			rss_ai_rewriter_debug_log("Attempting to generate image for: {$rewritten_title}", 'post_publisher');
			// Pass rewritten_content as context for the Image Agent
			$image_id = $this->ai_rewriter->generate_image($rewritten_title, $rewritten_content);
			rss_ai_rewriter_debug_log("Image Generation Result ID: {$image_id}", 'post_publisher');
		}

		// 4. Create Post (Via Service)
		$post_data = array(
			'post_title' => $rewritten_title,
			'post_content' => $rewritten_content,
			// AUDIT PHASE 1 FIX: Force Fresh Date
			// We ignore the original RSS date to ensure the news appears as "Just Published"
			// regardless of when the potential source article was written.
			'post_date' => current_time('mysql'),
		);

		$post_id = $this->post_creator->insert_post($post_data);

		if (is_wp_error($post_id) || $post_id === 0) {
			rss_ai_rewriter_debug_log('Insert failed.', 'post_publisher_error');
			return 0;
		}

		// 5. Asset Assignment (Via Services)
		$category_id = (int) get_option('rss_ai_rewriter_category', 1);

		$this->post_creator->set_category($post_id, $category_id);
		$this->post_creator->set_tags($post_id, $tags);
		$this->post_creator->set_featured_image($post_id, $image_id);

		// 6. Meta Injection (Via Service)
		$this->meta_injector->inject_seo_meta($post_id, $meta);
		$this->meta_injector->store_lineage_meta($post_id, $item_data);

		// 7. Memory Update
		if (get_option('rss_ai_rewriter_enable_memory', 0)) {
			AI_Memory::add_to_memory($rewritten_title);
		}

		// 8. Mark as Processed (Quick inline logic)
		$this->mark_as_processed($item_data['guid']);

		rss_ai_rewriter_debug_log("SUCCESS: Item {$item_data['guid']} -> Post {$post_id}", 'post_publisher');

		return $post_id;
	}

	/**
	 * Reprocess an existing post.
	 */
	public function reprocess_post($post_id)
	{
		$original_title = get_post_meta($post_id, '_rss_ai_original_title', true);
		$original_content = get_post_meta($post_id, '_rss_ai_original_content', true);

		if (empty($original_title) || empty($original_content)) {
			return false;
		}

		// AI Steps
		$new_title = $this->ai_rewriter->rewrite_title($original_title);
		$new_content = $this->ai_rewriter->rewrite_content($original_content);

		// Update Post
		$update_args = array(
			'ID' => $post_id,
			'post_title' => sanitize_text_field($new_title),
			'post_content' => wp_kses_post($new_content),
		);
		wp_update_post($update_args);

		return true;
	}

	/**
	 * Simple Duplicate Checker
	 */
	private function is_duplicate($guid)
	{
		$processed = get_option('rss_ai_rewriter_processed_guids', array());
		return in_array($guid, $processed, true);
	}

	/**
	 * Mark GUID processed
	 */
	private function mark_as_processed($guid)
	{
		$processed = get_option('rss_ai_rewriter_processed_guids', array());
		if (!in_array($guid, $processed, true)) {
			$processed[] = $guid;
			// Keep only last 500 to prevent bloat
			if (count($processed) > 500) {
				$processed = array_slice($processed, -500);
			}
			update_option('rss_ai_rewriter_processed_guids', $processed);
		}
	}
}