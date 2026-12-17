#!/usr/bin/env bash
# Landing theme captures: visitor Blade renders (public.menu), same mobile frame + thumbs.
# Out: public/landing/themes/{variant}.webp (780x1280), {variant}-thumb.webp (195x320), provenance.json.
# Jobs come ONLY from ThemeRegistry::themes()/fonts() (no fontFamilyFor exists; family resolves via
# fonts() entries keyed by default_display_font). Stock http.server on 127.0.0.1, Chromium over CDP
# with pinned CSS viewport using Node built-ins only (fetch + WebSocket, zero new deps).
# Guards: no public/hot, every manifest entry present. Temp under ${TMPDIR:-/tmp/opencode}.
# Re-run ONLY after build signal: bash scripts/capture-landing-themes.sh
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="$ROOT/public/landing/themes"
TMP="$(mktemp -d "${TMPDIR:-/tmp/opencode}/qrmenu-landing-cap.XXXXXX")"
SITE="$TMP/site"
cleanup() { kill "${SERVER_PID:-}" "${CHROME_PID:-}" 2>/dev/null || true; rm -rf "$TMP"; }
trap cleanup EXIT
for bin in "${PHP_BIN:-php}" node python3 cwebp jq chromium curl; do command -v "$bin" >/dev/null || { echo "missing: $bin" >&2; exit 1; }; done
[ ! -e "$ROOT/public/hot" ] || { echo "ABORT: public/hot exists" >&2; exit 1; }
MANIFEST="$ROOT/public/build/manifest.json"
mkdir -p "$SITE/cap"
cat > "$TMP/render.php" <<'PHP'
<?php // argv: root capdir jobspath — renders Blade, emits jobs.json from ThemeRegistry only
[$root, $cap, $jobsPath] = array_slice($argv, 1);
require "$root/vendor/autoload.php";
$app = require "$root/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Modules\Themes\{ThemeDemoMenu, ThemeRegistry, ThemeSettings};
$fam = [];
foreach (ThemeRegistry::fonts() as $f) { $fam[$f['key']] = $f['family']; }
$biz = ['name' => 'Avlu Mutfak', 'description' => 'Hayalî örnek menü — kafe mutfağı.',
    'slug' => 'avlu', 'logo_url' => null, 'cover_url' => '/landing/approved/coffee.webp'];
