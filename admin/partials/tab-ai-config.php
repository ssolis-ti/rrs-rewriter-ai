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
            $model_groups = array(
                'xAI (Grok)' => array(
                    'grok-4-1-fast-reasoning' => 'Grok 4.1 Fast (Reasoning)',
                    'grok-4-1-fast-non-reasoning' => 'Grok 4.1 Fast (Non-Reasoning)',
                ),
            );

            foreach (array('model' => 'Main Writing Model', 'prioritization_model' => 'Prioritization Model') as $opt => $label):
                $current_val = get_option('rss_ai_rewriter_' . $opt, 'grok-4-1-fast-reasoning');
                ?>
                <tr>
                    <th scope="row">
                        <?php echo esc_html(__($label, 'rss-ai-rewriter')); ?>
                    </th>
                    <td>
                        <select name="rss_ai_rewriter_<?php echo esc_attr($opt); ?>">
                            <?php foreach ($model_groups as $group_label => $models): ?>
                                <optgroup label="<?php echo esc_attr($group_label); ?>">
                                    <?php foreach ($models as $key => $name): ?>
                                        <option value="<?php echo esc_attr($key); ?>" <?php selected($current_val, $key); ?>>
                                            <?php echo esc_html($name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">
                            <?php
                            if ($opt === 'model') {
                                echo esc_html(__('Model used for rewriting content and generating titles.', 'rss-ai-rewriter'));
                            } else {
                                echo esc_html(__('Model used specifically for news analysis and scoring.', 'rss-ai-rewriter'));
                            }
                            ?>
                        </p>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php
            // NOTE: Grok Thread UI removed - threading is disabled in AI_Client for stateless operation.
            // Each AI call is independent to prevent instruction leakage between tasks.
            ?>

            <?php if (strpos(get_option('rss_ai_rewriter_model', 'gpt-4o-mini'), 'grok') !== false): ?>
                <tr>
                    <th scope="row"><?php esc_html_e('Grok Tools', 'rss-ai-rewriter'); ?></th>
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