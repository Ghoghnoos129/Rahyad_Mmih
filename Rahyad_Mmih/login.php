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

$siteTitle = $config['app']['name'] ?? 'سامانه آموزشی';
$siteLogo = '';
$loginBg = '';
$defaultTheme = 'navy_gold';

try {
    if (Auth::check()) {
        header('Location: panel.php');
        exit;
    }
    $allSettings = SettingsService::getAll();
    $siteTitle = ($allSettings['site_title'] ?? '') ?: $siteTitle;
    $siteLogo = (string)($allSettings['site_logo'] ?? '');
    $loginBg = (string)($allSettings['login_bg'] ?? '');
    $defaultTheme = ($allSettings['default_theme'] ?? '') ?: 'navy_gold';
} catch (\Throwable $e) {
    // حفظ عملکرد صفحه
}
$csrf = Security::getCsrfToken();
$bodyClass = $loginBg !== '' ? 'has-custom-bg login-has-bg ui-modern' : '';
$bodyStyle = $loginBg !== '' ? "background-image:url('" . Security::e($loginBg) . "')" : '';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Security::e($csrf) ?>">
    <title>ورود و ثبت‌نام | <?= Security::e($siteTitle) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style><?= Theme::renderCssVars($defaultTheme) ?></style>
</head>
<body class="<?= $bodyClass ?>" style="<?= $bodyStyle ?>">
<header class="site-header">
    <div class="container nav-bar">
        <a href="index.php" class="brand-logo">
            <span class="brand-icon">
                <?php if ($siteLogo !== ''): ?>
                    <img src="<?= Security::e($siteLogo) ?>" alt="<?= Security::e($siteTitle) ?>">
                <?php else: ?>
                    <img src="assets/img/kit/shamsah-logo.png" alt="<?= Security::e($siteTitle) ?>" style="padding:4px;object-fit:contain">
                <?php endif; ?>
            </span>
            <span><?= Security::e($siteTitle) ?></span>
        </a>
        <div class="nav-actions">
            <a href="index.php" class="btn btn-outline btn-sm">بازگشت به وب‌سایت</a>
        </div>
    </div>
</header>

<main class="auth-wrapper">
    <div class="auth-card">
        <div style="text-align:center;margin-bottom:20px">
            <h2 style="margin:0 0 6px;font-weight:900;color:var(--primary)">ورود به سامانه آموزشی</h2>
            <div style="color:var(--slate-600);font-size:0.86rem">دسترسی به دوره‌ها، گروه‌ها، دروس آنلاین/آفلاین و آزمون‌ها</div>
        </div>

        <div class="tabs">
            <button type="button" class="tab-btn active" data-auth-tab="login">ورود اعضا</button>
            <button type="button" class="tab-btn" data-auth-tab="register">ثبت‌نام دانش‌پژوه</button>
        </div>

        <form id="login-form">
            <div class="form-group">
                <label for="login-username">نام کاربری (فقط انگلیسی و عدد)</label>
                <input type="text" id="login-username" name="username" class="input js-username-input" dir="ltr" lang="en" required autocomplete="username" pattern="[a-zA-Z0-9_.\-]{4,32}" placeholder="username">
                <small class="username-hint" style="display:none;color:var(--danger);font-size:0.78rem;margin-top:4px">فقط حروف انگلیسی و اعداد مجاز است (ارقام فارسی خودکار به انگلیسی تبدیل می‌شوند).</small>
            </div>
            <div class="form-group">
                <label for="login-password">رمز عبور</label>
                <div class="password-wrap">
                    <input type="password" id="login-password" name="password" class="input" required autocomplete="current-password" placeholder="رمز عبور خود را وارد کنید">
                    <button type="button" class="password-toggle" data-target="#login-password" aria-label="مشاهده رمز عبور" title="مشاهده رمز عبور">&#128065;</button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%">ورود امن به پنل</button>
            <div style="text-align:center;margin-top:12px">
                <button type="button" id="open-forgot-pw" style="background:none;border:none;color:var(--primary);font-size:0.84rem;font-weight:700;cursor:pointer;text-decoration:underline">رمز عبور خود را فراموش کرده‌ام</button>
            </div>
        </form>

        <form id="register-form" style="display:none">
            <div class="form-group">
                <label for="reg-fullname">نام و نام خانوادگی</label>
                <input type="text" id="reg-fullname" name="full_name" class="input" required placeholder="نام کامل خود را بنویسید">
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="reg-username">نام کاربری (انگلیسی / عدد)</label>
                    <input type="text" id="reg-username" name="username" class="input js-username-input" dir="ltr" lang="en" required pattern="[a-zA-Z0-9_.\-]{4,32}" placeholder="username">
                    <small class="username-hint" style="display:none;color:var(--danger);font-size:0.78rem;margin-top:4px">فقط حروف انگلیسی و اعداد مجاز است.</small>
                </div>
                <div class="form-group">
                    <label for="reg-gender">جنسیت * <small style="color:var(--slate-400)">(غیرقابل تغییر)</small></label>
                    <select id="reg-gender" name="gender" class="select" required>
                        <option value="">انتخاب کنید...</option>
                        <option value="male">مرد</option>
                        <option value="female">زن</option>
                    </select>
                </div>
            </div>
            <div style="font-size:0.78rem;color:var(--slate-600);margin:-8px 0 12px">توجه: جنسیت پس از ثبت‌نام قابل تغییر نخواهد بود.</div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="reg-phone">شماره تلفن همراه *</label>
                    <input type="tel" id="reg-phone" name="phone" class="input" dir="ltr" required inputmode="tel" pattern="09[0-9]{9}" maxlength="14" placeholder="09123456789" title="شماره تلفن همراه ۱۱ رقمی با پیش‌شماره 09">
                </div>
                <div class="form-group">
                    <label for="reg-email">ایمیل (اختیاری)</label>
                    <input type="email" id="reg-email" name="email" class="input" dir="ltr" placeholder="name@example.com">
                </div>
            </div>
            <div class="form-group">
                <label for="reg-password">رمز عبور</label>
                <div class="password-wrap">
                    <input type="password" id="reg-password" name="password" class="input" required minlength="6" placeholder="حداقل ۶ کاراکتر">
                    <button type="button" class="password-toggle" data-target="#reg-password" aria-label="مشاهده رمز عبور" title="مشاهده رمز عبور">&#128065;</button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%">ایجاد حساب دانش‌پژوه</button>
        </form>
    </div>