$jobs = [];
foreach (ThemeRegistry::themes() as $t) {
    $theme = ThemeSettings::themePayload(['theme_key' => $t['key'],
        'primary_color' => $t['default_primary_color'], 'font_key' => $t['default_font_key']], false);
    file_put_contents("$cap/{$t['variant']}.html", view('public.menu', ['menu' => ThemeDemoMenu::forBusiness($biz),
        'theme' => $theme, 'navigation' => [], 'is_demo_preview' => false])->render());
    $jobs[$t['variant']] = ['key' => $t['key'], 'label' => $t['label'], 'variant' => $t['variant'],
        'primary_color' => $theme['primary_color'], 'font_key' => $theme['font_key'], 'font_css' => $theme['font_css'],
        'view' => $theme['view'], 'is_preview' => false,
        'is_custom_color' => $theme['primary_color'] !== $t['default_primary_color'],
        'display_font' => $t['default_display_font'], 'family' => $fam[$t['default_display_font']] ?? null];
}
file_put_contents($jobsPath, json_encode($jobs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
echo 'rendered ' . count($jobs) . " variants\n";
PHP
PORT="$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])')"
BASE="http://127.0.0.1:$PORT"
APP_URL="$BASE" "${PHP_BIN:-php}" "$TMP/render.php" "$ROOT" "$SITE/cap" "$TMP/jobs.json"
jq -e 'length > 0' "$TMP/jobs.json" >/dev/null || { echo "ABORT: empty jobs" >&2; exit 1; }
MISSING=""
for k in resources/css/themes/menu.css $(jq -r 'keys[] | "resources/css/themes/\(.).css"' "$TMP/jobs.json") resources/js/public/product-details-init.ts; do
    jq -e --arg k "$k" 'has($k)' "$MANIFEST" >/dev/null || MISSING="$MISSING $k"
done
[ -z "$MISSING" ] || { echo "ABORT: manifest lacks:$MISSING" >&2; exit 1; }
mkdir -p "$SITE/landing"
ln -s "$ROOT/public/build" "$SITE/build"
ln -s "$ROOT/public/demo-assets" "$SITE/demo-assets"
ln -s "$ROOT/public/landing/fonts" "$SITE/landing/fonts"
ln -s "$ROOT/public/landing/approved" "$SITE/landing/approved"
ESC="$(readlink -f "$SITE/build" "$SITE/demo-assets" "$SITE/landing/fonts" "$SITE/landing/approved" | grep -v "^$ROOT/public/" || true)"
[ -z "$ESC" ] || { echo "ABORT: symlink escape: $ESC" >&2; exit 1; }
python3 -m http.server "$PORT" --bind 127.0.0.1 --directory "$SITE" >/dev/null 2>&1 & SERVER_PID=$!
FIRST="$(jq -r 'keys[0]' "$TMP/jobs.json")"
for _ in $(seq 1 50); do curl -sf -o /dev/null "$BASE/cap/$FIRST.html" && break; sleep 0.2; done
cat > "$TMP/cap.mjs" <<'JS'
import { readFileSync, writeFileSync } from 'node:fs';
const [tmp, base, dbg] = process.argv.slice(2);
const jobs = JSON.parse(readFileSync(`${tmp}/jobs.json`, 'utf8'));
const { webSocketDebuggerUrl } = await (await fetch(`http://127.0.0.1:${dbg}/json/version`)).json();
const ws = new WebSocket(webSocketDebuggerUrl);
await new Promise((ok, err) => { ws.onopen = ok; ws.onerror = err; });
let id = 0; const waiting = new Map();
ws.onmessage = ({ data }) => { const m = JSON.parse(data); if (waiting.has(m.id)) { waiting.get(m.id)(m); waiting.delete(m.id); } };
const call = (method, params = {}, sessionId) => new Promise((ok, err) => {
  const i = ++id;
  const t = setTimeout(() => waiting.has(i) && (waiting.delete(i), err(new Error(method + ': timeout'))), 30000);
  t.unref?.();
  waiting.set(i, m => { clearTimeout(t); m.error ? err(new Error(method + ': ' + JSON.stringify(m.error))) : ok(m.result ?? {}); });
  ws.send(JSON.stringify({ id: i, method, params, ...(sessionId ? { sessionId } : {}) }));
  setTimeout(() => waiting.has(i) && (waiting.delete(i), err(new Error(method + ': timeout'))), 30000);
});
const sleep = ms => new Promise(r => setTimeout(r, ms));
const probe = F => `((F) => { const faces = [...document.fonts].filter(f => f.family === F).map(f => f.status); const sheets = [...document.styleSheets].map(s => { try { return { href: s.href, rules: s.cssRules.length }; } catch (e) { return { href: s.href, rules: -1 }; } }); const eager = [...document.images].filter(i => (i.loading || 'eager') !== 'lazy'); return { innerWidth: window.innerWidth, innerHeight: window.innerHeight, dpr: window.devicePixelRatio, fontsStatus: document.fonts.status, loadedFaces: faces, sheets, eagerTotal: eager.length, eagerOk: eager.filter(i => i.complete && i.naturalWidth > 0).length, broken: [...document.images].filter(i => i.complete && i.naturalWidth === 0).map(i => (i.currentSrc || i.src).split('/').slice(-1)[0]) }; })(${JSON.stringify(F)})`;
const verify = {};
for (const [variant, job] of Object.entries(jobs)) {
  const { targetId } = await call('Target.createTarget', { url: 'about:blank' });
  const { sessionId: s } = await call('Target.attachToTarget', { targetId, flatten: true });
  try {
    await call('Page.enable', {}, s);
    await call('Emulation.setDeviceMetricsOverride', { width: 390, height: 640, deviceScaleFactor: 2, mobile: true }, s);
    await call('Page.navigate', { url: `${base}/cap/${variant}.html` }, s);
    let last = null;
    for (let i = 0; i < 60; i++) {
      const v = (await call('Runtime.evaluate', { expression: probe(job.family), returnByValue: true }, s)).result.value;
      if (v.innerWidth === 390 && v.innerHeight === 640 && v.dpr === 2 && v.fontsStatus === 'loaded'
        && v.loadedFaces.includes('loaded') && v.eagerTotal > 0 && v.eagerOk === v.eagerTotal && v.broken.length === 0
        && v.sheets.every(x => !x.href || x.rules > 0)
        && v.sheets.some(x => (x.href || '').split('/').pop().startsWith(variant + '-'))) { last = v; break; }
      await sleep(500);
    }
    if (!last) throw new Error(variant + ': DOM verification failed');
    const { data } = await call('Page.captureScreenshot', { format: 'png' }, s);
    writeFileSync(`${tmp}/${variant}.png`, Buffer.from(data, 'base64'));
    verify[variant] = last;
    console.log(`${variant}: 390x640 dpr2 font=${job.family} eager=${last.eagerOk}/${last.eagerTotal} broken=0`);
  } finally { await call('Target.closeTarget', { targetId }); }
}
writeFileSync(`${tmp}/verify.json`, JSON.stringify(verify, null, 1));
ws.close();
console.log('verified ' + Object.keys(verify).length + ' variants');
JS
DBG_PORT="$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])')"
chromium --headless --no-first-run --disable-gpu --disable-dev-shm-usage --hide-scrollbars \
  --user-data-dir="$TMP/profile" --remote-debugging-port="$DBG_PORT" about:blank >/dev/null 2>&1 & CHROME_PID=$!
for _ in $(seq 1 50); do curl -sf -o /dev/null "http://127.0.0.1:${DBG_PORT}/json/version" && break; sleep 0.2; done
node "$TMP/cap.mjs" "$TMP" "$BASE" "$DBG_PORT"
python3 -c "from PIL import Image; [(_ for _ in ()).throw(AssertionError(f)) for f in __import__('glob').glob('$TMP/*.png') if Image.open(f).size != (780, 1280)]; print('png sizes ok')"
mkdir -p "$OUT"
for vv in $(jq -r 'keys[]' "$TMP/jobs.json"); do
  cwebp -q 80 -m 6 -sharp_yuv "$TMP/$vv.png" -o "$OUT/$vv.webp" >/dev/null
  cwebp -q 78 -m 6 -resize 195 0 "$TMP/$vv.png" -o "$OUT/$vv-thumb.webp" >/dev/null
done
python3 - "$TMP/jobs.json" "$TMP/verify.json" "$OUT" "$MANIFEST" <<'PY'
import hashlib, json, os, subprocess, sys
from PIL import Image
jobs, verify, out, manifest = json.load(open(sys.argv[1])), json.load(open(sys.argv[2])), sys.argv[3], sys.argv[4]
files = {}
for v in sorted(jobs):
    for n, e in ((f"{v}.webp", (780, 1280)), (f"{v}-thumb.webp", (195, 320))):
        p, im = f"{out}/{n}", Image.open(f"{out}/{n}")
        assert im.size == e, (n, im.size)
        files[n] = {"variant": v, "size": list(e), "sha256": hashlib.sha256(open(p, 'rb').read()).hexdigest(), "bytes": os.path.getsize(p)}
prov = {"origin": "Synthetic Avlu Mutfak + ThemeDemoMenu via real public.menu Blade (visitor payload). "
        "Staging symlinks only build/demo-assets/landing-fonts/landing-approved; stock http.server on 127.0.0.1; "
        "Chromium CDP pinned 390x640 DSF2; cwebp encode. No tenant data, DB writes, or routes.",
    "business": {"name": "Avlu Mutfak", "slug": "avlu", "logo_url": None, "cover_url": "/landing/approved/coffee.webp"},
    "verification": {v: {"innerWidth": d["innerWidth"], "innerHeight": d["innerHeight"], "dpr": d["dpr"],
        "fontsStatus": d["fontsStatus"], "loadedFaces": d["loadedFaces"], "eager": [d["eagerOk"], d["eagerTotal"]],
        "variantSheetRules": [s["rules"] for s in d["sheets"] if (s["href"] or "").split("/")[-1].startswith(v + "-")],
        "broken": d["broken"]} for v, d in sorted(verify.items())},
    "encode": "cwebp 1.6.0: feature '-q 80 -m 6 -sharp_yuv' 780x1280; thumb '-q 78 -m 6 -resize 195 0' 195x320.",
    "build_pin": {"manifest_sha256": hashlib.sha256(open(manifest, 'rb').read()).hexdigest(),
        "chromium": subprocess.run(["chromium", "--version"], capture_output=True, text=True).stdout.strip(), "public_hot": False},
    "renderer": jobs, "files": files}
open(f"{out}/provenance.json", "w").write(json.dumps(prov, indent=2, ensure_ascii=False) + "\n")
print(f"wrote {len(files)} files + provenance.json")
PY
ls "$OUT" | sort | tr '\n' ' '; echo
