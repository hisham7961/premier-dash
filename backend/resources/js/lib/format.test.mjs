/*
 * The pure helpers behind every figure on screen, checked with Node's own test runner.
 *
 * There is no test framework in this project and this does not add one: `node --test` ships
 * with the runtime CI already installs. The module reads `window` when it loads, for the
 * timezone, so the stub below stands in for the browser.
 */
import test, { mock } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

globalThis.window = {};

const { sumDecimalStrings, formatNumber, quantityDecimals, progressWidth, formatChoice, formatDateRange, formatList, formatBucket, formatDay, dayOn } = await import('./format.js');

test('money is added in minor units, not in binary floats', () => {
    assert.equal(sumDecimalStrings(['0.1', '0.2'], 3), '0.300');
    assert.notEqual(0.1 + 0.2, 0.3); // the reason this function exists
    assert.equal(
        sumDecimalStrings(['48216.670', '0.000', '-1679.890', '0.000', '48375.320'], 3),
        '94912.100',
    );
});

test('a sum keeps the precision it was asked for', () => {
    assert.equal(sumDecimalStrings(['1.005', '2'], 3), '3.005');
    assert.equal(sumDecimalStrings(['1.005', '2'], 2), '3.00'); // truncated, never rounded up
    assert.equal(sumDecimalStrings(['7', '3'], 0), '10');
});

test('a negative total is written with its sign and no stray zero', () => {
    assert.equal(sumDecimalStrings(['-0.005', '0.004'], 3), '-0.001');
    assert.equal(sumDecimalStrings(['-5.000', '5.000'], 3), '0.000');
    assert.equal(sumDecimalStrings([], 3), '0.000');
});

test('a part that is not a number withholds the whole total', () => {
    // A total missing one bucket reads as a smaller debt than the real one, so there is none.
    assert.equal(sumDecimalStrings(['1.000', null], 3), null);
    assert.equal(sumDecimalStrings(['1.000', ''], 3), null);
    assert.equal(sumDecimalStrings(['1.000', '1,5'], 3), null);
    assert.equal(sumDecimalStrings(['1.000', 'NaN'], 3), null);
});

test('quantities are trimmed to the places asked for, not reformatted from a float', () => {
    assert.equal(formatNumber('3269.000000', { locale: 'en', decimals: 0 }), '3,269');
    // Trimmed, not rounded: the places beyond the ones asked for are dropped, so a figure
    // never grows on its way to the screen. Money arrives already rounded by the server.
    assert.equal(formatNumber('3269.456000', { locale: 'en', decimals: 2 }), '3,269.45');
    assert.equal(formatNumber(null, { locale: 'en' }), '—');
});

test('a quantity is written with the places that carry a digit', () => {
    assert.equal(quantityDecimals('3269.000000'), 0);
    assert.equal(quantityDecimals('2.500000'), 1); // two and a half kilograms, which read as two
    assert.equal(quantityDecimals('0.123456'), 3);
    assert.equal(quantityDecimals(null), 0);
});

test('a progress bar cannot be dragged past either end', () => {
    assert.equal(progressWidth('118.63'), 100);
    assert.equal(progressWidth('-4'), 0);
    assert.equal(progressWidth('x'), 0);
});

test('a list of companies is joined the way the reader writes lists', () => {
    assert.equal(formatList(['Alpha', 'Beta'], 'en'), 'Alpha, Beta');
    // Arabic separates with its own comma; the point is that it is not the Latin one.
    assert.notEqual(formatList(['ألفا', 'بيتا'], 'ar'), 'ألفا, بيتا');
    assert.equal(formatList(['Alpha'], 'en'), 'Alpha');
    assert.equal(formatList([], 'en'), '');
    assert.equal(formatList(null, 'en'), '');
    assert.equal(formatList(['Alpha', null, '', 'Beta'], 'en'), 'Alpha, Beta');
});

test('an Arabic list that begins with a name in Latin letters is read from the right, and an English one never is', () => {
    // A cell asks its first strong letter which way it reads, so the list says it before the name does.
    assert.equal(formatList(['Alpha', 'Beta'], 'ar').codePointAt(0), 0x200f);
    assert.notEqual(formatList(['ألفا', 'Beta'], 'ar').codePointAt(0), 0x200f);
    assert.notEqual(formatList(['Alpha'], 'ar').codePointAt(0), 0x200f);

    // Names that come set apart already say nothing of which way an English list is read.
    assert.equal(formatList(['\u2068Alpha\u2069', '\u2068Beta\u2069'], 'en'), '\u2068Alpha\u2069, \u2068Beta\u2069');
});

