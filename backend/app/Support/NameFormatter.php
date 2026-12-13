<?php

namespace App\Support;

class NameFormatter
{
    /**
     * Format nama orang menjadi Title Case / Proper Case (contoh: "BUDI SANTOSO" -> "Budi Santoso").
     */
    public static function titleCase(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = preg_replace('/\s+/u', ' ', trim($value));
        if ($trimmed === null || $trimmed === '') {
            return '';
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');

        return preg_replace_callback('/(?:^|[\s\-.])(\p{L})/u', function ($matches) {
            return mb_strtoupper($matches[0], 'UTF-8');
        }, $lower);
    }
}
