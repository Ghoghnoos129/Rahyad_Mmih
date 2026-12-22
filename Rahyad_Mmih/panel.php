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

if (!Auth::check()) {
    header('Location: login.php');
    exit;
}

$user = Auth::user();
$role = $user['role'];
$csrf = Security::getCsrfToken();
$allSettings = SettingsService::getAll();
$siteTitle = ($allSettings['site_title'] ?? '') ?: $config['app']['name'];
$siteSubtitle = trim((string)($allSettings['site_subtitle'] ?? ''));
$siteDescription = ($allSettings['site_description'] ?? '') ?: $siteSubtitle;
$siteLogo = (string)($allSettings['site_logo'] ?? '');
$siteBg = (string)($allSettings['site_bg'] ?? '');
$defaultTheme = ($allSettings['default_theme'] ?? '') ?: 'navy_gold';
$activeTheme = ($user['color_theme'] ?? '') ?: $defaultTheme;
$uiMode = $user['ui_mode'] ?? 'simple';
$isAdminLike = Auth::isAdmin($role);
$isPrimaryAdmin = ($role === Auth::ROLE_ADMIN);
$qbInstructors = ($allSettings['question_bank_visible_instructors'] ?? '1') === '1';
$qbStudents = ($allSettings['question_bank_visible_students'] ?? '1') === '1';
$showQuestionBank = $isAdminLike || $role === Auth::ROLE_VICE_DEAN
    || ($role === Auth::ROLE_INSTRUCTOR && $qbInstructors)
    || ($role === Auth::ROLE_STUDENT && $qbStudents);
$titleMax = (int)($config['limits']['site_title_max'] ?? 45);
$subtitleMax = (int)($config['limits']['site_subtitle_max'] ?? 70);
$descMax = (int)($config['limits']['site_description_max'] ?? 160);
$bodyClasses = [];
if ($uiMode === 'modern') {
    $bodyClasses[] = 'ui-modern';
}
if ($siteBg !== '') {
    $bodyClasses[] = 'has-custom-bg';
}
$bodyStyle = $siteBg !== '' ? "background-image:url('" . Security::e($siteBg) . "')" : '';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Security::e($csrf) ?>">
    <title>پنل آموزشی | <?= Security::e($siteTitle) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style id="user-theme-vars"><?= Theme::renderCssVars($activeTheme) ?></style>
</head>
<body class="<?= implode(' ', $bodyClasses) ?>" style="<?= $bodyStyle ?>" data-user-id="<?= (int)$user['id'] ?>" data-user-role="<?= Security::e($role) ?>" data-user-theme="<?= Security::e($activeTheme) ?>" data-ui-mode="<?= Security::e($uiMode) ?>" data-limit-title="<?= $titleMax ?>" data-limit-subtitle="<?= $subtitleMax ?>" data-limit-desc="<?= $descMax ?>">

