<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;
use ReelZy\Helpers\View;

$siteName = $settings['site_name'] ?? 'ReelZy';
$audioReady = (bool) ($ffmpegStatus['available'] ?? false);
$defaultBitrate = (int) ($defaultBitrate ?? 192);
?>

<?= View::capture('partials/ad_slot', ['slotKey' => 'audio_top']) ?>

<section class="rz-hero">
    <div class="rz-hero-glow rz-hero-glow-audio" aria-hidden="true"></div>
    <div class="rz-container rz-hero-inner">
        <div class="rz-mode-switch" role="tablist" aria-label="Downloader mode">
            <a href="/" class="rz-mode-pill" role="tab" aria-selected="false">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
                Reel Video (MP4)
            </a>
            <a href="/reel-audio" class="rz-mode-pill is-active" role="tab" aria-selected="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                Reel Audio (MP3)
            </a>
        </div>

        <h1 class="rz-hero-title">
            Instagram Reel <span class="rz-gradient-text">Audio Downloader</span>
        </h1>
        <p class="rz-hero-subtitle">
            Extract crisp MP3 audio tracks from supported public Instagram Reels. Listen in the built-in preview player before downloading.
        </p>

        <div class="rz-tool-card" data-downloader="audio">
            <?php if (!$apiConfigured || !$audioReady): ?>
                <div class="rz-notice rz-notice-warn" role="status">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <div>
                        <strong>Temporarily unavailable.</strong> <?= !$apiConfigured ? 'Audio downloads are currently being set up. Please check back shortly.' : 'Audio conversion is temporarily unavailable. Please check back shortly.' ?>
                    </div>
                </div>
            <?php endif; ?>

            <form class="rz-input-form" id="audio-download-form" novalidate>
                <label for="audio-url-input" class="rz-sr-only">Instagram Reel URL</label>
                <div class="rz-input-group">
                    <span class="rz-input-icon" aria-hidden="true">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                    </span>
                    <input
                        type="url"
                        id="audio-url-input"
                        name="url"
                        class="rz-url-input"
                        placeholder="https://www.instagram.com/reel/..."
                        value="<?= Security::e($prefillUrl ?? '') ?>"
                        autocomplete="off"
                        spellcheck="false"
                        inputmode="url"
                        required
                    >
                    <div class="rz-input-controls">
                        <button type="button" class="rz-btn-chip" id="clear-url-btn" <?= ($prefillUrl ?? '') === '' ? 'hidden' : '' ?> aria-label="Clear URL">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                            <span>Clear</span>
                        </button>
                        <button type="button" class="rz-btn-chip" id="paste-url-btn" aria-label="Paste URL from clipboard">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            <span>Paste</span>
                        </button>
                    </div>
                </div>

                <button type="submit" class="rz-btn-primary rz-submit-btn" id="submit-audio-btn">
                    <span class="rz-btn-label">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                        Fetch Audio
                    </span>
                    <span class="rz-btn-spinner" aria-hidden="true"></span>
                </button>
            </form>

            <div class="rz-audio-options">
                <label class="rz-bitrate-label" for="audio-bitrate">MP3 Quality:</label>
                <div class="rz-bitrate-pills" id="audio-bitrate">
                    <?php foreach ([128, 192, 256, 320] as $br): ?>
                        <label class="rz-bitrate-opt">
                            <input type="radio" name="bitrate" value="<?= $br ?>" <?= $br === $defaultBitrate ? 'checked' : '' ?>>
                            <span><?= $br ?> kbps</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <p class="rz-tool-hint">
                Public Reels only. Only extract audio from content you own or have permission to download.
            </p>

            <!-- Dynamic feedback alert -->
            <div class="rz-alert" id="tool-alert" role="alert" hidden></div>

            <!-- Loading skeleton -->
            <div class="rz-loader" id="tool-loader" aria-live="polite" hidden>
                <div class="rz-loader-bar"><span></span></div>
                <p class="rz-loader-text" id="loader-status-text">Validating Instagram Reel URL…</p>
                <div class="rz-skeleton-audio">
                    <div class="rz-skel rz-skel-art"></div>
                    <div class="rz-skel-meta">
                        <div class="rz-skel rz-skel-line rz-w-50"></div>
                        <div class="rz-skel rz-skel-line rz-w-80"></div>
                        <div class="rz-skel rz-skel-wave"></div>
                    </div>
                </div>
            </div>

            <!-- Audio preview result card -->
            <div class="rz-result" id="audio-result" hidden>
                <div class="rz-audio-card">
                    <div class="rz-audio-top">
                        <div class="rz-audio-art" id="audio-art-wrap">
                            <img id="audio-thumb" alt="Reel audio cover artwork" loading="lazy" hidden>
                            <div class="rz-audio-art-fallback" id="audio-art-fallback" aria-hidden="true">
                                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                            </div>
                        </div>
                        <div class="rz-audio-info">
                            <div class="rz-result-author" id="audio-author" hidden></div>
                            <h2 class="rz-result-title" id="audio-title"></h2>
                            <div class="rz-meta-pills" id="audio-meta-pills"></div>
                        </div>
                    </div>

                    <audio id="result-audio-element" preload="metadata"></audio>

                    <div class="rz-player">
                        <button type="button" class="rz-play-btn" id="audio-play-btn" aria-label="Play audio">
                            <svg class="rz-play-ico" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                            <svg class="rz-pause-ico" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" hidden><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                        </button>

                        <div class="rz-player-track">
                            <div class="rz-waveform" id="audio-waveform" role="slider" tabindex="0" aria-label="Audio playback progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div>
                            <div class="rz-player-times">
                                <span id="audio-time-current">0:00</span>
                                <span id="audio-time-total">0:00</span>
                            </div>
                        </div>

                        <button type="button" class="rz-mute-btn" id="audio-mute-btn" aria-label="Mute audio">
                            <svg class="rz-vol-on" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/></svg>
                            <svg class="rz-vol-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="23" y1="9" x2="17" y2="15"/><line x1="17" y1="9" x2="23" y2="15"/></svg>
                        </button>
                    </div>

                    <div class="rz-audio-actions">
                        <a href="#" class="rz-btn-primary" id="download-mp3-btn" download>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            Download MP3
                        </a>
                        <a href="/" class="rz-btn-secondary" id="switch-to-video-btn">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
                            Download Video (MP4)
                        </a>
                        <button type="button" class="rz-btn-ghost" id="reset-result-btn">
                            Extract another
                        </button>
                    </div>
                    <p class="rz-expiry-note">Preview and download links stay active briefly and are removed automatically.</p>
                </div>
            </div>
        </div>

        <ul class="rz-trust-strip" aria-label="Audio converter highlights">
            <li>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                High-Quality MP3
            </li>
            <li>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                128–320 kbps Stereo
            </li>
            <li>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                Instant In-Browser Preview
            </li>
        </ul>
    </div>
