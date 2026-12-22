<?php
use App\Core\JalaliDate;
use App\Core\Security;
$jalaliYear = JalaliDate::currentYearFa();
$versionFa = Security::e($config['app']['version_fa'] ?? '۰.۸.۰.۰');
$systemName = Security::e($config['app']['system_name'] ?? 'رهیاد');
$customCopy = '';
if (isset($allSettings) && is_array($allSettings)) {
    $customCopy = trim((string)($allSettings['footer_copyright_text'] ?? ''));
}
?>
<footer class="site-footer">
    <div class="container footer-inner">
        <div class="footer-brand">
            <span class="footer-system-name">سامانه <?= $systemName ?></span>
            <span class="footer-sep">|</span>
            <span class="footer-credit">
                طراحی شده توسط
                <a href="http://eitaa.com/ghoghnoos_129" target="_blank" rel="noopener noreferrer" class="ghoghnoos-link">ققنوس ۱۲۹</a>
            </span>
            <span class="footer-sep">|</span>
            <span><?= $customCopy !== '' ? Security::e($customCopy) : ('حق استفاده و نشر محفوظ است. &copy; ' . $jalaliYear) ?></span>
        </div>
        <div class="footer-meta">
            <span class="version-pill">نسخه <?= $versionFa ?></span>
        </div>
    </div>
</footer>
