<?php

declare(strict_types=1);

final class MarketingService
{
    public static function sanitizeSource(mixed $value): ?string
    {
        $value = trim((string)$value);

        if ($value === '') {
            return null;
        }

        if (function_exists('transliterator_transliterate')) {
            $value = transliterator_transliterate(
                'Any-Latin; Latin-ASCII; Lower()',
                $value
            );
        } else {
            $value = strtolower(
                iconv(
                    'UTF-8',
                    'ASCII//TRANSLIT//IGNORE',
                    $value
                ) ?: $value
            );
        }

        $value = preg_replace(
            '/[^a-z0-9_-]+/',
            '-',
            strtolower($value)
        ) ?? '';

        $value = trim($value, '-_');

        return $value !== ''
            ? mb_substr($value, 0, 80)
            : null;
    }

    public static function withSource(
        string $url,
        mixed $source
    ): string {
        $source = self::sanitizeSource($source);

        if ($source === null) {
            return $url;
        }

        return $url
            . (str_contains($url, '?') ? '&' : '?')
            . 'origem='
            . rawurlencode($source);
    }
}
