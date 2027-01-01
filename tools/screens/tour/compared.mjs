/*
 * What a page said and did before, held against what it says and does after.
 *
 * Nothing here knows how a page is laid out. A figure is there when the same figure stands in a part of
 * the page that says the same name; a word is there when it is said anywhere on the page; a button is
 * there when something of its name can be pressed or chosen, a tab and a fold opened first where they
 * have to be. So a page may change its order, its parts and its shape, and not what it holds.
 *
 * What is not found is one of these:
 *   gone       it is nowhere on the page, and nowhere else in what was looked at, or `now` says where
 *   changed    it is there with another figure, another choice or another name
 *   less       it stood there more often
 *   hidden     no loss: it stood at first sight and lies behind a press now, `behind` which
 *   added      it was not there before
 */

// The same few thousand words stand on every page, in every window and before every reader: each is made bare once.
const bare = new Map();

/** The bare words of a text, as two releases can be compared: no signs, no figures, one space. */
export function flat(text) {
    const said = text ?? '';
    let words = bare.get(said);
    if (words === undefined) {
        words = said.normalize('NFC').toLowerCase()
            .replace(/[\u064b-\u0652\u0640\u200b-\u200f\u202a-\u202e\u2066-\u2069]/g, '')
            .replace(/[^\p{L}\p{N}%]+/gu, ' ').replace(/(?<!\p{L})\d+(?!\p{L})/gu, ' ').replace(/ +/g, ' ').trim();
        if (bare.size > 200000) bare.clear();
        bare.set(said, words);
    }

    return words;
}

const PRESSED = new Set(['act', 'link']);

/** The same with its figures: "3 months" and "6 months" are two choices, and "Waiting 12" is one that counts. */
const exact = (text) => flat((text ?? '').replace(/\d+(?:[.,]\d+)*/g, (one) => ` ${[...one.replace(/[.,]/g, '')].map((digit) => 'abcdefghij'[digit]).join('')}q `));

/** Everything a page says at any time, with where it is: at first sight, or by which presses. */
export function poolOf(record, { frame = null } = {}) {
    const all = [];
    const take = (things, at, isFrame = false) => { for (const one of things) if (frame === null || frame === (isFrame || one.part === 'frame')) all.push({ ...one, at, ...(isFrame ? { far: true } : {}) }); };
    take(record.things ?? [], null);
    for (const press of record.presses ?? []) {
        take(press.things, press.path, Boolean(press.frame));
        // What leads to another page without being a link leads there all the same.
        if (press.to) take([{ kind: 'link', part: 'page', n: press.path.at(-1), to: press.to, in: '' }], press.path.length > 1 ? press.path.slice(0, -1) : null, Boolean(press.frame));
    }

    return all;
}

/** An address as it is compared: its question in one order, without what only says where one came from. */
export function place(to) {
    const [path, query = ''] = to.split('#')[0].split('?');
    const said = query.split('&').filter((one) => one && !/^next=/.test(one)).map((one) => { try { return decodeURIComponent(one); } catch { return one; } }).sort().join('&');

    return path + (said ? `?${said}` : '');
}

/** The names that were changed on purpose, put in the place of the old ones. */
function renaming(renamed = []) {
    const pairs = renamed.map(({ before, after }) => [flat(before), flat(after)]).filter(([one]) => one !== '').sort((a, b) => b[0].length - a[0].length);

    return (text) => pairs.reduce((said, [one, other]) => (` ${said} `.includes(` ${one} `) ? ` ${said} `.replaceAll(` ${one} `, ` ${other} `).trim() : said), flat(text));
}

/** What a release says on one page, ready to be looked things up in. */
function indexOf(pool, record) {
    const by = (kinds) => pool.filter(({ kind }) => kinds.includes(kind));
    const rounds = (record?.rounds ?? []).map(flat);
    const near = new Set(pool.map(({ round }) => round).filter((one) => one !== undefined));
    const names = new Map();
    for (const one of by(['act', 'link'])) { const name = flat(one.n); names.set(name, [...(names.get(name) ?? []), one]); }
    const choices = new Map();
    for (const one of by(['field'])) for (const choice of one.choices ?? []) choices.set(flat(choice), one);
    const figures = new Map();
    for (const one of by(['figure'])) figures.set(one.v, [...(figures.get(one.v) ?? []), one]);
    const said = new Map();
    const say = (text, one) => { const words = flat(text); if (words !== '' && (!said.has(words) || (said.get(words).at !== null && one.at === null))) said.set(words, one); };
    for (const one of pool) { say(one.n, one); say(one.in, one); for (const more of [...(one.also ?? []), ...(one.columns ?? []), ...(one.choices ?? [])]) say(more, one); }
    const whole = [...said.keys(), ...rounds.filter((_, at) => near.has(at))].join(' | ');

    return { pool, rounds, names, choices, figures, said, whole, fields: by(['field']), tables: by(['table']), lists: by(['list']), links: Map.groupBy(by(['link']), ({ to }) => place(to)), drawings: by(['drawing']) };
}

