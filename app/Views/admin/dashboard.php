<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;

$apiBadgeClass = match ($apiStatus) {
    'connected' => 'adm-pill-ok',
    'error'     => 'adm-pill-err',
    default     => 'adm-pill-warn',
};
$providerKey = (string) ($settings['api_provider'] ?? 'ytdlp');
$isYtDlp = $providerKey === 'ytdlp';
$apiBadgeText = match ($apiStatus) {
    'connected'              => $isYtDlp ? 'Ready' : 'Connected',
    'configured', 'untested' => 'Configured (Untested)',
    'error'                  => $isYtDlp ? 'Unavailable' : 'Connection Error',
    default                  => 'Not Configured',
};
$providerLabel = match ($providerKey) {
    'ytdlp'        => 'yt-dlp' . (!empty($ytdlp['version']) ? (' v' . (string) $ytdlp['version']) : ' (Local CLI)'),
    'rapidapi'     => 'RapidAPI',
    'meta_graph'   => 'Meta Graph API',
    'generic_json' => 'Custom JSON API',
    'none'         => 'Disabled',
    default        => $providerKey !== '' ? strtoupper($providerKey) : 'None selected',
};
$ffOk = !empty($ffmpeg['available']) && !empty($ffmpeg['has_mp3']);
?>

<!-- Admin-only setup notice (never shown with technical paths on public pages) -->
<?php if (!$apiConfigured): ?>
    <div class="adm-alert adm-alert-warning" role="status">
        <?php if ($isYtDlp): ?>
            <strong>Action required:</strong> <code>yt-dlp</code> is selected as your download engine, but it is not ready on this server (<?= Security::e((string) ($ytdlp['reason'] ?? 'binary not detected')) ?>). Public visitors currently see a generic &ldquo;Temporarily unavailable&rdquo; notice.
        <?php else: ?>
            <strong>Action required:</strong> No download engine is connected yet. Public visitors currently see a generic &ldquo;Temporarily unavailable&rdquo; notice.
        <?php endif; ?>
        <div class="adm-alert-action">
            <a href="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=api">Configure Download Engine &rarr;</a>
        </div>
    </div>
<?php elseif (!$ffOk): ?>
    <div class="adm-alert adm-alert-warning" role="status">
        <strong>FFmpeg unavailable:</strong> Video downloads work, but MP3 audio extraction<?= $isYtDlp ? ' and HD DASH audio+video merging are' : ' is' ?> disabled until FFmpeg (with <code>libmp3lame</code>) is detected.
        <div class="adm-alert-action">
            <a href="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=media">Check FFmpeg Settings &rarr;</a>
        </div>
    </div>
<?php endif; ?>

<!-- Live System Status Strip -->
<section class="adm-status-strip" aria-label="System status">
    <a href="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=api" class="adm-status-item">
        <div>
            <span class="adm-status-label">Download Engine</span>
            <strong class="adm-status-val"><?= Security::e(($apiConfigured || $isYtDlp) ? $providerLabel : 'None selected') ?></strong>
        </div>
        <span class="adm-pill <?= $apiBadgeClass ?>"><?= $apiBadgeText ?></span>
    </a>
    <a href="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=media" class="adm-status-item">
        <div>
            <span class="adm-status-label">FFmpeg Engine</span>
            <strong class="adm-status-val"><?= !empty($ffmpeg['available']) ? 'v' . Security::e((string) $ffmpeg['version']) : 'Not detected' ?></strong>
        </div>
        <span class="adm-pill <?= $ffOk ? 'adm-pill-ok' : 'adm-pill-warn' ?>"><?= $ffOk ? 'MP3 Ready' : 'Unavailable' ?></span>
    </a>
    <a href="<?= Security::e(Security::adminPath()) ?>/settings.php?tab=general" class="adm-status-item">
        <div>
            <span class="adm-status-label">Site Status</span>
            <strong class="adm-status-val"><?= ($settings['maintenance_mode'] ?? '0') === '1' ? 'Maintenance Mode' : 'Public & Live' ?></strong>
        </div>
        <span class="adm-pill <?= ($settings['maintenance_mode'] ?? '0') === '1' ? 'adm-pill-warn' : 'adm-pill-ok' ?>"><?= ($settings['maintenance_mode'] ?? '0') === '1' ? 'Paused' : 'Online' ?></span>
    </a>
</section>

