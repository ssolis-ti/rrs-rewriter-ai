<?php
/**
 * AI Client Service Class
 *
 * Low-level HTTP communication layer for AI providers.
 * Handles raw API requests, error handling, retries, and response parsing.
 *
 * SUPPORTED PROVIDERS:
 * - xAI (Grok): Primary provider for text generation
 *   - Supports web_search and x_search tools
 *   - Uses grok-4-1-fast-reasoning model
 *
 * FEATURES:
 * - Rate limiting protection with transient caching
 * - Automatic retry on 422 errors (tool context issues)
 * - Configurable timeouts for long-running requests
 * - Debug logging for all API calls
 *
 * NOTE: OpenAI models have been deprecated for text tasks.
 * Only xAI/Grok is used for text generation as per user request.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Services
 * @since      1.0.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AI_Client
 *
 * HTTP client for AI provider communication.
 *
 * @since 1.0.0
 */
class AI_Client
{
    /**
     * @var string OpenAI API Key
     */
    private $openai_key;

    /**
     * @var string xAI API Key
     */
    private $xai_key;

    /**
     * Constructor
     * 
     * @param string $openai_key
     * @param string $xai_key
     */
    public function __construct($openai_key, $xai_key)
    {
        $this->openai_key = $openai_key;
        $this->xai_key = $xai_key;
    }

    /**
     * Execute a Chat Completion request
     * 
     * @param string $prompt       The main user prompt.
     * @param string $model        Model identifier (e.g. gpt-4o, grok-2).
     * @param int    $max_tokens   Token limit.
     * @param string $system_msg   Optional system/memory context.
     * @param bool   $use_tools    Whether to enable Grok tools (web_search, x_search). Default true.
     * @return string|false        Response text or false on failure.
     */
    public function call_chat($prompt, $model, $max_tokens, $system_msg = '', $use_tools = true)
    {
        // 1. Rate Limiting Check
        $transient_key = 'rss_ai_openai_rate_' . md5($prompt);
        if (get_transient($transient_key)) {
            rss_ai_rewriter_debug_log('AI Provider rate limited (Cached)', 'ai_rate_limit');
            return false;
        }

        // 2. Provider Routing - ENFORCED: xAI (Grok) Only for Text
        // User Request: "Solo deja grok (para text)" - OpenAI removed for text tasks.
        $provider = 'xai';
        $url = 'https://api.x.ai/v1/chat/completions';
        $api_key = $this->xai_key;
        $is_xai = true; // For Grok logic below

        // Ensure we are using a Grok model
        if (strpos($model, 'grok') === false) {
            rss_ai_rewriter_debug_log("Warning: Non-Grok model '{$model}' requested. Forcing 'grok-4-1-fast-reasoning'", 'ai_warning');
            $model = 'grok-4-1-fast-reasoning';
        }

        // Debug: Log API call details
        rss_ai_rewriter_debug_log("AI Call: Provider={$provider}, Model={$model}, PromptLen=" . strlen($prompt) . ", MaxTokens={$max_tokens}, UseTools=" . ($use_tools ? 'yes' : 'no'), 'ai_call_debug');

        if (empty($api_key)) {
            rss_ai_rewriter_debug_log("API key missing for provider: {$provider}", 'ai_error');
            return false;
        }

        // 3. Message Construction (Stateless - no threading/memory)
        $messages = array();

        // Handle System Message if provided (e.g. strict rules)
        if (!empty($system_msg)) {
            // Prepend system message to prompt for consistency across providers
            $prompt = $system_msg . "\n\n" . $prompt;
        }

        $messages[] = array('role' => 'user', 'content' => $prompt);

        // 4. API Request Args
        $body_args = array(
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => (int) $max_tokens,
            'temperature' => 0.7,
        );

        // xAI Specific: Tools (only if enabled)
        if ($is_xai === true && $use_tools === true) {
            $grok_web = get_option('rss_ai_rewriter_grok_web_search', 0);
            $grok_x = get_option('rss_ai_rewriter_grok_x_search', 0);

            if ($grok_web || $grok_x) {
                $tools = array();
                if ($grok_web)
                    $tools[] = array("type" => "web_search");
                if ($grok_x)
                    $tools[] = array("type" => "x_search");
                $body_args['tools'] = $tools;
            }
        }

        $args = array(
            'body' => json_encode($body_args),
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
            ),
            'timeout' => 120, // 2 minutes timeout for detailed reasoning
            'blocking' => true,
        );

        // 5. Execute Request
        $valid_codes = array(200);
        $response = wp_remote_post($url, $args);

        if (is_wp_error($response)) {
            $error_msg = $response->get_error_message();
            rss_ai_rewriter_debug_log("AI Request Error: {$error_msg}", 'ai_error');
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // 6. Error Handling
        if (!in_array($code, $valid_codes)) {
            $error_detail = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown error';
            rss_ai_rewriter_debug_log("AI API Error ({$code}): {$error_detail}", 'ai_error');

            // Handle Rate Limits (429)
            if ($code == 429) {
                set_transient($transient_key, 1, 60); // Cache failure for 1 minute
            }

            // Handle Unprocessable Entity (422) - Often caused by Tools with large context or wrong model
            if ($code == 422 && $use_tools) {
                rss_ai_rewriter_debug_log("[GROK_FALLBACK] 422 Error with Tools. Retrying WITHOUT tools...", 'ai_warning');
                return $this->call_chat($prompt, $model, $max_tokens, $system_msg, false); // Retry with tools disabled
            }

            return false;
        }

        // 7. Response Parsing
        if (isset($data['choices'][0]['message']['content'])) {
            $content = trim($data['choices'][0]['message']['content']);
            // Log success stats
            rss_ai_rewriter_debug_log("AI Success: " . str_word_count($content) . " words generated.", 'ai_success');
            return $content;
        }

        rss_ai_rewriter_debug_log("AI Response unexpected format: " . substr($body, 0, 100), 'ai_error');
        return false;
    }
}
