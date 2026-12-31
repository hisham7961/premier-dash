/*
 * One page, taken down whole: what it says as it opens, what lies folded, and what each press brings.
 *
 * The tour presses to find faults and may stop at the first form that writes. Here the point is that
 * nothing is left out, so what was pressed is remembered as a way (`path`): whatever a press took off
 * the page is brought back by going the same way again. A form is filled in with invented words, always
 * the same for the same field, and sent; the request is taken down and never leaves the browser.
 */
import { createHash } from 'node:crypto';
import { asked, fills, keyOf, newIn, READS } from './says.mjs';

/** How often one page is pressed, how long it may take in all, and how deep a way may lead. */
export const MOST = { presses: 90, minutes: 4, deep: 4 };
/** The same for the second record of a kind: its page was pressed through with the first. */
export const AGAIN = { presses: 60, minutes: 3, deep: 3 };

/** What only goes back to where one came from. */
const BACK = /^(?:×|✕|(?:Close|Cancel|Back|إغلاق|إلغاء|رجوع|تراجع)(?: .{0,12})?)$/i;
const OPENERS = ['[role="tab"]', 'button', 'input[type="submit"]', '[role="button"]', '[role="menuitem"]', '[role="radio"]', '[aria-expanded]', 'tbody tr', 'select', 'input[type="search"]'];

