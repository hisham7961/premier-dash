/* What a source wrote as a code is read in words, and nothing else of an answer is touched. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { asSaid } from './asSaid.js';

const say = (code, days) => (days === null ? `<${code}>` : `<${code} ${days}>`);
const read = (one, view) => asSaid(one, view, say, (all) => all.join(' + '));
const told = (text, key = 'enterprise_supply.as_told') => ({ key, text, text_ar: text });

test('a code of a store has its words on the view that knows it, and a name that looks like one stays a name', () => {
    const block = { key: 'reasons', bars: [{ key: 'a', title: told('faulty'), value: { state: 'ok', value: 42 } }, { key: 'b', title: told('qafila') }] };
    const said = read(block, 'supply.returns');

    assert.deepEqual(said.bars.map(({ title }) => title.text), ['<faulty>', 'qafila']);
    assert.equal(said.bars[0].title.text_ar, '<faulty>');
    assert.deepEqual(said.bars[0].value, block.bars[0].value);
    assert.deepEqual(read(block, 'supply.stores'), block);
});

test('a cell that is a plain code is read as well, and its days are said', () => {
    const rows = [{ key: 'one', cells: { model: 'last_click', window: '7d_click_1d_view', who: 'email' }, link: 'last_click' }];

    assert.deepEqual(read(rows, 'marketing.claims')[0], { key: 'one', cells: { model: '<last_click>', window: '<click 7> + <view 1>', who: 'email' }, link: 'last_click' });
});

test('the name of a system loses the code of its connector and keeps every word of its own', () => {
    const named = (text) => read({ key: 'enterprise_center.connected.named', text, text_ar: text.replace(',', '،') }, 'integrations.connected').text_ar;

    assert.equal(named('Dalil Ads example, invented_ads'), 'Dalil Ads example');
    assert.equal(named('Primary, Odoo'), 'Primary، Odoo');
});

test('how grave something is begins with a great letter, as every state does', () => {
    assert.equal(read({ key: 'strategy_guard.severity.high', text: 'high', text_ar: 'عالية' }, 'tower.today').text, 'High');
});

test('a figure that is named a share and comes without its unit is so many of a hundred, and no other figure is', () => {
    const tiles = [
        { key: 'supply', value: { state: 'estimated', value: '90.80' }, before: { state: 'unavailable' } },
        { key: 'commerce', value: { state: 'ok', value: '12.5', currency: 'KWD' }, before: null },
    ];
    const [share, amount] = read({ kind: 'figures', tiles }, 'tower.areas').tiles;

    assert.equal(share.value.meta.unit, 'percent');
    assert.equal(share.value.value, '90.80');
    assert.deepEqual(share.before, tiles[0].before);
    assert.deepEqual(amount, tiles[1]);
    assert.deepEqual(read(tiles, 'tower.health'), tiles);
});
