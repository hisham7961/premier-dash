/*
 * A film of the pages, made frame by frame: the browser is given every tick of its clock by hand, so that a motion is as even in the
 * film as on a good screen, however busy the machine is that makes it. Made of two releases with the same scenes, two films run
 * beside each other to the frame.
 *
 *   node tools/screens/film.mjs SCENES.json --port=8590 --tokens=/path/tokens.json --out=after.mp4 [--corner=ar-dark-1440x900] [--as=owner] [--scale=1] [--rate=30]
 *   node tools/screens/film.mjs --beside before.mp4 after.mp4 --out=both.mp4 --names='قبل|بعد' [--width=1920]
 *
 * SCENES is a list; each scene lasts as long as it says, and what is awaited from the server is left out of it:
 *   { "say": "المالية", "go": "/finance", "last": 4, "do": [["rest", 1], ["move", 0.7, 0.4, 0.8], ["press", ".bar__find"], ["scroll", 900, 1.5], ["key", "Escape"], ["run", "document…"]] }
 * `go` walks there as a press of a link does. Times are seconds, places are parts of the window (0 to 1) or what a pattern finds.
 * ffmpeg, the font and the browser are the machine's own.
 */
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createRequire } from 'node:module';
import { readFileSync, rmSync, writeFileSync } from 'node:fs';
import { onThatDay } from './looks/day.mjs';

const args = process.argv.slice(2);
const opt = (name, other) => args.find((one) => one.startsWith(`--${name}=`))?.slice(name.length + 3) ?? other;
const files = args.filter((one) => !one.startsWith('--'));
const { chromium } = createRequire(opt('playwright', process.env.PLAYWRIGHT_PATH ? `${process.env.PLAYWRIGHT_PATH}/` : '/opt/node22/lib/node_modules/'))('playwright');
const OUT = opt('out', 'film.mp4');
const CODE = ['-c:v', 'libx264', '-preset', 'slow', '-crf', opt('crf', '21'), '-pix_fmt', 'yuv420p', '-movflags', '+faststart'];
const ffmpeg = async (...more) => { const [code] = await once(spawn('ffmpeg', ['-y', '-loglevel', 'error', ...more], { stdio: ['ignore', 'inherit', 'inherit'] }), 'close'); if (code !== 0) process.exit(1); };

/* ── Two films beside each other, with what each is over it and the name of the scene under both ─────────────────── */

if (args.includes('--beside')) {
    const [one, two] = files;
    const { scenes, width, height } = JSON.parse(readFileSync(`${two}.json`, 'utf8'));
    const [WIDE, GAP, HEAD] = [Number(opt('width', 1920)), 24, 76];
    const each = Math.floor((WIDE - 3 * GAP) / 4) * 2;
    const tall = Math.round((each * height) / width / 2) * 2;
    const HIGH = HEAD + tall + 2 * GAP;
    const browser = await chromium.launch();
    const page = await browser.newPage({ viewport: { width: WIDE, height: HIGH } });
    const names = opt('names', 'قبل|بعد').split('|');
    const isRight = opt('dir', 'rtl') === 'rtl';
    const [first, last] = isRight ? [GAP * 2 + each, GAP] : [GAP, GAP * 2 + each]; // whoever reads Arabic begins at the right
    const inputs = [];
    for (const [index, { say }] of scenes.entries()) {
        await page.setContent(`<body style="margin:0;background:transparent;color:#fff;font:600 26px 'IBM Plex Sans Arabic',Geist,Inter,sans-serif;direction:${isRight ? 'rtl' : 'ltr'}">
            <div style="position:absolute;top:0;left:${first}px;width:${each}px;height:${HEAD}px;display:flex;align-items:center;gap:18px"><span style="padding:4px 18px;border-radius:99px;background:#2a2c32">${names[0]}</span></div>
            <div style="position:absolute;top:0;left:${last}px;width:${each}px;height:${HEAD}px;display:flex;align-items:center;justify-content:space-between"><span style="padding:4px 18px;border-radius:99px;background:#d4ff3a;color:#0d1000">${names[1]}</span><span style="font-weight:500;color:#c9cbd3">${say ?? ''}</span></div>`);
        const name = `${OUT}.${index}.png`;
        await page.screenshot({ path: name, omitBackground: true });
        inputs.push(name);
    }
    await browser.close();
    let at = 0;
    const chain = [`color=c=0x050506:s=${WIDE}x${HIGH}:r=${opt('rate', '30')}[g]`, `[0:v]scale=${each}:${tall}:flags=lanczos[a]`, `[1:v]scale=${each}:${tall}:flags=lanczos[b]`,
        `[g][a]overlay=${first}:${HEAD + GAP / 2}:shortest=1[x]`, `[x][b]overlay=${last}:${HEAD + GAP / 2}:shortest=1[s0]`,
        ...scenes.map(({ last: long }, index) => { const from = at; at += long; return `[s${index}][${index + 2}:v]overlay=0:0:enable='between(t,${from.toFixed(3)},${(at - 0.001).toFixed(3)})'[s${index + 1}]`; })];
    await ffmpeg('-i', one, '-i', two, ...inputs.flatMap((name) => ['-i', name]), '-filter_complex', chain.join(';'), '-map', `[s${scenes.length}]`, ...CODE, OUT);
    for (const name of inputs) rmSync(name);
    console.log(`${OUT}: ${at} seconds, ${WIDE} by ${HIGH}`);
    process.exit(0);
}