<header class="panel-topbar-full">
    <div class="panel-topbar-inner">
        <div style="display:flex;align-items:center;gap:12px">
            <button type="button" id="mobile-sidebar-toggle" class="btn btn-outline btn-sm mobile-menu-btn">منو</button>
            <div class="brand-logo">
                <span class="brand-icon">
                    <?php if ($siteLogo !== ''): ?>
                        <img src="<?= Security::e($siteLogo) ?>" alt="<?= Security::e($siteTitle) ?>">
                    <?php else: ?>
                        <svg width="24" height="24" viewBox="0 0 36 36" aria-hidden="true">
                            <polygon points="18,2 22,10 30,6 26,14 34,18 26,22 30,30 22,26 18,34 14,26 6,30 10,22 2,18 10,14 6,6 14,10" fill="none" stroke="#163b65" stroke-width="1.8"/>
                            <circle cx="18" cy="18" r="6" fill="none" stroke="#b89248" stroke-width="1.8"/>
                            <circle cx="18" cy="18" r="2.2" fill="#163b65"/>
                        </svg>
                    <?php endif; ?>
                </span>
                <span>
                    <?= Security::e($siteTitle) ?>
                    <span class="brand-sub">پنل کاربری • <?= Security::e(Auth::roleLabel($role)) ?></span>
                </span>
            </div>
            <button type="button" id="sidebar-collapse-btn" class="icon-btn" style="width:34px;height:34px" title="جمع‌کردن یا بازکردن منوی کناری" aria-label="جمع‌کردن یا بازکردن منوی کناری">&#8644;</button>
        </div>

        <div class="panel-search-box">
            <span class="panel-search-ico">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            </span>
            <input type="text" id="panel-quick-search" placeholder="جستجو در دروس، جلسات، کاربران و فهرست‌ها...">
        </div>

        <div style="display:flex;align-items:center;gap:10px">
            <div id="online-status-badge"></div>
            <button type="button" class="notif-bell-btn" id="btn-open-notifs" title="اعلانات" aria-label="اعلانات">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                <span class="notif-badge" id="notif-unread-badge" style="display:none">0</span>
            </button>
            <div class="user-menu-wrap">
                <button type="button" class="panel-user-pill" id="topbar-user-btn" aria-haspopup="true" aria-expanded="false">
                    <span class="panel-user-pill-avatar">
                        <?php if (!empty($user['avatar_path'])): ?>
                            <img src="<?= Security::e($user['avatar_path']) ?>" alt="آواتار" style="width:100%;height:100%;object-fit:cover">
                        <?php else: ?>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg>
                        <?php endif; ?>
                    </span>
                    <span><?= Security::e($user['full_name']) ?></span>
                    <span style="font-size:0.72rem;color:var(--slate-400)">▾</span>
                </button>
                <div class="user-dropdown-menu" id="topbar-user-menu" role="menu">
                    <div class="user-dropdown-header">
                        <div style="font-weight:800;color:var(--primary)"><?= Security::e($user['full_name']) ?></div>
                        <div style="font-size:0.76rem;color:var(--slate-400)"><span dir="ltr">@<?= Security::e($user['username']) ?></span> • <?= Security::e(Auth::roleLabel($role)) ?></div>
                    </div>
                    <button type="button" class="user-dropdown-item js-user-menu-tab" data-tab="profile">
                        <span>👤</span><span>حساب کاربری</span>
                    </button>
                    <?php if ($isPrimaryAdmin): ?>
                        <button type="button" class="user-dropdown-item js-user-menu-tab" data-tab="settings">
                            <span>🛠️</span><span>تنظیمات جامع، فوتر و پشتیبان</span>
                        </button>
                        <button type="button" class="user-dropdown-item js-user-menu-tab" data-tab="security">
                            <span>🔐</span><span>امنیت و بازیابی رمز</span>
                        </button>
                    <?php endif; ?>
                    <div style="height:1px;background:var(--border);margin:4px 0"></div>
                    <a href="logout.php" class="user-dropdown-item danger">
                        <span>🚪</span><span>خروج</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<div class="panel-workspace" id="panel-layout">
    <aside class="panel-sidebar" id="panel-sidebar">
        <div class="sidebar-profile-card">
            <div class="teacher-avatar-ring" style="width:76px;height:76px">
                <?php if (!empty($user['avatar_path'])): ?>
                    <img src="<?= Security::e($user['avatar_path']) ?>" alt="آواتار" class="teacher-avatar" id="sidebar-avatar-img">
                <?php else: ?>
                    <div class="teacher-avatar" id="sidebar-avatar-fallback">
                        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg>
                    </div>
                <?php endif; ?>
            </div>
            <div class="user-meta-text" style="min-width:0;width:100%">
                <div style="font-weight:800;font-size:0.94rem;color:var(--primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= Security::e($user['full_name']) ?></div>
                <div style="margin-top:4px"><span class="pill pill-primary"><?= Security::e(Auth::roleLabel($role)) ?></span></div>
                <div style="font-size:0.74rem;color:var(--slate-400);margin-top:3px" dir="ltr">@<?= Security::e($user['username']) ?></div>
            </div>
        </div>

        <nav class="sidebar-nav" aria-label="منوی پنل">
            <button type="button" class="sidebar-link standalone-top active" data-tab="overview" title="پیشخوان">
                <span class="nav-icon">📋</span><span class="nav-text">پیشخوان</span>
            </button>

            <?php if ($isAdminLike || in_array($role, [Auth::ROLE_VICE_DEAN, Auth::ROLE_AUTHOR], true)): ?>
            <div class="sidebar-group content-highlight">
                <button type="button" class="sidebar-group-toggle">
                    <span class="sidebar-group-left"><span>🌐</span><span class="group-title">محتوا و وب‌سایت</span></span>
                    <span class="group-caret">▾</span>
                </button>
                <div class="sidebar-submenu">
                    <button type="button" class="sidebar-link" data-tab="posts" title="فهرست مطالب و مقالات">
                        <span class="nav-icon">✍️</span><span class="nav-text">مطالب و مقالات</span>
                    </button>
                    <button type="button" class="sidebar-link" data-tab="comments" title="مدیریت دیدگاه‌ها">
                        <span class="nav-icon">💬</span><span class="nav-text">مدیریت دیدگاه‌ها</span>
                    </button>
                    <?php if ($isAdminLike): ?>
                        <button type="button" class="sidebar-link" data-tab="sliders" title="اسلایدر صفحه اصلی">
                            <span class="nav-icon">🖼️</span><span class="nav-text">اسلایدر صفحه اصلی</span>
                        </button>
                    <?php endif; ?>
                    <?php if ($isAdminLike || $role === Auth::ROLE_VICE_DEAN): ?>
                        <button type="button" class="sidebar-link" data-tab="courses" title="دوره‌ها و سرفصل‌ها">
                            <span class="nav-icon">📚</span><span class="nav-text">دوره‌ها و سرفصل‌ها</span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($role !== Auth::ROLE_AUTHOR): ?>
            <div class="sidebar-group">
                <button type="button" class="sidebar-group-toggle">
                    <span class="sidebar-group-left"><span>🎓</span><span class="group-title">امور آموزشی</span></span>
                    <span class="group-caret">▾</span>
                </button>
                <div class="sidebar-submenu">
                    <?php if ($isAdminLike || $role === Auth::ROLE_VICE_DEAN): ?>
                        <button type="button" class="sidebar-link" data-tab="study_groups" title="گروه‌های دانش‌پژوهان">
                            <span class="nav-icon">🧩</span><span class="nav-text">گروه‌های دانش‌پژوهان</span>
                        </button>
                        <button type="button" class="sidebar-link" data-tab="classes" title="ترم‌ها، آرشیو و درس‌ها">
                            <span class="nav-icon">🗓️</span><span class="nav-text">ترم‌ها، آرشیو و درس‌ها</span>
                        </button>
                    <?php endif; ?>
                    <button type="button" class="sidebar-link" data-tab="holidays" title="تقویم تعطیلات رسمی">
                        <span class="nav-icon">📅</span><span class="nav-text">تقویم تعطیلات رسمی</span>
                    </button>
                    <?php if (in_array($role, [Auth::ROLE_STUDENT, Auth::ROLE_INSTRUCTOR], true)): ?>
                        <button type="button" class="sidebar-link" data-tab="schedule" title="برنامه هفتگی">
                            <span class="nav-icon">🕒</span><span class="nav-text">برنامه هفتگی</span>
                        </button>
                    <?php endif; ?>
                    <?php if ($isAdminLike || in_array($role, [Auth::ROLE_VICE_DEAN, Auth::ROLE_STUDENT], true)): ?>
                        <button type="button" class="sidebar-link" data-tab="report_card" title="کارنامه تحصیلی">
                            <span class="nav-icon">🏆</span><span class="nav-text"><?= $role === Auth::ROLE_STUDENT ? 'کارنامه تحصیلی من' : 'کارنامه دانش‌پژوهان' ?></span>
                        </button>
                        <button type="button" class="sidebar-link" data-tab="certificates" title="مدارک و گواهینامه‌ها">
                            <span class="nav-icon">📜</span><span class="nav-text"><?= $role === Auth::ROLE_STUDENT ? 'مدارک و گواهینامه‌های من' : 'ساخت و اعطای مدرک' ?></span>
                        </button>
                    <?php endif; ?>
                    <?php if ($showQuestionBank): ?>
                        <button type="button" class="sidebar-link" data-tab="question_bank" title="بانک سوالات">
                            <span class="nav-icon">🗂️</span><span class="nav-text">بانک سوالات</span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sidebar-group">
                <button type="button" class="sidebar-group-toggle">
                    <span class="sidebar-group-left"><span>📈</span><span class="group-title">ارزیابی و نظارت</span></span>
                    <span class="group-caret">▾</span>
                </button>
                <div class="sidebar-submenu">
                    <?php if ($isAdminLike || $role === Auth::ROLE_VICE_DEAN): ?>
                        <button type="button" class="sidebar-link" data-tab="evaluations" title="ارزیابی جامع ترم">
                            <span class="nav-icon">📊</span><span class="nav-text">ارزیابی جامع ترم</span>
                        </button>
                    <?php endif; ?>
                    <button type="button" class="sidebar-link" data-tab="surveys" title="نظرسنجی‌ها">
                        <span class="nav-icon">📝</span><span class="nav-text">نظرسنجی‌ها</span>
                    </button>
                </div>
            </div>

            <div class="sidebar-group">
                <button type="button" class="sidebar-group-toggle">
                    <span class="sidebar-group-left"><span>💰</span><span class="group-title">امور مالی</span></span>
                    <span class="group-caret">▾</span>
                </button>
                <div class="sidebar-submenu">
                    <?php if ($isAdminLike): ?>
                        <button type="button" class="sidebar-link" data-tab="teacher_finance" title="حق‌الزحمه و کاردکس اساتید">
                            <span class="nav-icon">🧾</span><span class="nav-text">حق‌الزحمه و کاردکس اساتید</span>
                        </button>
                    <?php endif; ?>
                    <?php if ($role === Auth::ROLE_INSTRUCTOR): ?>
                        <button type="button" class="sidebar-link" data-tab="teacher_kardex" title="کاردکس مالی من">
                            <span class="nav-icon">🧾</span><span class="nav-text">کاردکس مالی من</span>
                        </button>
                    <?php endif; ?>
                    <?php if ($isAdminLike || in_array($role, [Auth::ROLE_VICE_DEAN, Auth::ROLE_STUDENT], true)): ?>
                        <button type="button" class="sidebar-link" data-tab="student_finance" title="شهریه و فیش‌ها">
                            <span class="nav-icon">💳</span><span class="nav-text">شهریه، تخفیف و فیش‌ها</span>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($isAdminLike || $role === Auth::ROLE_VICE_DEAN): ?>
            <div class="sidebar-group">
                <button type="button" class="sidebar-group-toggle">
                    <span class="sidebar-group-left"><span>👥</span><span class="group-title">کاربران و ارتباطات</span></span>
                    <span class="group-caret">▾</span>
                </button>
                <div class="sidebar-submenu">
                    <button type="button" class="sidebar-link" data-tab="users" title="کاربران و ورود اکسل">
                        <span class="nav-icon">📥</span><span class="nav-text">کاربران و ورود اکسل</span>
                    </button>
                    <button type="button" class="sidebar-link" data-tab="broadcast" title="اطلاعیه گروهی">
                        <span class="nav-icon">📢</span><span class="nav-text">اطلاعیه گروهی</span>
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </nav>

        <div class="sidebar-support-box" style="cursor:pointer" data-tab-jump="tickets">
            <strong style="color:var(--primary);display:block;margin-bottom:3px">پشتیبانی آموزشی و تیکت‌ها</strong>
            <span>ارسال پیام مستقیم به معاونت و پشتیبانی</span>
        </div>
    </aside>

    <main class="panel-main">
        <div class="panel-page-bar">
            <h2 id="panel-page-title" style="margin:0;font-size:1.25rem;font-weight:900;color:var(--primary)">پیشخوان آموزشی</h2>
        </div>

        <div id="panel-content">
            <div class="card" style="text-align:center;color:var(--slate-600)">در حال بارگذاری پنل آموزشی...</div>
        </div>
    </main>
