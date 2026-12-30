/*
 * The marks of a way are drawn and not read, so each station says in words where it is: a payment that was matched and one that was
 * not would otherwise be the same to whoever hears the page.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { show } from '../../testing/drawings.mjs';

const said = { en: { done: 'step done', none: 'step not done yet', late: 'step late' }, ar: { done: 'خطوة تمت', none: 'خطوة لم تتم بعد', late: 'خطوة متأخرة' } };

test('a station says whether it is behind, and one the document does not have says only its name', async () => {
    const Way = (await import('./Way.vue')).default;
    for (const locale of ['en', 'ar']) {
        for (const at of ['done', 'none', 'late', 'part', 'here', 'off']) {
            const page = await show(Way, { label: 'Standing', steps: [{ key: 'one', label: 'Matched', at, icon: 'link' }] }, { locale });
            const all = page.text();
            assert.ok(all.includes('Matched'));
            if (said[locale][at]) assert.ok(all.includes(said[locale][at]), `${locale} ${at}: ${all}`);
            if (at === 'off') assert.equal(all.trim(), 'Matched');
            assert.doesNotMatch(all, /record\.step/);
            page.close();
        }
    }
});