test('one of several, where nobody knows which, is joined with or', () => {
    assert.equal(formatChoice(['Alpha', 'Beta'], 'en'), 'Alpha or Beta');
    assert.equal(formatChoice(['ألفا', 'بيتا'], 'ar'), 'ألفا أو بيتا');
    assert.equal(formatChoice(['Alpha'], 'en'), 'Alpha');
});

test('a range of dates is one phrase, earlier date first, in either language', () => {
    // The runtime puts a thin space on either side of the dash, or an ordinary one.
    const range = (...args) => formatDateRange(...args).replace(/\s/g, ' ');

    assert.equal(range('2025-12-23', '2026-12-22', 'en'), 'Dec 23, 2025 – Dec 22, 2026');
    assert.equal(range('2025-12-23', '2026-12-22', 'ar'), '23 ديسمبر 2025 – 22 ديسمبر 2026');

    // One end that is not known leaves the other, and neither leaves a dash.
    assert.equal(formatDateRange('2026-12-22', null, 'en'), 'Dec 22, 2026');
    assert.equal(formatDateRange(null, null, 'en'), '—');
});

test('a time bucket is named at the grain it was aggregated to', () => {
    // A monthly bucket is a month. Printing "01 Dec 2026" invites the reader to think the
    // whole month's revenue landed on the first of it.
    assert.equal(formatBucket('2026-12-01 00:00:00', 'month', 'en'), 'Dec 26');
    assert.equal(formatBucket('2026-12-01 00:00:00', 'month', 'en', { long: true }), 'December 2026');
    assert.equal(formatBucket('2026-12-01 00:00:00', 'year', 'en'), '2026');
    assert.equal(formatBucket('2026-12-09 00:00:00', 'day', 'en'), 'Dec 9');
    assert.equal(formatBucket('', 'month', 'en'), '');
    // Arabic names the same month in its own script, not transliterated Latin.
    assert.match(formatBucket('2026-12-01 00:00:00', 'month', 'ar', { long: true }), /[؀-ۿ]/);
});

/*
 * These strings are the analytics engine's own buckets, and they carry no timezone: the engine
 * writes `date_trunc(..., date_order AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Kuwait')`, so
 * "14:00:00" means two in the afternoon in Kuwait. `new Date()` reads that form in the
 * *browser's* zone, and converting the result into Asia/Kuwait then added the offset twice.
 * The tests below run in whatever zone the machine is set to, which is the point: a reader in
 * London and a reader in Kuwait must be shown the hour the engine actually bucketed.
 */
test('a bucket with no zone is read as the business wall clock it is', () => {
    assert.equal(formatBucket('2026-12-18 14:00:00', 'hour', 'en'), '2 PM');
    assert.equal(formatBucket('2026-12-18 00:00:00', 'hour', 'en'), '12 AM');
    assert.equal(formatBucket('2026-12-18 23:00:00', 'hour', 'en'), '11 PM');
});

test('a bucket that did name a zone is still an instant, shown in the business zone', () => {
    // 11:00 UTC is 14:00 in Kuwait. A real timestamp from the API looks like this.
    assert.equal(formatBucket('2026-12-18T11:00:00Z', 'hour', 'en'), '2 PM');
    assert.equal(formatBucket('2026-12-18T11:00:00.000000Z', 'hour', 'en'), '2 PM');
    assert.equal(formatBucket('2026-12-18T14:00:00+03:00', 'hour', 'en'), '2 PM');
});

test('a day never slips across midnight on the way to the axis', () => {
    // The old parse turned a midnight bucket into 03:00 of the same day, which was harmless,
    // and a 23:00 bucket into 02:00 of the NEXT one, which was not.
    assert.equal(formatBucket('2026-12-31 23:00:00', 'day', 'en'), 'Dec 31');
    assert.equal(formatBucket('2026-12-31 00:00:00', 'day', 'en'), 'Dec 31');
});

test('two Decembers a year apart are told apart', () => {
    assert.notEqual(
        formatBucket('2025-12-01 00:00:00', 'month', 'en'),
        formatBucket('2026-12-01 00:00:00', 'month', 'en'),
    );
    assert.equal(formatBucket('2025-12-01 00:00:00', 'month', 'en'), 'Dec 25');
});

/*
 * A calendar date is not an instant, read in a business zone behind UTC.
 *
 * `invoice_date`, `due_date` and a payment's `date` all arrive as `->toDateString()`.
 * `new Date('2026-06-12')` is midnight UTC, so formatting it in a zone behind UTC printed the
 * day before — on the products tab's "Last taken", on every document register and in every
 * export built from them, while the handset showed the right day. Asia/Kuwait, the shipped
 * default, is ahead of UTC and hid it, so the zone has to be moved to see it at all.
 *
 * The module reads the zone once as it loads, so this takes a second instance of it under its
 * own URL rather than reassigning a global the tests above depend on.
 */
