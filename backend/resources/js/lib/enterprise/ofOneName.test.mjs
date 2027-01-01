import assert from 'node:assert/strict';
import test from 'node:test';
import { rowsApart, toldApart } from './ofOneName.js';

const t = (key, { name, n, of }) => `${name.replace(/[\u2068\u2069]/g, '')} ${n}/${of}`;
const offered = [{ value: 4, title: 'shop-site' }, { value: 1, title: 'Sahab' }, { value: 5, title: 'shop-site' }, { value: 'ai', title: { en: 'Models' } }];

test('several of one name are told apart by their place among them, and a name that stands once is left alone', () => {
    const nameOf = toldApart(offered, t, 'en');

    assert.deepEqual([nameOf(4, 'shop-site'), nameOf('5', 'shop-site'), nameOf(1, 'Sahab')], ['\u200eshop-site 1/2', '\u200eshop-site 2/2', 'Sahab']);
    assert.equal(toldApart(offered, t, 'ar')(4, 'shop-site'), '\u200fshop-site 1/2');
});

test('one that is no longer offered, or a reader who is offered nothing, keeps the name as the server wrote it', () => {
    assert.equal(toldApart(offered, t, 'en')(9, 'shop-site'), 'shop-site');
    assert.equal(toldApart(undefined, t, 'en')(4, 'shop-site'), 'shop-site');
});

test('the rows keep everything else, and one about nothing stays as it is', () => {
    const rows = [{ id: 7, project: { id: 5, name: 'shop-site' } }, { id: 8, project: null }];

    assert.deepEqual(rowsApart(rows, 'project', offered, t, 'en'), [{ id: 7, project: { id: 5, name: '\u200eshop-site 2/2' } }, { id: 8, project: null }]);
});
