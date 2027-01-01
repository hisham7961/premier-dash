/* What wants a hand today: each matter is called by its name once in the list and once where it is read, with how long it has been open. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { show } from '../../testing/drawings.mjs';

const SplitView = (await import('./SplitView.vue')).default;
const say = (text, textAr = text) => ({ key: 'invented', text, text_ar: textAr });
const column = (key, type, more = {}) => ({ key, type, title: say(key), ...more });
const ago = (days) => new Date(Date.parse(`${new Date().toISOString().slice(0, 10)}T00:00:00Z`) - days * 86_400_000).toISOString().slice(0, 10);
const row = (key, name, days) => ({ key, link: null, cells: { what: { said: say(name) }, how: { said: say('Critical'), tone: 'act' }, since: days === null ? null : ago(days) } });
const block = (rows) => ({ key: 'now', kind: 'table', title: say('First of all'), says: say('Shown'), columns: [column('what', 'words', { is_main: true }), column('how', 'state'), column('since', 'day')], rows, all: rows.length });
const said = { key: 'sources', kind: 'said', title: say('Connected systems'), sentences: [{ said: say('They need a hand: 4 of 19'), tone: 'watch', link: null }] };
const times = (text, word) => text.split(word).length - 1;

test('every matter stands in the list with how long it is open, and the line under the one that is read names none of them again', async () => {
    const page = await show(SplitView, { now: block([row('a', 'A tax return', 9), row('b', 'A stopped shop', 61), row('c', 'A paper without a day', null)]), said });
    const text = page.plain();
    const list = page.marks('list__one').map((one) => one.text().replace(/[⁦-⁩]/g, ''));
    page.close();

    assert.match(list[0], /A tax return.*9 days ago/);
    assert.match(list[1], /A stopped shop.*61 days ago/);
    assert.doesNotMatch(list[2], /ago|Today/, 'a day nobody knows is not written');
    assert.deepEqual(page.marks('line__name').length + page.marks('line__rest').length, 0);
    assert.equal(times(text, 'They need a hand: 4 of 19'), 1);
});

test('one matter alone is read without a list, with its day beside how grave it is', async () => {
    const page = await show(SplitView, { now: block([row('b', 'A stopped shop', 61)]), said });
    const text = page.plain();
    page.close();

    assert.equal(page.marks('list__one').length, 0);
    assert.match(text, /61 days ago/);
});
