<?php
use App\Core\Security;

/**
 * خروجی متاتگ‌های سئو، OpenGraph و داده‌های ساختاریافته JSON-LD
 * متغیرهای ورودی: $seo = ['title', 'description', 'keywords', 'canonical', 'type', 'image', 'schema']
 */
$seoTitle = $seo['title'] ?? ($config['app']['name'] ?? 'سامانه آموزشی');
$seoDesc = $seo['description'] ?? '';
$seoKeys = $seo['keywords'] ?? '';
$seoType = $seo['type'] ?? 'website';
$seoImage = $seo['image'] ?? '';
$seoCanonical = $seo['canonical'] ?? '';
$seoSchema = $seo['schema'] ?? null;
?>
<title><?= Security::e($seoTitle) ?></title>
<?php if ($seoDesc !== ''): ?>
<meta name="description" content="<?= Security::e($seoDesc) ?>">
<?php endif; ?>
<?php if ($seoKeys !== ''): ?>
<meta name="keywords" content="<?= Security::e($seoKeys) ?>">
<?php endif; ?>
<meta name="robots" content="index, follow">
<?php if ($seoCanonical !== ''): ?>
<link rel="canonical" href="<?= Security::e($seoCanonical) ?>">
<?php endif; ?>
<meta property="og:locale" content="fa_IR">
<meta property="og:type" content="<?= Security::e($seoType) ?>">
<meta property="og:title" content="<?= Security::e($seoTitle) ?>">
<?php if ($seoDesc !== ''): ?>
<meta property="og:description" content="<?= Security::e($seoDesc) ?>">
<?php endif; ?>
<?php if ($seoImage !== ''): ?>
<meta property="og:image" content="<?= Security::e($seoImage) ?>">
<?php endif; ?>
<meta name="twitter:card" content="<?= $seoImage !== '' ? 'summary_large_image' : 'summary' ?>">
<meta name="twitter:title" content="<?= Security::e($seoTitle) ?>">
<?php if ($seoDesc !== ''): ?>
<meta name="twitter:description" content="<?= Security::e($seoDesc) ?>">
<?php endif; ?>
<?php if (!empty($seoSchema)): ?>
<script type="application/ld+json"><?= json_encode($seoSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php endif; ?>
