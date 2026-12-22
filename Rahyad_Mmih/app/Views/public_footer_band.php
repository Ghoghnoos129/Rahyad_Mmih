<?php
declare(strict_types=1);

use App\Core\Security;
use App\Core\Url;
use App\Core\Validator;
use App\Services\SettingsService;

if (!isset($allSettings) || !is_array($allSettings)) {
    $allSettings = [];
    if (defined('APP_INSTALLED') && APP_INSTALLED) {
        try {
            $allSettings = SettingsService::getAll();
        } catch (\Throwable $e) {
            $allSettings = [];
        }
    }
}

$showNewsletter = ($allSettings['footer_show_newsletter'] ?? '1') !== '0';
$footerAbout = trim((string)($allSettings['footer_about_text'] ?? ''));
if ($footerAbout === '') {
    $footerAbout = trim((string)($siteDescription ?? ($allSettings['site_description'] ?? ($siteSubtitle ?? ''))));
}
$footerPhone = trim((string)($allSettings['footer_phone'] ?? ''));
$footerEmail = trim((string)($allSettings['footer_email'] ?? ''));
$footerAddress = trim((string)($allSettings['footer_address'] ?? ''));
$footerEnamadHtml = Validator::sanitizeTrustBadgeHtml((string)($allSettings['footer_enamad_html'] ?? ''));

$col1Title = trim((string)($allSettings['footer_col1_title'] ?? '')) ?: 'دسترسی سریع';
$col2Title = trim((string)($allSettings['footer_col2_title'] ?? '')) ?: 'نظام آموزشی';
$col3Title = trim((string)($allSettings['footer_col3_title'] ?? '')) ?: 'ورود و پشتیبانی';

$defaultLinks = [
    ['col' => 1, 'label' => 'صفحه اصلی', 'url' => 'index.php', 'new_tab' => false],
    ['col' => 1, 'label' => 'دوره‌ها و دروس', 'url' => 'index.php#courses-section', 'new_tab' => false],
    ['col' => 1, 'label' => 'اساتید', 'url' => 'index.php#teachers-section', 'new_tab' => false],
    ['col' => 1, 'label' => 'پژوهش و مقالات', 'url' => 'posts.php', 'new_tab' => false],
    ['col' => 2, 'label' => 'دوره‌های چندترمی و سرفصل‌ها', 'url' => '', 'new_tab' => false],
    ['col' => 2, 'label' => 'دروس آنلاین زنده و آفلاین صوتی', 'url' => '', 'new_tab' => false],
    ['col' => 2, 'label' => 'آزمون‌های ارزیابی مرحله‌ای', 'url' => '', 'new_tab' => false],
    ['col' => 2, 'label' => 'کارنامه و گواهینامه‌های پایان دوره', 'url' => '', 'new_tab' => false],
    ['col' => 3, 'label' => 'ورود اعضا و بازیابی رمز', 'url' => 'login.php', 'new_tab' => false],
    ['col' => 3, 'label' => 'پنل آموزشی و پشتیبانی', 'url' => 'panel.php', 'new_tab' => false],
    ['col' => 3, 'label' => 'نقشه سایت (Sitemap)', 'url' => 'sitemap.php', 'new_tab' => false],
];

$parsedLinks = json_decode((string)($allSettings['footer_links_json'] ?? ''), true);
$footerLinks = is_array($parsedLinks) ? $parsedLinks : $defaultLinks;

$linksByCol = [1 => [], 2 => [], 3 => []];
foreach ($footerLinks as $lnk) {
    if (!is_array($lnk)) {
        continue;
    }
    $lbl = trim((string)($lnk['label'] ?? ''));
    if ($lbl === '') {
        continue;
    }
    $col = (int)($lnk['col'] ?? 1);
    if (!in_array($col, [1, 2, 3], true)) {
        $col = 1;
    }
    $linksByCol[$col][] = [
        'label' => $lbl,
        'url' => Url::sanitizeHref((string)($lnk['url'] ?? '')),
        'new_tab' => !empty($lnk['new_tab']),
    ];
}

