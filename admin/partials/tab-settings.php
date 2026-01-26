<?php
/**
 * Partial: Settings Tab
 * 
 * CONTEXT: Loaded inside admin-dashboard.php. 
 * ACCESS: Requires global $tab variable.
 */

if (!defined('ABSPATH')) {
    exit;
}

$feeds = get_option('rss_ai_rewriter_feeds', '');
$openai_key = get_option('rss_ai_rewriter_openai_api_key', '');
$xai_key = get_option('rss_ai_rewriter_xai_api_key', '');
$pexels_key = get_option('rss_ai_rewriter_pexels_api_key', '');
$interval = get_option('rss_ai_rewriter_cron_interval', 'hourly');
$post_status = get_option('rss_ai_rewriter_post_status', 'publish');
$category = get_option('rss_ai_rewriter_category', 1);
$featured_image = get_option('rss_ai_rewriter_featured_image', 0);
$enabled = get_option('rss_ai_rewriter_enabled', 0);

$settings_style = ($tab === 'settings') ? 'display:block;' : 'display:none;';
?>
<div class="rss-ai-tab-content" data-tab="settings" style="<?php echo esc_attr($settings_style); ?>">
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="settings-form">
        <?php wp_nonce_field('rss_ai_rewriter_settings', 'rss_ai_rewriter_nonce'); ?>
        <input type="hidden" name="action" value="rss_ai_rewriter_save_settings">
        <input type="hidden" name="tab" value="settings">

        <table class="form-table">
            <tr>
                <th scope="row">
                    <?php esc_html_e('RSS Feed URLs', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <input type="text" name="rss_ai_rewriter_feeds" value="<?php echo esc_attr($feeds); ?>"
                        class="regular-text" placeholder="https://example.com/feed, https://another.com/rss" />
                    <p class="description">
                        <?php esc_html_e('Comma-separated list of RSS feed URLs.', 'rss-ai-rewriter'); ?>
                    </p>
                    <div id="feed-validation-status"></div>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('OpenAI API Key (Text + Images)', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <input type="password" name="rss_ai_rewriter_openai_api_key"
                        value="<?php echo esc_attr($openai_key); ?>" class="regular-text" />
                    <p class="description">
                        <?php esc_html_e('Powers GPT models AND image generation (gpt-image-1). Get from https://platform.openai.com/api-keys', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('xAI API Key (Grok)', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <input type="password" name="rss_ai_rewriter_xai_api_key" value="<?php echo esc_attr($xai_key); ?>"
                        class="regular-text" />
                    <p class="description">
                        <?php esc_html_e('Required for Grok models. Get from https://console.x.ai/', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Google Gemini API Key', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <input type="password" name="rss_ai_rewriter_google_api_key"
                        value="<?php echo esc_attr(get_option('rss_ai_rewriter_google_api_key', '')); ?>"
                        class="regular-text" />
                    <p class="description">
                        <?php esc_html_e('Required for Gemini models. Get from https://aistudio.google.com/', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Pexels API Key', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <input type="password" name="rss_ai_rewriter_pexels_api_key"
                        value="<?php echo esc_attr($pexels_key); ?>" class="regular-text" />
                    <p class="description">
                        <?php esc_html_e('Required for Pexels fallback. Get from https://www.pexels.com/api/', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <?php esc_html_e('Image Provider', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <?php $img_provider = get_option('rss_ai_rewriter_image_provider', 'openai'); ?>
                    <select name="rss_ai_rewriter_image_provider">
                        <option value="openai" <?php selected($img_provider, 'openai'); ?>>OpenAI (DALL-E / GPT-Image)
                        </option>
                        <option value="google" <?php selected($img_provider, 'google'); ?>>Google (Imagen 3)</option>
                    </select>
                    <p class="description">
                        <?php esc_html_e('Select which AI engine to use for featured image generation.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>

            <!-- DALL-E Model Row -->
            <tr class="rss-ai-image-model-row" data-provider="openai">
                <th scope="row">
                    <?php esc_html_e('DALL-E Model', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <div style="display:flex; gap:10px; align-items:center;">
                        <select name="rss_ai_rewriter_dalle_model" class="rss-ai-image-select">
                            <?php 
                                $current_dalle = get_option('rss_ai_rewriter_dalle_model', 'gpt-image-1');
                                $known_dalle = array('gpt-image-1', 'gpt-image-1.5', 'dall-e-3', 'dall-e-2');
                                if(!in_array($current_dalle, $known_dalle)) $known_dalle[] = $current_dalle;
                                foreach($known_dalle as $m) {
                                    echo '<option value="'.esc_attr($m).'" '.selected($current_dalle, $m, false).'>'.esc_html($m).'</option>';
                                }
                            ?>
                        </select>
                         <button type="button" class="button button-secondary rss-ai-refresh-image-models"
                                 data-provider="openai" data-target="rss_ai_rewriter_dalle_model">
                            🔄 Refresh
                        </button>
                    </div>
                     <p class="description">
                        <?php esc_html_e('Select the OpenAI image model.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>

            <!-- Google Image Model Row -->
            <tr class="rss-ai-image-model-row" data-provider="google" style="display:none;">
                <th scope="row">
                    <?php esc_html_e('Google Image Model', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <div style="display:flex; gap:10px; align-items:center;">
                        <select name="rss_ai_rewriter_google_image_model" class="rss-ai-image-select">
                            <?php 
                                $current_google = get_option('rss_ai_rewriter_google_image_model', 'imagen-3.0-generate-001');
                                $known_google = array('imagen-3.0-generate-001');
                                if(!in_array($current_google, $known_google)) $known_google[] = $current_google;
                                foreach($known_google as $m) {
                                    echo '<option value="'.esc_attr($m).'" '.selected($current_google, $m, false).'>'.esc_html($m).'</option>';
                                }
                            ?>
                        </select>
                         <button type="button" class="button button-secondary rss-ai-refresh-image-models"
                                 data-provider="google" data-target="rss_ai_rewriter_google_image_model">
                            🔄 Refresh
                        </button>
                    </div>
                     <p class="description">
                        <?php esc_html_e('Select the Imagen model version.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Generate Featured Image', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">
                            <span><?php esc_html_e('Generate Featured Image', 'rss-ai-rewriter'); ?></span>
                        </legend>
                        <label for="rss_ai_rewriter_featured_image">
                            <input name="rss_ai_rewriter_featured_image" type="checkbox"
                                id="rss_ai_rewriter_featured_image" value="1" <?php checked($featured_image, 1); ?>>
                            <?php esc_html_e('Enable AI image generation for posts', 'rss-ai-rewriter'); ?>
                        </label>
                    </fieldset>
                    <p class="description">
                        <?php esc_html_e('Uses GPT Image (gpt-image-1) to create unique featured images. Uses your OpenAI API Key above.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>

            <?php
            $intervals = array(
                'hourly' => __('Hourly', 'rss-ai-rewriter'),
                'twicedaily' => __('Twice Daily', 'rss-ai-rewriter'),
                'daily' => __('Daily', 'rss-ai-rewriter'),
            );
            ?>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Daily Auto-Publisher', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">
                            <span><?php esc_html_e('Daily Auto-Publisher', 'rss-ai-rewriter'); ?></span>
                        </legend>
                        <label for="rss_ai_rewriter_daily_auto">
                            <input name="rss_ai_rewriter_daily_auto" type="checkbox" id="rss_ai_rewriter_daily_auto"
                                value="1" <?php checked(get_option('rss_ai_rewriter_daily_auto', 0), 1); ?>>
                            <?php esc_html_e('Enable Daily Top News Publisher', 'rss-ai-rewriter'); ?>
                        </label>
                    </fieldset>
                    <p class="description">
                        <?php esc_html_e('Automatically publishes the top news items daily.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Daily Publish Time', 'rss-ai-rewriter'); ?>
                    <br>
                    <small style="font-weight: normal; color: #666;">
                        <?php printf(__('Server Time: %s', 'rss-ai-rewriter'), date('H:i')); ?>
                    </small>
                </th>
                <td>
                    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                        <input name="rss_ai_rewriter_daily_time" type="time" id="rss_ai_rewriter_daily_time"
                            value="<?php echo esc_attr(get_option('rss_ai_rewriter_daily_time', '09:00')); ?>"
                            class="regular-text">

                        <!-- Quick Presets -->
                        <button type="button" class="button"
                            onclick="document.getElementById('rss_ai_rewriter_daily_time').value='06:00'">6AM</button>
                        <button type="button" class="button"
                            onclick="document.getElementById('rss_ai_rewriter_daily_time').value='09:00'">9AM</button>
                        <button type="button" class="button"
                            onclick="document.getElementById('rss_ai_rewriter_daily_time').value='12:00'">12PM</button>
                        <button type="button" class="button"
                            onclick="document.getElementById('rss_ai_rewriter_daily_time').value='18:00'">6PM</button>
                    </div>
                    <p class="description" style="margin-top: 8px;">
                        <strong>🕐 Hora del servidor:</strong>
                        <code style="background: #f0f0f1; padding: 4px 8px; border-radius: 3px; font-size: 14px;">
                            <?php echo esc_html(current_time('Y-m-d H:i:s')); ?>
                        </code>
                        (<?php echo esc_html(wp_timezone_string()); ?>)
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Test Daily Publisher', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <button type="button" class="button button-secondary" id="btn-test-daily"
                        onclick="testDailyPublisher(this)">
                        🧪 Ejecutar Ahora (Test)
                    </button>
                    <span id="test-daily-status" style="margin-left: 10px;"></span>
                    <p class="description">
                        <?php esc_html_e('Runs the daily automation immediately for testing. Uses current settings.', 'rss-ai-rewriter'); ?>
                    </p>
                    <script>
                        function testDailyPublisher(btn) {
                            btn.disabled = true;
                            btn.textContent = '⏳ Ejecutando...';
                            document.getElementById('test-daily-status').textContent = '';

                            jQuery.post(rssAiRewriterAjax.ajax_url, {
                                action: 'rss_ai_test_daily_publisher',
                                nonce: rssAiRewriterAjax.nonce
                            }, function (response) {
                                btn.disabled = false;
                                btn.textContent = '🧪 Ejecutar Ahora (Test)';
                                if (response.success) {
                                    document.getElementById('test-daily-status').innerHTML =
                                        '<span style="color: green;">✅ ' + response.data.message + '</span>';
                                } else {
                                    document.getElementById('test-daily-status').innerHTML =
                                        '<span style="color: red;">❌ ' + (response.data?.message || 'Error') + '</span>';
                                }
                            }).fail(function () {
                                btn.disabled = false;
                                btn.textContent = '🧪 Ejecutar Ahora (Test)';
                                document.getElementById('test-daily-status').innerHTML =
                                    '<span style="color: red;">❌ Error de conexión</span>';
                            });
                        }
                    </script>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Max Posts Per Day', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <input name="rss_ai_rewriter_max_daily_posts" type="number" min="1" max="10"
                        value="<?php echo esc_attr(get_option('rss_ai_rewriter_max_daily_posts', 5)); ?>"
                        class="small-text">
                    <p class="description">
                        <?php esc_html_e('Maximum news posts to publish per day (1-10).', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Min Score Threshold', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <input name="rss_ai_rewriter_min_score" type="number" min="1" max="10"
                        value="<?php echo esc_attr(get_option('rss_ai_rewriter_min_score', 8)); ?>" class="small-text">
                    <p class="description">
                        <?php esc_html_e('Only keep news with this score or higher (8 = keeps 8, 9, 10 = URGENT).', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('Auto-Discard Low Priority', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <fieldset>
                        <label for="rss_ai_rewriter_auto_discard">
                            <input name="rss_ai_rewriter_auto_discard" type="checkbox" id="rss_ai_rewriter_auto_discard"
                                value="1" <?php checked(get_option('rss_ai_rewriter_auto_discard', 0), 1); ?>>
                            <?php esc_html_e('Automatically discard items below score threshold', 'rss-ai-rewriter'); ?>
                        </label>
                    </fieldset>
                    <p class="description">
                        <?php esc_html_e('When enabled, items with score below threshold are auto-deleted.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <?php esc_html_e('RSS Auto-Import', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <fieldset>
                        <label for="rss_ai_rewriter_enabled">
                            <input name="rss_ai_rewriter_enabled" type="checkbox" id="rss_ai_rewriter_enabled" value="1"
                                <?php checked(get_option('rss_ai_rewriter_enabled', 0), 1); ?>>
                            <?php esc_html_e('Enable Hourly RSS Fetching (Cron)', 'rss-ai-rewriter'); ?>
                        </label>
                    </fieldset>
                    <p class="description">
                        <?php esc_html_e('Master switch. If disabled, no RSS feeds will be fetched automatically.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <?php esc_html_e('Cron Interval', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <select name="rss_ai_rewriter_cron_interval">
                        <?php foreach ($intervals as $key => $label): ?>
                            <option value="<?php echo esc_attr($key); ?>" <?php selected($interval, $key); ?>>
                                <?php echo esc_html($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <?php esc_html_e('Post Author', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <?php
                    $selected_author = get_option('rss_ai_rewriter_post_author', 1);
                    wp_dropdown_users(array(
                        'name' => 'rss_ai_rewriter_post_author',
                        'id' => 'rss_ai_rewriter_post_author',
                        'selected' => $selected_author,
                        'who' => 'authors', // Only users who can publish
                        'show_option_none' => __('Select Author', 'rss-ai-rewriter'),
                        'option_none_value' => 0,
                    ));
                    ?>
                    <p class="description">
                        <?php esc_html_e('Author assigned to auto-published posts.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <?php esc_html_e('Post Status', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <?php
                    $statuses = array('publish' => __('Published', 'rss-ai-rewriter'), 'draft' => __('Draft', 'rss-ai-rewriter'));
                    foreach ($statuses as $key => $label):
                        $checked = ($post_status === $key) ? 'checked' : '';
                        ?>
                        <label><input type="radio" name="rss_ai_rewriter_post_status" value="<?php echo esc_attr($key); ?>"
                                <?php echo $checked; ?>>
                            <?php echo esc_html($label); ?>
                        </label>
                    <?php endforeach; ?>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <?php esc_html_e('Category', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <?php
                    wp_dropdown_categories(array(
                        'name' => 'rss_ai_rewriter_category',
                        'selected' => $category,
                        'hide_empty' => 0,
                        'hierarchical' => 1,
                    ));
                    ?>
                </td>
            </tr>

            <!-- NOTE: "Generate Featured Image" checkbox is defined above (lines 97-116) with full description -->

            <tr>
                <th scope="row">
                    <?php esc_html_e('Content Context Memory', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <label><input type="checkbox" name="rss_ai_rewriter_enable_memory" value="1" <?php checked(get_option('rss_ai_rewriter_enable_memory', 0), 1); ?>>
                        <?php esc_html_e('Enable Memory', 'rss-ai-rewriter'); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e('Prevents AI from repeating words or topics between different news by sharing recent history.', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <?php esc_html_e('Memory Depth', 'rss-ai-rewriter'); ?>
                </th>
                <td>
                    <input type="number" name="rss_ai_rewriter_memory_depth"
                        value="<?php echo esc_attr(get_option('rss_ai_rewriter_memory_depth', 10)); ?>" min="1" max="50"
                        step="1" class="small-text">
                    <p class="description">
                        <?php esc_html_e('Number of recent titles to store and provide as context to the AI (default: 10).', 'rss-ai-rewriter'); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <td colspan="2">
                    <button type="button" id="rss-ai-clear-memory" class="button button-secondary">
                        <?php esc_html_e('Clear Memory History', 'rss-ai-rewriter'); ?>
                    </button>
                </td>
            </tr>
        </table>

        <?php submit_button(__('Save Settings', 'rss-ai-rewriter'), 'primary', 'submit_settings'); ?>
        <p style="margin-bottom: 50px;">
            <button type="button" id="rss-ai-manual-cron" class="button button-primary">
                <?php esc_html_e('Run Manual Import', 'rss-ai-rewriter'); ?>
            </button>
            <span id="rss-ai-cron-status"></span>
        </p>
        <p><button type="button" id="validate-feeds-btn" class="button">
                <?php esc_html_e('Validate Feeds', 'rss-ai-rewriter'); ?>
            </button></p>
    </form>
</div>