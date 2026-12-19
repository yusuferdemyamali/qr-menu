#!/usr/bin/env node
/**
 * Live showcase capture (revision task §1/§2/§4/§6).
 *
 * Drives the app with playwright-core and Chromium. Set PLAYWRIGHT_MODULE
 * for a module installed outside the project and CHROMIUM_BIN to use a
 * Chromium binary outside the Playwright browser cache.
 *   - registers 1 synthetic EN tenant via the real /kayit UI
 *     (fictional data only, random slug/email, 16-char password),
 *   - creates 2 categories + 3 products via real dialogs (incl. one price
 *     edit, one sold-out toggle, one image upload of public/demo-assets/tabak.webp),
 *   - switches theme + changes color/font in /yonetim/gorunum (iframe verified),
 *   - opens the QR page + downloads PNG/SVG (verified non-empty),
 *   - captures EN stills (desktop 1440x900 + mobile 390x844@2x) + visitor
 *     mobile menu EN + TR,
 *   - records context video across the walkthrough, then assembles
 *     1920x1080/30fps/H.264 60-90s MP4 with EN title cards via ffmpeg.
 *
 * Outputs: docs/assets/raw-en/ (+ mirrored docs/assets/raw/), milestone
 * JSON for the video assembly, and docs/assets/demo/demo.mp4 replacement.
 *
 * Usage:
 *   node scripts/showcase/live-capture.mjs [--base-url URL] [--out DIR]
 *       [--video-out PATH] [--skip-video] [--dry-run]
 */
import { createRequire } from 'node:module';
import {
    mkdirSync,
    writeFileSync,
    existsSync,
    statSync,
    copyFileSync,
} from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const require = createRequire(import.meta.url);
const PW_CORE = process.env.PLAYWRIGHT_MODULE ?? 'playwright-core';
const CHROME_BIN = process.env.CHROMIUM_BIN;
const _FONT_BOLD = '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf';

const args = process.argv.slice(2);
const opt = (flag, def) => {
    const i = args.indexOf(flag);
    return i === -1 ? def : (args[i + 1] ?? def);
};
const has = (f) => args.includes(f);

const BASE = opt(
    '--base-url',
    process.env.BASE_URL ?? 'http://qrmenu.localhost:8000',
);
const OUT = opt('--out', 'docs/assets/raw-en');
const RAW = opt('--raw', 'docs/assets/raw');
const VIDEO_DIR = opt('--video-dir', '/tmp/opencode/qrmenu-showcase-video');
const _DEMO_MP4 = opt('--video-out', 'docs/assets/demo/demo.mp4');
const SKIP_VIDEO = has('--skip-video');

if (has('--dry-run')) {
    console.log(
        `live-capture dry-run: base=${BASE} out=${OUT} raw=${RAW} chrome=${CHROME_BIN ?? 'Playwright default'} pw=${PW_CORE}`,
    );
    if (CHROME_BIN) {
        console.log(
            `chrome exists: ${existsSync(CHROME_BIN)} (${existsSync(CHROME_BIN) ? statSync(CHROME_BIN).size : 0} bytes)`,
        );
    }
    try {
        require(PW_CORE);
        console.log('playwright-core require: OK');
    } catch (e) {
        console.log(`playwright-core require: FAIL ${e.message}`);
    }
    process.exit(0);
}

const rand = (n) =>
    [...require('node:crypto').randomBytes(n)]
        .map((b) => 'abcdefghijklmnopqrstuvwxyz0123456789'[b % 36])
        .join('');
const SLUG = `harbor-${rand(4)}`;
const EMAIL = `harbor-${rand(4)}@example.com`;
const PASSWORD = `Harbor-${rand(4)}-2026!Xy`;
const TENANT = (s) => `http://${SLUG}.qrmenu.localhost:8000${s}`;

const SKELETONS = [
    '[data-loading="true"]',
    '[aria-busy="true"]',
    '.skeleton',
    '.animate-pulse',
    '[data-testid="loading]',
];

