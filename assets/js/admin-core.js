/**
 * RSS AI Rewriter - Core Logic
 * Handles initialization, global helpers, and shared state.
 *
 * JS CLIENT CORE: Do not break the global namespace 'RSS_AI_Admin'.
 * ================================================================
 */

window.RSS_AI_Admin = (function ($) {
    'use strict';

    if (typeof rssAiRewriterAjax === 'undefined') {
        console.error('RSS AI Rewriter: AJAX object missing');
        return {};
    }

    // --- Public Helper Functions ---

    function getErrorMessage(data) {
        if (!data) return 'Unknown error';
        if (typeof data === 'string') return data;
        if (Array.isArray(data)) {
            if (data.length > 0 && typeof data[0] === 'string') return data.join('. ');
        }
        if (data.message && typeof data.message === 'string') return data.message;
        if (typeof data === 'object') {
            try { return JSON.stringify(data); } catch (e) { return 'Object error'; }
        }
        return String(data);
    }

    function showSuccessToast(message) {
        var msg = getErrorMessage(message);
        var $toast = $('<div class="rss-ai-toast success">' + msg + '</div>');
        $('body').append($toast);
        $toast.fadeIn(300).delay(3000).fadeOut(300, function () { $(this).remove(); });
    }

    function showErrorToast(message) {
        var msg = getErrorMessage(message);
        var $toast = $('<div class="rss-ai-toast error">' + msg + '</div>');
        $('body').append($toast);
        $toast.fadeIn(300).delay(4000).fadeOut(300, function () { $(this).remove(); });
    }

    // --- Tab Switching Logic (Global) ---
    $(document).ready(function () {
        // Init Tabs if they exist
        // (Existing tab logic from PHP rendering usually handles itself via CSS, 
        // but if we add JS tab switching later, it goes here)
        console.log('RSS AI Rewriter: Core initialized');
    });

    // Expose public API
    return {
        getErrorMessage: getErrorMessage,
        showSuccessToast: showSuccessToast,
        showErrorToast: showErrorToast,
        ajaxUrl: rssAiRewriterAjax.ajax_url,
        nonce: rssAiRewriterAjax.nonce
    };

})(jQuery);