/** Whether a text is said, as it stands or within a longer one, or all its words close to each other. */
function isSaid(words, there) {
    if (words === '') return { at: null };
    if (there.said.has(words)) return there.said.get(words);
    // One word alone is in many a sentence, and is said by a short text that has it and not by a long one.
    if (!words.includes(' ')) return [...there.said].find(([one]) => one.length < words.length + 30 && one.split(' ').length <= 5 && ` ${one} `.includes(` ${words} `))?.[1] ?? null;
    if (` ${there.whole} `.includes(` ${words} `)) return [...there.said].find(([one]) => ` ${one} `.includes(` ${words} `))?.[1] ?? { at: null };
    const parts = words.split(' ').filter((one) => one.length > 2);
    if (parts.length < 4) return null;
    const isNear = there.rounds.some((round) => parts.every((one) => round.includes(one)));

    return isNear ? { at: null } : null;
}

const cut = (text, length = 90) => (text.length > length ? `${text.slice(0, length)}…` : text);

/** A line, with the thing it speaks of: for whoever looks the same thing up in another language, and in no file. */
const about = (thing, line) => Object.defineProperty(line, 'of', { value: thing });

/**
 * @param {object} before what a page said, as `telling.mjs` took it down
 * @param {object|null} after the same page after, or null where it was not opened
 * @param {object} by `renamed`, the names that were changed on purpose; `round`, what stands round every page after;
 *   `elsewhere`, a function that says on which other page something is now; `frame`, true to compare what stands round every page
 */
