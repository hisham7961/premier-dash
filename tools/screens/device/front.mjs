// front.mjs PORT BEHIND — stands before the server of the walk, as nginx does before the one of the house: PHP's own hangs up on
// a line that has rested, and what a telephone asks in that very moment is lost. Here every line stays open.
import { createServer, request } from 'node:http';

const [port, behind] = process.argv.slice(2).map(Number);
const front = createServer((asked, answer) => {
    const on = request({ host: '127.0.0.1', port: behind, method: asked.method, path: asked.url, headers: { ...asked.headers, connection: 'close' } }, (said) => {
        const { connection: _, ...headers } = said.headers;
        answer.writeHead(said.statusCode, headers);
        said.pipe(answer);
    });
    on.on('error', () => { if (answer.headersSent) answer.destroy(); else answer.writeHead(502).end(); });
    asked.pipe(on);
});
Object.assign(front, { keepAliveTimeout: 15 * 60_000, headersTimeout: 16 * 60_000, requestTimeout: 0 });
front.listen(port, '127.0.0.1');
