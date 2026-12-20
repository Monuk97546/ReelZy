<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;
use ReelZy\Helpers\View;

$siteName = $settings['site_name'] ?? 'ReelZy';
$tagline = $settings['site_tagline'] ?? 'Download Reels. Save Your Vibes.';
?>

<?= View::capture('partials/ad_slot', ['slotKey' => 'homepage_top']) ?>

<section class="rz-hero">
    <div class="rz-hero-glow" aria-hidden="true"></div>
    <div class="rz-container rz-hero-inner">
        <div class="rz-mode-switch" role="tablist" aria-label="Downloader mode">
            <a href="/" class="rz-mode-pill is-active" role="tab" aria-selected="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
                Reel Video (MP4)
            </a>
            <a href="/reel-audio" class="rz-mode-pill" role="tab" aria-selected="false">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                Reel Audio (MP3)
            </a>
        </div>

        <h1 class="rz-hero-title">
            Instagram Reels <span class="rz-gradient-text">Downloader</span>
        </h1>
        <p class="rz-hero-subtitle">
            <strong><?= Security::e($tagline) ?></strong> Paste any public Instagram Reel link you own or have permission to save to preview and download crisp MP4 video instantly.
        </p>

        <div class="rz-tool-card" data-downloader="video">
            <?php if (!$apiConfigured): ?>
                <div class="rz-notice rz-notice-warn" role="status">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <div>
                        <strong>Temporarily unavailable.</strong> Reel downloads are currently being set up. Please check back shortly.
                    </div>
                </div>
            <?php endif; ?>

            <form class="rz-input-form" id="video-download-form" novalidate>
                <label for="reel-url-input" class="rz-sr-only">Instagram Reel URL</label>
                <div class="rz-input-group">
                    <span class="rz-input-icon" aria-hidden="true">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                    </span>
                    <input
                        type="url"
                        id="reel-url-input"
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
                <button type="submit" class="rz-btn-primary rz-submit-btn" id="submit-video-btn">
                    <span class="rz-btn-label">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        Download Reel
                    </span>
                    <span class="rz-btn-spinner" aria-hidden="true"></span>
                </button>
            </form>

            <p class="rz-tool-hint">
                Public Reels only. Only download videos you own or have permission to save.
            </p>

            <!-- Dynamic feedback alert -->
            <div class="rz-alert" id="tool-alert" role="alert" hidden></div>

            <!-- Loading skeleton -->
            <div class="rz-loader" id="tool-loader" aria-live="polite" hidden>
                <div class="rz-loader-bar"><span></span></div>
                <p class="rz-loader-text" id="loader-status-text">Validating Instagram Reel URL…</p>
                <div class="rz-skeleton-video">
                    <div class="rz-skel rz-skel-frame"></div>
                    <div class="rz-skel-meta">
                        <div class="rz-skel rz-skel-line rz-w-40"></div>
                        <div class="rz-skel rz-skel-line rz-w-90"></div>
                        <div class="rz-skel rz-skel-line rz-w-70"></div>
                        <div class="rz-skel rz-skel-pills"></div>
                        <div class="rz-skel rz-skel-btn"></div>
                    </div>
                </div>
            </div>

            <!-- Video preview result -->
            <div class="rz-result" id="video-result" hidden>
                <div class="rz-video-result-grid">
                    <div class="rz-video-stage">
                        <video id="result-video-player" controls playsinline preload="metadata"></video>
                    </div>
                    <div class="rz-result-details">
                        <div class="rz-result-author" id="result-author" hidden></div>
                        <h2 class="rz-result-title" id="result-title"></h2>
                        <div class="rz-meta-pills" id="result-meta-pills"></div>

                        <div class="rz-result-actions">
                            <a href="#" class="rz-btn-primary rz-btn-full" id="download-mp4-btn" download>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                Download MP4
                            </a>
                            <a href="/reel-audio" class="rz-btn-secondary rz-btn-full" id="switch-to-audio-btn">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                                Extract Audio (MP3)
                            </a>
                            <button type="button" class="rz-btn-ghost" id="reset-result-btn">
                                Download another Reel
                            </button>
                        </div>
                        <p class="rz-expiry-note">Preview &amp; download link stays active briefly and is automatically removed from temporary storage.</p>
                    </div>
                </div>
            </div>
        </div>

        <ul class="rz-trust-strip" aria-label="Service highlights">
            <li>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                Original HD MP4
            </li>
            <li>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                No Login Required
            </li>
            <li>
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                Auto-Cleaned Temp Files
            </li>
        </ul>
    </div>
