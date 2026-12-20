<?php

declare(strict_types=1);

use ReelZy\Helpers\AdRenderer;
use ReelZy\Helpers\Security;
use ReelZy\Models\Advertisement;
use ReelZy\Models\Setting;

if (!isset($slotKey) || !is_string($slotKey)) {
    return;
}
$ads = Advertisement::activeForPlacement($slotKey);
if ($ads === []) {
    return;
}
$rendered = [];
foreach ($ads as $ad) {
    $unit = AdRenderer::renderUnit($ad);
    if ($unit !== '') {
        $rendered[] = $unit;
    }
}
if ($rendered === []) {
    return;
}
$showLabel = Setting::boolSafe('ads_show_label', true);
?>
<aside class="rz-ad-wrap rz-ad-<?= Security::e($slotKey) ?>" data-ad-slot="<?= Security::e($slotKey) ?>" aria-label="Advertisement">
    <div class="rz-container">
        <div class="rz-ad-box">
            <?php if ($showLabel): ?>
                <span class="rz-ad-label">Advertisement</span>
            <?php endif; ?>
            <div class="rz-ad-inner">
                <?= implode("\n", $rendered) ?>
            </div>
        </div>
    </div>
</aside>
