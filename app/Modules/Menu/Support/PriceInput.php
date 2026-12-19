<?php

namespace App\Modules\Menu\Support;

/**
 * Plain-decimal TRY price input (Phase 04).
 *
 * Accepts 0..9999999999.99 with a dot OR comma decimal separator and at
 * most 2 decimals, and normalizes to an exact "D+.DD" string for the
 * NUMERIC(12,2) column. Rejects thousands separators, currency text,
 * exponents, signs, NaN/infinity and overprecision. No float arithmetic is
 * used for validation or persistence (floats arriving from JSON are
 * expanded to a fixed decimal string first).
 */
final class PriceInput
{
    /**
     * Normalize any scalar input to an exact "D+.DD" string, or null.
     */
    public static function normalize(mixed $value): ?string
    {
        if (is_bool($value)) {
            return null;
        }

        if (is_int($value)) {
            if ($value < 0 || $value > 9999999999) {
                return null;
            }

            return $value.'.00';
        }

        if (is_float($value)) {
            if (! is_finite($value) || $value < 0 || $value > 9999999999.99) {
                return null;
            }

            // Expand binary floats to a fixed decimal string so precision is
            // decided lexically below, never by float comparison.
            $expanded = sprintf('%.10F', $value);
            $expanded = rtrim(rtrim($expanded, '0'), '.');

            if ($expanded === '' || $expanded === '-0') {
                $expanded = '0';
            }

            return self::normalizeDecimalString($expanded);
        }

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        // Thousands separators ("1.234,56" / "1,234.56") and any mixing of
        // separators are rejected: exactly one style may appear, once.
        if (str_contains($trimmed, '.') && str_contains($trimmed, ',')) {
            return null;
        }

        $canonical = str_replace(',', '.', $trimmed);

        return self::normalizeDecimalString($canonical);
    }

    /**
     * Canonicalize a dot-decimal numeric string to "D+.DD", or null.
     */
    private static function normalizeDecimalString(string $value): ?string
    {
        if (! preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $value)) {
            return null;
        }

        [$int, $frac] = array_pad(explode('.', $value, 2), 2, '');

        $int = ltrim($int, '0');

        if ($int === '') {
            $int = '0';
        }

        // Any 10-digit integer part is <= 9999999999 by construction; longer
        // inputs are already rejected by the regex above.
        $frac = str_pad((string) $frac, 2, '0');

        return $int.'.'.$frac;
    }

    /**
     * Ensure a stored decimal reads back with exactly 2 decimals.
     */
    public static function stored(mixed $value): string
    {
        $normalized = self::normalize((string) $value);

        return $normalized ?? (string) $value;
    }

    /**
     * Turkish display format for an exact "D+.DD" string: "1.234,50 ₺".
     * Pure string grouping — no float conversion.
     */
    public static function formatTr(string $normalized): string
    {
        $parts = explode('.', $normalized, 2);
        $int = $parts[0] !== '' ? $parts[0] : '0';
        $frac = isset($parts[1]) ? str_pad(substr($parts[1], 0, 2), 2, '0') : '00';

        $grouped = '';
        $len = strlen($int);

        for ($i = 0; $i < $len; $i++) {
            if ($i > 0 && ($len - $i) % 3 === 0) {
                $grouped .= '.';
            }

            $grouped .= $int[$i];
        }

        return $grouped.','.$frac.' ₺';
    }

    /**
     * Locale-aware DISPLAY formatting for an exact "D+.DD" string.
     *
     * tr: "1.250,50 ₺" (identical to formatTr); en: "1,250.50 ₺". TRY is
     * preserved, no conversion happens, and parsing/validation behavior is
     * untouched. Pure string ops — no float conversion.
     */
    public static function format(string $normalized, ?string $locale = null): string
    {
        $candidate = $locale ?? (string) app()->getLocale();
        $candidate = strtolower(trim($candidate));

        if ($candidate !== 'en' && $candidate !== 'tr') {
            $candidate = 'en';
        }

        if ($candidate !== 'en') {
            return self::formatTr($normalized);
        }

        $parts = explode('.', $normalized, 2);
        $int = $parts[0] !== '' ? $parts[0] : '0';
        $frac = isset($parts[1]) ? str_pad(substr($parts[1], 0, 2), 2, '0') : '00';

        $grouped = '';
        $len = strlen($int);

        for ($i = 0; $i < $len; $i++) {
            if ($i > 0 && ($len - $i) % 3 === 0) {
                $grouped .= ',';
            }

            $grouped .= $int[$i];
        }

        return $grouped.'.'.$frac.' ₺';
    }
}