async function ready(page, label) {
    await page.waitForLoadState('domcontentloaded', { timeout: 30000 });
    await page.evaluate('document.fonts ? document.fonts.ready : 0');
    try {
        await page.waitForLoadState('networkidle', { timeout: 20000 });
    } catch {
        /* keep going, poll below */
    }
    const t0 = Date.now();
    for (;;) {
        const st = await page.evaluate((sels) => {
            const n = sels
                .flatMap((s) => {
                    try {
                        return [...document.querySelectorAll(s)];
                    } catch {
                        return [];
                    }
                })
                .filter((el) => {
                    const r = el.getBoundingClientRect();
                    return r.width > 0 && r.height > 0;
                }).length;
            return {
                complete: document.readyState === 'complete',
                skeletons: n,
            };
        }, SKELETONS);
        if (st.complete && st.skeletons === 0) return;
        if (Date.now() - t0 > 30000)
            throw new Error(
                `readiness timeout at ${label}: ${JSON.stringify(st)}`,
            );
        await page.waitForTimeout(400);
    }
}

async function htmlLang(page) {
    return page.evaluate('document.documentElement.lang');
}

/** Ensure EN via the real locale UI (landing form or Inertia switcher). */
async function ensureEN(page, label) {
    for (let attempt = 0; attempt < 3; attempt++) {
        const lang = await htmlLang(page);
        if (lang === 'en') return;
        // 1) landing-style POST form button
        const formBtn = page
            .locator('form[action$="/locale"] button[value="en"]')
            .first();
        if (await formBtn.count()) {
            await Promise.all([
                page.waitForLoadState('domcontentloaded').catch(() => {}),
                formBtn.first().click(),
            ]);
            await ready(page, `${label}:locale-form`);
            continue;
        }
        // 2) Inertia language switcher (EN/TR short buttons)
        const enBtn = page.getByRole('button', { name: /^EN$/ }).first();
        if (await enBtn.count()) {
            await enBtn.click();
            await page.waitForTimeout(1500);
            await ready(page, `${label}:locale-switcher`);
            continue;
        }
        throw new Error(
            `cannot find EN locale control at ${label} (lang=${lang})`,
        );
    }
    const lang = await htmlLang(page);
    if (lang !== 'en')
        throw new Error(`locale still ${lang} at ${label} after 3 attempts`);
}

/** Click the visible label wrapping an sr-only radio (labels intercept pointer events). */
async function checkRadio(page, name, value, _label) {
    const input = page.locator(`input[name="${name}"][value="${value}"]`);
    await input.waitFor({ state: 'attached', timeout: 15000 });
    if (await input.isChecked().catch(() => false)) return true;
    const wrap = page.locator('label', { has: input }).first();
    if (await wrap.count()) await wrap.click();
    else await input.check({ force: true }).catch(() => {});
    await page.waitForTimeout(600);
    return input.isChecked().catch(() => false);
}

const shotsLog = [];
async function shot(page, rel) {
    const p = path.join(OUT, rel);
    await ready(page, rel);
    const lang = await htmlLang(page);
    await page.screenshot({ path: p });
    const bytes = statSync(p).size;
    if (!bytes) throw new Error(`empty screenshot ${rel}`);
    shotsLog.push({ file: rel, bytes, lang, url: page.url() });
    console.log(`shot ${rel} (${bytes} bytes, lang=${lang})`);
    return p;
}

async function fillById(page, id, value) {
    const loc = page.locator(`#${id}`);
    await loc.waitFor({ state: 'visible', timeout: 15000 });
    await loc.fill(value);
}

const milestones = [];
const mark = (name) => {
    milestones.push({ name, t: Date.now() });
    console.log(`mark: ${name}`);
};

