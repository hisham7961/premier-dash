import assert from 'node:assert/strict';
import { test } from 'node:test';
import { atOnce, byMatter, MATTERS } from './ways.js';

const way = (key, more = {}) => ({ key, fits: null, takes: [], ...more });

test('every way stands once, under its matter or under what is left, and what does not fit comes last', () => {
    const all = [...MATTERS.flatMap(({ ways }) => ways), 'something_new'].map((key) => way(key, { fits: key === 'morning' ? false : null }));
    const groups = byMatter(all);
    assert.deepEqual(groups.flatMap(({ ways }) => ways.map(({ key }) => key)).sort(), all.map(({ key }) => key).sort());
    assert.equal(groups.at(-1).key, 'other');
    assert.equal(groups[0].ways.at(-1).key, 'morning');
    assert.deepEqual(byMatter([way('contract')]).map(({ key }) => key), ['law'], 'a matter without a way is not there');
});

test('few can be asked at once: one of a matter, nothing left to say, none that does not fit', () => {
    const ways = [way('morning', { fits: false }), way('end_of_the_day'), way('collecting'), way('missing_payout', { fits: true }), way('contract', { takes: [{ key: 'document', needed: true }] }), way('pressure_on_cash')];
    assert.deepEqual(atOnce(ways).map(({ key }) => key), ['missing_payout', 'end_of_the_day']);
    assert.equal(atOnce(MATTERS.flatMap((one) => one.ways).map((key) => way(key))).length, 4);
});
