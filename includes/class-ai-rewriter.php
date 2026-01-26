<?php
/**
 * AI Rewriter Class (Facade Pattern)
 *
 * --------------------------------------------------------------------------
 * COPYRIGHT NOTICE
 * --------------------------------------------------------------------------
 * @copyright   2024-2026 SaiberAysen
 * @license     Proprietary - All Rights Reserved
 * --------------------------------------------------------------------------
 *
 * Central orchestrator for all AI text generation and image services.
 * Implements the Facade pattern to provide a simple interface to the
 * complex subsystem of AI services.
 *
 * RESPONSIBILITIES:
 * - Title rewriting with SEO optimization
 * - Content paraphrasing and enhancement
 * - Meta data generation (title, description)
 * - Tag extraction from content
 * - News prioritization with AI scoring
 * - Category-based filtering for automation
 * - Featured image generation via GPT Image
 *
 * DELEGATES TO:
 * - AI_Client: Raw HTTP communication with AI providers
 * - AI_Image_Service: Image generation and media handling
 * - AI_Memory: Anti-repetition context management
 *
 * @package    RSS_AI_Rewriter
 * @subpackage AI
 * @since      1.0.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
	exit;
}

// ============================================================================
// DEPENDENCIES: Ensure service classes are loaded
// ============================================================================
require_once plugin_dir_path(__FILE__) . 'services/class-ai-client.php';
require_once plugin_dir_path(__FILE__) . 'services/class-ai-image-service.php';
require_once plugin_dir_path(__FILE__) . 'class-ai-memory.php';

// Load Traits
require_once plugin_dir_path(__FILE__) . 'traits/trait-text-helpers.php';

/**
 * Class AI_Rewriter
 *
 * Facade class that orchestrates AI text generation and image services.
 *
 * @since 1.0.0
 */
class AI_Rewriter
{
	/**
	 * @var string Protected core logic identifier
	 */
	private const CORE_SIGNATURE = 'SaiberAysen_AI_Engine_v1';

	// Import text processing helper methods
	use TextHelpers;
	/** @var AI_Client */
	private $client;

	/** @var AI_Image_Service */
	private $image_service;

	/** @var string */
	private $model;

	public function __construct()
	{
		// 1. Initialize Settings & Keys
		// NOTE: GPT Image uses the SAME OpenAI API Key (no separate DALL-E key needed)
		$openai_key = trim(get_option('rss_ai_rewriter_openai_api_key', ''));
		$xai_key = trim(get_option('rss_ai_rewriter_xai_api_key', ''));
		$google_key = trim(get_option('rss_ai_rewriter_google_api_key', ''));
		$pexels_key = trim(get_option('rss_ai_rewriter_pexels_api_key', ''));

		$current_model = get_option('rss_ai_rewriter_model', 'grok-4-1-fast-reasoning');
		// Force Grok if legacy OpenAI model is saved AND NOT gemini
		// if (strpos((string) $current_model, 'grok') === false && strpos((string) $current_model, 'gemini') === false) {
		//    $current_model = 'grok-4-1-fast-reasoning';
		// }
		// Let's trust the user choice now that we support all 3
		$this->model = (string) $current_model;

		// 2. Instantiate Services
		// AI_Image_Service now uses OpenAI key for GPT Image (gpt-image-1)
		$this->client = new AI_Client($openai_key, $xai_key, $google_key);
		$this->image_service = new AI_Image_Service($openai_key, $pexels_key);

		// Debug: Log key status (masked for security)
		$xai_masked = $xai_key ? 'sk-...' . substr($xai_key, -4) . ' (' . strlen($xai_key) . ' chars)' : 'NOT SET';
		$openai_masked = $openai_key ? 'sk-...' . substr($openai_key, -4) . ' (' . strlen($openai_key) . ' chars)' : 'NOT SET';
		rss_ai_rewriter_debug_log("AI_Rewriter initialized. Model: {$this->model}, xAI key: {$xai_masked}, OpenAI key (text+images): {$openai_masked}", 'ai_init');
	}