async function main() {
    if (CHROME_BIN && !existsSync(CHROME_BIN))
        throw new Error(`chromium missing: ${CHROME_BIN}`);
    const { chromium } = require(PW_CORE);
    mkdirSync(OUT, { recursive: true });
    mkdirSync(RAW, { recursive: true });
    mkdirSync(VIDEO_DIR, { recursive: true });

    const browser = await chromium.launch({
        executablePath: CHROME_BIN,
        args: ['--no-sandbox'],
    });
    const t0 = Date.now();
    mark('launch');
    const downloads = [];
    try {
        // ---------------- desktop context (video recorded) ----------------
        const ctxD = await browser.newContext({
            viewport: { width: 1440, height: 900 },
            recordVideo: SKIP_VIDEO
                ? undefined
                : { dir: VIDEO_DIR, size: { width: 1280, height: 800 } },
        });
        const pg = await ctxD.newPage();

        // landing EN
        await pg.goto(`${BASE}/`, { waitUntil: 'domcontentloaded' });
        await ensureEN(pg, 'landing');
        mark('landing-en');
        if ((await htmlLang(pg)) !== 'en') throw new Error('landing not EN');

        // registration via real UI
        await pg.goto(`${BASE}/kayit`, { waitUntil: 'domcontentloaded' });
        await ensureEN(pg, 'register');
        await fillById(pg, 'business_name', 'Harbor Kitchen');
        await fillById(pg, 'slug', SLUG);
        await fillById(pg, 'name', 'Harbor Owner');
        await fillById(pg, 'email', EMAIL);
        await fillById(pg, 'password', PASSWORD);
        await fillById(pg, 'password_confirmation', PASSWORD);
        await shot(pg, 'registration-desktop.png');
        await Promise.all([
            pg.waitForURL(/\/yonetim\/giris/, { timeout: 30000 }),
            pg.getByRole('button', { name: /Create business/i }).click(),
        ]);
        await ready(pg, 'tenant-login');
        mark('registered');
        console.log(`registered slug=${SLUG} email=${EMAIL}`);

        // tenant login via real UI
        await ensureEN(pg, 'tenant-login');
        await pg.getByLabel(/Email/i).fill(EMAIL);
        await pg.getByLabel(/^Password/i).fill(PASSWORD);
        await Promise.all([
            pg.waitForURL(/\/yonetim\/?$/, { timeout: 30000 }),
            pg.getByRole('button', { name: /^Log in$/ }).click(),
        ]);
        await ready(pg, 'dashboard');
        await ensureEN(pg, 'dashboard');
        mark('logged-in');
        await shot(pg, 'dashboard-desktop.png');

        // simulated plan activation via the real dashboard subscription UI
        // (no payment; Plus monthly unlocks categories/products/themes/fonts/colors)
        if (!(await checkRadio(pg, 'subscription-package', 'plus', 'plus')))
            throw new Error('plus plan radio did not check');
        if (
            !(await checkRadio(
                pg,
                'subscription-billing',
                'monthly',
                'monthly',
            ))
        )
            throw new Error('monthly billing radio did not check');
        await pg.getByRole('button', { name: /^Continue$/i }).click();
        await pg.waitForTimeout(1500);
        await ready(pg, 'sub-confirm');
        await pg
            .getByRole('button', { name: /Activate subscription/i })
            .click();
        await pg
            .getByText(/Subscription activated/i)
            .waitFor({ timeout: 20000 });
        mark('activated');
        console.log('Plus monthly activated (simulated)');
        const contPanel = pg.getByRole('button', {
            name: /Continue to panel/i,
        });
        if (await contPanel.count()) {
            await contPanel.click();
            await pg.waitForTimeout(1500);
        } else
            await pg.goto(TENANT('/yonetim'), {
                waitUntil: 'domcontentloaded',
            });
        await ready(pg, 'dashboard-active');

        // menu: 2 categories via real dialogs
        await pg.goto(TENANT('/yonetim/menu'), {
            waitUntil: 'domcontentloaded',
        });
        await ensureEN(pg, 'menu');
        for (const cat of ['Starters', 'Grills & Mains']) {
            await pg.getByRole('button', { name: /New category/i }).click();
            await fillById(pg, 'category-name', cat);
            await Promise.all([
                pg.waitForLoadState('networkidle').catch(() => {}),
                pg.getByRole('button', { name: /Add category/i }).click(),
            ]);
            await pg.waitForTimeout(1200);
            await ready(pg, `cat:${cat}`);
            if (!(await pg.getByText(cat, { exact: false }).first().count()))
                throw new Error(`category not listed: ${cat}`);
            console.log(`category created: ${cat}`);
        }
        mark('categories');

        // menu: 3 products via real dialogs
        const products = [
            {
                cat: 'Starters',
                name: 'Smoked Tomato Soup',
                desc: 'Slow-roasted tomatoes, basil oil, grilled bread.',
                price: '12.50',
                image: true,
            },
            {
                cat: 'Grills & Mains',
                name: 'Charcoal Sea Bass',
                desc: 'Whole sea bass, lemon, herbs, olive oil.',
                price: '24.00',
                image: false,
            },
            {
                cat: 'Grills & Mains',
                name: 'Pistachio Baklava',
                desc: 'Twelve layers, Antep pistachio, light syrup.',
                price: '9.75',
                image: false,
            },
        ];
        for (const pr of products) {
            await pg.getByRole('button', { name: /New product/i }).click();
            await pg
                .locator('#product-category')
                .waitFor({ state: 'visible', timeout: 15000 });
            await pg
                .locator('#product-category')
                .selectOption({ label: pr.cat });
            await fillById(pg, 'product-name', pr.name);
            await fillById(pg, 'product-description', pr.desc);
            await fillById(pg, 'product-price', pr.price);
            if (pr.image) {
                await pg
                    .locator('#product-image')
                    .setInputFiles('public/demo-assets/tabak.webp');
                await pg.waitForTimeout(800);
            }
            await Promise.all([
                pg.waitForLoadState('networkidle').catch(() => {}),
                pg.getByRole('button', { name: /Add product/i }).click(),
            ]);
            await pg.waitForTimeout(1200);
            await ready(pg, `product:${pr.name}`);
            console.log(`product created: ${pr.name} (${pr.price})`);
        }
        mark('products');

        // price edit via real dialog (Charcoal Sea Bass 24.00 -> 26.50)
        // products render under the selected category — select it first
        async function selectCategory(name) {
            const btn = pg.locator('button').filter({ hasText: name }).first();
            await btn.scrollIntoViewIfNeeded().catch(() => {});
            await btn.click();
            await pg.waitForTimeout(1000);
            await ready(pg, `select:${name}`);
        }
        await selectCategory('Grills & Mains');
        await pg
            .getByRole('button', {
                name: /Edit the Charcoal Sea Bass product/i,
            })
            .click();
        await pg
            .locator('#product-price')
            .waitFor({ state: 'visible', timeout: 15000 });
        await pg.locator('#product-price').fill('26.50');
        await Promise.all([
            pg.waitForLoadState('networkidle').catch(() => {}),
            pg.getByRole('button', { name: /^Save changes$/i }).click(),
        ]);
        await pg.waitForTimeout(1200);
        await ready(pg, 'price-edit');
        mark('price-edit');
        console.log('price edited: Charcoal Sea Bass -> 26.50');

        // sold-out toggle via real dialog (Baklava off)
        await selectCategory('Grills & Mains');
        await pg
            .getByRole('button', {
                name: /Edit the Pistachio Baklava product/i,
            })
            .click();
        await pg.waitForTimeout(800);
        const stock = pg
            .getByText(/In stock \(shows as Sold out when off\)/i)
            .first();
        await stock.scrollIntoViewIfNeeded().catch(() => {});
        // the checkbox precedes the label text; click the row control
        const row = pg
            .locator('label')
            .filter({ hasText: /In stock/i })
            .first();
        if (await row.count()) await row.click();
        else await stock.click();
        await pg.waitForTimeout(600);
        await Promise.all([
            pg.waitForLoadState('networkidle').catch(() => {}),
            pg.getByRole('button', { name: /^Save changes$/i }).click(),
        ]);
        await pg.waitForTimeout(1200);
        await ready(pg, 'soldout-toggle');
        mark('soldout-toggle');
        console.log('sold-out toggled: Pistachio Baklava off');
        await shot(pg, 'menu-desktop.png');

        // appearance: switch theme + change color/font, verify iframe
        await pg.goto(TENANT('/yonetim/gorunum'), {
            waitUntil: 'domcontentloaded',
        });
        await ensureEN(pg, 'appearance');
        // pick Riviera card (fallback Espresso)
        const riv = pg.getByText('Riviera', { exact: true }).first();
        if (await riv.count()) await riv.click();
        else await pg.getByText('Espresso', { exact: true }).first().click();
        await pg.waitForTimeout(1200);
        // color: first non-checked radio that is not theme_key
        const radios = pg.locator(
            'input[type="radio"]:not([name="theme_key"])',
        );
        const n = await radios.count();
        let colorChanged = false;
        for (let i = 0; i < n; i++) {
            const r = radios.nth(i);
            const nm = await r.getAttribute('name');
            const val = await r.getAttribute('value');
            if (!nm || !val) continue;
            if (
                !(await r.isChecked().catch(() => true)) &&
                (await r.isEnabled().catch(() => false))
            ) {
                if (await checkRadio(pg, nm, val, `${nm}=${val}`)) {
                    colorChanged = true;
                    break;
                }
            }
        }
        // font: select a non-default option if a font select exists and is enabled
        let fontChanged = false;
        for (const sel of await pg.locator('select').all()) {
            if (!(await sel.isVisible().catch(() => false))) continue;
            const opts = await sel.locator('option').all();
            for (const o of opts) {
                const v = await o.getAttribute('value');
                if (
                    v &&
                    v !== 'theme' &&
                    v !== (await sel.inputValue().catch(() => v))
                ) {
                    try {
                        await sel.selectOption(v);
                        fontChanged = true;
                    } catch {
                        /* locked */
                    }
                    break;
                }
            }
            if (fontChanged) break;
        }
        console.log(
            `appearance changes: color=${colorChanged} font=${fontChanged}`,
        );
        await pg.waitForTimeout(800);
        const frame = pg.locator(
            'iframe[title="Preview of the selected appearance"]',
        );
        await frame.waitFor({ state: 'visible', timeout: 20000 });
        await pg.waitForTimeout(2000);
        const src = await frame.getAttribute('src');
        if (!src) throw new Error('preview iframe has no src');
        console.log(`preview iframe src ok (${src.slice(0, 80)}…)`);
        await pg.getByRole('button', { name: /Save appearance/i }).click();
        await pg.waitForTimeout(2000);
        await ready(pg, 'appearance-saved');
        mark('appearance-saved');
        await shot(pg, 'appearance-desktop.png');

        // QR page + downloads
        await pg.goto(TENANT('/yonetim/qr-kod'), {
            waitUntil: 'domcontentloaded',
        });
        await ensureEN(pg, 'qr');
        await shot(pg, 'qr-desktop.png');
        for (const [name, rx] of [
            ['qr.png', /Download PNG/i],
            ['qr.svg', /Download SVG/i],
        ]) {
            const [dl] = await Promise.all([
                pg.waitForEvent('download', { timeout: 20000 }),
                pg.getByRole('link', { name: rx }).first().click(),
            ]);
            const dest = path.join(
                '/tmp/opencode',
                `qrmenu-showcase-${SLUG}.${name.split('.')[1]}`,
            );
            await dl.saveAs(dest);
            const bytes = statSync(dest).size;
            if (!bytes) throw new Error(`empty QR download ${name}`);
            downloads.push({ name, bytes, path: dest });
            console.log(`QR download ${name}: ${bytes} bytes`);
        }
        mark('qr');

        // visitor EN menu (desktop)
        await pg.goto(TENANT('/'), { waitUntil: 'domcontentloaded' });
        await ensureEN(pg, 'visitor-en');
        // sanity: our products are visible to guests
        for (const needle of [
            'Smoked Tomato Soup',
            'Charcoal Sea Bass',
            'Pistachio Baklava',
            'Sold out',
        ]) {
            const body = await pg.content();
            if (!body.includes(needle))
                throw new Error(`visitor menu missing: ${needle}`);
        }
        console.log('visitor EN menu shows all products + Sold out badge');
        await shot(pg, 'visitor-desktop-en.png');
        mark('visitor-en');
        await ctxD.close().catch(() => {});
        const videoD = pg.video
            ? await pg
                  .video()
                  .path()
                  .catch(() => null)
            : null;

        // ---------------- mobile context (video recorded) ----------------
        const ctxM = await browser.newContext({
            viewport: { width: 390, height: 844 },
            deviceScaleFactor: 2,
            isMobile: true,
            recordVideo: SKIP_VIDEO
                ? undefined
                : { dir: VIDEO_DIR, size: { width: 540, height: 900 } },
        });
        const mp = await ctxM.newPage();
        // registration (fill only — tenant already exists; no second submit)
        await mp.goto(`${BASE}/kayit`, { waitUntil: 'domcontentloaded' });
        await ensureEN(mp, 'm-register');
        await fillById(mp, 'business_name', 'Harbor Kitchen');
        await fillById(mp, 'slug', SLUG);
        await fillById(mp, 'name', 'Harbor Owner');
        await fillById(mp, 'email', EMAIL);
        await fillById(mp, 'password', PASSWORD);
        await fillById(mp, 'password_confirmation', PASSWORD);
        await shot(mp, 'registration-mobile.png');
        // login on tenant host
        await mp.goto(TENANT('/yonetim/giris'), {
            waitUntil: 'domcontentloaded',
        });
        await ensureEN(mp, 'm-login');
        await mp.getByLabel(/Email/i).fill(EMAIL);
        await mp.getByLabel(/^Password/i).fill(PASSWORD);
        await Promise.all([
            mp.waitForURL(/\/yonetim\/?$/, { timeout: 30000 }),
            mp.getByRole('button', { name: /^Log in$/ }).click(),
        ]);
        await ready(mp, 'm-dashboard');
        await ensureEN(mp, 'm-dashboard');
        await shot(mp, 'dashboard-mobile.png');
        await mp.goto(TENANT('/yonetim/menu'), {
            waitUntil: 'domcontentloaded',
        });
        await ensureEN(mp, 'm-menu');
        await shot(mp, 'menu-mobile.png');
        await mp.goto(TENANT('/yonetim/gorunum'), {
            waitUntil: 'domcontentloaded',
        });
        await ensureEN(mp, 'm-appearance');
        await shot(mp, 'appearance-mobile.png');
        await mp.goto(TENANT('/yonetim/qr-kod'), {
            waitUntil: 'domcontentloaded',
        });
        await ensureEN(mp, 'm-qr');
        await shot(mp, 'qr-mobile.png');
        // visitor mobile EN then TR
        await mp.goto(TENANT('/'), { waitUntil: 'domcontentloaded' });
        await ensureEN(mp, 'm-visitor-en');
        await shot(mp, 'visitor-mobile-en.png');
        mark('mobile-en');
        // switch to TR via the menu locale switcher (real UI) and capture
        const trBtn = mp
            .locator('form[action$="/locale"] button[value="tr"]')
            .first();
        if (await trBtn.count()) {
            await Promise.all([
                mp.waitForLoadState('domcontentloaded').catch(() => {}),
                trBtn.click(),
            ]);
            await ready(mp, 'm-visitor-tr');
        } else {
            const t = mp.getByRole('button', { name: /^TR$/ }).first();
            if (await t.count()) {
                await t.click();
                await mp.waitForTimeout(1500);
                await ready(mp, 'm-visitor-tr');
            } else throw new Error('no TR locale control on visitor menu');
        }
        if ((await htmlLang(mp)) !== 'tr')
            throw new Error('visitor menu not TR after switch');
        await shot(mp, 'visitor-mobile-tr.png');
        mark('mobile-tr');
        await ctxM.close().catch(() => {});
        const videoM = mp.video
            ? await mp
                  .video()
                  .path()
                  .catch(() => null)
            : null;

        console.log(
            JSON.stringify(
                {
                    slug: SLUG,
                    email: EMAIL,
                    downloads,
                    videoD,
                    videoM,
                    milestones,
                },
                null,
                2,
            ),
        );
        writeFileSync(
            path.join(OUT, 'walkthrough.json'),
            JSON.stringify(
                {
                    slug: SLUG,
                    base: BASE,
                    generated: new Date().toISOString(),
                    videoD,
                    videoM,
                    downloads,
                    shots: shotsLog,
                    milestones: milestones.map((m) => ({
                        name: m.name,
                        at_ms: m.t - t0,
                    })),
                },
                null,
                2,
            ),
        );
        writeFileSync(
            path.join(OUT, 'shots.json'),
            JSON.stringify(
                {
                    generated: new Date().toISOString(),
                    slug: SLUG,
                    shots: shotsLog,
                },
                null,
                2,
            ),
        );
        return { videoD, videoM };
    } finally {
        await browser.close();
    }
}

