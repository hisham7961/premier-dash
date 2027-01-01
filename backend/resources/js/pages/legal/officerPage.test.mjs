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

async function officer(answer, look, { permissions = ['legal.view'], more = {} } = {}) {
    const page = await openPage('/legal/officer?entity=1', {
        permissions,
        answers: { ...more, '/legal/entities': legalEntities(), '/legal/entities/1/officer': answer, 'PUT /legal/entities/1/officer/leave': { data: {} }, '/workforce/mine/who-works-on': { data: [] } },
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

/* ── Where it works ──────────────────────────────────────────────────────────────────── */

const run = { id: 1, cause: worded('due', 'By itself', 'من نفسه'), state: worded('done', 'Finished', 'اكتمل'), why: null, started_at: '2026-12-20T03:00:00+00:00', finished_at: '2026-12-20T03:01:00+00:00', late_since: null, read: 20, made: 3, moved: 1, to: '/legal/officer/runs/1?entity=1' };
const suggestion = (id, title, over = {}) => ({
    id, kind: worded('remedy', 'To do', 'عمل مقترح'), title, title_ar: title, act: 'Record the facts.', act_ar: 'سجّل المعلومات.', state: worded('proposed', 'Waiting', 'ينتظر'),
    about: `/legal/status/${id}?entity=1`, found_at: '2026-12-20T03:00:00+00:00', run: { id: 1, to: run.to }, may_decide: true, decided_by: null, decided_at: null, decision_note: null, became: null, ...over,
});
const works = standing({
    leave: { stands: true, given_by: { id: 1, name: 'Owner' }, given_at: '2026-12-01T03:00:00+00:00', operations: ['watch'], cadence: worded('daily', 'Every day', 'كل يوم'), hour: 6, weekday: null, zone: 'Asia/Kuwait', next_at: '2026-12-22T03:00:00+00:00', ended_by: null, ended_at: null },
    last_run: run, suggestions_waiting: 2,
});
const page = (total, rows) => ({ data: rows, meta: { total, current_page: 1, per_page: 20, last_page: 1, severities: [], likelihoods: [], evidence_kinds: [] } });
const more = {
    '/legal/entities/1/officer/runs': page(1, [run]),
    '/legal/entities/1/officer/suggestions': page(2, [suggestion(4, 'Not known whether this is owed: Keep the books'), suggestion(5, 'Not known whether this is owed: Yearly return')]),
};

test('how much passes without a person, and how many suggestions wait for one, stand before the list of them', () => officer(works, async (opened) => {
    const text = opened.text();
    assert.match(text, /Every day at/);
    assert.match(text, /1 ?it does alone/);
    assert.match(text, /1 ?it may not do here/);
    assert.match(text, /1 ?always takes? a person/);
    assert.match(text, /2 ?wait for a decision/);
}, { more }));

test('what the names of several suggestions begin with is said once over them, and each press still says all of it', () => officer(works, async (opened) => {
    assert.equal(opened.text().match(/Not known whether this is owed/g).length, 1);
    assert.match(opened.text(), /Keep the books/);
    assert.ok(opened.all('button').some((button) => button.props['aria-label'] === 'Take it up, To do: Not known whether this is owed: Yearly return'));
}, { more }));

test('the only run there was is told once, and a second one brings the list', async () => {
    await officer(works, async (opened) => { assert.doesNotMatch(opened.text(), /\nRuns\n/); }, { more });
    await officer(works, async (opened) => { assert.match(opened.text(), /Runs/); }, { more: { ...more, '/legal/entities/1/officer/runs': page(2, [run, { ...run, id: 2 }]) } });
});

test('who works as the officer is asked and answered though the officer itself does not answer', async () => {
    for (const answer of [() => new Response('{}', { status: 500 }), standing()]) {
        const opened = await openPage('/legal/officer?entity=1', { answers: { '/legal/entities': legalEntities(), '/legal/entities/1/officer': answer, '/workforce/mine/who-works-on': { data: [] } } });
        try {
            assert.equal(opened.asked.filter(({ path }) => path === '/workforce/mine/who-works-on').length, 1);
            assert.equal(/Try again/.test(opened.text()), typeof answer === 'function');
        } finally { opened.close(); }
    }
});
