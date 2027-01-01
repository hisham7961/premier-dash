/* Figures that are all nought in one sentence: what each means stays, and those nobody knows are called by their names. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { show } from '../../../testing/drawings.mjs';
import { answerOf } from '../../../testing/enterpriseViews.mjs';

const NoughtsBlock = (await import('./NoughtsBlock.vue')).default;
const say = (text) => ({ key: 'invented', text, text_ar: text });
const [ordered, margin] = ['ordered', 'margin'].map((name) => answerOf('figures').data.blocks.flatMap(({ tiles }) => tiles ?? []).find(({ key }) => key === name));
const tile = (title, value, says = null) => ({ ...ordered, key: title, title: say(title), value, says: says ? say(says) : null, before: null, change: null, course: [] });
const nought = { ...ordered.value, value: '0.000' }, unknown = margin.value;

test('a nought keeps what it means, one that only counts none is not said twice, and every unknown figure has its name', async () => {
    const page = await show(NoughtsBlock, { block: { tiles: [
        tile('What seems idle', nought, 'A question, not a saving.'), tile('Missed', nought, 'Number of cases: 0'),
        tile('Uptime', unknown), tile('Time watched', unknown), tile('Downtime', unknown), tile('Share of errors', unknown),
    ] } });
    const text = page.plain();
    page.close();

    assert.match(text, /Nought in each of these: What seems idle, Missed\./);
    assert.match(text, /What seems idle: A question, not a saving\./);
    assert.doesNotMatch(text, /Number of cases: 0|All but/);
    for (const name of ['Uptime', 'Time watched', 'Downtime', 'Share of errors']) assert.ok(text.includes(name), `${name}: ${text}`);
});
