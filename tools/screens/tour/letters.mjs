/*
 * The letters a page asks another server for, handed over from a folder, so that a page is drawn as it
 * is meant to be on a machine that asks nobody. The folder holds `fonts.css`, whose addresses begin with
 * `https://fonts.gstatic.com/`, and the files they name.
 */
import { readFileSync } from 'node:fs';
import { basename, join } from 'node:path';

export function letters(folder) {
    const css = readFileSync(join(folder, 'fonts.css'), 'utf8');
    const open = { 'access-control-allow-origin': '*' };

    return async (window) => {
        await window.route('https://fonts.googleapis.com/**', (route) => route.fulfill({ contentType: 'text/css', headers: open, body: css }));
        await window.route('https://fonts.gstatic.com/**', (route) => route.fulfill({ contentType: 'font/woff2', headers: open, body: readFileSync(join(folder, basename(new URL(route.request().url()).pathname))) }));
    };
}