export function compared(before, after, { renamed = [], around: round = [], forms = new Map(), asks: asksAround = [], elsewhere = () => null, frame = false } = {}) {
    const found = { gone: [], changed: [], less: [], hidden: [], added: [], asks: [] };
    if (after === null) return { ...found, gone: [{ kind: 'page', what: before.address, now: null }] };
    const name = renaming(renamed);
    // A form that many pages share was gone through on one of them, and belongs to each that opens it.
    const around = [...round, ...sharedOf(after, forms).flatMap(({ things, path }) => things.map((one) => ({ ...one, at: path })))];
    const mine = poolOf(before, { frame });
    const ownAfter = poolOf(after, { frame: frame ? true : null });
    // What stood round the page before stands there still, and is no proof that the page itself has it.
    const what = (one) => `${one.kind} ${one.kind === 'figure' ? one.v : one.kind === 'link' ? place(one.to) : flat(one.n)}`;
    const framed = new Set(frame ? [] : poolOf(before, { frame: true }).map(what));
    const isNews = (one) => one.part !== 'frame' || !framed.has(what(one));
    const there = indexOf([...ownAfter.filter(isNews), ...around.filter((one) => one.part !== 'frame' || !framed.has(what(one))).map(({ round, ...one }) => one)], after);
    const gone = (one, what) => found.gone.push(about(one, { kind: one.kind, what, in: one.in || undefined, ...(one.at ? { by: one.at } : {}), now: elsewhere(one) ?? undefined }));
    const changed = (one, what) => found.changed.push(about(one, { kind: one.kind, what, in: one.in || undefined, ...(one.at ? { by: one.at } : {}) }));
    /** What was seen at once and lies behind a press now. */
    const lies = (one, now) => { if (one.at === null && now?.at) found.hidden.push({ kind: one.kind, what: cut(one.v ? `${one.v} ${one.n}` : one.n), behind: now.at }); };
    const count = (list, key) => { const counts = new Map(); for (const one of list) { const at = key(one); counts.set(at, { one: counts.get(at)?.one ?? one, times: (counts.get(at)?.times ?? 0) + 1 }); } return counts; };

    /* Figures: by the same figure, then by the name it stands under. One that stands there once is found for one that stood there, and not for two. */
    const held = new Map();
    const fitsOf = new Map();
    for (const { one, times } of count(mine.filter(({ kind }) => kind === 'figure'), ({ v, n }) => `${v} ${flat(n)}`).values()) {
        const label = name(one.n);
        const heading = name(one.in);
        // A day that was written without its year and has it now is the same day.
        const same = there.figures.get(one.v) ?? (String(one.v).startsWith('*-') ? there.pool.filter(({ kind, v }) => kind === 'figure' && /^\d{4}-/.test(v) && v.slice(4) === one.v.slice(1)) : []);
        const fits = (other) => {
            const round = ` ${[other.n, other.in, ...(other.also ?? [])].map(flat).join(' | ')} | ${other.round === undefined ? '' : there.rounds[other.round] ?? ''} `;
            return label === '' || round.includes(` ${label} `) || label.split(' ').every((word) => round.includes(` ${word} `)) || (one.also ?? []).some((more) => name(more) !== '' && round.includes(` ${name(more)} `) && heading !== '' && round.includes(` ${heading} `));
        };
        const fitting = same.filter(fits);
        const said = `${one.v}${one.unit ? ` ${one.unit}` : ''} "${cut(one.n)}"`;
        if (fitting.length > 0) {
            if (one.unit && !fitting.some((other) => other.unit === one.unit || (there.rounds[other.round] ?? '').includes(one.unit.toLowerCase()))) changed(one, `${said} stands without its currency`);
            lies(one, fitting.find(({ at }) => at === null) ?? fitting[0]);
            if (there.figures.has(one.v)) fitsOf.set(one, { fitting, times, said });
        } else if (same.length > 0) changed(one, `${said} stands under another name: "${cut(same[0].n)}"`);
        else {
            const other = label === '' ? null : there.pool.find((thing) => thing.kind === 'figure' && flat(thing.n) === label && (!one.in || flat(thing.in) === heading) && !(mine.some((old) => old.kind === 'figure' && old.v === thing.v && name(old.n) === label)));
            if (other) changed(one, `${said} is ${other.v} now`); else gone(one, said);
        }
    }

    for (const [one, { fitting, times, said }] of [...fitsOf].sort(([, a], [, b]) => a.fitting.length - b.fitting.length)) {
        /** Finds one that is free, and moves another to where it fits as well if none is. */
        const take = (who, tried = new Set()) => fitsOf.get(who).fitting.slice(0, 200).some((other) => {
            if (tried.has(other)) return false;
            tried.add(other);
            if (held.has(other) && !take(held.get(other), tried)) return false;
            held.set(other, who);
            return true;
        });
        let has = 0;
        while (has < times && (fitting.length > 200 || take(one))) has++;
        if (has < times) found.less.push(about(one, { kind: 'figure', what: said, before: times, after: has }));
    }

    /* Words and what waits behind a mark: said anywhere on the page. */
    for (const { one } of count(mine.filter(({ kind }) => kind === 'word' || kind === 'note'), ({ n }) => flat(n)).values()) {
        const words = name(one.n);
        if (!/\p{L}{2}/u.test(words)) continue;
        // What was given another name on one page may well stand on another as it was.
        const now = isSaid(words, there) ?? (words === flat(one.n) ? null : isSaid(flat(one.n), there));
        if (now) lies(one, now); else gone(one, cut(one.n, 160));
    }

    /* Links: by where they lead. */
    for (const { one } of count(mine.filter(({ kind }) => kind === 'link'), ({ to }) => place(to)).values()) {
        const same = there.links.get(place(one.to));
        if (!same) { gone(one, `"${cut(one.n, 60)}" to ${one.to}`); continue; }
        lies(one, same.find(({ at }) => at === null) ?? same[0]);
        if (!same.some(({ n }) => flat(n) === name(one.n)) && !isSaid(name(one.n), there)) changed(one, `the link to ${one.to} was called "${cut(one.n, 60)}" and is "${cut(same[0].n, 60)}"`);
    }

    /* What is pressed or chosen: by its name, whatever it is made of. */
    const exactly = new Set(there.pool.filter(({ kind }) => PRESSED.has(kind)).map(({ n }) => exact(n)));
    const alike = count(mine.filter(({ kind }) => kind === 'act'), ({ n }) => flat(n));
    let rows = null;
    for (const { one, times } of count(mine.filter(({ kind }) => kind === 'act'), ({ n }) => exact(n)).values()) {
        const words = name(one.n);
        if (words === '') { continue; }
        const same = (there.names.get(words) ?? []);
        if (same.length === 0) {
            const choice = there.choices.get(words) ?? there.fields.find(({ n }) => flat(n) === words);
            if (choice) { lies(one, choice); continue; }
            // A row that is pressed as a whole is called by all it says, in whatever order it says it now.
            const own = [...new Set(words.split(' '))];
            const row = own.length < 4 ? null : (rows ??= [...there.names].map(([other, those]) => ({ those, has: new Set(other.split(' ')) })).filter(({ has }) => has.size >= 4)).map(({ those, has }) => ({ those, without: own.filter((word) => !has.has(word)) })).sort((a, b) => a.without.length - b.without.length)[0];
            if (row && row.without.length === 0) { lies(one, row.those.find(({ at }) => at === null) ?? row.those[0]); continue; }
            if (row && row.without.length <= own.length / 3) { changed(one, `"${cut(one.n)}" is "${cut(row.those[0].n)}" now, without "${cut(row.without.join(' '), 60)}"`); continue; }
            const like = [...there.names].filter(([, those]) => one.part === 'frame' || those.some(({ part, far }) => part !== 'frame' && !far)).map(([other]) => other).find((other) => other !== '' && (` ${other} `.includes(` ${words} `) || (other.length > 5 && ` ${words} `.includes(` ${other} `))));
            if (like) changed(one, `"${cut(one.n)}" is "${cut(there.names.get(like)[0].n)}" now`); else gone(one, `"${cut(one.n)}" (${one.role})`);
            continue;
        }
        lies(one, same.find(({ at }) => at === null) ?? same[0]);
        if (!one.off && same.every(({ off, kind }) => off && PRESSED.has(kind))) changed(one, `"${cut(one.n)}" cannot be pressed now`);
        const all = alike.get(flat(one.n)).times;
        if (same.length < all && (times === all || !exactly.has(exact(one.n)))) found.less.push(about(one, { kind: 'act', what: `"${cut(one.n)}"`, before: all, after: same.length }));
    }

    /* Fields: by name, and what can be chosen in them. */
    for (const { one, times } of count(mine.filter(({ kind }) => kind === 'field'), ({ n, choices }) => `${flat(n)} ${choices?.length ?? ''}`).values()) {
        const words = name(one.n);
        const same = there.fields.filter(({ n }) => flat(n) === words);
        const isOffered = (choice) => same.some(({ choices }) => (choices ?? []).some((other) => flat(other) === name(choice)));
        // A list may have become a row of tabs, or a field of another name that offers the same.
        const missing = (one.choices ?? []).filter((choice) => /\p{L}/u.test(flat(choice)) && !isOffered(choice) && !there.names.has(name(choice)) && !(same.length === 0 && there.choices.has(name(choice))));
        if (same.length === 0 && !((one.choices?.length ?? 0) > 0 && missing.length === 0)) { gone(one, `"${cut(one.n)}" (${one.type})`); continue; }
        if (same.length > 0) lies(one, same.find(({ at }) => at === null) ?? same[0]);
        if (missing.length > 0) changed(one, `"${cut(one.n)}" does not offer ${missing.slice(0, 6).map((choice) => `"${cut(choice, 40)}"`).join(', ')}${missing.length > 6 ? ` and ${missing.length - 6} more` : ''} any more`);
        if (one.asked && same.length > 0 && same.every(({ asked }) => !asked)) changed(one, `"${cut(one.n)}" had to be filled in, and has not to now`);
        if (same.length > 0 && same.length < times) found.less.push(about(one, { kind: 'field', what: `"${cut(one.n)}"`, before: times, after: same.length }));
    }

    /* Tables: by their columns. One may have become a list, whose rows say the same. */
    for (const { one } of count(mine.filter(({ kind }) => kind === 'table'), ({ n, columns, rows }) => `${flat(n)} ${columns.map(flat).join()} ${rows}`).values()) {
        const columns = one.columns.filter((column) => flat(column) !== '');
        const shares = there.tables.map((other) => ({ other, has: columns.filter((column) => other.columns.some((now) => flat(now) === name(column))).length }));
        const best = shares.filter(({ has }) => has > 0 || columns.length === 0).sort((a, b) => b.has - a.has || Number(b.other.rows >= one.rows) - Number(a.other.rows >= one.rows) || Math.abs(a.other.rows - one.rows) - Math.abs(b.other.rows - one.rows))[0];
        const called = `"${cut(one.n, 60)}"`;
        for (const column of columns.filter((each) => !best?.other.columns.some((now) => flat(now) === name(each)))) {
            // Said in each row of a list is as good as a column.
            if (!isSaid(name(column), there)) gone(one, `the column "${cut(column, 60)}" of the table ${called}`);
            else if (best) changed(one, `"${cut(column, 60)}" is no column of the table ${called} any more, and is still said`);
        }
        const rows = Math.max(best?.other.rows ?? 0, ...there.lists.map((list) => list.rows), 0);
        if (one.rows > 0 && (best ? best.other.rows : rows) < one.rows && rows < one.rows) changed(one, `the table ${called} had ${one.rows} rows and has ${best?.other.rows ?? rows}`);
        else if (best && best.other.rows < one.rows) changed(one, `the table ${called} had ${one.rows} rows and has ${best.other.rows}`);
        if (best) lies(one, best.other);
    }

    /* Drawings: by their name, or by how many there are. */
    const drawn = mine.filter(({ kind }) => kind === 'drawing');
    if (there.drawings.length < drawn.length) for (const one of drawn.filter((each) => flat(each.n) === '' || !isSaid(name(each.n), there))) gone(one, `the drawing "${cut(one.n)}"`);

    /* What was not there before. */
    const old = indexOf(poolOf(before), before);
    const isOld = (one) => (one.kind === 'figure' ? old.figures.has(one.v) : one.kind === 'link' ? old.links.has(place(one.to)) : one.kind === 'act' ? old.names.has(flat(one.n)) || old.choices.has(flat(one.n)) : one.kind === 'field' ? old.fields.some(({ n }) => flat(n) === flat(one.n)) : ['word', 'note'].includes(one.kind) ? isSaid(flat(one.n), old) : true);
    const back = new Set(renamed.map(({ after: now }) => flat(now)));
    for (const { one } of count(ownAfter.filter(({ part }) => frame || part !== 'frame'), ({ kind, v, to, n }) => `${kind} ${v ?? to ?? ''} ${flat(n)}`).values()) {
        if (one.kind !== 'figure' && flat(one.n) === '') continue;
        if (!isOld(one) && !back.has(flat(one.n))) found.added.push({ kind: one.kind, what: one.kind === 'figure' ? `${one.v} "${cut(one.n)}"` : one.kind === 'link' ? `"${cut(one.n, 60)}" to ${one.to}` : `"${cut(one.n)}"`, in: one.in || undefined, ...(one.at ? { by: one.at } : {}) });
    }

    found.asks = askedOf(before, after, forms, asksAround);

    return found;
}

