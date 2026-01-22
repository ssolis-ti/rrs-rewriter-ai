/**
 * RSS AI Rewriter - Processed Logs
 */
jQuery(document).ready(function ($) {
    'use strict';

    var Core = window.RSS_AI_Admin;
    if (!Core) return;

    // Queue for pending updates when DOM isn't visible
    var pendingLogUpdates = [];

    console.log('[RSS-AI] admin-logs.js loaded and initialized');

    function updateBadges() {
        var $badge = $('#stats-processed-count');
        if ($badge.length === 0) return;

        // Count only rows that don't contain empty state messages
        var count = $('#processed-logs-list tr').filter(function () {
            return $(this).find('.rss-ai-empty-state').length === 0;
        }).length;
        $badge.text(count);
        console.log('[RSS-AI] Updated logs badge:', count);
    }

    function updateBulkButtons() {
        var count = $('.log-select:checked').length;
        $('#bulk-delete-logs').prop('disabled', count === 0);
    }

    function prependNewLogEntry(log) {
        console.log('[RSS-AI] prependNewLogEntry called with:', log);

        var $tbody = $('#processed-logs-list');
        if ($tbody.length === 0) {
            console.log('[RSS-AI] #processed-logs-list not found, queueing update for later');
            pendingLogUpdates.push(log);
            return false; // Return false to indicate DOM not ready
        }

        // Remove empty state row if present
        $tbody.find('.rss-ai-empty-state').closest('tr').remove();

        // Build the log row HTML
        var statusClass = log.status ? 'status-' + log.status : 'status-draft';
        var statusLabel = log.status ? log.status.charAt(0).toUpperCase() + log.status.slice(1) : 'Draft';
        var postId = log.post_id || 0;
        var logId = log.log_id || '';
        var title = log.title || 'Untitled';
        var link = log.link || '#';
        var dateStr = log.date || '';

        var actionsHtml = '';
        if (postId > 0) {
            actionsHtml = '<a href="' + (log.permalink || '#') + '" target="_blank" class="button button-small">View</a> ' +
                '<a href="' + (log.edit_url || '#') + '" class="button button-small">Edit</a> ' +
                '<a href="#" class="rss-ai-reprocess button button-small" data-post-id="' + postId + '">Reprocess AI</a> ' +
                '<a href="#" class="rss-ai-variant button button-small" data-post-id="' + postId + '">Variant</a> ';
        } else {
            actionsHtml = '<span class="rss-ai-status status-error">Error</span> ';
        }
        actionsHtml += '<a href="#" class="rss-ai-delete-log button button-small rss-ai-delete-btn" data-log-id="' + logId + '">Delete</a>';

        var rowHtml = '<tr data-log-id="' + logId + '" class="new-row-highlight">' +
            '<td class="check-column"><input type="checkbox" class="log-select" data-log-id="' + logId + '"></td>' +
            '<td><strong>' + $('<div>').text(title).html() + '</strong></td>' +
            '<td><a href="' + link + '" target="_blank" class="rss-ai-link">' + $('<div>').text(link).html() + '</a></td>' +
            '<td><span class="rss-ai-status ' + statusClass + '">' + statusLabel + '</span></td>' +
            '<td>' + dateStr + '</td>' +
            '<td>' + actionsHtml + '</td>' +
            '</tr>';

        $tbody.prepend(rowHtml);
        console.log('[RSS-AI] Log row added to table');

        // Highlight animation
        setTimeout(function () { $('.new-row-highlight').removeClass('new-row-highlight'); }, 3000);

        // Update badge
        updateBadges();
        return true; // Return true to indicate success
    }

    // Process any pending updates
    function processPendingUpdates() {
        if (pendingLogUpdates.length > 0) {
            console.log('[RSS-AI] Processing ' + pendingLogUpdates.length + ' pending log updates');
            var updates = pendingLogUpdates.slice(); // Copy array
            pendingLogUpdates = []; // Clear queue
            updates.forEach(function (log) {
                prependNewLogEntry(log);
            });
        }
    }

    // Listen for tab switches to process pending updates
    $(document).on('click', '.rss-ai-nav-tab', function () {
        var tab = $(this).data('tab');
        if (tab === 'processed-news') {
            console.log('[RSS-AI] Switched to processed-news tab, checking pending updates');
            setTimeout(processPendingUpdates, 100); // Small delay to ensure DOM is ready
        }
    });

    // Also check when tab content becomes visible
    var observer = new MutationObserver(function (mutations) {
        var $processedTab = $('[data-tab="processed-news"]:visible');
        if ($processedTab.length > 0 && pendingLogUpdates.length > 0) {
            processPendingUpdates();
        }
    });
    var tabContainer = document.querySelector('.rss-ai-tab-content[data-tab="processed-news"]');
    if (tabContainer) {
        observer.observe(tabContainer, { attributes: true, attributeFilter: ['style'] });
    }

    // Listen for new logs event
    $(document).on('rss-ai-new-logs', function (e, logs) {
        console.log('[RSS-AI] rss-ai-new-logs event received:', logs);
        if (logs && logs.length) {
            var allAdded = true;
            logs.forEach(function (log) {
                if (!prependNewLogEntry(log)) {
                    allAdded = false;
                }
            });

            // If we couldn't add to DOM, show a notification
            if (!allAdded && pendingLogUpdates.length > 0) {
                console.log('[RSS-AI] Some updates queued. Will apply when switching to Processed News tab.');
                // Show a subtle notification that refresh is needed
                Core.showSuccessToast('✅ Processed! Switch to Processed News tab to see updates.');
            }
        }
    });

    // --- Actions ---

    // Clear Stuck Logs Button
    $(document).on('click', '#rss-ai-clear-stuck-logs', function (e) {
        e.preventDefault();
        var $btn = $(this); $btn.prop('disabled', true).text('Cleaning...');
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_purge_logs', mode: 'stuck', nonce: Core.nonce }, function (response) {
            $btn.prop('disabled', false).text('Clear Stuck Logs');
            if (response.success) {
                Core.showSuccessToast('Stuck logs cleared. Reloading...');
                setTimeout(function () { window.location.reload(); }, 1000);
            } else Core.showErrorToast(response.data);
        });
    });

    // Purge All Logs Button
    $(document).on('click', '#rss-ai-purge-all-logs', function (e) {
        e.preventDefault();
        if (!confirm('Are you sure you want to DELETE ALL LOGS? This cannot be undone.')) return;
        var $btn = $(this); $btn.prop('disabled', true).text('Purging...');
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_purge_logs', mode: 'all', nonce: Core.nonce }, function (response) {
            $btn.prop('disabled', false).text('Purge All Logs');
            if (response.success) {
                Core.showSuccessToast('All logs purged. Reloading...');
                setTimeout(function () { window.location.reload(); }, 1000);
            } else Core.showErrorToast(response.data);
        });
    });

    $(document).on('click', '.rss-ai-reprocess, .rss-ai-variant', function (e) {
        e.preventDefault();
        var $btn = $(this), postId = $btn.data('post-id'),
            action = $btn.hasClass('rss-ai-reprocess') ? 'rss_ai_rewriter_reprocess_post' : 'rss_ai_rewriter_generate_variant_post';

        $btn.prop('disabled', true).text('Working...');
        $.post(Core.ajaxUrl, { action: action, nonce: Core.nonce, post_id: postId }, function (response) {
            $btn.prop('disabled', false).text('Action'); // Reset text simplified
            if (response.success) Core.showSuccessToast('Success');
            else Core.showErrorToast(response.data);
        });
    });

    $(document).on('click', '.rss-ai-delete-log', function (e) {
        e.preventDefault();
        if (!confirm('Delete log?')) return;
        var $btn = $(this), id = $btn.data('log-id');

        $btn.prop('disabled', true);
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_delete_log', nonce: Core.nonce, log_id: id }, function (response) {
            if (response.success) {
                Core.showSuccessToast('Deleted');
                $('tr[data-log-id="' + id + '"]').fadeOut(300, function () { $(this).remove(); updateBadges(); });
            } else Core.showErrorToast(response.data);
        });
    });

    // Bulk Delete
    $(document).on('click', '#bulk-delete-logs', function (e) {
        e.preventDefault();
        var ids = $('.log-select:checked').map(function () { return $(this).data('log-id'); }).get();
        if (ids.length === 0) return;
        if (!confirm('Delete ' + ids.length + ' logs?')) return;

        var $btn = $(this); $btn.prop('disabled', true);
        $.post(Core.ajaxUrl, { action: 'rss_ai_rewriter_bulk_delete_logs', nonce: Core.nonce, log_ids: ids }, function (response) {
            if (response.success) {
                Core.showSuccessToast('Deleted');
                ids.forEach(function (id) {
                    $('tr[data-log-id="' + id + '"]').fadeOut(300, function () { $(this).remove(); updateBadges(); });
                });
            } else Core.showErrorToast(response.data);
            $btn.prop('disabled', false);
        });
    });


    // Select All
    // Select All
    $(document).on('change', '#select-all-logs-table', function () {
        $('.log-select').prop('checked', $(this).is(':checked'));
        updateBulkButtons();
    });
    $(document).on('change', '.log-select', function () { updateBulkButtons(); });

    updateBadges();
});
