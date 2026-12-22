<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\JalaliDate;
use App\Core\Security;
use App\Core\Theme;
use App\Services\PostService;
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
$siteSubtitle = '';
$siteDescription = 'پایگاه نشر مقالات تخصصی، تقریرات، یادداشت‌ها و اطلاعیه‌های علمی';
$siteLogo = '';
$siteBg = '';
$allSettings = [];
$archive = ['featured' => null, 'items' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1, 'categories' => [], 'authors' => [], 'popular_tags' => []];

$initSearch = trim((string)($_GET['search'] ?? ''));
$initCat = trim((string)($_GET['category'] ?? ''));
$initTag = trim((string)($_GET['tag'] ?? ''));
$initSort = trim((string)($_GET['sort'] ?? 'newest'));
$initPage = max(1, (int)($_GET['page'] ?? 1));

try {
    $user = Auth::user();
    $allSettings = SettingsService::getAll();
    $siteTitle = ($allSettings['site_title'] ?? '') ?: $siteTitle;
    $siteSubtitle = trim((string)($allSettings['site_subtitle'] ?? ''));
    $siteDescription = ($allSettings['site_description'] ?? '') ?: $siteDescription;
    $siteLogo = (string)($allSettings['site_logo'] ?? '');
    $siteBg = (string)($allSettings['site_bg'] ?? '');
    $archive = PostService::listArchiveData([
        'search' => $initSearch,
        'category' => $initCat,
        'tag' => $initTag,
        'sort' => $initSort,
        'page' => $initPage,
        'per_page' => 6,
    ]);
} catch (\Throwable $e) {
}

$uiMode = $user['ui_mode'] ?? 'simple';
$bodyClasses = [];
if ($uiMode === 'modern') {
    $bodyClasses[] = 'ui-modern';
}
if ($siteBg !== '') {
    $bodyClasses[] = 'has-custom-bg';
}
$bodyStyle = $siteBg !== '' ? "background-image:url('" . Security::e($siteBg) . "')" : '';

$baseUrl = \App\Core\Url::canonicalBase($allSettings);

