/*
 * The legal officer of one entity: whether it works by itself, and the leave a person gives it.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import { worded } from '../../testing/legalDuty.mjs';

const operation = (key, over = {}) => ({ key, class: 'autonomous', label: `Does ${key}`, label_ar: `يعمل ${key}`, about: `About ${key}.`, about_ar: `عن ${key}.`, ...over });
const standing = ({ meta = {}, ...data } = {}) => ({
    data: { leave: null, last_run: null, suggestions_waiting: 0, ...data },
    meta: {
        may_give_leave: true,
        operations: [operation('watch'), operation('read'), operation('decide', { class: 'approval' })],
        cadences: [worded('daily', 'Every day', 'كل يوم'), worded('weekly', 'Every week', 'كل أسبوع')],
        note: { en: 'Nothing it writes binds anybody.', ar: 'لا شيء مما يكتبه مُلزم.' },
        ...meta,
    },
});

async function officer(answer, look) {
    const page = await openPage('/legal/officer?entity=1', {
        permissions: ['legal.view'],
        answers: { '/legal/entities': legalEntities(), '/legal/entities/1/officer': answer, 'PUT /legal/entities/1/officer/leave': { data: {} }, '/workforce/mine/who-works-on': { data: [] } },
    });
    try { await look(page); } finally { page.close(); }
}

test('leave is given for everything it could do, every day at six, unless its giver says otherwise', () => officer(standing(), async (page) => {
    await page.click('Let it work');
    await page.click('Let it work');

    const put = page.asked.find(({ method }) => method === 'PUT');
    assert.equal(put.path, '/legal/entities/1/officer/leave');
    assert.deepEqual(put.body, { operations: ['watch', 'read'], cadence: 'daily', hour: 6, weekday: null });
}));

test('whoever may not give leave reads that it does not work here, and is offered no press', () => officer(standing({ meta: { may_give_leave: false } }), async (page) => {
    assert.doesNotMatch(page.text(), /Let it work/);
}));
