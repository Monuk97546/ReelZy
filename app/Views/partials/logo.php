<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;

$siteName = $settings['site_name'] ?? 'ReelZy';
$customLogo = trim((string) ($settings['site_logo'] ?? ''));
$size = (int) ($logoSize ?? 36);
static $logoSeq = 0;
$logoSeq++;
$gId = 'rzMarkGrad' . $logoSeq;
$sId = 'rzMarkShine' . $logoSeq;
?>
<span class="rz-brand-wrap">
    <?php if ($customLogo !== '' && str_starts_with($customLogo, '/uploads/')): ?>
        <img src="<?= Security::e($customLogo) ?>" alt="<?= Security::e($siteName) ?> logo" class="rz-brand-custom" style="height:<?= $size ?>px">
    <?php else: ?>
        <svg class="rz-brand-mark" width="<?= $size ?>" height="<?= $size ?>" viewBox="0 0 64 64" fill="none" aria-hidden="true">
            <defs>
                <linearGradient id="<?= $gId ?>" x1="2" y1="2" x2="62" y2="62" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#6D28D9"/>
                    <stop offset="50%" stop-color="#9333EA"/>
                    <stop offset="100%" stop-color="#EC4899"/>
                </linearGradient>
                <linearGradient id="<?= $sId ?>" x1="8" y1="4" x2="40" y2="42" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.26"/>
                    <stop offset="100%" stop-color="#FFFFFF" stop-opacity="0"/>
                </linearGradient>
            </defs>
            <rect x="2" y="2" width="60" height="60" rx="17" fill="url(#<?= $gId ?>)"/>
            <rect x="2.75" y="2.75" width="58.5" height="58.5" rx="16.25" stroke="#FFFFFF" stroke-opacity="0.22" stroke-width="1.5"/>
            <path d="M19 3H45C53.8 3 61 10.2 61 19V24C46 20 26 23 3 33V19C3 10.2 10.2 3 19 3Z" fill="url(#<?= $sId ?>)"/>
            <path d="M12.8 44V20H23.1C28.3 20 31.6 22.7 31.6 27.2C31.6 30.6 29.7 33 26.6 33.9L32.1 44H25.6L20.9 34.8H18.5V44H12.8ZM18.5 30.1H22.6C24.7 30.1 25.9 29 25.9 27.3C25.9 25.5 24.7 24.5 22.6 24.5H18.5V30.1Z" fill="#FFFFFF"/>
            <path d="M34.5 24.8V20H51.5V24.1L41.5 39.2H51.7V44H34.1V39.9L44.1 24.8H34.5Z" fill="#FFFFFF"/>
            <path d="M51.2 13L47.6 15.1V10.9L51.2 13Z" fill="#FFFFFF" fill-opacity="0.9"/>
        </svg>
        <span class="rz-wordmark">
            <?php if (strcasecmp($siteName, 'ReelZy') === 0): ?>
                Reel<span class="rz-wordmark-accent">Zy</span>
            <?php else: ?>
                <?= Security::e($siteName) ?>
            <?php endif; ?>
        </span>
    <?php endif; ?>
</span>
