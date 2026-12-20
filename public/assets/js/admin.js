(function () {
    'use strict';

    // Mobile sidebar toggle
    var sidebar = document.getElementById('adm-sidebar');
    var backdrop = document.getElementById('adm-backdrop');
    var openBtn = document.getElementById('adm-open-sidebar');
    var closeBtn = document.getElementById('adm-close-sidebar');

    function setSidebar(open) {
        if (!sidebar || !backdrop) return;
        sidebar.classList.toggle('is-open', open);
        backdrop.hidden = !open;
    }

    if (openBtn) openBtn.addEventListener('click', function () { setSidebar(true); });
    if (closeBtn) closeBtn.addEventListener('click', function () { setSidebar(false); });
    if (backdrop) backdrop.addEventListener('click', function () { setSidebar(false); });

    // Password reveal toggles
    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-toggle-password]');
        if (!btn) return;
        var input = document.querySelector(btn.getAttribute('data-toggle-password'));
        if (!input) return;
        var isPwd = input.type === 'password';
        input.type = isPwd ? 'text' : 'password';
        btn.textContent = isPwd ? 'Hide' : 'Show';
    });

    // Confirm forms (e.g. Delete advertisement)
    document.addEventListener('submit', function (ev) {
        var form = ev.target.closest('form[data-confirm]');
        if (!form) return;
        var msg = form.getAttribute('data-confirm') || 'Are you sure?';
        if (!window.confirm(msg)) {
            ev.preventDefault();
        }
    });

    // Sandboxed Ad Preview Modal
    var modal = document.getElementById('ad-preview-modal');
    var frame = document.getElementById('ad-preview-frame');
    var modalTitle = document.getElementById('ad-preview-title');

    function openModal(title, src, srcdoc) {
        if (!modal || !frame) return;
        if (modalTitle) modalTitle.textContent = title || 'Advertisement Preview';
        if (src) {
            frame.removeAttribute('srcdoc');
            frame.src = src;
        } else {
            frame.removeAttribute('src');
            var safeDraft = (srcdoc || '').replace(/(\b(?:src|href|poster)\s*=\s*["'])\/\/([a-z0-9.-]+\.[a-z]{2,})/gi, '$1https://$2');
            frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><meta name="referrer" content="no-referrer-when-downgrade"><style>html,body{margin:0;padding:16px;min-height:120px;font-family:system-ui,sans-serif;background:#f8f9fb;color:#111;display:flex;flex-direction:column;align-items:center;justify-content:center;overflow:auto;}img,iframe{max-width:100%;border:0;}</style></head><body>' + safeDraft + '</body></html>';
        }
        modal.hidden = false;
    }

    function closeModal() {
        if (!modal || !frame) return;
        modal.hidden = true;
        frame.removeAttribute('src');
        frame.removeAttribute('srcdoc');
    }

    document.addEventListener('click', function (ev) {
        var savedBtn = ev.target.closest('[data-preview-ad-id]');
        if (savedBtn) {
            var id = savedBtn.getAttribute('data-preview-ad-id');
            var name = savedBtn.getAttribute('data-preview-ad-name') || 'Advertisement';
            var adminBase = (document.body && document.body.getAttribute('data-admin-path')) || '/rz-manage';
            openModal('Preview: ' + name, adminBase + '/ad-preview.php?id=' + encodeURIComponent(id), null);
            return;
        }
        if (ev.target.closest('[data-close-modal]')) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && modal && !modal.hidden) closeModal();
    });

    // Reveal iframe-only helper links when embedded; only autofocus inputs in top-level browsing context
    var isEmbedded = false;
    try {
        isEmbedded = window.self !== window.top;
    } catch (e) {
        isEmbedded = true;
    }
    if (isEmbedded) {
        document.querySelectorAll('[data-iframe-only]').forEach(function (el) {
            el.hidden = false;
        });
    } else {
        var autoEl = document.querySelector('[data-autofocus]');
        if (autoEl && typeof autoEl.focus === 'function') {
            autoEl.focus();
        }
    }

    var draftPreviewBtn = document.getElementById('preview-draft-ad-btn');
    var adCodeInput = document.getElementById('ad_code');
    var adNameInput = document.getElementById('ad_name');
    if (draftPreviewBtn && adCodeInput) {
        draftPreviewBtn.addEventListener('click', function () {
            var name = adNameInput ? adNameInput.value.trim() : '';
            var title = name ? ('Preview: ' + name) : 'Draft Advertisement Preview';
            openModal(title, null, adCodeInput.value || '<p style="color:#666">Enter HTML/JS ad code to preview.</p>');
        });
    }

    // Toggle provider-specific fields in Settings -> Download Engine
    var providerSelect = document.getElementById('api_provider');
    function syncProviderSections() {
        if (!providerSelect) return;
        var val = providerSelect.value || '';
        var isYt = val === 'ytdlp';
        var isHttp = val === 'rapidapi' || val === 'meta_graph' || val === 'generic_json';
        document.querySelectorAll('[data-provider-section="ytdlp"]').forEach(function (el) {
            el.hidden = !isYt;
        });
        document.querySelectorAll('[data-provider-section="http_api"]').forEach(function (el) {
            el.hidden = !isHttp;
        });
        // Disable hidden URL input validation so switching to yt-dlp never stalls form submit
        var ep = document.getElementById('api_endpoint');
        if (ep) ep.disabled = !isHttp;
    }
    if (providerSelect) {
        providerSelect.addEventListener('change', syncProviderSections);
        syncProviderSections();
    }

    // Dashboard charts
    var dashEl = document.getElementById('dash-chart-data');
    var currentDashRange = '7d';

    function renderDashboardCharts() {
        if (!dashEl || !window.ReelZyCharts) return;
        var data = JSON.parse(dashEl.textContent || '{}');
        var trendCanvas = document.getElementById('dash-trend-chart');
        var breakCanvas = document.getElementById('dash-breakdown-chart');

        var series = data[currentDashRange];
        if (trendCanvas && series) {
            window.ReelZyCharts.line(trendCanvas, series.labels || [], [
                { label: 'Page Views', data: series.views || [], color: '#8B5CF6', fill: 'rgba(139,92,246,0.22)' },
                { label: 'Unique Visitors', data: series.visitors || [], color: '#EC4899', fill: 'rgba(236,72,153,0.14)' },
                { label: 'Downloads', data: series.downloads || [], color: '#10B981', fill: null }
            ]);
        }
        if (breakCanvas && data.breakdown) {
            window.ReelZyCharts.groupedBar(breakCanvas, ['Video (MP4)', 'Audio (MP3)'], [
                { label: 'Success', data: [data.breakdown.video_success || 0, data.breakdown.audio_success || 0], color: '#10B981' },
                { label: 'Failed', data: [data.breakdown.video_failed || 0, data.breakdown.audio_failed || 0], color: '#EF4444' }
            ]);
        }
    }

    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-dash-range]');
        if (!btn) return;
        currentDashRange = btn.getAttribute('data-dash-range') || '7d';
        document.querySelectorAll('[data-dash-range]').forEach(function (b) {
            b.classList.toggle('is-active', b === btn);
        });
        renderDashboardCharts();
    });

    // Analytics charts
    var anEl = document.getElementById('an-chart-data');
    function renderAnalyticsCharts() {
        if (!anEl || !window.ReelZyCharts) return;
        var data = JSON.parse(anEl.textContent || '{}');
        var tCanvas = document.getElementById('an-traffic-chart');
        var dCanvas = document.getElementById('an-downloads-chart');
        var devCanvas = document.getElementById('an-device-chart');

        if (tCanvas) {
            window.ReelZyCharts.line(tCanvas, data.labels || [], [
                { label: 'Page Views', data: data.views || [], color: '#8B5CF6', fill: 'rgba(139,92,246,0.22)' },
                { label: 'Visitors', data: data.visitors || [], color: '#EC4899', fill: 'rgba(236,72,153,0.14)' }
            ]);
        }
        if (dCanvas) {
            window.ReelZyCharts.line(dCanvas, data.labels || [], [
                { label: 'Video', data: data.video || [], color: '#8B5CF6', fill: 'rgba(139,92,246,0.18)' },
                { label: 'Audio', data: data.audio || [], color: '#EC4899', fill: 'rgba(236,72,153,0.14)' }
            ]);
        }
        if (devCanvas && Array.isArray(data.devices)) {
            window.ReelZyCharts.donut(devCanvas, data.devices);
        }
    }

    function renderAll() {
        renderDashboardCharts();
        renderAnalyticsCharts();
    }

    renderAll();
    document.addEventListener('reelzy:themechange', renderAll);
    var resizeTimer = null;
    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(renderAll, 140);
    });
})();
