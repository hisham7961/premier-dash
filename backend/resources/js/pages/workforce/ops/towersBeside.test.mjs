/* The towers of all offices of a reader beside each other, as they are met on the page of the control tower. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { BESIDE, OPS_PAGES, beside, opsAnswers } from '../../../testing/workforceOps.mjs';

const MINE = '/workforce/mine/tower';
const open = (path, answer = beside(), { locale = 'en', offices = workforceOffices(), over = {} } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf([...OPS_PAGES, 'workforce.costs'], { locale }), '/workforce/center/offices': offices, ...opsAnswers(over), [MINE]: answer },
});
const flat = (piece) => piece.text().replace(/[\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
const says = (page, ...all) => all.forEach((one) => assert.match(flat(page), one));
const saysNot = (page, ...all) => all.forEach((one) => assert.doesNotMatch(flat(page), one));
/** Each office is a piece of its own, with its name over it. */
const tiles = (page) => page.all('section').map((one) => [String(one.props?.class ?? one.getAttribute?.('class')), flat(one)]).filter(([name]) => /\btile\b/.test(name)).map(([, said]) => said);
const hrefOf = (one) => String(one.props?.href ?? one.attributes?.href ?? one.getAttribute?.('href'));
const leads = (page) => page.all('a').map((one) => [flat(one), hrefOf(one)]);
const asked = (page, path) => page.asked.filter((one) => one.path === path);
const CHOICE = 'All my offices';

test('whoever has several offices chooses between this one and all of them, and nothing is asked before', async () => {
    const page = await open('/workforce/tower?office=21');
    says(page, /This office/, /All my offices/, /3 Stuck/);
    assert.equal(asked(page, MINE).length, 0);
    await page.click(CHOICE);
    says(page, /Northern Group/, /Rosalie Trading/, /Gulf Harbour/, /beside each other/);
    assert.equal(asked(page, MINE).length, 1);
    page.close();
});

test('the choice is in the address, and a link to it asks for nothing of one office alone', async () => {
    const page = await open('/workforce/tower?view=all&office=21');
    says(page, /Cost today/, /at work/);
    const parts = page.all('section').map((one) => String(one.props?.['aria-label'] ?? one.getAttribute?.('aria-label')));
    for (const part of ['Is anything wrong?', 'Waits']) assert.ok(parts.includes(part), part);
    assert.equal(asked(page, '/workforce/offices/21/tower').length, 0);
    page.close();
});

test('whoever has one office is offered no choice, and a link to all of them opens the tower of that one', async () => {
    const page = await open('/workforce/tower?view=all&office=21', beside(), { offices: workforceOffices({ off: [22], refused: [30] }) });
    saysNot(page, /All my offices/, /This office/);
    says(page, /3 Stuck/);
    assert.equal(asked(page, MINE).length, 0);
    page.close();
});

test('each number leads to its list in its own office, and the name to its own tower', async () => {
    const page = await open('/workforce/tower?view=all&office=21');
    const links = leads(page);
    for (const id of [21, 22]) {
        for (const [words, list] of [['3 Stuck', 'work.stuck'], ['1 late', 'work.late'], ['2 requests for you to decide', 'approvals.for_you'], ['0 failed today', null]]) {
            assert.equal(links.some(([said, to]) => said === words && to === `/workforce/tower/${list}?office=${id}`), list !== null, `${words} of ${id}`);
        }
        assert.ok(links.some(([, to]) => to === `/workforce/tower?office=${id}`), `the tower of ${id}`);
        assert.ok(links.some(([said, to]) => /at work$/.test(said) && to === `/workforce/tower/employees.at_work?office=${id}`));
    }
    assert.ok(links.some(([, to]) => to === '/workforce/costs?office=21'));
    // Every link of a row names an office.
    assert.deepEqual(links.filter(([, to]) => to.startsWith('/workforce/tower/') && !/\?office=\d+$/.test(to)), []);
    page.close();
});

test('nought is quiet, and what is withheld, off or not known is a word and never a nought', async () => {
    const page = await open('/workforce/tower?view=all&office=21');
    const rows = tiles(page);
    const of = (name) => rows.find((row) => row.includes(name));
    assert.equal(rows.length, 5);
    assert.match(of('Northern Group'), /Office of a group, Kuwait Time.*Nothing wrong.*Nothing waits for you.*0 at work.*0(\.0+)? ?USD/);
    assert.match(of('Rosalie Trading'), /3 Stuck.*0\.56 ?USD.*1 call has no cost yet/);
    assert.match(of('Gulf Harbour'), /Stopped Since .*10:00.*3 Stuck.*You may not see what this office costs\./);
    assert.match(of('Dune Studio'), /The office is turned off\. Cost today Not known$/);
    assert.match(of('Palm Bakery'), /It could not be counted now\./);
    for (const name of ['Gulf Harbour', 'Dune Studio', 'Palm Bakery']) assert.doesNotMatch(of(name), /USD|Nothing wrong/);
    for (const name of ['Dune Studio', 'Palm Bakery']) assert.doesNotMatch(of(name), /\b0 /);
    page.close();
});

test('a clock that does not look is said once and first, and then no office is told to be in order', async () => {
    const page = await open('/workforce/tower?view=all&office=21', beside(BESIDE, { clock: { late: true, last: null } }));
    says(page, /The clock of the server has never looked.*Northern Group/);
    assert.equal(flat(page).match(/The clock of the server/g).length, 1);
    saysNot(page, /Nothing wrong/);
    page.close();
});

test('more than twelve come in pages, and the page stands in the address', async () => {
    const page = await open('/workforce/tower?view=all&office=21', ({ query }) => (query.get('page') === '2'
        ? beside([{ ...BESIDE[1], id: 40, name: 'The Thirteenth' }], { current_page: 2, last_page: 2, total: 13 })
        : beside(BESIDE, { last_page: 2, total: 13 })));
    saysNot(page, /The Thirteenth/);
    await page.click('Next');
    says(page, /The Thirteenth/);
    saysNot(page, /Palm Bakery/);
    page.close();
});

test('none open, an answer that did not come and one that is old each say so', async (test) => {
    const none = await open('/workforce/tower?view=all&office=21', beside([]));
    says(none, /No office is open to you now\./);
    none.close();
    const failed = await open('/workforce/tower?view=all&office=21', () => new Response('{"message":"x"}', { status: 500 }));
    saysNot(failed, /Nothing wrong/, /No office is open/);
    failed.close();

    test.mock.timers.enable({ apis: ['setInterval'] });
    let isThere = true;
    const page = await open('/workforce/tower?view=all&office=21', () => { if (!isThere) throw new TypeError('gone'); return beside(); });
    isThere = false;
    test.mock.timers.tick(60000);
    await page.settle();
    says(page, /This is the last that was known\./, /Rosalie Trading.*3 Stuck/);
    page.close();
});

test('in Arabic it holds no English word of its own', async () => {
    const page = await open('/workforce/tower?view=all&office=21', beside(), { locale: 'ar' });
    const main = tiles(page).join(' ');
    assert.match(main, /لا خلل/);
    assert.equal(main.replace(/USD/g, '').match(/[A-Za-z]{2,}/g), null);
    page.close();
});
