// The way out of one browser for the length of one page: it leads to the hosts that page was allowed to
// ask, and to nobody else.
//
// A browser asks for things that no page told it to: what its maker has to say, what it might offer its
// user, a line opened in case somebody needs it. Which these are changes with every release, so they are
// not named here. What was not let through for the page does not leave. The gate behind this judges every
// address once more, and does so for whatever gets past here.
import { createServer } from 'node:http';
import { connect } from 'node:net';

const nameOf = (address) => (URL.canParse(address) ? new URL(address).hostname.replace(/\.$/, '') : null);

/**
 * @param {string} gate where every tunnel goes on to
 * @param {string} page the address that is opened
 * @returns {Promise<{at: string, letThrough: (address: string) => void, close: () => void}>}
 */
export async function wayOut(gate, page) {
    const to = new URL(gate);
    const hosts = new Set([nameOf(page)]);
    const lines = new Set();
    const way = createServer({ maxHeaderSize: 8_192 }, (_, answer) => answer.writeHead(403, { 'Content-Length': 0, Connection: 'close' }).end());

    way.on('connect', (request, near, begun) => {
        near.on('error', () => near.destroy());

        if (!hosts.has(nameOf(`https://${request.url}`))) {
            near.end('HTTP/1.1 403 No\r\nContent-Length: 0\r\nConnection: close\r\n\r\n');

            return;
        }

        const far = connect({ host: to.hostname, port: Number(to.port || 3128) }, () => {
            far.write(`CONNECT ${request.url} HTTP/1.1\r\nHost: ${request.url}\r\n\r\n`);
            begun.length > 0 && far.write(begun);
            near.pipe(far);
            far.pipe(near);
        });

        for (const [one, other] of [[near, far], [far, near]]) {
            lines.add(one);
            one.on('error', () => other.destroy());
            one.once('close', () => {
                lines.delete(one);
                other.destroy();
            });
        }
    });

    await new Promise((resolve, reject) => { way.once('error', reject).listen(0, '127.0.0.1', resolve); });

    return {
        at: `http://127.0.0.1:${way.address().port}`,
        letThrough: (address) => hosts.add(nameOf(address)),
        close: () => {
            way.close();
            lines.forEach((one) => one.destroy());
        },
    };
}
