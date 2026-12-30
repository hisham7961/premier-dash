/* The outline under an empty page is of the page that will stand there, and every page has one. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { shapeOf } from './firstShape.js';

test('a page is outlined as what it will show: days as days, money as columns, a register as rows', () => {
    assert.equal(shapeOf('/workforce'), 'rooms');
    assert.equal(shapeOf('/legal/calendar'), 'days');
    assert.equal(shapeOf('/enterprise/budgets'), 'columns');
    assert.equal(shapeOf('/strategy/brands'), 'cards');
    assert.equal(shapeOf('/legal/advisors/engagements'), 'cards');
    assert.equal(shapeOf('/workforce/employees'), 'rows');
    assert.equal(shapeOf('/somewhere'), 'rows');
    assert.equal(shapeOf('/legal/cases/999'), 'none', 'a record that is not here');
});

test('every shape an address can ask for is drawn', () => {
    const drawn = readFileSync(new URL('../components/ui/FirstShape.vue', import.meta.url), 'utf8');
    const asked = [...readFileSync(new URL('firstShape.js', import.meta.url), 'utf8').matchAll(/\['(\w+)', \//g)].map(([, name]) => name);

    assert.ok(asked.length >= 8);
    for (const name of [...asked, 'rows']) assert.match(drawn, new RegExp(`\\n {4}${name}: \\(\\) =>`), name);
});
