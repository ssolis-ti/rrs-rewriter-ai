/**
 * RSS AI Rewriter - Settings & Misc
 */
jQuery(document).ready(function ($) {
    'use strict';

    var Core = window.RSS_AI_Admin;
    if (!Core) return;

    // Save Settings
    $('#settings-form, #ai-config-form').on('submit', function (e) {
        e.preventDefault();
        var $form = $(this), $btn = $form.find('input[type="submit"]'), originalText = $btn.val();
        $btn.prop('disabled', true).val('Saving...');

        $.ajax({
            url: Core.ajaxUrl,
            type: 'POST',
            data: $form.serialize() + '&action=rss_ai_rewriter_save_settings&nonce=' + Core.nonce,
            success: function (response) {
                if (response.success) {
                    var msg = typeof response.data === 'string' ? response.data : 'Settings saved successfully!';
                    Core.showSuccessToast(msg);
                } else {
                    Core.showErrorToast(response.data);
                }
            },
            error: function () { Core.showErrorToast('Connection error'); },
            complete: function () { $btn.prop('disabled', false).val(originalText); }
        });
    });

    // Toggle Processing
    $('#rss-ai-toggle-processing').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.prop('disabled', true);

        $.post(Core.ajaxUrl, {
            action: 'rss_ai_rewriter_toggle_enabled',
            nonce: Core.nonce
        }, function (response) {
            $btn.prop('disabled', false);
            if (response.success) {
                Core.showSuccessToast(response.data.message);
                $btn.text(response.data.button_text)
                    .removeClass('button-primary button-secondary')
                    .addClass(response.data.button_class);
            } else {
                Core.showErrorToast(response.data);
            }
        });
    });

    // Reset Grok
    $(document).on('click', '#rss-ai-reset-grok-thread', function (e) {
        e.preventDefault();
        if (!confirm('Reset Grok conversation?')) return;
        var $btn = $(this); $btn.prop('disabled', true).text('Resetting...');

        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_reset_grok_thread', nonce: Core.nonce }, function (response) {
            if (response.success) {
                Core.showSuccessToast(response.data);
                location.reload();
            } else {
                Core.showErrorToast(response.data);
                $btn.prop('disabled', false).text('Reset Thread');
            }
        });
    });

    // Reset Processed GUIDs
    $(document).on('click', '#rss-ai-reset-guids', function (e) {
        e.preventDefault();
        if (!confirm('Reset news history?')) return;
        var $btn = $(this); $btn.prop('disabled', true).text('Resetting...');
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_reset_guids', nonce: Core.nonce }, function (response) {
            if (response.success) {
                Core.showSuccessToast('History Reset');
                setTimeout(function () { location.reload(); }, 1000);
            } else {
                Core.showErrorToast(response.data);
                $btn.prop('disabled', false).text('Reset News History');
            }
        });
    });

    // Clear Memory
    $('#rss-ai-clear-memory').on('click', function (e) {
        e.preventDefault();
        if (!confirm('Clear AI Memory?')) return;
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_clear_memory', nonce: Core.nonce }, function (response) {
            if (response.success) Core.showSuccessToast(response.data);
            else Core.showErrorToast(response.data);
        });
    });

    // Clear Debug Log
    $('#rss-ai-clear-debug-log').on('click', function (e) {
        e.preventDefault();
        if (!confirm('Clear all debug logs?')) return;
        var $btn = $(this); $btn.prop('disabled', true).text('Clearing...');
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_clear_debug_logs', nonce: Core.nonce }, function (response) {
            if (response.success) {
                Core.showSuccessToast('Debug logs cleared');
                setTimeout(function () { location.reload(); }, 1000);
            } else {
                Core.showErrorToast(response.data);
                $btn.prop('disabled', false).text('Clear Debug Log');
            }
        });
    });

    // Export Debug Log
    $('#rss-ai-export-debug-log').on('click', function (e) {
        e.preventDefault();
        var url = Core.ajaxUrl + '?action=rss_ai_rewriter_export_debug_logs&nonce=' + Core.nonce;
        window.location.href = url;
    });

    // Factory Reset
    $('#rss-ai-factory-reset').on('click', function (e) {
        e.preventDefault();
        if (!confirm('⚠️ WARNING: This will clear ALL runtime data including:\n\n- Pending items\n- Processed logs\n- News history (GUIDs)\n- Debug logs\n- AI memory\n\nAre you sure?')) return;
        if (!confirm('Are you REALLY sure? This cannot be undone!')) return;

        var $btn = $(this); $btn.prop('disabled', true).text('Resetting...');
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_factory_reset', nonce: Core.nonce }, function (response) {
            if (response.success) {
                Core.showSuccessToast('Factory reset completed!');
                setTimeout(function () { location.reload(); }, 1500);
            } else {
                Core.showErrorToast(response.data);
                $btn.prop('disabled', false).text('🗑️ Factory Reset (Clear ALL Data)');
            }
        });
    });

    // Grok Model Toggle
    $('select[name="rss_ai_rewriter_model"]').on('change', function () {
        var isGrok = $(this).val().indexOf('grok') !== -1;
        $('#xai-thread-row').toggle(isGrok);
    });

    // Image Provider Toggle (Switch between OpenAI/Google Rows)
    $('select[name="rss_ai_rewriter_image_provider"]').on('change', function () {
        var val = $(this).val(); // 'openai' or 'google'

        // Hide all image model rows
        $('.rss-ai-image-model-row').hide();

        // Show the matching row
        $('.rss-ai-image-model-row[data-provider="' + val + '"]').show();

        // Remove old helper if it exists (cleanup)
        $('#google-image-helper').remove();
    }).trigger('change');

    // Refresh Image Models Handler
    $('.rss-ai-refresh-image-models').on('click', function () {
        var $btn = $(this);
        var provider = $btn.data('provider');
        var targetName = $btn.data('target');
        var $select = $('select[name="' + targetName + '"]');

        if ($btn.prop('disabled')) return;
        $btn.prop('disabled', true).text('⏳ Fetching...');

        $.post(Core.ajaxUrl, {
            action: 'rss_ai_fetch_models',
            provider: provider,
            type: 'image',
            nonce: Core.nonce
        }, function (response) {
            if (response.success && response.data.models) {
                var currentVal = $select.val();
                $select.empty();

                // Re-populate
                response.data.models.forEach(function (m) {
                    $select.append(new Option(m, m));
                });

                // Restore value if exists, else select first
                if (response.data.models.includes(currentVal)) {
                    $select.val(currentVal);
                }

                Core.showSuccessToast('Models list updated!');
            } else {
                Core.showErrorToast('Error: ' + (response.data.message || 'Unknown error'));
            }
        }).fail(function () {
            Core.showErrorToast('Network error');
        }).always(function () {
            $btn.prop('disabled', false).text('🔄 Refresh');
        });
    });
    // Manual Cron Handler
    $('#rss-ai-manual-cron').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $status = $('#rss-ai-cron-status');

        if ($btn.prop('disabled')) return;
        $btn.prop('disabled', true).text('⏳ Running...');
        $status.text('');

        $.post(Core.ajaxUrl, {
            action: 'rss_ai_rewriter_manual_import',
            nonce: Core.nonce
        }, function (response) {
            $btn.prop('disabled', false).text('Run Manual Import');
            if (response.success) {
                Core.showSuccessToast(response.data);
                $status.html('<span style="color:green; font-weight:bold;">✅ ' + response.data + '</span>');
                setTimeout(function () { location.reload(); }, 2000);
            } else {
                Core.showErrorToast(response.data);
                $status.html('<span style="color:red;">❌ ' + response.data + '</span>');
            }
        }).fail(function () {
            $btn.prop('disabled', false).text('Run Manual Import');
            Core.showErrorToast('Network error');
        });
    });

});
