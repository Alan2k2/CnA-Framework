<?php

declare(strict_types=1);

namespace CnA\Core\Support;

/**
 * Laravel-style zero-dependency String manipulation utility.
 */
class Str
{
    public static function slug(string $title, string $separator = '-'): string
    {
        $slug = strtolower(trim($title));
        $slug = (string) preg_replace('/[^a-z0-9]+/', $separator, $slug);
        return trim($slug, $separator);
    }

    public static function studly(string $value): string
    {
        $words = explode(' ', str_replace(['-', '_'], ' ', $value));
        return implode('', array_map('ucfirst', $words));
    }

    public static function camel(string $value): string
    {
        return lcfirst(static::studly($value));
    }

    public static function snake(string $value, string $delimiter = '_'): string
    {
        $replaced = (string) preg_replace('/(?<!^)[A-Z]/', $delimiter . '$0', $value);
        return strtolower(str_replace(['-', ' '], $delimiter, $replaced));
    }

    public static function kebab(string $value): string
    {
        return static::snake($value, '-');
    }

    public static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function random(int $length = 16): string
    {
        $alphabet = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }

    public static function limit(string $value, int $limit = 100, string $end = '...'): string
    {
        if (mb_strlen($value) <= $limit) {
            return $value;
        }
        return rtrim(mb_substr($value, 0, $limit)) . $end;
    }

    public static function mask(string $value, string $char = '*', int $index = 0, ?int $length = null): string
    {
        $strLen = mb_strlen($value);
        if ($index < 0) {
            $index = max(0, $strLen + $index);
        }
        $segmentLen = $length ?? ($strLen - $index);
        $prefix = mb_substr($value, 0, $index);
        $suffix = mb_substr($value, $index + $segmentLen);
        return $prefix . str_repeat($char, max(0, min($segmentLen, $strLen - $index))) . $suffix;
    }

    public static function contains(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && str_contains($haystack, (string) $needle)) {
                return true;
            }
        }
        return false;
    }

    public static function startsWith(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && str_starts_with($haystack, (string) $needle)) {
                return true;
            }
        }
        return false;
    }

    public static function endsWith(string $haystack, string|array $needles): bool
    {
        foreach ((array) $needles as $needle) {
            if ($needle !== '' && str_ends_with($haystack, (string) $needle)) {
                return true;
            }
        }
        return false;
    }
}
