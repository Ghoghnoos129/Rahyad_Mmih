<?php
declare(strict_types=1);

namespace App\Core;

/**
 * هویت بصری یکپارچه سامانه (سرمه‌ای کلاسیک و طلایی)
 */
class Theme
{
    public const PALETTES = [
        'navy_gold' => [
            'label' => 'سرمه‌ای و طلایی کلاسیک',
            'primary' => '#133b78',
            'dark' => '#0d2957',
            'light' => '#e6eef7',
            'soft' => '#f5f8fc',
            'accent' => '#c8963b',
            'accent_soft' => '#fbf5e6',
            'sidebar_bg' => '#ffffff',
            'sidebar_tint' => '#f5f8fc',
            'footer_bg' => '#f5f8fc',
            'navy' => '#133b78',
        ],
    ];

    public static function getPalette(?string $key = null): array
    {
        return self::PALETTES['navy_gold'];
    }

    public static function renderCssVars(?string $key = null): string
    {
        $p = self::getPalette($key);
        return sprintf(
            ':root{--primary:%s;--primary-dark:%s;--primary-light:%s;--primary-soft:%s;--accent:%s;--accent-soft:%s;--sidebar-bg:%s;--sidebar-tint:%s;--footer-bg:%s;--navy:%s;}',
            $p['primary'],
            $p['dark'],
            $p['light'],
            $p['soft'],
            $p['accent'],
            $p['accent_soft'],
            $p['sidebar_bg'],
            $p['sidebar_tint'],
            $p['footer_bg'],
            $p['navy']
        );
    }
}
