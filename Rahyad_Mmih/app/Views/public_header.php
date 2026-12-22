<?php
declare(strict_types=1);

use App\Core\Security;

$navActive = $navActive ?? 'home';
$siteSubtitle = trim((string)($siteSubtitle ?? ''));
$postsNavHref = $navActive === 'home' ? '#posts-section' : 'posts.php';
$coursesNavHref = $navActive === 'home' ? '#courses-section' : 'index.php#courses-section';
$teachersNavHref = $navActive === 'home' ? '#teachers-section' : 'index.php#teachers-section';
?>
<header class="site-header">
    <div class="container nav-bar">
        <div class="nav-right-cluster">
            <button type="button" class="mobile-public-toggle" id="mobile-public-menu-btn" aria-label="منوی سایت" aria-expanded="false">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <a href="index.php" class="brand-logo">
                <span class="brand-icon">
                    <?php if (!empty($siteLogo)): ?>
                        <img src="<?= Security::e($siteLogo) ?>" alt="<?= Security::e($siteTitle) ?>">
                    <?php else: ?>
                        <img src="assets/img/kit/shamsah-logo.png" alt="<?= Security::e($siteTitle) ?>" style="padding:4px;object-fit:contain">
                    <?php endif; ?>
                </span>
                <span>
                    <?= Security::e($siteTitle) ?>
                    <?php if ($siteSubtitle !== ''): ?>
                        <span class="brand-sub"><?= Security::e($siteSubtitle) ?></span>
                    <?php endif; ?>
                </span>
            </a>
        </div>

        <nav class="nav-links" aria-label="منوی اصلی">
            <a href="index.php" class="<?= $navActive === 'home' ? 'active' : '' ?>">صفحه اصلی</a>
            <a href="<?= $coursesNavHref ?>" class="<?= $navActive === 'courses' ? 'active' : '' ?>">دوره‌ها و دروس</a>
            <a href="<?= $teachersNavHref ?>" class="<?= $navActive === 'teachers' ? 'active' : '' ?>">اساتید</a>
            <a href="posts.php" class="<?= $navActive === 'posts' ? 'active' : '' ?>">پژوهش و مقالات</a>
        </nav>

        <div class="nav-actions">
            <a href="posts.php" class="icon-btn" title="جستجو در مقالات و دروس" aria-label="جستجو">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            </a>
            <a href="posts.php#archive-posts-list" class="icon-btn nav-hide-xs" title="اطلاعیه‌ها و مقالات" aria-label="اطلاعیه‌ها">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
            </a>
            <?php if (!empty($user)): ?>
                <a href="panel.php" class="btn btn-primary btn-sm">پنل آموزشی</a>
                <a href="logout.php" class="btn btn-outline btn-sm nav-hide-sm">خروج</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-primary btn-sm">ورود به سامانه</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="mobile-public-drawer" id="mobile-public-drawer" aria-hidden="true">
        <div class="container mobile-drawer-inner">
            <a href="index.php" class="<?= $navActive === 'home' ? 'active' : '' ?>">صفحه اصلی</a>
            <a href="<?= $coursesNavHref ?>" class="<?= $navActive === 'courses' ? 'active' : '' ?>">دوره‌ها و دروس</a>
            <a href="<?= $teachersNavHref ?>" class="<?= $navActive === 'teachers' ? 'active' : '' ?>">اساتید</a>
            <a href="posts.php" class="<?= $navActive === 'posts' ? 'active' : '' ?>">پژوهش و مقالات</a>
            <?php if (!empty($user)): ?>
                <a href="panel.php">ورود به پنل آموزشی</a>
                <a href="logout.php" style="color:var(--danger)">خروج از حساب</a>
            <?php else: ?>
                <a href="login.php">ورود به سامانه</a>
            <?php endif; ?>
        </div>
    </div>
</header>
