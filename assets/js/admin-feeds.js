/**
 * RSS AI Rewriter - Feeds & Manual Import
 */
jQuery(document).ready(function ($) {
    'use strict';

    var Core = window.RSS_AI_Admin;
    if (!Core) return;

    // --- Manual Import ---

    $('#rss-ai-manual-cron').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.prop('disabled', true).addClass('rss-ai-loading').text('Importing...');
        $('#rss-ai-cron-status').html('<span class="rss-ai-loading">Running import...</span>');

        $.ajax({
            url: Core.ajaxUrl,
            type: 'POST',
            data: { action: 'rss_ai_rewriter_manual_cron', nonce: Core.nonce },
            success: function (response) {
                if (response.success) {
                    var msg = 'Import completed';
                    if (response.data) {
                        if (typeof response.data === 'string') msg = response.data;
                        else if (response.data.message) msg = response.data.message;
                    }
                    if (typeof msg !== 'string') msg = JSON.stringify(msg);

                    Core.showSuccessToast(msg);
                    $('#rss-ai-cron-status').html('<span class="rss-ai-success">' + msg + '</span>');

                    if (response.data && response.data.added_items && response.data.added_items.length > 0) {
                        // We dispatch a custom event so other modules (Pending) can update
                        $(document).trigger('rss-ai-new-items', [response.data.added_items]);
                    }
                } else {
                    var err = Core.getErrorMessage(response.data);
                    Core.showErrorToast('Error: ' + err);
                    $('#rss-ai-cron-status').html('<span class="rss-ai-error">Error: ' + err + '</span>');
                }
            },
            error: function (jqXHR, textStatus) {
                Core.showErrorToast('Ajax Error: ' + textStatus);
                $('#rss-ai-cron-status').html('<span class="rss-ai-error">Connection Failed</span>');
            },
            complete: function () {
                $btn.prop('disabled', false).removeClass('rss-ai-loading').text('Run Manual Import');
            }
        });
    });

    // --- Feed Validation ---

    $('#validate-feeds-btn').on('click', function (e) {
        e.preventDefault();
        var $btn = $(this), $status = $('#feed-validation-status');
        $btn.prop('disabled', true).text('Validating...');
        $status.html('<span class="rss-ai-loading">Checking feeds...</span>');

        $.ajax({
            url: Core.ajaxUrl,
            type: 'POST',
            data: { action: 'rss_ai_rewriter_validate_feeds', nonce: Core.nonce },
            success: function (response) {
                if (response.success && response.data) {
                    var html = '<ul style="margin-top:10px; list-style:disc; padding-left:20px;">';
                    response.data.forEach(function (r) {
                        var color = r.valid ? '#155724' : '#721c24';
                        html += '<li style="color:' + color + '"><strong>' + r.url + '</strong>: ' + (r.message || (r.valid ? 'Valid' : 'Invalid')) + '</li>';
                    });
                    html += '</ul>';
                    $status.html(html);
                } else {
                    $status.html('<span class="rss-ai-error">Validation failed: ' + Core.getErrorMessage(response.data) + '</span>');
                    Core.showErrorToast(response.data);
                }
            },
            error: function () { $status.html('<span class="rss-ai-error">Connection error</span>'); },
            complete: function () { $btn.prop('disabled', false).text('Validate Feeds'); }
        });
    });
});
