/* A statement in words, and what is sent for one. */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};
const { amountOf, factWords, groupsOf, periodText, priceText, shortAddress, sidesOf } = await import('./know.js');
const { heldOf, roleBody, statementBody } = await import('./knowForms.js');

const bare = (text) => text?.replace(/[\u2066-\u2069]/g, '');
const words = { t: (key, more = {}) => [key.split('.').at(-1), ...Object.values(more)].join(' '), locale: 'en', nameOf: (list, code) => (code ? `${list}:${code}` : null) };

test('a statement nobody knows has no words, and one that is known has its own', () => {
    assert.equal(factWords({ section: 'goals', key: 'goals:not-known', value: null }, words).text, null);
    assert.equal(factWords({ section: 'markets', key: 'market:KW', value: { country: 'KW', state: 'present' } }, words).title, 'Kuwait');
});

test('a brand says each role with its country and whether it is proven, and none is made up', () => {
    const said = factWords({ section: 'brands', key: 'brand:1', value: { name: 'Dune Rose', role: 'agent', roles: [{ role: 'agent', country: 'KW', is_proven: true }, { role: 'distributor', country: null, is_proven: false }] } }, words);

    assert.equal(bare(said.text), 'roles:agent, Kuwait, proven');
    assert.deepEqual(said.notes.map(bare), ['roles:distributor, everywhere, notProven']);
    assert.equal(factWords({ section: 'brands', key: 'brand:2', value: { name: 'Amber', role: null, roles: [] } }, words).text, 'noRole');
});

test('a price keeps the places of its currency, and a month is not called one times a month', () => {
    assert.match(bare(priceText({ price: '12.5', currency: 'KWD', per: null }, 'KW', words)), /12\.500 KWD, Kuwait/);
    assert.equal(periodText({ every: 1, unit: 'month' }, words), 'everyOne periods:month');
    assert.equal(priceText({ price: null }, 'KW', words), null);
});

test('an amount worked out at a rate takes the places of its currency, and one that was written keeps its own', () => {
    const bare = (said) => said.replace(/[\u2066-\u2069]/g, '');
    assert.equal(bare(amountOf('33505473.421844', 'KWD', 'en', { isWorkedOut: true })), '33,505,473.422 KWD');
    assert.equal(bare(amountOf('33505473.421844', 'KWD', 'en')), '33,505,473.421844 KWD');
    assert.equal(bare(amountOf('0.0004', 'KWD', 'en', { isWorkedOut: true })), '0.0004 KWD', 'nothing would be left of it');
});

test('what disagrees is held together by its place, and rows by what they have in common', () => {
    const facts = [{ id: 1, section: 'offers', key: 'price:1', market: 'KW' }, { id: 2, section: 'offers', key: 'price:1', market: 'AE' }, { id: 3, section: 'offers', key: 'price:1', market: 'KW' }];
    assert.deepEqual(sidesOf(facts).map((one) => one.facts.map(({ id }) => id)), [[1, 3], [2]]);
    assert.deepEqual(groupsOf([{ country: 'KW' }, { country: 'KW' }, { country: null }], 'country').map(({ key, rows }) => [key, rows.length]), [['KW', 2], [null, 1]]);
    assert.equal(shortAddress('https://www.a.example/shop/'), 'a.example/shop');
});

test('a proof is chosen as one thing and sent as two, and a correction names what it replaces', () => {
    assert.deepEqual(roleBody({ role: 'agent', proof: 'legal_document/4' }), { role: 'agent', proof_type: 'legal_document', proof_id: 4 });
    assert.deepEqual(roleBody({ proof: null }), { proof_type: null, proof_id: null });
    const body = statementBody({ country: 'KW', state: 'present' }, { section: 'markets', key: null, fact: { id: 7, section: 'markets', key: 'market:KW' } });
    assert.equal(body.instead_of, 7);
    assert.deepEqual([body.section, body.value.country], ['markets', 'KW']);
});

test('a proof that lapsed is told as that, and a band of prices says of how many products it is', () => {
    const said = factWords({ section: 'brands', key: 'brand:1', value: { name: 'Dune Rose', role: 'agent', roles: [{ role: 'agent', country: 'KW', is_proven: false, has_lapsed: true }] } }, words);
    assert.equal(bare(said.text), 'roles:agent, Kuwait, hasLapsed');
    const band = (more) => bare(factWords({ section: 'operations', key: 'operation:price_band', value: { kind: 'price_band', figures: { low: '1', middle: '2', high: '3', currency: 'KWD', products: 60, ...more } } }, words).text);
    assert.match(band({}), /^band /);
    assert.match(band({ of: 70 }), /^bandInPart 60 70 /);
});

test('a correction opens with the old words and without the mark they had', () => {
    const held = heldOf({ section: 'segments', key: 'segment:1', value: { kind: 'consumer', name: 'Mothers' }, language: 'en', is_public: true });
    assert.deepEqual([held.name, held.is_public], ['Mothers', undefined]);
});