/** What can be pressed now, each with its name and which of the same name it is. Marks the one that is asked for. */
function pressables({ openers, one = null }) {
    const shown = (el) => el.checkVisibility({ visibilityProperty: true });
    const dialog = [...document.querySelectorAll('[role="dialog"], [role="alertdialog"], dialog[open]')].filter(shown).at(-1);
    const isHeard = (el) => el !== null && el !== document.body && (/^inset\((?:50|100)%/.test(getComputedStyle(el).clipPath) || isHeard(el.parentElement));
    const called = new Map();
    const relatives = new Map();
    const plain = (text) => text.toLowerCase().match(/[\p{L}\p{N}]+/gu) ?? [];
    const all = [];
    document.querySelector('[data-press]')?.removeAttribute('data-press');
    for (const el of document.querySelectorAll(openers)) {
        const isOver = el.closest('[role="dialog"], [role="alertdialog"], dialog') !== null;
        const isFrame = !isOver && !el.closest('main') && document.querySelector('main') !== null;
        if (!shown(el) || isHeard(el) || el.matches('a[href], summary, :disabled, [aria-disabled="true"]') || (dialog ? !dialog.contains(el) && !el.closest('[role="menu"], [role="listbox"]') : false)) continue;
        // A choice in a form is made when it is sent. On a page it is a way to another sight of it. A field that looks for something answers
        // as it is typed into, and so it does where a dialog holds it: the search of a centre lies over its page.
        const does = el.matches('select') ? 'choose' : el.matches('input[type="search"]') ? 'look for' : 'press';
        if (does !== 'press' && (el.closest(isOver ? 'form' : 'main form') || (does === 'choose' && (isOver || el.options.length < 2)))) continue;
        const isRow = el.matches('tr');
        if (isRow && (getComputedStyle(el).cursor !== 'pointer' || el.matches('tr ~ tr'))) continue;
        const label = () => [...el.labels ?? []].map((one) => [...one.querySelectorAll('*'), one].flatMap((part) => (part.closest('select') ? [] : [...part.childNodes].filter((node) => node.nodeType === 3).map((node) => node.textContent))).join(' ')).join(' ');
        // An arrow at a name says which way a list is ordered, and is no other name.
        const words = isRow ? 'a row' : (el.getAttribute('aria-label') || (does === 'press' ? el.textContent : label() || el.title || el.placeholder) || '').replace(/[\u200e\u200f\u2066-\u2069\u2190-\u2193\u25b2-\u25bf]/g, '').replace(/\s+/g, ' ').trim().slice(0, 80);
        const key = `${isOver ? 'over ' : isFrame ? 'frame ' : ''}${el.getAttribute('role') ?? el.tagName.toLowerCase()} ${words}`;
        const time = (called.get(key) ?? 0) + 1;
        called.set(key, time);
        if (one) { if (one.key === key && one.time === time) { el.setAttribute('data-press', ''); return true; } continue; }
        // What each row of a list offers is named after its record: `Remove Sara`, `Compare 12`. Without the record it is one thing.
        const row = el.closest('tr, li');
        const beside = row && !isRow ? new Set([...row.querySelectorAll('*'), row].filter((part) => !el.contains(part)).flatMap((part) => [...part.childNodes].filter((node) => node.nodeType === 3).flatMap((node) => plain(node.textContent)))) : new Set();
        const bare = plain(words).filter((word) => !beside.has(word)).join(' ').replace(/\p{N}+/gu, '#');
        const kin = `${key.slice(0, key.length - words.length)}${row ? 'in a row ' : ''}${bare}`;
        const nth = (relatives.get(kin) ?? 0) + 1;
        relatives.set(kin, nth);
        const most = bare === plain(words).join(' ') && bare !== '' ? Infinity : row ? 2 : 3;
        all.push({ key, words, time, does, isMore: nth > most, inRow: row !== null, chosen: el.matches('[aria-selected="true"], [aria-checked="true"]'), frame: isFrame, over: isOver, nav: !isOver && el.closest('.cnav') !== null, fills: el.closest('form, [role="dialog"]') !== null && !el.matches('[role="tab"], summary') });
    }

    return one ? false : all;
}

/**
 * The same form stands on many pages, as the one that chooses the period does. It is gone through once in
 * a run, on the page that was first, and on the others it is taken down as it opens. `explored` keeps
 * which were, by the names of all that can be pressed in them.
 *
 * @param {object} by what the opening of the page lends: `page`, `arrive`, `settle`, `stand`, `requests` (those made so far),
 *   `isWriting` (whether one that writes was caught, and forgets it), `shot` (keeps a picture) and `dress` (looks for old clothes)
 */
export async function tellAll({ page, arrive, comeAgain = async () => false, alone = async () => [], settle, stand, requests, isWriting, shot, dress, press, within, explored = new Set(), most = MOST }) {
    const began = Date.now();
    const known = new Map();
    const taken = () => requests.splice(0).map((one) => asked(one.method, one.url, one.body));
    let sight = new Set();
    const surfaces = { tabs: [], dialogs: [] };
    const parts = new Set();
    const states = new Set();
    const meet = (reading, by) => {
        for (const file of reading.files) parts.add(file.replace('backend/resources/js/', ''));
        for (const state of reading.states) states.add(state);
        for (const kind of ['tabs', 'dialogs']) for (const one of reading[kind]) {
            const same = surfaces[kind].find((other) => JSON.stringify([other.n, other.file, other.tabs]) === JSON.stringify([one.n, one.file, one.tabs]));
            if (!same) surfaces[kind].push({ ...one, by });
        }
    };
    /** The words of the parts of a page that its figures point at, each once. */
    const rounds = [];
    const place = new Map();
    const bare = (to) => to.split('?')[0];
    /** What is new in a reading. A list that is asked for once more, in another order or by another page, has other rows and says nothing new by them. */
    const take = (reading, asks = null) => newIn(reading, known).filter((one) => !(one.cell && asks?.some(({ to }) => told.asks.some((first) => bare(first.to) === bare(to))))).map(({ cell, ...one }) => {
        if (one.round === undefined) return one;
        const text = reading.rounds[one.round];
        if (!place.has(text)) { place.set(text, rounds.length); rounds.push(text); }
        return { ...one, round: place.get(text) };
    });

    const first = await page.evaluate(READS, {});
    const told = { heading: first.heading, window: first.window, tall: first.tall, asks: taken(), things: [], presses: [], forms: [], left: 0, loads: 1 };
    told.things = take(first);
    meet(first, null);
    await shot([]);
    const clothes = dress ? await dress() : null;

    // Whatever is folded in the browser's own way is opened at once.
    const folded = await page.evaluate(READS, { folded: true });
    await settle();
    const unfolded = folded.opened > 0 || folded.things.length !== first.things.length || requests.length > 0 ? await page.evaluate(READS, {}) : null;
    if (unfolded) {
        meet(unfolded, ['folded']);
        told.presses.push({ path: ['folded'], asks: taken(), things: take(unfolded) });
    }

    let count = 0;
    let isFresh = unfolded === null;
    const seen = new Set();
    // What stands round the pages is pressed on the first of them, and takes nothing from what that page may be pressed for itself.
    const around = { presses: 0, time: 0 };
    const spent = () => count - around.presses >= most.presses || Date.now() - began - around.time > most.minutes * 60_000;
    const named = ({ key, time }) => `${key} ${time}`;
    // What stands outside the page and is there without it as well is pressed on one page of the run. What only this page puts there is its own.
    const isOwn = (one) => explored.has('frame known') && !explored.has(one.key);
    const list = async () => (await page.evaluate(pressables, { openers: OPENERS.join(', ') })).filter((one) => within !== 'main' || !one.frame || isOwn(one)).map((one) => (within === 'main' ? { ...one, frame: false } : one));
    async function pressOne(one) {
        if (!await page.evaluate(pressables, { openers: OPENERS.join(', '), one })) return 'gone';
        if (one.fills) { await page.evaluate(fills); await page.evaluate(pressables, { openers: OPENERS.join(', '), one }); }
        if (one.does !== 'press') {
            const field = page.locator('[data-press]').first();
            const done = await (one.does === 'look for' ? field.fill('ar', { timeout: 3000 }) : field.selectOption({ index: await field.evaluate((el) => (el.selectedIndex === el.options.length - 1 ? 0 : el.options.length - 1)) }, { timeout: 3000 })).then(() => true, () => false);
            if (one.does === 'look for') await page.waitForTimeout(400); // Whoever types is waited for.
            await settle();
            return done ? 'pressed' : 'failed';
        }
        const failed = await page.locator('[data-press]').first().click({ timeout: 3000 }).catch(({ message }) => message);
        await page.evaluate(() => document.querySelector('[data-press]')?.removeAttribute('data-press')).catch(() => {});
        await settle();

        return failed ? 'failed' : 'pressed';
    }
    const look = async () => new Set((await page.evaluate(READS, {})).things.filter(({ kind }) => kind !== 'act').map(keyOf));
    const isSame = (one, other) => one.size === other.size && [...one].every((key) => other.has(key));
    /** The page as it was before anything was pressed. */
    let home = null;
    /** Brings the page back to where a way of presses leads: within the application where that brings back all that stood there, and by loading it anew where it does not. */
    async function goBack(path) {
        const unfold = async () => { if (unfolded) { await page.evaluate(READS, { folded: true }); await settle(); } };
        if (await comeAgain()) await unfold();
        if (!isSame(home.sight, await look()) || (await stand()).look !== home.look) { await arrive(); await unfold(); told.loads++; }
        requests.splice(0);
        isWriting();
        for (const one of path) if (await pressOne(one) !== 'pressed') return false;
        requests.splice(0);
        isFresh = true;
        sight = path.length === 0 ? home.sight : await look();

        return true;
    }

    async function explore(path) {
        const all = (await list()).filter(({ words }) => !BACK.test(words));
        if (all.length > 0 && all.every(({ over }) => over)) {
            const mark = all.map(({ key }) => key).join('|');
            const by = told.presses.at(-1);
            if (by) by.form = createHash('sha256').update(mark).digest('hex').slice(0, 10);
            if (explored.has(mark)) { if (by) by.told = 'elsewhere'; return; }
            explored.add(mark);
            told.forms.push(mark);
        }
        for (const one of all) if (one.chosen) seen.add(named(one));
        // The way round a center, with the search in it, stands on each of its pages (`center/CenterNav.vue`), and is pressed on the first. A list of ways that is a page's own, as the reports in their catalogue, is the page.
        for (const one of all) if (one.nav && path.length === 0 && !seen.has(named(one))) { const mark = `nav ${one.key}`; if (explored.has(mark)) seen.add(named(one)); else { explored.add(mark); told.forms.push(mark); } }
        const here = all.filter((one) => one.time <= (one.inRow || one.over ? 1 : 2) && !one.isMore && !seen.has(named(one)));
        for (const one of here) seen.add(named(one));
        // Of what a search finds, the first few say how it is shown and where it leads.
        if (path.at(-1)?.does === 'look for') here.splice(3);
        for (const [at, one] of here.entries()) {
            if (spent()) { told.left += here.length - at; return; }
            const from = { presses: count, time: Date.now() };
            const isOn = await pressAndTell(path, one);
            if (path.length === 0 && (one.frame || one.nav)) { around.presses += count - from.presses; around.time += Date.now() - from.time; }
            if (!isOn) return;
        }
    }
    /** Presses one thing, tells what it brought and leaves the page as it was; false where the page does not come back. */
    async function pressAndTell(path, one) {
        const before = await stand();
        let did = await pressOne(one);
        if (did !== 'pressed' && !isFresh) did = await goBack(path) ? await pressOne(one) : 'gone';
        count++;
        if (did !== 'pressed') { told.presses.push({ path: [...path, one].map(({ words }) => words), ...(one.frame || one.nav ? { frame: true } : {}), failed: did, asks: [], things: [] }); await goBack(path); return true; }

        isFresh = false;
        const wrote = isWriting();
        const after = await stand();
        const isAway = after.path !== before.path;
        const reading = isAway || wrote ? null : await page.evaluate(READS, {});
        const way = [...path, one];
        // What took something off the page, or asked for another, is undone before the next is pressed: the order of two
        // choices is no part of what a page does, and a page that puts them the other way round does the same.
        const old = sight;
        if (reading) sight = new Set(reading.things.filter(({ kind }) => kind !== 'act').map(keyOf));
        const asks = taken();
        const entry = { path: way.map(({ words }) => words), ...(way.some(({ frame, nav }) => frame || nav) ? { frame: true } : {}), asks, things: reading ? take(reading, asks) : [] };
        if (isAway) entry.to = after.url;
        else if (after.url !== before.url) entry.view = after.url;
        const isOver = after.dialogs > before.dialogs;
        if (reading) {
            meet(reading, entry.path);
            if (isOver) entry.over = reading.dialogs.at(-1)?.n ?? '';
            // A choice that only marks itself, or puts the same list in another order, is no other sight of the page.
            if (isOver || entry.things.filter(({ kind }) => kind !== 'act').length > 4) { entry.shot = true; await shot(entry.path); if (dress && isOver) clothes.push(...(await dress()).map((fault) => ({ ...fault, pressed: entry.path.at(-1) }))); }
        }
        told.presses.push(entry);
        if (isAway || wrote || after.look !== before.look) return goBack(path);
        if (way.length < most.deep && (isOver || entry.things.length > 0)) await explore(way);
        if (!isOver && reading && (entry.asks.length > 0 || [...old].some((key) => !sight.has(key)))) return goBack(path);
        const now = await stand();
        if (now.path !== before.path || now.look !== before.look) return goBack(path);
        for (let tries = 0; tries < 2 && (await stand()).dialogs > before.dialogs; tries++) { await page.keyboard.press('Escape'); await settle(); }

        return (await stand()).dialogs === before.dialogs || goBack(path);
    }
    if (press) {
        sight = new Set((unfolded ?? first).things.filter(({ kind }) => kind !== 'act').map(keyOf));
        home = { sight, look: (await stand()).look };
        if (within === 'main' && !explored.has('frame known') && !explored.has('frame unknown')) {
            const round = await alone();
            for (const mark of round.length > 0 ? ['frame known', ...round] : ['frame unknown']) if (!explored.has(mark)) { explored.add(mark); told.forms.push(mark); }
            await goBack([]);
        }
        await explore([]);
    }

    return { ...told, rounds, surfaces, states: [...states], parts: [...parts].sort(), ...(clothes ? { clothes } : {}), seconds: Math.round((Date.now() - began) / 1000) };
}

/** What can be pressed outside the page now, by the names `tellAll` gives it. */
export const roundIn = async (page) => (await page.evaluate(pressables, { openers: OPENERS.join(', ') })).filter(({ frame }) => frame).map(({ key }) => key);

export { keyOf };
