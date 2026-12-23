/*
 * What the pages about duties and dates say in words.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../testing/openPage.mjs'; // what a module looks for in a browser as it loads

const { daysBetween, howFar, lastsFor, periodName, pieceName, placeAndPeriod, reasonOf, said } = await import('./legalDuty.js');
const { setLocale, useI18n } = await import('../i18n/index.js');

/** `t` and `tn` in one language, as a page has them. */
function words(locale) {
    setLocale(locale, true);
    const { t, tn } = useI18n();

    return { t, tn, locale };
}

test('a period is named as a reader names it, and one nobody foresaw is left as it is', () => {
    const en = words('en');
    const named = (key) => periodName(key, en);

    assert.equal(named('2026-Q3'), 'Q3 2026');
    assert.equal(named('2026-07'), 'July 2026');
    assert.equal(named('2026-H2'), 'second half of 2026');
    assert.equal(named('2026'), '2026');
    assert.equal(named('FY2026'), 'financial year 2026');
    assert.equal(named('FY2026-Q3'), 'Q3 of the financial year 2026');
    assert.equal(named('FY2026-H1'), 'first half of the financial year 2026');
    assert.match(named('2026-02-to-2026-04'), /^Feb\s–\sApr 2026$/u);
    assert.match(named('2026-02-15-to-2026-05-14'), /^Feb 15\s–\sMay 14, 2026$/u);
    assert.equal(named('2026-12-31'), 'Dec 31, 2026');
    assert.equal(named('once'), 'one time only');
    assert.equal(named('2026-W12'), '2026-W12');
    assert.equal(placeAndPeriod('Kuwait', '2026-Q3', en), 'Kuwait, Q3 2026');
    assert.equal(placeAndPeriod(null, '2026-Q3', en), 'Q3 2026');
});

test('a day is as far off as the calendar says, whatever the clocks did in between', () => {
    assert.equal(daysBetween('2026-03-28', '2026-03-30'), 2);
    assert.equal(daysBetween('2026-12-22', '2026-10-30'), -53);

    const en = words('en');
    assert.deepEqual([-1, 0, 1, 9].map((days) => howFar(days, en)), ['1 day ago', 'Today', 'In 1 day', 'In 9 days']);
    const ar = words('ar');
    assert.deepEqual([-2, 1, 5, 11].map((days) => howFar(days, ar)), ['منذ يومين', 'بعد يوم واحد', 'بعد 5 أيام', 'بعد 11 يوماً']);
});

test('evidence that ran out is not said to be running out', () => {
    const en = words('en');

    assert.equal(lastsFor({ days_left: 0 }, en), 'Runs out today');
    assert.equal(lastsFor({ days_left: 19 }, en), 'Runs out in 19 days');
    assert.equal(lastsFor({ days_left: -4 }, en), null);
    assert.equal(lastsFor({ days_left: null }, en), null);
});

test('a missing piece is called what its rule calls it, before what the entity page does', () => {
    const en = words('en');

    assert.equal(pieceName({ stops: 'applicability', input: 'staff', fact_key: 'employee_count', called: { en: 'Staff', ar: null } }, en), 'Staff');
    assert.equal(pieceName({ stops: 'applicability', input: 'staff', fact_key: 'employee_count', called: null }, en), 'Employees');
    assert.equal(pieceName({ stops: 'date', input: null, fact_key: null, called: null }, en), 'The due date');
    assert.equal(pieceName({ stops: 'applicability', input: 'something_new', fact_key: 'something_new', called: null }, en), 'something_new');
});

test('a reason is given where the status leaves one open', () => {
    const because = { code: 'x', en: 'Nobody could tell.', ar: 'تعذّر الجزم.' };

    assert.equal(reasonOf({ status: 'unknown', because }, 'ar'), 'تعذّر الجزم.');
    assert.equal(reasonOf({ status: 'compliant', because }, 'en'), null);
    assert.equal(said({ en: 'Only English', ar: null }, 'ar'), 'Only English');
    assert.equal(said(null, 'ar'), null);
});
