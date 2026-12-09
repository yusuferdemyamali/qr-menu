/**
 * Phase 01 i18n bridge — saf çeviri çekirdeği doğrulaması.
 *
 * Yeni bağımlılık YOK: deponun kendi `typescript` paketiyle
 * `translator.ts` geçici dizine derlenir, ardından saf node:test
 * savları çalışır.
 *
 * Çalıştırma: `node scripts/check-i18n-translator.mjs`
 * (depo kökünden; başka varsayım yok).
 */

import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const ROOT = resolve(import.meta.dirname, '..');
const LOCAL_TSC = join(ROOT, 'node_modules', 'typescript', 'bin', 'tsc');
const { existsSync } = await import('node:fs');
// Depo-yerel tsc yoksa (kurulmamış worktree) PATH'teki tsc kullanılır.
const TSC = existsSync(LOCAL_TSC) ? LOCAL_TSC : 'tsc';
const SRC = 'resources/js/lib/i18n/translator.ts';

const tmp = mkdtempSync(join(tmpdir(), 'i18n-bridge-'));
try {
    const tsconfigPath = join(tmp, 'tsconfig.check.json');
    writeFileSync(
        tsconfigPath,
        JSON.stringify({
            extends: join(ROOT, 'tsconfig.json'),
            compilerOptions: {
                outDir: join(tmp, 'out'),
                rootDir: ROOT,
                // module/moduleResolution bilinçli miras: `translator.ts`
                // yalnızca `import type` kullanır, çıktıda import kalmaz.
                noEmit: false,
                declaration: false,
                sourceMap: false,
            },
            include: [
                join(ROOT, SRC),
                join(ROOT, 'resources/js/types/i18n.ts'),
            ],
        }),
    );
    execFileSync(TSC, ['-p', tsconfigPath], {
        cwd: ROOT,
        stdio: 'pipe',
    });

    writeFileSync(join(tmp, 'package.json'), '{"type":"module"}');

    var { createTranslator } = await import(
        join(tmp, 'out', 'resources/js/lib/i18n/translator.js')
    );
} catch (error) {
    console.error('[i18n-check] derleme başarısız:', error.message);
    rmSync(tmp, { recursive: true, force: true });
    process.exit(1);
}

const tr = {
    menu: {
        title: 'Menümüz',
        hello: 'Merhaba :name, :place restorana hoş geldin',
        welcome: 'Hoş geldin :Name',
        shout: 'MERHABA :NAME',
        items: '1 ürün|:count ürün',
        basket_one: ':count sepet',
        basket_other: ':count sepetler',
    },
};
const en = {
    menu: {
        title: 'Our menu',
        items: '1 item|:count items',
    },
};

await test('basit arama + ad-alanı', () => {
    const { t } = createTranslator('tr', tr, en);
    assert.equal(t('menu.title'), 'Menümüz');
});

await test('birincil eksikse yedek dil sözlüğü', () => {
    const { t } = createTranslator('en', { menu: {} }, en);
    assert.equal(t('menu.title'), 'Our menu');
});

await test('eksik anahtar: defaultValue, yoksa son bölüm; warn bir kez', () => {
    const warns = [];
    const orig = console.warn;
    console.warn = (m) => warns.push(String(m));
    try {
        const { t } = createTranslator('tr', {}, undefined);
        assert.equal(
            t('menu.nope', { defaultValue: 'Yedek metin' }),
            'Yedek metin',
        );
        assert.equal(t('menu.nope'), 'nope');
        t('menu.nope');
        assert.equal(warns.length, 1);
    } finally {
        console.warn = orig;
    }
});

await test('üretimde warn susar', () => {
    const warns = [];
    const orig = console.warn;
    const prev = process.env.NODE_ENV;
    process.env.NODE_ENV = 'production';
    console.warn = (m) => warns.push(String(m));
    try {
        const { t } = createTranslator('tr', {}, undefined);
        assert.equal(t('a.b'), 'b');
        assert.equal(warns.length, 0);
    } finally {
        console.warn = orig;
        process.env.NODE_ENV = prev;
    }
});

await test('yer tutucu durumları (:name/:Name/:NAME)', () => {
    const { t } = createTranslator('tr', tr, undefined);
    assert.equal(
        t('menu.hello', { name: 'ada', place: 'göl' }),
        'Merhaba ada, göl restorana hoş geldin',
    );
    assert.equal(t('menu.welcome', { name: 'ada' }), 'Hoş geldin Ada');
    assert.equal(t('menu.shout', { name: 'ada' }), 'MERHABA ADA');
    assert.equal(t('menu.title', {}), 'Menümüz');
});

await test('çoğul: borulu biçim, 2-biçim en/tr kuralı', () => {
    const trT = createTranslator('tr', tr, undefined);
    assert.equal(trT.tChoice('menu.items', 1), '1 ürün');
    assert.equal(trT.tChoice('menu.items', 5), '5 ürün');
    const enT = createTranslator('en', en, undefined);
    assert.equal(enT.tChoice('menu.items', 1), '1 item');
    assert.equal(enT.tChoice('menu.items', 0), '0 items');
});

await test('çoğul: _one/_other soneki', () => {
    const { tChoice } = createTranslator('tr', tr, undefined);
    assert.equal(tChoice('menu.basket', 1), '1 sepet');
    assert.equal(tChoice('menu.basket', 3), '3 sepetler');
});

await test('boş sözlük zararsız', () => {
    const { t, tChoice } = createTranslator('tr', {}, undefined);
    assert.equal(t('x.y'), 'y');
    assert.equal(tChoice('x.y', 2), 'y');
});

rmSync(tmp, { recursive: true, force: true });
console.log('[i18n-check] tüm savlar geçti');
