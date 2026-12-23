/*
 * The places the legal center can be narrowed to, and what becomes of a choice that is no longer one.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { legalChoices, legalEntities } from '../testing/legal.mjs';
import { roundList } from '../testing/legalWork.mjs';

/** The store, as a page that follows it left it. */
async function placesOf(choices, look) {
    const inbox = { data: [], meta: { counts: { total: 0, overdue: 0, today: 0, week: 0, by_kind: {} }, kinds: [], total: 0 } };
    const page = await openPage('/legal/inbox', { answers: { '/legal/entities': legalEntities(), '/legal/inbox': inbox, '/legal/standing-tasks': roundList(), '/legal/choices/view': choices } });
    const { useLegalPlaceStore } = await import('./legalPlaces.js');
    const { useFilterStore } = await import('./filters.js');

    await look(useLegalPlaceStore(), useFilterStore(), page);
    page.close();
}

test('a part of a country is known by the country it is in, however deep it lies', async () => {
    await placesOf(legalChoices(), (places) => {
        assert.equal(places.countryOf(5).id, 3);
        assert.equal(places.countryOf(3).id, 3);
        assert.equal(places.countryOf(99), null);
        assert.deepEqual([...places.within(3)].sort(), [3, 4, 5]);
        assert.deepEqual([...places.within(1)], [1]);
    });
});

test('a place taken off the register, or an activity off the list, stops being a choice', async () => {
    await placesOf(legalChoices(), async (places, filters, page) => {
        await page.narrow({ jurisdiction: 99, activity: 'taken_off', asOf: '2026-06-30' });
        await places.load();

        assert.deepEqual([filters.jurisdiction, filters.activity, filters.asOf], [null, null, '2026-06-30']);
    });
});

test('while the list cannot be read, what was chosen before is kept', async () => {
    const refused = () => new Response('{}', { status: 503 });

    await placesOf(refused, async (places, filters, page) => {
        await page.narrow({ jurisdiction: 3 });
        await places.load();

        assert.equal(filters.jurisdiction, 3);
    });
});
