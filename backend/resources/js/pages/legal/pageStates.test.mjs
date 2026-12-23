/*
 * Every page of the legal center while the server is silent, and after it has said no.
 *
 * `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md` lists these pages and `parityDocument.test.mjs` holds that
 * list to the router. This opens each of them five times and reads the state it draws, the addresses
 * it asks, and whether everything it says came from the dictionary or from the server. A name, an
 * amount or a date that stands there without an answer was written into the page.
 *
 * What a page says when nothing is on record, when nobody knows a figure or when something is still
 * needed from outside depends on the answer. Its own test holds that, and `tools/legal-pages/` opens
 * all of them over the real server of an installation with nothing in it.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { NOT_YET, openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import en from '../../i18n/en.js';

const { ENTITY_PARTS, partPath } = await import('../../lib/entityParts.js');
const { routes } = await import('../../router.js');

/* ── The pages, with an example where an address names a record ───────────────────────── */

/** The first of these that fits what an address asks for. Several scenarios are told apart by commas. */
const EXAMPLES = ['7,8', '7', '2026'];

/** The addresses of one route: each word it may stand for, and nothing where a part may be left out. */
const written = (path) => path.split('/').slice(1).reduce((all, part) => {
    const [, only, optional] = /^:\w+(?:\((.+)\))?(\?)?$/.exec(part) ?? [];
    const words = only && /^[\w|]+$/.test(only) ? only.split('|') : [EXAMPLES.find((one) => new RegExp(`^(?:${only ?? '\\d'})$`).test(one))];
    const said = !part.startsWith(':') ? [`/${part}`] : [...(optional ? [''] : []), ...(optional && !only ? [] : words.map((word) => `/${word}`))];

    return all.flatMap((before) => said.map((one) => before + one));
}, ['']);

const PAGES = [
    ...routes.find(({ path }) => path === '/legal').children.filter(({ component }) => component).flatMap(({ path }) => written(path)),
    // The parts of a company's page, which its route only knows as a word.
    ...ENTITY_PARTS.slice(1).map(({ key }) => partPath(7, key)),
];

/** Who the companies are is asked before any page can ask about one of them. */
const DIRECTORY = '/legal/entities';
const directory = legalEntities({ id: 7 });

/** The settings of tax stand where they stood before there was a center, and are asked there. */
const ASKS_ELSEWHERE = ['/legal/tax'];

/* ── What the server has, and what a page may say without it ──────────────────────────── */

const server = Object.entries(JSON.parse(readFileSync(new URL('../../../../../docs/openapi.json', import.meta.url), 'utf8')).paths)
    .flatMap(([path, verbs]) => Object.keys(verbs).map((verb) => ({ verb: verb.toUpperCase(), fits: new RegExp(`^${path.replace('/api/v1', '').replace(/\{\w+\}/g, '[^/]+')}$`) })));

const has = ({ method, path }) => server.some(({ verb, fits }) => verb === method && fits.test(path));

const every = (from) => (typeof from === 'string' ? [from] : Object.values(from ?? {}).flatMap(every));
const tidy = (words) => words.replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
const literal = (words) => words.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

const REFUSED = 'You do not have permission to view this.';
const sentences = new Set([...every(en), ...every(directory), REFUSED, new Intl.DisplayNames('en', { type: 'region' }).of('KW')].map(tidy));
/** Sentences with a place for a name or a number, where enough is left of them to be recognised. */
const filled = every(en).filter((words) => /\{\w+\}/.test(words) && words.replace(/\{\w+\}/g, '').trim().length > 3)
    .map((words) => new RegExp(`^${tidy(words).split(/\{\w+\}/).map(literal).join('.*')}$`));

/** An amount or a percentage is nobody's but the server's, even where the dictionary says it. */
const AMOUNT = /\d[\d.,]*\s?(?:%|[A-Z]{3}\b)/;
/** Whether it is the dictionary's, the server's or a quarter of the calendar, or a few of them set apart by commas. */
const accounted = (said) => !AMOUNT.test(said) && (sentences.has(said) || /^Q[1-4] \d{4}$/.test(said) || filled.some((one) => one.test(said))
    || (said.includes(', ') && said.split(', ').every(accounted)));
const strange = (words) => words.map(tidy).filter((said) => !accounted(said));

/* ── The five times ───────────────────────────────────────────────────────────────────── */

const says = (status, error, message) => () => new Response(JSON.stringify({ error, message, message_ar: message }), { status });

/** The state a page draws, and what the server does meanwhile. */
const TIMES = {
    loading: NOT_YET,
    forbidden: says(403, 'forbidden', REFUSED),
    off: says(403, 'not_turned_on', REFUSED),
    offline: () => { throw new TypeError('fetch failed'); },
    error: says(500, 'server_error', REFUSED),
};

const drawn = (page) => new Set(page.all('div').flatMap(({ props }) => [...String(props.class ?? '').matchAll(/\bstate(?:__icon)?--(\w+)/g)].map(([, state]) => state)));

test('an amount or a name nobody sent is told apart from what the dictionary says', () => {
    assert.deepEqual(strange(['Try again', 'Q4 2026', 'First Trading Company W.L.L.', '12,500.000 KWD', 'Try again, Gulf Example Trading']), ['12,500.000 KWD', 'Try again, Gulf Example Trading']);
});

for (const [state, otherwise] of Object.entries(TIMES)) {
    test(`every page is drawn as ${state}, asks what the server has and says nothing of its own`, async () => {
        const wrong = [];
        assert.ok(PAGES.length > 140, `found ${PAGES.length} pages`);

        for (const at of PAGES) {
            const page = await openPage(at, { otherwise, answers: at === DIRECTORY ? {} : { [DIRECTORY]: directory } });
            const states = drawn(page);

            if (!states.has(state)) wrong.push(`${at} draws ${[...states].join(', ') || 'no state'}`);
            if (state !== 'loading' && states.has('loading')) wrong.push(`${at} goes on waiting`);
            wrong.push(...strange(page.words()).map((line) => `${at} says "${line}"`));

            if (!page.asked.some(({ path }) => /^\/legal\/(?!choices)/.test(path) && (path !== DIRECTORY || at === DIRECTORY)) && !ASKS_ELSEWHERE.includes(at)) wrong.push(`${at} asks nothing of the center`);
            wrong.push(...page.asked.filter((one) => !has(one)).map(({ method, path }) => `${at} asks ${method} ${path}`));

            if (['offline', 'error'].includes(state) && states.has(state)) {
                const before = page.asked.length;
                await page.click(en.app.retry);
                if (page.asked.length === before) wrong.push(`${at} does not ask again`);
            }
            page.close();
        }

        assert.deepEqual(wrong, []);
    });
}
