/*
 * Who opens one legal entity's records: read, given and taken back.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { recordOf } from '../../testing/company.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import { visit } from '../../testing/visit.mjs';

const person = (over = {}) => ({ id: 8, name: 'Example planner', you: false, opens_the_centre: true, ...over });
const grant = (over = {}) => ({
    id: 11, person: person(), kind: 'colleague', purpose: 'Following the ledger', given_by: 'Example owner', given_at: '2026-12-17T16:00:00Z',
    expires_at: null, stands: true, ended: null, replaces: null, ...over,
});
const WORDS = { colleague: { en: 'Somebody who works here', ar: 'شخص يعمل هنا' }, advisor: { en: 'An adviser from outside', ar: 'مستشار من الخارج' } };
const access = ({ may = ['colleague', 'advisor'], ...over } = {}) => ({
    data: {
        entity: { id: 1, name: 'Example Trading Company', name_ar: 'شركة المثال التجارية' },
        owners: [person({ id: 1, name: 'Example owner', you: true })],
        companies: [{ company: { id: 1, name: 'Example Trading' }, people: [person({ id: 5, name: 'Example clerk' }), person({ id: 6, name: 'Example reviewer' })] }],
        companies_not_named: 0,
        grants: [grant()],
        ...over,
    },
    meta: { as_of: '2026-12-22T09:00:00Z', kinds: may.map((key) => ({ key, ...WORDS[key] })), words: WORDS, latest_end_for_an_advisor: '2027-12-22' },
});

const PATH = '/legal/entities/1/access';
const GIVE = `POST ${PATH}`;
const END = `POST ${PATH}/11/revocation`;

async function using(answers, options, use) {
    const page = await openPage(PATH, { ...options, answers: { '/legal/entities': legalEntities(), [PATH]: access(), ...answers } });
    try {
        return await use(page);
    } finally {
        page.close();
    }
}

/** What was said in passing: the application draws it, and not the page. */
const said = async () => (await import('../../stores/ui.js')).useUiStore().toasts.map(({ message, tone }) => `${tone}: ${message}`);
const sent = (page) => page.asked.filter(({ method }) => method === 'POST');
const inADialog = (piece) => piece !== null && (piece.props.role === 'dialog' || inADialog(piece.parent));
/** Presses a dialog's own button as a browser would: one that is disabled hears nothing. */
async function confirm(page, name) {
    const found = page.all('button').find((one) => one.text() === name && inADialog(one));
    if (!found.props.disabled) await page.fire(found, 'click');
}
const choose = (page, name) => page.fire(Object.assign(page.all('label').find((label) => label.text().startsWith(name)).all('input')[0], { checked: true }), 'change');

test('everybody who reaches the entity is on the page, with how they reach it', async () => {
    await using({}, {}, (page) => {
        const text = page.text();
        assert.match(text, /Who can open .?Example Trading Company/);
        assert.match(text, /Example planner ?Somebody who works here ?\n?Following the ledger\nNo last day/);
        assert.match(text, /Owners\n.*Example owner.*\(you\)/);
        assert.match(text, /Example Trading\n.*Example clerk.*, .*Example reviewer/);
        assert.doesNotMatch(text, /Not recorded|no permission for the legal pages|more compan|ended/);
    });
});

test('what is not known, not enough or not told is said', async () => {
    const answer = access({
        companies_not_named: 2,
        grants: [
            grant({ purpose: null, person: person({ opens_the_centre: false }) }),
            grant({ id: 12, stands: false, ended: { at: '2026-12-01T20:59:59Z', by: null, reason: null, ran_out: true } }),
            grant({ id: 13, stands: false, ended: { at: '2026-12-17T16:00:00Z', by: 'Example owner', reason: 'The budget is agreed.', ran_out: false } }),
        ],
    });

    await using({ [PATH]: answer }, {}, (page) => {
        const text = page.text();
        // Somebody let in with no purpose and no last day is a name under what such names share, and that is said once over them.
        assert.match(text, /With no purpose on record and no last day\s*Without permission for the legal pages yet, so the grant opens nothing\s*Somebody who works here\s*Example planner/);
        assert.doesNotMatch(text, /Has no permission for the legal pages yet/);
        assert.match(text, /2 more companies let people in\. They are not among yours, so they are not named\./);
        assert.match(text, /2 that have ended/);
        assert.match(text, /Ran out on Dec 1, 2026/);
        assert.match(text, /Taken back by .?Example owner.? on Dec 17, 2026[^\n]*The budget is agreed\./);
    });
});

