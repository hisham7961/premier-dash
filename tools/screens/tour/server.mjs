/*
 * The application over a demonstration world, for as long as a tour lasts.
 */
import { spawn } from 'node:child_process';
import { openSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { stop } from './asked.mjs';
import { BACKEND, TREE } from './pages.mjs';

/** What a question that changes nothing is answered. A worker of the server that ends takes its connection with it, and another is asked. */
export async function answered(address, asked, tries = 5) {
    try {
        return await fetch(address, asked);
    } catch (error) {
        if (tries <= 1) throw error;
        await new Promise((done) => { setTimeout(done, 400); });

        return answered(address, asked, tries - 1);
    }
}

/** Starts it where a port was asked for, waits until it answers, and hands back how to stop it. */
export async function served({ flags, base, workers }) {
    let server = null;
    if (flags.serve) {
        if (!/^pd_/.test(process.env.DB_DATABASE ?? '')) stop('--serve looks at the database that DB_DATABASE names, and its name starts with pd_.');
        server = spawn('php', ['-d', 'opcache.enable_cli=1', '-d', 'opcache.max_accelerated_files=30000', '-d', 'opcache.jit=disable', '-d', 'opcache.jit_buffer_size=0', '-S', `127.0.0.1:${flags.serve}`, '-t', 'public', fileURLToPath(new URL('serve.php', import.meta.url))], {
            cwd: BACKEND, stdio: ['ignore', 'ignore', process.env.TOUR_SERVER_LOG ? openSync(process.env.TOUR_SERVER_LOG, 'a') : 'ignore'], detached: true,
            env: { ...process.env, TOUR_TREE: TREE, CACHE_STORE: 'file', SESSION_DRIVER: 'file', QUEUE_CONNECTION: 'sync', APP_URL: base, PHP_CLI_SERVER_WORKERS: String(workers + 2) },
        });
    }
    const stopServer = () => { if (server) try { process.kill(-server.pid); } catch { /* It is gone already. */ } server = null; };
    process.on('exit', stopServer);

    for (let tries = 0; !await fetch(`${base}/up`).then((answer) => answer.ok, () => false); tries++) {
        if (tries > 60) stop(`Nothing answers at ${base}.`);
        await new Promise((done) => { setTimeout(done, 500); });
    }

    return stopServer;
}
