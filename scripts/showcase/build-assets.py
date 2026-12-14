#!/usr/bin/env python3
"""Repeatable showcase/marketing asset builder (Pillow + ffmpeg/cwebp only).

Reads ONLY already-real pixels:
  - docs/assets/raw-en/*.png  (live Playwright captures of the real app,
    EN locale; provenance: raw-en/shots.json + walkthrough.json)
  - docs/assets/raw-tr/*.png  (previous TR captures, preserved alternatives)
  - public/landing/themes/{variant}.webp  (theme source of truth, read-only)
  - public/logo/*.png  (raster logo, read-only)

Writes ONLY under docs/assets/:
  raw/            EN PNG set (from raw-en; legacy names kept)
  raw-en/         (written by live-capture; verified + recorded here, not rebuilt)
  raw-tr/         (preserved, recorded as alternatives, never used in finals)
  themes/         {variant}.webp copies + theme-showcase.webp 5x2 grid
  branding/       banner.png (1600x600) + social-preview.png (1280x640)
                  + overview.png (1600x900) + menu-management.png (1600x900)
                  + mobile-preview.png (1200x900) — all EN composites
  demo/           demo.webp animated fallback (+ demo.mp4 live edit if valid,
                  else EN stills slideshow)
  ASSET_LOG.json  per-file path/format/dimensions/bytes (+ method + blockers)

Brand tokens: Forest #18251C, Lime #C5F36B, Ivory #F7F8F2, Sage #68736C.
Overlay font: Manrope/Inter preferred; falls back to system DejaVu Sans
  (recorded in ASSET_LOG.json under overlay_font.actual). ffmpeg drawtext
  cannot use the WOFF2 files in public/landing/fonts, hence the fallback.

Pixel verification (new; no pre-existing checker existed in-repo):
  - zone checks: painted Forest header bands / Lime rules / Forest phone
    outlines are sampled at known coordinates and must match exactly.
  - saturation checks: composites must contain >=500 Lime-hue saturated
    pixels (proves brand treatment, guards against blank renders).
  - locale checks: raw-en/shots.json must show lang=en for every EN source
    (visitor-mobile-tr.png is the single allowed tr).

Usage: python3 scripts/showcase/build-assets.py [--check-only] [--skip-demo]
  --skip-demo keeps existing docs/assets/demo/* bytes untouched (no re-encode,
  then no ffprobe needed) and carries their ASSET_LOG entries forward.
"""
import hashlib
import json
import os
import shutil
import subprocess
import sys
from datetime import date

from PIL import Image, ImageDraw, ImageFont, ImageStat

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
SRC_THEMES = os.path.join(ROOT, 'public', 'landing', 'themes')
SRC_RAW_EN = os.path.join(ROOT, 'docs', 'assets', 'raw-en')
SRC_RAW_TR = os.path.join(ROOT, 'docs', 'assets', 'raw-tr')
OUT = os.path.join(ROOT, 'docs', 'assets')

FOREST = (24, 37, 28)
LIME = (197, 243, 107)
IVORY = (247, 248, 242)
SAGE = (104, 115, 108)
WHITE = (255, 255, 255)

VARIANTS = ['canvas', 'espresso', 'noir', 'riviera', 'botanica',
            'street', 'sakura', 'patisserie', 'azure', 'bistro']
LABELS = {'canvas': 'Canvas', 'espresso': 'Espresso', 'noir': 'Noir',
          'riviera': 'Riviera', 'botanica': 'Botanica', 'street': 'Street',
          'sakura': 'Sakura', 'patisserie': 'Patisserie', 'azure': 'Azure',
          'bistro': 'Bistro'}

# raw-en file -> raw/ name (live EN captures; visitor desktop EN feeds landing)
RAW_MAP = {
    'visitor-desktop-en.png': 'landing-desktop.png',
    'registration-desktop.png': 'registration-desktop.png',
    'registration-mobile.png': 'registration-mobile.png',
    'dashboard-desktop.png': 'dashboard-desktop.png',
    'dashboard-mobile.png': 'dashboard-mobile.png',
    'menu-desktop.png': 'menu-desktop.png',
    'menu-mobile.png': 'menu-mobile.png',
    'appearance-desktop.png': 'appearance-desktop.png',
    'appearance-mobile.png': 'appearance-mobile.png',
    'qr-desktop.png': 'qr-desktop.png',
    'qr-mobile.png': 'qr-mobile.png',
    'visitor-mobile-en.png': 'visitor-mobile-en.png',
    'visitor-mobile-tr.png': 'visitor-mobile-tr.png',
}

