/**
 * RSS AI Rewriter - Pending Items & Prioritization
 */
jQuery(document).ready(function ($) {
    'use strict';

    var Core = window.RSS_AI_Admin;
    if (!Core) return;

    function updateBadges() {
        // Count only rows that don't contain empty state messages
        var count = $('#pending-items-list tr').filter(function () {
            return $(this).find('.rss-ai-empty-state').length === 0;
        }).length;
        $('#stats-pending-count').text(count);
    }

    function updateBulkButtons() {
        var count = $('.pending-select:checked').length;
        $('#bulk-process-pending, #bulk-delete-pending').prop('disabled', count === 0);
    }

    function prependNewPendingItems(items) {
        var $tbody = $('#pending-items-list');
        if ($tbody.length === 0) return;

        var html = '';
        items.forEach(function (item) {
            if ($('tr[data-item-id="' + item.item_id + '"]').length > 0) return;

            html += '<tr data-item-id="' + item.item_id + '" class="new-row-highlight">' +
                '<td class="check-column"><input type="checkbox" class="pending-select" data-item-id="' + item.item_id + '"></td>' +
                '<td class="ai-reason-container">' +
                '<strong>' + (item.title || 'No Title') + '</strong>' +
                '<div class="ai-reason"></div></td>' +
                '<td><div class="ai-score-badge score-none">?</div> <span class="rss-ai-score-label">Sin analizar</span></td>' +
                '<td><a href="' + (item.link || '#') + '" target="_blank" class="rss-ai-link">' + (item.link || 'No Link') + '</a></td>' +
                '<td>' +
                '<a href="#" class="rss-ai-process-pending button button-small button-primary" data-item-id="' + item.item_id + '">Process</a> ' +
                '<a href="#" class="rss-ai-delete-pending button button-small rss-ai-delete-btn" data-item-id="' + item.item_id + '">Discard</a>' +
                '</td></tr>';
        });

        if (html !== '') {
            $tbody.prepend(html);
            $('.rss-ai-empty-state').closest('tr').remove();
            setTimeout(function () { $('.new-row-highlight').removeClass('new-row-highlight'); }, 3000);
            updateBadges();
        }
    }

    // Listen for new items from feeds module
    $(document).on('rss-ai-new-items', function (e, items) {
        prependNewPendingItems(items);
    });

    // --- Individual Actions ---
    $(document).on('click', '.rss-ai-process-pending, .rss-ai-delete-pending', function (e) {
        e.preventDefault();
        var $btn = $(this), id = $btn.data('item-id'), action = $btn.hasClass('rss-ai-process-pending') ? 'rss_ai_rewriter_process_pending' : 'rss_ai_rewriter_delete_pending';

        if (action.includes('delete') && !confirm('Discard this item?')) return;

        $btn.prop('disabled', true);
        console.log('[RSS-AI] Processing item:', id, 'action:', action);

        $.ajax({
            url: Core.ajaxUrl,
            type: 'POST',
            data: { action: action, nonce: Core.nonce, item_ids: [id] },
            success: function (response) {
                console.log('[RSS-AI] Process response:', response);
                if (response.success) {
                    var msg = response.data && response.data.message ? response.data.message : 'Action completed';
                    Core.showSuccessToast(msg);
                    $('tr[data-item-id="' + id + '"]').fadeOut(300, function () {
                        $(this).remove();
                        updateBadges();
                        updateBulkButtons();
                    });

                    if (response.data && response.data.new_logs && response.data.new_logs.length > 0) {
                        console.log('[RSS-AI] Triggering rss-ai-new-logs event with:', response.data.new_logs);
                        $(document).trigger('rss-ai-new-logs', [response.data.new_logs]);
                    } else {
                        console.log('[RSS-AI] No new_logs in response');
                    }
                } else Core.showErrorToast(response.data);
            },
            complete: function () { $btn.prop('disabled', false); }
        });
    });

    // --- Bulk Actions ---
    // --- Bulk Actions ---
    $(document).on('click', '#bulk-process-pending, #bulk-delete-pending', function (e) {
        e.preventDefault();
        var action = $(this).attr('id').includes('process') ? 'rss_ai_rewriter_process_pending' : 'rss_ai_rewriter_delete_pending';
        var ids = $('.pending-select:checked').map(function () { return $(this).data('item-id'); }).get();

        if (ids.length === 0) return;
        if (action.includes('delete') && !confirm('Discard ' + ids.length + ' items?')) return;

        var $btn = $(this); $btn.prop('disabled', true);
        console.log('[RSS-AI] Bulk action:', action, 'IDs:', ids);

        $.ajax({
            url: Core.ajaxUrl,
            type: 'POST',
            data: { action: action, nonce: Core.nonce, item_ids: ids },
            success: function (response) {
                console.log('[RSS-AI] Bulk response:', response);
                if (response.success) {
                    Core.showSuccessToast('Bulk action completed');
                    ids.forEach(function (id) {
                        $('tr[data-item-id="' + id + '"]').fadeOut(300, function () {
                            $(this).remove();
                            updateBadges();
                            updateBulkButtons();
                        });
                    });
                    if (response.data && response.data.new_logs && response.data.new_logs.length > 0) {
                        console.log('[RSS-AI] Bulk: Triggering rss-ai-new-logs with:', response.data.new_logs);
                        $(document).trigger('rss-ai-new-logs', [response.data.new_logs]);
                    } else {
                        console.log('[RSS-AI] Bulk: No new_logs in response');
                    }
                } else Core.showErrorToast(response.data);
            },
            complete: function () { $btn.prop('disabled', false); }
        });
    });

    // --- Clear All ---
    $(document).on('click', '#clear-all-pending', function (e) {
        e.preventDefault();
        if (!confirm('Clear ALL pending items?')) return;

        var $btn = $(this); $btn.prop('disabled', true);
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_clear_all_pending', nonce: Core.nonce }, function (response) {
            $btn.prop('disabled', false);
            if (response.success) {
                Core.showSuccessToast('Cleared all pending');
                $('#pending-items-list').empty();
                updateBadges();
            } else Core.showErrorToast(response.data);
        });
    });

    // --- Prioritization ---
    $(document).on('click', '#rss-ai-analyze-priority', function (e) {
        e.preventDefault();
        var $btn = $(this); $btn.prop('disabled', true).text('Analyzing...');

        $.ajax({
            url: Core.ajaxUrl,
            type: 'POST',
            data: { action: 'rss_ai_rewriter_prioritize_pending', nonce: Core.nonce },
            success: function (response) {
                if (response.success) {
                    Core.showSuccessToast('Analysis Finished. Reloading...');
                    setTimeout(function () {
                        window.location.reload();
                    }, 1000);
                } else {
                    Core.showErrorToast(response.data);
                }
            },
            error: function () { Core.showErrorToast('Analysis failed (Timeout/Server Error)'); },
            complete: function () { $btn.prop('disabled', false).text('Analyze Importance (AI)'); }
        });
    });

    // Select All
    // Select All
    $(document).on('change', '#select-all-pending-table', function () {
        $('.pending-select').prop('checked', $(this).is(':checked'));
        updateBulkButtons();
    });
    $(document).on('change', '.pending-select', function () { updateBulkButtons(); });

    // Initial Load
    updateBadges();
});