const westward = await (async () => {
    const before = globalThis.window;
    globalThis.window = { __PREMIER__: { timezone: 'America/New_York' } };
    const module = await import('./format.js?zone=westward');
    globalThis.window = before;

    return module;
})();

test('a date-only value keeps its calendar day whatever zone the reader is in', () => {
    assert.equal(westward.formatDate('2026-06-12', 'en'), 'Jun 12, 2026');
});

test('a day beside others leaves its year out where nobody misses it, on both sides of the turn of the year', () => {
    const on = (now, day, locale = 'en') => {
        mock.timers.enable({ apis: ['Date'], now: new Date(now) });
        try { return formatDay(day, locale); } finally { mock.timers.reset(); }
    };
    // Kuwait is in the new year three hours before Greenwich is.
    assert.equal(on('2026-12-31T21:30:00Z', '2026-12-13'), 'Dec 13');
    assert.equal(on('2026-12-31T21:30:00Z', '2026-12-13', 'ar'), '13 ديسمبر');
    assert.equal(on('2026-12-31T21:30:00Z', '2027-02-14'), 'Feb 14');
    assert.equal(on('2026-12-20T09:00:00Z', '2027-01-08'), 'Jan 8');
    assert.equal(on('2027-03-15T09:00:00Z', '2026-12-13'), 'Dec 13, 2026');
    assert.equal(on('2026-12-20T09:00:00Z', '2026-01-08'), 'Jan 8, 2026');
    assert.equal(on('2026-12-20T09:00:00Z', '2026-03-08'), 'Mar 8');
    assert.equal(on('2026-12-20T09:00:00Z', '2026-12-13T22:30:00+03:00'), 'Dec 13');
    assert.equal(formatDay(null), '—');
});

test('and an instant is still shown in the business zone', () => {
    // 02:00 UTC is the previous evening in New York, which is what naming the zone is for.
    assert.equal(westward.formatDate('2026-06-12T02:00:00Z', 'en'), 'Jun 11, 2026');
});

test('a day, a moment and a list are given the word of the language and no bag of options', async () => {
    const { readdirSync, readFileSync } = await import('node:fs');
    const root = new URL('../', import.meta.url);
    const given = (code, from) => {
        const all = [''];

        for (let at = from, deep = 0; at < code.length; at++) {
            if (deep === 0 && code[at] === ')') break;
            if ('([{'.includes(code[at])) deep++;
            if (')]}'.includes(code[at])) deep--;
            if (deep === 0 && code[at] === ',') all.push('');
            else all[all.length - 1] += code[at];
        }

        return all.map((one) => one.trim());
    };
    const wrong = (code) => [...code.matchAll(/\bformat(?:Date|DateTime|Time|DateRange|MonthRange|Facts|List|Choice)\(/g)]
        .map((found) => given(code, found.index + found[0].length)).filter((all) => all.slice(1).some((one) => one.startsWith('{')));

    // `Intl` takes an object for no language at all and writes in that of the browser: Arabic pages told days in English.
    assert.deepEqual(wrong('formatDate(one.day, { locale: locale.value }) formatDate(one.day, locale.value) formatList([{ a: 1 }], locale)'), [['one.day', '{ locale: locale.value }']]);
    assert.deepEqual(readdirSync(root, { recursive: true }).filter((file) => /\.(vue|js)$/.test(file))
        .flatMap((file) => wrong(readFileSync(new URL(file, root), 'utf8')).map((all) => `${file}: ${all.join(', ')}`)), []);
});

test('what happened after midnight here lies on that day, and not on the one that still is in London', () => {
    assert.equal(dayOn('2026-12-30T22:30:00+00:00'), '2026-12-31');
    assert.equal(dayOn('2026-12-30T22:30:00.000000Z'), '2026-12-31');
    assert.equal(dayOn('2026-12-30T20:59:00Z'), '2026-12-30');
    // A day is no moment: it stays as it is, and so does one that the server writes with a clock of noughts.
    assert.equal(dayOn('2026-12-31'), '2026-12-31');
    assert.equal(dayOn('2026-12-31T00:00:00.000000Z'), '2026-12-31');
    assert.equal(dayOn(''), '');
});

test('no page cuts the day out of a moment by its letters', () => {
    const cut = /(?:_at|\bat)\??\.(?:slice|substring)\(0, ?10\)/;
    const root = new URL('../', import.meta.url);
    const named = readdirSync(root, { recursive: true }).filter((file) => /\.(?:vue|js)$/.test(file))
        .filter((file) => cut.test(readFileSync(new URL(file.replaceAll('\\', '/'), root), 'utf8')));

    assert.deepEqual(named, []);
});
