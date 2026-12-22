<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Security;
use App\Core\Theme;
use App\Services\SettingsService;

$config = require __DIR__ . '/app/Bootstrap.php';

if (!APP_INSTALLED) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Location: install.php');
    exit;
}

$user = null;
$csrf = Security::getCsrfToken();

$siteTitle = $config['app']['name'] ?? 'سامانه آموزشی';
$siteSubtitle = 'تحصیل عمیق و نظام‌مند علوم و معارف در تراز نوین';
$siteDescription = $siteSubtitle;
$siteKeywords = 'آموزش مجازی, دوره آموزشی, کلاس آنلاین, آموزش آفلاین, اساتید';
$siteLogo = '';
$siteBg = '';
$defaultTheme = 'navy_gold';

try {
    $user = Auth::user();
    $allSettings = SettingsService::getAll();
    $siteTitle = ($allSettings['site_title'] ?? '') ?: $siteTitle;
    $siteSubtitle = ($allSettings['site_subtitle'] ?? '') ?: $siteSubtitle;
    $siteDescription = ($allSettings['site_description'] ?? '') ?: $siteSubtitle;
    $siteKeywords = ($allSettings['site_keywords'] ?? '') ?: $siteKeywords;
    $siteLogo = (string)($allSettings['site_logo'] ?? '');
    $siteBg = (string)($allSettings['site_bg'] ?? '');
    $defaultTheme = ($allSettings['default_theme'] ?? '') ?: 'navy_gold';
} catch (\Throwable $e) {
    // حفظ عملکرد صفحه در صورت خطای موقت
}

$activePaletteKey = $user['color_theme'] ?? $defaultTheme;
$uiMode = $user['ui_mode'] ?? 'simple';
$bodyClasses = [];
if ($uiMode === 'modern') {
    $bodyClasses[] = 'ui-modern';
}
if ($siteBg !== '') {
    $bodyClasses[] = 'has-custom-bg';
}
$bodyStyle = $siteBg !== '' ? "background-image:url('" . Security::e($siteBg) . "')" : '';

$baseUrl = \App\Core\Url::canonicalBase($allSettings ?? []);

$seo = [
    'title' => $siteTitle . ($siteSubtitle !== '' ? ' | ' . $siteSubtitle : ''),
    'description' => $siteDescription,
    'keywords' => $siteKeywords,
    'canonical' => $baseUrl . '/index.php',
    'type' => 'website',
    'schema' => [
        '@context' => 'https://schema.org',
        '@type' => 'EducationalOrganization',
        'name' => $siteTitle,
        'description' => $siteDescription,
        'url' => $baseUrl . '/index.php',
    ],
];
$navActive = 'home';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Security::e($csrf) ?>">
    <?php require __DIR__ . '/app/Views/seo_head.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
    <style><?= Theme::renderCssVars($activePaletteKey) ?></style>
</head>
<body class="<?= implode(' ', $bodyClasses) ?>" style="<?= $bodyStyle ?>" data-site-title="<?= Security::e($siteTitle) ?>" data-site-subtitle="<?= Security::e($siteSubtitle) ?>">

<?php require __DIR__ . '/app/Views/public_header.php'; ?>

<section class="hero-classic" aria-label="معرفی و اسلایدر">
    <div class="container">
        <div class="hero-split">
            <div>
                <span class="hero-eyebrow">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="#b89248" aria-hidden="true"><polygon points="12,2 15,9 22,12 15,15 12,22 9,15 2,12 9,9"/></svg>
                    دوره‌های تخصصی • پژوهش و آموزش
                </span>
                <h1 class="hero-title" title="<?= Security::e($siteTitle) ?>"><?= Security::e($siteTitle) ?></h1>
                <p class="hero-subtitle"><?= Security::e($siteSubtitle) ?></p>
                <div class="hero-cta">
                    <a href="<?= $user ? 'panel.php' : 'login.php' ?>" class="btn btn-primary">
                        <?= $user ? 'ادامه یادگیری در پنل' : 'شروع تحصیل' ?>
                    </a>
                    <a href="#courses-section" class="btn btn-outline">مشاهده دوره‌ها و سرفصل‌ها</a>
                </div>
            </div>

            <div class="hero-arch-wrap">
                <div class="arch-slider-box">
                    <div id="home-slider-track">
                        <div class="arch-slide active">
                            <div class="arch-media">
                                <div style="text-align:center;padding:30px;position:relative;z-index:1">
                                    <svg class="svg-placeholder-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>
                                    </svg>
                                    <div style="font-weight:800;color:var(--primary);margin-top:8px"><?= Security::e($siteTitle) ?></div>
                                </div>
                            </div>
                            <div class="arch-caption-bar">
                                <div>
                                    <div class="arch-caption-title"><?= Security::e($siteTitle) ?></div>
                                    <div class="arch-caption-sub"><?= Security::e($siteSubtitle) ?></div>
                                </div>
                                <a href="#courses-section" class="btn btn-outline btn-sm">مشاهده</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="slider-controls-bar">
                    <div class="slider-nav-btns">
                        <button type="button" class="slider-circle-btn" id="slider-prev" aria-label="اسلاید قبلی">&rsaquo;</button>
                        <button type="button" class="slider-circle-btn" id="slider-next" aria-label="اسلاید بعدی">&lsaquo;</button>
                    </div>
                    <div class="slider-dots-classic" id="slider-dots"></div>
                    <div class="slider-counter" id="slider-counter">۰۱ / ۰۱</div>
                </div>
            </div>
        </div>

        <div class="category-strip-wrap">
            <svg class="category-cartouche-end" viewBox="0 0 18 46" aria-hidden="true">
                <path d="M0,2 L12,10 L8,23 L12,36 L0,44 Z" fill="#fff" stroke="#c8963b" stroke-width="1.5"/>
                <circle cx="8" cy="23" r="2.2" fill="#133b78"/>
            </svg>
            <div class="category-ornamental-bar" id="public-cat-strip">
                <button type="button" class="cat-tab active" data-category="all">
                    <span class="cat-ico">
                        <img src="assets/img/kit/cat-scale.png" alt="" style="width:20px;height:20px;object-fit:contain">
                    </span>
                    <span>همه دوره‌ها و سطوح</span>
                </button>
            </div>
            <svg class="category-cartouche-end left" viewBox="0 0 18 46" aria-hidden="true">
                <path d="M0,2 L12,10 L8,23 L12,36 L0,44 Z" fill="#fff" stroke="#c8963b" stroke-width="1.5"/>
                <circle cx="8" cy="23" r="2.2" fill="#133b78"/>
            </svg>
        </div>
    </div>
