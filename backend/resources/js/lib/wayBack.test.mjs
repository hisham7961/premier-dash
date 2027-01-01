import { test } from 'node:test';
import assert from 'node:assert/strict';
import { placeOf, standsThere } from './wayBack.js';

/** As much of a page as is asked for: what lies round a piece, whether it is still there, and what can be pressed in it. */
const box = (tag, parentElement = null) => ({ tagName: tag.toUpperCase(), parentElement, isConnected: true, inside: [], ownerDocument: null, querySelectorAll() { return this.inside; }, matches(some) { return some.split(', ').includes(tag); } });
const press = (name, parentElement = null) => ({ tagName: 'BUTTON', textContent: name, parentElement, isConnected: true });

test('the piece that opened the window has the keyboard back while it stands', () => {
    const row = box('li', box('main')), change = press('Change: rent', row);
    assert.equal(standsThere(placeOf(change)), change);
});

test('a line drawn anew is found by its name in what is left round it, and by what stands there where its name has changed', () => {
    const main = box('main'), list = box('ul', main), row = box('li', list), change = press('Change: rent', row), place = placeOf(change);
    change.isConnected = false; row.isConnected = false;
    const first = press('Add'), anew = press('Change: rent');
    list.inside = [first, anew];
    assert.equal(standsThere(place), anew);
    list.inside = [first, press('Change: the rent')];
    assert.equal(standsThere(place), null, 'it is waited for before another is taken');
    assert.equal(standsThere(place, true), first);
});

test('where the whole page was drawn anew one alone of that name is taken, and never just anything', () => {
    const main = box('main'), row = box('li', main), change = press('Change', row), place = placeOf(change);
    change.isConnected = false; row.isConnected = false;
    main.inside = [press('Back'), press('Change'), press('Change')];
    assert.equal(standsThere(place, true), null);
    const alone = press('Change'); main.inside = [press('Back'), alone];
    assert.equal(standsThere(place), alone);
});
