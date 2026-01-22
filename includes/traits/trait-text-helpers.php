<?php
/**
 * Text Helpers Trait
 *
 * Provides utility methods for text processing and parsing.
 * Used by AI_Rewriter and potentially other classes that need
 * to clean, parse, or extract data from AI responses.
 *
 * METHODS:
 * - parse_json_response(): Parse JSON from AI output (handles markdown wrapping)
 * - clean_markdown(): Remove markdown formatting from text
 * - extract_clean_value(): Clean SEO meta values from labels
 * - extract_opening_phrase(): Get first sentence from content
 *
 * USAGE:
 * ```php
 * class MyClass {
 *     use TextHelpers;
 * }
 * ```
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Traits
 * @since      1.2.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Trait TextHelpers
 *
 * Common text processing utilities for AI response handling.
 *
 * @since 1.2.0
 */
trait TextHelpers
{
    /**
     * Parse JSON from AI response.
     *
     * Handles common issues like markdown code blocks wrapping JSON,
     * and extracts array content even when surrounded by other text.
     *
     * @param string $text Raw AI response text.
     * @return array|false Parsed array or false on failure.
     */
    private function parse_json_response($text)
    {
        // 1. Remove markdown code block wrappers
        $text = preg_replace('/^```json\s*|```$/', '', trim($text));

        // 2. Extract JSON block [ ... ]
        $start = strpos($text, '[');
        $end = strrpos($text, ']');

        if ($start !== false && $end !== false) {
            $text = substr($text, $start, ($end - $start) + 1);
        }

        // Attempt 1: Standard Decode
        $data = json_decode($text, true);

        if (json_last_error() === JSON_ERROR_NONE) {
            return $data;
        }

        // Attempt 2: Sanitize Control Characters
        // Replaces control codes (newlines, tabs, etc) with space.
        // This fixes "Control character error" while preserving structure.
        $text_clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text);
        $data = json_decode($text_clean, true);

        if (json_last_error() === JSON_ERROR_NONE) {
            rss_ai_rewriter_debug_log("JSON Auto-Recovered (Control Chars fixed)", 'ai_success');
            return $data;
        }

        // Attempt 3: Encoding Fix
        $text_clean = mb_convert_encoding($text_clean, 'UTF-8', 'UTF-8');
        $data = json_decode($text_clean, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $error_msg = json_last_error_msg();
            $snippet = substr($text, 0, 500);
            rss_ai_rewriter_debug_log("JSON Fatal Error: $error_msg | Snippet: " . $snippet, 'ai_error');
            return false;
        }

        rss_ai_rewriter_debug_log("JSON Recovered via Encoding Fix", 'ai_success');
        return $data;
    }

    /**
     * Clean markdown formatting from text.
     *
     * Removes headers, bold, italic, code blocks, and horizontal rules.
     * Useful for displaying clean text in WordPress contexts.
     *
     * @param string $text Text with markdown formatting.
     * @return string Clean text without markdown.
     */
    private function clean_markdown($text)
    {
        // Remove headers (# ## ###)
        $text = preg_replace('/^#+\s*/m', '', $text);
        // Remove bold (**text**)
        $text = preg_replace('/\*\*([^*]+)\*\*/', '$1', $text);
        // Remove italic (*text*)
        $text = preg_replace('/\*([^*]+)\*/', '$1', $text);
        // Remove code blocks (```lang)
        $text = preg_replace('/```[a-z]*\n?/', '', $text);
        // Remove inline code (`text`)
        $text = preg_replace('/`([^`]+)`/', '$1', $text);
        // Remove horizontal rules (---, ***, ___)
        $text = preg_replace('/^[-*_]{3,}$/m', '', $text);

        return trim($text);
    }

    /**
     * Extract clean value from SEO meta labels.
     *
     * Removes common prefixes like "SEO Meta Title:", "Description:",
     * character count hints, and surrounding quotes.
     *
     * @param string $line Line with label prefix.
     * @return string Clean value without labels.
     */
    private function extract_clean_value($line)
    {
        // Remove "SEO Meta Title:" or "Meta Description:" prefixes
        $line = preg_replace('/^(SEO )?Meta (Title|Description):?\s*/i', '', $line);
        // Remove "Title:" or "Description:" prefixes
        $line = preg_replace('/^(Title|Description):?\s*/i', '', $line);
        // Remove character count hints like "(max 60 chars)"
        $line = preg_replace('/\(max \d+ chars\):?/i', '', $line);

        // Remove surrounding quotes (various types)
        return trim($line, '"\'\'');
    }

    /**
     * Extract opening phrase/hook from content.
     *
     * Gets the first complete sentence (20-100 chars ending in .!?)
     * from the content. Used for anti-repetition memory.
     *
     * @param string $content HTML or plain text content.
     * @return string First sentence or empty string.
     */
    private function extract_opening_phrase($content)
    {
        // Match first sentence between 20-100 chars ending with punctuation
        if (preg_match('/^(.{20,100}?[.!?])/', strip_tags($content), $matches)) {
            return trim($matches[1]);
        }
        return '';
    }
}
