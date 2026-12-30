/* Turning the center and its offices on and off, and opening an office, as the settings page asks for it. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { NOT_THERE_YET, holderOf, workforceOffices } from '../../../testing/workforce.mjs';

const open = (over = {}, answers = {}, held = undefined) => openPage('/workforce/settings', {
    answers: { '/auth/me': holderOf(['workforce.settings'], held), '/workforce/center/offices': workforceOffices(over), ...answers }, invented: NOT_THERE_YET,
});
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path, body]);

test('the settings are read while the center is off, and turn it on with the reason that was given', async () => {
    const page = await open({ on: false }, { 'PUT /workforce/center/switch': { data: {} } });
    assert.doesNotMatch(page.text(), /The center is off/);
    assert.match(page.text(), /An office can be turned on once the center is/);

    await page.click('Turn on');
    await page.fill('Reason', 'Agreed on Monday');
    assert.deepEqual(sent(page), [], 'asked once more first');
    const before = page.asked.filter(({ path }) => path === '/workforce/center/offices').length;
    await page.click('Turn on');

    assert.deepEqual(sent(page), [['PUT', '/workforce/center/switch', { on: true, reason: 'Agreed on Monday' }]]);
    assert.ok(page.asked.filter(({ path }) => path === '/workforce/center/offices').length > before, 'and what stands is read again, not supposed');
    page.close();
});

test('one office is turned off, and the others are not named in it', async () => {
    const page = await open({ off: [22] }, { 'PUT /workforce/offices/21/state': { data: {} }, 'PUT /workforce/offices/22/state': { data: {} } });
    await page.click('Turn off: Rosalie Trading');
    assert.match(page.text(), /Turn off Rosalie Trading\?/);
    await page.click('Turn off');
    await page.click('Turn on: Gulf Harbour');
    await page.click('Turn on');

    assert.deepEqual(sent(page), [['PUT', '/workforce/offices/21/state', { state: 'off', reason: null }], ['PUT', '/workforce/offices/22/state', { state: 'on', reason: null }]]);
    page.close();
});

test('a company without an office gets one, and a group one by its name', async () => {
    const page = await open({}, { 'POST /workforce/center/offices': { data: {} } });
    await page.click('Open an office: Dune Studio');
    await page.click('Open an office');
    await page.click('Open an office of a group');
    assert.match(page.text(), /Its companies cannot be changed later/);

    assert.deepEqual(sent(page), [['POST', '/workforce/center/offices', { legal_entities: [9] }]]);
    page.close();
});

test('an office held in part, paused or stopped is not turned from here', async () => {
    const page = await open({ part: [21], paused: [22], stopped: [30] });
    const presses = page.all('button').map((piece) => piece.props['aria-label']).filter(Boolean);
    assert.deepEqual(presses.filter((one) => /^Turn/.test(one)), []);
    page.close();
});

test('until the first office is opened every company stands on the corridor itself, and none under it', async () => {
    const page = await open();
    assert.match(page.text(), /No office yet/, 'a company without one stands under those that were opened');
    page.close();
    const first = await open({}, { '/workforce/center/offices': { data: { on: true, may: ['turn'], offices: [{ id: null, kind: 'company', name: 'Dune Studio', name_ar: 'استوديو الكثيب', companies: [{ id: 9, name: 'Dune Studio', name_ar: 'استوديو الكثيب' }], state: 'none', why: null, may: ['open'] }] } } });
    assert.doesNotMatch(first.text(), /No office yet/);
    assert.ok(first.all('button').some((piece) => piece.text() === 'Open an office'));
    first.close();
});

test('whoever may not administer the center reads how it stands and turns nothing', async () => {
    const page = await open({ administers: false }, {}, { permissions: ['workforce.view'] });
    assert.match(page.text(), /Rosalie Trading/);
    assert.deepEqual(page.all('button').map((piece) => piece.text()).filter((one) => /Turn|Open an office/.test(one)), []);
    page.close();
});

test('in Arabic nothing of the page is left in English', async () => {
    const page = await openPage('/workforce/settings', { locale: 'ar', answers: { '/auth/me': holderOf(['workforce.settings'], { locale: 'ar' }), '/workforce/center/offices': workforceOffices() }, invented: NOT_THERE_YET });
    assert.match(page.text(), /المجموعة الشمالية/);
    assert.doesNotMatch(page.text(), /[A-Za-z]{3,}/);
    page.close();
});