</main>

<div id="global-modal" class="modal-backdrop">
    <div class="modal-dialog" style="max-width:460px">
        <div class="modal-header">
            <span id="global-modal-title">بازیابی رمز عبور</span>
            <button type="button" class="modal-close">&times;</button>
        </div>
        <div id="global-modal-body" class="modal-body"></div>
    </div>
</div>

<?php require __DIR__ . '/app/Views/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
<script src="assets/js/app.js"></script>
<script>
$(function () {
    $('[data-auth-tab]').on('click', function () {
        const tab = $(this).data('auth-tab');
        $('[data-auth-tab]').removeClass('active');
        $(this).addClass('active');
        if (tab === 'login') {
            $('#register-form').hide();
            $('#login-form').show();
        } else {
            $('#login-form').hide();
            $('#register-form').show();
        }
    });

    $('#login-form').on('submit', function (e) {
        e.preventDefault();
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true);
        LMS.apiPost('auth_login', {
            username: $('#login-username').val(),
            password: $('#login-password').val()
        }).done(function (res) {
            if (res.ok) {
                LMS.toast('خوش آمدید! در حال انتقال به پنل آموزشی...', 'success');
                setTimeout(() => { window.location.href = res.data.redirect || 'panel.php'; }, 400);
            }
        }).always(() => $btn.prop('disabled', false));
    });

    $('#reg-phone').on('input', function () {
        const fa = '۰۱۲۳۴۵۶۷۸۹', ar = '٠١٢٣٤٥٦٧٨٩';
        let v = $(this).val() || '';
        for (let i = 0; i < 10; i++) {
            v = v.replaceAll(fa[i], String(i)).replaceAll(ar[i], String(i));
        }
        v = v.replace(/[^\d+]/g, '');
        if (v !== $(this).val()) $(this).val(v);
    });

    $('#register-form').on('submit', function (e) {
        e.preventDefault();
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true);
        LMS.apiPost('auth_register', {
            full_name: $('#reg-fullname').val(),
            username: $('#reg-username').val(),
            gender: $('#reg-gender').val(),
            phone: $('#reg-phone').val(),
            email: $('#reg-email').val(),
            password: $('#reg-password').val()
        }).done(function (res) {
            if (res.ok) {
                LMS.toast('ثبت‌نام انجام شد!', 'success');
                setTimeout(() => { window.location.href = res.data.redirect || 'panel.php'; }, 400);
            }
        }).always(() => $btn.prop('disabled', false));
    });

    $('#open-forgot-pw').on('click', function () {
        LMS.openModal('درخواست بازیابی رمز عبور', `
            <p style="font-size:0.86rem;color:var(--slate-600);margin-top:0">نام کاربری (انگلیسی) و شماره تماس خود را وارد کنید تا درخواست برای مدیریت ارسال شود.</p>
            <form id="forgot-pw-form">
                <div class="form-group">
                    <label>نام کاربری</label>
                    <input type="text" name="identifier" class="input js-username-input" dir="ltr" lang="en" required pattern="[a-zA-Z0-9_.\-]{4,32}" placeholder="username">
                </div>
                <div class="form-group">
                    <label>شماره همراه جهت هماهنگی</label>
                    <input type="text" name="phone" class="input" dir="ltr" placeholder="0912...">
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%">ثبت درخواست بازیابی</button>
            </form>
        `);
    });

    $(document).on('submit', '#forgot-pw-form', function (e) {
        e.preventDefault();
        const fd = Object.fromEntries(new FormData(this));
        LMS.apiPost('auth_forgot_password', fd).done(function (res) {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                LMS.closeModal();
            }
        });
    });
});
</script>
</body>
</html>
