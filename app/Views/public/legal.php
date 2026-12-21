<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;

$siteName = $settings['site_name'] ?? 'ReelZy';
$siteDesc = $settings['site_description'] ?? '';
$contactEmail = trim((string) ($settings['contact_email'] ?? ''));
$contactInfo = trim((string) ($settings['contact_info'] ?? ''));
?>
<section class="rz-section rz-legal-section">
    <div class="rz-container rz-container-narrow">
        <nav class="rz-breadcrumb" aria-label="Breadcrumb">
            <a href="/">Home</a>
            <span aria-hidden="true">/</span>
            <span><?= Security::e($sectionTitle) ?></span>
        </nav>

        <article class="rz-legal-card rz-prose">
            <h1><?= Security::e($sectionTitle) ?></h1>
            <p class="rz-legal-updated">Last updated: <?= date('F j, Y') ?></p>

            <?php if ($slug === 'about'): ?>
                <p><?= Security::e($siteDesc !== '' ? $siteDesc : "{$siteName} is a lightweight web utility for saving public Instagram Reels and extracting MP3 audio from content you own or have permission to download.") ?></p>
                <h2>Our Principles</h2>
                <ul>
                    <li><strong>Simplicity first:</strong> Two focused tools—one for <a href="/">MP4 Reels</a> and one for <a href="/reel-audio">MP3 audio</a>—with zero account registration.</li>
                    <li><strong>Privacy &amp; security:</strong> Temporary files are isolated per session and purged automatically. We never request your Instagram password.</li>
                    <li><strong>Respect for creators:</strong> Only public content you own or have explicit permission to save is supported.</li>
                </ul>

            <?php elseif ($slug === 'privacy-policy'): ?>
                <p><?= Security::e($siteName) ?> is designed with data minimization in mind. This policy explains what limited information is processed when you use our website.</p>
                <h2>Information We Process</h2>
                <ul>
                    <li><strong>No user accounts:</strong> Public visitors do not register or log in, and we never ask for Instagram credentials.</li>
                    <li><strong>Aggregated usage analytics:</strong> We record page views, device category, browser family, referring domain, and an anonymous daily identifier to estimate unique visitors. Raw IP addresses are not stored in our analytics database.</li>
                    <li><strong>Download logs:</strong> We record request type (video or audio), source domain, and completion status to keep the service reliable.</li>
                    <li><strong>Temporary media files:</strong> Downloaded MP4 and extracted MP3 files live briefly in restricted temporary storage bound to your session and are deleted automatically.</li>
                    <li><strong>Theme preference:</strong> Your Light/Dark theme selection is saved locally in your browser storage.</li>
                </ul>
                <h2>Third-Party Advertising</h2>
                <p>When enabled by the site administrator, third-party ad networks may serve advertisements and use their own cookies in accordance with their respective privacy policies.</p>
                <h2>Contact</h2>
                <p>Questions about privacy? Visit our <a href="/contact">Contact page</a>.</p>

            <?php elseif ($slug === 'terms-of-service'): ?>
                <p>By accessing or using <?= Security::e($siteName) ?>, you agree to the following terms.</p>
                <h2>Permitted Use</h2>
                <ul>
                    <li>You may use <?= Security::e($siteName) ?> strictly to download public Instagram Reels or extract audio from media that you own or have explicit authorization from the rights holder to save.</li>
                    <li>You agree not to attempt to bypass private-account controls, authentication walls, DRM, or technical restrictions.</li>
                    <li>You agree not to abuse, scrape, overload, or disrupt the service or its rate limits.</li>
                </ul>
                <h2>Intellectual Property</h2>
                <p><?= Security::e($siteName) ?> does not host, archive, or claim ownership over any downloaded media. All trademarks, copyrights, and content rights belong to their respective owners.</p>
                <h2>Disclaimer of Warranties</h2>
                <p>The service is provided "as is" and "as available" without warranties of uninterrupted availability or fitness for a particular purpose.</p>

            <?php elseif ($slug === 'disclaimer'): ?>
                <p><?= Security::e($siteName) ?> is an independent technical utility and is <strong>not affiliated with, associated with, authorized by, endorsed by, or sponsored by Instagram or Meta Platforms, Inc.</strong></p>
                <p>All product names, logos, and brands are property of their respective owners. <?= Security::e($siteName) ?> does not host or redistribute copyrighted third-party videos.</p>
                <p>Users bear sole responsibility for ensuring they hold the necessary rights or permission before downloading, converting, or reusing any content.</p>

            <?php elseif ($slug === 'contact'): ?>
                <p><?= Security::e($contactInfo !== '' ? $contactInfo : "Have a question, technical issue, or copyright inquiry regarding {$siteName}? Reach out using the details below.") ?></p>
                <?php if ($contactEmail !== ''): ?>
                    <div class="rz-contact-box">
                        <span class="rz-contact-label">Email</span>
                        <a href="mailto:<?= Security::e($contactEmail) ?>" class="rz-contact-value"><?= Security::e($contactEmail) ?></a>
                    </div>
                <?php endif; ?>
                <h2>Copyright &amp; Takedown Notices</h2>
                <p>Because <?= Security::e($siteName) ?> does not permanently store or index Instagram media, removing or making a Reel private on Instagram immediately stops retrieval. For any other compliance inquiry, please include the relevant details in your message.</p>
            <?php endif; ?>
        </article>
    </div>
</section>
