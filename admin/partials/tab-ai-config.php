<?php
/**
 * Partial: AI Configuration Tab
 *
 * CONTEXT: Loaded inside admin-dashboard.php.
 * HANDLES: Prompts, models (OpenAI/Grok) and prioritization parameters.
 *
 * @package RSS_AI_Rewriter
 */

if (!defined('ABSPATH')) {
    exit;
}

$clean_prompt = function ($opt_name, $default = '') {
    $val = get_option($opt_name, $default);
    // If the data is polluted with multiple slashes, clean it recursively
    while (strpos($val, '\\\\') !== false) {
        $val = stripslashes($val);
    }
    // Final pass to ensure single quotes/double quotes are clean
    return stripslashes($val);
};

$rewrite_title_prompt = $clean_prompt('rss_ai_rewriter_rewrite_title_prompt', 'Rewrite the following title to be SEO-optimized and clickbait-y: "{title}"');
$rewrite_content_prompt = $clean_prompt('rss_ai_rewriter_rewrite_content_prompt', 'Paraphrase the following content naturally, keep all facts, and improve the flow: "{content}"');
$generate_meta_prompt = $clean_prompt('rss_ai_rewriter_generate_meta_prompt', 'Generate an SEO meta title and description for the following content: "{content}"');
$extract_tags_prompt = $clean_prompt('rss_ai_rewriter_extract_tags_prompt', 'Extract 5-10 relevant tags from the following content: "{content}"');
$dalle_prompt = $clean_prompt('rss_ai_rewriter_dalle_prompt', 'Generate an image for: {title}');
$prioritization_prompt = $clean_prompt('rss_ai_rewriter_prioritization_prompt', '');

