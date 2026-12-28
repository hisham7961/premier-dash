/*
 * Whether what is taken off a page is found: one figure, one button, one column, one link, one word, one
 * choice of a list, one hint and one field at a time. A page is taken down as it stands, then each time once
 * more without that one thing, and the two are held beside each other as two releases are.
 */
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { compared, lost } from './compared.mjs';
import { READS } from './says.mjs';

/** Runs in the browser: takes the first thing of a kind off the page that stands there once, and says what it was. */
function takeOut(kind) {
    const main = document.querySelector('[role="dialog"]') ?? document.querySelector('main') ?? document.body;
    const shown = (el) => el.checkVisibility();
    const text = (el) => el.textContent.replace(/\s+/g, ' ').trim();
    const once = (all, by = text) => { const list = [...all].filter((el) => shown(el) && by(el)); return list.find((el) => list.filter((other) => by(other) === by(el)).length === 1); };
    const gone = {
        figure: () => { const el = once([...main.querySelectorAll('*')].filter((one) => one.children.length === 0 && /^[−-]?\d[\d,.]*\d$/.test(text(one)) && !one.closest('button, a, svg, thead'))); const was = el && text(el); el?.remove(); return was; },
        button: () => { const el = once([...main.querySelectorAll('button:not([role="tab"])')].filter((one) => ![...main.querySelectorAll('a')].some((link) => text(link) === text(one))), (one) => one.getAttribute('aria-label') ?? text(one)); const was = el && (el.getAttribute('aria-label') ?? text(el)); el?.remove(); return was; },
        link: () => { const el = once(main.querySelectorAll('a[href]'), (one) => one.getAttribute('href')); const was = el?.getAttribute('href'); el?.replaceWith(document.createTextNode(el.textContent)); return was; },
        column: () => { const head = [...main.querySelectorAll('thead th')].filter((one) => text(one).length > 2).at(1); if (!head) return undefined; const was = text(head); const at = [...head.parentElement.children].indexOf(head); for (const row of head.closest('table').querySelectorAll('tr')) row.children[at]?.remove(); return was; },
        word: () => { const el = once([...main.querySelectorAll('p')].filter((one) => one.children.length === 0 && text(one).length > 12 && text(main).split(text(one)).length === 2)); const was = el && text(el); el?.remove(); return was; },
        choice: () => { const el = [...main.querySelectorAll('select')].find((one) => shown(one) && one.options.length > 2)?.options; const was = el && text(el[el.length - 1]); el?.[el.length - 1].remove(); return was; },
        hint: () => { const el = [...main.querySelectorAll('[title]')].find((one) => shown(one) && one.title.length > 8 && !text(main).includes(one.title) && one.title !== text(one)); const was = el?.title; el?.removeAttribute('title'); return was; },
        field: () => { const el = [...main.querySelectorAll('input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), textarea')].find(shown); const was = el && (el.getAttribute('aria-label') || el.labels?.[0]?.textContent || el.placeholder); el?.remove(); return was; },
    }[kind]();

    return gone === undefined ? null : gone;
}

export const KINDS = ['figure', 'button', 'link', 'column', 'word', 'choice', 'hint', 'field'];

/** Hands back, for each kind there is on the page, what was taken out and whether it was found; and first whether nothing was found where nothing was taken. */
export async function takenOut(page, arrive) {
    const told = async () => { const { things, rounds } = await page.evaluate(READS, {}); return { address: page.url(), things, rounds, presses: [], asks: [] }; };
    await arrive();
    const before = await told();
    await arrive();
    const same = compared(before, await told());
    const results = [{ kind: 'nothing', what: null, found: lost(same) + same.added.length, says: [...same.gone, ...same.changed, ...same.less, ...same.added].slice(0, 5).map(({ what }) => what) }];
    for (const kind of KINDS) {
        await arrive();
        const what = await page.evaluate(takeOut, kind);
        if (what === null) continue;
        const { gone, changed, less } = compared(before, await told());
        results.push({ kind, what: what.slice(0, 80), found: gone.length + changed.length + less.length, says: [...gone, ...changed, ...less].slice(0, 4).map((one) => `${one.kind}: ${one.what}`) });
    }

    return results;
}

/**
 * Whether the comparison can be believed, tried on pages of the application itself: nothing is found where nothing was
 * taken out, and each kind of thing that was taken out is found on every page where it stood once.
 *
 * @returns {number} 0 where it can be, 1 where not
 */
export async function selfTest({ set, tree, port, copyOf, drop, addresses = ['/', '/finance', '/payments', '/cash-flow', '/legal/risks', '/strategy'] }) {
    process.env.TOUR_TREE = tree;
    process.env.TOUR_NOW = set.now ?? '';
    process.env.DB_DATABASE = copyOf(`${set.world}_self_test`);
    const [{ served }, { Lane, SIZES }, { filesByMark }] = [await import('./server.mjs'), await import('./opening.mjs'), await import('./pages.mjs')];
    const base = `http://127.0.0.1:${port}`;
    const stopServer = await served({ flags: { serve: port }, base, workers: 1 });
    const { chromium } = createRequire(import.meta.url)(set.playwright ?? 'playwright');
    const browser = await chromium.launch();
    const lane = new Lane(browser, JSON.parse(readFileSync(set.tokens, 'utf8')), await filesByMark(), { now: set.now ?? null });
    const page = await lane.page({ reader: 'owner', language: 'ar', width: Object.keys(SIZES)[0] });
    const all = [];
    try {
        for (const address of addresses) {
            const results = await takenOut(page, async () => { await page.goto(base + address, { waitUntil: 'networkidle' }); await page.waitForTimeout(500); });
            all.push(...results.map((one) => ({ ...one, address })));
            for (const { kind, what, found, says } of results) console.log(`${address} ${kind}${what === null ? '' : ` "${what}"`}: ${found === 0 ? 'nothing is found' : `found, ${says[0]}`}`);
        }
    } finally {
        await browser.close();
        stopServer();
        drop(process.env.DB_DATABASE);
    }
    const wrong = all.filter(({ kind, found }) => (kind === 'nothing') === (found > 0));
    console.log(wrong.length === 0 ? `Everything that was taken out was found, ${all.length} trials.` : `${wrong.length} of ${all.length} trials went wrong.`);

    return Number(wrong.length > 0);
}
