// What a page keeps free for the pieces that are still on their way: their place and their height, so that nothing moves when they come.
import assert from 'node:assert/strict';
import test from 'node:test';
import { show } from '../../testing/drawings.mjs';

const { h } = await import('vue');
const { default: PageComing } = await import('./PageComing.vue');
const { default: Register } = await import('./Register.vue');

const register = (over) => show(Register, { label: 'Stock', noun: 'On hand', exception: { key: 'low', label: 'Runs out', held: null, lens: 'low' }, ...over }, { slots: { default: () => h('p', 'rows') } });
const head = (page) => page.every().find(({ props }) => String(props.class ?? '').includes('reg__head'));
const styleOf = (piece) => JSON.stringify(piece.style);

test('the head of a register has the height it will have while its figures are on their way', async () => {
    const page = await register({ held: null, coming: true, stands: 401 });
    assert.match(head(page).props.class, /reg__head--kept/);
    assert.match(styleOf(head(page)), /401/);
    assert.equal(page.marks('reg__bed').length, 1, 'its drawing has a bed');
    assert.equal(page.marks('reg__wait').length, 1, 'and so has what waits');
});

test('once they are there it is as high as what it holds', async () => {
    const page = await register({ held: 12, exception: { key: 'low', label: 'Runs out', held: 3, lens: 'low' }, coming: false, stands: 401 });
    assert.doesNotMatch(head(page).props.class, /reg__head--kept/);
    assert.equal(page.marks('reg__bed').length, 0);
});

test('a register that is not said to be coming keeps no place', async () => {
    const page = await register({ held: null });
    assert.doesNotMatch(head(page).props.class, /reg__head--kept/);
    assert.equal(page.marks('reg__bed').length, 0);
});

test('a lead that is drawn from an answer of its own has its place as one black piece', async () => {
    const page = await show(PageComing, { state: 'loading', form: 'lead', rows: [316] });
    const [lead] = page.marks('coming__lead');
    assert.match(styleOf(lead), /316px/);
    assert.equal(page.root.props['aria-busy'], 'true');
    assert.equal(page.root.props.role, 'status');
});

test('a count that will not come has no place kept for it, and one that was had stays', async () => {
    const hides = (page) => /display":\s*"none/.test(styleOf(head(page)));
    assert.equal(hides(await register({ held: null })), false, 'not asked for yet: its place stands');
    assert.equal(hides(await register({ held: null, lost: true })), true);
    assert.equal(hides(await register({ held: 72, lost: true })), false, 'the count of before is still true of before');
});
