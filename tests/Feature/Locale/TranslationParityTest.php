<?php

namespace Tests\Feature\Locale;

use Tests\TestCase;

/**
 * i18n Phase 01: en↔tr translation parity for ALL interface namespaces.
 *
 * Guards the full Phase 01 copy-extraction surface: every lang file listed
 * in config scope must exist in both locales, hold identical leaf-key sets,
 * use matching :placeholder names per key, and contain string leaves only.
 * Requiring each file also proves PHP syntax validity (a parse error fails
 * the test instead of silently shipping a 500 on that namespace).
 */
class TranslationParityTest extends TestCase
{
    /**
     * @return list<string>
     */
    public static function namespaces(): array
    {
        return [
            'auth',
            'passwords',
            'validation',
            'common',
            'errors',
            'notifications',
            'landing',
            'themes',
            'dashboard',
            'business',
            'menu',
            'pages',
            'qr',
            'admin',
            'ui',
            'subscription',
        ];
    }

    public function test_all_sixteen_namespaces_exist_in_both_locales(): void
    {
        foreach (self::namespaces() as $namespace) {
            $this->assertFileExists(
                lang_path('en/'.$namespace.'.php'),
                "Missing lang file: en/{$namespace}.php"
            );
            $this->assertFileExists(
                lang_path('tr/'.$namespace.'.php'),
                "Missing lang file: tr/{$namespace}.php"
            );
        }

        $this->assertCount(16, self::namespaces());
    }

    public function test_en_and_tr_keep_key_parity_for_all_namespaces(): void
    {
        foreach (self::namespaces() as $namespace) {
            $en = require lang_path('en/'.$namespace.'.php');
            $tr = require lang_path('tr/'.$namespace.'.php');

            $this->assertIsArray($en, "en/{$namespace}.php must return an array");
            $this->assertIsArray($tr, "tr/{$namespace}.php must return an array");

            $this->assertSame(
                $this->leafKeys($en),
                $this->leafKeys($tr),
                "Key parity broken for lang files: {$namespace}.php"
            );
        }
    }

    public function test_placeholders_match_between_locales(): void
    {
        $mismatches = [];

        foreach (self::namespaces() as $namespace) {
            /** @var array<string, mixed> $en */
            $en = require lang_path('en/'.$namespace.'.php');
            /** @var array<string, mixed> $tr */
            $tr = require lang_path('tr/'.$namespace.'.php');

            foreach ($this->flatten($en) as $key => $enValue) {
                $trFlat = $this->flatten($tr);

                if (! array_key_exists($key, $trFlat) || ! is_string($enValue) || ! is_string($trFlat[$key])) {
                    continue;
                }

                $enParams = $this->placeholders($enValue);
                $trParams = $this->placeholders($trFlat[$key]);

                if ($enParams !== $trParams) {
                    $mismatches[] = "{$namespace}.{$key}: en{".implode(',', $enParams).'} tr{'.implode(',', $trParams).'}';
                }
            }
        }

        $this->assertSame([], $mismatches, 'Placeholder mismatch: '.implode(' | ', $mismatches));
    }

    public function test_all_leaves_are_non_empty_strings(): void
    {
        foreach (self::namespaces() as $namespace) {
            foreach (['en', 'tr'] as $locale) {
                /** @var array<string, mixed> $lines */
                $lines = require lang_path($locale.'/'.$namespace.'.php');

                foreach ($this->flatten($lines) as $key => $value) {
                    $this->assertIsString($value, "{$locale}/{$namespace}.{$key} must be a string");
                    $this->assertNotSame('', trim((string) $value), "{$locale}/{$namespace}.{$key} must not be empty");
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $lines
     * @return list<string>
     */
    private function leafKeys(array $lines, string $prefix = ''): array
    {
        $keys = [];

        foreach ($lines as $key => $value) {
            $dotted = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                array_push($keys, ...$this->leafKeys($value, $dotted));
            } else {
                $keys[] = $dotted;
            }
        }

        sort($keys);

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $lines
     * @return array<string, mixed>
     */
    private function flatten(array $lines, string $prefix = ''): array
    {
        $flat = [];

        foreach ($lines as $key => $value) {
            $dotted = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $flat += $this->flatten($value, $dotted);
            } else {
                $flat[$dotted] = $value;
            }
        }

        return $flat;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $template): array
    {
        preg_match_all('/:([A-Za-z_][A-Za-z0-9_]*)/', $template, $matches);

        $params = array_unique(array_map('strtolower', $matches[1]));

        sort($params);

        return $params;
    }
}
