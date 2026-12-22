<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\JalaliDate;
use App\Core\Security;
use App\Core\Theme;
use App\Services\CommentService;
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
$idOrSlug = trim((string)($_GET['slug'] ?? ($_GET['id'] ?? '')));
$siteTitle = $config['app']['name'] ?? 'سامانه آموزشی';
$siteSubtitle = '';
$siteDescription = '';
$siteLogo = '';
$siteBg = '';
$allSettings = [];
$post = null;
$comments = [];
$extras = ['categories' => [], 'recent_posts' => [], 'related_course' => null, 'popular_tags' => []];

try {
    $user = Auth::user();
    $allSettings = SettingsService::getAll();
    $siteTitle = ($allSettings['site_title'] ?? '') ?: $siteTitle;
    $siteSubtitle = trim((string)($allSettings['site_subtitle'] ?? ''));
    $siteDescription = ($allSettings['site_description'] ?? '') ?: $siteDescription;
    $siteLogo = (string)($allSettings['site_logo'] ?? '');
    $siteBg = (string)($allSettings['site_bg'] ?? '');
    $post = ($idOrSlug !== '' && $idOrSlug !== '0') ? PostService::getPost($idOrSlug, true) : null;
    if ($post) {
        PostService::incrementViewCount((int)$post['id']);
        $post['view_count'] = ((int)($post['view_count'] ?? 0)) + 1;
        $comments = CommentService::listApprovedForPost((int)$post['id']);
        $extras = PostService::getSinglePostExtras($post);
    }
} catch (\Throwable $e) {
}

if (!$post) {
    http_response_code(404);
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
    'title' => $post ? (($post['meta_title'] ?: $post['title']) . ' | ' . $siteTitle) : ('مطلب یافت نشد | ' . $siteTitle),
    'description' => $post ? ($post['meta_description'] ?: ($post['excerpt'] ?? '')) : '',
    'keywords' => $post['meta_keywords'] ?? '',
    'canonical' => $post ? ($baseUrl . '/post.php?slug=' . urlencode($post['slug'])) : '',
    'image' => ($post && !empty($post['thumbnail_path'])) ? ($baseUrl . '/' . ltrim($post['thumbnail_path'], '/')) : '',
    'type' => 'article',
    'schema' => $post ? [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $post['title'],
        'description' => $post['meta_description'] ?: $post['excerpt'],
        'datePublished' => $post['published_at'] ?: $post['created_at'],
        'author' => ['@type' => 'Person', 'name' => $post['author_name'] ?: $siteTitle],
    ] : null,
];
$navActive = 'posts';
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
<body class="<?= implode(' ', $bodyClasses) ?>" style="<?= $bodyStyle ?>"
      data-post-id="<?= $post ? (int)$post['id'] : 0 ?>"
      data-logged-in="<?= $user ? '1' : '0' ?>">

<?php require __DIR__ . '/app/Views/public_header.php'; ?>

<div class="breadcrumb-strip">
    <div class="container">
        <a href="index.php">صفحه اصلی</a>
        <span>/</span>
        <a href="posts.php">مطالب و مقالات</a>
        <?php if ($post): ?>
            <span>/</span>
            <a href="posts.php?category=<?= urlencode($post['category']) ?>"><?= Security::e($post['category']) ?></a>
            <span>/</span>
            <strong><?= Security::e($post['title']) ?></strong>
        <?php endif; ?>
    </div>
</div>

