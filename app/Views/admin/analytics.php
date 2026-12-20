<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;

$totalDl = $rangeDownloads['total'];
$successRate = $totalDl > 0 ? round(($rangeDownloads['success_total'] / $totalDl) * 100, 1) : 0.0;
?>

<!-- Date Range Filter Bar -->
<section class="adm-card adm-filter-bar">
    <div class="adm-presets">
        <?php foreach (['today' => 'Today', '7d' => '7 Days', '30d' => '30 Days', '90d' => '90 Days'] as $key => $label): ?>
            <a href="<?= Security::e(Security::adminPath()) ?>/analytics.php?preset=<?= $key ?>" class="adm-preset-btn<?= $preset === $key ? ' is-active' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>
    <form method="get" action="<?= Security::e(Security::adminPath()) ?>/analytics.php" class="adm-date-form">
        <label class="adm-sr-only" for="start">Start date</label>
        <input type="date" id="start" name="start" value="<?= Security::e($startDate) ?>" required>
        <span class="adm-muted">to</span>
        <label class="adm-sr-only" for="end">End date</label>
        <input type="date" id="end" name="end" value="<?= Security::e($endDate) ?>" required>
        <button type="submit" class="adm-btn adm-btn-primary">Apply</button>
    </form>
</section>

<!-- Rolling & Range Summary -->
<section class="adm-kpi-grid">
    <article class="adm-kpi">
        <span class="adm-kpi-label">Daily Visitors (Today)</span>
        <strong class="adm-kpi-value"><?= number_format($overallTraffic['today_visitors']) ?></strong>
        <span class="adm-kpi-sub"><?= number_format($overallTraffic['today_views']) ?> page views today</span>
    </article>
    <article class="adm-kpi">
        <span class="adm-kpi-label">Weekly Visitors (7d)</span>
        <strong class="adm-kpi-value"><?= number_format($overallTraffic['weekly_visitors']) ?></strong>
        <span class="adm-kpi-sub"><?= number_format($overallTraffic['weekly_views']) ?> page views</span>
    </article>
    <article class="adm-kpi">
        <span class="adm-kpi-label">Monthly Visitors (30d)</span>
        <strong class="adm-kpi-value"><?= number_format($overallTraffic['monthly_visitors']) ?></strong>
        <span class="adm-kpi-sub"><?= number_format($overallTraffic['monthly_views']) ?> page views</span>
    </article>
    <article class="adm-kpi">
        <span class="adm-kpi-label">Selected Range Views</span>
        <strong class="adm-kpi-value"><?= number_format($rangeTraffic['views']) ?></strong>
        <span class="adm-kpi-sub"><?= number_format($rangeTraffic['unique_visitors']) ?> unique visitors</span>
    </article>
    <article class="adm-kpi">
        <span class="adm-kpi-label">Video Attempts</span>
        <strong class="adm-kpi-value"><?= number_format($rangeDownloads['video_total']) ?></strong>
        <span class="adm-kpi-sub"><span class="adm-txt-ok"><?= $rangeDownloads['video_success'] ?> ok</span> &middot; <span class="adm-txt-err"><?= $rangeDownloads['video_failed'] ?> failed</span></span>
    </article>
    <article class="adm-kpi">
        <span class="adm-kpi-label">Audio Attempts</span>
        <strong class="adm-kpi-value"><?= number_format($rangeDownloads['audio_total']) ?></strong>
        <span class="adm-kpi-sub"><span class="adm-txt-ok"><?= $rangeDownloads['audio_success'] ?> ok</span> &middot; <span class="adm-txt-err"><?= $rangeDownloads['audio_failed'] ?> failed</span></span>
    </article>
    <article class="adm-kpi">
        <span class="adm-kpi-label">Success Rate</span>
        <strong class="adm-kpi-value"><?= $successRate ?>%</strong>
        <span class="adm-kpi-sub"><?= number_format($rangeDownloads['success_total']) ?> of <?= number_format($totalDl) ?></span>
    </article>
    <article class="adm-kpi">
        <span class="adm-kpi-label">Failed Requests</span>
        <strong class="adm-kpi-value adm-txt-err"><?= number_format($rangeDownloads['failed_total']) ?></strong>
        <span class="adm-kpi-sub"><?= Security::e($startDate) ?> &ndash; <?= Security::e($endDate) ?></span>
    </article>
</section>

<!-- Traffic & Downloads Charts -->
<section class="adm-two-col">
    <article class="adm-card">
        <div class="adm-card-head">
            <h2>Daily Traffic</h2>
            <span class="adm-muted adm-num"><?= Security::e($startDate) ?> &ndash; <?= Security::e($endDate) ?></span>
        </div>
        <div class="adm-chart-wrap"><canvas id="an-traffic-chart" height="250"></canvas></div>
        <div class="adm-legend">
            <span><i style="background:#8B5CF6"></i>Page Views</span>
            <span><i style="background:#EC4899"></i>Unique Visitors</span>
        </div>
    </article>
    <article class="adm-card">
        <div class="adm-card-head">
            <h2>Download Activity</h2>
            <span class="adm-muted">Video vs Audio</span>
        </div>
        <div class="adm-chart-wrap"><canvas id="an-downloads-chart" height="250"></canvas></div>
        <div class="adm-legend">
            <span><i style="background:#8B5CF6"></i>Video</span>
            <span><i style="background:#EC4899"></i>Audio</span>
        </div>
    </article>