test('an adviser engaged from a later day has not ended, and opens nothing yet', async () => {
    const later = grant({ id: 14, kind: 'advisor', stands: false, person: person({ name: 'Example counsel' }), expires_at: '2027-02-22T20:59:59Z' });

    await using({ [PATH]: access({ grants: [later] }) }, {}, (page) => {
        const text = page.text();
        assert.match(text, /Example counsel/);
        assert.match(text, /Has not begun yet, and opens nothing until then\./);
        assert.doesNotMatch(text, /that has ended|that have ended/);
    });
});

test('nobody let in by name is a sentence and not an empty table', async () => {
    await using({ [PATH]: access({ grants: [] }) }, {}, (page) => assert.match(page.text(), /Let in by name\n.*Nobody\. Whoever opens these records does so as an owner or through a company\./s));
});

test('an adviser is let in with a purpose and a last day, and the list is read again', async () => {
    const answers = { [GIVE]: () => ({ data: grant({ id: 14 }) }) };

    await using(answers, {}, async (page) => {
        await page.click('Let somebody in');
        await confirm(page, 'Let them in');
        await page.fill('The name they sign in with', 'adviser@example.test');
        await choose(page, 'An adviser from outside');
        await page.fill('What it is for', 'Too short');
        await page.fill('Last day', '2027-03-01');
        await confirm(page, 'Let them in');
        await page.fill('What it is for', 'Reading the ledger');
        await page.fill('Last day', '');
        await confirm(page, 'Let them in');
        assert.equal(sent(page).length, 0, 'nothing goes before everything is there');
        assert.match(page.text(), /At the latest Dec 22, 2027\./);

        await page.fill('Last day', '2027-03-01');
        await confirm(page, 'Let them in');

        assert.deepEqual(sent(page).at(-1).body, { sign_in_name: 'adviser@example.test', kind: 'advisor', purpose: 'Reading the ledger', until: '2027-03-01' });
        assert.deepEqual(await said(), ['success: Example planner can open this entity now.']);
        assert.equal(page.asked.filter(({ method, path }) => method === 'GET' && path === PATH).length, 2);
    });
});

test('a colleague may be let in without a last day, and being let in is not the same as seeing something', async () => {
    const answers = { [PATH]: access({ may: ['colleague'] }), [GIVE]: () => ({ data: grant({ id: 14, person: person({ opens_the_centre: false }) }) }) };

    await using(answers, {}, async (page) => {
        await page.click('Let somebody in');
        assert.doesNotMatch(page.text(), /An adviser from outside|At the latest/);
        await page.fill('The name they sign in with', 'planner@example.test');
        await page.fill('What it is for', 'Following the ledger');
        await confirm(page, 'Let them in');

        assert.deepEqual(sent(page).at(-1).body, { sign_in_name: 'planner@example.test', kind: 'colleague', purpose: 'Following the ledger', until: null });
        assert.deepEqual(await said(), ['warning: Example planner was let in, and still needs a permission for the legal pages to see anything.']);
    });
});

