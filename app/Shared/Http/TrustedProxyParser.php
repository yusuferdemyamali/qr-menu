<?php

namespace App\Shared\Http;

/**
 * Parses the TRUSTED_PROXIES environment value into an explicit list of
 * trusted proxy IPs/CIDRs.
 *
 * Only real IPs and CIDR ranges are ever trusted. The wildcard '*',
 * zero-prefix CIDRs ('0.0.0.0/0', '::/0' — trust-all by another name),
 * empty entries and anything that is not a valid IP or CIDR is dropped,
 * so a misconfigured value fails closed to trusting none
 * (X-Forwarded-Host never becomes authoritative from an untrusted
 * source). Reads the real OS environment only — never Laravel config,
 * which is unavailable when the trusted-proxy middleware is registered
 * at boot.
 */
final class TrustedProxyParser
{
    /**
     * @return list<string>
     */
    public static function parse(mixed $raw): array
    {
        if ($raw === null || $raw === false) {
            return [];
        }

        if (! is_string($raw) && ! is_int($raw) && ! is_float($raw)) {
            return [];
        }

        $text = (string) $raw;
        $trusted = [];

        foreach (explode(',', $text) as $piece) {
            $candidate = trim(trim($piece), '"\'');

            if ($candidate === '' || $candidate === '*') {
                continue;
            }

            // A lone slash or a second wildcard hidden in a list entry is
            // never a valid proxy — skip without trusting anything.
            if (! self::isValidIpOrCidr($candidate)) {
                continue;
            }

            $trusted[] = $candidate;
        }

        return array_values(array_unique($trusted));
    }

    public static function isValidIpOrCidr(string $candidate): bool
    {
        if (str_contains($candidate, '/')) {
            $parts = explode('/', $candidate, 2);

            if (count($parts) !== 2) {
                return false;
            }

            [$ip, $mask] = $parts;

            if ($mask === '' || ! ctype_digit($mask)) {
                return false;
            }

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return false;
            }

            $maxBits = str_contains($ip, ':') ? 128 : 32;
            $bits = (int) $mask;

            // A zero-prefix CIDR (0.0.0.0/0, ::/0) matches every address:
            // a trust-all wildcard by another name, never honored.
            return $bits >= 1 && $bits <= $maxBits;
        }

        return filter_var($candidate, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Read TRUSTED_PROXIES from the real OS environment: $_SERVER first
     * (populated for every request regardless of variables_order), then
     * $_ENV, then getenv() for setups where both superglobals stay empty.
     *
     * @return list<string>
     */
    public static function fromServerEnvironment(): array
    {
        $raw = $_SERVER['TRUSTED_PROXIES'] ?? null;

        if ($raw === null || $raw === '') {
            $raw = $_ENV['TRUSTED_PROXIES'] ?? null;
        }

        if ($raw === null || $raw === '') {
            $fromGetenv = getenv('TRUSTED_PROXIES');

            if (is_string($fromGetenv) && $fromGetenv !== '') {
                $raw = $fromGetenv;
            }
        }

        return self::parse($raw);
    }
}