</section>

<section class="rz-section" id="how-it-works">
    <div class="rz-container">
        <div class="rz-section-head">
            <span class="rz-eyebrow">Simple 3-Step Workflow</span>
            <h2>How to download an Instagram Reel</h2>
            <p>Save your public Reels in seconds from any desktop or mobile browser—no apps or browser extensions needed.</p>
        </div>

        <ol class="rz-steps">
            <li class="rz-step">
                <span class="rz-step-num">01</span>
                <h3>Copy the Reel link</h3>
                <p>Open the public Instagram Reel, tap the share or menu icon, and choose <strong>Copy link</strong>.</p>
            </li>
            <li class="rz-step">
                <span class="rz-step-num">02</span>
                <h3>Paste &amp; fetch</h3>
                <p>Paste the URL into the ReelZy box above and click <strong>Download Reel</strong> to load the video.</p>
            </li>
            <li class="rz-step">
                <span class="rz-step-num">03</span>
                <h3>Preview &amp; save MP4</h3>
                <p>Verify the video preview and details, then hit <strong>Download MP4</strong>—or jump straight to MP3 audio extraction.</p>
            </li>
        </ol>
    </div>
</section>

<?= View::capture('partials/ad_slot', ['slotKey' => 'homepage_between']) ?>

<section class="rz-section rz-section-alt" id="features">
    <div class="rz-container">
        <div class="rz-section-head">
            <span class="rz-eyebrow">Why <?= Security::e($siteName) ?></span>
            <h2>Built for speed, clarity, and privacy</h2>
            <p>Everything you expect from a modern media utility without intrusive popups or bloated pages.</p>
        </div>

        <div class="rz-features-grid">
            <article class="rz-feature-card">
                <div class="rz-feature-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                </div>
                <h3>Fast &amp; Reliable</h3>
                <p>Processes and prepares supported public Reels smoothly so you can preview and save them quickly.</p>
            </article>
            <article class="rz-feature-card">
                <div class="rz-feature-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
                </div>
                <h3>Original MP4 Quality</h3>
                <p>Preserves crisp MP4 video quality so playback stays sharp across phones, tablets, and desktops.</p>
            </article>
            <article class="rz-feature-card">
                <div class="rz-feature-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                </div>
                <h3>Dedicated Audio Tool</h3>
                <p>Need just the soundtrack or voiceover? Switch to the <a href="/reel-audio">Reel Audio Downloader</a> to save clean MP3 files.</p>
            </article>
            <article class="rz-feature-card">
                <div class="rz-feature-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                </div>
                <h3>Mobile-First Responsive</h3>
                <p>Designed cleanly for iPhone, Android, tablets, and desktop browsers with one-tap clipboard paste.</p>
            </article>
            <article class="rz-feature-card">
                <div class="rz-feature-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </div>
                <h3>Privacy &amp; Compliance</h3>
                <p>Never asks for your Instagram login, respects private-account protections, and purges temporary files automatically.</p>
            </article>
            <article class="rz-feature-card">
                <div class="rz-feature-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </div>
                <h3>Light &amp; Dark Themes</h3>
                <p>Toggle between a crisp daylight interface and a deep obsidian dark mode anytime from the header.</p>
            </article>
        </div>
    </div>
</section>

<section class="rz-section" id="faq">
    <div class="rz-container rz-container-narrow">
        <div class="rz-section-head">
            <span class="rz-eyebrow">Questions &amp; Answers</span>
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

<?= View::capture('partials/ad_slot', ['slotKey' => 'homepage_bottom']) ?>

<section class="rz-section rz-section-seo">
    <div class="rz-container rz-container-narrow">
        <article class="rz-prose">
            <h2>A clean way to archive your public Instagram Reels</h2>
            <p>
                Whether you are a creator backing up published short-form clips, editing a portfolio reel, or saving content you have written permission to repurpose, our <strong>Instagram Reels Downloader</strong> keeps the process direct. Simply supply the public Reel URL, confirm the embedded preview, and save the MP4 file straight to your device.
            </p>
            <p>
                When you only need the audio track for personal archiving or authorized editing, open our independent <a href="/reel-audio">Instagram Reel Audio Downloader</a> to preview and save the extracted MP3 file. Always honor creator rights, copyright laws, and Instagram's terms of service before downloading or reusing any media.
            </p>
        </article>
    </div>
</section>