</section>

<main style="flex:1">
    <section class="section" id="courses-section" style="padding-top:16px">
        <div class="container">
            <div class="section-header-classic">
                <div>
                    <h2>دوره‌ها و دروس تخصصی</h2>
                    <p class="section-sub">برنامه آموزشی نظام‌مند با تعداد ترم‌ها، ساعات کلاسی و جمعیت دانش‌پژوهان هر دوره</p>
                </div>
                <div class="filter-bar">
                    <input type="text" id="public-search" class="input" style="width:220px" placeholder="جستجو در دوره‌ها و مقالات...">
                    <select id="public-category" class="select" style="width:170px">
                        <option value="all">همه دسته‌بندی‌ها</option>
                    </select>
                </div>
            </div>

            <div id="public-tags-bar" class="filter-pills-row" aria-label="فیلتر برچسب‌ها"></div>

            <div id="public-courses-grid" class="courses-grid-classic">
                <div class="card" style="grid-column:1/-1;text-align:center;color:var(--slate-600)">در حال بارگذاری دوره‌های آموزشی...</div>
            </div>
        </div>
    </section>

    <section class="section" id="teachers-section" style="padding-top:12px">
        <div class="container">
            <div class="section-header-classic">
                <div>
                    <h2>اساتید</h2>
                    <p class="section-sub">بهره‌گیری از محضر اساتید برجسته و مدرسان تخصصی سامانه</p>
                </div>
                <a href="#teachers-section" class="section-link">مشاهده همه اساتید &larr;</a>
            </div>

            <div id="public-teachers-grid" class="teachers-grid">
                <div style="grid-column:1/-1;text-align:center;color:var(--slate-600);padding:16px">در حال بارگذاری فهرست اساتید...</div>
            </div>
        </div>
    </section>

    <section class="section" id="posts-section" style="padding-top:12px">
        <div class="container">
            <div class="ornament-panel">
                <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tr" aria-hidden="true">
                <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tl" aria-hidden="true">
                <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark br" aria-hidden="true">
                <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark bl" aria-hidden="true">
                <div class="section-header-classic" style="margin-bottom:18px">
                    <div>
                        <h2>پژوهش‌ها و مقالات علمی</h2>
                        <p class="section-sub">یادداشت‌ها، مقالات تخصصی و آخرین اطلاعیه‌های آموزشی (با امکان ارسال دیدگاه توسط اعضا)</p>
                    </div>
                    <a href="posts.php" class="section-link">مشاهده همه مقالات &larr;</a>
                </div>

                <div id="public-posts-wrap">
                    <div style="text-align:center;color:var(--slate-600);padding:20px">در حال بارگذاری مقالات و پست‌ها...</div>
                </div>
            </div>
        </div>
    </section>
</main>

<?php require __DIR__ . '/app/Views/public_footer_band.php'; ?>

<div id="global-modal" class="modal-backdrop">
    <div class="modal-dialog">
        <div class="modal-header">
            <span id="global-modal-title">عنوان</span>
            <button type="button" class="modal-close">&times;</button>
        </div>
        <div id="global-modal-body" class="modal-body"></div>
    </div>
</div>

<?php require __DIR__ . '/app/Views/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/public.js"></script>
</body>
</html>