$ai_config_style = ($tab === 'ai-config') ? 'display:block;' : 'display:none;';
?>
<div class="rss-ai-tab-content" data-tab="ai-config" style="<?php echo esc_attr($ai_config_style); ?>">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ai-config-form">
        <?php wp_nonce_field('rss_ai_rewriter_settings', 'rss_ai_rewriter_nonce'); ?>
        <input type="hidden" name="action" value="rss_ai_rewriter_save_settings">
        <input type="hidden" name="tab" value="ai-config">

        <table class="form-table">
            <tr>
                <th colspan="2">
                    <h3>
                        <?php esc_html_e('AI Model Selection', 'rss-ai-rewriter'); ?>
                    </h3>
                </th>
            </tr>

            <?php
            // Initial dynamic load attempt or fallback
            $current_main_model = get_option('rss_ai_rewriter_model', 'gpt-4o-mini');
            $current_prior_model = get_option('rss_ai_rewriter_prioritization_model', 'gpt-4o-mini');

            // Standard curated list for fallback/initial view
            $known_models = array(
                'OpenAI' => array('gpt-4o', 'gpt-4o-mini', 'gpt-4-turbo'),
                'xAI (Grok)' => array('grok-beta', 'grok-4-1-fast-reasoning', 'grok-4-1-fast-non-reasoning'),
                'Google (Gemini)' => array('gemini-1.5-flash', 'gemini-1.5-pro', 'gemini-2.0-flash-exp'),
            );
            ?>

            <?php foreach (array('model' => 'Main Writing Model', 'prioritization_model' => 'Prioritization Model') as $opt => $label): ?>
                <?php $current_val = get_option('rss_ai_rewriter_' . $opt, 'gpt-4o-mini'); ?>
                <tr class="model-selector-row">
                    <th scope="row">
                        <?php echo esc_html(__($label, 'rss-ai-rewriter')); ?>
                    </th>
                    <td>
                        <div style="display: flex; gap: 10px; align-items: center;">
                            <select name="rss_ai_rewriter_<?php echo esc_attr($opt); ?>" class="rss-ai-model-select"
                                style="min-width: 300px;">
                                <!-- Curated / Cached Models -->
                                <option value="<?php echo esc_attr($current_val); ?>" selected>
                                    <?php echo esc_html($current_val); ?> (Current)
                                </option>
                                <?php foreach ($known_models as $group => $models): ?>
                                    <optgroup label="<?php echo esc_attr($group); ?>">
                                        <?php foreach ($models as $m): ?>
                                            <?php if ($m !== $current_val): ?>
                                                <option value="<?php echo esc_attr($m); ?>">
                                                    <?php echo esc_html($m); ?>
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>

                            <button type="button" class="button button-secondary rss-ai-refresh-models"
                                title="Fetch latest models from APIs">
                                🔄 Refresh
                            </button>
                        </div>
                        <p class="description">
                            <?php
                            if ($opt === 'model') {
                                echo esc_html(__('Model used for rewriting content. Click Refresh to fetch real-time lists from providers.', 'rss-ai-rewriter'));
                            } else {
                                echo esc_html(__('Model used for analysis/scoring. Use "mini" or "flash" models to save money.', 'rss-ai-rewriter'));
                            }
                            ?>
                        </p>
                    </td>
                </tr>
            <?php endforeach; ?>

            <script>
                jQuery(document).ready(function ($) {
                    $('.rss-ai-refresh-models').on('click', function () {
                        var btn = $(this);
                        var selects = $('.rss-ai-model-select');

                        if (btn.prop('disabled')) return;

                        btn.prop('disabled', true).text('⏳ Fetching...');

                        // We need to fetch from all 3 providers potentially
                        var providers = ['openai', 'xai', 'google'];
                        var allModels = {};
                        var completed = 0;

                        providers.forEach(function (provider) {
                            $.post(ajaxurl, {
                                action: 'rss_ai_fetch_models',
                                provider: provider,
                                nonce: '<?php echo wp_create_nonce("rss_ai_rewriter_settings"); ?>' // Should use localized nonce ideally
                            }, function (response) {
                                if (response.success) {
                                    allModels[provider] = response.data.models;
                                } else {
                                    console.warn('Failed to fetch ' + provider + ': ' + response.data.message);
                                }
                            }).always(function () {
                                completed++;
                                if (completed === providers.length) {
                                    rebuildSelectors(allModels);
                                    btn.prop('disabled', false).text('🔄 Refresh');
                                }
                            });
                        });

                        function rebuildSelectors(modelsData) {
                            selects.each(function () {
                                var select = $(this);
                                var currentVal = select.val();
                                select.empty();

                                // Re-add user's current choice first if desired, or just build groups
                                // Let's build organized groups

                                // OpenAI
                                if (modelsData.openai && modelsData.openai.length) {
                                    var group = $('<optgroup label="OpenAI"></optgroup>');
                                    modelsData.openai.forEach(function (m) {
                                        group.append(new Option(m, m));
                                    });
                                    select.append(group);
                                }

                                // xAI
                                if (modelsData.xai && modelsData.xai.length) {
                                    var group = $('<optgroup label="xAI (Grok)"></optgroup>');
                                    modelsData.xai.forEach(function (m) {
                                        group.append(new Option(m, m));
                                    });
                                    select.append(group);
                                }

                                // Google
                                if (modelsData.google && modelsData.google.length) {
                                    var group = $('<optgroup label="Google (Gemini)"></optgroup>');
                                    modelsData.google.forEach(function (m) {
                                        group.append(new Option(m, m));
                                    });
                                    select.append(group);
                                }

                                // Restore selection if it exists in new list, else keep it as separate option
                                // Actually, keeping the old value is safer
                                select.val(currentVal);
                                if (!select.val()) {
                                    select.prepend(new Option(currentVal + ' (Saved)', currentVal, true, true));
                                }
                            });
                            alert('Models updated from APIs!');
                        }
                    });
                });
            </script>


            <?php
            // NOTE: Grok Thread UI removed - threading is disabled in AI_Client for stateless operation.
            // Each AI call is independent to prevent instruction leakage between tasks.
            ?>

            <?php if (strpos(get_option('rss_ai_rewriter_model', 'gpt-4o-mini'), 'grok') !== false): ?>
                <tr>
                    <th scope="row">
                        <?php esc_html_e('Grok Tools', 'rss-ai-rewriter'); ?>
                    </th>
                    <td>
                        <fieldset>
                            <label for="rss_ai_rewriter_grok_web_search">
                                <input name="rss_ai_rewriter_grok_web_search" type="checkbox"
                                    id="rss_ai_rewriter_grok_web_search" value="1" <?php checked('1', get_option('rss_ai_rewriter_grok_web_search', '0')); ?> />
                                <?php esc_html_e('Enable Web Search (Fresh internet data)', 'rss-ai-rewriter'); ?>
                            </label>
                            <br>
                            <label for="rss_ai_rewriter_grok_x_search">
                                <input name="rss_ai_rewriter_grok_x_search" type="checkbox"
                                    id="rss_ai_rewriter_grok_x_search" value="1" <?php checked('1', get_option('rss_ai_rewriter_grok_x_search', '0')); ?> />
                                <?php esc_html_e('Enable X Search (Real-time X/Twitter posts)', 'rss-ai-rewriter'); ?>
                            </label>
                        </fieldset>
                    </td>
                </tr>
            <?php endif; ?>

            <tr>
                <th colspan="2">
                    <h3>
                        <?php esc_html_e('AI Prompts Configuration', 'rss-ai-rewriter'); ?>
                    </h3>
                </th>
            </tr>

            <tr>
                <th scope="row">
                    <?php esc_html_e('Rewrite Title Prompt', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <textarea name="rss_ai_rewriter_rewrite_title_prompt" rows="3"
                        class="large-text"><?php echo esc_textarea($rewrite_title_prompt); ?></textarea>
                    <p class="description">
                        <?php printf(__('Use %s as placeholder.', 'rss-ai-rewriter'), '<code>{title}</code>'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Rewrite Content Prompt', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <textarea name="rss_ai_rewriter_rewrite_content_prompt" rows="3"
                        class="large-text"><?php echo esc_textarea($rewrite_content_prompt); ?></textarea>
                    <p class="description">
                        <?php printf(__('Use %s as placeholder.', 'rss-ai-rewriter'), '<code>{content}</code>'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Generate Meta Prompt', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <textarea name="rss_ai_rewriter_generate_meta_prompt" rows="3"
                        class="large-text"><?php echo esc_textarea($generate_meta_prompt); ?></textarea>
                    <p class="description">
                        <?php printf(__('Use %s as placeholder. Response format: Title on line 1, Description on line 2.', 'rss-ai-rewriter'), '<code>{content}</code>'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Extract Tags Prompt', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <textarea name="rss_ai_rewriter_extract_tags_prompt" rows="3"
                        class="large-text"><?php echo esc_textarea($extract_tags_prompt); ?></textarea>
                    <p class="description">
                        <?php printf(__('Use %s as placeholder. Return comma-separated tags.', 'rss-ai-rewriter'), '<code>{content}</code>'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('DALL-E Prompt', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <textarea name="rss_ai_rewriter_dalle_prompt" rows="3"
                        class="large-text"><?php echo esc_textarea($dalle_prompt); ?></textarea>
                    <p class="description">
                        <?php printf(__('Use %s as placeholder.', 'rss-ai-rewriter'), '<code>{title}</code>'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Prioritization Prompt', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <textarea name="rss_ai_rewriter_prioritization_prompt" rows="8"
                        class="large-text"><?php echo esc_textarea($prioritization_prompt); ?></textarea>
                    <p class="description">
                        <?php printf(__('System instruction for AI analysis logic. Use %s for the list of news. The AI MUST return a JSON array with: id, score (1-10), and reason.', 'rss-ai-rewriter'), '<code>{items}</code>'); ?>
                    </p>
                </td>
            </tr>
        </table>

        <?php submit_button(__('Save AI Configuration', 'rss-ai-rewriter'), 'primary', 'submit_ai_config'); ?>
    </form>
</div>