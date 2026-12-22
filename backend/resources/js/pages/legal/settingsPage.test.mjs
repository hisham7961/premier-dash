/*
 * How the center is run: chosen on one page, saved together, and by whoever may.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import { centre, decision, rhythm } from '../../testing/legalMonitoring.mjs';

const MANAGER = ['legal.view', 'legal.manage_settings'];

async function read(answer, { answers = {}, look = () => {}, ...options } = {}) {
    const page = await openPage('/legal/settings', {
        permissions: MANAGER, ...options,
        answers: { '/legal/entities': legalEntities(), '/legal/settings': answer, '/legal/modules': { data: [] }, ...answers },
    });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const switchOf = (page, label) => page.all('label').find((piece) => piece.text() === label)?.all('input')[0];
async function flip(page, label) {
    const box = switchOf(page, label);
    box.checked = !box.props.checked;
    await page.fire(box, 'change');
}
const saved = (page) => page.asked.filter(({ method }) => method === 'PATCH');

test('each decision says how many may take it, and one nobody else could take cannot ask for a second', async () => {
    const answer = centre({ decisions: [
        decision('legal.obligation.close'),
        decision('legal.payment.authorise', { who_may_decide: 1 }),
        decision('legal.source_change.accept', { who_may_decide: 1, needs_two: true }),
        decision('legal.rule.merge', { needs_two: true, always_needs_two: true }),
    ] });
    const text = await read(answer, {
        look: (page) => {
            assert.equal(Boolean(switchOf(page, 'Close an obligation').props.disabled), false);
            assert.equal(switchOf(page, 'Authorise a payment').props.disabled, true);
            // One that is on can be turned off again, whoever has left since.
            assert.equal(Boolean(switchOf(page, 'Accept a difference in an official text').props.disabled), false);
            assert.equal(switchOf(page, 'Treat two rules as one question'), undefined);
        },
    });

    assert.match(text, /Close an obligation\n3 people\nAuthorise a payment\nOnly one person may take it, so a second cannot be asked for\./);
    assert.match(text, /These always take two people\nTreat two rules as one question/);
});

test('what is changed is counted and saved together, and only what changed is sent', async () => {
    const text = await read(centre(), {
        answers: { 'PATCH /legal/settings': centre() },
        look: async (page) => {
            await flip(page, 'Close an obligation');
            await page.fill('Sales', 'weekly');
            assert.match(page.text(), /Sales\s*Usually Every day/);
            assert.match(page.text(), /2 changes are not saved/);
            assert.equal(saved(page).length, 0);

            await page.click('Save');
            assert.deepEqual(saved(page).map(({ body }) => body), [{
                // The whole list, so that the one already on it stays on it.
                two_people_for: ['legal.source_change.accept', 'legal.obligation.close'],
                cadences: { sales: 'weekly' },
            }]);
        },
    });

    // What the page shows afterwards is what the server says is in force.
    assert.doesNotMatch(text, /not saved/);
});

test('undoing puts back what is in force, and a change undone by hand is no change', async () => {
    await read(centre(), {
        look: async (page) => {
            await flip(page, 'Accept a difference in an official text');
            await page.fill('Missing invoices', 'weekly');
            assert.match(page.text(), /2 changes are not saved/);
            await page.fill('Missing invoices', 'monthly');
            assert.match(page.text(), /1 change is not saved/);
            await page.click('Undo');
            assert.doesNotMatch(page.text(), /not saved/);
            assert.equal(switchOf(page, 'Accept a difference in an official text').props.checked, true);
        },
    });
});

test('a refusal stands beside the button, and what was chosen stays', async () => {
    const why = { code: 'nobody_else_could_decide_it', en: 'Nobody else may decide it, so a second person cannot be asked for.', ar: 'لا أحد غيره يحق له ذلك.' };
    await read(centre(), {
        answers: { 'PATCH /legal/settings': () => new Response(JSON.stringify({ message: why.en, problems: [why.code], refusals: [why] }), { status: 422 }) },
        look: async (page) => {
            await flip(page, 'Close an obligation');
            await page.click('Save');
            assert.match(page.text(), /Nobody else may decide it, so a second person cannot be asked for\.\n1 change is not saved/);
        },
    });
});

test('paid research says who pays for it, or what it needs before anybody can turn it on', async () => {
    const box = (page) => switchOf(page, 'Paid research may be used');

    const off = await read(centre({ research: { could_be_turned_on: false } }), { look: (page) => assert.equal(box(page).props.disabled, true) });
    assert.match(off, /It needs the assistant to be turned on and a spending limit that covers you\./);

    // Whoever could not turn it on may still turn it off.
    const on = await read(centre({ research: { on: true, could_be_turned_on: false, answered_for_by: { id: 9, name: 'Example manager' } } }), {
        look: (page) => assert.equal(Boolean(box(page).props.disabled), false),
    });
    assert.match(on, /Example manager turned it on and pays for it\./);
    assert.doesNotMatch(on, /It needs the assistant/);
});

test('the page is offered to whoever may change it, and refused to everybody else', async () => {
    const manager = await read(centre());
    assert.match(manager, /How often each subject is looked at/);

    const page = await openPage('/legal/settings', { permissions: ['legal.view'], answers: { '/legal/entities': legalEntities() } });
    try {
        assert.equal(page.where().name, 'forbidden');
    } finally {
        page.close();
    }
});

test('the companies the center is read for are chosen on its settings page like on any other', async () => {
    const text = await read(centre(), { companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }], selected: [2] });

    assert.match(text, /Companies shown: ?Second Trading/);
});

test('every part says whether it is on and for whom, and what the center waits for from outside is named', async () => {
    const rule = {
        key: 'approved_rules', name: { en: 'An approved rule', ar: 'قاعدة معتمدة' }, kind: { code: 'law', en: 'The law of the place', ar: 'قانون المكان' },
        who: { en: 'A person qualified in the law.', ar: 'شخص مؤهل في القانون.' }, until_then: { en: 'No duty is stated.', ar: 'لا يُذكر واجب.' },
        nothing_without_it: true, standing: { code: 'missing', en: 'Not here yet', ar: 'غير موجود بعد' },
    };
    const part = (over) => ({ may_be_turned_off: true, on: true, decided: { everywhere: null, places: [], entities: [] }, works_by_itself: false, needs: [], ...over });
    const text = await read(centre(), { answers: { '/legal/modules': { data: [
        part({ key: 'risks', name: 'Risks', name_ar: 'المخاطر', on: false, decided: { everywhere: false, places: [], entities: [{ id: 1, name: 'Example Trading', name_ar: 'مثال التجارية', on: true }] }, needs: [rule] }),
        part({ key: 'overview', name: 'Control tower', name_ar: 'برج التحكم', may_be_turned_off: false }),
    ] } } });

    assert.match(text, /Parts of the center/);
    assert.match(text, /Risks[\s\S]*On for Example Trading[\s\S]*Off/);
    assert.match(text, /Always on, because other parts stand on them\nControl tower/);
    assert.match(text, /An approved rule[\s\S]*Waiting for it: Risks\./);
});

test('in Arabic the settings are Arabic, with Western digits', async () => {
    const text = await read(centre({ rhythms: [rhythm('sales', 'weekly', 'daily')], research: { on: true, answered_for_by: { id: 9, name: 'Example manager' } } }), {
        locale: 'ar',
        look: async (page) => {
            await flip(page, 'إغلاق التزام');
            assert.match(page.text(), /تغيير واحد لم يُحفظ/);
            assert.deepEqual(page.driftingFigures(), []);
        },
    });

    assert.match(text, /إغلاق التزام\n3 أشخاص/);
    assert.match(text, /المبيعات\s*المعتاد كل يوم/);
    assert.doesNotMatch(text, /[٠-٩]/);
});
