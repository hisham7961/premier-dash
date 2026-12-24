// The browser's only way out: it opens tunnels, and only to a public address on port 443.
//
// It looks a name up once, judges every address the name has, and connects to exactly one of those. So a
// page cannot reach a machine inside by its address, by a name that points there, or by a name that
// changes its answer between two questions. It opens nothing that passes through it and keeps nothing.
import { createServer } from 'node:http';
import { connect } from 'node:net';
import { Resolver } from 'node:dns/promises';
import { isPublic, isPublicName } from './addresses.mjs';

const port = Number(process.env.GATE_PORT ?? 3128);
const listensOn = process.env.GATE_LISTEN ?? '0.0.0.0';
const mostTunnels = Number(process.env.GATE_TUNNELS ?? 128);
const mostBytes = Number(process.env.GATE_BYTES ?? 16 * 1024 * 1024);
const idle = 1_000 * Number(process.env.GATE_IDLE_SECONDS ?? 20);
// A proxy of the operator behind this one, where a server has no way of its own. It is asked for the
// address that was judged, or for the name where it opens what passes and judges for itself.
const upstream = process.env.GATE_UPSTREAM ? new URL(process.env.GATE_UPSTREAM) : null;
const byName = process.env.GATE_UPSTREAM_BY_NAME === 'true';

// Never opened, whatever a page asks and whatever came with it: the application itself, and what the
// operator keeps out with everything under its name.
const named = (list) => (list ?? '').toLowerCase().split(',').map((one) => one.trim()).filter((one) => one !== '');
const application = URL.canParse(process.env.GATE_APPLICATION ?? '') ? new URL(process.env.GATE_APPLICATION).hostname : null;
const never = named(process.env.GATE_NEVER_HOSTS);
const isClosed = (host) => host === application || never.some((one) => host === one || host.endsWith(`.${one}`));

const resolver = new Resolver({ timeout: 3_000, tries: 2 });
if (process.env.GATE_DNS) {
    resolver.setServers([process.env.GATE_DNS]);
}

let open = 0;
const says = (what, host) => process.stdout.write(`${JSON.stringify({ at: new Date().toISOString(), what, host })}\n`);

/** One public address of a name, or null where any of its addresses is not public. */
async function judged(name) {
    const answers = await Promise.allSettled([resolver.resolve4(name), resolver.resolve6(name)]);
    const all = answers.flatMap((one) => (one.status === 'fulfilled' ? one.value : []));

    if (all.length === 0) {
        return { why: 'does_not_resolve' };
    }

    return all.every(isPublic) ? { address: all[0] } : { why: 'not_public' };
}

function tunnelTo(host, address) {
    if (upstream === null) {
        return new Promise((resolve, reject) => {
            const far = connect({ host: address, port: 443, timeout: idle }, () => resolve(far));
            far.once('error', reject);
        });
    }

    return new Promise((resolve, reject) => {
        const to = byName ? host : address.includes(':') ? `[${address}]` : address;
        const far = connect({ host: upstream.hostname, port: Number(upstream.port || 3128), timeout: idle }, () => {
            const signIn = upstream.username ? `Proxy-Authorization: Basic ${Buffer.from(`${decodeURIComponent(upstream.username)}:${decodeURIComponent(upstream.password)}`).toString('base64')}\r\n` : '';
            far.write(`CONNECT ${to}:443 HTTP/1.1\r\nHost: ${to}:443\r\n${signIn}\r\n`);
        });
        let said = '';
        const listen = (bytes) => {
            said += bytes.toString('latin1');
            const end = said.indexOf('\r\n\r\n');

            if (end < 0 && said.length < 8_192) {
                return;
            }

            far.off('data', listen);

            if (!/^HTTP\/1\.[01] 200/.test(said)) {
                far.destroy();
                reject(new Error('refused'));

                return;
            }

            far.pause();
            const rest = said.slice(end + 4);
            rest !== '' && far.unshift(Buffer.from(rest, 'latin1'));
            resolve(far);
        };
        far.on('data', listen);
        far.once('error', reject);
    });
}

// A request that is no tunnel would be one this program had to read.
const gate = createServer({ maxHeaderSize: 8_192 }, (request, answer) => {
    answer.writeHead(request.url === '/health' ? 200 : 403, { 'Content-Type': 'text/plain' }).end(request.url === '/health' ? 'open' : 'tunnels only');
});

gate.on('connect', async (request, near) => {
    near.on('error', () => near.destroy());
    const refuse = (status, what, host) => {
        says(what, host);
        near.end(`HTTP/1.1 ${status} No\r\nContent-Length: 0\r\nConnection: close\r\n\r\n`);
    };
    const [, name = '', at = ''] = /^([^:]+):(\d+)$/.exec(request.url ?? '') ?? [];
    const host = name.toLowerCase().replace(/\.$/, '');

    if (at !== '443' || !isPublicName(host)) {
        return refuse(403, 'not_a_public_name', host.slice(0, 253));
    }

    if (isClosed(host)) {
        return refuse(403, 'never_opened', host);
    }

    if (open >= mostTunnels) {
        return refuse(503, 'too_many', host);
    }

    open += 1;
    let far = null;
    const close = () => {
        near.destroy();
        far?.destroy();
    };
    near.once('close', () => {
        open -= 1;
        far?.destroy();
    });

    try {
        const { address, why } = await judged(host);

        if (address === undefined) {
            return refuse(why === 'not_public' ? 403 : 502, why, host);
        }

        far = await tunnelTo(host, address);
    } catch {
        return refuse(502, 'no_connection', host);
    }

    let passed = 0;
    far.on('error', close);
    far.on('close', close);
    far.on('data', (bytes) => {
        passed += bytes.length;
        passed > mostBytes && close();
    });
    far.setTimeout(idle, close);
    near.setTimeout(idle, close);

    if (near.destroyed) {
        return close();
    }

    near.write('HTTP/1.1 200 Connection established\r\n\r\n');
    near.pipe(far);
    far.pipe(near);
});

gate.listen(port, listensOn, () => says('open', `${listensOn}:${gate.address().port}`));
process.on('SIGTERM', () => process.exit(0));
