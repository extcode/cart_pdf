<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Configuration;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * Typed access to an array of settings, e.g. the TypoScript settings of a
 * document type. A value of the wrong type is treated like a missing one.
 */
final class SettingsArray
{
    /**
     * @param array<mixed> $settings
     * @return array<mixed>
     */
    public static function getArray(array $settings, string ...$path): array
    {
        $value = $settings;
        foreach ($path as $key) {
            if (!is_array($value)) {
                return [];
            }
            $value = $value[$key] ?? null;
        }

        return is_array($value) ? $value : [];
    }

    /**
     * The arrays below the path, e.g. the HTML parts of the header. TypoScript
     * keys like "10" become integer keys of a PHP array, the generator keeps
     * them as strings.
     *
     * @param array<mixed> $settings
     * @return \Generator<string, array<mixed>>
     */
    public static function getArrays(array $settings, string ...$path): \Generator
    {
        foreach (self::getArray($settings, ...$path) as $key => $value) {
            if (is_array($value)) {
                yield (string)$key => $value;
            }
        }
    }

    /**
     * @param array<mixed> $settings
     */
    public static function getFloat(array $settings, string $key, float $default = 0.0): float
    {
        $value = $settings[$key] ?? null;

        return self::startsWithNumber($value) ? (float)$value : $default;
    }

    /**
     * @param array<mixed> $settings
     */
    public static function getInt(array $settings, string $key, int $default = 0): int
    {
        $value = $settings[$key] ?? null;

        return self::startsWithNumber($value) ? (int)$value : $default;
    }

    /**
     * @param array<mixed> $settings
     */
    public static function getString(array $settings, string $key, string $default = ''): string
    {
        $value = $settings[$key] ?? null;

        return is_string($value) || is_int($value) || is_float($value) ? (string)$value : $default;
    }

    /**
     * Numbers may have a unit, e.g. a margin of "30mm", which is ignored like
     * by a cast to float.
     *
     * @phpstan-assert-if-true int|float|string $value
     */
    private static function startsWithNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value)
            || (is_string($value) && preg_match('/^\s*[+-]?(\d|\.\d)/', $value) === 1);
    }
}
