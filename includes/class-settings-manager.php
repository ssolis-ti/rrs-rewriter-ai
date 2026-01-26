<?php
/**
 * Settings Manager Class
 *
 * THE SINGLE SOURCE OF TRUTH (SSoT) for plugin configuration and state.
 * Handles all WordPress option CRUD operations with proper sanitization.
 *
 * ARCHITECTURE DESIGN:
 * This class isolates WordPress option management from the UI/AJAX controllers.
 * It follows an "Atomic Update" pattern: sanitizing, validating, and then
 * updating only if values have actually changed.
 *
 * KEY RESPONSIBILITIES:
 * 1. Sanitization: Cleaning up raw input (POST/AJAX).
 * 2. Validation: Ensuring URLs are valid and logic rules (like cron intervals) are respected.
 * 3. Synchronization: Triggering WP-Cron rescheduling when intervals or status changes.
 *
 * SSOT LOGIC: Do not bypass this manager for settings updates.
 * ==========================================================
 *
 * @package    RSS_AI_Rewriter
 * @subpackage Core
 * @since      1.0.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Settings_Manager
 *
 * Centralized settings management with validation and sanitization.
 * All settings operations should flow through this class.
 *
 * @since 1.0.0
 */
class Settings_Manager
{
    /**
     * Standardized save method for all settings tabs.
     *
     * @param array $data Raw input data (usually from $_POST).
     * @param string $tab Context of the update: 'settings' or 'ai-config'.
     * @return array Standardized result object for UI feedback.
     * @return array {
     * @type bool $success Status of the operation.
     * @type array $success_messages User-friendly success notes.
     * @type array $error_messages Specific validation/logic errors.
     * @type bool $updated Whether any option was actually changed.
     * }
     */
    public static function save_settings($data, $tab = 'settings')
    {
        $results = array(
            'success' => true,
            'success_messages' => array(),
            'error_messages' => array(),
            'updated' => false
        );

        if ($tab === 'settings') {
            // Feeds Validation
            if (isset($data['rss_ai_rewriter_feeds'])) {
                $old_feeds = get_option('rss_ai_rewriter_feeds', '');
                $feeds_raw = sanitize_text_field($data['rss_ai_rewriter_feeds']);
                $feed_urls = array_map('trim', explode(',', $feeds_raw));
                $sanitized = array();

                foreach ($feed_urls as $url) {
                    if (!empty($url)) {
                        if (filter_var($url, FILTER_VALIDATE_URL)) {
                            $sanitized[] = esc_url_raw($url);
                        } else {
                            $results['error_messages'][] = sprintf(__('Invalid URL skipped: %s', 'rss-ai-rewriter'), $url);
                        }
                    }
                }

                $new_feeds = implode(', ', $sanitized);
                if ($old_feeds !== $new_feeds) {
                    update_option('rss_ai_rewriter_feeds', $new_feeds);
                    $results['success_messages'][] = __('Feeds updated.', 'rss-ai-rewriter');
                    $results['updated'] = true;
                }
            }

            // API Keys & Simple Options
            $simple_fields = array(
                'rss_ai_rewriter_openai_api_key' => 'OpenAI Key',
                'rss_ai_rewriter_xai_api_key' => 'xAI Key',
                'rss_ai_rewriter_google_api_key' => 'Google Key',
                'rss_ai_rewriter_dalle_api_key' => 'DALL-E Key',
                'rss_ai_rewriter_pexels_api_key' => 'Pexels Key',
                'rss_ai_rewriter_image_provider' => 'Image Provider',
                'rss_ai_rewriter_dalle_model' => 'DALL-E Model',
                'rss_ai_rewriter_google_image_model' => 'Google Image Model',
                'rss_ai_rewriter_post_status' => 'Post Status',
                'rss_ai_rewriter_post_author' => 'Post Author',
                'rss_ai_rewriter_memory_depth' => 'Memory Depth',
                'rss_ai_rewriter_daily_time' => 'Daily Publish Time',
                'rss_ai_rewriter_max_daily_posts' => 'Max Daily Posts',
                'rss_ai_rewriter_min_score' => 'Min Score Threshold',
            );

            foreach ($simple_fields as $opt => $label) {
                if (isset($data[$opt])) {
                    $old = get_option($opt, '');
                    // wp_unslash is critical here to remove slashes added by WP for POST data
                    $raw = wp_unslash($data[$opt]);
                    $new = trim(sanitize_text_field($raw));

                    // Debug logging for API keys
                    if (strpos($opt, 'api_key') !== false && !empty($new)) {
                        $masked = substr($new, 0, 4) . '...' . substr($new, -4) . ' (' . strlen($new) . ' chars)';
                        rss_ai_rewriter_debug_log("Saving {$label}: {$masked}", 'settings_api_key');
                    }

                    if ($old !== $new) {
                        update_option($opt, $new);
                        $results['success_messages'][] = sprintf(__('%s updated.', 'rss-ai-rewriter'), $label);
                        $results['updated'] = true;
                    }
                }
            }

            // Checkboxes (Moved BEFORE Cron Logic to ensure 'enabled' status is up to date)
            $checkboxes = array(
                'rss_ai_rewriter_featured_image',
                'rss_ai_rewriter_enable_memory',
                'rss_ai_rewriter_daily_auto',
                'rss_ai_rewriter_auto_discard',
                'rss_ai_rewriter_enabled', // Added explicit enabled check here just in case, though usually manual
            );
            // Wait, 'rss_ai_rewriter_enabled' wasn't in the original array?
            // Let's check the original code again.
            // Original array: 'featured_image', 'enable_memory', 'daily_auto', 'auto_discard'.
            // 'rss_ai_rewriter_enabled' is NOT in the array?
            // Ah, looking at lines 141-146... IT IS NOT!
            // Where is 'rss_ai_rewriter_enabled' updated? 
            // It seems it was MISSING from the Update loop?
            // If it's missing, it never updates?
            // User said "Save settings to activate".
            // Let's look closer at line 141.
            /*
            $checkboxes = array(
                'rss_ai_rewriter_featured_image',
                'rss_ai_rewriter_enable_memory',
                'rss_ai_rewriter_daily_auto',
                'rss_ai_rewriter_auto_discard',
            );
            */
            // Yes, 'rss_ai_rewriter_enabled' is MISSING.
            // So enabling the plugin via checkbox DOES NOTHING?
            // That explains why it's not scheduled.

            // Fix 1: Add 'rss_ai_rewriter_enabled' to checkboxes array.
            // Fix 2: Move the block up.

            $checkboxes = array(
                'rss_ai_rewriter_featured_image',
                'rss_ai_rewriter_enable_memory',
                'rss_ai_rewriter_daily_auto',
                'rss_ai_rewriter_auto_discard',
                'rss_ai_rewriter_enabled',
            );
            foreach ($checkboxes as $opt) {
                $old = get_option($opt, 0);
                $new = isset($data[$opt]) ? 1 : 0;

                // Special debugging for enabled switch
                if ($opt === 'rss_ai_rewriter_enabled' && $old != $new) {
                    rss_ai_rewriter_debug_log("Main Plugin Status Changed: " . ($new ? 'ENABLED' : 'DISABLED'), 'settings_save');
                }

                if ($old != $new) {
                    update_option($opt, $new);
                    $results['updated'] = true;
                }
            }

            // Cron Interval logic
            if (isset($data['rss_ai_rewriter_cron_interval'])) {
                $interval = sanitize_text_field(wp_unslash($data['rss_ai_rewriter_cron_interval']));
                $old_interval = get_option('rss_ai_rewriter_cron_interval', 'hourly');

                // Force rescheduling if we just enabled the plugin, even if interval didn't change
                $just_enabled = (isset($data['rss_ai_rewriter_enabled']) && !get_option('rss_ai_rewriter_enabled', 0));
                // Wait, get_option returns NEW value if we updated it above? Yes.
                $is_enabled = get_option('rss_ai_rewriter_enabled', 0);

                if ($interval !== $old_interval || $is_enabled) { // Logic check: If enabled, ensure schedule exists
                    update_option('rss_ai_rewriter_cron_interval', $interval);

                    // Always clear first to be safe
                    wp_clear_scheduled_hook('rss_ai_cron');

                    if ($is_enabled) {
                        if (!wp_next_scheduled('rss_ai_cron')) {
                            wp_schedule_event(time(), $interval, 'rss_ai_cron');
                            rss_ai_rewriter_debug_log("Cron Scheduled: $interval", 'cron_setup');
                        }
                    }
                    if ($interval !== $old_interval) {
                        $results['success_messages'][] = __('Cron interval changed.', 'rss-ai-rewriter');
                        $results['updated'] = true;
                    }
                }
            }

            // CRON RESCHEDULING LOGIC (Runs ALWAYS if enabled, to catch time changes)
            $daily_auto_enabled = isset($data['rss_ai_rewriter_daily_auto']) ? 1 : 0;
            $old_daily_auto_enabled = get_option('rss_ai_rewriter_daily_auto', 0);

            $new_time = isset($data['rss_ai_rewriter_daily_time']) ? sanitize_text_field($data['rss_ai_rewriter_daily_time']) : '09:00';
            $old_time = get_option('rss_ai_rewriter_daily_time', '09:00');

            // If Time Changed OR Enabled Status Changed
            if ($daily_auto_enabled && ($daily_auto_enabled != $old_daily_auto_enabled || $new_time !== $old_time)) {

                // Save new time first
                update_option('rss_ai_rewriter_daily_time', $new_time);

                // Clear old schedule
                wp_clear_scheduled_hook('rss_ai_daily_publish_event');

                // Schedule new
                $timezone = wp_timezone();
                $today = new DateTime('today ' . $new_time, $timezone);
                $timestamp = $today->getTimestamp();

                // If passed, move to tomorrow
                if ($timestamp < time()) {
                    $timestamp = strtotime('+1 day', $timestamp);
                }

                wp_schedule_event($timestamp, 'daily', 'rss_ai_daily_publish_event');

                // Debug Log
                $server_time = date('Y-m-d H:i:s');
                $scheduled_time = date('Y-m-d H:i:s', $timestamp);
                rss_ai_rewriter_debug_log("Cron Updated. Server Time: $server_time | Scheduled for: $scheduled_time", 'cron_setup');

            } elseif (!$daily_auto_enabled && $old_daily_auto_enabled) {
                // If disabled, clear hook
                wp_clear_scheduled_hook('rss_ai_daily_publish_event');
                rss_ai_rewriter_debug_log("Daily cron DISABLED.", 'cron_setup');
            }

            // Category
            if (isset($data['rss_ai_rewriter_category'])) {
                $cat = intval($data['rss_ai_rewriter_category']);
                if ($cat > 0) {
                    update_option('rss_ai_rewriter_category', $cat);
                    $results['updated'] = true;
                }
            }
        }

        if ($tab === 'ai-config') {
            $prompt_fields = array(
                'rss_ai_rewriter_rewrite_title_prompt',
                'rss_ai_rewriter_rewrite_content_prompt',
                'rss_ai_rewriter_generate_meta_prompt',
                'rss_ai_rewriter_extract_tags_prompt',
                'rss_ai_rewriter_dalle_prompt',
                'rss_ai_rewriter_prioritization_prompt',
                'rss_ai_rewriter_model',
                'rss_ai_rewriter_prioritization_model'
            );
            foreach ($prompt_fields as $field) {
                if (isset($data[$field])) {
                    $old = get_option($field, '');
                    /**
                     * BACKSLASH HELL PREVENTION
                     * We use wp_unslash to remove slashes automatically added by WordPress to $_POST.
                     * We then sanitize the content.
                     */
                    $raw_value = wp_unslash($data[$field]);
                    $new = sanitize_textarea_field($raw_value);

                    if ($old !== $new) {
                        update_option($field, $new);
                        $results['updated'] = true;
                    }
                }
            }
            if ($results['updated']) {
                $results['success_messages'][] = __('AI configuration updated.', 'rss-ai-rewriter');
            }

            // Grok Checkboxes (Also handled here because they appear in this tab)
            $grok_checkboxes = array(
                'rss_ai_rewriter_grok_web_search',
                'rss_ai_rewriter_grok_x_search'
            );
            foreach ($grok_checkboxes as $opt) {
                // Determine old value
                $old = get_option($opt, 0);

                // Determine new value:
                // If the field is present, value is 1.
                // If it is NOT present, we must be careful. 
                // Checkboxes are only sent if checked. 
                // BUT, how do we know if we submitted the form and uncheck it?
                // Usually we check for a hidden field or another field in the same form.
                // We know 'rss_ai_rewriter_model' is always in this form.
                if (isset($data['rss_ai_rewriter_model'])) {
                    $new = isset($data[$opt]) ? 1 : 0;
                    if ($old != $new) {
                        update_option($opt, $new);
                        $results['updated'] = true;
                        // Add specific message if needed, or rely on generic method
                    }
                }
            }
        }

        return $results;
    }
}