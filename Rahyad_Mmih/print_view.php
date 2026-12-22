<?php
declare(strict_types=1);

/**
 * نسخه چاپی / PDF بانک سوالات یک دوره
 */

use App\Core\Auth;
use App\Core\JalaliDate;
use App\Core\Security;
use App\Services\AcademicExtrasService;

$config = require __DIR__ . '/app/Bootstrap.php';
if (!APP_INSTALLED || !Auth::check()) {
    http_response_code(403);
    exit('دسترسی غیرمجاز.');
}

$courseId = !empty($_GET['course_id']) ? (int)$_GET['course_id'] : null;
$items = AcademicExtrasService::listQuestionBank($courseId);
$typeLabels = [
    'mcq_single' => 'تستی تک‌گزینه‌ای',
    'mcq_multi' => 'تستی چندگزینه‌ای',
    'true_false' => 'صحیح / غلط',
    'short_text' => 'پاسخ کوتاه',
    'descriptive' => 'تشریحی',
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>نسخه چاپی بانک سوالات</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { background: #fff; padding: 24px; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
<div class="container" style="max-width:900px">
    <div class="no-print" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
        <button type="button" class="btn btn-primary" onclick="window.print()">چاپ / ذخیره PDF</button>
        <a href="panel.php" class="btn btn-outline">بازگشت به پنل</a>
    </div>
    <h1 style="margin-top:0">بانک سوالات امتحانی</h1>
    <?php if (empty($items)): ?>
        <div class="card">سوالی برای نمایش وجود ندارد.</div>
    <?php else: ?>
        <?php foreach ($items as $idx => $it): ?>
            <div class="card" style="break-inside:avoid">
                <div style="font-size:0.84rem;color:var(--slate-600);margin-bottom:6px">
                    <?= JalaliDate::toPersianDigits($idx + 1) ?>.
                    <strong><?= Security::e($it['course_title']) ?></strong> |
                    نوع: <?= Security::e($typeLabels[$it['question_type']] ?? $it['question_type']) ?> |
                    نمره: <?= JalaliDate::toPersianDigits($it['points']) ?>
                    <?= !empty($it['is_bonus']) ? '<span class="pill pill-warning">سوال تشویقی</span>' : '' ?>
                </div>
                <div style="font-weight:700;margin-bottom:8px"><?= Security::e($it['question_text']) ?></div>
                <?php if (!empty($it['options'])): ?>
                    <ul style="margin:0;padding-right:22px">
                        <?php foreach ($it['options'] as $opt): ?>
                            <li><?= Security::e($opt['text'] ?? '') ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>