/* ── One release, frame by frame ───────────────────────────────────────────────────────────────────────── */

const [locale, theme, size] = opt('corner', 'ar-dark-1440x900').split('-');
const [width, height] = size.split('x').map(Number);
const [scale, rate] = [Number(opt('scale', 1)), Number(opt('rate', 30))];
const token = JSON.parse(readFileSync(opt('tokens'), 'utf8'))[opt('as', 'owner')];
const base = `http://127.0.0.1:${opt('port', '8590')}`;
const scenes = JSON.parse(readFileSync(files[0], 'utf8'));

const browser = await chromium.launch({ args: ['--enable-begin-frame-control', '--run-all-compositor-stages-before-draw', '--disable-new-content-rendering-timeout', '--disable-threaded-animation', '--disable-threaded-scrolling', '--disable-checker-imaging', '--disable-image-animation-resync', '--enable-unsafe-swiftshader', '--use-angle=swiftshader', `--force-device-scale-factor=${scale}`] });
const root = await browser.newBrowserCDPSession();
const { browserContextId } = await root.send('Target.createBrowserContext', {});
const { targetId } = await root.send('Target.createTarget', { url: 'about:blank', width, height, browserContextId, enableBeginFrameControl: true });
const { sessionId } = await root.send('Target.attachToTarget', { targetId, flatten: false });
const waiting = new Map();
const under = new Set(); // what the page asked for and has not had yet
let [count, stirred] = [0, Date.now()];
const step = 1000 / 60;
let ticks = 0;
root.on('Target.receivedMessageFromTarget', ({ message }) => {
    const { id, error, result, method, params } = JSON.parse(message);
    if (id) { const one = waiting.get(id); waiting.delete(id); if (error) one?.fail(new Error(`${one.method}: ${error.message}`)); else one?.done(result); return; }
    if (method === 'Network.requestWillBeSent' && !/^data:|\/@vite|sockjs/.test(params.request.url)) { under.add(params.requestId); stirred = Date.now(); }
    if (method === 'Network.loadingFinished' || method === 'Network.loadingFailed') { under.delete(params.requestId); stirred = Date.now(); }
});
const send = (method, params = {}) => new Promise((done, fail) => {
    const id = ++count;
    waiting.set(id, { done, fail, method });
    root.send('Target.sendMessageToTarget', { sessionId, message: JSON.stringify({ id, method, params }) }).catch(fail);
});
const run = async (expression) => (await send('Runtime.evaluate', { expression, awaitPromise: false, returnByValue: true })).result?.value;
const rest = (time) => new Promise((done) => { setTimeout(done, time); });
/** What the browser only answers once it has drawn is given frames until it does. */
async function drawn(asked) { let isDone = false; const answer = asked.finally(() => { isDone = true; }); await rest(5); while (!isDone) { ticks += step; await send('HeadlessExperimental.beginFrame', { frameTimeTicks: ticks, interval: step }); await rest(5); } return answer; }