/** What the forms hold that this page opens, and that were gone through on another. */
const sharedOf = (record, forms) => (record.presses ?? []).filter(({ told, form }) => told === 'elsewhere' && forms.has(form)).map(({ form, path }) => ({ ...forms.get(form), path }));

/** The forms that were gone through in a run, by their mark, each with everything it holds. */
export function formsOf(records) {
    const forms = new Map();
    for (const { presses = [], rounds } of records) for (const { form, told, path } of presses) {
        if (!form || told || forms.has(form)) continue;
        const within = presses.filter((other) => path.every((way, at) => other.path[at] === way));
        const opens = within.filter((other) => other.told === 'elsewhere' && other.form).map((other) => other.form);
        forms.set(form, { things: within.flatMap(({ things }) => things.map(({ round, ...one }) => ({ ...one, ...(round === undefined ? {} : { also: [...(one.also ?? []), rounds[round]] }) }))), asks: within.flatMap(({ asks }) => asks), opens });
    }
    // What a form opens in its turn, and what was gone through on a third page, is reached through it as well.
    const reached = (form, seen = new Set()) => { for (const next of forms.get(form)?.opens ?? []) if (next !== form && !seen.has(next)) reached(next, seen.add(next)); return [...seen].filter((one) => forms.has(one)); };

    return new Map([...forms].map(([form, own]) => {
        const all = [own, ...reached(form).map((one) => forms.get(one))];

        return [form, { things: all.flatMap(({ things }) => things), asks: all.flatMap(({ asks }) => asks) }];
    }));
}