$seo = [
    'title' => 'مطالب و مقالات پژوهشی | ' . $siteTitle,
    'description' => $siteDescription,
    'keywords' => 'مقالات علمی, پژوهش, یادداشت آموزشی, اطلاعیه‌ها',
    'canonical' => $baseUrl . '/posts.php',
    'type' => 'website',
];
$navActive = 'posts';
$canWritePost = $user && in_array($user['role'], [Auth::ROLE_ADMIN, Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true);
$featured = $archive['featured'];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Security::e($csrf) ?>">
    <?php require __DIR__ . '/app/Views/seo_head.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
    <style><?= Theme::renderCssVars('navy_gold') ?></style>
</head>
<body class="<?= implode(' ', $bodyClasses) ?>" style="<?= $bodyStyle ?>" data-archive-page="1">

<?php require __DIR__ . '/app/Views/public_header.php'; ?>

<div class="breadcrumb-strip">
    <div class="container">
        <a href="index.php">صفحه اصلی</a>
        <span>/</span>
        <span>پژوهش و مقالات</span>
        <span>/</span>
        <strong>مقالات و یادداشت‌های علمی</strong>
    </div>
</div>

<main class="section" style="flex:1;padding-top:22px">
    <div class="container">
        <!-- عنوان تزئینی بخش مطالب مطابق طرح -->
        <div class="archive-ornament-title">
            <div class="archive-title-line">
                <span class="orn-line"></span>
                <img src="assets/img/kit/shamsah-logo.png" alt="" style="width:22px;height:22px;object-fit:contain" aria-hidden="true">
                <h1>مطالب و مقالات پژوهشی</h1>
                <img src="assets/img/kit/shamsah-logo.png" alt="" style="width:22px;height:22px;object-fit:contain" aria-hidden="true">
                <span class="orn-line"></span>
            </div>
            <p class="section-sub">پایگاه نشر مقالات تخصصی، تقریرات، یادداشت‌ها و دستاوردهای علمی اساتید و پژوهشگران</p>
        </div>

        <!-- مقاله برگزیده پژوهشی -->
        <?php if ($featured): ?>
            <section class="ornament-panel archive-featured-card" aria-label="مقاله برگزیده">
                <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament right" aria-hidden="true">
                <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament left" aria-hidden="true">
                <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament br" aria-hidden="true">
                <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament bl" aria-hidden="true">
                <div class="archive-featured-grid">
                    <a href="post.php?slug=<?= urlencode($featured['slug']) ?>" class="archive-featured-arch">
                        <?php if (!empty($featured['thumbnail_path'])): ?>
                            <img src="<?= Security::e($featured['thumbnail_path']) ?>" alt="<?= Security::e($featured['title']) ?>">
                        <?php else: ?>
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" style="position:relative;z-index:1"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        <?php endif; ?>
                        <svg class="mihrab-svg-frame" viewBox="0 0 600 420" preserveAspectRatio="none" aria-hidden="true">
                            <path d="M0,0 H600 V420 H0 Z M55,390 V180 C55,105 165,65 300,24 C435,65 545,105 545,180 V390 Z" fill="rgba(255,255,255,0.45)" fill-rule="evenodd"/>
                            <path d="M55,390 V180 C55,105 165,65 300,24 C435,65 545,105 545,180 V390 Z" fill="none" stroke="#c8963b" stroke-width="2.5"/>
                        </svg>
                    </a>
                    <div class="archive-featured-body">
                        <div>
                            <span class="pill pill-gold">مقاله برگزیده پژوهشی • <?= Security::e($featured['category']) ?></span>
                        </div>
                        <h2 style="margin:6px 0 8px;font-size:1.55rem;line-height:1.45;color:var(--primary)">
                            <a href="post.php?slug=<?= urlencode($featured['slug']) ?>"><?= Security::e($featured['title']) ?></a>
                        </h2>
                        <div class="archive-meta-line">
                            <span>نویسنده: <strong><?= Security::e($featured['author_name'] ?: 'تحریریه علمی') ?></strong></span>
                            <span>•</span>
                            <span><?= JalaliDate::format($featured['published_at'] ?: $featured['created_at'], false) ?></span>
                        </div>
                        <?php if (!empty($featured['excerpt'])): ?>
                            <p style="color:var(--slate-600);margin:10px 0 14px;line-height:1.9"><?= Security::e($featured['excerpt']) ?></p>
                        <?php endif; ?>
                        <div class="archive-meta-line" style="margin-bottom:16px">
                            <span>⏱ <?= JalaliDate::digits((string)($featured['reading_minutes'] ?? 5)) ?> دقیقه مطالعه</span>
                            <span>•</span>
                            <span>👁 <?= JalaliDate::digits((string)($featured['view_count'] ?? 0)) ?> بازدید</span>
                        </div>
                        <div style="display:flex;gap:10px;flex-wrap:wrap">
                            <a href="post.php?slug=<?= urlencode($featured['slug']) ?>" class="btn btn-primary btn-sm">مطالعه کامل مقاله &larr;</a>
                            <?php if (!empty($featured['attachment_path'])): ?>
                                <a href="<?= Security::e($featured['attachment_path']) ?>" target="_blank" download class="btn btn-outline btn-sm">دریافت نسخه PDF</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <!-- نوار جستجو، دسته‌بندی و مرتب‌سازی -->
        <section class="archive-toolbar" aria-label="جستجو و فیلتر مطالب">
            <div class="archive-search-wrap">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="archive-search" class="input" value="<?= Security::e($initSearch) ?>" placeholder="جستجو در عنوان، نویسنده، کلیدواژه‌ها...">
            </div>
            <div class="archive-filter-row">
                <div class="filter-pills-row" id="archive-cats-pills">
                    <button type="button" class="tag-pill js-arch-cat <?= ($initCat === '' || $initCat === 'all') ? 'active' : '' ?>" data-cat="all">همه مقالات</button>
                    <?php foreach ($archive['categories'] as $cat): ?>
                        <button type="button" class="tag-pill js-arch-cat <?= $initCat === $cat['category'] ? 'active' : '' ?>" data-cat="<?= Security::e($cat['category']) ?>">
                            <?= Security::e($cat['category']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <select id="archive-sort" class="select" style="width:165px">
                    <option value="newest" <?= $initSort === 'newest' ? 'selected' : '' ?>>جدیدترین‌ها</option>
                    <option value="popular" <?= $initSort === 'popular' ? 'selected' : '' ?>>پربازدیدترین‌ها</option>
                    <option value="oldest" <?= $initSort === 'oldest' ? 'selected' : '' ?>>قدیمی‌ترین‌ها</option>
                </select>
            </div>
        </section>

        <!-- چیدمان دو ستونه: فهرست ۲ ستونه مقالات (راست) + سایدبار (چپ) -->
        <div class="posts-archive-layout" id="archive-posts-list">
            <div class="posts-archive-main">
                <div id="archive-posts-grid" class="posts-archive-grid">
                    <?php if (empty($archive['items'])): ?>
                        <div class="card" style="grid-column:1/-1;text-align:center;color:var(--slate-600)">
                            هنوز مطلبی با این فیلتر منتشر نشده است.
                        </div>
                    <?php else: ?>
                        <?php foreach ($archive['items'] as $p): ?>
                            <article class="archive-post-card">
                                <a href="post.php?slug=<?= urlencode($p['slug']) ?>" class="archive-post-thumb">
                                    <?php if (!empty($p['thumbnail_path'])): ?>
                                        <img src="<?= Security::e($p['thumbnail_path']) ?>" alt="<?= Security::e($p['title']) ?>">
                                    <?php else: ?>
                                        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                                    <?php endif; ?>
                                </a>
                                <div class="archive-post-body">
                                    <h3 class="archive-post-title">
                                        <a href="post.php?slug=<?= urlencode($p['slug']) ?>"><?= Security::e($p['title']) ?></a>
                                    </h3>
                                    <div style="font-size:0.78rem;color:var(--slate-600)"><?= Security::e($p['category']) ?> • <?= JalaliDate::digits((string)($p['reading_minutes'] ?? 5)) ?> دقیقه مطالعه</div>
                                    <div class="archive-post-footer">
                                        <span><?= Security::e($p['author_name'] ?: 'تحریریه') ?> • <?= JalaliDate::format($p['published_at'] ?: $p['created_at'], false) ?></span>
                                        <?php if (!empty($p['attachment_path'])): ?>
                                            <a href="<?= Security::e($p['attachment_path']) ?>" download class="archive-pdf-link">دریافت PDF</a>
                                        <?php else: ?>
                                            <a href="post.php?slug=<?= urlencode($p['slug']) ?>" class="archive-pdf-link">مطالعه &larr;</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="archive-pagination" id="archive-pagination">
                    <?php for ($i = 1; $i <= $archive['total_pages']; $i++): ?>
                        <button type="button" class="page-num-btn js-arch-page <?= $i === $archive['page'] ? 'active' : '' ?>" data-page="<?= $i ?>"><?= JalaliDate::digits((string)$i) ?></button>
                    <?php endfor; ?>
                </div>
            </div>

            <aside class="posts-archive-sidebar">
                <div class="card archive-callout-card">
                    <h4 style="margin:0 0 8px;color:var(--primary)">فراخوان انتشار و ارسال مقاله</h4>
                    <ul style="margin:0 0 14px;padding-right:18px;font-size:0.84rem;color:var(--slate-600);line-height:1.9">
                        <li>پایگاه مقالات علمی و پژوهشی سامانه</li>
                        <li>انتشار یادداشت‌ها و تقریرات اساتید</li>
                        <li>امکان پیوست فایل PDF و ارجاعات علمی</li>
                    </ul>
                    <a href="<?= $canWritePost ? 'panel.php' : 'login.php' ?>" class="btn btn-teal btn-sm" style="width:100%">
                        <?= $canWritePost ? 'ورود به میز نویسندگی' : 'ورود جهت ارسال / مشارکت' ?>
                    </a>
                </div>

                <div class="card">
                    <h4 class="card-title" style="font-size:0.96rem">پژوهشگران و نویسندگان</h4>
                    <div style="display:grid;gap:10px" id="archive-authors-box">
                        <?php foreach ($archive['authors'] as $au): ?>
                            <div class="sidebar-author-row">
                                <span class="sidebar-mini-avatar">
                                    <?php if (!empty($au['avatar_path'])): ?>
                                        <img src="<?= Security::e($au['avatar_path']) ?>" alt="">
                                    <?php else: ?>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="1.6"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg>
                                    <?php endif; ?>
                                </span>
                                <span style="flex:1;font-size:0.85rem;font-weight:700;color:var(--primary)"><?= Security::e($au['full_name']) ?></span>
                                <span class="pill" style="font-size:0.72rem"><?= JalaliDate::digits((string)$au['posts_count']) ?> اثر</span>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($archive['authors'])): ?>
                            <div style="font-size:0.84rem;color:var(--slate-600)">هنوز نویسنده‌ای ثبت نشده است.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <h4 class="card-title" style="font-size:0.96rem">دسته‌بندی موضوعی مطالب</h4>
                    <ul class="sidebar-cat-list">
                        <?php foreach ($archive['categories'] as $cat): ?>
                            <li>
                                <a href="posts.php?category=<?= urlencode($cat['category']) ?>">
                                    <span>• <?= Security::e($cat['category']) ?></span>
                                    <strong><?= JalaliDate::digits((string)$cat['cnt']) ?></strong>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <?php if (!empty($archive['popular_tags'])): ?>
                <div class="card">
                    <h4 class="card-title" style="font-size:0.96rem">کلیدواژه‌های پرکاربرد</h4>
                    <div class="tags-bar">
                        <?php foreach ($archive['popular_tags'] as $tg): ?>
                            <button type="button" class="tag-pill js-arch-tag <?= $initTag === $tg['slug'] ? 'active' : '' ?>" data-tag="<?= Security::e($tg['slug']) ?>"><?= Security::e($tg['name']) ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</main>

<?php require __DIR__ . '/app/Views/public_footer_band.php'; ?>
<?php require __DIR__ . '/app/Views/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/public.js"></script>
</body>
</html>