<main class="section" style="flex:1;padding-top:20px">
    <div class="container">
        <?php if (!$post): ?>
            <article class="card" style="text-align:center">
                <h1>مطلب مورد نظر یافت نشد</h1>
                <a href="posts.php" class="btn btn-primary">بازگشت به فهرست مطالب</a>
            </article>
        <?php else: ?>
            <!-- باکس هدر و تصویر محرابی بالای صفحه هر مطلب مطابق طرح -->
            <section class="post-hero-ornament-card">
                <div class="post-hero-top-divider">
                    <span class="orn-line"></span>
                    <span>✦ مطالب و مقالات ✦</span>
                    <span class="orn-line"></span>
                </div>
                <div style="margin-bottom:8px">
                    <span class="pill pill-primary"><?= Security::e($post['category']) ?></span>
                </div>
                <h1 class="post-hero-h1"><?= Security::e($post['title']) ?></h1>
                <div class="post-hero-meta-bar">
                    <div class="post-meta-items">
                        <span>منتشر شده در: <strong><?= JalaliDate::format($post['published_at'] ?: $post['created_at'], false) ?></strong></span>
                        <span>|</span>
                        <span>زمان مطالعه: <strong><?= JalaliDate::digits((string)($post['reading_minutes'] ?? 5)) ?> دقیقه</strong></span>
                        <span>|</span>
                        <span>توسط: <strong><?= Security::e($post['author_name'] ?: 'تحریریه علمی') ?></strong></span>
                        <span>|</span>
                        <span>بازدید: <strong><?= JalaliDate::digits((string)($post['view_count'] ?? 1)) ?> نفر</strong></span>
                    </div>
                    <div class="post-action-icons">
                        <button type="button" class="icon-btn js-copy-post-link" title="کپی لینک اشتراک‌گذاری" aria-label="اشتراک‌گذاری">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        </button>
                        <button type="button" class="icon-btn" onclick="window.print()" title="چاپ مطلب" aria-label="چاپ">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                        </button>
                    </div>
                </div>

                <div class="post-hero-arch-box">
                    <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament right" aria-hidden="true">
                    <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament left" aria-hidden="true">
                    <div class="post-hero-arch-media">
                        <?php if (!empty($post['thumbnail_path'])): ?>
                            <img src="<?= Security::e($post['thumbnail_path']) ?>" alt="<?= Security::e($post['title']) ?>">
                        <?php else: ?>
                            <svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" style="position:relative;z-index:1"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                        <?php endif; ?>
                        <svg class="mihrab-svg-frame" viewBox="0 0 1000 320" preserveAspectRatio="none" aria-hidden="true">
                            <path d="M0,0 H1000 V320 H0 Z M40,320 V155 C40,85 260,45 500,14 C740,45 960,85 960,155 V320 Z" fill="#ffffff" fill-rule="evenodd"/>
                            <path d="M40,320 V155 C40,85 260,45 500,14 C740,45 960,85 960,155 V320" fill="none" stroke="#c8963b" stroke-width="2.5"/>
                        </svg>
                    </div>
                    <div class="post-arch-caption-pill">تصویر و نمای مطلب: <?= Security::e($post['title']) ?></div>
                </div>
            </section>

            <!-- بدنه دوتایی: متن مقاله + سایدبار -->
            <div class="post-single-layout">
                <div class="post-main-column">
                    <article class="card" style="padding:26px">
                        <?php if (!empty($post['excerpt'])): ?>
                            <p class="post-excerpt-callout"><?= Security::e($post['excerpt']) ?></p>
                        <?php endif; ?>

                        <div class="post-content-body">
                            <?= PostService::renderPostHtml((string)$post['content']) ?>
                        </div>

                        <?php if (!empty($post['attachment_path'])): ?>
                            <div class="post-attachment-banner">
                                <div>
                                    <strong style="color:var(--primary)">فایل ضمیمه / نسخه کامل PDF</strong>
                                    <div style="font-size:0.82rem;color:var(--slate-600)"><?= Security::e($post['attachment_name'] ?: 'فایل ضمیمه مقاله') ?></div>
                                </div>
                                <a href="<?= Security::e($post['attachment_path']) ?>" download class="btn btn-primary btn-sm">دانلود فایل ضمیمه</a>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($extras['related_course'])): $rc = $extras['related_course']; ?>
                            <div class="post-course-promo-box">
                                <div class="promo-ornament-title">✦ پیشنهاد مرتبط آموزشی ✦</div>
                                <h3 style="margin:4px 0 6px;color:var(--primary)"><?= Security::e($rc['title']) ?></h3>
                                <div style="font-size:0.84rem;color:var(--slate-600);margin-bottom:12px">
                                    <?= Security::e($rc['category']) ?> • <?= JalaliDate::digits((string)$rc['total_terms']) ?> ترم (هر ترم <?= JalaliDate::digits((string)$rc['hours_per_term']) ?> ساعت)
                                </div>
                                <div style="display:flex;justify-content:center;gap:10px;flex-wrap:wrap">
                                    <a href="course.php?slug=<?= urlencode($rc['slug']) ?>" class="btn btn-primary btn-sm">مشاهده و ثبت‌نام دوره &larr;</a>
                                    <a href="course.php?slug=<?= urlencode($rc['slug']) ?>#sec-syllabus" class="btn btn-outline btn-sm">مشاهده سرفصل‌ها و اساتید</a>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($post['references_text'])): ?>
                            <div class="post-references-box">
                                <strong>منابع و مراجع:</strong>
                                <div style="margin-top:6px;white-space:pre-line"><?= Security::e($post['references_text']) ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($post['tags'])): ?>
                            <div class="tags-bar" style="margin-top:20px">
                                <?php foreach ($post['tags'] as $tag): ?>
                                    <a href="posts.php?tag=<?= urlencode($tag['slug']) ?>" class="tag-pill">#<?= Security::e($tag['name']) ?></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="post-bottom-actions">
                            <a href="posts.php" class="btn btn-outline btn-sm">&rsaquo; بازگشت به فهرست مطالب و مقالات</a>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                <button type="button" class="btn btn-outline btn-sm js-copy-post-link">اشتراک‌گذاری</button>
                                <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">چاپ</button>
                            </div>
                        </div>
                    </article>

                    <!-- بخش دیدگاه‌ها -->
                    <section class="card" id="post-comments-section">
                        <div class="card-title">
                            <span>دیدگاه‌های دانش‌پژوهان و مخاطبان</span>
                            <span class="pill pill-gold">نمایش پس از تایید مدیریت</span>
                        </div>

                        <?php if ($user): ?>
                            <form id="comment-submit-form" style="margin-bottom:24px;padding:16px;background:var(--primary-soft);border-radius:14px;border:1px solid var(--border)">
                                <input type="hidden" name="post_id" value="<?= (int)$post['id'] ?>">
                                <input type="hidden" name="parent_id" id="comment-parent-id" value="">
                                <div id="reply-banner" style="display:none;margin-bottom:10px;padding:8px 12px;background:#fff;border-radius:10px;border:1px solid var(--accent);align-items:center;justify-content:space-between">
                                    <span style="font-size:0.84rem">در حال پاسخ به دیدگاه: <strong id="reply-target-name"></strong></span>
                                    <button type="button" class="btn btn-outline btn-sm" id="cancel-reply-btn">لغو پاسخ</button>
                                </div>
                                <div class="form-group" style="margin-bottom:10px">
                                    <label for="comment-content">دیدگاه خود را بنویسید (<?= Security::e($user['full_name']) ?>)</label>
                                    <textarea id="comment-content" name="content" class="textarea" rows="3" required placeholder="نظر یا پرسش علمی خود را بنویسید..."></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">ارسال دیدگاه</button>
                            </form>
                        <?php else: ?>
                            <div style="margin-bottom:22px;padding:16px;border-radius:14px;background:var(--primary-light);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
                                <span style="color:var(--primary);font-weight:600">برای ثبت دیدگاه و پاسخ به نظرات، ابتدا وارد حساب کاربری خود شوید.</span>
                                <a href="login.php" class="btn btn-primary btn-sm">ورود به سامانه</a>
                            </div>
                        <?php endif; ?>

                        <div id="post-comments-list" data-initial-comments="<?= Security::e((string)json_encode($comments, JSON_UNESCAPED_UNICODE)) ?>"></div>
                    </section>
                </div>

                <aside class="post-sidebar">
                    <div class="card">
                        <h4 class="card-title" style="font-size:0.96rem">دسته‌بندی مطالب و مقالات</h4>
                        <ul class="sidebar-cat-list">
                            <?php foreach ($extras['categories'] as $cat): ?>
                                <li>
                                    <a href="posts.php?category=<?= urlencode($cat['category']) ?>">
                                        <span>• <?= Security::e($cat['category']) ?></span>
                                        <strong><?= JalaliDate::digits((string)$cat['cnt']) ?></strong>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="card">
                        <h4 class="card-title" style="font-size:0.96rem">آخرین مطالب و اطلاعیه‌ها</h4>
                        <div style="display:grid;gap:10px">
                            <?php foreach ($extras['recent_posts'] as $rp): ?>
                                <a href="post.php?slug=<?= urlencode($rp['slug']) ?>" class="sidebar-recent-item">
                                    <span class="sidebar-recent-thumb">
                                        <?php if (!empty($rp['thumbnail_path'])): ?>
                                            <img src="<?= Security::e($rp['thumbnail_path']) ?>" alt="">
                                        <?php else: ?>
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/></svg>
                                        <?php endif; ?>
                                    </span>
                                    <span style="min-width:0;flex:1">
                                        <strong style="display:block;font-size:0.83rem;color:var(--primary);line-height:1.45"><?= Security::e($rp['title']) ?></strong>
                                        <span style="font-size:0.74rem;color:var(--slate-600)"><?= Security::e($rp['category']) ?></span>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if (!empty($extras['related_course'])): $rc = $extras['related_course']; ?>
                    <div class="card" style="background:linear-gradient(180deg,#ffffff 0%,#f5f8fc 100%)">
                        <h4 class="card-title" style="font-size:0.96rem">دوره در حال ثبت‌نام</h4>
                        <div style="font-weight:800;color:var(--primary);margin-bottom:4px"><?= Security::e($rc['title']) ?></div>
                        <p style="font-size:0.8rem;color:var(--slate-600);margin:0 0 12px"><?= Security::e($rc['short_description'] ?: 'دوره تخصصی با ساختار چندترمی') ?></p>
                        <a href="course.php?slug=<?= urlencode($rc['slug']) ?>" class="btn btn-primary btn-sm" style="width:100%">ثبت‌نام و مشاهده دوره</a>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($extras['popular_tags'])): ?>
                    <div class="card">
                        <h4 class="card-title" style="font-size:0.96rem">برچسب‌های پربازدید</h4>
                        <div class="tags-bar">
                            <?php foreach ($extras['popular_tags'] as $tg): ?>
                                <a href="posts.php?tag=<?= urlencode($tg['slug']) ?>" class="tag-pill">#<?= Security::e($tg['name']) ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require __DIR__ . '/app/Views/public_footer_band.php'; ?>
<?php require __DIR__ . '/app/Views/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/public.js"></script>
</body>
</html>
