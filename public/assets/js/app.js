(function () {
    'use strict';

    // Mobile header drawer
    var mobToggle = document.querySelector('[data-mobile-nav-toggle]');
    var mobNav = document.getElementById('mobile-nav');
    if (mobToggle && mobNav) {
        mobToggle.addEventListener('click', function () {
            var expanded = mobToggle.getAttribute('aria-expanded') === 'true';
            mobToggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
            mobNav.hidden = expanded;
        });
    }

    var card = document.querySelector('[data-downloader]');
    if (!card) return;

    var mode = card.getAttribute('data-downloader'); // 'video' | 'audio'
    var isAudio = mode === 'audio';

    var form = document.getElementById(isAudio ? 'audio-download-form' : 'video-download-form');
    var input = document.getElementById(isAudio ? 'audio-url-input' : 'reel-url-input');
    var pasteBtn = document.getElementById('paste-url-btn');
    var clearBtn = document.getElementById('clear-url-btn');
    var submitBtn = document.getElementById(isAudio ? 'submit-audio-btn' : 'submit-video-btn');
    var alertBox = document.getElementById('tool-alert');
    var loader = document.getElementById('tool-loader');
    var loaderText = document.getElementById('loader-status-text');
    var resultBox = document.getElementById(isAudio ? 'audio-result' : 'video-result');
    var resetBtn = document.getElementById('reset-result-btn');

    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') || '' : '';

    var stageTimer = null;

    function syncClearBtn() {
        if (!clearBtn || !input) return;
        clearBtn.hidden = input.value.trim() === '';
    }

    function showAlert(message, type) {
        if (!alertBox) return;
        alertBox.className = 'rz-alert rz-alert-' + (type || 'error');
        alertBox.textContent = message;
        alertBox.hidden = false;
    }

    function hideAlert() {
        if (!alertBox) return;
        alertBox.hidden = true;
        alertBox.textContent = '';
    }

    function setLoading(active) {
        if (submitBtn) {
            submitBtn.disabled = active;
            submitBtn.classList.toggle('is-loading', active);
        }
        if (input) input.disabled = active;
        if (loader) loader.hidden = !active;

        if (stageTimer) {
            clearInterval(stageTimer);
            stageTimer = null;
        }
        if (active && loaderText) {
            var stages = isAudio
                ? [
                    'Checking Instagram Reel URL…',
                    'Loading Reel details…',
                    'Preparing MP3 audio…',
                    'Finalizing audio preview…'
                ]
                : [
                    'Checking Instagram Reel URL…',
                    'Loading Reel details…',
                    'Preparing video & thumbnail…',
                    'Finalizing video preview…'
                ];
            var idx = 0;
            loaderText.textContent = stages[0];
            stageTimer = setInterval(function () {
                if (idx < stages.length - 1) {
                    idx += 1;
                    loaderText.textContent = stages[idx];
                }
            }, 2200);
        }
    }

    function isLikelyInstagramReel(raw) {
        var val = raw.trim();
        if (!val) return false;
        if (/^(?:www\.|m\.)?instagram\.com\//i.test(val)) {
            val = 'https://' + val;
        }
        try {
            var u = new URL(val);
            var host = u.hostname.toLowerCase();
            if (host !== 'instagram.com' && host !== 'www.instagram.com' && host !== 'm.instagram.com') {
                return false;
            }
            return /^\/(?:[A-Za-z0-9._]{1,64}\/)?(?:reel|reels)\/[A-Za-z0-9_-]{5,32}(?:\/.*)?$/i.test(u.pathname);
        } catch (e) {
            return false;
        }
    }

    function makePill(text) {
        var span = document.createElement('span');
        span.className = 'rz-meta-pill';
        span.textContent = text;
        return span;
    }

    function formatTime(sec) {
        if (!isFinite(sec) || sec < 0) return '0:00';
        var total = Math.floor(sec);
        var m = Math.floor(total / 60);
        var s = total % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    function resetResult() {
        if (resultBox) resultBox.hidden = true;
        if (!isAudio) {
            var vp = document.getElementById('result-video-player');
            if (vp) {
                vp.pause();
                vp.removeAttribute('src');
                vp.removeAttribute('poster');
                vp.load();
            }
        } else {
            var ae = document.getElementById('result-audio-element');
            if (ae) {
                ae.pause();
                ae.removeAttribute('src');
                ae.load();
            }
            updatePlayIcon(false);
        }
    }

    if (input) {
        input.addEventListener('input', function () {
            syncClearBtn();
            hideAlert();
        });
        syncClearBtn();
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            input.value = '';
            syncClearBtn();
            hideAlert();
            resetResult();
            input.focus();
        });
    }

    if (pasteBtn) {
        pasteBtn.addEventListener('click', function () {
            if (!navigator.clipboard || !navigator.clipboard.readText) {
                input.focus();
                showAlert('Clipboard access is restricted in this browser. Press Ctrl+V (or Cmd+V) to paste your link.', 'info');
                return;
            }
            navigator.clipboard.readText().then(function (text) {
                if (text && text.trim()) {
                    input.value = text.trim();
                    syncClearBtn();
                    hideAlert();
                    input.focus();
                } else {
                    showAlert('Your clipboard is empty. Copy an Instagram Reel link first.', 'info');
                }
            }).catch(function () {
                input.focus();
                showAlert('Browser blocked clipboard paste. Press Ctrl+V (or Cmd+V) inside the input box.', 'info');
            });
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            resetResult();
            input.value = '';
            syncClearBtn();
            hideAlert();
            input.focus();
            card.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    }

    // Audio custom waveform player setup
    var audioEl = document.getElementById('result-audio-element');
    var playBtn = document.getElementById('audio-play-btn');
    var muteBtn = document.getElementById('audio-mute-btn');
    var waveformEl = document.getElementById('audio-waveform');
    var curTimeEl = document.getElementById('audio-time-current');
    var totTimeEl = document.getElementById('audio-time-total');
    var waveBars = [];

    function buildWaveform(seedText) {
        if (!waveformEl) return;
        waveformEl.textContent = '';
        waveBars = [];
        var seed = 17;
        for (var c = 0; c < seedText.length; c++) {
            seed = (seed * 31 + seedText.charCodeAt(c)) % 10000;
        }
        var barCount = 44;
        for (var i = 0; i < barCount; i++) {
            var bar = document.createElement('span');
            bar.className = 'rz-wave-bar';
            var wave = Math.abs(Math.sin((i + seed * 0.1) * 0.42) * 0.65 + Math.cos((i + seed * 0.05) * 0.9) * 0.35);
            var pct = Math.max(18, Math.min(100, Math.round(wave * 100)));
            bar.style.height = pct + '%';
            waveformEl.appendChild(bar);
            waveBars.push(bar);
        }
    }

    function updateWaveformProgress(ratio) {
        var clamped = Math.max(0, Math.min(1, ratio || 0));
        var activeCount = Math.round(clamped * waveBars.length);
        for (var i = 0; i < waveBars.length; i++) {
            waveBars[i].classList.toggle('is-played', i < activeCount);
        }
        if (waveformEl) {
            waveformEl.setAttribute('aria-valuenow', String(Math.round(clamped * 100)));
        }
    }

    function updatePlayIcon(playing) {
        if (!playBtn) return;
        var pIco = playBtn.querySelector('.rz-play-ico');
        var paIco = playBtn.querySelector('.rz-pause-ico');
        if (pIco) pIco.hidden = playing;
        if (paIco) paIco.hidden = !playing;
        playBtn.setAttribute('aria-label', playing ? 'Pause audio' : 'Play audio');
    }

    if (isAudio && audioEl) {
        if (playBtn) {
            playBtn.addEventListener('click', function () {
                if (audioEl.paused) {
                    audioEl.play().catch(function () {});
                } else {
                    audioEl.pause();
                }
            });
        }
        audioEl.addEventListener('play', function () { updatePlayIcon(true); });
        audioEl.addEventListener('pause', function () { updatePlayIcon(false); });
        audioEl.addEventListener('ended', function () {
            updatePlayIcon(false);
            updateWaveformProgress(0);
        });
        audioEl.addEventListener('loadedmetadata', function () {
            if (totTimeEl && isFinite(audioEl.duration)) {
                totTimeEl.textContent = formatTime(audioEl.duration);
            }
        });
        audioEl.addEventListener('timeupdate', function () {
            if (curTimeEl) curTimeEl.textContent = formatTime(audioEl.currentTime);
            if (isFinite(audioEl.duration) && audioEl.duration > 0) {
                updateWaveformProgress(audioEl.currentTime / audioEl.duration);
            }
        });
        if (waveformEl) {
            waveformEl.addEventListener('click', function (ev) {
                if (!isFinite(audioEl.duration) || audioEl.duration <= 0) return;
                var rect = waveformEl.getBoundingClientRect();
                var ratio = Math.max(0, Math.min(1, (ev.clientX - rect.left) / rect.width));
                audioEl.currentTime = ratio * audioEl.duration;
                updateWaveformProgress(ratio);
            });
            waveformEl.addEventListener('keydown', function (ev) {
                if (!isFinite(audioEl.duration) || audioEl.duration <= 0) return;
                if (ev.key === 'ArrowRight') {
                    audioEl.currentTime = Math.min(audioEl.duration, audioEl.currentTime + 5);
                } else if (ev.key === 'ArrowLeft') {
                    audioEl.currentTime = Math.max(0, audioEl.currentTime - 5);
                }
            });
        }
        if (muteBtn) {
            muteBtn.addEventListener('click', function () {
                audioEl.muted = !audioEl.muted;
                var on = muteBtn.querySelector('.rz-vol-on');
                var off = muteBtn.querySelector('.rz-vol-off');
                if (on) on.hidden = audioEl.muted;
                if (off) off.hidden = !audioEl.muted;
                muteBtn.setAttribute('aria-label', audioEl.muted ? 'Unmute audio' : 'Mute audio');
            });
        }
    }

    function renderVideoResult(data) {
        var player = document.getElementById('result-video-player');
        var authorEl = document.getElementById('result-author');
        var titleEl = document.getElementById('result-title');
        var pillsEl = document.getElementById('result-meta-pills');
        var dlBtn = document.getElementById('download-mp4-btn');
        var audioLink = document.getElementById('switch-to-audio-btn');

        if (player) {
            if (data.thumbnail_url) {
                player.setAttribute('poster', data.thumbnail_url);
            } else {
                player.removeAttribute('poster');
            }
            player.src = data.preview_url;
            player.load();
        }
        if (authorEl) {
            if (data.author) {
                authorEl.textContent = '@' + data.author;
                authorEl.hidden = false;
            } else {
                authorEl.hidden = true;
            }
        }
        if (titleEl) {
            titleEl.textContent = data.title || ('Instagram Reel (' + data.shortcode + ')');
        }
        if (pillsEl) {
            pillsEl.textContent = '';
            pillsEl.appendChild(makePill(data.format || 'MP4'));
            if (data.resolution) pillsEl.appendChild(makePill(data.resolution));
            if (data.duration_formatted) pillsEl.appendChild(makePill(data.duration_formatted));
            if (data.size_formatted) pillsEl.appendChild(makePill(data.size_formatted));
        }
        if (dlBtn) {
            dlBtn.href = data.download_url;
            dlBtn.setAttribute('download', 'reelzy-' + (data.shortcode || 'reel') + '.mp4');
        }
        if (audioLink && data.audio_page_url) {
            audioLink.href = data.audio_page_url;
        }
        resultBox.hidden = false;
    }

    function renderAudioResult(data) {
        var thumb = document.getElementById('audio-thumb');
        var fallback = document.getElementById('audio-art-fallback');
        var authorEl = document.getElementById('audio-author');
        var titleEl = document.getElementById('audio-title');
        var pillsEl = document.getElementById('audio-meta-pills');
        var dlBtn = document.getElementById('download-mp3-btn');
        var videoLink = document.getElementById('switch-to-video-btn');

        if (thumb && fallback) {
            if (data.thumbnail_url) {
                thumb.src = data.thumbnail_url;
                thumb.hidden = false;
                fallback.hidden = true;
            } else {
                thumb.hidden = true;
                fallback.hidden = false;
            }
        }
        if (authorEl) {
            if (data.author) {
                authorEl.textContent = '@' + data.author;
                authorEl.hidden = false;
            } else {
                authorEl.hidden = true;
            }
        }
        if (titleEl) {
            titleEl.textContent = data.title || ('Reel Audio (' + data.shortcode + ')');
        }
        if (pillsEl) {
            pillsEl.textContent = '';
            pillsEl.appendChild(makePill('MP3'));
            if (data.bitrate_kbps) pillsEl.appendChild(makePill(data.bitrate_kbps + ' kbps'));
            if (data.sample_rate) pillsEl.appendChild(makePill((data.sample_rate / 1000).toFixed(1).replace(/\.0$/, '') + ' kHz'));
            if (data.duration_formatted) pillsEl.appendChild(makePill(data.duration_formatted));
            if (data.size_formatted) pillsEl.appendChild(makePill(data.size_formatted));
        }

        buildWaveform(data.shortcode || 'reelzy');
        updateWaveformProgress(0);
        if (curTimeEl) curTimeEl.textContent = '0:00';
        if (totTimeEl) totTimeEl.textContent = data.duration_formatted || '0:00';

        if (audioEl) {
            audioEl.src = data.preview_url;
            audioEl.load();
        }
        if (dlBtn) {
            dlBtn.href = data.download_url;
            dlBtn.setAttribute('download', 'reelzy-' + (data.shortcode || 'audio') + '.mp3');
        }
        if (videoLink && data.video_page_url) {
            videoLink.href = data.video_page_url;
        }
        resultBox.hidden = false;
    }

    if (form) {
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            hideAlert();
            var url = input.value.trim();

            if (!url) {
                showAlert('Please paste a public Instagram Reel URL first.', 'error');
                input.focus();
                return;
            }
            if (!isLikelyInstagramReel(url)) {
                showAlert('Please enter a valid public Instagram Reel URL (for example, https://www.instagram.com/reel/SHORTCODE/).', 'error');
                input.focus();
                return;
            }

            resetResult();
            setLoading(true);

            var payload = { url: url };
            if (isAudio) {
                var checked = card.querySelector('input[name="bitrate"]:checked');
                if (checked) payload.bitrate = parseInt(checked.value, 10);
            }

            var endpoint = isAudio ? '/api/fetch-audio.php' : '/api/fetch-video.php';

            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload)
            })
            .then(function (resp) {
                return resp.json().catch(function () {
                    return { ok: false, error: 'Something went wrong. Please try again in a moment.' };
                });
            })
            .then(function (json) {
                setLoading(false);
                if (!json || !json.ok || !json.data) {
                    var severity = (json && json.code === 'SERVICE_UNAVAILABLE') ? 'warn' : 'error';
                    showAlert((json && json.error) ? json.error : 'Unable to process this Reel right now.', severity);
                    return;
                }
                if (isAudio) {
                    renderAudioResult(json.data);
                } else {
                    renderVideoResult(json.data);
                }
            })
            .catch(function () {
                setLoading(false);
                showAlert('Network error while contacting the server. Please check your connection and try again.', 'error');
            });
        });
    }

    // Monitor active ad slots: reveal spacing/label only once an ad actually renders,
    // and auto-size friendly isolated ad iframes so empty/unfilled slots never look like placeholders.
    function initAdSlots() {
        var wraps = document.querySelectorAll('.rz-ad-wrap[data-ad-slot]');
        if (!wraps.length) return;
        var ignoredTags = { SCRIPT: 1, STYLE: 1, LINK: 1, META: 1, NOSCRIPT: 1, TEMPLATE: 1 };

        function hasVisibleInline(el) {
            var ins = el.querySelector('ins.adsbygoogle');
            if (ins && ins.getAttribute('data-ad-status') === 'unfilled') return false;
            var children = el.children;
            for (var i = 0; i < children.length; i++) {
                var child = children[i];
                if (ignoredTags[child.tagName]) continue;
                if (child.tagName === 'IMG') {
                    if (child.complete && child.naturalWidth > 0 && child.naturalHeight > 0) return true;
                    continue;
                }
                if (child.tagName === 'INS' && child.getAttribute('data-ad-status') === 'filled') return true;
                var rect = child.getBoundingClientRect();
                if (rect.width > 8 && rect.height > 8) return true;
            }
            var cloneText = '';
            for (var j = 0; j < el.childNodes.length; j++) {
                if (el.childNodes[j].nodeType === 3) cloneText += el.childNodes[j].nodeValue || '';
            }
            return cloneText.trim().length > 0 && el.getBoundingClientRect().height > 8;
        }

        function inspectFrame(frame) {
            var explicitH = parseInt(frame.getAttribute('data-ad-h') || '0', 10) || 0;
            try {
                var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
                if (!doc || !doc.body) return false;
                var body = doc.body;
                var filled = false;
                var children = body.children;
                var maxH = 0;
                for (var i = 0; i < children.length; i++) {
                    var ch = children[i];
                    if (ignoredTags[ch.tagName]) continue;
                    if (ch.tagName === 'IMG') {
                        if (ch.complete && ch.naturalWidth > 0 && ch.naturalHeight > 0) {
                            filled = true;
                            maxH = Math.max(maxH, ch.getBoundingClientRect().height || ch.naturalHeight);
                        }
                        continue;
                    }
                    if (ch.tagName === 'IFRAME' || ch.tagName === 'OBJECT' || ch.tagName === 'EMBED') {
                        var ir = ch.getBoundingClientRect();
                        if (ir.width > 8 && ir.height > 8) {
                            filled = true;
                            maxH = Math.max(maxH, ir.height);
                        }
                        continue;
                    }
                    var r = ch.getBoundingClientRect();
                    if (r.width > 8 && r.height > 8) {
                        filled = true;
                        maxH = Math.max(maxH, r.height);
                    }
                }
                if (!filled && body.innerText && body.innerText.trim().length > 0) {
                    var sh = body.scrollHeight || 0;
                    if (sh > 8) {
                        filled = true;
                        maxH = sh;
                    }
                }
                if (filled) {
                    var targetH = explicitH > 0 ? Math.max(explicitH, Math.min(600, Math.ceil(maxH))) : Math.min(600, Math.max(20, Math.ceil(maxH)));
                    frame.style.height = targetH + 'px';
                    frame.setAttribute('height', String(targetH));
                    return true;
                }
                if (explicitH === 0) {
                    frame.style.height = '0px';
                } else if (frame._rzReadyToCollapse) {
                    frame.style.height = '0px';
                }
                return false;
            } catch (e) {
                // Navigated cross-origin by an ad network — treat as active/filled
                if (explicitH > 0) frame.style.height = explicitH + 'px';
                else frame.style.height = '100px';
                return true;
            }
        }

        wraps.forEach(function (wrap) {
            var units = wrap.querySelectorAll('.rz-ad-unit');
            function refresh() {
                var anyFilled = false;
                units.forEach(function (unit) {
                    var frame = unit.querySelector('iframe.rz-ad-frame[data-ad-frame="1"]');
                    if (frame) {
                        if (inspectFrame(frame)) anyFilled = true;
                    } else if (hasVisibleInline(unit)) {
                        anyFilled = true;
                    }
                });
                wrap.classList.toggle('is-filled', anyFilled);
            }

            units.forEach(function (unit) {
                var frame = unit.querySelector('iframe.rz-ad-frame[data-ad-frame="1"]');
                if (frame) {
                    function bindFrameObservers() {
                        try {
                            var doc = frame.contentDocument;
                            if (!doc || !doc.body || frame._rzObserved) return;
                            frame._rzObserved = true;
                            if (typeof MutationObserver !== 'undefined') {
                                new MutationObserver(refresh).observe(doc.body, { childList: true, subtree: true, attributes: true });
                            }
                            if (typeof ResizeObserver !== 'undefined') {
                                new ResizeObserver(refresh).observe(doc.body);
                            }
                            doc.body.querySelectorAll('img').forEach(function (img) {
                                img.addEventListener('load', refresh);
                                img.addEventListener('error', refresh);
                            });
                        } catch (e) { /* cross-origin */ }
                    }
                    frame.addEventListener('load', function () {
                        bindFrameObservers();
                        refresh();
                        window.setTimeout(function () {
                            frame._rzReadyToCollapse = true;
                            refresh();
                        }, 2500);
                    });
                    bindFrameObservers();
                } else {
                    if (typeof MutationObserver !== 'undefined') {
                        new MutationObserver(refresh).observe(unit, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-ad-status', 'style', 'class'] });
                    }
                    if (typeof ResizeObserver !== 'undefined') {
                        new ResizeObserver(refresh).observe(unit);
                    }
                    unit.querySelectorAll('img').forEach(function (img) {
                        img.addEventListener('load', refresh);
                        img.addEventListener('error', refresh);
                    });
                }
            });

            refresh();
            window.setTimeout(refresh, 400);
            window.setTimeout(refresh, 1500);
            window.setTimeout(function () {
                units.forEach(function (unit) {
                    var frame = unit.querySelector('iframe.rz-ad-frame[data-ad-frame="1"]');
                    if (frame) frame._rzReadyToCollapse = true;
                });
                refresh();
            }, 3500);
        });
    }

    initAdSlots();
})();
