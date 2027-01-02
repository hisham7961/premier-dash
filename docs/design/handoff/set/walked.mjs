// walked.mjs : what was fetched of the pages of a centre, for still.mjs, hides.mjs and writes.mjs; nobody starts it by itself.
// AWAY names one folder of answers, and then that one alone is read. Without it every folder a proof may have been brought into is looked at: tmp/design/away (away.sh, told.sh) and tmp/design/all (unexplained.sh: a folder for each
// of the four large centres, the small ones together in `rest`); with --words tmp/design/words, where what the first window alone said lies apart.
// Of each page stands what was fetched last, so that one page brought later neither hides the others of its centre nor is hidden by them. A page that was only passed by on the way to another never takes the place of one that was
// gone through with everything pressed (lay.py keeps the same rule). Until 2 January 2027 one folder was chosen for the whole centre: after the first small proof the rest of it was answered with "0 lines".
import { closeSync, existsSync, openSync, readFileSync, readSync, readdirSync, statSync } from 'node:fs';
import { basename, join } from 'node:path';

const D = '/tmp/premier-v4/tmp/design';
const pieceOf = (path, size, isEnd = false) => { const at = openSync(path, 'r'), some = Buffer.alloc(size); try { return some.toString('utf8', 0, readSync(at, some, 0, size, isEnd ? Math.max(0, statSync(path).size - size) : 0)); } finally { closeSync(at); } };
/** The name of a page stands in the first line of what was taken down of it, and `look` last where it was only looked at. */
const nameIn = (path) => /"name":"([^"]+)"/.exec(pieceOf(path, 600))?.[1] ?? JSON.parse(readFileSync(path, 'utf8')).name ?? '';
const isLookedAt = (path) => pieceOf(path, 60, true).includes('"look":');
const filesIn = (at) => (existsSync(at) ? readdirSync(at).filter((one) => one.endsWith('.json')).map((one) => join(at, one)) : []);
const inOrder = (paths) => paths.sort((a, b) => (basename(a) < basename(b) ? -1 : basename(a) > basename(b) ? 1 : 0));
const kept = (at) => (existsSync(at) ? readdirSync(at) : []);

export function walked({ center, isPhone = false, isWords = false }) {
    const phone = isPhone ? '-phone' : '', side = isPhone ? 'app' : 'web';
    const whole = center ? [`${side}-${center}`, `${side}-rest`] : kept(`${D}/all`).filter((one) => one.startsWith(`${side}-`));
    const folders = process.env.AWAY ? [process.env.AWAY] : isWords ? [`${D}/words`] : [`${D}/away`, ...whole.map((one) => `${D}/all/${one}`)];
    const pages = new Map();

    for (const folder of folders) {
        const home = join(folder, `after-design${phone}`), here = new Map();

        for (const of of center ? [center] : kept(home)) for (const path of filesIn(join(home, of, 'says'))) {
            const name = nameIn(path), its = here.get(name) ?? here.set(name, { folder, of, files: [], on: 0, isPressed: false }).get(name);
            its.files.push(path); its.on = Math.max(its.on, statSync(path).mtimeMs); its.isPressed ||= !isLookedAt(path);
        }
        for (const [name, its] of here) {
            const one = pages.get(name);
            if (!one || (its.isPressed && !one.isPressed) || (its.isPressed === one.isPressed && its.on > one.on)) pages.set(name, its);
        }
    }
    const past = new Map(), pastOf = (folder) => past.get(folder) ?? past.set(folder, Map.groupBy(filesIn(join(folder, `before${phone}/says`)), nameIn)).get(folder);

    return {
        pages,
        /** Where each file of today's pages lies, and those of the release before for the same pages: out of the same proof where that brought them. */
        after: (isWanted = () => true) => inOrder([...pages].filter(([name]) => isWanted(name)).flatMap(([, { files }]) => files)),
        before: (isWanted = () => true) => inOrder([...pages].filter(([name]) => isWanted(name)).flatMap(([name, { folder }]) => [folder, ...folders].map((one) => pastOf(one).get(name)).find(Boolean) ?? [])),
        /** When a page was fetched: what was mended since stands in it still. */
        seenOn: (name) => (pages.has(name) ? new Date(pages.get(name).on).toISOString().slice(5, 16).replace('T', ' ') : ''),
    };
}
export const read = (path) => JSON.parse(readFileSync(path, 'utf8'));
/** Nothing that was asked for lies anywhere: that is no "nothing is open". */
export const nothingFetched = (center, pattern, phone) => { console.error(`NOTHING WAS FETCHED of ${center}${phone}${pattern === '.' ? '' : ` for ${pattern}`}: unexplained/README.md says how (told.sh, unexplained.sh). This is no "nothing is open".`); process.exit(3); };
