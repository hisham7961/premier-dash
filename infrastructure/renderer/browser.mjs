// Opens one address in a browser of its own and gives back the page as it then stands.
//
// The browser is started for this address with an empty profile, reaches the web through the gate and
// through nothing else, there only the hosts its page was let through to, and is gone with everything it
// kept when the page has been read. It may ask and look. It sends no form, answers no question, opens no
// second window, saves no file.
import { spawn } from 'node:child_process';
import { X509Certificate, createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { closedBy } from './closed.mjs';
import { wayOut } from './way.mjs';

const program = process.env.RENDERER_BROWSER ?? '/usr/bin/chromium';
const gate = process.env.RENDERER_GATE ?? 'http://gate:3128';

const TIMED_OUT = 'timed_out';

/** What a page of words needs. Pictures, films, letters, icons, pings and lasting connections are left out. */
const ASKED_FOR = new Set(['Document', 'Script', 'Stylesheet', 'XHR', 'Fetch', 'Preflight']);

// Not a guard: the guards are what the browser may ask for and the gate. This keeps a page from trying.
const BEFORE_EACH_PAGE = `(() => {
    const nothing = () => {};
    for (const name of ['WebSocket', 'WebTransport', 'RTCPeerConnection', 'webkitRTCPeerConnection', 'EventSource', 'SharedWorker']) { try { delete window[name]; } catch {} }
    window.open = () => null;
    HTMLFormElement.prototype.submit = nothing;
    HTMLFormElement.prototype.requestSubmit = nothing;
    window.addEventListener('submit', (event) => { event.preventDefault(); event.stopImmediatePropagation(); }, true);
})();`;

/** How long after its time a page may still be handed over, in milliseconds. Then its browser is ended, whatever it is doing. */
export const GRACE = 3_000;

// The authority of a proxy that opens what passes through it, and no other certificate that fails.
const trusted = process.env.RENDERER_AUTHORITY
    ? createHash('sha256').update(new X509Certificate(readFileSync(process.env.RENDERER_AUTHORITY)).publicKey.export({ type: 'spki', format: 'der' })).digest('base64') : null;

function flags(profile, way) {
    const all = [
        '--headless=new', '--remote-debugging-pipe', `--user-data-dir=${profile}`,
        // Also what a page asks of this machine itself goes to the gate, which refuses it.
        `--proxy-server=${way.at}`, '--proxy-bypass-list=<-loopback>',
        `--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE ${new URL(way.at).hostname}`,
        '--disable-quic', '--force-webrtc-ip-handling-policy=disable_non_proxied_udp', '--dns-prefetch-disable', '--no-pings',
        '--disable-extensions', '--disable-component-extensions-with-background-pages', '--disable-component-update', '--disable-background-networking',
        '--disable-sync', '--disable-default-apps', '--disable-client-side-phishing-detection', '--disable-domain-reliability', '--metrics-recording-only',
        '--disable-breakpad', '--no-first-run', '--no-default-browser-check', '--password-store=basic', '--use-mock-keychain', '--deny-permission-prompts',
        '--disable-features=Translate,OptimizationHints,MediaRouter,InterestFeedContentSuggestions,AutofillServerCommunication,CertificateTransparencyComponentUpdater,PrivacySandboxSettings4',
        '--disable-gpu', '--mute-audio', '--hide-scrollbars', '--disable-dev-shm-usage', '--renderer-process-limit=2',
        `--js-flags=--max-old-space-size=${Number(process.env.RENDERER_SCRIPT_MEMORY ?? 256)}`, '--window-size=1280,1600',
    ];

    trusted !== null && all.push(`--ignore-certificate-errors-spki-list=${trusted}`);

    // The browser keeps every page in a cell. Off only where the machine cannot build one, and said aloud.
    if (process.env.RENDERER_SANDBOX === 'off') {
        all.push('--no-sandbox');
    }

    // Without a page to begin with it opens its own first one, which asks its maker for news.
    return [...all, 'about:blank'];
}

/** The browser's own language, over two pipes, so that it listens on no port. */
function speakTo(child) {
    const waiting = new Map();
    const heard = [];
    let next = 0;
    let rest = Buffer.alloc(0);

    child.stdio[4].on('data', (bytes) => {
        rest = Buffer.concat([rest, bytes]);

        for (let end = rest.indexOf(0); end >= 0; end = rest.indexOf(0)) {
            const said = JSON.parse(rest.subarray(0, end).toString());
            rest = rest.subarray(end + 1);

            if (said.id !== undefined) {
                const { resolve, reject } = waiting.get(said.id) ?? {};
                waiting.delete(said.id);
                said.error ? reject?.(new Error(said.error.message)) : resolve?.(said.result);
            } else {
                heard.forEach((listen) => listen(said.method, said.params, said.sessionId));
            }
        }
    });
    child.stdio[3].on('error', () => {});
    child.once('close', () => waiting.forEach(({ reject }) => reject(new Error('the browser ended'))));

    return {
        ask: (method, params = {}, sessionId = undefined) => new Promise((resolve, reject) => {
            const id = (next += 1);
            waiting.set(id, { resolve, reject });
            child.stdio[3].write(`${JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) })}\0`);
        }),
        hear: (listen) => heard.push(listen),
    };
}

/**
 * @param {{address: string, agent: string, seconds: number, bytes: number, requests: number, closed: object}} asked
 * @returns {Promise<object>} the page, `complete` where nothing of it was still on its way, or `no` with a word that says why there is none
 */
export async function render(asked) {
    const began = Date.now();
    const profile = await mkdtemp(join(tmpdir(), 'page-'));
    const way = await wayOut(gate, asked.address);
    const child = spawn(program, flags(profile, way), { stdio: ['ignore', 'ignore', 'ignore', 'pipe', 'pipe'], detached: true, env: { HOME: profile, PATH: process.env.PATH, LANG: 'C.UTF-8', TMPDIR: profile } });
    const counts = { requests: 0, refused: 0, bytes: 0 };
    const told = (more) => ({ ...counts, milliseconds: Date.now() - began, ...more });
    const ended = new Promise((_, reject) => {
        child.once('error', () => reject(new Error('the browser did not start')));
        child.once('close', () => reject(new Error('the browser ended')));
    });
    ended.catch(() => {});
    // A page can keep its own thread busy for ever, and then nothing that is asked about it is answered.
    let last = null;
    const tooLong = new Promise((_, reject) => { last = setTimeout(() => reject(new Error(TIMED_OUT)), asked.seconds * 1_000 + GRACE); });
    tooLong.catch(() => {});
    const gone = new Promise((resolve) => { child.once('exit', resolve).once('error', resolve); });

    try {
        return told(await Promise.race([look(speakTo(child), asked, counts, began, way), ended, tooLong]));
    } catch (error) {
        return told({ no: error.message === TIMED_OUT ? TIMED_OUT : 'broken_off', because: String(error.message).slice(0, 200) });
    } finally {
        clearTimeout(last);

        try {
            process.kill(-child.pid, 'SIGKILL');
        } catch { /* it is gone already */ }

        way.close();

        // What is still ending would write its folder anew.
        await Promise.race([gone, new Promise((resolve) => { setTimeout(resolve, 2_000); })]);
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 }).catch(() => {});
    }
}