const companiesIn = (to) => [...to.matchAll(/companies\[\]=(\d+)/g)].map(([, id]) => id).join();

/**
 * A record as if nobody had switched the companies on the way through it. Which of them a walk chose, and after which press, is its own
 * matter and not the page's: the requests after the switch carry those that were chosen, and here those the page was opened with.
 * One that carries any others stays as it was sent. In the release that is held against the other (`isHeld`) what the switch itself
 * brings for the companies from before it is told apart, so that a page that does not follow the switch is found.
 */
export function asFirstScoped(record, { isHeld = false } = {}) {
    const isSwitch = (one) => one.method === 'PUT' && one.to.split('?')[0] === '/companies/selection';
    if (!(record.presses ?? []).some(({ asks = [] }) => asks.some(isSwitch))) return record;
    const first = (record.asks ?? []).map(({ to }) => companiesIn(to)).find(Boolean) ?? null;
    const own = (first ?? '').split(',').map((id) => `companies[]=${id}`).join('&');
    let chosen = null;

    return { ...record, presses: record.presses.map((press) => {
        let isSwitched = false;

        return { ...press, asks: (press.asks ?? []).map((one) => {
            if (isSwitch(one)) {
                [chosen, isSwitched] = [[...(one.sent ?? '').matchAll(/\d+/g)].join(), true];
                return { ...one, sent: 'the companies that were pressed' };
            }
            if (!first || !chosen || chosen === first) return one;
            const asked = companiesIn(one.to);
            if (asked === chosen) return { ...one, to: one.to.replace(/companies\[\]=\d+(?:&companies\[\]=\d+)*/, own) };

            return isHeld && isSwitched && asked === first ? { ...one, to: `${one.to} (of the companies from before the switch)` } : one;
        }) };
    }) };
}

