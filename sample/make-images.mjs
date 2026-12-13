// Draws the sample catalog's product images (sample/images/*.jpg) as SVG and
// renders them with headless Chrome. The JPGs are committed, so this only needs
// running again to change them:
//   node sample/make-images.mjs [path to Chrome]
import { spawn } from 'node:child_process';
import { mkdirSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const out = join(dirname(fileURLToPath(import.meta.url)), 'images');
const chromePath = process.argv[2] || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const SIZE = 1200;

// Lightens (amt > 0) or darkens (amt < 0) a #rrggbb color
const shade = (hex, amt) => {
  const n = parseInt(hex.slice(1), 16);
  const ch = [n >> 16, (n >> 8) & 255, n & 255].map(c => Math.round(amt > 0 ? c + (255 - c) * amt : c * (1 + amt)));
  return '#' + ch.map(c => c.toString(16).padStart(2, '0')).join('');
};

// A soft backdrop and floor shadow shared by every image
const scene = (bg, body, shadowW = 640, shadowY = 1000) => `<svg xmlns="http://www.w3.org/2000/svg" width="${SIZE}" height="${SIZE}" viewBox="0 0 1200 1200">
<defs>
  <radialGradient id="bg" cx="50%" cy="38%" r="75%"><stop offset="0" stop-color="${shade(bg, 0.35)}"/><stop offset="1" stop-color="${bg}"/></radialGradient>
  <radialGradient id="floor" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#000" stop-opacity=".22"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>
  <filter id="soft" x="-10%" y="-10%" width="120%" height="120%"><feGaussianBlur stdDeviation="1.2"/></filter>
</defs>
<rect width="1200" height="1200" fill="url(#bg)"/>
<ellipse cx="600" cy="${shadowY}" rx="${shadowW / 2}" ry="46" fill="url(#floor)"/>
${body}
</svg>`;

// A fabric fill: a vertical gradient with faint woven lines
const fabric = (id, c) => `<linearGradient id="${id}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${shade(c, 0.12)}"/><stop offset="1" stop-color="${shade(c, -0.12)}"/></linearGradient>
<pattern id="${id}-weave" width="6" height="6" patternUnits="userSpaceOnUse"><path d="M0 3h6M3 0v6" stroke="${shade(c, -0.25)}" stroke-width=".6" opacity=".35"/></pattern>`;

const tote = c => scene('#EDE7DD', `<defs>${fabric('f', c)}</defs>
  <path d="M470 430 C470 250 730 250 730 430" fill="none" stroke="${shade(c, -0.22)}" stroke-width="34" stroke-linecap="round"/>
  <path d="M430 430 C430 210 770 210 770 430" fill="none" stroke="${shade(c, -0.1)}" stroke-width="34" stroke-linecap="round"/>
  <path d="M330 420 H870 L900 960 Q900 990 870 990 H330 Q300 990 300 960 Z" fill="url(#f)"/>
  <path d="M330 420 H870 L900 960 Q900 990 870 990 H330 Q300 990 300 960 Z" fill="url(#f-weave)"/>
  <path d="M330 420 H870 L874 488 H326 Z" fill="${shade(c, -0.14)}"/>
  <path d="M332 500 H868" stroke="${shade(c, -0.35)}" stroke-width="3" stroke-dasharray="14 10" opacity=".6"/>
  <rect x="540" y="640" width="120" height="70" rx="6" fill="${shade(c, c === '#2B2B2B' ? 0.75 : -0.45)}" opacity=".85"/>
  <path d="M305 960 Q300 990 330 990 H870 Q900 990 896 960" fill="none" stroke="${shade(c, -0.3)}" stroke-width="4" opacity=".5"/>`);

const zipPouch = c => scene('#EEEAE3', `<defs>${fabric('f', c)}
  <linearGradient id="metal" x1="0" x2="1"><stop offset="0" stop-color="#D9D9D6"/><stop offset=".5" stop-color="#9A9A96"/><stop offset="1" stop-color="#E6E6E3"/></linearGradient></defs>
  <rect x="240" y="440" width="720" height="500" rx="70" fill="url(#f)"/>
  <rect x="240" y="440" width="720" height="500" rx="70" fill="url(#f-weave)"/>
  <path d="M290 520 H910" stroke="${shade(c, -0.4)}" stroke-width="30" stroke-linecap="round"/>
  <path d="M300 520 H900" stroke="${shade(c, 0.5)}" stroke-width="10" stroke-dasharray="6 6"/>
  <rect x="736" y="500" width="54" height="42" rx="10" fill="url(#metal)"/>
  <path d="M763 540 L763 620" stroke="${shade(c, -0.45)}" stroke-width="16" stroke-linecap="round"/>
  <circle cx="763" cy="632" r="16" fill="url(#metal)"/>
  <rect x="260" y="560" width="680" height="360" rx="56" fill="#000" opacity=".04"/>`, 760, 980);

const marketBag = c => scene('#ECE6DE', `
  <path d="M440 470 C440 220 760 220 760 470" fill="none" stroke="${shade(c, -0.15)}" stroke-width="26" stroke-linecap="round"/>
  <clipPath id="bag"><path d="M330 460 H870 L830 960 Q825 990 795 990 H405 Q375 990 370 960 Z"/></clipPath>
  <path d="M330 460 H870 L830 960 Q825 990 795 990 H405 Q375 990 370 960 Z" fill="${shade(c, 0.55)}" opacity=".35"/>
  <g clip-path="url(#bag)" stroke="${c}" stroke-width="10" fill="none">
    ${Array.from({ length: 16 }, (_, i) => `<path d="M${200 + i * 60} 440 L${500 + i * 60} 1010"/><path d="M${1000 - i * 60} 440 L${700 - i * 60} 1010"/>`).join('')}
  </g>
  <path d="M325 460 H875" stroke="${shade(c, -0.2)}" stroke-width="30" stroke-linecap="round"/>`);

const notebook = c => scene('#ECEAE5', `<defs><linearGradient id="cover" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${shade(c, 0.1)}"/><stop offset="1" stop-color="${shade(c, -0.15)}"/></linearGradient></defs>
  <rect x="368" y="258" width="480" height="700" rx="22" fill="#F3EFE6"/>
  <rect x="360" y="250" width="480" height="700" rx="22" fill="#F7F4ED" transform="translate(-6 -6)"/>
  <rect x="340" y="236" width="480" height="700" rx="24" fill="url(#cover)"/>
  <rect x="740" y="236" width="26" height="700" fill="${shade(c, -0.35)}"/>
  <path d="M560 936 L560 1030 L580 1010 L600 1030 L600 936" fill="#C9A227"/>
  <rect x="420" y="330" width="250" height="120" rx="10" fill="#F7F4ED" opacity=".92"/>
  <path d="M445 375 H640 M445 405 H600" stroke="${shade(c, -0.2)}" stroke-width="8" stroke-linecap="round" opacity=".6"/>`, 560, 990);

const notebookOpen = c => scene('#ECEAE5', `<defs><pattern id="dots" width="34" height="34" patternUnits="userSpaceOnUse"><circle cx="17" cy="17" r="3" fill="#B9B2A4"/></pattern></defs>
  <path d="M180 360 Q390 320 600 372 Q810 320 1020 360 L1020 900 Q810 860 600 912 Q390 860 180 900 Z" fill="${shade(c, -0.1)}"/>
  <path d="M200 350 Q395 310 600 360 L600 890 Q395 842 200 880 Z" fill="#FBF9F4"/>
  <path d="M600 360 Q805 310 1000 350 L1000 880 Q805 842 600 890 Z" fill="#F6F2EA"/>
  <path d="M220 370 Q395 334 586 376 L586 870 Q395 828 220 862 Z" fill="url(#dots)" opacity=".9"/>
  <path d="M614 376 Q805 334 980 370 L980 862 Q805 828 614 870 Z" fill="url(#dots)" opacity=".9"/>
  <path d="M600 360 L600 890" stroke="#D8D1C2" stroke-width="6"/>
  <path d="M660 520 C720 470 800 560 860 500" fill="none" stroke="${c}" stroke-width="7" stroke-linecap="round"/>
  <path d="M660 600 H880" stroke="${c}" stroke-width="7" stroke-linecap="round" opacity=".7"/>`, 900, 960);

const tray = c => {
  const grain = Array.from({ length: 9 }, (_, i) => `<path d="M${300 + i * 8} ${650 + i * 22} C500 ${630 + i * 22} 700 ${680 + i * 22} ${900 - i * 8} ${650 + i * 22}" fill="none" stroke="${shade(c, -0.25)}" stroke-width="3" opacity=".35"/>`).join('');
  return scene('#EDE9E2', `
  <path d="M240 560 L860 500 L1000 640 L380 720 Z" fill="${shade(c, 0.15)}"/>
  <path d="M290 575 L850 522 L950 630 L392 694 Z" fill="${shade(c, -0.18)}"/>
  ${grain}
  <path d="M240 560 L380 720 L380 860 L240 700 Z" fill="${shade(c, -0.28)}"/>
  <path d="M380 720 L1000 640 L1000 780 L380 860 Z" fill="${shade(c, -0.08)}"/>
  <path d="M380 860 L1000 780" stroke="${shade(c, -0.4)}" stroke-width="4" opacity=".5"/>
  <path d="M380 720 L1000 640" stroke="${shade(c, 0.35)}" stroke-width="4"/>`, 720, 880);
};

const giftCard = c => scene('#EEE8E1', `<defs><linearGradient id="card" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${shade(c, 0.15)}"/><stop offset="1" stop-color="${shade(c, -0.2)}"/></linearGradient></defs>
  <g transform="rotate(-8 600 640)">
    <rect x="250" y="430" width="700" height="440" rx="34" fill="url(#card)"/>
    <path d="M250 610 H950" stroke="#F2D27A" stroke-width="34"/>
    <path d="M700 430 V870" stroke="#F2D27A" stroke-width="34"/>
    <path d="M700 610 C620 520 560 560 600 610 C560 660 620 700 700 610 C780 520 840 560 800 610 C840 660 780 700 700 610 Z" fill="#E7BE4D"/>
    <circle cx="700" cy="610" r="20" fill="#D4A93A"/>
    <text x="300" y="800" font-family="Helvetica, Arial, sans-serif" font-size="58" font-weight="700" fill="#FFF">Gift card</text>
  </g>`, 700, 960);

const apron = c => scene('#ECE7DF', `<defs>${fabric('f', c)}</defs>
  <path d="M480 250 C480 150 720 150 720 250" fill="none" stroke="${shade(c, -0.2)}" stroke-width="18"/>
  <path d="M440 250 H760 L770 520 C900 540 920 560 930 600 L960 1000 Q960 1020 940 1020 H260 Q240 1020 240 1000 L270 600 C280 560 300 540 430 520 Z" fill="url(#f)"/>
  <path d="M440 250 H760 L770 520 C900 540 920 560 930 600 L960 1000 Q960 1020 940 1020 H260 Q240 1020 240 1000 L270 600 C280 560 300 540 430 520 Z" fill="url(#f-weave)"/>
  <path d="M430 520 C300 540 280 560 270 600" fill="none" stroke="${shade(c, -0.2)}" stroke-width="16"/>
  <path d="M270 590 C200 600 170 650 150 720 M930 590 C1000 600 1030 650 1050 720" fill="none" stroke="${shade(c, -0.15)}" stroke-width="16" stroke-linecap="round"/>
  <rect x="440" y="680" width="320" height="180" rx="12" fill="${shade(c, -0.08)}"/>
  <path d="M600 680 V860" stroke="${shade(c, -0.3)}" stroke-width="4" stroke-dasharray="10 8"/>
  <path d="M452 692 H748" stroke="${shade(c, -0.3)}" stroke-width="4" stroke-dasharray="10 8"/>`, 760, 1040);

const mug = c => scene('#ECE8E2', `<defs><linearGradient id="body" x1="0" x2="1"><stop offset="0" stop-color="${shade(c, -0.12)}"/><stop offset=".35" stop-color="${shade(c, 0.25)}"/><stop offset="1" stop-color="${shade(c, -0.22)}"/></linearGradient></defs>
  <path d="M770 520 C930 520 930 800 770 800" fill="none" stroke="${shade(c, -0.1)}" stroke-width="48"/>
  <path d="M770 520 C930 520 930 800 770 800" fill="none" stroke="#2E3440" stroke-width="8" opacity=".25"/>
  <path d="M360 420 V880 Q360 960 570 960 Q780 960 780 880 V420 Z" fill="url(#body)"/>
  <path d="M360 880 Q360 960 570 960 Q780 960 780 880" fill="none" stroke="#2E3440" stroke-width="12"/>
  <ellipse cx="570" cy="420" rx="210" ry="56" fill="${shade(c, -0.3)}"/>
  <ellipse cx="570" cy="420" rx="210" ry="56" fill="none" stroke="#2E3440" stroke-width="14"/>
  <ellipse cx="570" cy="430" rx="180" ry="38" fill="${shade(c, -0.45)}" opacity=".5"/>`, 620, 975);

const crossbody = c => scene('#EDE8E1', `<defs><linearGradient id="leather" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${shade(c, 0.1)}"/><stop offset="1" stop-color="${shade(c, -0.18)}"/></linearGradient>
  <linearGradient id="metal" x1="0" x2="1"><stop offset="0" stop-color="#E8D39A"/><stop offset=".5" stop-color="#B8933F"/><stop offset="1" stop-color="#EAD7A2"/></linearGradient></defs>
  <path d="M330 560 C300 120 900 120 870 560" fill="none" stroke="${shade(c, -0.15)}" stroke-width="22"/>
  <rect x="300" y="540" width="600" height="420" rx="60" fill="url(#leather)"/>
  <path d="M300 600 Q300 540 360 540 H840 Q900 540 900 600 V760 Q900 800 860 800 H340 Q300 800 300 760 Z" fill="${shade(c, -0.08)}"/>
  <path d="M318 600 Q318 558 360 558 H840 Q882 558 882 600 V756 Q882 782 856 782 H344 Q318 782 318 756 Z" fill="none" stroke="${shade(c, 0.35)}" stroke-width="3" stroke-dasharray="10 8" opacity=".7"/>
  <rect x="560" y="760" width="80" height="56" rx="12" fill="url(#metal)"/>
  <rect x="580" y="776" width="40" height="24" rx="6" fill="${shade(c, -0.3)}"/>
  <rect x="306" y="540" width="40" height="70" rx="8" fill="url(#metal)"/><rect x="854" y="540" width="40" height="70" rx="8" fill="url(#metal)"/>`, 700, 985);

const pens = () => {
  const pen = (y, c) => `<g transform="rotate(-24 600 ${y})">
    <rect x="270" y="${y - 22}" width="600" height="44" rx="22" fill="${c}"/>
    <rect x="270" y="${y - 22}" width="600" height="16" rx="8" fill="#FFF" opacity=".18"/>
    <path d="M870 ${y - 22} L950 ${y - 6} L950 ${y + 6} L870 ${y + 22} Z" fill="#C9C9C4"/>
    <path d="M950 ${y - 6} L975 ${y} L950 ${y + 6} Z" fill="#3A3A3A"/>
    <rect x="300" y="${y - 30}" width="200" height="12" rx="6" fill="#B9B9B4"/>
  </g>`;
  return scene('#ECE9E3', pen(520, '#2B2D33') + pen(640, '#2F5D8A') + pen(760, '#A33B32'), 760, 960);
};

const IMAGES = {
  'tote-natural': tote('#E8DCC4'), 'tote-black': tote('#2B2B2B'), 'tote-olive': tote('#6B7048'),
  'zip-pouch-mustard': zipPouch('#D9A441'), 'zip-pouch-navy': zipPouch('#2F3E5C'),
  'market-bag': marketBag('#B5654A'),
  'notebook': notebook('#8C4B3F'), 'notebook-open': notebookOpen('#8C4B3F'),
  'desk-tray-oak': tray('#C99A63'), 'desk-tray-walnut': tray('#6B4430'),
  'gift-card': giftCard('#3F6E5A'),
  'apron-natural': apron('#DCCFB6'), 'apron-slate': apron('#5F6B73'),
  'mug-white': mug('#F4F2EE'), 'mug-sage': mug('#A7B59A'), 'mug-rust': mug('#B4573A'),
  'crossbody-tan': crossbody('#B98552'), 'crossbody-black': crossbody('#2A2522'),
  'pens': pens(),
};

mkdirSync(out, { recursive: true });
const profile = join(tmpdir(), 'pouch-sample-images-' + process.pid);
const chrome = spawn(chromePath, ['--headless=new', '--remote-debugging-port=9334', '--user-data-dir=' + profile, '--hide-scrollbars', 'about:blank'], { stdio: 'ignore' });
let wsUrl;
for (let i = 0; i < 50 && !wsUrl; i++) {
  await new Promise(r => setTimeout(r, 200));
  try { wsUrl = (await (await fetch('http://127.0.0.1:9334/json')).json()).find(t => t.type === 'page')?.webSocketDebuggerUrl; } catch {}
}
const ws = new WebSocket(wsUrl);
await new Promise(r => (ws.onopen = r));
let id = 0;
const pending = new Map();
ws.onmessage = m => { const d = JSON.parse(m.data); if (pending.has(d.id)) { pending.get(d.id)(d); pending.delete(d.id); } };
const send = (method, params = {}) => new Promise(r => { const i = ++id; pending.set(i, r); ws.send(JSON.stringify({ id: i, method, params })); });
await send('Emulation.setDeviceMetricsOverride', { width: SIZE, height: SIZE, deviceScaleFactor: 1, mobile: false });
for (const [name, svg] of Object.entries(IMAGES)) {
  const html = `<!DOCTYPE html><html><body style="margin:0">${svg}</body></html>`;
  await send('Page.navigate', { url: 'data:text/html;base64,' + Buffer.from(html).toString('base64') });
  await new Promise(r => setTimeout(r, 250));
  const shot = await send('Page.captureScreenshot', { format: 'jpeg', quality: 86, clip: { x: 0, y: 0, width: SIZE, height: SIZE, scale: 1 } });
  writeFileSync(join(out, name + '.jpg'), Buffer.from(shot.result.data, 'base64'));
  console.log(name + '.jpg');
}
ws.close();
const exited = new Promise(r => chrome.once('exit', r));
chrome.kill();
await exited;
rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