<!-- KPI Grid -->
<section class="adm-kpi-grid" aria-label="Key metrics">
    <article class="adm-kpi">
        <span class="adm-kpi-label">Total Website Visits</span>
        <strong class="adm-kpi-value"><?= number_format($traffic['total_visits']) ?></strong>
        <span class="adm-kpi-sub">Today's unique visitors: <b><?= number_format($traffic['today_visitors']) ?></b></span>
    </article>

    <article class="adm-kpi">
        <span class="adm-kpi-label">Total Page Views</span>
        <strong class="adm-kpi-value"><?= number_format($traffic['total_page_views']) ?></strong>
        <span class="adm-kpi-sub">Today: <b><?= number_format($traffic['today_views']) ?></b></span>
    </article>

    <article class="adm-kpi">
        <span class="adm-kpi-label">Video Downloads</span>
        <strong class="adm-kpi-value"><?= number_format($downloads['video_total']) ?></strong>
        <span class="adm-kpi-sub">
            <span class="adm-txt-ok"><?= number_format($downloads['video_success']) ?> ok</span> &middot;
            <span class="adm-txt-err"><?= number_format($downloads['video_failed']) ?> failed</span>
        </span>
    </article>

    <article class="adm-kpi">
        <span class="adm-kpi-label">Audio Downloads</span>
        <strong class="adm-kpi-value"><?= number_format($downloads['audio_total']) ?></strong>
        <span class="adm-kpi-sub">
            <span class="adm-txt-ok"><?= number_format($downloads['audio_success']) ?> ok</span> &middot;
            <span class="adm-txt-err"><?= number_format($downloads['audio_failed']) ?> failed</span>
        </span>
    </article>

    <article class="adm-kpi">
        <span class="adm-kpi-label">Weekly Statistics (7d)</span>
        <strong class="adm-kpi-value"><?= number_format($traffic['weekly_visitors']) ?></strong>
        <span class="adm-kpi-sub"><?= number_format($traffic['weekly_views']) ?> views &middot; <?= number_format($downloads['weekly_total']) ?> requests</span>
    </article>

    <article class="adm-kpi">
        <span class="adm-kpi-label">Monthly Statistics (30d)</span>
        <strong class="adm-kpi-value"><?= number_format($traffic['monthly_visitors']) ?></strong>
        <span class="adm-kpi-sub"><?= number_format($traffic['monthly_views']) ?> views &middot; <?= number_format($downloads['monthly_total']) ?> requests</span>
    </article>

    <article class="adm-kpi">
        <span class="adm-kpi-label">Successful Requests</span>
        <strong class="adm-kpi-value adm-txt-ok"><?= number_format($downloads['video_success'] + $downloads['audio_success']) ?></strong>
        <span class="adm-kpi-sub">Failed total: <span class="adm-txt-err"><?= number_format($downloads['video_failed'] + $downloads['audio_failed']) ?></span></span>
    </article>

    <article class="adm-kpi">
        <span class="adm-kpi-label">Active Advertisements</span>
        <strong class="adm-kpi-value"><?= number_format($adSummary['active']) ?></strong>
        <span class="adm-kpi-sub">of <?= number_format($adSummary['total']) ?> configured units</span>
    </article>
</section>

<!-- Charts -->
<section class="adm-charts-grid">
    <article class="adm-card adm-card-span-2">
        <div class="adm-card-head">
            <div>
                <h2>Traffic &amp; Download Trends</h2>
                <p class="adm-muted">Recorded from live visitor sessions and download logs.</p>
            </div>
            <div class="adm-seg" role="group" aria-label="Chart range">
                <button type="button" class="adm-seg-btn is-active" data-dash-range="7d">7D</button>
                <button type="button" class="adm-seg-btn" data-dash-range="30d">30D</button>
                <button type="button" class="adm-seg-btn" data-dash-range="12m">12M</button>
            </div>
        </div>
        <div class="adm-chart-wrap">
            <canvas id="dash-trend-chart" height="270"></canvas>
        </div>
        <div class="adm-legend">
            <span><i style="background:#8B5CF6"></i>Page Views</span>
            <span><i style="background:#EC4899"></i>Unique Visitors</span>
            <span><i style="background:#10B981"></i>Download Attempts</span>
        </div>
    </article>

    <article class="adm-card">
        <div class="adm-card-head">
            <div>
                <h2>Request Outcomes</h2>
                <p class="adm-muted">Video &amp; Audio totals.</p>
            </div>
        </div>
        <div class="adm-chart-wrap">
            <canvas id="dash-breakdown-chart" height="270"></canvas>
        </div>
        <div class="adm-legend">
            <span><i style="background:#10B981"></i>Success</span>
            <span><i style="background:#EF4444"></i>Failed</span>
        </div>
    </article>
</section>

<!-- Recent Activity & Recent Downloads -->
<section class="adm-two-col">
    <article class="adm-card">
        <div class="adm-card-head">
            <h2>Recent Download Requests</h2>
            <a href="<?= Security::e(Security::adminPath()) ?>/analytics.php" class="adm-link">View all &rarr;</a>
        </div>
        <?php if ($recentDownloads === []): ?>
            <p class="adm-empty">No download requests recorded yet.</p>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Domain</th>
                            <th>Status</th>
                            <th>When (UTC)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentDownloads as $row): ?>
                            <tr>
                                <td><span class="adm-tag"><?= Security::e(strtoupper((string) $row['download_type'])) ?></span></td>
                                <td><?= Security::e((string) $row['source_domain']) ?></td>
                                <td>
                                    <span class="adm-pill <?= $row['status'] === 'success' ? 'adm-pill-ok' : 'adm-pill-err' ?>">
                                        <?= Security::e(ucfirst((string) $row['status'])) ?>
                                    </span>
                                </td>
                                <td class="adm-muted adm-num"><?= Security::e(substr((string) $row['created_at'], 0, 16)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>

    <article class="adm-card">
        <div class="adm-card-head">
            <h2>Recent Admin Activity</h2>
            <a href="<?= Security::e(Security::adminPath()) ?>/activity.php" class="adm-link">View all &rarr;</a>
        </div>
        <?php if ($recentActivity === []): ?>
            <p class="adm-empty">No admin activity recorded yet.</p>
        <?php else: ?>
            <div class="adm-table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Admin</th>
                            <th>Action</th>
                            <th>When (UTC)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentActivity as $row): ?>
                            <tr>
                                <td><?= Security::e((string) ($row['username'] ?? 'System')) ?></td>
                                <td>
                                    <span class="adm-action-code"><?= Security::e((string) $row['action']) ?></span>
                                    <?php if (!empty($row['details'])): ?>
                                        <div class="adm-cell-sub"><?= Security::e(substr((string) $row['details'], 0, 90)) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="adm-muted adm-num"><?= Security::e(substr((string) $row['created_at'], 0, 16)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>
</section>

<script type="application/json" id="dash-chart-data"><?= $chartDataJson ?></script>
