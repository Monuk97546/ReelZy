<?php

declare(strict_types=1);

use ReelZy\Helpers\Response;
use ReelZy\Helpers\Security;

$tabs = [
    'general' => 'General & Branding',
    'seo'     => 'SEO Metadata',
    'api'     => 'Download Engine',
    'media'   => 'FFmpeg & Storage',
    'ads'     => 'Ad Settings',
    'system'  => 'System Check',
];
$activeProvider = (string) ($settings['api_provider'] ?? 'ytdlp');
$ytOk = !empty($ytdlp['available']);
$apiStatus = $activeProvider === 'ytdlp'
    ? ($ytOk ? 'connected' : 'error')
    : ($apiConfigured ? ($settings['api_last_test_status'] ?? 'untested') : 'unconfigured');
$ffOk = !empty($ffmpeg['available']) && !empty($ffmpeg['has_mp3']);
?>

<nav class="adm-tabs" aria-label="Settings sections">
    <?php foreach ($tabs as $k => $label): ?>
        <a href="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=<?= $k ?>" class="adm-tab<?= $tab === $k ? ' is-active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'general'): ?>
    <section class="adm-card">
        <div class="adm-card-head"><h2>General &amp; Branding</h2></div>
        <form method="post" action="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=general" enctype="multipart/form-data" class="adm-form adm-form-max">
            <?= $csrfField ?>
            <input type="hidden" name="section" value="general">

            <div class="adm-form-row">
                <div class="adm-field">
                    <label for="site_name">Website Name</label>
                    <input type="text" id="site_name" name="site_name" value="<?= Security::e($settings['site_name'] ?? 'ReelZy') ?>" required maxlength="80">
                </div>
                <div class="adm-field">
                    <label for="site_tagline">Tagline</label>
                    <input type="text" id="site_tagline" name="site_tagline" value="<?= Security::e($settings['site_tagline'] ?? '') ?>" maxlength="160">
                </div>
            </div>

            <div class="adm-field">
                <label for="site_description">Website Description</label>
                <textarea id="site_description" name="site_description" rows="3" maxlength="1000"><?= Security::e($settings['site_description'] ?? '') ?></textarea>
            </div>

            <div class="adm-form-row">
                <div class="adm-field">
                    <label for="site_logo">Custom Logo (PNG, JPG, WEBP, SVG &middot; max 2 MB)</label>
                    <input type="file" id="site_logo" name="site_logo" accept=".png,.jpg,.jpeg,.webp,.svg">
                    <?php if (!empty($settings['site_logo'])): ?>
                        <div class="adm-upload-preview">
                            <img src="<?= Security::e($settings['site_logo']) ?>" alt="Current logo">
                            <label><input type="checkbox" name="remove_logo" value="1"> Remove custom logo (use default RZ)</label>
                        </div>
                    <?php else: ?>
                        <span class="adm-help">Currently using the built-in gradient RZ vector logo.</span>
                    <?php endif; ?>
                </div>
                <div class="adm-field">
                    <label for="site_favicon">Custom Favicon (PNG, ICO, SVG &middot; max 1 MB)</label>
                    <input type="file" id="site_favicon" name="site_favicon" accept=".png,.ico,.svg">
                    <?php if (!empty($settings['site_favicon'])): ?>
                        <div class="adm-upload-preview">
                            <img src="<?= Security::e($settings['site_favicon']) ?>" alt="Current favicon">
                            <label><input type="checkbox" name="remove_favicon" value="1"> Remove custom favicon</label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <hr class="adm-divider">

            <div class="adm-field">
                <label for="contact_email">Contact Email</label>
                <input type="email" id="contact_email" name="contact_email" value="<?= Security::e($settings['contact_email'] ?? '') ?>" placeholder="support@yourdomain.com">
            </div>
            <div class="adm-field">
                <label for="contact_info">Contact Page Text</label>
                <textarea id="contact_info" name="contact_info" rows="3" maxlength="2000"><?= Security::e($settings['contact_info'] ?? '') ?></textarea>
            </div>

            <hr class="adm-divider">

            <label class="adm-switch adm-switch-warn">
                <input type="checkbox" name="maintenance_mode" value="1" <?= ($settings['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?>>
                <span>
                    <strong>Enable Maintenance Mode</strong>
                    <small>Shows a maintenance screen (HTTP 503) to public visitors. The admin panel stays accessible.</small>
                </span>
            </label>
            <div class="adm-field">
                <label for="maintenance_message">Maintenance Message</label>
                <input type="text" id="maintenance_message" name="maintenance_message" value="<?= Security::e($settings['maintenance_message'] ?? '') ?>" maxlength="500">
            </div>

            <button type="submit" class="adm-btn adm-btn-primary">Save General Settings</button>
        </form>
    </section>

<?php elseif ($tab === 'seo'): ?>
    <section class="adm-card">
        <div class="adm-card-head"><h2>SEO Metadata</h2></div>
        <form method="post" action="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=seo" class="adm-form adm-form-max">
            <?= $csrfField ?>
            <input type="hidden" name="section" value="seo">

            <h3 class="adm-subhead">Homepage (Instagram Reels Downloader)</h3>
            <div class="adm-field">
                <label for="seo_title">SEO Title</label>
                <input type="text" id="seo_title" name="seo_title" value="<?= Security::e($settings['seo_title'] ?? '') ?>" maxlength="160">
            </div>
            <div class="adm-field">
                <label for="seo_description">Meta Description</label>
                <textarea id="seo_description" name="seo_description" rows="2" maxlength="320"><?= Security::e($settings['seo_description'] ?? '') ?></textarea>
            </div>
            <div class="adm-field">
                <label for="seo_keywords">Keywords</label>
                <input type="text" id="seo_keywords" name="seo_keywords" value="<?= Security::e($settings['seo_keywords'] ?? '') ?>" maxlength="400">
            </div>

            <hr class="adm-divider">

            <h3 class="adm-subhead">Audio Page (Instagram Reel Audio Downloader)</h3>
            <div class="adm-field">
                <label for="seo_audio_title">SEO Title</label>
                <input type="text" id="seo_audio_title" name="seo_audio_title" value="<?= Security::e($settings['seo_audio_title'] ?? '') ?>" maxlength="160">
            </div>
            <div class="adm-field">
                <label for="seo_audio_description">Meta Description</label>
                <textarea id="seo_audio_description" name="seo_audio_description" rows="2" maxlength="320"><?= Security::e($settings['seo_audio_description'] ?? '') ?></textarea>
            </div>
            <div class="adm-field">
                <label for="seo_audio_keywords">Keywords</label>
                <input type="text" id="seo_audio_keywords" name="seo_audio_keywords" value="<?= Security::e($settings['seo_audio_keywords'] ?? '') ?>" maxlength="400">
            </div>

            <p class="adm-help">Dynamic sitemap: <a href="/sitemap.xml" target="_blank" class="adm-link">/sitemap.xml</a> &middot; Robots: <a href="/robots.txt" target="_blank" class="adm-link">/robots.txt</a></p>

            <button type="submit" class="adm-btn adm-btn-primary">Save SEO Settings</button>
        </form>
    </section>

<?php elseif ($tab === 'api'): ?>
    <?php $isYtDlp = $activeProvider === 'ytdlp'; $isHttpApi = in_array($activeProvider, ['rapidapi', 'meta_graph', 'generic_json'], true); ?>
    <section class="adm-card">
        <div class="adm-card-head adm-card-head-wrap">
            <div>
                <h2>Download Engine &amp; Provider</h2>
                <p class="adm-muted">Use <strong>yt-dlp</strong> directly without an API key, or switch to an authorized HTTP API (credentials are encrypted at rest with AES-256-GCM).</p>
            </div>
            <form method="post" action="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=api">
                <?= $csrfField ?>
                <input type="hidden" name="section" value="test_api">
                <button type="submit" class="adm-btn adm-btn-secondary">Test Connection</button>
            </form>
        </div>

        <div class="adm-conn-box adm-conn-<?= Security::e($apiStatus) ?>">
            <span class="adm-pill <?= $apiStatus === 'connected' ? 'adm-pill-ok' : ($apiStatus === 'error' ? 'adm-pill-err' : 'adm-pill-warn') ?>">
                <?= Security::e($isYtDlp ? ($ytOk ? 'Ready' : 'Unavailable') : ucfirst($apiStatus)) ?>
            </span>
            <div>
                <?php if ($isYtDlp && $ytOk): ?>
                    <strong>yt-dlp v<?= Security::e((string) ($ytdlp['version'] ?? '')) ?> is ready<?= !empty($ytdlp['bundled']) ? ' (built-in, no setup needed)' : ' (no API key needed)' ?>.</strong>
                    <small class="adm-muted"><?= !empty($ytdlp['bundled']) ? 'Using bundled <code>bin/yt-dlp</code>' : ('Binary: <code>' . Security::e((string) ($ytdlp['binary'] ?? '')) . '</code>') ?><?= !empty($ytdlp['python']) ? ' via Python' : '' ?><?= $ffOk ? ' &middot; FFmpeg ready for HD audio+video merge' : ' &middot; Install FFmpeg for DASH HD merge &amp; MP3' ?></small>
                <?php elseif ($isYtDlp && !$ytOk): ?>
                    <strong>yt-dlp is selected, but not ready yet.</strong>
                    <small class="adm-muted"><?= Security::e((string) ($ytdlp['reason'] ?? 'Install yt-dlp or set its binary path below.')) ?></small>
                <?php else: ?>
                    <strong><?= Security::e($settings['api_last_test_message'] ?? 'No provider configured.') ?></strong>
                    <?php if (!empty($settings['api_last_test_at'])): ?>
                        <small class="adm-muted">Last checked: <?= Security::e($settings['api_last_test_at']) ?> UTC</small>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$hasAppKey): ?>
            <div class="adm-alert adm-alert-warning" data-provider-section="http_api"<?= !$isHttpApi ? ' hidden' : '' ?>>
                <code>APP_KEY</code> is not set in <code>config/env.php</code>. Generate one with <code>php -r "echo bin2hex(random_bytes(32));"</code> before saving an API key.
            </div>
        <?php endif; ?>

        <form method="post" action="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=api" class="adm-form adm-form-max">
            <?= $csrfField ?>
            <input type="hidden" name="section" value="api">

            <div class="adm-field">
                <label for="api_provider">Extraction Provider</label>
                <select id="api_provider" name="api_provider">
                    <?php foreach ($providers as $key => $label): ?>
                        <option value="<?= Security::e($key) ?>" <?= $activeProvider === $key ? 'selected' : '' ?>>
                            <?= Security::e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="adm-form" data-provider-section="ytdlp"<?= !$isYtDlp ? ' hidden' : '' ?>>
                <div class="adm-field">
                    <label for="ytdlp_path">Custom yt-dlp Binary Path (optional)</label>
                    <input type="text" id="ytdlp_path" name="ytdlp_path" value="<?= Security::e($settings['ytdlp_path'] ?? '') ?>" placeholder="Leave blank to use built-in bin/yt-dlp">
                    <span class="adm-help">
                        <strong>Built-in <code>yt-dlp</code> is already bundled at <code>bin/yt-dlp</code></strong> and works automatically (leave this blank). It launches directly through Python 3, so Termux and <code>noexec</code> storage work without <code>chmod +x</code> or <code>termux-fix-shebang</code>.
                        Only fill this in if you want to override it with a separate <code>yt-dlp</code> binary. Requires PHP <code>proc_open()</code> and Python 3 (or a standalone binary).
                    </span>
                </div>
            </div>

            <div class="adm-form" data-provider-section="http_api"<?= !$isHttpApi ? ' hidden' : '' ?>>
            <div class="adm-field">
                <label for="api_endpoint">API Endpoint URL (HTTPS)</label>
                <input type="url" id="api_endpoint" name="api_endpoint" value="<?= Security::e($settings['api_endpoint'] ?? '') ?>" placeholder="https://api.example.com/v1/instagram/reel">
                <span class="adm-help">For Meta Graph API, leave blank to default to <code>https://graph.instagram.com/v21.0/me/media</code>.</span>
            </div>

            <div class="adm-form-row" data-provider-field="rapidapi">
                <div class="adm-field">
                    <label for="api_host">X-RapidAPI-Host (RapidAPI only)</label>
                    <input type="text" id="api_host" name="api_host" value="<?= Security::e($settings['api_host'] ?? '') ?>" placeholder="instagram-downloader-api.p.rapidapi.com">
                </div>
                <div class="adm-field">
                    <label for="api_method">HTTP Method</label>
                    <select id="api_method" name="api_method">
                        <option value="GET" <?= ($settings['api_method'] ?? 'GET') === 'GET' ? 'selected' : '' ?>>GET</option>
                        <option value="POST" <?= ($settings['api_method'] ?? 'GET') === 'POST' ? 'selected' : '' ?>>POST (JSON)</option>
                    </select>
                </div>
            </div>

            <div class="adm-field">
                <label for="api_key">API Key / Access Token</label>
                <input type="password" id="api_key" name="api_key" autocomplete="new-password" placeholder="<?= $maskedKey !== '' ? Security::e('Saved: ' . $maskedKey . ' (leave blank to keep)') : 'Enter API key or access token' ?>">
                <?php if ($maskedKey !== ''): ?>
                    <label class="adm-inline-check"><input type="checkbox" name="clear_api_key" value="1"> Remove saved API key</label>
                <?php endif; ?>
            </div>

            <div class="adm-form-row">
                <div class="adm-field">
                    <label for="api_url_param">URL Parameter Name</label>
                    <input type="text" id="api_url_param" name="api_url_param" value="<?= Security::e($settings['api_url_param'] ?? 'url') ?>" placeholder="url">
                </div>
                <div class="adm-field">
                    <label for="api_auth_header">Auth Header (Custom API)</label>
                    <input type="text" id="api_auth_header" name="api_auth_header" value="<?= Security::e($settings['api_auth_header'] ?? 'Authorization') ?>" placeholder="Authorization or X-API-Key">
                </div>
                <div class="adm-field">
                    <label for="api_auth_prefix">Auth Prefix (optional)</label>
                    <input type="text" id="api_auth_prefix" name="api_auth_prefix" value="<?= Security::e($settings['api_auth_prefix'] ?? 'Bearer') ?>" placeholder="Bearer">
                </div>
            </div>

            <details class="adm-details">
                <summary>Advanced: Extra Headers, Allowed CDN Hosts &amp; JSON Field Mapping</summary>
                <div class="adm-details-body">
                    <div class="adm-field">
                        <label for="api_extra_headers">Extra Request Headers (one <code>Header: Value</code> per line)</label>
                        <textarea id="api_extra_headers" name="api_extra_headers" rows="3" class="adm-code-input" placeholder="X-Custom-Header: value"><?= Security::e($settings['api_extra_headers'] ?? '') ?></textarea>
                    </div>
                    <div class="adm-field">
                        <label for="api_allowed_media_hosts">Additional Trusted Media CDN Hosts (comma-separated)</label>
                        <input type="text" id="api_allowed_media_hosts" name="api_allowed_media_hosts" value="<?= Security::e($settings['api_allowed_media_hosts'] ?? '') ?>" placeholder="cdn.myprovider.com">
                        <span class="adm-help"><code>cdninstagram.com</code>, <code>fbcdn.net</code>, and <code>instagram.com</code> are allowlisted automatically.</span>
                    </div>
                    <p class="adm-help">Optional dot-notation overrides (e.g. <code>data.video_url</code>, <code>data.0.thumb</code>). Leave empty for automatic field detection.</p>
                    <div class="adm-form-row">
                        <div class="adm-field"><label for="api_path_video">Video URL path</label><input type="text" id="api_path_video" name="api_path_video" value="<?= Security::e($settings['api_path_video'] ?? '') ?>" placeholder="data.video_url"></div>
                        <div class="adm-field"><label for="api_path_thumbnail">Thumbnail path</label><input type="text" id="api_path_thumbnail" name="api_path_thumbnail" value="<?= Security::e($settings['api_path_thumbnail'] ?? '') ?>" placeholder="data.thumbnail"></div>
                    </div>
                    <div class="adm-form-row">
                        <div class="adm-field"><label for="api_path_title">Title / Caption path</label><input type="text" id="api_path_title" name="api_path_title" value="<?= Security::e($settings['api_path_title'] ?? '') ?>" placeholder="data.title"></div>
                        <div class="adm-field"><label for="api_path_author">Author path</label><input type="text" id="api_path_author" name="api_path_author" value="<?= Security::e($settings['api_path_author'] ?? '') ?>" placeholder="data.author"></div>
                        <div class="adm-field"><label for="api_path_duration">Duration path</label><input type="text" id="api_path_duration" name="api_path_duration" value="<?= Security::e($settings['api_path_duration'] ?? '') ?>" placeholder="data.duration"></div>
                    </div>
                </div>
            </details>
            </div>

            <button type="submit" class="adm-btn adm-btn-primary">Save Download Settings</button>
        </form>
    </section>

<?php elseif ($tab === 'media'): ?>
    <section class="adm-card">
        <div class="adm-card-head"><h2>FFmpeg &amp; Media Storage</h2></div>

        <div class="adm-conn-box <?= $ffOk ? 'adm-conn-connected' : 'adm-conn-unconfigured' ?>">
            <span class="adm-pill <?= $ffOk ? 'adm-pill-ok' : 'adm-pill-warn' ?>"><?= $ffOk ? 'Ready' : 'Unavailable' ?></span>
            <div>
                <?php if ($ffOk): ?>
                    <strong>FFmpeg <?= Security::e((string) $ffmpeg['version']) ?> detected with MP3 encoder (libmp3lame).</strong>
                    <small class="adm-muted">Binary: <code><?= Security::e((string) $ffmpeg['binary']) ?></code><?= !empty($ffmpeg['ffprobe']) ? ' &middot; ffprobe available' : '' ?></small>
                <?php else: ?>
                    <strong>Audio extraction requires FFmpeg (with libmp3lame).</strong>
                    <small class="adm-muted"><?= Security::e((string) $ffmpeg['reason']) ?></small>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" action="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=media" class="adm-form adm-form-max">
            <?= $csrfField ?>
            <input type="hidden" name="section" value="media">

            <div class="adm-field">
                <label for="ffmpeg_path">Custom FFmpeg Binary Path (optional)</label>
                <input type="text" id="ffmpeg_path" name="ffmpeg_path" value="<?= Security::e($settings['ffmpeg_path'] ?? '') ?>" placeholder="Leave blank for auto-detection (e.g. /usr/bin/ffmpeg)">
            </div>

            <div class="adm-form-row">
                <div class="adm-field">
                    <label for="default_audio_bitrate">Default MP3 Bitrate</label>
                    <select id="default_audio_bitrate" name="default_audio_bitrate">
                        <?php foreach ([128, 192, 256, 320] as $br): ?>
                            <option value="<?= $br ?>" <?= (int) ($settings['default_audio_bitrate'] ?? 192) === $br ? 'selected' : '' ?>><?= $br ?> kbps</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label for="max_file_size_mb">Max Media Size (MB)</label>
                    <input type="number" id="max_file_size_mb" name="max_file_size_mb" min="10" max="500" value="<?= (int) ($settings['max_file_size_mb'] ?? 150) ?>">
                </div>
                <div class="adm-field">
                    <label for="temp_file_ttl_minutes">Temp File TTL (minutes)</label>
                    <input type="number" id="temp_file_ttl_minutes" name="temp_file_ttl_minutes" min="5" max="180" value="<?= (int) ($settings['temp_file_ttl_minutes'] ?? 20) ?>">
                </div>
                <div class="adm-field">
                    <label for="max_concurrent_jobs">Max Concurrent Jobs</label>
                    <input type="number" id="max_concurrent_jobs" name="max_concurrent_jobs" min="1" max="16" value="<?= (int) ($settings['max_concurrent_jobs'] ?? 4) ?>">
                </div>
            </div>

            <button type="submit" class="adm-btn adm-btn-primary">Save Media Settings</button>
        </form>

        <hr class="adm-divider">

        <div class="adm-temp-row">
            <div>
                <strong>Temporary Storage (<code>storage/temp/</code>)</strong>
                <p class="adm-muted"><?= (int) $tempStats['files'] ?> cached media file(s) &middot; <?= Security::e(Response::formatBytes((int) $tempStats['bytes'])) ?>. Expired files are pruned automatically every few minutes.</p>
            </div>
            <form method="post" action="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=media">
                <?= $csrfField ?>
                <input type="hidden" name="section" value="clean_temp">
                <button type="submit" class="adm-btn adm-btn-secondary">Clean Temp Files Now</button>
            </form>
        </div>
    </section>

<?php elseif ($tab === 'ads'): ?>
    <section class="adm-card">
        <div class="adm-card-head">
            <h2>Advertisement Visibility Settings</h2>
            <a href="<?= Security::e(Security::adminPath()) ?>/advertisements.php" class="adm-link">Manage ad units &rarr;</a>
        </div>
        <form method="post" action="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=ads" class="adm-form adm-form-max">
            <?= $csrfField ?>
            <input type="hidden" name="section" value="ads">
            <label class="adm-switch adm-switch-master">
                <input type="checkbox" name="ads_enabled" value="1" <?= ($settings['ads_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span><strong>Enable Advertisements Globally</strong></span>
            </label>
            <label class="adm-switch">
                <input type="checkbox" name="ads_show_label" value="1" <?= ($settings['ads_show_label'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span>Show "Advertisement" label above active placements</span>
            </label>
            <hr class="adm-divider">
            <div class="adm-switch-list">
                <?php foreach ($placements as $key => $label): ?>
                    <label class="adm-switch">
                        <input type="checkbox" name="placement_<?= Security::e($key) ?>" value="1" <?= ($settings['ad_placement_' . $key] ?? '1') === '1' ? 'checked' : '' ?>>
                        <span><?= Security::e($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <button type="submit" class="adm-btn adm-btn-primary">Save Ad Settings</button>
        </form>
    </section>

<?php elseif ($tab === 'system'): ?>
    <section class="adm-card">
        <div class="adm-card-head">
            <h2>Hosting Compatibility &amp; Environment</h2>
            <span class="adm-muted">DB: <?= Security::e($dbVersion) ?></span>
        </div>
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Check</th>
                        <th>Requirement</th>
                        <th>Status</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($checks as $c): ?>
                        <tr>
                            <td><strong><?= Security::e($c['label']) ?></strong></td>
                            <td class="adm-muted"><?= $c['required'] ? 'Required' : 'Recommended' ?></td>
                            <td>
                                <span class="adm-pill <?= $c['status'] === 'ok' ? 'adm-pill-ok' : ($c['status'] === 'warn' ? 'adm-pill-warn' : 'adm-pill-err') ?>">
                                    <?= Security::e(strtoupper($c['status'])) ?>
                                </span>
                            </td>
                            <td class="adm-muted"><?= Security::e($c['detail']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