await main();

// mirror EN shots into docs/assets/raw/ (legacy names) — visitor desktop EN feeds landing-desktop.png
const MIRROR = {
    'registration-desktop.png': 'registration-desktop.png',
    'dashboard-desktop.png': 'dashboard-desktop.png',
    'dashboard-mobile.png': 'dashboard-mobile.png',
    'menu-desktop.png': 'menu-desktop.png',
    'menu-mobile.png': 'menu-mobile.png',
    'appearance-desktop.png': 'appearance-desktop.png',
    'appearance-mobile.png': 'appearance-mobile.png',
    'qr-desktop.png': 'qr-desktop.png',
    'qr-mobile.png': 'qr-mobile.png',
    'visitor-desktop-en.png': 'landing-desktop.png',
};
for (const [src, dst] of Object.entries(MIRROR)) {
    copyFileSync(path.join(OUT, src), path.join(RAW, dst));
    console.log(`mirror raw/${dst} <- raw-en/${src}`);
}
// video assembly (non-fatal: keeps recordings + blocker note on failure)
if (!SKIP_VIDEO) {
    const asm = spawnSync(
        process.execPath,
        [
            'scripts/showcase/assemble-video.mjs',
            '--walkthrough',
            path.join(OUT, 'walkthrough.json'),
            '--out',
            'docs/assets/demo/demo.mp4',
        ],
        { encoding: 'utf8' },
    );
    console.log((asm.stdout || '').slice(-2000));
    if (asm.status !== 0) {
        console.error(
            `video assembly BLOCKED: ${(asm.stderr || '').slice(-1500)}`,
        );
        writeFileSync(
            path.join(OUT, 'video-blocker.txt'),
            `assembly failed (exit ${asm.status}):\n${(asm.stderr || '').slice(-3000)}`,
        );
    }
}
console.log('capture phase done');
