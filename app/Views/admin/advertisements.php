<?php

declare(strict_types=1);

use ReelZy\Helpers\Security;

$isEdit = is_array($editing);
?>

<div class="adm-ads-grid">
    <!-- Add / Edit Advertisement Form -->
    <section class="adm-card">
        <div class="adm-card-head">
            <h2><?= $isEdit ? 'Edit Advertisement' : 'Add New Advertisement' ?></h2>
            <?php if ($isEdit): ?>
                <a href="<?= Security::e(Security::adminPath()) ?>/advertisements.php" class="adm-link">Cancel edit</a>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= Security::e(Security::adminPath()) ?>/advertisements.php" class="adm-form" id="ad-editor-form">
            <?= $csrfField ?>
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">
            <?php endif; ?>

            <div class="adm-field">
                <label for="ad_name">Advertisement Name</label>
                <input type="text" id="ad_name" name="ad_name" required maxlength="150" placeholder="e.g. Homepage Leaderboard Banner" value="<?= Security::e($isEdit ? (string) $editing['ad_name'] : '') ?>">
            </div>

            <div class="adm-form-row">
                <div class="adm-field">
                    <label for="placement">Placement Slot</label>
                    <select id="placement" name="placement" required>
                        <?php foreach ($placements as $key => $label): ?>
                            <option value="<?= Security::e($key) ?>" <?= ($isEdit && $editing['placement'] === $key) ? 'selected' : '' ?>>
                                <?= Security::e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="1" <?= (!$isEdit || (int) $editing['status'] === 1) ? 'selected' : '' ?>>Enabled (Active)</option>
                        <option value="0" <?= ($isEdit && (int) $editing['status'] === 0) ? 'selected' : '' ?>>Disabled (Paused)</option>
                    </select>
                </div>
            </div>

            <div class="adm-field">
                <label for="ad_code">HTML / JavaScript Ad Code</label>
                <textarea id="ad_code" name="ad_code" rows="7" class="adm-code-input" required placeholder="Paste responsive ad network tag (HTML/JS) here..."><?= Security::e($isEdit ? (string) $editing['ad_code'] : '') ?></textarea>
                <span class="adm-help">
                    Paste the complete tag from your ad network (AdSense, Adsterra, Monetag, A-Ads, or custom HTML/image banner).
                    <code>atOptions</code>, <code>document.write()</code>, and <code>&lt;style&gt;</code> snippets are automatically isolated in a safe frame so they can never clear page content or conflict with other slots. Empty/unfilled slots stay hidden automatically (no placeholder box).
                    <br><strong>Note:</strong> Real ad networks only serve paid ads on an approved public <code>https://</code> domain (put <code>ads.txt</code> in <code>public/</code> for AdSense). On <code>127.0.0.1</code> / localhost, networks stay blank or show their own test/fallback banner.
                </span>
            </div>

            <div class="adm-btn-row">
                <button type="submit" class="adm-btn adm-btn-primary"><?= $isEdit ? 'Save Changes' : 'Add Advertisement' ?></button>
                <button type="button" class="adm-btn adm-btn-secondary" id="preview-draft-ad-btn">Preview Code</button>
            </div>
        </form>
    </section>

    <!-- Placement Toggles -->
    <section class="adm-card">
        <div class="adm-card-head">
            <h2>Placement Controls</h2>
        </div>
        <form method="post" action="<?= Security::e(Security::adminPath()) ?>/advertisements.php" class="adm-form">
            <?= $csrfField ?>
            <input type="hidden" name="action" value="save_toggles">

            <label class="adm-switch adm-switch-master">
                <input type="checkbox" name="ads_enabled" value="1" <?= ($settings['ads_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span>
                    <strong>Enable Advertisements Globally</strong>
                    <small>Master switch for all 7 slots across the site.</small>
                </span>
            </label>

            <label class="adm-switch">
                <input type="checkbox" name="ads_show_label" value="1" <?= ($settings['ads_show_label'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span>Show subtle "Advertisement" disclosure label</span>
            </label>

            <hr class="adm-divider">
            <p class="adm-muted adm-small-heading">Individual Placements</p>

            <div class="adm-switch-list">
                <?php foreach ($placements as $key => $label): ?>
                    <label class="adm-switch">
                        <input type="checkbox" name="placement_<?= Security::e($key) ?>" value="1" <?= ($settings['ad_placement_' . $key] ?? '1') === '1' ? 'checked' : '' ?>>
                        <span><?= Security::e($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <button type="submit" class="adm-btn adm-btn-secondary adm-btn-full">Save Placement Toggles</button>
        </form>
    </section>
</div>

<!-- Saved Advertisements Table -->
<section class="adm-card">
    <div class="adm-card-head">
        <h2>Configured Advertisements (<?= count($ads) ?>)</h2>
    </div>
    <?php if ($ads === []): ?>
        <p class="adm-empty">No advertisements created yet. Empty slots stay hidden on the public website to keep the layout clean.</p>
    <?php else: ?>
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Placement</th>
                        <th>Status</th>
                        <th>Updated (UTC)</th>
                        <th class="adm-text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ads as $ad): ?>
                        <?php $slotOn = ($settings['ads_enabled'] ?? '1') === '1' && ($settings['ad_placement_' . $ad['placement']] ?? '1') === '1'; ?>
                        <tr>
                            <td><strong><?= Security::e((string) $ad['ad_name']) ?></strong></td>
                            <td>
                                <span class="adm-tag"><?= Security::e($placements[$ad['placement']] ?? (string) $ad['placement']) ?></span>
                                <?php if (!$slotOn): ?>
                                    <span class="adm-muted adm-cell-sub">Slot toggled off</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="adm-pill <?= (int) $ad['status'] === 1 ? 'adm-pill-ok' : 'adm-pill-muted' ?>">
                                    <?= (int) $ad['status'] === 1 ? 'Active' : 'Paused' ?>
                                </span>
                            </td>
                            <td class="adm-muted adm-num"><?= Security::e(substr((string) $ad['updated_at'], 0, 16)) ?></td>
                            <td class="adm-text-right">
                                <div class="adm-row-actions">
                                    <button type="button" class="adm-btn adm-btn-sm adm-btn-secondary" data-preview-ad-id="<?= (int) $ad['id'] ?>" data-preview-ad-name="<?= Security::e((string) $ad['ad_name']) ?>">Preview</button>
                                    <a href="<?= Security::e(Security::adminPath()) ?>/advertisements.php?edit=<?= (int) $ad['id'] ?>" class="adm-btn adm-btn-sm adm-btn-secondary">Edit</a>
                                    <form method="post" action="<?= Security::e(Security::adminPath()) ?>/advertisements.php" class="adm-inline-form">
                                        <?= $csrfField ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int) $ad['id'] ?>">
                                        <button type="submit" class="adm-btn adm-btn-sm adm-btn-secondary"><?= (int) $ad['status'] === 1 ? 'Pause' : 'Enable' ?></button>
                                    </form>
                                    <form method="post" action="<?= Security::e(Security::adminPath()) ?>/advertisements.php" class="adm-inline-form" data-confirm="Delete advertisement '<?= Security::e((string) $ad['ad_name']) ?>'?">
                                        <?= $csrfField ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $ad['id'] ?>">
                                        <button type="submit" class="adm-btn adm-btn-sm adm-btn-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Sandboxed Ad Preview Modal -->
<div class="adm-modal" id="ad-preview-modal" role="dialog" aria-modal="true" aria-labelledby="ad-preview-title" hidden>
    <div class="adm-modal-backdrop" data-close-modal></div>
    <div class="adm-modal-dialog">
        <div class="adm-modal-head">
            <h3 id="ad-preview-title">Advertisement Preview</h3>
            <button type="button" class="adm-icon-btn" data-close-modal aria-label="Close preview">&times;</button>
        </div>
        <p class="adm-muted adm-modal-note">Rendered inside an isolated sandbox (safe from your admin session). Some real ad networks stay blank or show a fallback banner inside sandbox previews and on <code>127.0.0.1</code> — test on your live public HTTPS domain for real ads.</p>
        <iframe id="ad-preview-frame" class="adm-preview-frame" sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox allow-forms" referrerpolicy="no-referrer-when-downgrade" title="Advertisement preview"></iframe>
    </div>
</div>
