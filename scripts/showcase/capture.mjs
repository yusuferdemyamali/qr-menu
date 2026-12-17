#!/usr/bin/env node
/**
 * Showcase capture (repeatable, zero new npm deps — Node built-ins only).
 *
 * Drives the REAL app:
 *  - If $PLAYWRIGHT_MODULE points at an installed Playwright package
 *    (e.g. PLAYWRIGHT_MODULE=/path/to/node_modules/playwright),
 *    it is dynamically imported and used.
 *  - Otherwise falls back to system Chromium over CDP (fetch + WebSocket
 *    globals), mirroring scripts/capture-landing-themes.sh.
 *
 * Readiness (no arbitrary timeouts — conditions, bounded by --deadline-ms):
 *  - document.readyState === 'complete'
 *  - await document.fonts.ready
 *  - network idle: no in-flight requests for --idle-ms (CDP Network domain
 *    or Playwright waitForLoadState('networkidle'))
 *  - no loading skeletons: none of SKELETON_SELECTORS match visibly
 *
 * Viewports: desktop 1440x900, mobile 390x844 @ DSF 2.
 * Output: raw PNG per scenario+viewport into docs/assets/raw/ by default.
 *
 * Usage:
 *   node scripts/showcase/capture.mjs --help
 *   node scripts/showcase/capture.mjs --list
 *   node scripts/showcase/capture.mjs --dry-run [--base-url ...]
 *   node scripts/showcase/capture.mjs [--base-url http://127.0.0.1:8000 --tenant avlu-demo --out docs/assets/raw]
 *
 * Env:
 *   PLAYWRIGHT_MODULE  optional path to an installed playwright module dir/file
 *   CHROMIUM_BIN       chromium binary (default: chromium)
 *   BASE_URL           default base URL (flag wins)
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { spawn } from 'node:child_process';
import path from 'node:path';

const FOREST = '#18251C'; // brand cross-check only; not painted into shots

const VIEWPORTS = {
    desktop: { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false },
    mobile: { width: 390, height: 844, deviceScaleFactor: 2, mobile: true },
};

// Paths are tenant-relative; {tenant} expands to --tenant. Locales expand {locale}.
// NOTE: there is NO ?locale= query support (Locales::resolve() reads user/cookie
// only). landing-{en,tr} share the '/' URL; the locale is a precondition set via
// the existing POST /locale (cookie/user preference), verified via <html lang>.
const SCENARIOS = [
    {
        name: 'landing-{locale}',
        paths: ['/'],
        locales: ['en', 'tr'],
        auth: false,
        localePrecondition: true,
    },
    { name: 'registration', paths: ['/kayit'], auth: false },
    { name: 'dashboard', paths: ['/yonetim'], auth: true },
    { name: 'menu', paths: ['/yonetim/menu'], auth: true },
    { name: 'appearance', paths: ['/yonetim/gorunum'], auth: true },
    { name: 'qr', paths: ['/yonetim/qr-kod'], auth: true },
];

const SKELETON_SELECTORS = [
    '[data-loading="true"]',
    '[aria-busy="true"]',
    '.skeleton',
    '.animate-pulse',
    '[data-testid="loading"]',
];

const args = process.argv.slice(2);
const opt = (flag, def) => {
    const i = args.indexOf(flag);
    return i === -1
        ? (process.env[
              flag.replace(/^--/, '').toUpperCase().replace(/-/g, '_')
          ] ?? def)
        : (args[i + 1] ?? def);
};
const has = (flag) => args.includes(flag);

if (has('--help') || has('-h')) {
    console.log(`showcase capture — real-app screenshots, zero new deps

usage:
  node scripts/showcase/capture.mjs [--base-url URL] [--tenant SLUG] [--out DIR]
                                     [--only landing-en,dashboard] [--deadline-ms N]
                                     [--idle-ms N] [--list] [--dry-run]

scenarios (x desktop 1440x900 + mobile 390x844@2x):
${SCENARIOS.map((s) => `  - ${s.name}${s.locales ? `  (locales: ${s.locales.join(',')})` : ''}  auth:${s.auth ? 'owner session required' : 'public'}`).join('\n')}

locale: no ?locale= query support exists (Locales::resolve() reads user/cookie
  only). landing-en/landing-tr assume the locale precondition is already set
  via the existing POST /locale (cookie/user preference); verify captures via
  <html lang> and the landing.hero copy strings.

engines: Playwright if $PLAYWRIGHT_MODULE resolves, else system Chromium CDP.
readiness: document complete + fonts.ready + network idle + zero skeleton nodes.
auth: admin re-capture needs a logged-in profile via CHROME_PROFILE dir + the Chromium CDP engine.

examples:
  node scripts/showcase/capture.mjs --dry-run
  BASE_URL=http://avlu-demo.qr-menu.test node scripts/showcase/capture.mjs --only landing-en,landing-tr
`);
    process.exit(0);
}

const BASE_URL = opt(
    '--base-url',
    process.env.BASE_URL ?? 'http://127.0.0.1:8000',
);
const TENANT = opt('--tenant', 'avlu-demo');
const OUT = opt('--out', 'docs/assets/raw');
const ONLY = new Set(
    (opt('--only', '') ?? '')
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean),
);
const DEADLINE_MS = Number(opt('--deadline-ms', '60000'));
const IDLE_MS = Number(opt('--idle-ms', '1500'));

function expand() {
    const jobs = [];
    for (const s of SCENARIOS) {
        const locales = s.locales ?? [null];
        for (const locale of locales) {
            const name = s.name.replace('{locale}', locale ?? '');
            if (ONLY.size && ![...ONLY].some((o) => name.startsWith(o)))
                continue;
            for (const p of s.paths) {
                const urlPath = p
                    .replace('{locale}', locale ?? '')
                    .replace('{tenant}', TENANT);
                for (const vp of Object.keys(VIEWPORTS))
                    jobs.push({
                        name,
                        vp,
                        url: `${BASE_URL}${urlPath}`,
                        auth: s.auth,
                        locale,
                        localePrecondition: !!s.localePrecondition,
                    });
            }
        }
    }
    return jobs;
}

if (has('--list')) {
    for (const j of expand())
        console.log(
            `${j.name} [${j.vp}] ${j.url}${j.auth ? '  (auth)' : ''}${j.localePrecondition ? `  (locale ${j.locale} via POST /locale precondition; verify <html lang>)` : ''}`,
        );
    process.exit(0);
}
if (has('--dry-run')) {
    const jobs = expand();
    console.log(
        `base=${BASE_URL} tenant=${TENANT} out=${OUT} engine=${process.env.PLAYWRIGHT_MODULE ? 'playwright' : 'chromium-cdp'}`,
    );
    for (const j of jobs)
        console.log(
            `would capture ${j.name} [${j.vp}] ${j.url} -> ${OUT}/${j.name}-${j.vp}.png`,
        );
    console.log(
        `${jobs.length} shots planned (auth-required: ${jobs.filter((j) => j.auth).length})`,
    );
    if (jobs.some((j) => j.localePrecondition))
        console.log(
            "note: landing-en/landing-tr share the '/' URL (no ?locale= support); locale comes from the POST /locale precondition, verify via <html lang>.",
        );
    process.exit(0);
}

// ---- readiness probe shared by both engines ----
const READINESS_JS = `(selectors) => {
  const skel = selectors.flatMap(s => [...document.querySelectorAll(s)])
    .filter(el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; });
  return { complete: document.readyState === 'complete',
           fonts: document.fonts ? document.fonts.status : 'n/a',
           skeletons: skel.length };
}`;

async function pollReady(evaluate, deadline = DEADLINE_MS) {
    const start = Date.now();
    for (;;) {
        const st = await evaluate(
            `(${READINESS_JS})(${JSON.stringify(SKELETON_SELECTORS)})`,
        );
        await evaluate(`document.fonts ? document.fonts.ready : 0`);
        if (
            st.complete &&
            (st.fonts === 'loaded' || st.fonts === 'n/a') &&
            st.skeletons === 0
        )
            return st;
        if (Date.now() - start > deadline)
            throw new Error(`readiness deadline: ${JSON.stringify(st)}`);
        await new Promise((r) => setTimeout(r, 400)); // poll interval, not a blind wait
    }
}

// ---- Playwright engine (external module only, never installed here) ----
async function runPlaywright(jobs) {
    const { default: modPath } = { default: process.env.PLAYWRIGHT_MODULE };
    const { chromium } = await import(modPath);
    const browser = await chromium.launch();
    try {
        for (const j of jobs) {
            const v = VIEWPORTS[j.vp];
            const ctx = await browser.newContext({
                viewport: { width: v.width, height: v.height },
                deviceScaleFactor: v.deviceScaleFactor,
                isMobile: v.mobile,
            });
            const page = await ctx.newPage();
            await page.goto(j.url, { waitUntil: 'domcontentloaded' });
            await page.evaluate(`document.fonts ? document.fonts.ready : 0`);
            await page.waitForLoadState('networkidle');
            await pollReady((expr) =>
                page.evaluate(new Function(`return (${expr})`)()),
            );
            await page.screenshot({ path: `${OUT}/${j.name}-${j.vp}.png` });
            console.log(`ok ${j.name} [${j.vp}]`);
            await ctx.close();
        }
    } finally {
        await browser.close();
    }
}

// ---- Chromium CDP engine (Node built-ins only) ----
function cdpClient(webSocketDebuggerUrl) {
    const ws = new WebSocket(webSocketDebuggerUrl);
    let id = 0;
    const waiting = new Map();
    const ready = new Promise((ok, err) => {
        ws.onopen = ok;
        ws.onerror = err;
    });
    ws.onmessage = ({ data }) => {
        const m = JSON.parse(data);
        if (m.id && waiting.has(m.id)) {
            waiting.get(m.id)(m);
            waiting.delete(m.id);
        }
    };
    const call = (method, params = {}, sessionId) =>
        new Promise((ok, err) => {
            const i = ++id;
            const t = setTimeout(
                () =>
                    waiting.has(i) &&
                    (waiting.delete(i), err(new Error(method + ': timeout'))),
                30000,
            );
            waiting.set(i, (m) => {
                clearTimeout(t);
                m.error
                    ? err(new Error(method + ': ' + JSON.stringify(m.error)))
                    : ok(m.result ?? {});
            });
            ws.send(
                JSON.stringify({
                    id: i,
                    method,
                    params,
                    ...(sessionId ? { sessionId } : {}),
                }),
            );
        });
    return { ready, call, close: () => ws.close() };
}

async function runCdp(jobs) {
    const bin = process.env.CHROMIUM_BIN ?? 'chromium';
    const profile =
        process.env.CHROME_PROFILE ??
        `${process.env.TMPDIR ?? '/tmp/opencode'}/qrmenu-showcase-cap`;
    mkdirSync(profile, { recursive: true });
    const dbgPort = 19311 + (process.pid % 1000);
    const child = spawn(
        bin,
        [
            '--headless',
            '--no-first-run',
            '--disable-gpu',
            '--disable-dev-shm-usage',
            '--hide-scrollbars',
            `--user-data-dir=${profile}`,
            `--remote-debugging-port=${dbgPort}`,
            'about:blank',
        ],
        { stdio: 'ignore' },
    );
    try {
        let version = null;
        const start = Date.now();
        for (;;) {
            try {
                const r = await fetch(
                    `http://127.0.0.1:${dbgPort}/json/version`,
                );
                version = await r.json();
                break;
            } catch {
                if (Date.now() - start > 30000)
                    throw new Error(
                        'chromium did not open remote-debugging port',
                    );
                await new Promise((r) => setTimeout(r, 200));
            }
        }
        const client = cdpClient(version.webSocketDebuggerUrl);
        await client.ready;
        const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
        for (const j of jobs) {
            const v = VIEWPORTS[j.vp];
            const { targetId } = await client.call('Target.createTarget', {
                url: 'about:blank',
            });
            const { sessionId: s } = await client.call(
                'Target.attachToTarget',
                { targetId, flatten: true },
            );
            try {
                await client.call('Page.enable', {}, s);
                await client.call('Network.enable', {}, s);
                await client.call(
                    'Emulation.setDeviceMetricsOverride',
                    {
                        width: v.width,
                        height: v.height,
                        deviceScaleFactor: v.deviceScaleFactor,
                        mobile: v.mobile,
                    },
                    s,
                );
                // network idle tracked via resource-count polling below (no blind waits)
                await client.call('Page.navigate', { url: j.url }, s);
                const evalJs = (expression) =>
                    client
                        .call(
                            'Runtime.evaluate',
                            {
                                expression,
                                returnByValue: true,
                                awaitPromise: true,
                            },
                            s,
                        )
                        .then((r) => r.result.value);
                const t0 = Date.now();
                let lastNet = Date.now();
                let lastCount = -1;
                for (;;) {
                    const st = await evalJs(
                        `(${READINESS_JS})(${JSON.stringify(SKELETON_SELECTORS)})`,
                    );
                    await evalJs(`document.fonts ? document.fonts.ready : 0`);
                    const perf = await evalJs(
                        `performance.getEntriesByType('resource').length`,
                    );
                    if (perf !== lastCount) {
                        lastCount = perf;
                        lastNet = Date.now();
                    }
                    const idleFor = Date.now() - lastNet;
                    if (
                        st.complete &&
                        (st.fonts === 'loaded' || st.fonts === 'n/a') &&
                        st.skeletons === 0 &&
                        idleFor >= IDLE_MS
                    )
                        break;
                    if (Date.now() - t0 > DEADLINE_MS)
                        throw new Error(
                            `${j.name} [${j.vp}]: readiness deadline: ${JSON.stringify(st)} idleFor=${idleFor}ms`,
                        );
                    await sleep(400);
                }
                const { data } = await client.call(
                    'Page.captureScreenshot',
                    { format: 'png' },
                    s,
                );
                writeFileSync(
                    `${OUT}/${j.name}-${j.vp}.png`,
                    Buffer.from(data, 'base64'),
                );
                console.log(`ok ${j.name} [${j.vp}]`);
            } finally {
                await client.call('Target.closeTarget', { targetId });
            }
        }
        client.close();
    } finally {
        child.kill();
    }
}

mkdirSync(OUT, { recursive: true });
const jobs = expand();
if (!jobs.length) {
    console.error('no scenarios selected');
    process.exit(1);
}
console.log(
    `capturing ${jobs.length} shots -> ${path.resolve(OUT)} (brand sanity: forest=${FOREST})`,
);
if (process.env.PLAYWRIGHT_MODULE) await runPlaywright(jobs);
else await runCdp(jobs);
console.log(`done: ${jobs.length} raw PNGs in ${OUT}`);
