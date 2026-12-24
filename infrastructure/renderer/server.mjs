// The browser of the research, as a service that is handed one address at a time.
//
// It knows no company, no person and no reason, holds no secret and keeps nothing between two addresses.
import { createServer } from 'node:http';
import { GRACE, render } from './browser.mjs';
import { isPublicName } from './addresses.mjs';
import { understood } from './closed.mjs';

const port = Number(process.env.RENDERER_PORT ?? 3100);
const listensOn = process.env.RENDERER_LISTEN ?? '0.0.0.0';
const most = {
    seconds: Number(process.env.RENDERER_SECONDS ?? 20),
    bytes: Number(process.env.RENDERER_BYTES ?? 8 * 1024 * 1024),
    requests: Number(process.env.RENDERER_REQUESTS ?? 120),
};
const atOnce = Number(process.env.RENDERER_AT_ONCE ?? 1);
// The rules that come with an address, for as many sites as anybody will close by hand.
const longest = 4 * 1024 * 1024;
const open = new Map();
let next = 0;

/** A page is closed by its own clock. One that is not leaves nothing to wait for. */
const isStuck = () => [...open.values()].some((since) => Date.now() - since > most.seconds * 1_000 + GRACE + 15_000);

const under = (said, ceiling) => (Number.isInteger(said) && said > 0 ? Math.min(said, ceiling) : ceiling);

function read(asked) {
    const to = URL.canParse(String(asked?.address)) ? new URL(asked.address) : null;
    const closed = understood(asked?.closed);

    if (closed === null || to === null || to.protocol !== 'https:' || to.port !== '' || to.username !== '' || to.password !== '' || !isPublicName(to.hostname)) {
        return null;
    }

    return {
        address: to.href,
        agent: /^[\x20-\x7e]{3,300}$/.test(String(asked.agent)) ? asked.agent : 'PremierDashReader/1.0',
        seconds: under(asked.seconds, most.seconds),
        bytes: under(asked.bytes, most.bytes),
        requests: under(asked.requests, most.requests),
        closed,
    };
}

const service = createServer({ maxHeaderSize: 8_192 }, async (request, answer) => {
    const say = (status, told) => answer.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify(told));

    if (request.method === 'GET' && request.url === '/health') {
        // Nobody starts a container anew for being unwell. For having ended, its restart rule does.
        isStuck() && setTimeout(() => process.exit(1), 200);

        return say(isStuck() ? 503 : 200, { ready: open.size < atOnce, sandbox: process.env.RENDERER_SANDBOX !== 'off' });
    }

    if (request.method !== 'POST' || request.url !== '/render') {
        return say(404, { no: 'nothing_here' });
    }

    let body = '';

    for await (const part of request) {
        body += part;

        if (body.length > longest) {
            return say(413, { no: 'not_an_address' });
        }
    }

    let asked = null;

    try {
        asked = read(JSON.parse(body));
    } catch { /* told below */ }

    if (asked === null) {
        return say(422, { no: 'not_an_address' });
    }

    if (open.size >= atOnce) {
        return say(503, { no: 'busy' });
    }

    const page = (next += 1);
    open.set(page, Date.now());

    try {
        say(200, await render(asked));
    } catch (error) {
        process.stdout.write(`${String(error.message).slice(0, 300)}\n`);
        say(500, { no: 'broken_off' });
    } finally {
        open.delete(page);
    }
});

service.listen(port, listensOn, () => process.stdout.write(`listening on ${service.address().port}\n`));
process.on('SIGTERM', () => process.exit(0));