async function look({ ask, hear }, asked, counts, began, way) {
    const site = new URL(asked.address).host;
    const until = began + asked.seconds * 1_000;
    const page = { status: 0, headers: {}, address: asked.address };
    const open = new Set();
    let [main, frame, no, loaded, moves, quietSince, complete] = [null, null, null, false, 0, Date.now(), false];
    let finish = () => {};
    const over = new Promise((resolve) => { finish = resolve; });
    const end = (why) => {
        no ??= why;
        finish();
    };

    const judge = ({ request, resourceType, frameId }) => {
        const to = new URL(request.url);
        const isPage = resourceType === 'Document';

        // A form that is sent, a frame of somebody else, a window: none of it is reading this page.
        if (to.protocol !== 'https:' || !['GET', 'HEAD', 'OPTIONS'].includes(request.method) || !ASKED_FOR.has(resourceType) || (isPage && frameId !== frame)) {
            return false;
        }

        if (isPage && to.host !== site) {
            end('led_elsewhere');

            return false;
        }

        const closed = closedBy(to, new URL(asked.address).hostname, asked.closed);

        if (closed !== null) {
            // A page may ask for more than it may have. One that goes there itself is no longer this page.
            isPage && end(closed);

            return false;
        }

        // A page that goes on sending the reader round.
        if (isPage && (moves += 1) > 6) {
            end('goes_round');

            return false;
        }

        way.letThrough(request.url);

        return true;
    };

    const prepare = async (session) => {
        await ask('Fetch.enable', { patterns: [{ urlPattern: '*' }] }, session);
        await ask('Network.enable', {}, session);
        await ask('Network.setBypassServiceWorker', { bypass: true }, session).catch(() => {});
        await ask('Network.setBlockedURLs', { urls: ['ws://*', 'wss://*'] }, session).catch(() => {});
        // The name we give, in every place where a browser gives one.
        await ask('Emulation.setUserAgentOverride', { userAgent: asked.agent, userAgentMetadata: { brands: [{ brand: asked.agent.split('/')[0], version: '1' }], platform: '', platformVersion: '', architecture: '', model: '', mobile: false } }, session).catch(() => {});
    };

    hear((method, params, session) => {
        switch (method) {
            case 'Fetch.requestPaused': {
                counts.requests += 1;
                const may = counts.requests <= asked.requests && judge(params);
                counts.refused += may ? 0 : 1;
                (may ? ask('Fetch.continueRequest', { requestId: params.requestId }, session)
                    : ask('Fetch.failRequest', { requestId: params.requestId, errorReason: 'BlockedByClient' }, session)).catch(() => {});
                break;
            }
            case 'Network.requestWillBeSent':
                open.add(params.requestId);
                break;
            case 'Network.dataReceived':
                counts.bytes += params.dataLength;
                counts.bytes > asked.bytes && end('too_large');
                break;
            case 'Network.responseReceived':
                if (session === main && params.type === 'Document' && params.frameId === frame) {
                    Object.assign(page, { status: params.response.status, address: params.response.url });
                    page.headers = Object.fromEntries(Object.entries(params.response.headers).map(([name, value]) => [name.toLowerCase(), String(value).slice(0, 2_000)]));
                }
                break;
            case 'Network.loadingFinished':
            case 'Network.loadingFailed':
                open.delete(params.requestId);
                quietSince = Date.now();
                break;
            case 'Page.loadEventFired':
                loaded = true;
                quietSince = Date.now();
                break;
            case 'Page.javascriptDialogOpening':
                ask('Page.handleJavaScriptDialog', { accept: false }, session).catch(() => {});
                break;
            case 'Page.frameRequestedNavigation':
                params.reason.startsWith('formSubmission') && ask('Page.stopLoading', {}, session).catch(() => {});
                break;
            case 'Target.attachedToTarget':
                if (params.targetInfo.targetId !== frame) {
                    (params.targetInfo.type === 'page' ? ask('Target.closeTarget', { targetId: params.targetInfo.targetId })
                        : prepare(params.sessionId).then(() => ask('Runtime.runIfWaitingForDebugger', {}, params.sessionId))).catch(() => {});
                }
                break;
            case 'Inspector.targetCrashed':
            case 'Target.targetCrashed':
                end('broken_off');
                break;
            default:
        }
    });

    await ask('Browser.setDownloadBehavior', { behavior: 'deny' });
    frame = (await ask('Target.createTarget', { url: 'about:blank' })).targetId;
    main = (await ask('Target.attachToTarget', { targetId: frame, flatten: true })).sessionId;
    await ask('Target.setAutoAttach', { autoAttach: true, waitForDebuggerOnStart: true, flatten: true });
    await ask('Target.setAutoAttach', { autoAttach: true, waitForDebuggerOnStart: true, flatten: true }, main);
    await prepare(main);
    await ask('Page.enable', {}, main);
    await ask('Page.setInterceptFileChooserDialog', { enabled: true }, main).catch(() => {});
    await ask('Page.addScriptToEvaluateOnNewDocument', { source: BEFORE_EACH_PAGE }, main);

    ask('Page.navigate', { url: asked.address }, main).then(({ errorText }) => errorText && end(errorText.includes('CERT') ? 'certificate' : 'no_connection')).catch(() => {});

    const clock = setInterval(() => {
        const isQuiet = loaded && open.size === 0 && Date.now() - quietSince > 700;
        // Some pages never fall quiet. What stands after a while without anything new is the page, and the
        // while is as long as a slow shop takes to say its prices.
        const isEnough = loaded && Date.now() - quietSince > 8_000;
        complete = isQuiet;
        (isQuiet || isEnough || Date.now() > until) && finish();
    }, 100);
    await over;
    clearInterval(clock);

    if (no !== null || page.status === 0) {
        return { no: no ?? TIMED_OUT };
    }

    const { root } = await ask('DOM.getDocument', { depth: 0 }, main);
    const { outerHTML } = await ask('DOM.getOuterHTML', { nodeId: root.nodeId }, main);

    return Buffer.byteLength(outerHTML) > asked.bytes ? { no: 'too_large' } : { ...page, html: outerHTML, complete };
}
