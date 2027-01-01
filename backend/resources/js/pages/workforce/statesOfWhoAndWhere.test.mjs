/* The schedules, the house and its versions, the organisation and the employees in the states no walk meets: nothing there yet, a list that is narrowed, a half that fails, what is withheld. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../testing/workforce.mjs';
import { HOUSE_PAGES, house, houseAnswers, version } from '../../testing/workforceHouse.mjs';
import { PEOPLE_PAGES, organisation, peopleAnswers } from '../../testing/workforcePeople.mjs';
import { NOUR } from '../../testing/workforceWork.mjs';
import { measure } from '../../testing/workforceQuality.mjs';
import { OPS_PAGES, SCHEDULES, coming, opsAnswers, schedule, schedules } from '../../testing/workforceOps.mjs';

const O = '/workforce/offices/21';
const PAGES = [...new Set([...OPS_PAGES, ...HOUSE_PAGES, ...PEOPLE_PAGES, 'workforce.studio', 'workforce.governance'])];
async function open(path, answers) {
    const page = await openPage(path, { locale: 'en', answers: { '/auth/me': holderOf(PAGES, { locale: 'en' }), '/workforce/center/offices': workforceOffices(), ...answers } });
    return { page, read: () => page.text().replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ') };
}
const fails = () => new Response('{"message":"Wrong"}', { status: 500 });
const buttons = (page) => page.all('button').map((one) => one.text());

test('an office in which nothing comes yet still says by which clock it goes and when it is quiet, and offers what would fit', async () => {
    const { page, read } = await open('/workforce/schedules?office=21', opsAnswers({ '/schedules': schedules([]) }));
    await page.until(() => /Cash outlook|Money/.test(read()));
    for (const line of [/Nothing comes again by itself yet/, /Times are by/, /Quiet from 22:00 until 06:00/, /A rhythm that would fit/]) assert.match(read(), line);
    assert.ok(buttons(page).some((one) => /Use this/.test(one)) && buttons(page).some((one) => /Change quiet hours/.test(one)), buttons(page).join('|'));
    page.close();
});

test('the days ahead and a list that is narrowed say the clock and the quiet hours as the whole list does, once', async () => {
    for (const query of ['&show=coming', '&state=on', '']) {
        const { page, read } = await open(`/workforce/schedules?office=21${query}`, opsAnswers());
        await page.until(() => /Times are by/.test(read()));
        assert.equal(read().match(/Quiet from 22:00 until 06:00/g)?.length, 1, query);
        assert.equal(buttons(page).filter((one) => /Change quiet hours/.test(one)).length, 1, query);
        page.close();
    }
});

test('where nothing comes within a week the days ahead can still be looked at for longer', async () => {
    const { page, read } = await open('/workforce/schedules?office=21&show=coming', opsAnswers({ '/schedules/coming': ({ query }) => (query.get('days') === '14' ? coming() : { ...coming(), data: [] }) }));
    assert.match(read(), /14 days/);
    await page.fire(page.all('button').find((one) => /14 days/.test(one.text())), 'click');
    await page.until(() => /The end of the day/.test(read()));
    page.close();
});

test('of several pages of schedules the hours and what was missed are told as those of this page', async () => {
    const more = await open('/workforce/schedules?office=21', opsAnswers({ '/schedules': schedules(Object.values(SCHEDULES), { total: 120, pages: 3 }) }));
    assert.match(more.read(), /read from this page of the list/);
    more.page.close();
    const all = await open('/workforce/schedules?office=21', opsAnswers());
    assert.doesNotMatch(all.read(), /read from this page of the list/);
    all.page.close();
});

test('what would fit opens by itself where it could not be read', async () => {
    const { page } = await open('/workforce/schedules?office=21', opsAnswers({ '/schedules/fits': fails }));
    const fold = () => page.all('details').find((one) => /A rhythm that would fit/.test(one.text()));
    await page.until(() => fold());
    await page.until(() => /try again/i.test(fold().text()));
    assert.ok(![undefined, null, false].includes(fold().props.open), 'it stands open');
    page.close();
});

test('the last time of a schedule that was missed says what was missing for it and the way there', async () => {
    const last = { ...SCHEDULES.missed.last, ways: [{ key: 'level', text: 'Its level is too low.', text_ar: 'مستواه أدنى مما يلزم.', open: 'Open the limits', open_ar: 'فتح الحدود', to: '/workforce/governance' }] };
    const { page, read } = await open('/workforce/schedules/4?office=21', opsAnswers({ '/schedules/4': schedule({ ...SCHEDULES.missed, last }) }));
    assert.match(read(), /Its level is too low\./);
    assert.ok(page.all('a').some((one) => /Open the limits/.test(one.text())));
    page.close();
});

test('two versions are compared although the house itself cannot be read, and an office without a house waits for nothing', async () => {
    const list = { data: [version(2), version(1)], meta: { current_page: 2, last_page: 2, per_page: 2, total: 4 } };
    const shut = await open('/workforce/rooms/versions?page=2&older=1&newer=2', { ...houseAnswers(), [`${O}/layout`]: fails, [`${O}/layout/versions`]: list });
    await shut.page.until(() => /Compare two versions/.test(shut.read()));
    assert.match(shut.read(), /What changed/);
    shut.page.close();
    const bare = await open('/workforce/rooms/versions', { ...houseAnswers(), [`${O}/layout`]: { data: house({ layout: null, version: null, seats: [] }) }, [`${O}/layout/versions`]: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } });
    await bare.page.until(() => /The office has no version yet/.test(bare.read()));
    assert.equal(bare.page.all('div').filter(({ props }) => [true, 'true'].includes(props['aria-busy'])).length, 0, 'nothing is still on its way');
    bare.page.close();
});

test('an office in which nobody works yet still names the places nobody has', async () => {
    const { page, read } = await open('/workforce/organisation', { ...peopleAnswers(), [`${O}/organisation`]: organisation({ nodes: [] }) });
    assert.match(read(), /Nobody works in this office yet/);
    assert.match(read(), /Nobody leads Purchasing/);
    page.close();
});

test('nobody is told that all of the work was good where another measure fell short, and what is withheld from the count is said', async () => {
    const [whole, late] = [measure('accepted_first_time', '100.0', 20, 20), measure('on_time', '60.0', 12, 20)];
    const figures = [{ ...NOUR, being: 'ai', state: 'free', doing: null }];
    const withStaff = (measures, left = 0) => ({ ...peopleAnswers(), [`${O}/now`]: { data: { figures, counts: { employees: 1 } } }, [`${O}/performance`]: { data: { staff: [{ who: NOUR, measures, left_out: left }] } } });
    const short = await open('/workforce/employees', withStaff([whole, late]));
    await short.page.until(() => /Quality to watch/.test(short.read()));
    assert.doesNotMatch(short.read(), /All that was measured of their work was good/);
    assert.match(short.read(), /Finished on time/);
    short.page.close();
    const again = await open('/workforce/employees', withStaff([whole, measure('rework', null, 2, 9)]));
    assert.match(again.read(), /Had to be done again 2 of 9/);
    again.page.close();
    const held = await open('/workforce/employees', withStaff([whole], 3));
    assert.match(held.read(), /All that was measured of their work was good/);
    assert.match(held.read(), /3 pieces of work are left out, because you may not open them/);
    held.page.close();
});

test('what the page of the employees could not read beside its list is named, and what is closed to the reader is not', async () => {
    const shut = () => new Response('{"message":"No"}', { status: 403 });
    const half = await open('/workforce/employees', { ...peopleAnswers(), [`${O}/now`]: fails, [`${O}/performance`]: shut });
    await half.page.until(() => /Layla/.test(half.read()));
    assert.match(half.read(), /In the office now.{0,200}try again/i);
    assert.doesNotMatch(half.read(), /How good it was/);
    half.page.close();
    const versions = await open('/workforce/rooms/versions', { ...houseAnswers(), [`${O}/layout`]: fails });
    await versions.page.until(() => /All versions/.test(versions.read()));
    assert.match(versions.read(), /The office now.{0,200}try again/i);
    assert.match(versions.read(), /In force/);
    versions.page.close();
});