const isRead = (one) => one.method === 'GET' || /\/query$/.test(one.to.split('?')[0]);

/** The requests: how often each is made as a page opens, and which are made at all by what is pressed in it. */
export function askedOf(before, after, forms = new Map(), around = []) {
    const found = [];
    const times = (record) => { const counts = new Map(); for (const one of record.asks ?? []) { const key = `${one.method} ${one.to}`; counts.set(key, (counts.get(key) ?? 0) + 1); } return counts; };
    const [was, is] = [times(before), times(after)];
    const bare = (key) => key.split('?')[0];
    // A form that many pages share asks for the page once more when it is sent, and of each page for something else.
    const later = (record) => {
        const shared = (record.presses ?? []).filter(({ form, path }) => form && path).map(({ path }) => path);
        const first = new Set((record.asks ?? []).map(({ to }) => bare(to)));
        const isShared = (path) => path !== null && shared.some((way) => way.every((one, at) => path[at] === one));
        // What a page asks that a press leads to is that page's, and is looked for there. The press itself is looked for as the link it is.
        const leads = (form) => record === before && String(form ?? '').startsWith('page ');
        return [...(record.presses ?? []).flatMap(({ asks, path, form }) => (leads(form) ? asks.filter((one) => !isRead(one)) : isShared(path) ? asks.filter((one) => !isRead(one) || !first.has(bare(one.to))) : asks)), ...(record === after ? [...sharedOf(record, forms).flatMap(({ asks }) => asks), ...around] : [])];
    };
    const [readBefore, readAfter] = [later(before).filter(isRead), later(after).filter(isRead)].map((all) => new Set(all.map((one) => `${one.method} ${one.to}`)));
    for (const [key, count] of was) {
        if (!is.has(key)) {
            const like = [...is.keys()].find((one) => bare(one) === bare(key) && !was.has(one));
            found.push(readAfter.has(key) ? { kind: 'later', what: `${key} is asked by a press now, and not as the page opens` } : like ? { kind: 'changed', what: `${key} is ${like} now` } : { kind: 'gone', what: key });
        } else if (is.get(key) !== count) found.push({ kind: is.get(key) > count ? 'more' : 'less', what: key, before: count, after: is.get(key) });
    }
    for (const [key, count] of is) if (!was.has(key) && ![...was.keys()].some((one) => bare(one) === bare(key) && !is.has(one))) found.push({ kind: 'added', what: key, after: count, ...(readBefore.has(key) ? { was: 'by a press' } : {}) });
    // Of rows that are drawn alike one is pressed for all, and which of them that is was the walk's own matter: the same request, for another record.
    const rowOf = (key) => key.replace(/\/\d+(?=[/? ]|$)/g, '/#');
    const others = (all, had) => new Set([...all].filter((key) => !had(key) && rowOf(key) !== key).map(rowOf));
    const otherRead = others(readAfter, (key) => readBefore.has(key) || was.has(key));
    for (const key of readBefore) if (!readAfter.has(key) && !is.has(key)) found.push(otherRead.has(rowOf(key)) ? { kind: 'later', what: `${key} is asked by a press now for another record` } : { kind: 'gone', what: `${key}, by a press` });
    // What would have been written: the address and all that is sent.
    const sent = (record) => new Map(later(record).filter((one) => !isRead(one)).map((one) => [`${one.method} ${one.to} ${one.sent ?? ''}`, one]));
    const [wrote, writes] = [sent(before), sent(after)];
    const otherSent = others(writes.keys(), (key) => wrote.has(key));
    for (const [key, one] of wrote) {
        if (writes.has(key)) continue;
        if (otherSent.has(rowOf(key))) { found.push({ kind: 'later', what: `${one.method} ${one.to} is sent for another record` }); continue; }
        const same = [...writes.values()].find((other) => other.method === one.method && other.to === one.to && ![...wrote.keys()].includes(`${other.method} ${other.to} ${other.sent ?? ''}`));
        found.push({ kind: same ? 'changed' : 'gone', what: `${one.method} ${one.to}${same ? ` sends ${cut(same.sent ?? 'nothing', 160)} and sent ${cut(one.sent ?? 'nothing', 160)}` : one.sent ? ` with ${cut(one.sent, 160)}` : ''}` });
    }
    for (const [key, one] of writes) if (!wrote.has(key) && ![...wrote.values()].some((other) => other.method === one.method && other.to === one.to)) found.push({ kind: 'added', what: `${one.method} ${one.to}${one.sent ? ` with ${cut(one.sent, 160)}` : ''}` });

    return found;
}