</section>

<section class="rz-section" id="how-it-works">
    <div class="rz-container">
        <div class="rz-section-head">
            <span class="rz-eyebrow">3 Quick Steps</span>
            <h2>How to extract MP3 audio from a Reel</h2>
            <p>Convert supported Instagram Reels into lightweight MP3 files directly in your browser.</p>
        </div>

        <ol class="rz-steps">
            <li class="rz-step">
                <span class="rz-step-num">01</span>
                <h3>Paste the Reel URL</h3>
                <p>Copy a public Instagram Reel link that you own or have permission to save and paste it above.</p>
            </li>
            <li class="rz-step">
                <span class="rz-step-num">02</span>
                <h3>Choose MP3 quality &amp; fetch</h3>
                <p>Pick your preferred bitrate (128, 192, 256, or 320 kbps) and click <strong>Fetch Audio</strong>.</p>
            </li>
            <li class="rz-step">
                <span class="rz-step-num">03</span>
                <h3>Listen &amp; download MP3</h3>
                <p>Press Play to confirm the audio track, duration, and clarity, then save it with <strong>Download MP3</strong>.</p>
            </li>
        </ol>
    </div>
</section>

<?= View::capture('partials/ad_slot', ['slotKey' => 'audio_between']) ?>

<section class="rz-section rz-section-alt" id="faq">
    <div class="rz-container rz-container-narrow">
        <div class="rz-section-head">
            <span class="rz-eyebrow">Audio FAQ</span>
            <h2>Frequently Asked Questions</h2>
        </div>

        <div class="rz-faq-list">
            <?php foreach ($faqs as $faq): ?>
                <details class="rz-faq-item">
                    <summary>
                        <span><?= Security::e($faq['q']) ?></span>
                        <svg class="rz-faq-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                    </summary>
                    <p><?= Security::e($faq['a']) ?></p>
                </details>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?= View::capture('partials/ad_slot', ['slotKey' => 'audio_bottom']) ?>

<section class="rz-section rz-section-seo">
    <div class="rz-container rz-container-narrow">
        <article class="rz-prose">
            <h2>Clean Reel-to-MP3 conversion in your browser</h2>
            <p>
                The <?= Security::e($siteName) ?> <strong>Instagram Reel Audio Downloader</strong> works independently from the video tool, turning supported public Reel tracks into clear, ready-to-play stereo MP3 files. Temporary files are removed automatically after your download window ends.
            </p>
            <p>
                Looking for the full video instead? Head back to our <a href="/">Instagram Reels Downloader</a> to preview and save the MP4 clip.
            </p>
        </article>
    </div>
</section>
