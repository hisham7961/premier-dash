/*
 * What a tour wrote down of the pages, and under which name.
 */
import { existsSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { brotliCompressSync, brotliDecompressSync, constants } from 'node:zlib';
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

/**
 * Every file of a run that says of these pages that they were told: the page's own, and that of each stop which only led to it.
 * What is to be opened once more is opened only where none of them is left. In the app two shares of a walk can come to a page by a
 * press at the same time: the first tells it, the second writes down that it was told, and that alone would keep it from being told again.
 */
export const filesOf = (told, pages) => [
    ...pages.map((one) => fileName(one)),
    ...told.filter(({ led, reader, language, width }) => led && pages.some((one) => one.page === led && one.reader === reader && one.language === language && one.width === width))
        .map((one) => fileName({ ...one, address: `menu ${one.stop}` })),
].map((name) => `${name}.json`);

/** Where the repository keeps what the release before the redesign said (`docs/design/coverage/before`). */
export const BEFORE = fileURLToPath(new URL('../../../docs/design/coverage/before', import.meta.url));

const windowOf = ({ reader, language, width }) => `${reader} ${language} ${width}`;
const isFrame = ({ part }) => part === 'frame';
const alike = (one) => [one.kind, one.v ?? one.to ?? one.role ?? one.type ?? '', one.n].join(' ');

/**
 * What a run took down, made small enough for the repository: what was said, asked and brought by a press, without
 * what only that run needs. What stands round every page is kept once for each reader and window.
 */
export function packed(records) {
    const frames = {};
    const pages = records.filter(({ things }) => things).map((record) => {
        const { address, page, name, reader, language, width, asks, things, presses, rounds, left, stop, from } = record;
        const round = frames[windowOf(record)] ??= [];
        for (const { round: at, also, ...one } of things.filter(isFrame)) if (!round.some((other) => alike(other) === alike(one))) round.push(one);

        return { address, page, name, reader, language, width, asks, things: things.filter((one) => !isFrame(one)), presses, rounds, left, ...(stop ? { stop } : {}), ...(from ? { from } : {}) };
    });

    return { frames, pages };
}

/** The same as a run hands it back. */
export const unpacked = ({ frames, pages }) => pages.map((page) => ({ ...page, things: [...page.things, ...(frames[windowOf(page)] ?? [])] }));

/** Writes what a run says into the repository, a file for each center. */
export function keep(records, part, centerOf, folder = BEFORE) {
    mkdirSync(folder, { recursive: true });
    for (const name of readdirSync(folder)) if (name.startsWith(`${part}-`) && name.endsWith('.json.br')) rmSync(join(folder, name));
    let size = 0;
    for (const [center, mine] of Map.groupBy(records, centerOf)) {
        const bytes = brotliCompressSync(JSON.stringify(packed(mine)), { params: { [constants.BROTLI_PARAM_QUALITY]: 11, [constants.BROTLI_PARAM_LGWIN]: 24, [constants.BROTLI_PARAM_MODE]: constants.BROTLI_MODE_TEXT } });
        writeFileSync(join(folder, `${part}-${center}.json.br`), bytes);
        size += bytes.length;
    }

    return size;
}

/** What the release before said, as the repository keeps it: one packed file for each center. */
export function keptBefore(part = 'web', folder = BEFORE) {
    return readdirSync(folder).filter((name) => name.startsWith(`${part}-`) && name.endsWith('.json.br')).flatMap((name) => unpacked(JSON.parse(brotliDecompressSync(readFileSync(join(folder, name))))));
}
