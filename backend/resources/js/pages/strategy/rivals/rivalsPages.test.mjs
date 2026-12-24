/*
 * Competitors from the list to what came of an answer: what does not compare shows no distance, a forecast,
 * an assumption and a change that was seen are told apart by their words, no intention is claimed, and each
 * reader is shown the acts that are theirs.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const RIGHTS = ['strategy.view', 'strategy.view_sources', 'strategy.manage_watchlists', 'strategy.evaluate_sources', 'strategy.prepare', 'legal.view'];
const AT = '/strategy/companies/7';
const RECORDS = {
    '/rivals': 'rivals', '/rivals/1': 'rivals-one', '/rivals/1/items': 'rivals-one-items', '/rivals/1/items/1': 'rivals-one-items-one', '/rivals/1/sightings': 'rivals-one-sightings', '/rivals/1/evidence': 'rivals-one-evidence',
    '/rival-comparisons': 'rival-comparisons', '/rival-comparisons/series': 'rival-comparisons-series', '/rival-matches': 'rival-matches', '/rival-changes': 'rival-changes', '/rival-changes/16/effect': 'rival-changes-one-effect',
    '/rival-outlooks': 'rival-outlooks', '/rival-outlooks/5/effect': 'rival-outlooks-one-effect', '/rival-responses': 'rival-responses', '/rival-responses/1': 'rival-responses-one',
};
const under = (path) => path.replace(/^(?:(\w+) )?\//, (all, method) => `${method ? `${method} ` : ''}${AT}/`);
const answersOf = (over = {}) => ({
    '/strategy/center/companies': strategyCompanies(),
    ...Object.fromEntries(Object.entries(RECORDS).map(([path, name]) => [`${AT}${path}`, fixture(name)])),
    ...Object.fromEntries(Object.entries(over).map(([path, answer]) => [under(path), answer])),
});
const open = (path, { answers = {}, permissions = RIGHTS, ...over } = {}) => openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}entity=7`, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over,
});
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace(AT, ''), body]);
const askedOf = (page, path) => page.asked.filter((one) => one.path === `${AT}${path}`).at(-1)?.query;
const PAGES = [
    'competitors', 'competitors/1', ...['items', 'prices', 'offers', 'changes', 'evidence', 'items&item=1'].map((tab) => `competitors/1?tab=${tab}`),
    'comparisons', 'comparisons?offer=offer.shampoo', 'comparisons?view=matches', 'changes', 'changes?view=ahead', 'changes?view=answers', 'changes?change=16', 'changes?outlook=5', 'changes?view=answers&response=1',
];

test('every page is whole in both languages, and no figure drifts in an Arabic sentence', async () => {
    for (const locale of ['en', 'ar']) {
        for (const path of PAGES) {
            const page = await open(path, { locale });
            const text = page.text();
            assert.ok(text.length > 300, path);
            assert.ok(!/strategy\.(?:rivals|fetch|parts)\.|undefined|\[object|\bNaN\b|\{\w+\}/.test(text), `${locale} ${path}: ${text.match(/strategy\.\w+\.\S+|undefined|\[object|NaN|\{\w+\}/)?.[0]}`);
            if (locale === 'ar') assert.deepEqual(page.driftingFigures(), [], path);
        }
    }
});
