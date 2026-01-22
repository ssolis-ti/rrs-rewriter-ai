<?php
/**
 * AI Memory Class - Enhanced Anti-Repetition System
 *
 * Implements an advanced memory system to prevent AI from generating
 * repetitive content across multiple runs. Stores and manages context
 * about recently generated titles, expressions, geographic regions,
 * and writing hooks.
 *
 * MEMORY TYPES:
 * - Recent Titles: Full titles of recently published posts
 * - Expressions: Common phrases and patterns to avoid
 * - Regions: Geographic locations recently mentioned
 * - Hooks: Opening lines and writing patterns used
 *
 * STORAGE: Uses WordPress options API with automatic cleanup.
 *
 * NOTE: Memory is provided to AI prompts as context to guide
 * more varied and creative output.
 *
 * @package    RSS_AI_Rewriter
 * @subpackage AI
 * @since      1.0.0
 * @author     SaiberAysen
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class AI_Memory
 *
 * Manages AI context memory for anti-repetition.
 *
 * @since 1.0.0
 */
class AI_Memory
{
    /**
     * Option name for persistent storage.
     */
    const OPTION_NAME = 'rss_ai_rewriter_enhanced_memory';

    /**
     * Limits for each category (FIFO rotation)
     */
    const MAX_TITLES = 12;
    const MAX_EXPRESSIONS = 15;
    const MAX_REGIONS = 4;
    const MAX_HOOKS = 8;

    /**
     * Available regions for rotation
     */
    const REGIONS = array('México', 'Chile', 'Argentina', 'Colombia', 'Perú', 'Venezuela', 'Spanglish');

    /**
     * Get the memory structure with defaults.
     */
    private static function get_memory()
    {
        $default = array(
            'titles' => array(),
            'expressions' => array(),
            'regions' => array(),
            'hooks_used' => array(),
            'last_updated' => ''
        );

        // Migrate old format if exists
        $old_memory = get_option('rss_ai_rewriter_recent_memory', null);
        if ($old_memory !== null && is_array($old_memory) && !isset($old_memory['titles'])) {
            // Old format was flat array, migrate to new structure
            $default['titles'] = array_slice($old_memory, 0, self::MAX_TITLES);
            delete_option('rss_ai_rewriter_recent_memory');
            update_option(self::OPTION_NAME, $default);
            rss_ai_rewriter_debug_log('Memory migrated from old format', 'ai_memory');
        }

        return get_option(self::OPTION_NAME, $default);
    }

    /**
     * Save memory to database.
     */
    private static function save_memory($memory)
    {
        $memory['last_updated'] = current_time('mysql');
        update_option(self::OPTION_NAME, $memory, false);
    }

    /**
     * Add a title to memory with FIFO rotation.
     */
    public static function add_title($title)
    {
        if (empty($title))
            return;

        $memory = self::get_memory();
        $clean_title = sanitize_text_field($title);

        // Avoid duplicates
        if (in_array($clean_title, $memory['titles']))
            return;

        // FIFO: Add to beginning
        array_unshift($memory['titles'], $clean_title);

        // Rotate if exceeds limit
        if (count($memory['titles']) > self::MAX_TITLES) {
            array_pop($memory['titles']);
        }

        self::save_memory($memory);
        rss_ai_rewriter_debug_log('Title added to memory: ' . substr($clean_title, 0, 50) . '...', 'ai_memory');
    }

    /**
     * Add an expression to memory.
     */
    public static function add_expression($expression)
    {
        if (empty($expression) || strlen($expression) < 5)
            return;

        $memory = self::get_memory();
        $clean = sanitize_text_field($expression);

        if (in_array($clean, $memory['expressions']))
            return;

        array_unshift($memory['expressions'], $clean);
        if (count($memory['expressions']) > self::MAX_EXPRESSIONS) {
            array_pop($memory['expressions']);
        }

        self::save_memory($memory);
    }

    /**
     * Add a region to memory.
     */
    public static function add_region($region)
    {
        if (empty($region))
            return;

        $memory = self::get_memory();

        // Only track last few regions (for rotation)
        if (in_array($region, $memory['regions'])) {
            // Move to front
            $memory['regions'] = array_diff($memory['regions'], array($region));
            array_unshift($memory['regions'], $region);
        } else {
            array_unshift($memory['regions'], $region);
        }

        if (count($memory['regions']) > self::MAX_REGIONS) {
            array_pop($memory['regions']);
        }

        self::save_memory($memory);
    }

    /**
     * Add a hook/opening to memory.
     */
    public static function add_hook($hook)
    {
        if (empty($hook) || strlen($hook) < 10)
            return;

        $memory = self::get_memory();
        $clean = sanitize_text_field(substr($hook, 0, 80));

        if (in_array($clean, $memory['hooks_used']))
            return;

        array_unshift($memory['hooks_used'], $clean);
        if (count($memory['hooks_used']) > self::MAX_HOOKS) {
            array_pop($memory['hooks_used']);
        }

        self::save_memory($memory);
    }