// A pattern is read once, and not again for everything it is held against: the reasons of a centre are thousands.
const patterns = new Map();

/** @param {string} source as it stands in a reason; none has a flag, so asking it changes nothing in it */
export const patternOf = (source) => patterns.get(source) ?? patterns.set(source, new RegExp(source)).get(source);

/**
 * Which of what was found has a reason that somebody wrote down.
 *
 * @param {object[]} reasons `{ page, what, after, why }`: `page` the name of the page or a pattern of it, `what` a pattern of what is missing,
 *   `after` a pattern of the press it came after, where only what that press brought is meant
 */
export function explained(found, page, reasons = []) {
    const open = {};
    const told = [];
    const here = reasons.filter((each) => !each.page || patternOf(`^(?:${each.page})$`).test(page));
    for (const [kind, all] of Object.entries(found)) {
        open[kind] = all.filter((one) => {
            const reason = here.find((each) => patternOf(each.what).test(one.what) && (!each.after || (one.by ?? []).some((way) => patternOf(each.after).test(way))));
            if (reason) told.push(about(one.of, { ...one, found: kind, why: reason.why }));
            return !reason;
        });
    }

    return { open, told };
}

/** How many of what was found speak against a page being whole. What lies behind a press or is new does not. */
export const lost = ({ gone, changed, less, asks }) => gone.length + changed.length + less.length + asks.filter(({ kind }) => kind !== 'added' && kind !== 'later').length;

/** A thing by what it is and where it stands, whichever copy of it is asked. */
const markOf = ({ kind, v, to, n, at }) => JSON.stringify([kind, v ?? to ?? '', n, at ?? null]);

/** Whether two things of one language are the same one to whoever reads. */
const isSame = (one, other) => one.kind === other.kind && (one.kind === 'link' ? place(one.to) === place(other.to) : flat(one.n) === flat(other.n) && (one.kind !== 'figure' || one.v === other.v));

/**
 * Two records of one page in two languages, held beside each other in their order: which thing of the one stands for which of the other.
 * A figure is known by itself, a link by where it leads, and words by the dictionary: `words` holds the texts of the first language, each
 * with what the second says for it, and `others` every text of the second. What no dictionary has, a name or a sentence with a name in it, is
 * the same where what stands right before it and right after it is. Null where the two are too long to be held beside each other.
 *
 * @returns {{ get: (thing: object) => object|undefined }|null}
 */
