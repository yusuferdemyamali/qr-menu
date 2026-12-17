#!/usr/bin/env node
/**
 * Assemble docs/assets/demo/demo.mp4 from live-capture context recordings.
 *
 * Inputs: docs/assets/raw-en/walkthrough.json (videoD/videoM paths + milestone
 * offsets) — real screen recordings of the EN walkthrough, no staged footage.
 * Output: 1920x1080, 30fps, H.264 (yuv420p, faststart), 60-90 s, with EN
 * title cards (Forest #18251C bg, Lime #C5F36B accents, Ivory text).
 *
 * Font: DejaVu Sans Bold (system fallback; Manrope/Inter ship only as WOFF2
 * for the web build and ffmpeg drawtext cannot use WOFF2 — disclosed in
 * ASSET_LOG.json). No audio: silent loop for web autoplay (storyboard).
 *
 * Usage: node scripts/showcase/assemble-video.mjs [--walkthrough PATH] [--out PATH]
 */
import { existsSync, mkdirSync, statSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const args = process.argv.slice(2);
const opt = (f, d) => {
    const i = args.indexOf(f);
    return i === -1 ? d : (args[i + 1] ?? d);
};
const WT = opt('--walkthrough', 'docs/assets/raw-en/walkthrough.json');
const OUT = opt('--out', 'docs/assets/demo/demo.mp4');
const FONT = '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf';
const WORK = '/tmp/opencode/qrmenu-showcase-video/asm';

const run = (cmd, a, note) => {
    const r = spawnSync(cmd, a, { encoding: 'utf8' });
    if (r.status !== 0)
        throw new Error(`${note} failed: ${(r.stderr || '').slice(-1500)}`);
    return (r.stdout || '').trim();
};
const probe = (f, entries = 'width,height,r_frame_rate,codec_name,duration') =>
    run(
        'ffprobe',
        [
            '-v',
            'error',
            '-select_streams',
            'v:0',
            '-show_entries',
            `stream=${entries}`,
            '-of',
            'default=noprint_wrappers=1',
            f,
        ],
        'ffprobe',
    );
const durOf = (f) => {
    const m = /duration=([0-9.]+)/.exec(probe(f));
    if (m) return parseFloat(m[1]);
    const d = run(
        'ffprobe',
        [
            '-v',
            'error',
            '-show_entries',
            'format=duration',
            '-of',
            'default=noprint_wrappers=1:nokey=1',
            f,
        ],
        'ffprobe-duration',
    );
    return parseFloat(d);
};
const parseInfo = (s) =>
    Object.fromEntries(
        s
            .split('\n')
            .filter((l) => l.includes('='))
            .map((l) => {
                const i = l.indexOf('=');
                return [l.slice(0, i), l.slice(i + 1)];
            }),
    );

if (!existsSync(WT)) {
    console.error(`walkthrough missing: ${WT}`);
    process.exit(2);
}
const wt = (
    await import(`file://${path.resolve(WT)}`, { with: { type: 'json' } })
).default;
const { videoD, videoM, milestones } = wt;
if (!videoD || !existsSync(videoD))
    throw new Error(`desktop recording missing: ${videoD}`);
if (!videoM || !existsSync(videoM))
    throw new Error(`mobile recording missing: ${videoM}`);
mkdirSync(WORK, { recursive: true });
mkdirSync(path.dirname(path.resolve(OUT)), { recursive: true });

const at = (name) => {
    const m = (milestones || []).find((x) => x.name === name);
    return m ? m.at_ms / 1000 : null;
};
const dDur = durOf(videoD),
    mDur = durOf(videoM);
console.log(`sources: desktop=${dDur.toFixed(1)}s mobile=${mDur.toFixed(1)}s`);

// Milestone-anchored windows [start,len]; clamped into source range.
const clip = (t, pre, len, dur) => {
    if (t === null) return null;
    const s = Math.max(0, Math.min(t - pre, Math.max(0, dur - len)));
    return { s, len: Math.min(len, Math.max(1, dur - s)) };
};
const D = [
    clip(at('categories'), 2, 11, dDur),
    clip(at('products'), 2, 11, dDur),
    clip(at('price-edit'), 2, 9, dDur),
    clip(at('appearance-saved'), 3, 11, dDur),
    clip(at('qr'), 2, 9, dDur),
].filter(Boolean);
const M = [clip(at('mobile-en'), 2, 10, mDur)].filter(Boolean);
if (!D.length)
    throw new Error(
        'no desktop milestone windows; walkthrough.json lacks milestones',
    );
console.log(`windows: desktop=${D.length} mobile=${M.length}`);

// Title cards: 1920x1080 Forest bg + Lime top bar + Ivory title/sub.
const cards = [
    {
        file: 'card1.png',
        title: 'Harbor Kitchen: from signup to QR menu',
        sub: 'A real walkthrough on a disposable tenant',
    },
    {
        file: 'card2.png',
        title: 'Build the menu in seconds',
        sub: 'Categories, products, price edit, sold-out toggle',
    },
    {
        file: 'card3.png',
        title: 'Theme, appearance and QR code',
        sub: 'Plus the guest view on a phone',
    },
];
// ffmpeg drawtext filtergraph escaping (filter level): \ : ' , need backslash.
const fesc = (s) =>
    s
        .replace(/\\/g, '\\\\')
        .replace(/:/g, '\\:')
        .replace(/'/g, "\\'")
        .replace(/,/g, '\\,');
for (const c of cards) {
    const p = path.join(WORK, c.file);
    run(
        'ffmpeg',
        [
            '-y',
            '-f',
            'lavfi',
            '-i',
            'color=c=#18251C:s=1920x1080:d=3:r=30',
            '-vf',
            `drawbox=y=0:h=18:w=iw:c=#C5F36B:t=fill,` +
                `drawtext=fontfile=${FONT}:text='${fesc(c.title)}':fontsize=56:fontcolor=#F7F8F2:x=(w-text_w)/2:y=460,` +
                `drawtext=fontfile=${FONT}:text='${fesc(c.sub)}':fontsize=32:fontcolor=#C5F36B:x=(w-text_w)/2:y=550,` +
                `drawbox=y=620:h=6:w=220:x=(w-220)/2:c=#C5F36B:t=fill,format=yuv420p`,
            '-frames:v',
            '1',
            '-update',
            '1',
            p,
        ],
        `card ${c.file}`,
    );
    console.log(`card ok: ${c.file}`);
}

// Cut + normalize each window to 1920x1080/30p.
const norm = (src, w, i) => {
    const p = path.join(WORK, `clip${i}.mp4`);
    run(
        'ffmpeg',
        [
            '-y',
            '-ss',
            String(w.s),
            '-i',
            src,
            '-t',
            String(w.len),
            '-vf',
            'scale=1920:1080:force_original_aspect_ratio=decrease,pad=1920:1080:(ow-iw)/2:(oh-ih)/2:color=#18251C,setsar=1,fps=30,format=yuv420p',
            '-c:v',
            'libx264',
            '-preset',
            'medium',
            '-crf',
            '20',
            '-an',
            p,
        ],
        `clip${i}`,
    );
    return p;
};
const parts = [];
parts.push(path.join(WORK, cards[0].file));
D.slice(0, 2).forEach((w, k) => parts.push(norm(videoD, w, parts.length + k)));
parts.push(path.join(WORK, cards[1].file));
D.slice(2, 4).forEach((w, k) => parts.push(norm(videoD, w, parts.length + k)));
parts.push(path.join(WORK, cards[2].file));
if (D[4]) parts.push(norm(videoD, D[4], parts.length));
M.forEach((w, k) => parts.push(norm(videoM, w, parts.length + k)));

// Cards are PNG stills -> loop each to 3 s segments.
const segs = [];
parts.forEach((p, i) => {
    const o = path.join(WORK, `seg${i}.mp4`);
    if (p.endsWith('.png')) {
        run(
            'ffmpeg',
            [
                '-y',
                '-loop',
                '1',
                '-framerate',
                '30',
                '-i',
                p,
                '-vf',
                'scale=1920:1080,fps=30,format=yuv420p',
                '-t',
                '3',
                '-c:v',
                'libx264',
                '-preset',
                'medium',
                '-crf',
                '20',
                '-an',
                o,
            ],
            `seg-card${i}`,
        );
    } else {
        run('ffmpeg', ['-y', '-i', p, '-c', 'copy', o], `seg-copy${i}`);
    }
    segs.push(o);
});
const lst = path.join(WORK, 'concat.txt');
(await import('node:fs')).writeFileSync(
    lst,
    segs.map((s) => `file '${s}'`).join('\n') + '\n',
);
const total = segs.reduce((a, s) => a + durOf(s), 0);
console.log(`pre-concat total: ${total.toFixed(1)}s (${segs.length} segments)`);
if (total < 60 || total > 90)
    console.log(`WARNING: total ${total.toFixed(1)}s outside 60-90 s budget`);
run(
    'ffmpeg',
    [
        '-y',
        '-f',
        'concat',
        '-safe',
        '0',
        '-i',
        lst,
        '-c:v',
        'libx264',
        '-preset',
        'medium',
        '-crf',
        '21',
        '-r',
        '30',
        '-movflags',
        '+faststart',
        path.resolve(OUT),
    ],
    'concat',
);
const info = parseInfo(probe(path.resolve(OUT)));
const finalDur = durOf(path.resolve(OUT));
console.log(
    `final: ${JSON.stringify(info)} duration=${finalDur.toFixed(2)}s bytes=${statSync(path.resolve(OUT)).size}`,
);
if (info.width !== '1920' || info.height !== '1080')
    throw new Error(`bad dims: ${info.width}x${info.height}`);
if (info.codec_name !== 'h264')
    throw new Error(`bad codec: ${info.codec_name}`);
if (!(finalDur >= 60 && finalDur <= 90))
    throw new Error(`duration ${finalDur.toFixed(1)}s outside 60-90 s`);
console.log('video assembly OK (real-interaction MP4)');
