<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Security;
use App\Core\Theme;
use App\Services\CourseService;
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
$defaultTheme = 'navy_gold';
$course = null;

try {
    $user = Auth::user();
    $allSettings = SettingsService::getAll();
    $siteTitle = ($allSettings['site_title'] ?? '') ?: $siteTitle;
    $siteSubtitle = trim((string)($allSettings['site_subtitle'] ?? ''));
    $siteDescription = ($allSettings['site_description'] ?? '') ?: $siteDescription;
    $siteLogo = (string)($allSettings['site_logo'] ?? '');
    $siteBg = (string)($allSettings['site_bg'] ?? '');
    $defaultTheme = ($allSettings['default_theme'] ?? '') ?: 'navy_gold';
    $course = ($idOrSlug !== '' && $idOrSlug !== '0') ? CourseService::getCourseDetail($idOrSlug, true) : null;
} catch (\Throwable $e) {
    // حفظ عملکرد صفحه
}
if (!$course) {
    http_response_code(404);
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

$baseUrl = \App\Core\Url::canonicalBase($allSettings);

$seo = [
    'title' => $course ? (($course['meta_title'] ?: $course['title']) . ' | ' . $siteTitle) : ('دوره یافت نشد | ' . $siteTitle),
    'description' => $course ? ($course['meta_description'] ?: ($course['short_description'] ?? '')) : '',
    'keywords' => $course['meta_keywords'] ?? '',
    'canonical' => $course ? ($baseUrl . '/course.php?slug=' . urlencode($course['slug'])) : '',
    'image' => ($course && !empty($course['thumbnail_path'])) ? ($baseUrl . '/' . ltrim($course['thumbnail_path'], '/')) : '',
    'type' => 'article',
    'schema' => $course ? [
        '@context' => 'https://schema.org',
        '@type' => 'Course',
        'name' => $course['title'],
        'description' => $course['short_description'] ?: $course['description'],
        'courseCode' => $course['code'],
        'provider' => ['@type' => 'Organization', 'name' => $siteTitle],
    ] : null,
];
$navActive = 'courses';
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
<body class="<?= implode(' ', $bodyClasses) ?>" style="<?= $bodyStyle ?>" data-course-key="<?= Security::e($idOrSlug) ?>" data-user-role="<?= Security::e($user['role'] ?? '') ?>">

<?php require __DIR__ . '/app/Views/public_header.php'; ?>

<?php if ($course): ?>
<div class="breadcrumb-strip">
    <div class="container">
        <a href="index.php">صفحه اصلی</a>
        <span class="breadcrumb-sep">/</span>
        <a href="index.php#courses-section">دوره‌ها و دروس</a>
        <span class="breadcrumb-sep">/</span>
        <span><?= Security::e($course['category']) ?></span>
        <span class="breadcrumb-sep">/</span>
        <strong style="color:var(--primary)"><?= Security::e($course['title']) ?></strong>
    </div>
</div>
<?php endif; ?>

<main class="section" style="flex:1;padding-top:24px">
    <div class="container" id="course-detail-container">
        <?php if (!$course): ?>
            <div class="card" style="text-align:center">
                <h2>دوره مورد نظر یافت نشد</h2>
                <a href="index.php" class="btn btn-primary">بازگشت به فهرست دوره‌ها</a>
            </div>
        <?php else: ?>
            <div class="card" style="text-align:center;color:var(--slate-600)">در حال دریافت جزئیات دوره...</div>
        <?php endif; ?>
    </div>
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
