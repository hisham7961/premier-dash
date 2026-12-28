/** What the scripts of this folder share: the Dart files of the phone, and their imports. */
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

export const MOBILE = join(dirname(fileURLToPath(import.meta.url)), '../../mobile');

/** Every Dart file under `where`, by its path from `mobile/`. */
export function filesOf(where) {
    return readdirSync(join(MOBILE, where), { recursive: true, withFileTypes: true })
        .filter((one) => one.isFile() && one.name.endsWith('.dart'))
        .map((one) => relative(MOBILE, join(one.parentPath, one.name)))
        .sort();
}

export const read = (file) => readFileSync(join(MOBILE, file), 'utf8');

/** Where the bracket that opens at `at` closes. Strings and comments in between are passed over. */
export function closes(text, at) {
    const pairs = { '(': ')', '[': ']', '{': '}' };
    const open = [];
    for (let i = at; i < text.length; i++) {
        const c = text[i];
        if (c === '/' && text[i + 1] === '/') {
            i = text.indexOf('\n', i);
        } else if (c === "'" || c === '"') {
            const long = text.startsWith(c.repeat(3), i) ? c.repeat(3) : c;
            const raw = text[i - 1] === 'r';
            for (i += long.length; !text.startsWith(long, i); i++) {
                if (raw) continue;
                if (text[i] === '\\') i++;
                else if (text[i] === '$' && text[i + 1] === '{') i = closes(text, i + 1);
            }
            i += long.length - 1;
        } else if (pairs[c]) {
            open.push(pairs[c]);
        } else if (open.length && c === open.at(-1)) {
            open.pop();
            if (!open.length) return i;
        }
    }
    throw new Error('A bracket is left open.');
}

/** What stands between commas at the top of `inside`. */
export function argumentsOf(inside) {
    const found = [];
    let from = 0;
    for (let i = 0; i < inside.length; i++) {
        if ('([{'.includes(inside[i]) || inside[i] === "'" || inside[i] === '"') {
            i = "'\"".includes(inside[i]) ? endOfString(inside, i) : closes(inside, i);
        } else if (inside[i] === ',') {
            found.push(inside.slice(from, i));
            from = i + 1;
        }
    }
    found.push(inside.slice(from));
    return found.map((one) => one.trim()).filter(Boolean);
}

function endOfString(text, at) {
    const c = text[at];
    let i = at + 1;
    for (; text[i] !== c; i++) {
        if (text[i] === '\\') i++;
        else if (text[i] === '$' && text[i + 1] === '{') i = closes(text, i + 1);
    }
    return i;
}

/** The text with `target`, a file of `mobile/lib`, among its imports, unless one of `also` gives the same. */
export function importing(text, file, target, also = ['kit/kit.dart']) {
    if (also.some((one) => new RegExp(`import '[^']*${one.replaceAll('.', '\\.')}';`).test(text))) return text;
    let path = relative(dirname(file), target);
    if (!file.startsWith('lib/')) path = `package:premier_dashboard/${relative('lib', target)}`;
    if (new RegExp(`import '${path.replaceAll('.', '\\.')}'( hide [^;]*)?;`).test(text)) return text;
    const all = [...text.matchAll(/^import [^;]*;\n/gm)];
    const own = all.filter((one) => !/^import '(dart|package):/.test(one[0]));
    if (!own.length) {
        const last = all.at(-1);
        const at = last.index + last[0].length;
        return `${text.slice(0, at)}\nimport '${path}';\n${text.slice(at)}`;
    }
    const after = own.filter((one) => one[0].slice(8) < path).at(-1);
    const at = after ? after.index + after[0].length : own[0].index;
    return `${text.slice(0, at)}import '${path}';\n${text.slice(at)}`;
}