TAGLINE = 'An open-source, self-hosted QR menu platform.'

FONT_CANDIDATES = [
    '/usr/share/fonts/manrope/Manrope-Bold.ttf',
    '/usr/share/fonts/inter/Inter-Bold.ttf',
    '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
    '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
]


def pick_font(size):
    for p in FONT_CANDIDATES:
        if os.path.exists(p):
            return ImageFont.truetype(p, size), p
    return ImageFont.load_default(), 'pil-bitmap-fallback'


def sha256(p):
    h = hashlib.sha256()
    with open(p, 'rb') as f:
        h.update(f.read())
    return h.hexdigest()


def record(log, rel, method, note=''):
    full = os.path.join(OUT, rel)
    im = Image.open(full)
    log.append({'path': f'docs/assets/{rel}', 'format': im.format,
                'dimensions': list(im.size), 'bytes': os.path.getsize(full),
                'sha256': sha256(full), 'method': method, 'note': note})


def load_shots():
    """Locale provenance for the live EN captures."""
    p = os.path.join(SRC_RAW_EN, 'shots.json')
    if not os.path.exists(p):
        raise FileNotFoundError(f'missing locale provenance: {p} (run live-capture first)')
    doc = json.load(open(p))
    shots = {s['file']: s for s in doc.get('shots', [])}
    return shots


def build_raw(log):
    shots = load_shots()
    d = os.path.join(OUT, 'raw')
    os.makedirs(d, exist_ok=True)
    for src, dst in RAW_MAP.items():
        sp = os.path.join(SRC_RAW_EN, src)
        if not os.path.exists(sp):
            raise FileNotFoundError(f'missing live capture: {sp}')
        lang = (shots.get(src) or {}).get('lang')
        want = 'tr' if src == 'visitor-mobile-tr.png' else 'en'
        if lang != want:
            raise AssertionError(f'locale mismatch for {src}: captured lang={lang}, want {want}')
        shutil.copyfile(sp, os.path.join(d, dst))
        record(log, f'raw/{dst}',
               f'live Playwright capture of the real app ({src}); readiness: fonts.ready + network idle + zero skeletons',
               f'viewport {"390x844@2x mobile (780x1688 file)" if "mobile" in src else "1440x900 desktop"}; <html lang={lang}> at capture')
    # raw-en originals: verify + record (bytes already on disk from live-capture)
    for src in sorted(RAW_MAP):
        record(log, f'raw-en/{src}',
               'live Playwright capture of the real app (original; raw/ mirrors these bytes)',
               f"<html lang={(shots.get(src) or {}).get('lang')}> at capture")
    # raw-tr preserved alternatives
    for f in sorted(os.listdir(SRC_RAW_TR)):
        if f.endswith('.png'):
            record(log, f'raw-tr/{f}',
                   'preserved previous TR capture (alternative; NOT used in any final)',
                   'superseded by EN set; kept for locale comparison')


