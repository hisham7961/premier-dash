/*
 * The pure helpers behind every figure on screen, checked with Node's own test runner.
 *
 * There is no test framework in this project and this does not add one: `node --test` ships
 * with the runtime CI already installs. The module reads `window` when it loads, for the
 * timezone, so the stub below stands in for the browser.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};

const { sumDecimalStrings, formatNumber, progressWidth, formatList, formatBucket } = await import('./format.js');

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