export function twinsOf(record, other, { words = new Map(), others = new Set() } = {}) {
    const [mine, theirs] = [poolOf(record), poolOf(other)], wide = theirs.length + 1;
    if (mine.length * wide > 30_000_000) return null;
    const fit = (one, two) => {
        if (one.kind !== two.kind || (one.at?.length ?? 0) !== (two.at?.length ?? 0) || one.role !== two.role || one.type !== two.type) return 0;
        if (one.kind === 'figure') return one.v === two.v ? 3 : 0;
        if (one.kind === 'link') return place(one.to) === place(two.to) ? 3 : 0;
        const [said, meant] = [flat(one.n), flat(two.n)];
        if (said === meant) return 3;
        const known = words.get(said);

        return known?.has(meant) ? 4 : others.has(meant) || known ? 0 : 1;
    };
    // The best of every rest of the two, from their ends.
    const best = new Uint16Array((mine.length + 1) * wide), fits = new Uint8Array(mine.length * wide);
    for (let a = mine.length - 1; a >= 0; a -= 1) for (let b = theirs.length - 1; b >= 0; b -= 1) {
        const here = fit(mine[a], theirs[b]);
        fits[a * wide + b] = here;
        best[a * wide + b] = Math.max(best[(a + 1) * wide + b], best[a * wide + b + 1], here > 0 ? here + best[(a + 1) * wide + b + 1] : 0);
    }
    const twins = new Map();
    /** What lies beside each other without a gap, of which only what lies between two that are sure is sure itself. */
    let run = [];
    const close = () => {
        const sure = run.map(({ here }) => here > 1);
        run.forEach(({ a, b, here }, at) => { if ((here > 1 || (sure.indexOf(true) < at && sure.lastIndexOf(true) > at)) && !twins.has(markOf(mine[a]))) twins.set(markOf(mine[a]), theirs[b]); });
        run = [];
    };
    for (let a = 0, b = 0; a < mine.length && b < theirs.length;) {
        const here = fits[a * wide + b], now = best[a * wide + b];
        if (here > 0 && now === here + best[(a + 1) * wide + b + 1]) { run.push({ a, b, here }); a += 1; b += 1; continue; }
        close();
        if (now === best[(a + 1) * wide + b]) a += 1; else b += 1;
    }
    close();

    return { get: (thing) => twins.get(markOf(thing)) };
}

/**
 * What is missing in one language and not in the other is not missing. A page is made of the same parts in both, so each open line is
 * looked up where the page was gone through in the other language: there the same thing went with the reason somebody wrote, or stands open
 * and is counted once, or is said as before, and then the part that says it is found here under the words it has now.
 *
 * @param {object} open what no reason explains in this language
 * @param {{ open: object, told: object[] }} other the same page in the other language
 * @param {{ was: object, is: object, otherWas: object, otherIs: object }} records this page and the other, before and now
 * @returns {{ open: object, told: object[] }}
 */
export function asInTheOther(open, other, { was, is, otherWas, otherIs }, { words, others, back }) {
    const before = twinsOf(was, otherWas, { words, others }), now = twinsOf(otherIs, is, { words: back, others: new Set(words.keys()) });
    const told = [], rest = {};
    const there = [...Object.values(other.open).flat().map((line) => ({ line, why: null })), ...other.told.map((line) => ({ line, why: line.why }))];
    const said = poolOf(otherIs);
    const isSaidAs = (thing, one) => thing.kind === one.kind && (thing.kind === 'figure' ? thing.v === one.v || (/^(?:\*|\d{4})-/.test(one.v) && thing.v.includes('*') !== one.v.includes('*') && thing.v.slice(-6) === one.v.slice(-6))
        : thing.kind === 'link' ? place(thing.to) === place(one.to) : ` ${flat(thing.n)} `.includes(` ${flat(one.n)} `));
    const whyOf = (line) => {
        if (!line.of) {
            const same = there.find((each) => !each.line.of && each.line.kind === line.kind && each.line.what === line.what);
            return same ? same.why ?? 'It stands open in the other language, and is counted there.' : null;
        }
        const twin = before?.get(line.of);
        if (!twin) return null;
        const same = there.find((each) => each.line.of && isSame(each.line.of, twin));
        if (same) return same.why ?? 'It stands open in the other language, and is counted there.';
        if (flat(twin.n) === '' && twin.kind !== 'figure') return null;
        // What says it and nothing else comes before a sentence that has it in it.
        const part = said.filter((thing) => isSaidAs(thing, twin)).sort((one, two) => one.n.length - two.n.length).map((thing) => now?.get(thing)).find(Boolean);

        return part ? `The other language says it as before, and the same part stands here: "${cut(part.n)}".` : null;
    };
    for (const [kind, all] of Object.entries(open)) rest[kind] = !['gone', 'changed', 'less', 'asks'].includes(kind) ? all : all.filter((line) => {
        const why = kind === 'asks' && ['added', 'later'].includes(line.kind) ? null : whyOf(line);
        if (why) told.push(about(line.of, { ...line, found: kind, why }));
        return !why;
    });

    return { open: rest, told };
}