	/**
	 * Rewrite Title
	 */
	public function rewrite_title($title)
	{
		if (empty($title)) {
			return '';
		}

		$prompt_template = get_option('rss_ai_rewriter_rewrite_title_prompt', 'Rewrite: {title}');
		$prompt = str_replace('{title}', $title, $prompt_template);
		$memory_enabled = (bool) get_option('rss_ai_rewriter_enable_memory', 0);

		// Check if memory is enabled and inject anti-repetition context
		if ($memory_enabled) {
			$memory_context = AI_Memory::get_memory_context();
			if (!empty($memory_context)) {
				$prompt = $memory_context . "\n\n" . $prompt;
				$memory_stats = AI_Memory::get_stats();
				rss_ai_rewriter_debug_log('MEMORY ACTIVE: ' . $memory_stats['titles'] . ' titles in anti-repetition context', 'ai_memory_status');
			} else {
				rss_ai_rewriter_debug_log('MEMORY ACTIVE: Empty (no previous titles)', 'ai_memory_status');
			}
		} else {
			rss_ai_rewriter_debug_log('MEMORY DISABLED: Not using anti-repetition context', 'ai_memory_status');
		}

		// Check Grok tools status
		$web_search = (int) get_option('rss_ai_rewriter_grok_web_search', 0);
		$x_search = (int) get_option('rss_ai_rewriter_grok_x_search', 0);
		$tools_status = ($web_search || $x_search) ? 'ENABLED' : 'DISABLED';
		rss_ai_rewriter_debug_log('GROK TOOLS: ' . $tools_status, 'ai_config_status');

		// Debug: Log the prompt being sent
		rss_ai_rewriter_debug_log('TITLE PROMPT (len=' . strlen($prompt) . '): ' . substr($prompt, 0, 300) . '...', 'ai_prompt_debug');

		// Optimize: Disable tools for simple Title rewriting
		$response = $this->client->call_chat($prompt, $this->model, 150, '', false);

		if ($response) {
			rss_ai_rewriter_debug_log('TITLE RESPONSE: ' . $response, 'ai_response_debug');
		}

		return $response ?: $title;
	}

	/**
	 * Rewrite Content
	 */
	public function rewrite_content($content)
	{
		if (empty($content)) {
			return '';
		}

		$prompt_template = get_option('rss_ai_rewriter_rewrite_content_prompt', 'Rewrite: {content}');
		$prompt = str_replace('{content}', $content, $prompt_template);

		// Add task identifier
		$prompt = "[TASK: CONTENT_REWRITE]\n" . $prompt;

		// Check if memory is enabled and inject anti-repetition context
		$memory_enabled = (bool) get_option('rss_ai_rewriter_enable_memory', 0);

		if ($memory_enabled) {
			$memory_context = AI_Memory::get_memory_context();
			if (!empty($memory_context)) {
				$prompt = $memory_context . "\n" . $prompt;
				rss_ai_rewriter_debug_log('CONTENT: Memory context injected', 'ai_memory_status');
			}
		}

		$prompt .= "\n\nIMPORTANT: Output ONLY the rewritten article text. Do NOT include any markdown formatting, headers, code blocks, or meta-commentary. Start directly with the article content.";
		$prompt .= "\nCRITICAL: Use a UNIQUE opening sentence. Avoid clichés like 'In a move that...', 'In a historic...', 'In a groundbreaking...'. Be creative and DIFFERENT from previous articles.";

		rss_ai_rewriter_debug_log('CONTENT PROMPT (len=' . strlen($prompt) . '): ' . substr($prompt, 0, 300) . '...', 'ai_prompt_debug');

		// Smart Tool Logic
		$web_search = (int) get_option('rss_ai_rewriter_grok_web_search', 0);
		$x_search = (int) get_option('rss_ai_rewriter_grok_x_search', 0);

		$use_tools_for_content = ($web_search === 1 || $x_search === 1);
		$model_for_content = $this->model;

		// Use reasoning model when tools are active
		if ($use_tools_for_content && strpos($model_for_content, 'grok') !== false) {
			$model_for_content = 'grok-4-1-fast-reasoning';
		}

		rss_ai_rewriter_debug_log("CONTENT REWRITE: Tools=" . ($use_tools_for_content ? 'ON' : 'OFF') . ", Model={$model_for_content}", 'ai_config_status');

		$response = $this->client->call_chat($prompt, $model_for_content, 3500, '', $use_tools_for_content);

		if ($response) {
			$response = $this->clean_markdown($response);
			$word_count = str_word_count($response);
			rss_ai_rewriter_debug_log('CONTENT RESPONSE: ' . $word_count . ' words generated', 'ai_response_debug');

			if ($memory_enabled) {
				$opening_phrase = $this->extract_opening_phrase($response);
				if (!empty($opening_phrase)) {
					AI_Memory::add_to_memory('OPENING: ' . $opening_phrase);
				}
			}

			return $response;
		} else {
			rss_ai_rewriter_debug_log('CONTENT REWRITE FAILED - API returned empty/false', 'ai_error');
			return $content;
		}
	}