test('a refusal is said in the form, in the language it is read in', async () => {
    const refusal = { error: 'unprocessable', message: 'x', details: [{ key: 'already_through_a_company', en: 'They hold a company of it already.', ar: 'لديه شركة من شركاته من قبل.' }] };

    for (const [locale, open, act, who, purpose, says] of [
        ['en', 'Let somebody in', 'Let them in', 'The name they sign in with', 'What it is for', refusal.details[0].en],
        ['ar', 'السماح لشخص', 'السماح له', 'الاسم الذي يسجّل الدخول به', 'الغرض', refusal.details[0].ar],
    ]) {
        await using({ [PATH]: access({ may: ['colleague'] }), [GIVE]: () => new Response(JSON.stringify(refusal), { status: 422 }) }, { locale }, async (page) => {
            await page.click(open);
            await page.fill(who, 'planner@example.test');
            await page.fill(purpose, 'متابعة الدفتر حتى اكتماله');
            await confirm(page, act);
            assert.ok(page.text().includes(says));
            assert.equal(page.all('button').filter((one) => one.text() === act && inADialog(one)).length, 1, 'the form stays open');
        });
    }
});

test('access is taken back with a reason, which the person who takes it back has to give', async () => {
    await using({ [END]: () => ({ data: grant({ stands: false }) }) }, {}, async (page) => {
        await page.click('Take it back');
        assert.match(page.text(), /Example planner.? loses these records at once/);
        await confirm(page, 'Take it back');
        assert.equal(sent(page).length, 0);

        await page.fill('Reason', 'The work is done.');
        await confirm(page, 'Take it back');
        assert.deepEqual(sent(page).map(({ path, body }) => [path, body]), [[`${PATH}/11/revocation`, { reason: 'The work is done.' }]]);
        assert.deepEqual(await said(), ['success: Taken back.']);
        assert.equal(page.asked.filter(({ method, path }) => method === 'GET' && path === PATH).length, 2);
    });
});

test('nobody is said to lose what they reach another way', async () => {
    const holds = access({ grants: [grant({ person: person({ id: 5, name: 'Example clerk' }) })] });
    await using({ [PATH]: holds }, {}, async (page) => {
        await page.click('Take it back');
        assert.match(page.text(), /Example clerk.? goes on reaching these records through .?Example Trading.?\. This ends only what was given by name\./);
        assert.doesNotMatch(page.text(), /at once/);
    });
    await using({ [PATH]: access({ companies_not_named: 1 }) }, {}, async (page) => {
        await page.click('Take it back');
        assert.match(page.text(), /at once, unless one of the companies that are not named here lets them in as well\./);
    });
});

test('a reader who may not change it is refused by the server and shown no way in', async () => {
    const refused = { [PATH]: new Response('{"error":"http_error","message":"No."}', { status: 403 }) };
    await using(refused, { permissions: ['legal.view'] }, (page) => {
        assert.match(page.text(), /permission/i);
        assert.equal(page.all('button').some((one) => one.text() === 'Let somebody in'), false);
    });
    const gone = { [PATH]: new Response('{"error":"not_found","message":"That does not exist."}', { status: 404 }) };
    await using(gone, {}, (page) => assert.match(page.text(), /Not here\nThis legal entity does not exist, or you do not reach it\./));
});

test('in Arabic the names keep their own direction and the figures theirs', async () => {
    const ended = grant({ id: 13, stands: false, ended: { at: '2026-12-17T16:00:00Z', by: 'Example owner', reason: 'تمّ الأمر.', ran_out: false } });
    await using({ [PATH]: access({ companies_not_named: 3, grants: [grant({ expires_at: '2027-01-01T20:59:59Z' }), ended] }) }, { locale: 'ar' }, (page) => {
        assert.match(page.text(), /من يمكنه فتح .?شركة المثال التجارية/);
        assert.match(page.text(), /وتتيح الوصول .?3.? شركات أخرى/);
        assert.deepEqual(page.driftingFigures(), []);
    });
});

test('the way here is on the entity itself, for the people who may change it', async () => {
    for (const [permissions, shown] of [[['legal.view'], false], [['legal.view', 'legal.manage_advisors'], true], [['legal.view', 'legal.manage_entities'], true]]) {
        await visit('/legal/entities/1', recordOf(), { permissions }, (page) => {
            const link = page.all('a').find((one) => one.text() === 'Who can open it');
            assert.equal(link?.props.href, shown ? PATH : undefined);
        });
    }
});
