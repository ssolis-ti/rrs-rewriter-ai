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

    // Image Provider Toggle (Hide DALL-E model if Google is selected)
    $('select[name="rss_ai_rewriter_image_provider"]').on('change', function () {
        var val = $(this).val();
        var $dalleRow = $('select[name="rss_ai_rewriter_dalle_model"]').closest('tr');

        if (val === 'google') {
            $dalleRow.hide();
            // Optional: Insert a helper text if not present
            if ($('#google-image-helper').length === 0) {
                $(this).closest('td').append('<p id="google-image-helper" class="description" style="color: green; margin-top:5px;">✅ Google Imagen 3 will be used.</p>');
            } else {
                $('#google-image-helper').show();
            }
        } else {
            $dalleRow.show();
            $('#google-image-helper').hide();
        }
    }).trigger('change');
});
