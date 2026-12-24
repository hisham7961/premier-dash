// The browser of the research, as a service that is handed one address at a time.
//
// It knows no company, no person and no reason, holds no secret and keeps nothing between two addresses.
import { createServer } from 'node:http';
import { render } from './browser.mjs';
import { isPublicName } from './addresses.mjs';

const port = Number(process.env.RENDERER_PORT ?? 3100);
const listensOn = process.env.RENDERER_LISTEN ?? '0.0.0.0';
const most = {
    seconds: Number(process.env.RENDERER_SECONDS ?? 20),
    bytes: Number(process.env.RENDERER_BYTES ?? 8 * 1024 * 1024),
    requests: Number(process.env.RENDERER_REQUESTS ?? 120),
};
const atOnce = Number(process.env.RENDERER_AT_ONCE ?? 1);
let busy = 0;

const under = (said, ceiling) => (Number.isInteger(said) && said > 0 ? Math.min(said, ceiling) : ceiling);

function read(asked) {
    const to = URL.canParse(String(asked?.address)) ? new URL(asked.address) : null;

    if (to === null || to.protocol !== 'https:' || to.port !== '' || to.username !== '' || to.password !== '' || !isPublicName(to.hostname)) {
        return null;
    }

    return {
        address: to.href,
        agent: /^[\x20-\x7e]{3,300}$/.test(String(asked.agent)) ? asked.agent : 'PremierDashReader/1.0',
        seconds: under(asked.seconds, most.seconds),
        bytes: under(asked.bytes, most.bytes),
        requests: under(asked.requests, most.requests),
    };
}

const service = createServer({ maxHeaderSize: 8_192 }, async (request, answer) => {
    const say = (status, told) => answer.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify(told));

    if (request.method === 'GET' && request.url === '/health') {
        return say(200, { ready: busy < atOnce, sandbox: process.env.RENDERER_SANDBOX !== 'off' });
    }

    if (request.method !== 'POST' || request.url !== '/render') {
        return say(404, { no: 'nothing_here' });
    }

    let body = '';

    for await (const part of request) {
        body += part;

        if (body.length > 8_192) {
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

    if (busy >= atOnce) {
        return say(503, { no: 'busy' });
    }

    busy += 1;

    try {
        say(200, await render(asked));
    } catch (error) {
        process.stdout.write(`${String(error.message).slice(0, 300)}\n`);
        say(500, { no: 'broken_off' });
    } finally {
        busy -= 1;
    }
});

service.listen(port, listensOn, () => process.stdout.write(`listening on ${service.address().port}\n`));
process.on('SIGTERM', () => process.exit(0));
