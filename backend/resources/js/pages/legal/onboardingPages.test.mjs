/*
 * Adding a company, opened and filled in: how it comes in, what is refused and where that is said,
 * and going on where somebody stopped.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { lack, recordOf, refusal } from '../../testing/company.mjs';
import { inOrder, press, visit, written } from '../../testing/visit.mjs';

const said = (key, name, name_ar = `${name} بالعربية`) => ({ key, name, name_ar });
const WAYS = [
    ['in_odoo', 'It runs on Odoo here', 'Choose the company in Odoo.'], ['without_odoo', 'It is not on Odoo', 'No Odoo company is made for it.'], ['planned', 'It does not exist yet', 'It is being formed.'],
].map(([key, name, text]) => ({ ...said(key, name), text, text_ar: `${text} بالعربية` }));
const PARTS = [['identity', 'Who the company is'], ['ownership', 'Who owns it'], ['people', 'Who runs and advises it'], ['tax', 'Tax']];

/** Where the entering of company 1 stands, by what was said of each part. */
function steps(states, over = {}) {
    const all = PARTS.map(([key, name]) => ({
        ...said(key, name), state: states[key]?.state ?? 'open', note: null, note_masked: false, at: '2026-12-20T08:00:00Z', record: {}, lacks: [], ...states[key],
    }));
    const next = all.find(({ state }) => state === 'open');

    return {
        data: {
            entity: { id: 1, name: 'First Trading Company W.L.L.', name_ar: 'شركة التجارة الأولى' }, way_in: said('without_odoo', 'It is not on Odoo'),
            gone_through: all.filter(({ state }) => state !== 'open').length, parts: all.length, next: next ? said(next.key, next.name) : null,
            started_by: 'Test clerk', started_at: '2026-12-19T08:00:00Z', last_at: '2026-12-20T08:00:00Z', finished_at: null, steps: all, ...over,
        },
    };
}
const start = (companies = [], unfinished = []) => ({ data: { unfinished, companies }, meta: { ways: WAYS } });
/** Everything the first page asks for, and the first part of what it leads to. */
const opening = (companies, over = {}) => ({ ...recordOf({ '/onboarding': steps({}) }), '/legal/onboarding': start(companies), '/legal/entities/duplicates': alike(), ...over });
/** Who a company of the name that was typed might already be. */
const alike = (...candidates) => ({ data: { candidates, number_is_taken: false } });
const inOdoo = { id: 9, name: 'Example Odoo Company', legal_name: 'Example Odoo Company W.L.L.', country_code: 'KW', currency: 'KWD' };
/** Sending a form that stands on the page itself. */
const submit = (page) => page.fire(page.all('form')[0], 'submit');
const radios = (page) => page.all('input').filter(({ props }) => props.type === 'radio');

/* ── The way in ──────────────────────────────────────────────────────────────────────── */

test('there are three ways in, and one with no company left to choose cannot be chosen', async () => {
    const text = await visit('/legal/onboarding', opening([]), {}, (page) => {
        assert.deepEqual(radios(page).map(({ props }) => [props.value, Boolean(props.disabled)]), [['in_odoo', true], ['without_odoo', false], ['planned', false]]);
        assert.ok(page.all('label').some((label) => label.text().startsWith('Country it is registered in')));
    });
    inOrder(text, 'It runs on Odoo here', 'Every Odoo company you may see already belongs to a legal entity.', 'It is not on Odoo', 'No Odoo company is made for it.', 'It does not exist yet');
});

test('a company that is not on Odoo is entered without one, and what was typed stays when the way in changes', async () => {
    const answers = opening([inOdoo], { 'POST /legal/onboarding': steps({}) });

    await visit('/legal/onboarding', answers, {}, async (page) => {
        assert.ok(!page.all('button').some((button) => button.text() === 'Start'), 'which Odoo company it is comes first');

        await page.fill('It is not on Odoo', 'without_odoo');
        await page.fill('Name in English', 'Example Services');
        await page.fill('It does not exist yet', 'planned');
        await page.fill('Country it will be formed in', 'BH');
        await submit(page);

        assert.deepEqual(written(page), [['POST /legal/onboarding', { way_in: 'planned', name: 'Example Services', country_code: 'BH' }]], 'no Odoo company is named, and none is invented');
        assert.deepEqual([page.where().name, page.where().params.entity], ['legal.onboarding.steps', '1']);
    });
});

test('a company on Odoo is chosen first, and its name there is only offered', async () => {
    const answers = opening([inOdoo, { ...inOdoo, id: 10, name: 'Second Odoo Company', legal_name: null, country_code: null }], { 'POST /legal/onboarding': steps({}) });

    await visit('/legal/onboarding', answers, {}, async (page) => {
        await page.fill('Second Odoo Company', '10');
        await page.fill('Example Odoo Company', '9');
        await page.fill('Name in English', 'Example Trading');
        await submit(page);

        const [[, body]] = written(page);
        assert.deepEqual([body.way_in, body.company_id, body.name, body.country_code], ['in_odoo', 9, 'Example Trading', 'KW']);
    });
});

