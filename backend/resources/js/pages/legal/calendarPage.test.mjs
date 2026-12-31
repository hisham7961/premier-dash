/*
 * The compliance calendar: opened, read, narrowed and told about a holiday.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities } from '../../testing/legal.mjs';
import { calendar, dated, holidayYear, movedOn, notCertain, stays } from '../../testing/legalCalendar.mjs';
import { place, worded } from '../../testing/legalDuty.mjs';

async function read(answer, options = {}, look = () => {}, others = {}, path = '/legal/calendar') {
    const page = await openPage(path, {
        permissions: ['legal.view'], ...options,
        answers: { '/legal/entities': legalEntities(), '/legal/calendar': answer, ...others },
    });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const FALLS_ON = (code, en, ar) => ({ ...worded(code, en, ar), holiday: null });
const passed = (over = {}) => dated({ id: 11, on: '2026-12-13', days_left: -9, is_missed: true, title: { en: 'Warehouse permit (example)', ar: 'تصريح المستودع (مثال)' }, ...over });

test('what passed with nothing done stands above what is still to come', async () => {
    const text = await read(calendar({ missed: [passed()], entries: [dated()] }));

    assert.match(text, /The next date\nDec 31\nIn 9 days\nData register entry \(example\)\n[^\n]*\nOne date from Dec 22, 2026 to Mar 22, 2027\n/);
    // Between them stand the months with their days.
    assert.match(text, /\nPassed and not settled\n1\n/);
    assert.ok(text.indexOf('The next date') < text.indexOf('Passed and not settled') && text.indexOf('Passed and not settled') < text.indexOf('What has passed'), 'the next date, then what passed, then the days');
    assert.match(text, /What has passed\nIt stays here until somebody settles it\.\nDecember 2026\n1 date\n13\s*Sunday\s*9 days ago\nWarehouse permit \(example\)\nDue, Duty, Kuwait, Checked/);
    assert.ok(text.indexOf('Warehouse permit') < text.lastIndexOf('Data register entry'), 'in the list, what passed is first');
});

test('a day is named once, with everything that falls on it and the holiday it is', async () => {
    const text = await read(calendar({
        entries: [dated({ id: 1, key: 'duty:1:falls_due' }), dated({ id: 2, key: 'duty:2:falls_due', title: { en: 'Audited accounts (example)', ar: 'الحسابات (مثال)' }, day: undefined })]
            .map((entry) => ({ ...entry, day: FALLS_ON('holiday', 'Official holiday', 'عطلة رسمية') })),
        holidays: [{ on: '2026-12-31', name: 'Example holiday', name_ar: 'عطلة تجريبية', jurisdiction: place() }],
    }));

    assert.match(text, /December 2026\n\d+ dates\n31\s*Thursday\s*In 9 days\nExample holiday, an official holiday in Kuwait\nData register entry \(example\)\n[^]*Falls on an official holiday[^]*Audited accounts \(example\)/);
    assert.equal(text.match(/Thursday/g).length, 1);
});

test('a date nobody is certain of says so, and why is said once for all that share it', async () => {
    const text = await read(calendar({ entries: [notCertain({ id: 1, key: 'a' }), notCertain({ id: 2, key: 'b' }), dated({ id: 3, key: 'c' })] }));

    assert.match(text, /3 dates from [^\n]*\n2 of them are not certain/);
    assert.equal(text.match(/\nNot certain/g).length, 2);
    assert.equal(text.match(/Worked out from a rule whose text nobody has checked\./g).length, 1);
    assert.match(text, /Why 2 dates are not certain: Worked out from a rule/);
});

test('a date left on a day off asks for a look, and one its rule moved says from which day', async () => {
    const text = await read(calendar({ entries: [
        dated({ id: 1, key: 'a', day: 'holiday', day_off: stays }),
        dated({ id: 2, key: 'b', day: 'weekend' }),
        dated({ id: 3, key: 'c', on: '2027-01-03', moved_from: '2027-01-01', day_off: movedOn }),
        notCertain({ id: 4, key: 'd', on: '2027-01-10', day_off: { ...worded('may_move', 'Nobody has recorded the days off there.'), needs_a_look: false } }),
    ] }));

    // One date can be uncertain for two reasons, and neither hides the other.
    assert.match(text, /Why one date is not certain: Worked out from a rule whose text nobody has checked\.\s*Why one date is not certain: Nobody has recorded the days off there\./);

    // A licence can run out on a weekend, and nothing has to be settled about it.
    assert.match(text, /Falls on an official holiday\s*Needs a look/);
    assert.equal(text.match(/Needs a look/g).length, 1);
    assert.match(text, /Moved from Jan 1, 2027, a day off there/);
    assert.match(text, /One date falls on a day off, and its rule does not say whether it moves\. It was left where it is\./);
});

test('what should have a date and has none is listed with the reason, and not as a date', async () => {
    const letter = dated({
        kind: 'letter', id: 1, on: null, days_left: null, day: 'working', moment: worded('answer_by', 'Answer by'),
        standing: worded('not_worked_out', 'No date'), because: worded('nobody_read_the_letter_for_a_date', 'Nobody has read this letter for a date to answer by.'),
        title: { en: 'Request for the sales ledger', ar: 'طلب دفتر المبيعات' }, link: '/legal/correspondence/1?entity=1',
    });
    const text = await read(calendar({ undated: [letter] }));

    assert.match(text, /No date yet\n[^\n]*\nRequest for the sales ledger\nAnswer by, Letter, Kuwait\nNobody has read this letter for a date to answer by\./);
    assert.match(text, /No date yet\n1\nEach of these should have a date/);
    assert.match(text, /No dates in these days/);
});

test('a title that can name somebody is withheld and says so', async () => {
    const text = await read(calendar({ entries: [dated({ kind: 'case', title: null, is_title_withheld: true })] }));

    assert.match(text, /Title withheld, because it can name somebody\nDue, Case, Kuwait/);
});

test('the entity is named once over what is its own while every entity is on the page, and not for one of them', async () => {
    const two = { '/legal/entities': legalEntities({ name: 'First Trading' }, { name: 'Second Trading' }) };

    // Over the dates and not in each of their lines: one entity over all of the months, several each over its own days.
    const every = await read(calendar({ entries: [dated()] }), {}, undefined, two);
    assert.match(every, /\nFirst Trading\n[\s\S]*Duty, Kuwait/);
    assert.doesNotMatch(every, /Duty, First Trading/);

    const both = await read(calendar({ entries: [dated(), dated({ id: 'duty-2', entity: { id: 2, name: 'Second Trading', name_ar: 'Second Trading' } })] }), {}, undefined, two);
    assert.match(both, /\nFirst Trading\n[\s\S]*\nSecond Trading\n/);

    const one = await read(calendar({ entries: [dated()] }), {}, undefined, two, '/legal/calendar?entity=1');
    assert.match(one, /Duty, Kuwait/);
    // It still stands among those to choose from, and nowhere else.
    const times = (text) => text.split('\nFirst Trading\n').length - 1;
    assert.equal(times(one), times(every) - 1);
});

test('the entity, the record and the days narrow it, and all of them are in the address', async () => {
    await read(calendar({ entries: [dated()] }), {}, async (page) => {
        await page.fill('Legal entity', '2');
        await page.fill('Record', 'case');
        await page.fill('Days', 'own');

        assert.deepEqual({ ...page.where().query }, { entity: '2', kind: 'case', span: 'own', from: '2026-12-22', to: '2027-03-22' });
        assert.deepEqual(
            Object.fromEntries([...page.asked.at(-1).query].filter(([name]) => name !== 'companies[]')),
            { from: '2026-12-22', to: '2027-03-22', entity: '2', 'kinds[]': 'case' },
        );

        await page.click('Clear filters');
        assert.deepEqual({ ...page.where().query }, {});
    }, { '/legal/entities': legalEntities({ name: 'First Trading' }, { name: 'Second Trading' }) });
});

test('days the server cannot answer for are refused in its own words, and the filters stay', async () => {
    const tooLong = () => new Response(JSON.stringify({ message: 'Choose a last day on or after the first, no more than a year later.', errors: { to: ['Choose a last day on or after the first, no more than a year later.'] } }), { status: 422 });
    let asked = 0;
    const text = await read(() => ((asked += 1) === 1 ? calendar({ entries: [dated()] }) : tooLong()), {}, (page) => page.fill('Days', 'own'));

    assert.match(text, /To\nChoose a last day on or after the first, no more than a year later\./);
    assert.doesNotMatch(text, /Data register entry/);
});

test('a link that asks for days nobody can answer for opens on the filters, with what is wrong', async () => {
    const refused = () => new Response(JSON.stringify({ message: 'Too long.', errors: { to: ['Choose a last day on or after the first.'] } }), { status: 422 });
    const text = await read(refused, {}, undefined, {}, '/legal/calendar?span=own&from=2026-12-01&to=2026-11-01');

    assert.match(text, /To\nChoose a last day on or after the first\.\n/);
    assert.match(text, /Clear filters/);
});

test('a year nobody recorded is not shown as a year without holidays', async () => {
    const text = await read(calendar());

    assert.match(text, /Kuwait\nWeekend: Friday, Saturday\.\n2026: every official holiday is recorded\.\n2027: nobody has recorded the official holidays\./);
    assert.doesNotMatch(text, /Change|Record the/);
});

test('whoever keeps the places records a year\'s holidays, beginning from the list on record', async () => {
    await read(calendar(), { permissions: ['legal.view', 'legal.manage_jurisdictions'] }, async (page) => {
        await page.click('Change: Official holidays in Kuwait, 2026');
        assert.match(page.text(), /This list replaces the one on record for the year\./);
        await page.fill('Where you read it', 'Example notice 12');
        await page.click('Save');

        const put = page.asked.find(({ method }) => method === 'PUT');
        assert.equal(put.path, '/legal/jurisdictions/1/holidays/2026');
        assert.deepEqual(put.body, { days: [{ on: '2026-12-31', name: 'Example holiday', name_ar: 'عطلة تجريبية', source_reference: 'Example gazette 7' }], is_complete: true, source_reference: 'Example notice 12' });
    }, { '/legal/jurisdictions/1/holidays': holidayYear({ days: [{ on: '2026-12-31', name: 'Example holiday', name_ar: 'عطلة تجريبية', source_reference: 'Example gazette 7' }] }), 'PUT /legal/jurisdictions/1/holidays/2026': holidayYear() });
});

test('a refusal to read the calendar is explained, and is not an empty one', async () => {
    const text = await read(() => new Response(JSON.stringify({ message: 'Forbidden.' }), { status: 403 }));

    assert.doesNotMatch(text, /No dates in these days/);
    assert.match(text, /permission|access/i);
});

test('in Arabic the calendar is Arabic, with Western digits that stay where they belong', async () => {
    const drifting = [];
    const text = await read(calendar({ missed: [passed()], entries: [notCertain()] }), { locale: 'ar' }, (page) => drifting.push(...page.driftingFigures()));

    assert.deepEqual(drifting, []);
    assert.match(text, /موعد واحد من 22 ديسمبر 2026 إلى 22 مارس 2027\n[^]*مواعيد فاتت ولم تُسوَّ\n1\n/);
    assert.match(text, /31\s*الخميس\s*بعد 9 أيام\nقيد سجل البيانات \(مثال\)\nموعد الاستحقاق، التزام، الكويت\nغير مؤكد/);
    assert.doesNotMatch(text, /[٠-٩]/);
});
