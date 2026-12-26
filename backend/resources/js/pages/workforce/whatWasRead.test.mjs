/*
 * What is pressed goes out with what was read: a record renews itself behind an open question, and the answer is to
 * the record as it stood when the question was asked. Where it moved nothing is done, it is said, and what was typed
 * stays for the next press.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { costOf } from '../../testing/workforceCost.mjs';
import { feedback } from '../../testing/workforceAcademy.mjs';
import { holderOf, workforceOffices } from '../../testing/workforce.mjs';
import { messages } from '../../testing/workforceTalk.mjs';
import { project } from '../../testing/workforceChief.mjs';
import { orderIn, question, results, run, runs, whom } from '../../testing/workforceWork.mjs';
import { workQuality } from '../../testing/workforceQuality.mjs';

const HERE = '/workforce/offices/21';
const PAGES = ['workforce.work', 'workforce.work.item', 'workforce.projects', 'workforce.projects.item', 'workforce.results.item'];
const read = (page) => page.text().replace(/\s+/g, ' ');

/** The pages ask again every few seconds while something runs: here that is when the test says so. */
const ticks = new Set();
const { setInterval: every, clearInterval: stop } = globalThis;
globalThis.setInterval = (call) => { ticks.add(call); return { call, unref() {} }; };
globalThis.clearInterval = (timer) => { ticks.delete(timer?.call); };
test.after(() => { globalThis.setInterval = every; globalThis.clearInterval = stop; });
async function renews(page) {
    ticks.forEach((call) => call());
    await page.settle();
}

/** A server that takes an act for the number that stands and refuses it for any other. */
function record(path, act, told) {
    const it = { seen: 3, taken: [], refused: 0 };
    const answer = ({ body }) => {
        if (body.seen === it.seen) { it.taken.push(body); return { data: {} }; }
        it.refused += 1;
        return new Response(JSON.stringify({ message: 'It changed meanwhile.', details: [{ en: 'It changed meanwhile.', ar: 'تغيّر في هذه الأثناء.' }] }), { status: 409 });
    };
    it.answers = { [`${HERE}${path}`]: () => told(it.seen), [`POST ${HERE}${path}/${act}`]: answer };

    return it;
}
const open = (path, answers) => openPage(path, { answers: {
    '/auth/me': holderOf(PAGES), '/workforce/center/offices': workforceOffices(), [`${HERE}/academy/feedback`]: feedback([]), [`${HERE}/whom`]: whom(), [`${HERE}/messages`]: messages([]),
    [`${HERE}/orders/4/runs`]: runs(), [`${HERE}/orders/4/runs/31`]: { data: run() }, [`${HERE}/results`]: results([]), [`${HERE}/orders/4/quality`]: workQuality(),
    [`${HERE}/costs/of/order/4`]: costOf(), [`${HERE}/costs/of/project/4`]: costOf(), ...answers,
} });

test('work is given another aim as it was read, and not as it renewed itself behind the question', async () => {
    const it = record('/orders/4', 'redirect', (seen) => orderIn('running', { seen }));
    const page = await open('/workforce/work/4', it.answers);
    await page.click('Redirect');
    await page.fill('Why it changes', 'سؤال أدق');
    it.seen = 5;
    const asked = page.asked.length;
    await renews(page);
    assert.ok(page.asked.length > asked, 'the page renewed itself behind the question');
    await page.click('Redirect');
    assert.deepEqual([it.taken, it.refused], [[], 1]);
    assert.match(read(page), /It changed meanwhile/);
    // It was said, and it stands there now: what was typed goes out with that.
    await page.click('Redirect');
    assert.deepEqual(it.taken.map(({ why, seen }) => [why, seen]), [['سؤال أدق', 5]]);
    page.close();
});

test('an answer that is being written stays in its box when the work moves on, and is not given to another question unseen', async () => {
    const it = record('/orders/4', 'answer', (seen) => ({ data: { ...question().data, seen, stage: 'needs_information' } }));
    const page = await open('/workforce/work/4', it.answers);
    await page.fill('Your answer', 'روزالي');
    it.seen = 4;
    // Somebody else’s act, or its own next step: whatever reads the page anew.
    await page.fire(page.all('form').at(-1), 'submit');
    assert.deepEqual([it.taken, it.refused], [[], 1]);
    assert.equal(page.all('textarea').at(-1).value, 'روزالي');
    await page.fire(page.all('form').at(-1), 'submit');
    assert.deepEqual(it.taken, [{ seen: 4, answer: 'روزالي' }]);
    page.close();
});

test('a project is called off as it was read when that was asked for', async () => {
    const it = record('/projects/4', 'cancel', (seen) => { const { data } = project('running'); return { data: { ...data, seen, may: ['cancel'] } }; });
    const page = await open('/workforce/projects/4', it.answers);
    await page.click('Call it off');
    await page.fill('Why', 'لم يعد مطلوباً');
    it.seen = 9;
    await renews(page);
    await page.click('Call it off');
    assert.deepEqual([it.taken, it.refused], [[], 1]);
    await page.click('Call it off');
    assert.deepEqual(it.taken.map(({ seen }) => seen), [9]);
    page.close();
});