</div>

<div class="newsletter-ribbon"></div>
<section class="footer-columns-band">
    <div class="container footer-cols-grid">
        <div>
            <h4 class="footer-col-title"><?= Security::e($siteTitle) ?></h4>
            <p style="margin:0;line-height:1.8"><?= Security::e($siteDescription) ?></p>
        </div>
        <div>
            <h4 class="footer-col-title">دسترسی سریع پنل</h4>
            <ul class="footer-col-links">
                <li><button type="button" class="footer-tab-jump" data-tab="overview" style="background:none;border:none;padding:0;color:inherit;cursor:pointer">پیشخوان آموزشی</button></li>
                <li><button type="button" class="footer-tab-jump" data-tab="profile" style="background:none;border:none;padding:0;color:inherit;cursor:pointer">حساب کاربری</button></li>
                <li><a href="logout.php">خروج از سامانه</a></li>
            </ul>
        </div>
        <div>
            <h4 class="footer-col-title">نظام آموزشی</h4>
            <ul class="footer-col-links">
                <li><span>دوره‌های چندترمی و سرفصل‌ها</span></li>
                <li><span>دروس آنلاین زنده و آفلاین صوتی</span></li>
                <li><span>آزمون‌های ارزیابی مرحله‌ای</span></li>
            </ul>
        </div>
        <div>
            <h4 class="footer-col-title">پشتیبانی</h4>
            <ul class="footer-col-links">
                <li><span>واحد فنی و آموزش مجازی</span></li>
                <li><span>پاسخگویی در پیام‌رسان و تیکت</span></li>
            </ul>
        </div>
    </div>
</section>

<?php require __DIR__ . '/app/Views/footer.php'; ?>

<div id="global-modal" class="modal-backdrop">
    <div class="modal-dialog" style="max-width:880px">
        <div class="modal-header">
            <span id="global-modal-title">عنوان</span>
            <button type="button" class="modal-close">&times;</button>
        </div>
        <div id="global-modal-body" class="modal-body"></div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" crossorigin="anonymous"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/panel.js"></script>
</body>
</html>