test('who a company might already be is shown once, before it gets a record of its own', async () => {
    const here = { kind: 'entity', id: 1, name: 'Example Services W.L.L.', name_ar: 'خدمات المثال ذ.م.م', company_ids: [2], because: ['similar_name'] };
    const second = { ...inOdoo, id: 10, name: 'Example Services', legal_name: 'Example Services Company', country_code: 'BH' };
    const answers = opening([inOdoo, second], {
        'POST /legal/onboarding': steps({}),
        '/legal/entities/duplicates': alike(here, { kind: 'company', id: 10, name: 'Example Services', name_ar: null, company_ids: [10], because: ['same_name'] }),
    });
    const typed = async (page) => {
        await page.fill('It is not on Odoo', 'without_odoo');
        await page.fill('Name in English', 'Example Services');
        await page.fill('Country it is registered in', 'KW');
        await submit(page);
        assert.deepEqual(written(page), [], 'nothing is made of it yet');
    };

    // Another company of nearly the same name is a company of its own, and asking twice would be nagging.
    await visit('/legal/onboarding', answers, {}, async (page) => {
        await typed(page);
        inOrder(page.text(), 'It may be here already', 'Example Services W.L.L.', 'Its name begins with the same words.', 'Example Services', 'Same name. It is in Odoo and has no record here yet.');
        assert.ok(page.all('button').some((button) => button.text() === 'It is another company, start'));
        await submit(page);
        assert.deepEqual(written(page).map(([address, { way_in: way, name }]) => [address, way, name]), [['POST /legal/onboarding', 'without_odoo', 'Example Services']]);
    });
    // The one in Odoo is entered from there, and is not asked about against itself.
    await visit('/legal/onboarding', { ...answers, '/legal/entities/duplicates': alike({ kind: 'company', id: 10, name: 'Example Services', name_ar: null, company_ids: [10], because: ['same_name'] }) }, {}, async (page) => {
        await typed(page);
        await page.click('Use Example Services');
        assert.doesNotMatch(page.text(), /It may be here already/);
        await submit(page);
        assert.deepEqual(written(page).map(([, body]) => [body.way_in, body.company_id, body.name]), [['in_odoo', 10, 'Example Services Company']]);
    });
    // The record that is here opens, though its company was not among those shown.
    await visit('/legal/onboarding', answers, {}, async (page) => {
        await typed(page);
        await page.click('Open Example Services W.L.L.');
        assert.deepEqual([page.where().name, page.where().params.entity], ['legal.entity', '1']);
        assert.deepEqual(page.asked.findLast(({ path }) => path === '/legal/entities/1/twin').query.getAll('companies[]'), ['2']);
    });
});

test('a refusal is said under the box it is about, and what was typed is still there', async () => {
    const answers = opening([], { 'POST /legal/onboarding': () => refusal(['unknown:country_code', 'Choose a country from the list.'], ['already_linked:company_id', 'That Odoo company belongs to another.']) });

    await visit('/legal/onboarding', answers, {}, async (page) => {
        await page.fill('Name in English', 'Example Services');
        await page.fill('Country it is registered in', 'KW');
        await submit(page);

        const alerts = page.all('p').filter(({ props }) => props.role === 'alert').map((piece) => piece.text());
        assert.ok(alerts.includes('Choose a country from the list.'), alerts.join());
        assert.match(page.text(), /That Odoo company belongs to another\./, 'a reason that is about no box on the form is said at its foot');
        assert.equal(page.all('input').find(({ props }) => props.type === 'text' || props.type === undefined).value, 'Example Services');
        assert.equal(page.where().name, 'legal.onboarding');
    });
});

test('a company somebody began and left is offered first, with what comes next', async () => {
    const left = steps({ identity: { state: 'done' }, ownership: { state: 'later' } }).data;
    const answers = { ...opening([]), '/legal/onboarding': start([], [left, { ...left, entity: { id: 2, name: 'Second', name_ar: null }, gone_through: 4, next: null }]) };
    const text = await visit('/legal/onboarding', answers);

    inOrder(text, 'Started and not finished', 'First Trading Company W.L.L.', '2 of 4 parts gone through. Next: Who runs and advises it.', 'Started by Test clerk, last touched on Dec 20, 2026.', 'Second', 'Only finishing is left.', 'Where does it stand today?');
});

test('nobody adds a company without the right to', async () => {
    for (const path of ['/legal/onboarding', '/legal/onboarding/1']) {
        await visit(path, opening([]), { permissions: ['legal.view'] }, (page) => {
            assert.notEqual(page.where().path.split('/')[2], 'onboarding');
            assert.ok(!page.asked.some(({ path: asked }) => asked.includes('onboarding') && !asked.startsWith('/auth/pages/')), 'nothing is asked for on its behalf but why it is closed');
        });
    }
});

/* ── Part by part ────────────────────────────────────────────────────────────────────── */