	// NOTE: extract_opening_phrase() method is now provided by TextHelpers trait

	/**
	 * Generate Meta Data
	 */
	public function generate_meta($content)
	{
		$prompt_template = get_option('rss_ai_rewriter_generate_meta_prompt', 'Generate SEO meta: {content}');
		$prompt = str_replace('{content}', $content, $prompt_template);
		$prompt = "[TASK: META_SEO]\n" . $prompt;
		$prompt .= "\n\nIMPORTANT: Output ONLY the raw text. First line should be ONLY the meta title (max 60 chars), second line should be ONLY the meta description (max 160 chars).";

		rss_ai_rewriter_debug_log('META PROMPT: ' . substr($prompt, 0, 300) . '...', 'ai_prompt_debug');

		// Disable tools for Meta
		$response = $this->client->call_chat($prompt, $this->model, 500, '', false);

		if (!$response) {
			return array('meta_title' => '', 'meta_description' => '');
		}

		$cleaned = $this->clean_markdown($response);
		$lines = array_values(array_filter(array_map('trim', explode("\n", $cleaned))));

		$meta_title = isset($lines[0]) ? $this->extract_clean_value($lines[0]) : '';
		$meta_description = isset($lines[1]) ? $this->extract_clean_value($lines[1]) : '';

		rss_ai_rewriter_debug_log('META PARSED: title=[' . $meta_title . ']', 'ai_response_debug');

		return array(
			'meta_title' => $meta_title,
			'meta_description' => $meta_description
		);
	}

	/**
	 * Extract Tags
	 */
	public function extract_tags($content)
	{
		$prompt_template = get_option('rss_ai_rewriter_extract_tags_prompt', 'Extract tags: {content}');
		$prompt = str_replace('{content}', $content, $prompt_template);
		$prompt = "[TASK: EXTRACT_TAGS]\n" . $prompt;

		rss_ai_rewriter_debug_log('TAGS PROMPT: ' . substr($prompt, 0, 300) . '...', 'ai_prompt_debug');

		// Disable tools for Tags
		$response = $this->client->call_chat($prompt, $this->model, 200, '', false);

		if (!$response)
			return array();

		$tags = array_map('trim', explode(',', $response));
		return array_slice(array_filter($tags), 0, 10);
	}

	/**
	 * Prioritize Items
	 */
	public function prioritize_items($items)
	{
		if (empty($items))
			return false;

		$items_text = "";
		foreach ($items as $item) {
			$items_text .= "ID: {$item['item_id']} - Title: {$item['title']}\n";
		}

		$prompt_users = get_option('rss_ai_rewriter_prioritization_prompt', '');

		// Inject Category Instructions if not present (Case Insensitive Check)
		if (stripos($prompt_users, 'category') === false) {
			$prompt_users .= "\n\nCRITICAL: You MUST categorize each item into one of three categories: 'URGENT' (Must be published), 'IMPORTANT' (High value), or 'NORMAL' (Can wait or discard). Return JSON with 'id', 'score', 'reason', and 'category'.";
		}

		$prompt = str_replace('{items}', $items_text, $prompt_users);

		// Enforce strict JSON output constraint
		$prompt .= "\n\nIMPORTANT: OUTPUT ONLY RAW JSON. Do not use Markdown backticks (```json). Do not include any explanations. The output must be a valid JSON array.";

		$model = get_option('rss_ai_rewriter_prioritization_model', 'gpt-4o-mini');

		// Disable tools for JSON analysis
		$response = $this->client->call_chat($prompt, $model, 1000, '', false);

		if (!$response)
			return false;

		return $this->parse_json_response($response);
	}