    /**
     * Get the next suggested region (rotation).
     */
    public static function get_suggested_region()
    {
        $memory = self::get_memory();
        $used = $memory['regions'];

        // Find a region not recently used
        foreach (self::REGIONS as $region) {
            if (!in_array($region, $used)) {
                return $region;
            }
        }

        // All used, return least recently used (last in array)
        $all_regions = self::REGIONS;
        return end($all_regions);
    }

    /**
     * Extract expressions from generated content.
     */
    public static function extract_and_save_expressions($content)
    {
        if (empty($content))
            return;

        // Common Latin American expressions to detect
        $patterns = [
            '/¡[^!]+!/u',                          // Exclamations
            '/\b(órale|chévere|bacán|brutal|qué onda|no mames|está cañón|chido|pana|parcero)\b/iu',
            '/"[^"]{10,50}"/u',                    // Quoted phrases
        ];

        $found = array();
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $content, $matches)) {
                foreach ($matches[0] as $match) {
                    $clean = trim($match, '¡!"');
                    if (strlen($clean) >= 5 && strlen($clean) <= 50) {
                        $found[] = $clean;
                    }
                }
            }
        }

        // Save up to 3 expressions per content
        $found = array_unique($found);
        $found = array_slice($found, 0, 3);

        foreach ($found as $expr) {
            self::add_expression($expr);
        }

        if (count($found) > 0) {
            rss_ai_rewriter_debug_log('Extracted ' . count($found) . ' expressions from content', 'ai_memory');
        }
    }

    /**
     * Extract opening hook from content.
     */
    public static function extract_and_save_hook($content)
    {
        if (empty($content))
            return;

        // Get first sentence (up to 100 chars)
        $text = strip_tags($content);
        if (preg_match('/^(.{15,100}?[.!?])/u', $text, $matches)) {
            self::add_hook(trim($matches[1]));
        }
    }

    /**
     * Get the formatted anti-repetition context for prompts.
     * Optimized for ~300-400 tokens.
     */
    public static function get_memory_context()
    {
        $memory = self::get_memory();

        $has_titles = !empty($memory['titles']);
        $has_expressions = !empty($memory['expressions']);
        $has_hooks = !empty($memory['hooks_used']);

        if (!$has_titles && !$has_expressions && !$has_hooks) {
            return '';
        }

        $context = "\n--- [ANTI-REPETITION & VARIETY CONTEXT] ---\n";

        // Titles section
        if ($has_titles) {
            $context .= "TÍTULOS RECIENTES (NO usar estructuras similares):\n";
            foreach (array_slice($memory['titles'], 0, 8) as $title) {
                $context .= "• " . $title . "\n";
            }
        }

        // Expressions section
        if ($has_expressions) {
            $context .= "\nEXPRESIONES USADAS (variar obligatoriamente):\n";
            $context .= "• " . implode(" • ", array_slice($memory['expressions'], 0, 10)) . "\n";
        }

        // Hooks section
        if ($has_hooks) {
            $context .= "\nGANCHOS/HOOKS PROHIBIDOS (usar estructura diferente):\n";
            foreach (array_slice($memory['hooks_used'], 0, 5) as $hook) {
                $context .= "× " . $hook . "\n";
            }
        }

        // Suggested region
        $suggested = self::get_suggested_region();
        $context .= "\nESTILO REGIONAL SUGERIDO: {$suggested}\n";

        $context .= "--- [FIN CONTEXTO ANTI-REPETICIÓN] ---\n";
        $context .= "REGLA: Crear contenido FRESCO. Nunca repetir frases, ganchos ni patrones de arriba.\n";

        return $context;
    }

    /**
     * Legacy method for backward compatibility.
     */
    public static function add_to_memory($title)
    {
        // Check if it's a hook (starts with OPENING:)
        if (strpos($title, 'OPENING:') === 0) {
            $hook = trim(substr($title, 8));
            self::add_hook($hook);
        } else {
            self::add_title($title);
        }
    }

    /**
     * Clears all memory.
     */
    public static function clear_memory()
    {
        delete_option(self::OPTION_NAME);
        delete_option('rss_ai_rewriter_recent_memory'); // Also clear old format
        rss_ai_rewriter_debug_log('AI Memory cleared completely', 'ai_memory');
    }

    /**
     * Get memory stats for debugging.
     */
    public static function get_stats()
    {
        $memory = self::get_memory();
        return array(
            'titles' => count($memory['titles']),
            'expressions' => count($memory['expressions']),
            'regions' => count($memory['regions']),
            'hooks' => count($memory['hooks_used']),
            'last_updated' => $memory['last_updated'] ?: 'never'
        );
    }

    /**
     * Log memory stats for debugging.
     */
    public static function log_stats()
    {
        $stats = self::get_stats();
        rss_ai_rewriter_debug_log(
            "Memory Stats - Titles: {$stats['titles']}, Expressions: {$stats['expressions']}, Regions: {$stats['regions']}, Hooks: {$stats['hooks']}",
            'ai_memory_stats'
        );
    }
}
