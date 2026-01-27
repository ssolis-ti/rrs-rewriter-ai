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
 * MAPPING:
 * - Used by: includes/class-ai-rewriter.php (Text Generation)
 * - Used by: includes/services/class-ai-image-service.php (Chain-of-Thought for Images)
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
     * @var string Google API Key
     */
    private $google_key;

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
     * @param string $google_key
     */
    public function __construct($openai_key, $xai_key, $google_key = '')
    {
        $this->openai_key = $openai_key;
        $this->xai_key = $xai_key;
        $this->google_key = $google_key;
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
        $transient_key = 'rss_ai_rate_' . md5($prompt . $model);
        if (get_transient($transient_key)) {
            rss_ai_rewriter_debug_log('AI Provider rate limited (Cached)', 'ai_rate_limit');
            return false;
        }

        // 2. Provider Routing
        if (strpos($model, 'gemini') !== false) {
            return $this->call_gemini($prompt, $model, $max_tokens, $system_msg);
        }

        // For OpenAI / xAI (Grok)
        $is_xai = (strpos($model, 'grok') !== false);
        $provider = $is_xai ? 'xai' : 'openai';

        $url = $is_xai ? 'https://api.x.ai/v1/chat/completions' : 'https://api.openai.com/v1/chat/completions';
        $api_key = $is_xai ? $this->xai_key : $this->openai_key;

        // Force Grok models to xAI endpoint if mistakenly routed? 
        // Logic above handles it. But let's log the decision.

        // Debug: Log API call details
        rss_ai_rewriter_debug_log("AI Call: Provider={$provider}, Model={$model}, PromptLen=" . strlen($prompt) . ", MaxTokens={$max_tokens}", 'ai_call_debug');

        if (empty($api_key)) {
            rss_ai_rewriter_debug_log("API key missing for provider: {$provider}", 'ai_error');
            return false;
        }

        // 3. Message Construction
        $messages = array();

        // System message logic
        if (!empty($system_msg)) {
            $messages[] = array('role' => 'system', 'content' => $system_msg);
        }
        $messages[] = array('role' => 'user', 'content' => $prompt);

        // 4. API Request Args
        $body_args = array(
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => (int) $max_tokens,
            'temperature' => 0.7,
        );

        // xAI Specific: Tools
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
            'timeout' => 120,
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

            if ($code == 429) {
                set_transient($transient_key, 1, 60);
            }
            if ($code == 422 && $use_tools && $is_xai) {
                rss_ai_rewriter_debug_log("[GROK_FALLBACK] 422 Error with Tools. Retrying WITHOUT tools...", 'ai_warning');
                return $this->call_chat($prompt, $model, $max_tokens, $system_msg, false);
            }
            return false;
        }

        // 7. Response Parsing
        if (isset($data['choices'][0]['message']['content'])) {
            $content = trim($data['choices'][0]['message']['content']);
            rss_ai_rewriter_debug_log("AI Success: " . str_word_count($content) . " words generated.", 'ai_success');
            return $content;
        }

        rss_ai_rewriter_debug_log("AI Response unexpected format: " . substr($body, 0, 100), 'ai_error');
        return false;
    }

    /**
     * Call Google Gemini API (Text Generation)
     * 
     * Adapter for Google's Generative Language API (v1beta).
     * Handles payload transformation for 'generateContent'.
     * 
     * @since 1.4.8
     * @see https://ai.google.dev/api/rest/v1beta/models/generateContent
     *
     * @param string $prompt
     * @param string $model
     * @param int    $max_tokens
     * @param string $system_msg
     * @return string|false
     */
    private function call_gemini($prompt, $model, $max_tokens, $system_msg = '')
    {
        // Auto-correct model names for stability
        // 'gemini-flash-latest' is an alias often used in UI but not API. Map to standard 'gemini-1.5-flash'.
        // Avoid forcing '001' or '002' unless necessary, as it can cause 404s if strict versions aren't available.
        if ($model === 'gemini-flash-latest') {
            $model = 'gemini-1.5-flash';
        }
        if ($model === 'gemini-pro-latest') {
            $model = 'gemini-1.5-pro';
        }

        $api_key = $this->google_key;
        if (empty($api_key)) {
            rss_ai_rewriter_debug_log("API key missing for provider: Google", 'ai_error');
            return false;
        }

        // Merge system message into prompt if simple (Gemini 1.0) or use systemInstruction (Gemini 1.5)
        // For simplicity and compatibility, we will prepend system message to user prompt for now, 
        // as systemInstruction requires specific API version nuances.
        $full_prompt = (!empty($system_msg) ? $system_msg . "\n\n" : "") . $prompt;

        // URL Structure: https://generativelanguage.googleapis.com/v1beta/models/{MODEL}:generateContent?key={KEY}
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";

        $body_args = array(
            'contents' => array(
                array(
                    'parts' => array(
                        array('text' => $full_prompt)
                    )
                )
            ),
            'generationConfig' => array(
                'temperature' => 0.7,
                'maxOutputTokens' => (int) $max_tokens,
            )
        );

        // Feature: Auto-detect JSON requirement for Gemini 1.5+ models
        if (stripos($full_prompt, 'json') !== false && (strpos($model, '1.5') !== false || strpos($model, 'gemini-2') !== false)) {
            $body_args['generationConfig']['responseMimeType'] = 'application/json';
        }

        rss_ai_rewriter_debug_log("AI Call: Provider=Google, Model={$model}, PromptLen=" . strlen($full_prompt), 'ai_call_debug');

        $args = array(
            'body' => json_encode($body_args),
            'headers' => array('Content-Type' => 'application/json'),
            'timeout' => 60,
            'blocking' => true,
        );

        $response = wp_remote_post($url, $args);

        // Retry logic for 429 (Rate Limit)
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 429) {
            rss_ai_rewriter_debug_log("Gemini 429 Quota Exceeded. Retrying in 3s...", 'ai_warning');
            sleep(3);
            $response = wp_remote_post($url, $args);
        }

        if (is_wp_error($response)) {
            rss_ai_rewriter_debug_log("Gemini Request Error: " . $response->get_error_message(), 'ai_error');
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code != 200) {
            $error_detail = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown error';
            rss_ai_rewriter_debug_log("Gemini API Error ({$code}): {$error_detail}", 'ai_error');

            // Auto-fallback for 404 (Model Not Found)
            if ($code == 404) {
                // Flash Fallback Chain: 1.5-flash -> 1.5-flash-001 -> 1.5-pro
                if ($model === 'gemini-1.5-flash') {
                    rss_ai_rewriter_debug_log("Fallback: gemini-1.5-flash -> gemini-1.5-flash-001", 'ai_warning');
                    return $this->call_gemini($prompt, 'gemini-1.5-flash-001', $max_tokens, $system_msg);
                }
                if ($model === 'gemini-1.5-flash-001') {
                    rss_ai_rewriter_debug_log("Fallback: gemini-1.5-flash-001 -> gemini-1.5-pro", 'ai_warning');
                    return $this->call_gemini($prompt, 'gemini-1.5-pro', $max_tokens, $system_msg);
                }

                // Pro Fallback Chain: 1.5-pro -> 1.5-pro-001
                if ($model === 'gemini-1.5-pro') {
                    rss_ai_rewriter_debug_log("Fallback: gemini-1.5-pro -> gemini-1.5-pro-001", 'ai_warning');
                    return $this->call_gemini($prompt, 'gemini-1.5-pro-001', $max_tokens, $system_msg);
                }
            }

            return false;
        }

        // Parse Gemini Response
        // Structure: candidates[0].content.parts[0].text
        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            $content = trim($data['candidates'][0]['content']['parts'][0]['text']);

            // Clean Markdown JSON if present (common in Gemini 2.0 / Flash)
            if (strpos($content, '```json') !== false) {
                $content = str_replace(array('```json', '```'), '', $content);
            }

            rss_ai_rewriter_debug_log("Gemini Success: " . str_word_count($content) . " words generated.", 'ai_success');
            return $content;
        }

        rss_ai_rewriter_debug_log("Gemini Response unexpected format: " . substr($body, 0, 100), 'ai_error');
        return false;
    }

    /**
     * Call Google Imagen API (Generate Images)
     * 
     * Uses the Vertex AI / AI Studio endpoint for Imagen.
     * Endpoint: https://generativelanguage.googleapis.com/v1beta/models/imagen-3.0-generate-001:predict?key=KEY
     * 
     * @since 1.4.8
     * 
     * @param string $prompt   Image generation prompt.
     * @param string $model    Model ID (e.g. imagen-3.0-generate-001).
     * @return string|false    Base64 image data or false.
     */
    public function call_imagen($prompt, $model = 'imagen-3.0-generate-001')
    {
        // Auto-correct deprecated or alias model names
        // Log error showed 001 is 404. Let's redirect 001 to 002.
        // REMOVED: if ($model === 'imagen-3.0-generate-001') { $model = 'imagen-3.0-generate-002'; }


        $api_key = $this->google_key;
        if (empty($api_key)) {
            rss_ai_rewriter_debug_log("API key missing for provider: Google Ident", 'ai_error');
            return false;
        }

        // Endpoint for AI Studio (Generative Language API)
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:predict?key={$api_key}";

        // Payload for Imagen 3 in AI Studio/Vertex
        $body_args = array(
            'instances' => array(
                array('prompt' => $prompt)
            ),
            'parameters' => array(
                'sampleCount' => 1,
                // 'aspectRatio' => '1:1', // Default
            )
        );

        rss_ai_rewriter_debug_log("Imagen Call: Model={$model}, Prompt=" . substr($prompt, 0, 100) . "...", 'ai_image_debug');

        $args = array(
            'body' => json_encode($body_args),
            'headers' => array('Content-Type' => 'application/json'),
            'timeout' => 90, // Images take time
            'blocking' => true,
        );

        $response = wp_remote_post($url, $args);

        // Retry logic for 429
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 429) {
            rss_ai_rewriter_debug_log("Imagen 429 Quota Exceeded. Retrying in 4s...", 'ai_warning');
            sleep(4);
            $response = wp_remote_post($url, $args);
        }

        if (is_wp_error($response)) {
            rss_ai_rewriter_debug_log("Imagen Request Error: " . $response->get_error_message(), 'ai_image_error');
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        // Debug response if error
        if ($code != 200) {
            $err_msg = isset($data['error']['message']) ? $data['error']['message'] : 'Unknown error';
            rss_ai_rewriter_debug_log("Imagen API Error ({$code}): {$err_msg}", 'ai_image_error');

            // Fallback: If 002 fails (404), try 001. If 001 fails, try 002.
            $fallback_model = '';

            if ($code == 404) {
                if ($model === 'imagen-3.0-generate-002') {
                    $fallback_model = 'imagen-3.0-generate-001';
                } elseif ($model === 'imagen-3.0-generate-001') {
                    $fallback_model = 'imagen-3.0-generate-002';
                }
            }

            if (!empty($fallback_model)) {
                rss_ai_rewriter_debug_log("Fallback: {$model} -> {$fallback_model}", 'ai_warning');

                $fallback_url = "https://generativelanguage.googleapis.com/v1beta/models/{$fallback_model}:predict?key={$api_key}";
                $response = wp_remote_post($fallback_url, $args);
                $code = wp_remote_retrieve_response_code($response);
                $body = wp_remote_retrieve_body($response);
                $data = json_decode($body, true);

                rss_ai_rewriter_debug_log("Fallback Result ({$fallback_model}): Code {$code}", 'ai_image_debug');

                if ($code == 200 && isset($data['predictions'][0]['bytesBase64Encoded'])) {
                    // Success!
                } else {
                    return false;
                }
            } else {
                return false;
            }

            // Re-check code after fallback
            if ($code != 200) {
                return false;
            }
        }

        // Parse Response for Base64 (AI Studio format)
        // Response format usually: { "predictions": [ { "bytesBase64Encoded": "..." } ] }
        if (isset($data['predictions'][0]['bytesBase64Encoded'])) {
            $b64 = $data['predictions'][0]['bytesBase64Encoded'];
            rss_ai_rewriter_debug_log("Imagen Success: Received Base64 image.", 'ai_image_success');
            return $b64;
        }

        // Check for usageMetadata or other failures
        rss_ai_rewriter_debug_log("Imagen unexpected format: " . substr($body, 0, 300), 'ai_image_error');
        return false;
    }

    /**
     * Fetch available models from providers
     * 
     * @param string $provider 'openai', 'xai', or 'google'
     * @param string $type     'text' or 'image' (default: 'text')
     * @return array List of model IDs
     */
    public function fetch_models($provider, $type = 'text')
    {
        $url = '';
        $headers = array();
        $is_google = false;

        switch ($provider) {
            case 'openai':
                if (empty($this->openai_key))
                    return array('error' => 'Missing OpenAI Key');
                $url = 'https://api.openai.com/v1/models';
                $headers['Authorization'] = 'Bearer ' . $this->openai_key;
                break;
            case 'xai':
                if (empty($this->xai_key))
                    return array('error' => 'Missing xAI Key');
                $url = 'https://api.x.ai/v1/models';
                $headers['Authorization'] = 'Bearer ' . $this->xai_key;
                break;
            case 'google':
                if (empty($this->google_key))
                    return array('error' => 'Missing Google Key');
                $url = "https://generativelanguage.googleapis.com/v1beta/models?key=" . $this->google_key;
                $is_google = true;
                break;
            default:
                return array('error' => 'Invalid provider');
        }

        $args = array(
            'headers' => $headers,
            'timeout' => 15
        );

        $response = wp_remote_get($url, $args);

        if (is_wp_error($response)) {
            return array('error' => $response->get_error_message());
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        $models = array();

        if ($is_google) {
            // Google structure: { "models": [ { "name": "models/chat-bison-001", ... } ] }
            if (isset($data['models'])) {
                foreach ($data['models'] as $m) {
                    $id = str_replace('models/', '', $m['name']);

                    // User Request: Validate capabilities via API fields
                    // Note: Google API uses camelCase (supportedOutputModalities)
                    $modalities = isset($m['supportedOutputModalities']) ? $m['supportedOutputModalities'] : array();
                    $methods = isset($m['supportedGenerationMethods']) ? $m['supportedGenerationMethods'] : array();

                    if ($type === 'image') {
                        // Strict filter: Must support IMAGE output
                        // Also check generateContent/predict methods if present to ensure capability
                        $has_image_modality = in_array('IMAGE', $modalities) || in_array('image', $modalities);
                        $has_gen_method = in_array('generateContent', $methods) || in_array('predict', $methods);

                        if ($has_image_modality && $has_gen_method) {
                            $models[] = $id;
                        }
                        // Fallback for older models/Imagen specific if modality field is missing but name implies it
                        elseif (empty($modalities) && strpos($id, 'imagen') !== false) {
                            $models[] = $id;
                        }
                    } else {
                        // Text filter: Must support TEXT output logic
                        // Generally if it's NOT exclusively image, or if it explicitly says TEXT
                        $is_image_only = (count($modalities) === 1 && (in_array('IMAGE', $modalities) || in_array('image', $modalities)));

                        // Allow Gemini AND Gemma models
                        if (!$is_image_only && (strpos($id, 'gemini') !== false || strpos($id, 'gemma') !== false)) {
                            $models[] = $id;
                        }
                    }
                }
            }
        } else {
            // OpenAI/xAI
            if (isset($data['data'])) {
                foreach ($data['data'] as $m) {
                    $id = $m['id'];
                    if ($provider === 'openai' && $type === 'image') {
                        // Filter for DALL-E or GPT-Image
                        if (strpos($id, 'dall-e') !== false || strpos($id, 'gpt-image') !== false) {
                            $models[] = $id;
                        }
                    } elseif ($provider === 'openai' && $type === 'text') {
                        // Exclude image and audio models roughly if possible, or just include gpt/o1
                        if (strpos($id, 'gpt') !== false || strpos($id, 'o1-') !== false || strpos($id, 'text-') !== false) {
                            $models[] = $id;
                        }
                    } else {
                        // Pass everything for others (xAI) or if unknown
                        $models[] = $id;
                    }
                }
            }
        }

        // Sort alphabetically
        sort($models);
        return $models;
    }
}
