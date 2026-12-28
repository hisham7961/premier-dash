/*
 * What a tour wrote down of the pages, and under which name.
 */
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { gunzipSync } from 'node:zlib';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const plain = (text) => text.replace(/^\//, '').replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '');

/** The name of a file for one opening, and for one sight of it: whose, which page, in which language, theme and width, and by which presses. */
export function fileName({ reader, address, language, width, state = 'ordinary' }, theme = null, path = []) {
    const page = plain(address) || 'start';
    const way = path.map(plain).join('~');
    // A way through a page has no end, and a file's name has one.
    const short = (text, most) => (text.length <= most ? text : `${text.slice(0, most - 9)}-${createHash('sha256').update(text).digest('hex').slice(0, 8)}`);

    return [reader, short(page, 70), way ? short(way, 50) : null, state === 'ordinary' ? null : `is-${state}`, language, theme, width].filter(Boolean).join('.');
}

/** Everything a run took down in a folder. */
export function toldIn(folder) {
    const at = existsSync(join(folder, 'says')) ? join(folder, 'says') : folder;

    return readdirSync(at).filter((name) => name.endsWith('.json')).sort().map((name) => JSON.parse(readFileSync(join(at, name), 'utf8')));
}

/** Where the repository keeps what the release before the redesign said (`docs/design/coverage/before`). */
export const BEFORE = fileURLToPath(new URL('../../../docs/design/coverage/before', import.meta.url));

/** What the release before said, as the repository keeps it: one packed file for each center. */
export function keptBefore(part = 'web') {
    return readdirSync(BEFORE).filter((name) => name.startsWith(`${part}-`) && name.endsWith('.json.gz')).flatMap((name) => JSON.parse(gunzipSync(readFileSync(join(BEFORE, name)))));
}