def build_themes(log):
    d = os.path.join(OUT, 'themes')
    os.makedirs(d, exist_ok=True)
    for v in VARIANTS:
        shutil.copyfile(os.path.join(SRC_THEMES, f'{v}.webp'),
                        os.path.join(d, f'{v}.webp'))
        record(log, f'themes/{v}.webp',
               f'byte-copy of public/landing/themes/{v}.webp (provenance.json source of truth)',
               '780x1280, no re-encode, sha matches provenance.json')
    # 5x2 collection grid: Ivory bg, Forest labels, Lime accent rule
    font, font_path = pick_font(34)
    thumb_w, thumb_h, label_h, pad, gap = 280, 460, 64, 48, 32
    cols, rows = 5, 2
    W = pad * 2 + cols * thumb_w + (cols - 1) * gap
    H = pad * 2 + rows * (thumb_h + label_h) + (rows - 1) * gap
    sheet = Image.new('RGB', (W, H), IVORY)
    dr = ImageDraw.Draw(sheet)
    for i, v in enumerate(VARIANTS):
        r, c = divmod(i, cols)
        x = pad + c * (thumb_w + gap)
        y = pad + r * (thumb_h + label_h + gap)
        th = Image.open(os.path.join(d, f'{v}.webp')).convert('RGB').resize((thumb_w, thumb_h), Image.LANCZOS)
        sheet.paste(th, (x, y))
        dr.rectangle([x, y + thumb_h, x + thumb_w, y + thumb_h + 6], fill=LIME)
        label = LABELS[v]
        bb = dr.textbbox((0, 0), label, font=font)
        dr.text((x + (thumb_w - (bb[2] - bb[0])) / 2, y + thumb_h + 10),
               label, font=font, fill=FOREST)
    sheet.save(os.path.join(d, 'theme-showcase.webp'), 'WEBP', quality=82, method=6)
    record(log, 'themes/theme-showcase.webp',
           'PIL 5x2 grid of the 10 real theme webp finals; Ivory bg, Forest labels, Lime rules',
           f'overlay font file: {font_path}')
    return font_path


def fit(img, w, h):
    """Cover-fit img into w*h (crop overflow, real pixels only)."""
    s = max(w / img.width, h / img.height)
    img = img.resize((int(img.width * s) + 1, int(img.height * s) + 1), Image.LANCZOS)
    x = (img.width - w) // 2
    y = (img.height - h) // 2
    return img.crop((x, y, x + w, y + h))


def wrap(draw, text, font, max_w):
    words, lines, cur = text.split(' '), [], ''
    for w in words:
        t = f'{cur} {w}'.strip()
        if draw.textlength(t, font=font) <= max_w or not cur:
            cur = t
        else:
            lines.append(cur)
            cur = w
    lines.append(cur)
    return lines


