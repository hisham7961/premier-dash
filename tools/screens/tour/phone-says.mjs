/*
 * What a page of the app says and does, read from the tree that `mobile/test/live_says.dart` writes, as
 * the same things that `says.mjs` reads from a page in the browser. So one comparison is good for both.
 *
 * The tree holds the texts that are drawn, each with its box, and what a program that reads the page
 * aloud is given of each part. Which widgets a page is made of is not in it.
 */
import { apart, asked, newIn } from './says.mjs';

const { clean, taken, wordsOf, hasWords, isUnit } = apart();
const cut = (text, length = 200) => (text.length > length ? `${text.slice(0, length)}…` : text);
const PRESSED = new Set(['button', 'link', 'radio', 'checkbox', 'switch']);

/** Everything one sight of a page holds. */
export function saysOf({ tree, layer = 'page' }) {
    const things = [];
    const rounds = [];
    if (!tree) return { things, rounds };

    /* ── The tree, with the way up from each part ───────────────────────────────────────── */

    const all = [];
    const walk = (node, up) => { Object.assign(node, { up, at: all.length }); all.push(node); for (const one of node.k ?? []) walk(one, node); node.end = all.length; };
    walk(tree, null);
    const within = (node) => all.slice(node.at, node.end);
    const above = (node) => { const list = []; for (let one = node; one; one = one.up) list.push(one); return list; };
    const nearest = (node, fits) => above(node).find(fits) ?? null;
    const isPressed = (node) => PRESSED.has(node.u?.r);

    // Figures that are drawn in two parts, as the hundredths in smaller letters, are read as one.
    for (const node of all) {
        const texts = (node.k ?? []).filter((one) => one.t !== undefined && !one.k);
        for (const [at, one] of texts.entries()) {
            const last = texts.slice(0, at).findLast((other) => other.t !== '');
            if (!last?.b || !/[\d.,٫+−-]$/.test(clean(last.t)) || !/^[\d.,٫%]/.test(clean(one.t))) continue;
            const isLine = Math.min(last.b[3], one.b[3]) - Math.max(last.b[1], one.b[1]) > 0;
            if (!isLine || Math.max(one.b[0] - last.b[2], last.b[0] - one.b[2]) > 4) continue;
            last.t = clean(last.t) + clean(one.t);
            last.b = [Math.min(last.b[0], one.b[0]), Math.min(last.b[1], one.b[1]), Math.max(last.b[2], one.b[2]), Math.max(last.b[3], one.b[3])];
            one.t = '';
        }
    }

    const pieces = all.filter(({ t }) => t !== undefined && /[\p{L}\p{N}]/u.test(t));
    for (const piece of pieces) { piece.text = clean(piece.t); piece.words = wordsOf(piece.text); }

    /* ── Where something stands ─────────────────────────────────────────────────────────── */

    const places = all.filter((node) => node.as === 'place');
    const frame = places.length < 2 ? null : above(places[0]).find((node) => places.every((one) => one.at >= node.at && one.at < node.end));
    const isFrame = (node) => frame !== null && node.at >= frame.at && node.at < frame.end && nearest(node, (one) => one.as === 'place') !== null;
    const partOf = (node) => (layer !== 'page' ? 'dialog' : isFrame(node) ? 'frame' : 'page');
    const textIn = (node) => clean(within(node).filter(({ t }) => t).map(({ t }) => t).join(' '));
    const heads = all.filter(({ u }) => u?.head).map((node) => ({ node, words: cut(clean(pieces.find((one) => one.at >= node.at && one.at < node.end)?.t ?? node.u.l ?? ''), 80) })).filter(({ words }) => words !== '');
    const headOf = (node) => heads.findLast((one) => one.node.at < node.at && one.node.end <= node.at)?.words ?? '';
    const add = (kind, node, more) => things.push({ kind, part: partOf(node), in: headOf(node), ...more });

    /* ── Tables: the names of a cell are those of its column and its row ─────────────────── */

    const cells = new Map();
    const tables = all.filter((node) => node.as === 'table').map((node) => {
        const count = node.rows > 0 ? Math.round((node.k ?? []).length / node.rows) : 0;
        const rows = Array.from({ length: count > 0 ? node.rows : 0 }, (_, at) => node.k.slice(at * count, (at + 1) * count));
        const columns = (rows[0] ?? []).map(textIn);
        for (const row of rows.slice(1)) for (const [at, cell] of row.entries()) for (const one of within(cell)) cells.set(one, { column: columns[at] ?? '', row: cut(textIn(row.find((other) => other !== cell && hasWords(textIn(other))) ?? cell), 60) });
        for (const cell of rows[0] ?? []) for (const one of within(cell)) cells.set(one, { head: true });
        return { node, columns: columns.filter(Boolean), rows: Math.max(rows.length - 1, 0) };
    });

    /* ── Figures and words ──────────────────────────────────────────────────────────────── */

    const middle = ([left, , right]) => (left + right) / 2;
    /** The words that stand nearest to a figure, from the inside out. */
    function near(piece) {
        const said = [];
        if (hasWords(piece.words) && !isUnit(piece.words)) said.push(piece.words);
        const cell = cells.get(piece);
        if (cell && !cell.head) return [...said, ...[cell.column, cell.row].filter(hasWords)];
        for (const at of above(piece)) {
            const called = clean(at.u?.l ?? '');
            // The name of a part that says no more than what is drawn in it is drawn beside the figure as well.
            if (at !== piece && hasWords(called) && called.length < 160 && !clean(textIn(at)).includes(called)) said.push(wordsOf(called));
            const beside = pieces.filter((one) => one !== piece && one.at >= at.at && one.at < at.end && hasWords(one.words) && !isUnit(one.words));
            if (beside.length === 0) continue;
            const apartFrom = (one) => (Math.abs(middle(one.b) - middle(piece.b)) / 3 + Math.abs(one.b[1] - piece.b[1])) * (one.at > piece.at ? 2 : 1) + (one.at > piece.at ? 40 : 0);
            if (beside.every((one) => one.at > piece.at) && headOf(piece) !== '') said.push(wordsOf(headOf(piece)));
            if (beside.length <= 40) said.push(...beside.sort((a, b) => apartFrom(a) - apartFrom(b)).slice(0, 4).map(({ words }) => words));
            break;
        }

        return [...new Set(said)];
    }

    const known = new Map();
    /** The part of the page round a figure, as far as somebody reading it would look for its name. */
    function round(node) {
        let at = node;
        while (at.up && (textIn(at.up).length < 1200 || !heads.some((one) => one.node.at >= at.at && one.node.at < at.end))) at = at.up;
        if (!known.has(at)) { known.set(at, rounds.length); rounds.push(wordsOf(clean(within(at).flatMap(({ t, u }) => [t ?? '', u?.l ?? '', u?.t ?? '', u?.v ?? '']).join(' ')))); }

        return known.get(at);
    }

    const figures = (node, text, names, more = {}) => {
        const unit = /(?<![\p{L}])[A-Z]{3}(?![\p{L}])/u.exec(text)?.[0];
        const { found, words } = taken(text);
        for (const v of found) add('figure', node, { v, n: cut(names[0] ?? headOf(node), 90), round: round(node), ...(unit ? { unit } : {}), ...more, ...(names.length > 1 ? { also: names.slice(1, 5).map((one) => cut(one, 90)) } : {}) });
        return words;
    };
    for (const piece of pieces) {
        const words = figures(piece, piece.text, taken(piece.text).found.length > 0 ? near(piece) : [], piece.m ? { drawn: true } : {});
        if (hasWords(words) && !isUnit(piece.words) && !cells.get(piece)?.head && !nearest(piece, isPressed)) add('word', piece, { n: cut(words, 400), ...(piece.m ? { drawn: true } : {}) });
    }

    /* ── What is said and not drawn ─────────────────────────────────────────────────────── */

    const isWithin = (words, text) => { const has = new Set(wordsOf(text).toLowerCase().split(' ')); return wordsOf(words).toLowerCase().split(' ').every((one) => one === '' || has.has(one)); };
    for (const node of all) {
        if (!node.u) continue;
        const drawn = textIn(node);
        const notes = [node.u.l, node.u.t, node.u.h, node.u.r === 'field' ? '' : node.u.v].map((one) => clean(one ?? '')).filter((one) => one !== '');
        for (const text of new Set(notes)) {
            if (isPressed(node) && text === clean(node.u.l || node.u.t || '')) continue;
            if (['field', 'image'].includes(node.u.r) && text !== clean(node.u.v ?? '')) continue;
            if (isWithin(text, drawn) && taken(text).found.every((one) => taken(drawn).found.includes(one))) continue;
            const words = figures(node, text, [wordsOf(text) || headOf(node)], { note: true });
            if (hasWords(words)) add('note', node, { n: cut(words, 400) });
        }
    }

    /* ── What can be pressed, what can be filled in, tables and drawings ────────────────── */

    for (const node of all) {
        const { u } = node;
        const name = u ? cut(clean([u.l, u.t].find((one) => clean(one ?? '') !== '') ?? textIn(node)), 160) : '';
        if (isPressed(node)) add('act', node, { n: name, role: u.r, ...(u.off ? { off: true } : {}), ...(u.on ? { on: true } : {}) });
        if (u?.hold) add('act', node, { n: name, role: 'held down' });
        if (u?.r === 'field' || u?.r === 'slider') {
            const edit = within(node).find((one) => one.edit)?.edit ?? {};
            add('field', node, { n: cut(clean(u.l || u.h || headOf(node)), 120), type: u.r === 'slider' ? 'slider' : edit.secret ? 'password' : edit.long ? 'long text' : edit.type ?? 'text', ...(clean(u.v ?? edit.v ?? '') && !edit.secret ? { v: cut(clean(u.v ?? edit.v), 120) } : {}), ...(u.off ? { off: true } : {}) });
        }
        if (u?.r === 'image' && node.b[2] - node.b[0] >= 60 && node.b[3] - node.b[1] >= 30) add('drawing', node, { n: name || headOf(node) });
        else if (node.as === 'drawing' && !nearest(node, (one) => one !== node && (one.u?.r === 'image' || one.as === 'drawing'))) add('drawing', node, { n: cut(clean(nearest(node, ({ u: said }) => clean(said?.l ?? '') !== '')?.u.l ?? headOf(node)), 160) });
    }
    for (const { node, columns, rows } of tables) add('table', node, { n: headOf(node), columns, rows });

    return { things, rounds };
}