	/**
	 * Filter Items By Category (Strict Logic)
	 * 
	 * Rules:
	 * 1. URGENT: Keep ALL.
	 * 2. IMPORTANT: Keep 1 Random.
	 * 3. NORMAL/Others: Discard ALL.
	 * 
	 * @param array $prioritized_items Items with 'category' field.
	 * @return array ['keep' => [], 'discard_ids' => []]
	 */
	public function filter_items_by_category($prioritized_items)
	{
		$keep = array();
		$discard_ids = array();

		$urgent = array();
		$important = array();
		$others = array(); // Normal or undefined

		foreach ($prioritized_items as $item) {
			$cat = isset($item['category']) ? strtoupper(trim($item['category'])) : 'NORMAL';
			$id = isset($item['id']) ? $item['id'] : null;

			if (!$id)
				continue;

			if ($cat === 'URGENT') {
				$urgent[] = $item;
			} else if ($cat === 'IMPORTANT') {
				$important[] = $item;
			} else {
				$others[] = $item;
				$discard_ids[] = $id;
			}
		}

		// 1. Keep ALL Urgent
		$keep = array_merge($keep, $urgent);

		// 2. Keep 1 Random Important (if any)
		if (!empty($important)) {
			$lucky_key = array_rand($important);
			$lucky_one = $important[$lucky_key];
			$keep[] = $lucky_one;

			// Discard the rest of Important
			foreach ($important as $key => $imp_item) {
				if ($key !== $lucky_key) {
					$discard_ids[] = $imp_item['id'];
				}
			}
		}

		return array(
			'keep' => $keep,
			'discard_ids' => $discard_ids
		);
	}

	/**
	 * Generate Featured Image with "Image Agent" Logic
	 * 
	 * Now accepts context (article content) to generate a unique,
	 * content-aware prompt via a dedicated AI Agent step.
	 * 
	 * @param string $title The title of the post.
	 * @param string $context The full content of the post (optional but recommended).
	 * @return int Attachment ID.
	 */
	public function generate_image($title, $context = '')
	{
		// 1. Run the "Visual Director Agent" to get a unique prompt
		$custom_prompt = $this->generate_visual_description_agent($title, $context);

		// 2. Pass to Image Service
		return $this->image_service->generate_featured_image($title, $custom_prompt);
	}

	/**
	 * Visual Director Agent 🎨
	 * 
	 * Analyzes the text and writes a specific prompt for the image generator.
	 * This ensures high variance and relevance.
	 */
	private function generate_visual_description_agent($title, $context)
	{
		$text_to_analyze = !empty($context) ? $context : $title;

		// 1. Get User Style Preference
		$user_style = get_option('rss_ai_rewriter_dalle_prompt', '');
		$style_instruction = "Fotografía editorial moderna, cinemática, realista. 8k resolution."; // Default fallback

		if (!empty($user_style)) {
			// Clean up placeholders if present, though the agent will mainly look at the style keywords
			$user_style = str_replace('{title}', '', $user_style);
			$style_instruction = "BASA EL ESTILO VISUAL (Look & Feel) ESTRICTAMENTE EN ESTA DESCRIPCIÓN: '" . trim($user_style) . "'";
		}

		// Prompt Engineering for the "Visual Director"
		$prompt = "Actúa como un Director de Arte experto. Tu tarea es escribir un prompt detallado (en inglés, max 1000 caracteres) para generar una imagen que ilustre la siguiente noticia.\n\n" .
			"NOTICIA:\n" . substr($text_to_analyze, 0, 800) . "...\n\n" .
			"REGLAS:\n" .
			"1. Describe una escena visual concreta, iluminación, ambiente y composición.\n" .
			"2. ESTILO: " . $style_instruction . "\n" .
			"3. IMPORTANTE: NO incluyas texto, letras, marcas de agua ni logos en la imagen. Solo imagen pura.\n" .
			"4. Creatividad: Evita clichés genéricos. Sé específico con los elementos visuales basados en la noticia.\n" .
			"5. SALIDA: Responde ÚNICAMENTE con el prompt visual en inglés.";

		rss_ai_rewriter_debug_log("Running Visual Agent with Style: " . (empty($user_style) ? 'DEFAULT' : 'USER_DEFINED'), 'ai_image_agent');

		// Use current model but disable tools for speed
		$response = $this->client->call_chat($prompt, $this->model, 400, '', false);

		if ($response) {
			$clean_prompt = $this->clean_markdown($response);
			rss_ai_rewriter_debug_log("Visual Agent Created Prompt: " . substr($clean_prompt, 0, 100) . "...", 'ai_image_agent');
			return $clean_prompt;
		}

		rss_ai_rewriter_debug_log("Visual Agent failed to generate prompt. Fallback to templates.", 'ai_image_agent');
		return ''; // Fallback to service default
	}

	// ============================================================================
	// HELPER METHODS: Provided by TextHelpers trait
	// - parse_json_response($text)
	// - clean_markdown($text)
	// - extract_clean_value($line)
	// - extract_opening_phrase($content)
	// ============================================================================
}