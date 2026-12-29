<?php

declare(strict_types=1);

namespace App\Service;

final class TextQualityChecker
{
    private const int MIN_ALPHANUMERIC_COUNT = 30;
    private const float MIN_ALPHANUMERIC_RATIO = 0.5;
    private const float MAX_REPLACEMENT_RATIO = 0.05;

    public function isSufficient(string $text): bool
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            return false;
        }

        $length = preg_match_all('/\S/u', $text);

        if ($length === false || $length === 0) {
            return false;
        }

        $alphanumericCount = preg_match_all('/[\p{L}\p{N}]/u', $text);

        if ($alphanumericCount === false
            || $alphanumericCount < self::MIN_ALPHANUMERIC_COUNT) {
            return false;
        }

        $alphanumericRatio = $alphanumericCount / $length;

        if ($alphanumericRatio < self::MIN_ALPHANUMERIC_RATIO) {
            return false;
        }

        $replacementCount = substr_count($text, "\u{FFFD}");

        return ($replacementCount / $length) <= self::MAX_REPLACEMENT_RATIO;
    }
}