</section>

<!-- Page-wise, Devices, Browsers -->
<section class="adm-three-col">
    <article class="adm-card">
        <div class="adm-card-head"><h2>Page-wise Traffic</h2></div>
        <?php if ($byPage === []): ?>
            <p class="adm-empty">No traffic in selected range.</p>
        <?php else: ?>
            <?php $maxP = max(1, max(array_column($byPage, 'views'))); ?>
            <ul class="adm-bar-list">
                <?php foreach ($byPage as $row): ?>
                    <li>
                        <div class="adm-bar-meta">
                            <span><?= Security::e($row['page_name']) ?></span>
                            <span class="adm-num"><b><?= number_format($row['views']) ?></b> <small class="adm-muted">(<?= number_format($row['visitors']) ?> uniq)</small></span>
                        </div>
                        <div class="adm-bar-track"><span style="width:<?= round(($row['views'] / $maxP) * 100, 1) ?>%"></span></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>

    <article class="adm-card">
        <div class="adm-card-head"><h2>Device Categories</h2></div>
        <?php if ($byDevice === []): ?>
            <p class="adm-empty">No device data in range.</p>
        <?php else: ?>
            <div class="adm-chart-wrap"><canvas id="an-device-chart" height="200"></canvas></div>
            <ul class="adm-mini-list">
                <?php foreach ($byDevice as $d): ?>
                    <li><span><?= Security::e($d['label']) ?></span><strong class="adm-num"><?= number_format($d['count']) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>

    <article class="adm-card">
        <div class="adm-card-head"><h2>Browser Categories</h2></div>
        <?php if ($byBrowser === []): ?>
            <p class="adm-empty">No browser data in range.</p>
        <?php else: ?>
            <?php $maxB = max(1, max(array_column($byBrowser, 'count'))); ?>
            <ul class="adm-bar-list">
                <?php foreach ($byBrowser as $b): ?>
                    <li>
                        <div class="adm-bar-meta">
                            <span><?= Security::e($b['label']) ?></span>
                            <strong class="adm-num"><?= number_format($b['count']) ?></strong>
                        </div>
                        <div class="adm-bar-track adm-bar-pink"><span style="width:<?= round(($b['count'] / $maxB) * 100, 1) ?>%"></span></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
</section>

<!-- Download Logs -->
<section class="adm-card">
    <div class="adm-card-head adm-card-head-wrap">
        <h2>Download Request Logs</h2>
        <form method="get" action="<?= Security::e(Security::adminPath()) ?>/analytics.php" class="adm-inline-filters">
            <input type="hidden" name="start" value="<?= Security::e($startDate) ?>">
            <input type="hidden" name="end" value="<?= Security::e($endDate) ?>">
            <select name="type" aria-label="Filter by type">
                <option value="">All types</option>
                <option value="video" <?= $logType === 'video' ? 'selected' : '' ?>>Video</option>
                <option value="audio" <?= $logType === 'audio' ? 'selected' : '' ?>>Audio</option>
            </select>
            <select name="status" aria-label="Filter by status">
                <option value="">All statuses</option>
                <option value="success" <?= $logStatus === 'success' ? 'selected' : '' ?>>Success</option>
                <option value="failed" <?= $logStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
            </select>
            <button type="submit" class="adm-btn adm-btn-secondary">Filter</button>
        </form>
    </div>
    <?php if ($logs === []): ?>
        <p class="adm-empty">No download logs match the selected filters.</p>
    <?php else: ?>
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Type</th>
                        <th>Source Domain</th>
                        <th>Status</th>
                        <th>Error Details</th>
                        <th>Created (UTC)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $l): ?>
                        <tr>
                            <td class="adm-muted adm-num">#<?= (int) $l['id'] ?></td>
                            <td><span class="adm-tag"><?= Security::e(strtoupper((string) $l['download_type'])) ?></span></td>
                            <td><?= Security::e((string) $l['source_domain']) ?></td>
                            <td><span class="adm-pill <?= $l['status'] === 'success' ? 'adm-pill-ok' : 'adm-pill-err' ?>"><?= Security::e(ucfirst((string) $l['status'])) ?></span></td>
                            <td class="adm-muted adm-wrap-cell"><?= Security::e((string) ($l['error_message'] ?? '—')) ?></td>
                            <td class="adm-muted adm-num"><?= Security::e((string) $l['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<script type="application/json" id="an-chart-data"><?= $chartDataJson ?></script>
