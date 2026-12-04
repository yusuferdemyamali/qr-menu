<?php

namespace App\Modules\Menu\Support;

/**
 * Optional calorie input for product details.
 *
 * Accepts 0..999999.99 with a dot OR comma decimal separator and at most
 * 2 decimals, normalized to an exact "D+.DD" string for the
 * NUMERIC(8,2) column. Rejects signs, thousands separators, exponents and
 * overprecision. Blank (null/""/whitespace) means "unset" and normalizes
 * to null so it is never confused with a valid 0. No float arithmetic is
 * used for validation or persistence.
 */
final class CalorieInput
{
    public static function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return null;
        }

        if (is_int($value)) {
            if ($value < 0 || $value > 999999) {
                return null;
            }

            return $value.'.00';
        }

        if (is_float($value)) {
            if (! is_finite($value) || $value < 0 || $value > 999999.99) {
                return null;
            }

            $expanded = sprintf('%.10F', $value);
            $expanded = rtrim(rtrim($expanded, '0'), '.');

            if ($expanded === '' || $expanded === '-0') {
                $expanded = '0';
            }

            $result = self::normalizeDecimalString($expanded);

            // Guard the %.10F expansion: a nonzero float that collapses to
            // a different 2-decimal value (e.g. 1e-11 rounding down to "0")
            // is hidden overprecision and must be rejected, not stored.
            if ($result !== null && (float) $result !== $value) {
                return null;
            }

            return $result;
        }

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (str_contains($trimmed, '.') && str_contains($trimmed, ',')) {
            return null;
        }

        $canonical = str_replace(',', '.', $trimmed);

        return self::normalizeDecimalString($canonical);
    }

    private static function normalizeDecimalString(string $value): ?string
    {
        if (! preg_match('/\A\d{1,6}(\.\d{1,2})?\z/', $value)) {
            return null;
        }

        [$int, $frac] = array_pad(explode('.', $value, 2), 2, '');

        $int = ltrim($int, '0');

        if ($int === '') {
            $int = '0';
        }

        $frac = str_pad((string) $frac, 2, '0');

        return $int.'.'.$frac;
    }

    /**
     * Ensure a stored decimal reads back with exactly 2 decimals.
     */
    public static function stored(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = self::normalize(is_string($value) ? $value : (string) $value);

        if ($normalized !== null) {
            return $normalized;
        }

        return is_string($value) ? $value : (string) $value;
    }
}
