/* How long conversations are kept: what a period would take stands on the page before it can be set. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';

const AT = '/ai/conversations-kept';
const refused = (status, body) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
const kept = (days, outlook = {}) => ({ data: { days, least: 30, most: 3650, outlook: { days, before: null, would_go: 0, still_needed: 0, first_night: null, a_night: 5000, ...outlook } } });
const status = { data: { gateway: { enabled: false, status: {}, probe: {} }, privacy: { protected: true, explained: 'Names stay here.', hosted_ceiling: 'internal' }, providers: [], models: [], profiles: [], budgets: [], purposes: [], ready: false, blockers: [] } };

const open = (answers, locale = 'en') => openPage('/admin/ai', { locale, companies: [{ id: 1, name: 'First Trading' }], selected: [1], answers: { '/ai/status': status, ...answers }, otherwise: { data: [] } });
const wait = async (view) => {
    await new Promise((resolve) => setTimeout(resolve, 450));
    await view.settle();
};

test('nobody can set a period before the page has said how many conversations it takes', async () => {
    const view = await open({
        [AT]: kept(null),
        [`${AT}/outlook`]: ({ query }) => kept(null, { days: Number(query.get('days')), before: '2026-06-15', would_go: 12, still_needed: 1, first_night: '2026-07-16' }),
        [`PUT ${AT}`]: ({ body }) => kept(body.days),
    });
    assert.match(view.text(), /are kept until whoever had them deletes them/);

    await view.click('Change the period');
    await view.fill('Delete conversations after a period', true);
    await view.fill('Days after the last word', '90');
    await view.fill('Reason', 'Agreed with the lawyer');
    const save = () => view.all('button').find((one) => one.text().trim() === 'Save the period');
    assert.ok(save().props.disabled === true || save().props.disabled === '');
    await wait(view);
    assert.match(view.text(), /12 conversations go in the night of .*16.*Their last word came before .*15/);
    assert.match(view.text(), /1 more is that old and stays/);

    await view.fire(view.all('form').find((one) => one.text().includes('Reason')), 'submit');
    assert.deepEqual(view.asked.findLast(({ method }) => method === 'PUT').body, { days: 90, because: 'Agreed with the lawyer' });
    assert.match(view.text(), /is deleted 90 days after its last word/);
    view.close();
});

test('a period that is too short is refused in the words of the server, in Arabic as well', async () => {
    const view = await open({
        [AT]: kept(60),
        [`${AT}/outlook`]: () => refused(422, { message: 'That was not done.', message_ar: 'لم يتم ذلك.', problems: ['too_short'], details: [{ key: 'too_short', text: 'At least 30 days.', text_ar: 'ثلاثون يوماً على الأقل.' }] }),
    }, 'ar');
    await view.click('تغيير المدة');
    await view.fill('عدد الأيام بعد آخر كلمة', '10');
    await wait(view);
    assert.match(view.text(), /ثلاثون يوماً على الأقل|لم يتم ذلك/);
    assert.deepEqual(view.driftingFigures(), []);
    view.close();
});

test('the page says how it goes where a night does not take them all, and where only needed ones are that old', async () => {
    const said = async (outlook, locale, change, ends, days) => {
        const view = await open({ [AT]: kept(null), [`${AT}/outlook`]: () => kept(null, { days: 30, before: '2026-06-16', first_night: '2026-07-16', ...outlook }) }, locale);
        await view.click(change);
        await view.fill(ends, true);
        await view.fill(days, '30');
        await wait(view);
        const text = view.text();
        view.close();

        return text;
    };
    const english = (outlook) => said(outlook, 'en', 'Change the period', 'Delete conversations after a period', 'Days after the last word');
    const arabic = (outlook) => said(outlook, 'ar', 'تغيير المدة', 'حذف المحادثات بعد مدة', 'عدد الأيام بعد آخر كلمة');

    assert.match(await english({ would_go: 6000 }), /6.?000 conversations go, from the night of .*16.* on and at most 5.?000 in one night/);
    assert.match(await arabic({ would_go: 6000 }), /عدد المحادثات التي تُحذف: .*ابتداءً من ليلة .*وبحد أقصى/);
    assert.match(await english({ would_go: 5000 }), /5.?000 conversations go in the night of/);

    const needed = await english({ still_needed: 1 });
    assert.match(needed, /No conversation goes the first night\.\s*1 conversation had its last word before .*16.* and stays, because something still running rests on it/);
    assert.doesNotMatch(needed, /none had its last word|more is that old/);
    assert.match(await arabic({ still_needed: 1 }), /لا تُحذف أي محادثة في الليلة الأولى\.\s*توجد محادثة واحدة آخر كلمة فيها قبل/);
    assert.match(await english({}), /none had its last word before/);
});