test('it is taken up at the first part nobody went through', async () => {
    const answers = recordOf({ '/onboarding': steps({ identity: { state: 'done' }, ownership: { state: 'later', note: 'The register is with the notary' } }) });
    const text = await visit('/legal/onboarding/1', answers, {}, (page) => {
        assert.equal(page.where().params.step, 'people');
        assert.deepEqual(page.all('a').filter(({ props }) => props['aria-current'] === 'step').map((link) => link.text()), ['Who runs and advises itNot gone through']);
    });
    inOrder(text, 'Who the company is', 'Gone through', 'Who owns it', 'Put off', 'Part 3 of 4', 'Directors', 'Advisers and responsible officers', 'Done with this part');
    assert.doesNotMatch(text, /Shareholders/, 'a part holds what belongs to it');

    const later = await visit('/legal/onboarding/1/ownership', answers);
    assert.match(later, /Put off on Dec 20, 2026: The register is with the notary/);

    // Where the parts do not fit beside the page they are a menu, which says where each one stands.
    await visit('/legal/onboarding/1', answers, {}, async (page) => {
        const menu = page.all('select').find(({ props }) => props.id === 'onboarding-part');
        assert.deepEqual(menu.all('option').map((option) => option.text()).slice(0, 3), ['1. Who the company is (Gone through)', '2. Who owns it (Put off)', '3. Who runs and advises it (Not gone through)']);
        Object.assign(menu, { value: 'ownership', _value: 'ownership' });
        await page.fire(menu, 'change');
        await page.settle();
        assert.equal(page.where().params.step, 'ownership');
    });
});

test('going through a part does not say that it is whole: what it lacks is said again', async () => {
    const lacking = steps({ identity: { state: 'done' }, ownership: { lacks: [lack('Shareholders', 'nothing_recorded', 'Nobody has recorded this.')] } });
    const after = steps({ identity: { state: 'done' }, ownership: { state: 'done', lacks: [lack('Shareholders', 'nothing_recorded', 'Nobody has recorded this.')] } });
    let answer = lacking;
    const answers = recordOf({ '/onboarding': () => answer, 'PATCH /legal/entities/1/onboarding': () => { answer = after; return after; } });

    await visit('/legal/onboarding/1', answers, {}, async (page) => {
        inOrder(page.text(), 'What this part still lacks', 'Shareholders', 'Nobody has recorded this.');
        await page.click('Done with this part');
        assert.match(page.text(), /It still lacks what is listed above\./);
        await press(page, 'Done with this part');
        assert.deepEqual(written(page), [['PATCH /legal/entities/1/onboarding', { step: 'ownership', state: 'done', note: null }]]);
        assert.equal(page.where().params.step, 'people', 'the next open part opens');
    });
});

test('a part is put off with a reason, and finishing is offered once every part was gone through', async () => {
    const answers = recordOf({ '/onboarding': steps({ identity: { state: 'done' } }), 'PATCH /legal/entities/1/onboarding': steps({ identity: { state: 'done' }, ownership: { state: 'later' } }) });
    await visit('/legal/onboarding/1', answers, {}, async (page) => {
        assert.ok(!page.all('button').some((button) => button.text() === 'Finish'));
        await page.click('Put off');
        await press(page, 'Put off');
        assert.deepEqual(written(page), [], 'a reason is asked for');
        await page.fill('What it waits for', 'The notary');
        await press(page, 'Put off');
        assert.deepEqual(written(page), [['PATCH /legal/entities/1/onboarding', { step: 'ownership', state: 'later', note: 'The notary' }]]);
    });

    const gone = Object.fromEntries(PARTS.map(([key]) => [key, { state: 'done' }]));
    const finishing = recordOf({ '/onboarding': steps(gone), 'POST /legal/entities/1/onboarding/finish': steps(gone, { finished_at: '2026-12-22T09:00:00Z' }) });
    await visit('/legal/onboarding/1', finishing, {}, async (page) => {
        assert.equal(page.where().params.step, 'tax', 'with nothing open it stands at the last part');
        await page.click('Finish');
        await press(page, 'Finish');
        assert.deepEqual(written(page).map(([where]) => where), ['POST /legal/entities/1/onboarding/finish']);
        assert.equal(page.where().name, 'legal.entity');
    });
});

test('a company nobody is entering says so, and offers its own page instead of a broken one', async () => {
    const answers = recordOf({ '/onboarding': () => new Response(JSON.stringify({ message: 'Not found.' }), { status: 404 }) });
    const text = await visit('/legal/onboarding/1', answers);
    assert.match(text, /^Add a company\n/);
    inOrder(text, '\nAdd a company\n', 'This is not among the companies being entered', 'or it may not belong to the companies chosen above');
    assert.doesNotMatch(text, /Try again|Something went wrong/);
});

test('it reads whole in Arabic, with no figure adrift', async () => {
    const answers = recordOf({ '/onboarding': steps({ identity: { state: 'later', note: 'عند الموثق' }, ownership: { lacks: [lack('Shareholders', 'nothing_recorded', 'Nobody has recorded this.')] } }) });
    for (const path of ['/legal/onboarding/1/identity', '/legal/onboarding/1/ownership']) {
        const text = await visit(path, answers, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), []));
        assert.doesNotMatch(text, /legal\.[a-z]+\.|Gone through|Put off/);
    }
});