/** What one stop of the walk wrote, as a page of the browser's tour is written: at first sight, and by which presses. */
export function recordOf({ name, address, page, reader, language, led, sights, left, seconds, later = [], from = null }, width, own = null) {
    const known = new Map();
    // On a tablet a page stands beside the list it was opened from, and is the same page.
    const record = { address: address ?? `/${page.replace(/^ShellScreen (?=\w)/, '')}`, page, name: page.split(' ').at(-1) || name, stop: name, reader, language, width, heading: null, asks: [], things: [], presses: [], rounds: [], left, seconds, opening: { opened: true }, parts: [], ...(led ? { led: true } : {}), ...(later.length > 0 ? { later } : {}), ...(from ? { from } : {}) };
    const asksOf = (asks) => (asks ?? []).map(({ method, to, body }) => { const one = asked(method, to, body ?? null); return one.method === 'GET' ? { method: one.method, to: one.to } : one; });
    for (const sight of sights) {
        if (sight.state && sight.state !== 'ordinary') continue;
        const reading = sight.tree ? saysOf(sight) : { things: [], rounds: [] };
        const from = record.rounds.length;
        record.rounds.push(...reading.rounds);
        // A press that comes to life by what was chosen is news, though it stood there before.
        const lit = { ...reading, things: reading.things.map((one) => (one.off ? { ...one, role: `${one.role}, off` } : one)) };
        const things = newIn(lit, known).map((one) => (one.off ? { ...one, role: one.role.replace(/, off$/, '') } : one)).map((one) => (one.round === undefined ? one : { ...one, round: one.round + from }));
        for (const one of sight.made ?? []) if ((!own || own.has(one)) && !record.parts.includes(one)) record.parts.push(one);
        if (sight.path.length === 0) { Object.assign(record, { things, asks: asksOf(sight.asks), tall: sight.tall, heading: things.find(({ kind }) => kind === 'word')?.n ?? null }); continue; }
        // A page that opens is where the press leads, by the name of the page.
        const to = sight.told && sight.form?.startsWith('page ') ? `/${sight.classes.filter((one) => one.endsWith('Screen')).join(' ')}` : null;
        record.presses.push({ path: sight.path, asks: asksOf(sight.asks), things, ...(sight.form ? { form: sight.form } : {}), ...(sight.told ? { told: sight.told } : {}), ...(to && to !== '/' ? { to } : {}), ...(sight.classes?.length ? { opens: sight.classes } : {}) });
    }
    // What the source says of the other directions is said by `docs/design/borrowed.mjs`; this is what was drawn.
    const ruled = Math.max(0, ...sights.filter(({ state }) => !state || state === 'ordinary').map((one) => one.ruled ?? 0));
    if (ruled > 0) record.clothes = [{ kind: 'paper', what: 'a line between one row and the next', file: null, at: null, times: ruled }];
    record.forms = [`page ${page}`, ...record.presses.filter(({ form, told: where }) => form && !where).map(({ form }) => `form ${form}`)];

    return record;
}