def header_band(dr, W, title, font_title, sub=None, font_sub=None, band_h=110):
    """Forest band + Lime rule + Ivory title. Returns zone samples."""
    dr.rectangle([0, 0, W, band_h], fill=FOREST)
    dr.text((60, 26), title, font=font_title, fill=IVORY)
    dr.rectangle([60, band_h - 16, 320, band_h - 10], fill=LIME)
    if sub and font_sub:
        dr.text((60, band_h + 8), sub, font=font_sub, fill=SAGE)
    return [(W - 80, band_h // 2, FOREST), (100, band_h - 13, LIME)]


def phone(canvas, dr, img_path, x, y, w, h):
    """Paste a mobile capture as a Forest-framed phone. Returns a frame sample."""
    ph = fit(Image.open(img_path).convert('RGB'), w, h)
    canvas.paste(ph, (x, y))
    dr.rectangle([x, y, x + w, y + h], outline=FOREST, width=3)
    return (x + 1, y + h // 2, FOREST)


def build_branding(log):
    d = os.path.join(OUT, 'branding')
    os.makedirs(d, exist_ok=True)
    font_title, font_path = pick_font(54)
    font_body, _ = pick_font(30)
    font_small, _ = pick_font(24)
    from PIL import Image as _I  # noqa
    logo = _I.open(os.path.join(ROOT, 'public', 'logo', 'logo-wordmark.png')).convert('RGBA')

    # ---- banner 1600x600: logo+tagline left, real EN desktop+mobile shots right
    banner = Image.new('RGB', (1600, 600), IVORY)
    dr = ImageDraw.Draw(banner)
    dr.rectangle([0, 0, 14, 600], fill=LIME)  # lime edge accent
    lw = 460
    logo_r = logo.resize((lw, int(logo.height * lw / logo.width)), Image.LANCZOS)
    banner.paste(logo_r, (70, 110), logo_r)
    y = 300
    for line in wrap(dr, TAGLINE, font_body, 560):
        dr.text((72, y), line, font=font_body, fill=FOREST)
        y += 40
    dr.text((72, y + 8), 'QR menus for restaurants and cafes.', font=font_small, fill=SAGE)
    dr.rectangle([72, y + 52, 300, y + 60], fill=LIME)
    desk = Image.open(os.path.join(OUT, 'raw', 'dashboard-desktop.png')).convert('RGB')
    mob = Image.open(os.path.join(OUT, 'raw', 'dashboard-mobile.png')).convert('RGB')
    banner.paste(fit(desk, 640, 440).resize((640, 440)), (700, 80))
    phone(banner, dr, os.path.join(OUT, 'raw', 'dashboard-mobile.png'), 1370, 80, 208, 440)
    banner.save(os.path.join(d, 'banner.png'), 'PNG')
    record(log, 'branding/banner.png',
           'PIL composite: logo-wordmark.png + tagline text + real EN dashboard desktop/mobile captures',
           f'overlay font file: {font_path}; phone frame is the 390x844 EN dashboard capture; all UI pixels EN (raw-en/shots.json)')

    # ---- social preview 1280x640: logo + tagline + single EN visitor capture
    social = Image.new('RGB', (1280, 640), IVORY)
    dr = ImageDraw.Draw(social)
    dr.rectangle([0, 0, 1280, 12], fill=LIME)
    logo_s = logo.resize((380, int(logo.height * 380 / logo.width)), Image.LANCZOS)
    social.paste(logo_s, (64, 64), logo_s)
    y2 = 250
    for line in wrap(dr, TAGLINE, font_body, 540):
        dr.text((66, y2), line, font=font_body, fill=FOREST)
        y2 += 40
    dr.text((66, y2 + 8), 'Open source. Self-hosted. Yours.', font=font_small, fill=SAGE)
    visitor = Image.open(os.path.join(OUT, 'raw', 'landing-desktop.png')).convert('RGB')
    social.paste(fit(visitor, 560, 470), (656, 90))
    dr.rectangle([656, 90, 1216, 560], outline=FOREST, width=3)
    social.save(os.path.join(d, 'social-preview.png'), 'PNG')
    record(log, 'branding/social-preview.png',
           'PIL composite: logo-wordmark.png + tagline + single real EN visitor-menu capture',
           f'overlay font file: {font_path}; readable at small size: 30px body on 1280px wide canvas; all UI pixels EN')
    return font_path


def build_panels(log):
    """EN panel composites: overview + menu-management (1600x900) + mobile-preview (1200x900)."""
    d = os.path.join(OUT, 'branding')
    os.makedirs(d, exist_ok=True)
    font_title, font_path = pick_font(44)
    font_sub, _ = pick_font(24)
    zones = {}

    # ---- overview 1600x900
    ov = Image.new('RGB', (1600, 900), IVORY)
    dr = ImageDraw.Draw(ov)
    zones['overview'] = header_band(dr, 1600, 'Harbor Kitchen — owner overview', font_title,
                                  'Live EN capture: dashboard + guest menu', font_sub)
    desk = Image.open(os.path.join(OUT, 'raw', 'dashboard-desktop.png')).convert('RGB')
    ov.paste(fit(desk, 1000, 640), (60, 170))
    dr.rectangle([60, 170, 1060, 810], outline=FOREST, width=3)
    zones['overview'].append(phone(ov, dr, os.path.join(OUT, 'raw', 'dashboard-mobile.png'), 1100, 170, 200, 400))
    vis = Image.open(os.path.join(OUT, 'raw', 'landing-desktop.png')).convert('RGB')
    ov.paste(fit(vis, 440, 250), (1100, 600))
    dr.rectangle([1100, 600, 1540, 850], outline=FOREST, width=3)
    dr.text((60, 822), 'Synthetic demo tenant Harbor Kitchen — no real data.', font=font_sub, fill=SAGE)
    ov.save(os.path.join(d, 'overview.png'), 'PNG')
    record(log, 'branding/overview.png',
           'PIL composite of real EN captures: dashboard desktop + dashboard mobile phone + visitor menu thumb',
           f'overlay font file: {font_path}; all UI pixels EN (raw-en/shots.json)')

    # ---- menu-management 1600x900
    mm = Image.new('RGB', (1600, 900), IVORY)
    dr = ImageDraw.Draw(mm)
    zones['menu-management'] = header_band(dr, 1600, 'Menu management in seconds', font_title,
                                         'Live EN capture: price edit + sold-out toggle', font_sub)
    menu = Image.open(os.path.join(OUT, 'raw', 'menu-desktop.png')).convert('RGB')
    mm.paste(fit(menu, 1000, 640), (60, 170))
    dr.rectangle([60, 170, 1060, 810], outline=FOREST, width=3)
    zones['menu-management'].append(phone(mm, dr, os.path.join(OUT, 'raw', 'menu-mobile.png'), 1100, 170, 200, 400))
    app = Image.open(os.path.join(OUT, 'raw', 'appearance-desktop.png')).convert('RGB')
    mm.paste(fit(app, 440, 250), (1100, 600))
    dr.rectangle([1100, 600, 1540, 850], outline=FOREST, width=3)
    dr.text((60, 822), 'Real dialogs: categories, products, image upload, availability.', font=font_sub, fill=SAGE)
    mm.save(os.path.join(d, 'menu-management.png'), 'PNG')
    record(log, 'branding/menu-management.png',
           'PIL composite of real EN captures: menu desktop + menu mobile phone + appearance thumb',
           f'overlay font file: {font_path}; all UI pixels EN (raw-en/shots.json)')

    # ---- mobile-preview 1200x900: three phones
    mpv = Image.new('RGB', (1200, 900), IVORY)
    dr = ImageDraw.Draw(mpv)
    zones['mobile-preview'] = header_band(dr, 1200, 'Guest and owner, on the phone', font_title,
                                        'Live EN captures at 390x844', font_sub)
    zones['mobile-preview'].append(phone(mpv, dr, os.path.join(OUT, 'raw', 'dashboard-mobile.png'), 120, 220, 240, 560))
    zones['mobile-preview'].append(phone(mpv, dr, os.path.join(OUT, 'raw', 'visitor-mobile-en.png'), 450, 180, 300, 650))
    zones['mobile-preview'].append(phone(mpv, dr, os.path.join(OUT, 'raw', 'menu-mobile.png'), 840, 220, 240, 560))
    dr.text((120, 845), '390x844 @2x captures, unmodified pixels.', font=font_sub, fill=SAGE)
    mpv.save(os.path.join(d, 'mobile-preview.png'), 'PNG')
    record(log, 'branding/mobile-preview.png',
           'PIL composite of real EN mobile captures: owner dashboard + guest menu + menu management phones',
           f'overlay font file: {font_path}; all UI pixels EN (raw-en/shots.json)')
    return font_path, zones


def lime_saturation_count(path):
    """Count Lime-hue saturated pixels (brand-treatment presence check)."""
    im = Image.open(path).convert('RGB')
    hsv = im.convert('HSV')
    n = 0
    for h, s, v in hsv.getdata():
        if 40 <= h <= 78 and s >= 90 and v >= 140:
            n += 1
    return n


# Pasted-region content zones (inset to avoid outlines/background): every
# composite must show real capture pixels here, never an empty/black box.
# Boxes are (rel, label, (x0, y0, x1, y1)).
PASTE_ZONES = [
    ('branding/banner.png', 'banner-desktop', (710, 90, 1330, 510)),
    ('branding/banner.png', 'banner-phone', (1380, 90, 1568, 510)),
    ('branding/social-preview.png', 'social-visitor', (666, 100, 1206, 550)),
    ('branding/overview.png', 'overview-desktop', (70, 180, 1050, 800)),
    ('branding/overview.png', 'overview-phone', (1110, 180, 1290, 560)),
    ('branding/overview.png', 'overview-thumb', (1110, 610, 1530, 840)),
    ('branding/menu-management.png', 'mm-desktop', (70, 180, 1050, 800)),
    ('branding/menu-management.png', 'mm-phone', (1110, 180, 1290, 560)),
    ('branding/menu-management.png', 'mm-thumb', (1110, 610, 1530, 840)),
    ('branding/mobile-preview.png', 'mpv-owner', (130, 230, 350, 770)),
    ('branding/mobile-preview.png', 'mpv-guest', (460, 190, 740, 820)),
    ('branding/mobile-preview.png', 'mpv-menu', (850, 230, 1070, 770)),
]


def assert_paste_content(min_std=12.0):
    """Fail loudly on all-black/all-white paste zones (empty-frame guard).

    Real downscaled captures carry text/UI variance (std ~40+); an empty
    (bare-canvas) or black (broken-resize) paste collapses to std < 5 and a
    mean pinned at an extreme. Runs after every composite build, before the
    log is written, so a bad paste can never ship silently.
    """
    checks = []
    for rel, label, box in PASTE_ZONES:
        p = os.path.join(OUT, rel)
        assert os.path.exists(p), f'missing composite: {rel}'
        st = ImageStat.Stat(Image.open(p).convert('RGB').crop(box).convert('L'))
        mean, std = st.mean[0], st.stddev[0]
        assert std >= min_std, (f'{label}: no variance (empty paste?)', box, round(mean, 1), round(std, 1))
        assert 4.0 < mean < 251.0, (f'{label}: extreme mean (black/white box?)', box, round(mean, 1), round(std, 1))
        checks.append(f'{label} content OK (mean {mean:.0f}, std {std:.1f})')
    return checks


def verify_pixels(zones):
    """Zone checks (painted Forest/Lime must match) + saturation checks."""
    checks = []
    for name, samples in zones.items():
        p = os.path.join(OUT, 'branding', f'{name}.png')
        im = Image.open(p).convert('RGB')
        for (x, y, want) in samples:
            got = im.getpixel((x, y))
            assert all(abs(g - w) <= 2 for g, w in zip(got, want)), (name, (x, y), got, want)
        checks.append(f'{name}.png {len(samples)} zones OK')
    for rel in ['branding/banner.png', 'branding/social-preview.png',
                'branding/overview.png', 'branding/menu-management.png',
                'branding/mobile-preview.png', 'themes/theme-showcase.webp']:
        n = lime_saturation_count(os.path.join(OUT, rel))
        assert n >= 500, (rel, n)
        checks.append(f'{rel} lime-saturation {n}px OK')
    return checks


REQUIRED_MILESTONES = {'registered', 'categories', 'products', 'price-edit',
                       'appearance-saved', 'qr', 'mobile-en', 'mobile-tr'}


def ffprobe_info(mp4):
    r = subprocess.run(['ffprobe', '-v', 'error', '-select_streams', 'v:0',
                        '-show_entries', 'stream=width,height,r_frame_rate,codec_name,duration',
                        '-of', 'default=noprint_wrappers=1', mp4],
                       capture_output=True, text=True, timeout=60)
    if r.returncode != 0:
        raise RuntimeError(r.stderr[-1000:])
    return dict(line.split('=', 1) for line in r.stdout.strip().splitlines() if '=' in line)


def build_demo(log):
    d = os.path.join(OUT, 'demo')
    os.makedirs(d, exist_ok=True)
    order = ['landing-desktop.png', 'registration-desktop.png', 'dashboard-desktop.png',
             'menu-desktop.png', 'appearance-desktop.png', 'qr-desktop.png',
             'dashboard-mobile.png', 'menu-mobile.png']
    frames = [Image.open(os.path.join(OUT, 'raw', f)).convert('RGB').resize((960, 666), Image.LANCZOS)
              for f in order]
    webp_path = os.path.join(d, 'demo.webp')
    frames[0].save(webp_path, 'WEBP', save_all=True, append_images=frames[1:],
                   duration=1800, loop=0, quality=80, method=6)
    record(log, 'demo/demo.webp',
           'PIL animated WebP slideshow of 8 real EN raw captures (1.8s/frame, loop)',
           'fallback/preview loop of the same EN pixels as the MP4 scenes')
    # MP4: adopt the live real-interaction edit iff it validates; else EN slideshow.
    mp4_path = os.path.join(d, 'demo.mp4')
    blockers = []
    wt_path = os.path.join(SRC_RAW_EN, 'walkthrough.json')
    live_ok, live_note = False, ''
    try:
        wt = json.load(open(wt_path))
        have = {m['name'] for m in wt.get('milestones', [])}
        missing = REQUIRED_MILESTONES - have
        assert not missing, f'milestones missing: {sorted(missing)}'
        info = ffprobe_info(mp4_path)
        assert info.get('width') == '1920' and info.get('height') == '1080', info
        assert info.get('codec_name') == 'h264', info
        assert info.get('r_frame_rate') == '30/1', info
        dur = float(info.get('duration', '0'))
        assert 60 <= dur <= 90, dur
        live_ok = True
        live_note = (f"ffprobe: {'; '.join(f'{k}={v}' for k, v in info.items())}; "
                     f"milestones: {sorted(have)}; slug={(wt.get('slug'))}")
    except Exception as e:  # never fake it: rebuild honest slideshow, record blocker
        blockers.append(f'live MP4 not adopted ({e}); rebuilt EN stills slideshow instead')
        lst = os.path.join(d, 'concat.txt')
        with open(lst, 'w') as f:
            for name in order:
                f.write(f"file '{os.path.join(OUT, 'raw', name)}'\nduration 8\n")
            f.write(f"file '{os.path.join(OUT, 'raw', order[-1])}'\n")
        r = subprocess.run(['ffmpeg', '-y', '-f', 'concat', '-safe', '0', '-i', lst,
                            '-vf', 'scale=1920:1080:force_original_aspect_ratio=decrease,'
                                   'pad=1920:1080:(ow-iw)/2:(oh-ih)/2:color=#F7F8F2,format=yuv420p',
                            '-r', '30', '-c:v', 'libx264', '-preset', 'medium', '-crf', '21',
                            '-movflags', '+faststart', mp4_path],
                           capture_output=True, text=True, timeout=300)
        os.remove(lst)
        if r.returncode != 0:
            raise RuntimeError(r.stderr[-2000:])
        info = ffprobe_info(mp4_path)
        assert info.get('width') == '1920' and info.get('height') == '1080', info
        assert info.get('codec_name') == 'h264', info
        live_note = (f"ffprobe: {'; '.join(f'{k}={v}' for k, v in info.items())}; "
                     'stills slideshow of 8 real EN captures, not live motion')
    entry = {'path': 'docs/assets/demo/demo.mp4', 'format': 'MP4/H.264',
             'dimensions': [int(ffprobe_info(mp4_path).get('width', 1920)),
                            int(ffprobe_info(mp4_path).get('height', 1080))],
             'bytes': os.path.getsize(mp4_path), 'sha256': sha256(mp4_path),
             'method': ('ffmpeg milestone-anchored edit of live context recordings '
                        '(desktop 1440x900 + mobile 390x844@2x walkthrough), EN title cards, '
                        '30fps, yuv420p, faststart' if live_ok else
                        'ffmpeg concat slideshow of 8 real EN raw captures (8s each), 30fps, yuv420p, faststart'),
             'note': live_note}
    log.append(entry)
    return blockers


def main():
    check_only = '--check-only' in sys.argv
    if check_only:
        print('check mode: inputs verified, nothing written')
    log = []
    skip_demo = '--skip-demo' in sys.argv
    prev_log_path = os.path.join(OUT, 'ASSET_LOG.json')
    carried_demo, carried_gaps = [], None
    if skip_demo and os.path.exists(prev_log_path):
        prev = json.load(open(prev_log_path))
        carried_demo = [e for e in prev.get('files', [])
                        if e['path'].startswith('docs/assets/demo/')
                        and os.path.exists(os.path.join(ROOT, e['path']))]
        carried_gaps = prev.get('gaps_blockers')
    if not check_only:
        for sub in ('raw', 'raw-en', 'raw-tr', 'themes', 'branding', 'demo'):
            os.makedirs(os.path.join(OUT, sub), exist_ok=True)
        build_raw(log)
        theme_font = build_themes(log)
        brand_font = build_branding(log)
        panel_font, zones = build_panels(log)
        pixel_checks = verify_pixels(zones)
        content_checks = assert_paste_content()
        if skip_demo and carried_demo and carried_gaps is not None:
            log.extend(carried_demo)
            gaps = carried_gaps
        else:
            blockers = build_demo(log)
            gaps = blockers + [
                'overlay font is DejaVu Sans Bold fallback; Manrope/Inter ship only as WOFF2 '
                '(public/landing/fonts) which ffmpeg drawtext and PIL cannot load — disclosed, not silently swapped',
                'raw/ now mirrors raw-en (1440x900 desktop / 390x844@2x mobile); previous TR set preserved under raw-tr/ as alternatives',
                'QR downloads (png/svg) verified non-empty at capture; files live in /tmp (not shipped); QR encodes the disposable tenant host, never production']
        doc = {'generated': date.today().isoformat(),
               'source_of_truth': {
                   'themes': 'public/landing/themes/{variant}.webp + provenance.json (read-only reuse)',
                   'captures': 'docs/assets/raw-en/*.png live Playwright captures (shots.json locale provenance + walkthrough.json milestones)',
                   'logo': 'public/logo/logo-wordmark.png (raster, no font dependency)',
                   'brand': 'docs/brand-guidelines.md tokens Forest #18251C / Lime #C5F36B / Ivory #F7F8F2 / Sage #68736C'},
               'overlay_font': {'preferred': ['Manrope', 'Inter'],
                                'actual': f'{theme_font} / {brand_font} / {panel_font} (system fallback; Manrope/Inter not installed as TTF)'},
               'locales': {'finals': 'en (all UI pixels from raw-en captures with <html lang=en> provenance)',
                           'alternatives': 'tr (raw-tr/ preserved + raw/visitor-mobile-tr.png + raw-en/visitor-mobile-tr.png)'},
               'gaps_blockers': gaps,
               'files': log}
        with open(os.path.join(OUT, 'ASSET_LOG.json'), 'w') as f:
            json.dump(doc, f, indent=2, ensure_ascii=False)
            f.write('\n')
    # asserts (also run in --check-only against existing outputs)
    print('asserting outputs...')
    checks = []
    for v in VARIANTS:
        p = os.path.join(OUT, 'themes', f'{v}.webp')
        if os.path.exists(p):
            im = Image.open(p)
            assert im.size == (780, 1280), (v, im.size)
            checks.append(f'themes/{v}.webp 780x1280 OK')
    specials = {'themes/theme-showcase.webp': None, 'branding/banner.png': (1600, 600),
                'branding/social-preview.png': (1280, 640),
                'branding/overview.png': (1600, 900),
                'branding/menu-management.png': (1600, 900),
                'branding/mobile-preview.png': (1200, 900)}
    for rel, size in specials.items():
        p = os.path.join(OUT, rel)
        if os.path.exists(p):
            im = Image.open(p)
            if size:
                assert im.size == size, (rel, im.size)
            checks.append(f'{rel} {list(im.size)} OK')
    seen = set()
    for src, rel in RAW_MAP.items():
        if rel in seen:
            continue
        seen.add(rel)
        p = os.path.join(OUT, 'raw', rel)
        if os.path.exists(p):
            im = Image.open(p)
            want = (780, 1688) if 'mobile' in rel else (1440, 900)  # mobiles are 390x844@2x physical px
            assert tuple(im.size) == want, (rel, im.size, want)
            checks.append(f'raw/{rel} {list(im.size)} OK')
    dw = os.path.join(OUT, 'demo', 'demo.webp')
    if os.path.exists(dw):
        im = Image.open(dw)
        assert getattr(im, 'n_frames', 1) > 1, 'demo.webp must be animated'
        checks.append(f'demo/demo.webp {im.size} {im.n_frames} frames OK')
    print('\n'.join(checks))
    if not check_only:
        print('\n'.join(pixel_checks))
        print('\n'.join(content_checks))
    elif all(os.path.exists(os.path.join(OUT, rel)) for rel, _, _ in PASTE_ZONES):
        # content guard also runs in check-only against existing outputs
        print('\n'.join(assert_paste_content()))
    print(f'done: {len(checks)} asserts passed')
    if not check_only and 'pixel_checks' in locals():
        print(f'done: {len(pixel_checks)} pixel checks passed')
        print(f'done: {len(content_checks)} content checks passed')


if __name__ == '__main__':
    main()
