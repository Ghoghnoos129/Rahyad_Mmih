<?php
declare(strict_types=1);

use App\Core\Env;
use App\Core\Response;
use App\Core\Security;
use App\Core\Url;
use App\Core\Validator;

$config = require __DIR__ . '/app/Bootstrap.php';

$titleMax = (int)($config['limits']['site_title_max'] ?? 45);
$subtitleMax = (int)($config['limits']['site_subtitle_max'] ?? 70);
$descMax = (int)($config['limits']['site_description_max'] ?? 160);
$versionFa = Security::e($config['app']['version_fa'] ?? '۰.۸.۰.۰');

if (APP_INSTALLED) {
    if (($_GET['action'] ?? '') === 'install') {
        Response::error('سامانه قبلاً نصب شده است. برای امنیت بیشتر، نصب مجدد غیرفعال است.', 403);
    }
    ?>
    <!DOCTYPE html>
    <html lang="fa" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>سامانه نصب شده است</title>
        <link rel="stylesheet" href="assets/css/style.css">
    </head>
    <body>
    <main class="auth-wrapper">
        <div class="auth-card" style="text-align:center">
            <h2 style="margin-top:0">سامانه قبلاً نصب شده است</h2>
            <p style="color:var(--slate-600)">پیکربندی محیطی یا فایل قفل نصب فعال است و پایگاه داده آماده بهره‌برداری است.</p>
            <div style="display:flex;gap:10px;justify-content:center;margin-top:20px">
                <a href="index.php" class="btn btn-outline">صفحه اصلی سایت</a>
                <a href="login.php" class="btn btn-primary">ورود به پنل مدیریت</a>
            </div>
        </div>
    </main>
    <?php require __DIR__ . '/app/Views/footer.php'; ?>
    </body>
    </html>
    <?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'install') {
    if (!Security::verifyCsrf()) {
        Response::error('توکن امنیتی (CSRF) نامعتبر است. صفحه را بازنشانی کنید.', 403);
    }

    $raw = file_get_contents('php://input');
    $input = json_decode($raw ?: '[]', true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $missing = Validator::required($input, [
        'site_title' => 'نام سایت',
        'site_domain' => 'آدرس دامنه سایت',
        'db_host' => 'میزبان پایگاه داده',
        'db_name' => 'نام پایگاه داده',
        'db_user' => 'نام کاربری پایگاه داده',
        'admin_full_name' => 'نام مدیر کل',
        'admin_username' => 'نام کاربری مدیر کل',
        'admin_gender' => 'جنسیت مدیر کل',
        'admin_password' => 'رمز عبور مدیر کل',
    ]);
    if (!empty($missing)) {
        Response::error(reset($missing), 422, $missing);
    }

    $siteTitle = trim((string)$input['site_title']);
    $siteSubtitle = trim((string)($input['site_subtitle'] ?? ''));
    $siteDescription = trim((string)($input['site_description'] ?? $siteSubtitle));
    $siteDomain = Url::normalizeDomain((string)$input['site_domain']);

    if (mb_strlen($siteTitle, 'UTF-8') > $titleMax) {
        Response::error("نام سایت حداکثر می‌تواند {$titleMax} کاراکتر باشد تا در یک خط نمایش داده شود.", 422);
    }
    if (mb_strlen($siteSubtitle, 'UTF-8') > $subtitleMax) {
        Response::error("شعار سامانه حداکثر می‌تواند {$subtitleMax} کاراکتر باشد.", 422);
    }
    if (mb_strlen($siteDescription, 'UTF-8') > $descMax) {
        Response::error("توضیحات سایت حداکثر می‌تواند {$descMax} کاراکتر باشد.", 422);
    }
    if ($siteDomain === '') {
        Response::error('آدرس دامنه سایت معتبر نیست (مثال: example.ir).', 422);
    }

    $dbHost = trim((string)$input['db_host']);
    $dbPort = max(1, (int)($input['db_port'] ?? 3306));
    $dbName = trim((string)$input['db_name']);
    $dbUser = trim((string)$input['db_user']);
    $dbPass = (string)($input['db_password'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_]{2,64}$/', $dbName)) {
        Response::error('نام پایگاه داده فقط می‌تواند شامل حروف انگلیسی، عدد و _ باشد.', 422);
    }

    $adminFullName = Validator::cleanString($input['admin_full_name'], 140);
    $rawAdminUsername = (string)$input['admin_username'];
    if (Validator::containsNonLatinUsernameChars($rawAdminUsername)) {
        Response::error('نام کاربری مدیر فقط باید شامل حروف انگلیسی و اعداد باشد (حروف فارسی مجاز نیست).', 422);
    }
    $adminUsername = Validator::normalizeUsername($rawAdminUsername);
    $adminGender = trim((string)($input['admin_gender'] ?? ''));
    $adminEmail = Validator::cleanString($input['admin_email'] ?? '', 160) ?: null;
    $adminPhone = Validator::cleanString($input['admin_phone'] ?? '', 24) ?: null;
    $adminPassword = (string)$input['admin_password'];

    if (!Validator::isValidUsername($adminUsername)) {
        Response::error('نام کاربری مدیر باید ۴ تا ۳۲ کاراکتر (فقط حروف انگلیسی و اعداد) باشد.', 422);
    }
    if (!in_array($adminGender, ['male', 'female'], true)) {
        Response::error('لطفاً جنسیت مدیر کل را انتخاب کنید (پس از ثبت قابل تغییر نیست).', 422);
    }
    if (mb_strlen($adminPassword) < 6) {
        Response::error('رمز عبور مدیر کل باید حداقل ۶ کاراکتر باشد.', 422);
    }
    if ($adminEmail !== null && !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        Response::error('فرمت ایمیل مدیر کل معتبر نیست.', 422);
    }

    $schemaFile = __DIR__ . '/database/schema.sql';
    if (!is_file($schemaFile)) {
        Response::error('فایل ساختار پایگاه داده (database/schema.sql) یافت نشد.', 500);
    }

    try {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbHost, $dbPort);
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$dbName}`");

        \App\Services\SchemaMigrator::migrate($pdo, $schemaFile);

        $setStmt = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $initialSettings = [
            'site_title' => $siteTitle,
            'site_subtitle' => $siteSubtitle,
            'site_description' => $siteDescription,
            'site_keywords' => 'آموزش مجازی, دوره آموزشی, مقاله علمی',
            'site_domain' => $siteDomain,
            'site_logo' => '',
            'login_bg' => '',
            'site_bg' => '',
            'default_theme' => 'navy_gold',
            'alocom_base_url' => Env::getString('ALOCOM_BASE_URL', 'https://panel.alocom.co/api/v2/'),
            'alocom_api_key' => Env::getString('ALOCOM_API_KEY', ''),
            'alocom_access_token' => Env::getString('ALOCOM_ACCESS_TOKEN', ''),
            'default_pass_score' => '60',
            'question_bank_visible_instructors' => '1',
            'question_bank_visible_students' => '1',
            'teacher_rate_per_session' => '0',
            'teacher_bonus_per_session' => '0',
            'max_file_kb' => '5120',
            'max_audio_mb' => '100',
            'quota_mb' => '2048',
            'lock_students' => '0',
            'lock_instructors' => '0',
            'lock_msg' => 'دسترسی ورود برای این نقش موقتاً توسط مدیریت محدود شده است.',
            'sms_gateway_url' => '',
            'sms_username' => '',
            'sms_password' => '',
            'sms_sender' => '',
            'footer_show_newsletter' => '1',
            'footer_enamad_html' => '',
        ];
        foreach ($initialSettings as $k => $v) {
            $setStmt->execute([$k, $v]);
        }

        // ایجاد حساب مدیر کل اصلی (تنها این حساب is_primary_admin = 1 دارد)
        $hash = password_hash($adminPassword, PASSWORD_BCRYPT);
        $chkAdmin = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1');
        $chkAdmin->execute([$adminUsername]);
        if ($chkAdmin->fetchColumn()) {
            $updAdmin = $pdo->prepare(
                'UPDATE users SET username = ?, email = ?, phone = ?, password_hash = ?, full_name = ?, gender = COALESCE(gender, ?), role = "admin", is_primary_admin = 1, is_active = 1 WHERE LOWER(username) = LOWER(?)'
            );
            $updAdmin->execute([$adminUsername, $adminEmail, $adminPhone, $hash, $adminFullName, $adminGender, $adminUsername]);
        } else {
            $insAdmin = $pdo->prepare(
                'INSERT INTO users (username, email, phone, password_hash, full_name, gender, role, is_primary_admin, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, "admin", 1, 1)'
            );
            $insAdmin->execute([$adminUsername, $adminEmail, $adminPhone, $hash, $adminFullName, $adminGender]);
        }

        // ذخیره پیکربندی در متغیرهای محیطی (.env) بدون دستکاری config/config.php
        // تا در دیپلوی‌های بعدی از طریق GitHub اطلاعات اتصال و نصب حفظ شوند.
        $envPairs = [
            'APP_INSTALLED' => 'true',
            'APP_SITE_NAME' => $siteTitle,
            'APP_DOMAIN' => $siteDomain,
            'DB_HOST' => $dbHost,
            'DB_PORT' => (string)$dbPort,
            'DB_DATABASE' => $dbName,
            'DB_USERNAME' => $dbUser,
            'DB_PASSWORD' => $dbPass,
        ];
        $envWritten = Env::writeEnvFile(__DIR__, $envPairs);

        $lockPath = __DIR__ . '/config/installed.lock';
        @file_put_contents($lockPath, 'installed_at=' . date('c') . "\n", LOCK_EX);

        $msg = $envWritten
            ? 'نصب سامانه با موفقیت انجام شد و تنظیمات در فایل محیطی (.env) ذخیره گردید.'
            : 'پایگاه داده ساخته و نصب انجام شد. فایل .env قابل نوشتن نبود؛ لطفاً متغیرهای محیطی DB_* و APP_INSTALLED=true را در سرور یا GitHub Secrets تنظیم کنید.';

        Response::success($msg, [
            'login_url' => 'login.php',
            'home_url' => 'index.php',
            'env_written' => $envWritten,
        ]);
    } catch (\Throwable $e) {
        Response::error('خطا در فرآیند نصب: ' . $e->getMessage(), 400);
    }
}

$csrf = Security::getCsrfToken();
$prefillSiteName = Env::getString('APP_SITE_NAME', '');
$prefillDomain = Env::getString('APP_DOMAIN', Url::normalizeDomain((string)($_SERVER['HTTP_HOST'] ?? '')));
$prefillDbHost = Env::getString('DB_HOST', '127.0.0.1');
$prefillDbPort = Env::getString('DB_PORT', '3306');
$prefillDbName = Env::getString('DB_DATABASE', 'virtual_school_db');
$prefillDbUser = Env::getString('DB_USERNAME', 'root');

$checks = [
    ['label' => 'نسخه PHP 8.0 یا بالاتر (' . PHP_VERSION . ')', 'ok' => version_compare(PHP_VERSION, '8.0.0', '>=')],
    ['label' => 'افزونه PDO MySQL / MariaDB', 'ok' => extension_loaded('pdo_mysql')],
    ['label' => 'افزونه OpenSSL (رمزگذاری پشتیبان PassOn)', 'ok' => extension_loaded('openssl')],
    ['label' => 'افزونه Fileinfo (بررسی امنیت فایل‌ها)', 'ok' => extension_loaded('fileinfo')],
    ['label' => 'افزونه cURL (اتصال کلاس آنلاین)', 'ok' => extension_loaded('curl')],
    ['label' => 'دسترسی نوشتن ریشه جهت ساخت .env', 'ok' => is_writable(__DIR__) || (is_file(__DIR__ . '/.env') && is_writable(__DIR__ . '/.env'))],
    ['label' => 'دسترسی نوشتن به پوشه uploads و storage', 'ok' => is_writable(__DIR__ . '/uploads') && is_writable(__DIR__ . '/storage')],
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= Security::e($csrf) ?>">
    <title>نصب سامانه آموزشی | نسخه <?= $versionFa ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<header class="site-header">
    <div class="container nav-bar">
        <div class="brand-logo">
            <span class="brand-icon">
                <img src="assets/img/kit/shamsah-logo.png" alt="" style="padding:4px;object-fit:contain">
            </span>
            <span>نصب و راه‌اندازی سامانه آموزشی</span>
        </div>
        <span class="pill pill-primary">نسخه <?= $versionFa ?></span>
    </div>
</header>

<main class="section" style="flex:1">
    <div class="container" style="max-width:860px">
        <div class="card">
            <h2 class="card-title">بررسی پیش‌نیازهای سرور</h2>
            <div class="grid-2">
                <?php foreach ($checks as $chk): ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;border:1px solid var(--border);border-radius:10px;background:#f8fafc">
                        <span style="font-size:0.88rem"><?= Security::e($chk['label']) ?></span>
                        <?= $chk['ok'] ? '<span class="pill pill-success">آماده</span>' : '<span class="pill pill-danger">نیاز به بررسی</span>' ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <form id="install-form" class="card">
            <h2 class="card-title">تنظیمات نصب سامانه (مبتنی بر متغیرهای محیطی .env)</h2>

            <div style="padding:12px 14px;border-radius:12px;background:var(--primary-soft);border:1px solid var(--border);font-size:0.85rem;color:var(--primary);margin-bottom:16px">
                اطلاعات اتصال پایگاه داده و وضعیت نصب در فایل <code>.env</code> (و نه داخل کد) نگهداری می‌شوند تا در دیپلوی‌های بعدی از طریق <strong>GitHub</strong> داده‌ها حفظ شوند و نیازی به نصب مجدد نباشد. لینک‌های داخلی نیز به صورت نسبی (لوکال) عمل می‌کنند.
            </div>

            <h4 style="margin:8px 0 12px;color:var(--primary)">۱. هویت، شعار و دامنه وب‌سایت</h4>
            <div class="grid-2">
                <div class="form-group">
                    <label for="site_title" style="display:flex;justify-content:space-between">
                        <span>نام سایت * (نمایش در یک خط)</span>
                        <span class="char-counter" data-for="site_title" data-max="<?= $titleMax ?>">۰ / <?= $titleMax ?></span>
                    </label>
                    <input type="text" id="site_title" name="site_title" class="input" maxlength="<?= $titleMax ?>" value="<?= Security::e($prefillSiteName) ?>" required placeholder="مثلاً: آکادمی مجازی سپهر">
                </div>
                <div class="form-group">
                    <label for="site_domain">آدرس دامنه سایت *</label>
                    <input type="text" id="site_domain" name="site_domain" class="input" dir="ltr" value="<?= Security::e($prefillDomain) ?>" required placeholder="example.ir">
                </div>
            </div>
            <div class="form-group">
                <label for="site_subtitle" style="display:flex;justify-content:space-between">
                    <span>شعار سامانه (نمایش در هدر و صفحه اصلی)</span>
                    <span class="char-counter" data-for="site_subtitle" data-max="<?= $subtitleMax ?>">۰ / <?= $subtitleMax ?></span>
                </label>
                <input type="text" id="site_subtitle" name="site_subtitle" class="input" maxlength="<?= $subtitleMax ?>" placeholder="مثلاً: آموزش عمیق و پژوهش نظام‌مند">
            </div>
            <div class="form-group">
                <label for="site_description" style="display:flex;justify-content:space-between">
                    <span>توضیحات سایت / سئو (Meta Description)</span>
                    <span class="char-counter" data-for="site_description" data-max="<?= $descMax ?>">۰ / <?= $descMax ?></span>
                </label>
                <input type="text" id="site_description" name="site_description" class="input" maxlength="<?= $descMax ?>" placeholder="توضیح کوتاه برای موتورهای جستجو...">
            </div>

            <hr style="border:none;border-top:1px solid var(--border);margin:18px 0">
            <h4 style="margin:8px 0 12px;color:var(--primary)">۲. اتصال پایگاه داده MariaDB / MySQL (ذخیره در .env)</h4>
            <div class="grid-2">
                <div class="form-group">
                    <label for="db_host">آدرس میزبان (DB_HOST) *</label>
                    <input type="text" id="db_host" name="db_host" class="input" dir="ltr" value="<?= Security::e($prefillDbHost) ?>" required>
                </div>
                <div class="form-group">
                    <label for="db_port">پورت (DB_PORT) *</label>
                    <input type="number" id="db_port" name="db_port" class="input" dir="ltr" value="<?= Security::e($prefillDbPort) ?>" required>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="db_name">نام پایگاه داده (DB_DATABASE) *</label>
                    <input type="text" id="db_name" name="db_name" class="input" dir="ltr" value="<?= Security::e($prefillDbName) ?>" required>
                </div>
                <div class="form-group">
                    <label for="db_user">نام کاربری پایگاه داده (DB_USERNAME) *</label>
                    <input type="text" id="db_user" name="db_user" class="input" dir="ltr" value="<?= Security::e($prefillDbUser) ?>" required>
                </div>
            </div>
            <div class="form-group">
                <label for="db_password">رمز عبور پایگاه داده (DB_PASSWORD)</label>
                <div class="password-wrap">
                    <input type="password" id="db_password" name="db_password" class="input" dir="ltr" placeholder="در صورت نداشتن رمز خالی بگذارید">
                    <button type="button" class="password-toggle" data-target="#db_password" aria-label="مشاهده رمز عبور">👁</button>
                </div>
            </div>

            <hr style="border:none;border-top:1px solid var(--border);margin:18px 0">
            <h4 style="margin:8px 0 12px;color:var(--primary)">۳. ایجاد حساب مدیر کل اصلی</h4>
            <div class="grid-3">
                <div class="form-group">
                    <label for="admin_full_name">نام و نام خانوادگی مدیر *</label>
                    <input type="text" id="admin_full_name" name="admin_full_name" class="input" required placeholder="نام مدیر سامانه">
                </div>
                <div class="form-group">
                    <label for="admin_username">نام کاربری (انگلیسی / عدد) *</label>
                    <input type="text" id="admin_username" name="admin_username" class="input js-username-input" dir="ltr" lang="en" required pattern="[a-zA-Z0-9_.\-]{4,32}" placeholder="مثلاً: admin">
                </div>
                <div class="form-group">
                    <label for="admin_gender">جنسیت * (غیرقابل تغییر)</label>
                    <select id="admin_gender" name="admin_gender" class="select" required>
                        <option value="">انتخاب کنید...</option>
                        <option value="male">مرد</option>
                        <option value="female">زن</option>
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="admin_email">ایمیل مدیر (اختیاری)</label>
                    <input type="email" id="admin_email" name="admin_email" class="input" dir="ltr" placeholder="admin@example.com">
                </div>
                <div class="form-group">
                    <label for="admin_phone">شماره همراه مدیر</label>
                    <input type="text" id="admin_phone" name="admin_phone" class="input" dir="ltr" placeholder="0912...">
                </div>
            </div>
            <div class="form-group">
                <label for="admin_password">رمز عبور مدیر کل (حداقل ۶ کاراکتر) *</label>
                <div class="password-wrap">
                    <input type="password" id="admin_password" name="admin_password" class="input" required minlength="6" placeholder="یک رمز عبور قوی وارد کنید">
                    <button type="button" class="password-toggle" data-target="#admin_password" aria-label="مشاهده رمز عبور">👁</button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%;margin-top:8px">ساخت پایگاه داده، ثبت متغیرهای محیطی و نصب سامانه</button>
        </form>

        <div id="install-success-box" class="card" style="display:none;text-align:center">
            <h2 style="color:var(--success);margin-top:0">نصب با موفقیت انجام شد!</h2>
            <p id="install-success-msg" style="color:var(--slate-600)">پایگاه داده ساخته شد و تنظیمات در متغیرهای محیطی ذخیره گردید.</p>
            <div style="display:flex;gap:12px;justify-content:center;margin-top:18px">
                <a href="index.php" class="btn btn-outline">مشاهده صفحه اصلی سایت</a>
                <a href="login.php" class="btn btn-primary">ورود با حساب مدیر کل</a>
            </div>
        </div>
    </div>
</main>

<?php require __DIR__ . '/app/Views/footer.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" crossorigin="anonymous"></script>
<script src="assets/js/app.js"></script>
<script>
$(function () {
    function updateCounters() {
        $('.char-counter').each(function () {
            const targetId = $(this).data('for');
            const max = Number($(this).data('max') || 0);
            const len = ($('#' + targetId).val() || '').length;
            $(this).text(LMS.toPersianDigits(len) + ' / ' + LMS.toPersianDigits(max));
        });
    }
    $(document).on('input', '#site_title, #site_subtitle, #site_description', updateCounters);
    updateCounters();

    $('#install-form').on('submit', function (e) {
        e.preventDefault();
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true).text('در حال ساخت پایگاه داده و نصب...');
        const payload = Object.fromEntries(new FormData(this).entries());
        $.ajax({
            url: 'install.php?action=install',
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            headers: { 'X-CSRF-Token': LMS.getCsrfToken() },
            data: JSON.stringify(payload),
            dataType: 'json'
        }).done(function (res) {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                $('#install-success-msg').text(res.message);
                $('#install-form').hide();
                $('#install-success-box').fadeIn();
            }
        }).fail(function (xhr) {
            const msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'خطا در نصب سامانه';
            LMS.toast(msg, 'error');
        }).always(function () {
            $btn.prop('disabled', false).text('ساخت پایگاه داده، ثبت متغیرهای محیطی و نصب سامانه');
        });
    });
});
</script>
</body>
</html>