$parsedSocials = json_decode((string)($allSettings['footer_social_links_json'] ?? ''), true);
$socialLinks = is_array($parsedSocials) ? $parsedSocials : [];
?>
<?php if ($showNewsletter): ?>
<section class="newsletter-band" aria-label="اطلاعیه‌های سامانه">
    <div class="newsletter-ribbon"></div>
    <form class="container newsletter-inner" id="public-newsletter-form">
        <strong style="color:var(--primary);font-size:0.94rem">عضویت در خبرنامه علمی و اطلاعیه‌های سامانه</strong>
        <input type="email" id="newsletter-email" class="input" style="max-width:260px;background:#f8fafc" placeholder="ایمیل خود را وارد کنید..." required>
        <button type="submit" class="btn btn-primary btn-sm">عضویت</button>
    </form>
</section>
<?php else: ?>
<div class="newsletter-ribbon" style="margin-top:26px"></div>
<?php endif; ?>

<section class="footer-columns-band">
    <div class="container footer-cols-grid">
        <div class="footer-col-block">
            <h4 class="footer-col-title"><?= Security::e($siteTitle ?? 'سامانه آموزشی') ?></h4>
            <?php if ($footerAbout !== ''): ?>
                <p style="margin:0 0 12px;line-height:1.8"><?= Security::e($footerAbout) ?></p>
            <?php endif; ?>
            <?php if ($footerPhone !== '' || $footerEmail !== '' || $footerAddress !== ''): ?>
                <div class="footer-contact-meta">
                    <?php if ($footerPhone !== ''): ?>
                        <div>📞 <span dir="ltr"><?= Security::e($footerPhone) ?></span></div>
                    <?php endif; ?>
                    <?php if ($footerEmail !== ''): ?>
                        <div>✉️ <span dir="ltr"><?= Security::e($footerEmail) ?></span></div>
                    <?php endif; ?>
                    <?php if ($footerAddress !== ''): ?>
                        <div>📍 <?= Security::e($footerAddress) ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:10px">
                <?php if (!empty($socialLinks)): ?>
                    <?php foreach ($socialLinks as $sc):
                        $sUrl = Url::sanitizeHref((string)($sc['url'] ?? ''));
                        $sLabel = trim((string)($sc['label'] ?? 'لینک'));
                        if ($sUrl === '') continue;
                        $isExternal = (bool)preg_match('#^https?://#i', $sUrl);
                    ?>
                        <a href="<?= Security::e($sUrl) ?>" class="footer-social-pill" <?= $isExternal ? 'target="_blank" rel="noopener noreferrer"' : '' ?>><?= Security::e($sLabel) ?></a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a href="index.php#courses-section" class="icon-btn" style="width:32px;height:32px" aria-label="دوره‌ها"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg></a>
                    <a href="index.php#teachers-section" class="icon-btn" style="width:32px;height:32px" aria-label="اساتید"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 4-6 8-6s8 2 8 6"/></svg></a>
                    <a href="posts.php" class="icon-btn" style="width:32px;height:32px" aria-label="مقالات"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></a>
                <?php endif; ?>
            </div>
        </div>

        <?php
        $colTitles = [1 => $col1Title, 2 => $col2Title, 3 => $col3Title];
        foreach ([1, 2, 3] as $colNum):
            $colItems = $linksByCol[$colNum];
        ?>
        <div class="footer-col-block footer-col-accordion">
            <button type="button" class="footer-col-title footer-acc-btn"><span><?= Security::e($colTitles[$colNum]) ?></span><span class="footer-acc-caret">▾</span></button>
            <ul class="footer-col-links">
                <?php if (empty($colItems)): ?>
                    <li><span style="opacity:0.65">—</span></li>
                <?php else: ?>
                    <?php foreach ($colItems as $item): ?>
                        <li>
                            <?php if ($item['url'] !== ''):
                                $extAttr = ($item['new_tab'] || preg_match('#^https?://#i', $item['url'])) ? ' target="_blank" rel="noopener noreferrer"' : '';
                            ?>
                                <a href="<?= Security::e($item['url']) ?>"<?= $extAttr ?>><?= Security::e($item['label']) ?></a>
                            <?php else: ?>
                                <span><?= Security::e($item['label']) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
            <?php if ($colNum === 3 && $footerEnamadHtml !== ''): ?>
                <div class="footer-trust-badges">
                    <?= $footerEnamadHtml ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</section>