for (const one of ['Page', 'Runtime', 'Network', 'Performance']) await send(`${one}.enable`);
/** The clock of the film begins where the machine's own stands: a page counts its time from there, and before it nothing would move. */
const fromNow = async () => { ticks = Math.max(ticks, (await send('Performance.getMetrics')).metrics.find(({ name }) => name === 'Timestamp').value * 1000); };
await fromNow();
await send('Page.setBypassCSP', { enabled: true });
await drawn(send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: scale, mobile: width < 600 }));
if (width < 600) await send('Emulation.setTouchEmulationEnabled', { enabled: true });
await send('Page.addScriptToEvaluateOnNewDocument', { source: `${onThatDay(opt('now'))}
    /* The page knows one time, that of its pictures. While one of them is always asked for, the browser never sets its motions by the machine's clock. */
    { const own = performance.now.bind(performance); let lately = null; const each = (time) => { lately = time; requestAnimationFrame(each); }; requestAnimationFrame(each); performance.now = () => lately ?? own(); }
    { const own = HTMLCanvasElement.prototype.getContext; HTMLCanvasElement.prototype.getContext = function (kind, more) { return own.call(this, kind, /webgl/.test(kind) ? { ...more, preserveDrawingBuffer: true } : more); }; }
    sessionStorage.setItem('premier.token', ${JSON.stringify(token)}); localStorage.setItem('premier.locale', '${locale}'); localStorage.setItem('premier.theme', '${theme}');
    addEventListener('DOMContentLoaded', () => { const hand = document.createElement('i'); hand.id = 'the-hand'; hand.setAttribute('aria-hidden', 'true');
        hand.style.cssText = 'position:fixed;z-index:2147483647;left:0;top:0;width:22px;height:22px;margin:-11px 0 0 -11px;border-radius:50%;background:rgb(255 255 255/.5);box-shadow:0 0 0 1.5px rgb(0 0 0/.55),0 0 0 3px rgb(255 255 255/.85);pointer-events:none;opacity:0';
        document.documentElement.append(hand); });` });

const film = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(rate), '-c:v', 'mjpeg', '-i', '-', '-vf', 'scale=trunc(iw/2)*2:trunc(ih/2)*2', ...CODE, OUT], { stdio: ['pipe', 'inherit', 'inherit'] });
const every = 60 / rate;
let frames = 0, last = null, turn = 0;
/** One sixtieth of a second passes, and where it is kept every so many of them are a picture. What changed is told by the browser once,
 *  with the frame it changed in: every frame is looked at, or a page that comes to rest between two pictures would stay as it was. */
async function tick(isKept = true) {
    ticks += step;
    const { screenshotData } = await send('HeadlessExperimental.beginFrame', { frameTimeTicks: ticks, interval: step, screenshot: { format: 'jpeg', quality: 92 } });
    last = screenshotData ? Buffer.from(screenshotData, 'base64') : last; // Where nothing moved there is no new picture.
    if (!isKept || turn++ % every !== 0) return;
    if (last && !film.stdin.write(last)) await once(film.stdin, 'drain');
    frames += last ? 1 : 0;
}
/** The time that the server takes is not of the film: what is asked for comes first, a frame now and then lets the page go on. */
async function until(isDone, most = 60_000) { for (const began = Date.now(); !await isDone();) { if (Date.now() - began > most) return false; await tick(false); await rest(16); } return true; }
const isStill = async () => under.size === 0 && Date.now() - stirred > 60;
/** A page that was walked to asks for its part of the program, and only then for what stands on it: nothing may be on its way for a while. */
const hasCome = async () => await isStill() && Date.now() - stirred > 450 && await run(`Boolean(document.querySelector('main, form')?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility())`);

