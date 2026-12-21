<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;
?>
<section class="adm-card">
    <div class="adm-card-head adm-card-head-wrap">
        <div>
            <h2>Administrator Activity Log</h2>
            <p class="adm-muted"><?= number_format($total) ?> total event(s) recorded.</p>
        </div>
        <form method="get" action="<?= Security::e(Security::adminPath()) ?>/activity.php" class="adm-inline-filters">
            <input type="search" name="q" value="<?= Security::e($search) ?>" placeholder="Search details or admin...">
            <select name="action" aria-label="Filter by action">
                <option value="">All actions</option>
                <?php foreach ($actions as $act): ?>
                    <option value="<?= Security::e($act) ?>" <?= $actionFilter === $act ? 'selected' : '' ?>><?= Security::e($act) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="adm-btn adm-btn-secondary">Filter</button>
            <?php if ($search !== '' || $actionFilter !== ''): ?>
                <a href="<?= Security::e(Security::adminPath()) ?>/activity.php" class="adm-btn adm-btn-ghost">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($rows === []): ?>
        <p class="adm-empty">No matching administrator activity records.</p>
    <?php else: ?>
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Admin</th>
                        <th>Action</th>
                        <th>Details</th>
                        <th>Timestamp (UTC)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="adm-muted adm-num">#<?= (int) $r['id'] ?></td>
                            <td><strong><?= Security::e((string) ($r['username'] ?? 'Unknown / System')) ?></strong></td>
                            <td><span class="adm-action-code"><?= Security::e((string) $r['action']) ?></span></td>
                            <td class="adm-muted adm-wrap-cell"><?= Security::e((string) ($r['details'] ?? '—')) ?></td>
                            <td class="adm-muted adm-num"><?= Security::e((string) $r['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="adm-pagination" aria-label="Pagination">
                <?php for ($p = 1; $p <= $pages; $p++): ?>
                    <?php $qs = http_build_query(['page' => $p, 'action' => $actionFilter, 'q' => $search]); ?>
                    <a href="<?= Security::e(Security::adminPath()) ?>/activity.php?<?= Security::e($qs) ?>" class="adm-page-link<?= $p === $page ? ' is-active' : '' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