let hand = [width * 0.5, height * 0.62];
let lately = null;
const ease = (part) => (part < 0.5 ? 4 * part ** 3 : 1 - ((-2 * part + 2) ** 3) / 2);
const place = async ([x, y]) => { hand = [x, y]; await run(`{ const hand = document.getElementById('the-hand'); if (hand) hand.style.translate = '${x}px ${y}px'; }`); if (width >= 600) lately = send('Input.dispatchMouseEvent', { type: 'mouseMoved', x, y }); }; // It is answered with the next frame.
const show = (isThere) => run(`document.getElementById('the-hand')?.style.setProperty('opacity', '${isThere ? 1 : 0}')`);
/** Where something stands: two parts of the window, or the middle of what a pattern finds. */
async function find(what, more) {
    if (typeof what === 'number') return [what * width, more * height];
    const at = await run(`(() => { const [pattern, words] = ${JSON.stringify(what.split(' :: '))}; const all = [...document.querySelectorAll(pattern)].filter((el) => el.checkVisibility() && (!words || el.innerText.includes(words))); const box = all[0]?.getBoundingClientRect(); return box ? [box.x + box.width / 2, box.y + box.height / 2] : null; })()`);
    if (!at) console.log(`  nothing is found by ${what}`);

    return at;
}
async function move(to, seconds) { const from = hand; const many = Math.max(1, Math.round(seconds * 60)); for (let one = 1; one <= many; one++) { const part = ease(one / many); await place([from[0] + (to[0] - from[0]) * part, from[1] + (to[1] - from[1]) * part]); await tick(); } if (lately) await drawn(lately); }

const acts = {
    rest: async (seconds) => { for (let one = 0; one < seconds * 60; one++) await tick(); },
    move: async (what, ...more) => { const to = await find(what, more[0]); await show(true); if (to) await move(to, (typeof what === 'number' ? more[1] : more[0]) ?? 0.7); },
    press: async (what, seconds = 0.6) => {
        const to = await find(what);
        if (!to) return;
        await show(true); await move(to, seconds);
        if (width < 600) for (const [type, touchPoints] of [['touchStart', [{ x: to[0], y: to[1] }]], ['touchEnd', []]]) { await drawn(send('Input.dispatchTouchEvent', { type, touchPoints })); await tick(); } else for (const type of ['mousePressed', 'mouseReleased']) { await drawn(send('Input.dispatchMouseEvent', { type, x: to[0], y: to[1], button: 'left', clickCount: 1 })); await tick(); }
        await until(isStill, 15_000);
    },
    scroll: async (far, seconds = 1.2) => {
        const from = await run('scrollY'), many = Math.round(seconds * 60);
        for (let one = 1; one <= many; one++) { await run(`scrollTo({ top: ${from + far * ease(one / many)}, behavior: 'instant' })`); await tick(); }
        await until(isStill, 10_000);
    },
    key: async (key) => { for (const type of ['keyDown', 'keyUp']) await drawn(send('Input.dispatchKeyEvent', { type, key, code: key })); await tick(); },
    write: async (text) => { for (const sign of text) { await drawn(send('Input.insertText', { text: sign })); for (let one = 0; one < 5; one++) await tick(); } await until(isStill, 10_000); },
    run: async (expression) => { await run(expression); await until(isStill, 10_000); },
};

for (const { say = '', go, last: long, do: list = [] } of scenes) {
    const [began, end] = [turn, turn + Math.round(long * 60)];
    if (go) {
        await show(false);
        if (frames === 0) { await fromNow(); await drawn(send('Page.navigate', { url: base + go })); await until(hasCome); } else {
            // Whoever walks through the application leaves the page where they press, and its skeleton is seen for a moment.
            await run(`{ scrollTo({ top: 0, behavior: 'instant' }); document.querySelector('#app').__vue_app__.config.globalProperties.$router.push(${JSON.stringify(go)}); }`);
            for (let one = 0; one < 10; one++) await tick();
            stirred = Date.now();
            if (!await until(hasCome)) console.log(`  ${go} is still on its way`);
        }
    }
    for (const [what, ...more] of list) if (turn < end) await acts[what](...more);
    if (turn > end) console.log(`  "${say || go}" takes ${((turn - began) / 60).toFixed(1)} seconds, not ${long}: the two films would part here`);
    while (turn < end) await tick();
}
film.stdin.end();
await once(film, 'close');
await browser.close();
writeFileSync(`${OUT}.json`, JSON.stringify({ scenes: scenes.map(({ say, go, last: long }) => ({ say, go, last: long })), width, height, rate }));
console.log(`${OUT}: ${(frames / rate).toFixed(1)} seconds in ${frames} pictures, ${width} by ${height}`);
