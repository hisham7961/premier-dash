/* The control tower, the day, the schedules and the health, as their readers meet them. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { byDay, dayFrom, hourOf, rhythmOf, scheduleSays, todayIn, wrongIn } from '../../../lib/workforce/ops.js';
import { t } from '../../../i18n/index.js';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { LISTS, OPS_PAGES, SCHEDULES, coming, day, health, opsAnswers, quietTower, running, schedule, scheduleOf, schedules, tower, troubled } from '../../../testing/workforceOps.mjs';

const BESIDE = ['workforce.work', 'workforce.work.item', 'workforce.results.item', 'workforce.employee', 'workforce.approvals.one', 'workforce.quality.review', 'workforce.projects.item', 'workforce.costs'];
const open = (path, over = {}, { locale = 'en', beside = {}, pages = [...OPS_PAGES, ...BESIDE], ...held } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf(pages, { locale, ...held }), '/workforce/center/offices': workforceOffices(), ...opsAnswers(over), ...beside },
});
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path.replace('/workforce/offices/21', ''), body]);
const buttons = (page) => page.all('button').map((piece) => piece.text());
const says = (page, ...all) => all.forEach((one) => assert.match(page.text(), one));
const saysNot = (page, ...all) => all.forEach((one) => assert.doesNotMatch(page.text(), one));
const refused = (status, code, en) => () => new Response(JSON.stringify({ message: 'Nothing was changed.', problems: [code], details: [{ code, en, ar: en }] }), { status });
const linkOf = (page, words) => page.all('a').find((one) => words.test(one.text().replace(/\s+/g, ' ')));
const leadsTo = (page, words) => String(linkOf(page, words)?.props?.href ?? linkOf(page, words)?.attributes?.href ?? linkOf(page, words)?.getAttribute?.('href')).split('?')[0];

test('the open work and what was finished stand first, then what waits for the reader and what is wrong, each number with its own list', async () => {
    const page = await open('/workforce/tower?office=21');
    const text = page.text();
    const at = ['Open work now', 'Finished today', 'Requests for you to decide', 'Is anything wrong?', 'What comes next', 'Beside this, now'].map((one) => text.indexOf(one));
    assert.ok(at.every((one, n) => one >= 0 && (n === 0 || one > at[n - 1])), String(at));
    says(page, /Requests for you to decide\s*2/);
    for (const [words, list] of [[/^3 Stuck$/, 'work.stuck'], [/^1 late$/, 'work.late'], [/^2 due within a day and not begun$/, 'work.at_risk'], [/^Open the list$/, 'approvals.for_you'], [/^Result for you to review ?1$/, 'quality.for_you'], [/^5 Finished today$/, 'work.done_today'], [/^4 of them with a result/, 'work.done_with_a_result'], [/^At work ?6$/, 'employees.at_work']]) {
        assert.equal(leadsTo(page, words), `/workforce/tower/${list}`, String(words));
    }
    // Noughts are no news: neither a failure nor a project held up is told of.
    saysNot(page, /failed today/, /projects held up/, /being prepared/i);
    says(page, /Counted Dec 22, 2026, 12:00|Counted 22 Dec 2026/, /0\.56/, /Charged 0\.41 USD, estimated 0\.10 USD, held 0\.05 USD/, /1 call has no cost yet/, /They answer\./);
    page.close();
});

test('a quiet office says so in words and shows no row of noughts', async () => {
    const page = await open('/workforce/tower?office=21', { '/tower': quietTower({ not_counted: [{ group: 'projects', why: { key: 'its_piece_is_not_there', en: 'This is not counted yet.', ar: 'لا يُعدّ هذا بعد.' } }] }) });
    says(page, /Nothing is stuck, late or missed\./, /Nothing waits for you\./, /Nothing was finished yet today\./, /No schedule is on\./, /No books are read for this company\./, /This is not counted yet\./, /None is connected\./);
    saysNot(page, /0 stuck/i, /0 late/i, /0 queued/i, /Cost today/);
    page.close();
});

test('a clock that does not look is said first, and then nothing is told to be in order', async () => {
    const page = await open('/workforce/tower?office=21', { '/tower': quietTower({ clock: { late: true, last: '2026-12-19T06:00:00+00:00' } }) });
    says(page, /Is anything wrong\?\s*The clock of the server has not looked at schedules or work since [\s\S]*Nothing begins by itself until it runs\./);
    saysNot(page, /Nothing is stuck, late or missed/);
    page.close();
    const never = await open('/workforce/tower?office=21', { '/tower': tower({ clock: { late: true, last: null } }) });
    says(never, /The clock of the server has never looked[\s\S]*1 late/);
    never.close();
});

test('the list behind a number is asked for by its own name, says how it is counted and as of when, and keeps closed work closed', async () => {
    const page = await open('/workforce/tower/work.stuck?office=21');
    says(page, /Work: stuck/, /goes no further by itself/, /At the moment.*As of[\s\S]*?3/, /Compare the prices of three rivals/, /Also has the skills for it: .?Omar/, /Work you may not see/);
    assert.equal(linkOf(page, /Work you may not see/), undefined);
    page.close();
    for (const [count, words] of [['employees.at_work', /Layla[\s\S]*Active with limits/], ['approvals.for_you', /Nura Salem, version 3/], ['schedules.missed', /Nobody looked at that time/], ['quality.for_you', /A review you may not see/], ['projects.to_decide', /A second shop[\s\S]*Waits for a decision/], ['work.late', /Nothing is in it any more/]]) {
        const other = await open(`/workforce/tower/${count}?office=21`);
        says(other, words);
        assert.ok(Array.isArray(LISTS[count]));
        other.close();
    }
});

test('a schedule reads as a sentence, in both languages', () => {
    const [en, ar] = ['en', 'ar'].map((locale) => rhythmOf(SCHEDULES.week, t, locale).replace(/[\u2066-\u2069]/g, ''));
    assert.equal(en, 'Every Sunday at 08:00, Kuwait Time, Layla prepares “The week of sales” for Finance.');
    assert.match(ar, /ليلى/);
    assert.match(rhythmOf(SCHEDULES.stopped, t, 'en'), /^On day 1 of every month at 08:00/);
    assert.match(rhythmOf(SCHEDULES.dayEnd, t, 'en').replace(/[\u2066-\u2069]/g, ''), /Huda Nasser is told what the day came to\.$/);
    assert.match(rhythmOf(scheduleOf(9, { who: null }), t, 'en'), /Nobody does it at the moment/);
});

test('each schedule shows its next time and what came of the last, and a time that was missed says why', async () => {
    const page = await open('/workforce/schedules?office=21');
    says(page, /Every Sunday at 08:00, Kuwait Time/, /Missed\s*Nobody looked at that time/, /Missed 2 times in a row/, /Paused\s*.?Not before the audit/, /None while it is Paused/, /The person it is done for may no longer give work here\./, /It has not come yet/, /Quiet from 22:00 until 06:00/, /A rhythm that would fit/, /Nobody at work here has the skills for it/);
    saysNot(page, /sales_review|workforce\.ops|quarter\./);
    await page.click('Pause: The week of sales');
    await page.click('Pause');
    assert.deepEqual(sent(page), [], 'a pause says why');
    page.close();
});

test('it is turned on, paused with a reason and resumed by the number that was seen', async () => {
    const done = { data: SCHEDULES.week };
    const page = await open('/workforce/schedules/3?office=21', { 'POST /schedules/3/pause': done });
    await page.click('Pause');
    await page.fill('Why', 'Not this week');
    await page.fire(page.all('button').filter((one) => one.text() === 'Pause').at(-1), 'click');
    assert.deepEqual(sent(page), [['POST', '/schedules/3/pause', { seen: 3, why: 'Not this week' }]]);
    page.close();

    const proposed = await open('/workforce/schedules/7?office=21', { 'POST /schedules/7/turn-on': refused(409, 'changed_meanwhile', 'Somebody changed it meanwhile. Look at it again.') });
    says(proposed, /Proposed by the employee/);
    await proposed.click('Turn on');
    await proposed.fire(proposed.all('button').filter((one) => one.text() === 'Turn on').at(-1), 'click');
    says(proposed, /Somebody changed it meanwhile/);
    proposed.close();
});

test('the page of a schedule tells each of its times, one that was missed apart from one that was refused', async () => {
    const page = await open('/workforce/schedules/4?office=21');
    says(page, /Its last times/, /Dec 21, 2026[\s\S]*Not permitted\s*The level of the employee does not permit it/, /Begun at its time/, /Open the work/, /With their rights at each time/);
    page.close();
    const gone = await open('/workforce/schedules/99?office=21', { '/schedules/99': () => new Response('{"message":"Not found"}', { status: 404 }) });
    says(gone, /This schedule is not here/);
    gone.close();
});

test('moving the hour sends the hour alone, and what is done changes hands only where it is another', () => {
    const boxes = { does: 'work', deployment: '', method: 'sales_review', question: '', every: 'week', at: '8:30', on_week: '7', on_month: '', name: '', priority: 'normal', from_on: '' };
    assert.deepEqual(scheduleSays(boxes, SCHEDULES.week), { at: '08:30', seen: 3 });
    assert.deepEqual(scheduleSays({ ...boxes, at: '08:00', every: 'month', on_week: '', on_month: '5' }, SCHEDULES.week), { every: 'month', on_day: 5, seen: 3 });
    assert.deepEqual(scheduleSays({ ...boxes, at: '08:00' }, scheduleOf(3, { skill: 'sales', method: null })), { method: 'sales_review', skill: null, seen: 3 });
    assert.deepEqual(scheduleSays({ does: 'day_end', every: 'day', at: '18:00' }), { does: 'day_end', every: 'day', at: '18:00' });
    assert.deepEqual([hourOf('8:00'), hourOf(' 08:00 '), hourOf('soon')], ['08:00', '08:00', 'soon']);
});

test('the Chief of Staff is asked for a project with a plan, in words and not by a kind of work', async () => {
    const chief = { id: 'd30', being: 'ai', name: 'Yousef', name_ar: 'يوسف', title: 'Chief of Staff', title_ar: 'مدير المكتب', department: null, department_ar: null, look: null, state: 'active', to: '/workforce/employees/30', held: null, may_review: false, plans: true };
    const page = await open('/workforce/schedules?office=21', { 'POST /schedules': refused(422, 'say_all_it_needs', 'Say all it needs.'), '/schedules/whom': { data: [{ ...chief, id: 'd12', name: 'Layla', plans: false }, chief], meta: { may: ['give'] } } });
    await page.click('Add a schedule');
    await page.fill('AI employee', '12');
    saysNot(page, /What comes of it/);
    await page.fill('AI employee', '30');
    says(page, /What comes of it/, /Any other waits for your yes/, /Kind of work/);
    await page.fill('What comes of it', 'project');
    saysNot(page, /Kind of work/);
    await page.fill('What is to be planned', 'Assess the launch of hair care in Saudi Arabia');
    await page.fill('How often', 'quarter');
    await page.fill('On day', '1');
    await page.fill('At', '8:00');
    await page.click('Add');
    assert.deepEqual(sent(page), [['POST', '/schedules', { every: 'quarter', priority: 'normal', does: 'project', question: 'Assess the launch of hair care in Saudi Arabia', at: '08:00', deployment: 30, on_day: 1 }]]);
    says(page, /Say all it needs\./);
    page.close();
});

test('a schedule that asks for a project says so and leads to it, and so does what was heard', async () => {
    const project = { id: 6, title: 'Launch of a brand', state: 'proposed', to: '/workforce/projects/6' };
    const one = scheduleOf(9, { does: 'project', names: { en: 'Hair care', ar: 'العناية بالشعر' }, method: null, question: 'Assess the launch', last: { slot: '2026-12-21', came_to: 'given', why: null, at: '2026-12-21T05:00:00+00:00', order: null, project } });
    assert.match(rhythmOf(one, (key, words) => t(key, words, 'en'), 'en'), /makes a plan of “.*Hair care.*” and has several work on it/);
    assert.deepEqual(scheduleSays({ request: 'Assess it again', at: one.at, every: one.every, on_week: String(one.on_day), on_month: '', does: 'project', priority: one.priority, from_on: '', name: '' }, one), { question: 'Assess it again', seen: one.seen });
    const page = await open('/workforce/schedules/9?office=21', { '/schedules/9': { data: { ...one, before: [{ slot: '2026-12-21', state: 'finished', why: null, came_to: 'given', order: null, project: 6, at: '2026-12-21T05:00:00+00:00' }] } } });
    says(page, /Launch of a brand/, /Open the project/);
    assert.equal(leadsTo(page, /^Open the project$/), '/workforce/projects/6');
    page.close();
    const events = await open('/workforce/schedules?office=21&show=heard', { '/heard': { data: [{ id: 9, trigger: { key: 'alert_raised', names: { en: 'An alert was raised', ar: 'ظهر تنبيه' } }, is_critical: null, happened_at: '2026-12-22T06:00:00+00:00', happened_there: '2026-12-22T09:00', heard_at: '2026-12-22T06:01:00+00:00', state: 'given', why: null, of: 1, orders: [], projects: [project] }], meta: { total: 1, page: 1, pages: 1 } } });
    assert.equal(leadsTo(events, /^Launch of a brand$/), '/workforce/projects/6');
    events.close();
});

test('a schedule is set for an employee who can have one, with work that needs no answer each time', async () => {
    const page = await open('/workforce/schedules?office=21', { 'POST /schedules': refused(422, 'say_on_which_day', 'Say on which day.') });
    await page.click('Add a schedule');
    says(page, /It is done for you, with your rights at each time/);
    await page.fill('AI employee', '12');
    const offered = page.all('option').map((one) => one.text());
    assert.ok(offered.some((one) => one.includes('Layla')) && !offered.some((one) => one.includes('Omar')), String(offered));
    assert.ok(offered.includes('Review of sales') && !offered.includes('Compare two offers'));
    await page.fill('Kind of work', 'sales_review');
    await page.fill('How often', 'day');
    await page.fill('At', '8:00');
    await page.click('Add');
    assert.deepEqual(sent(page), [['POST', '/schedules', { does: 'work', deployment: 12, method: 'sales_review', every: 'day', at: '08:00', priority: 'normal' }]]);
    says(page, /Say on which day\./);
    page.close();
});

test('whoever may set schedules and not give work opens the form all the same, and is told what of it is theirs', async () => {
    const page = await open('/workforce/schedules?office=21', { '/schedules/whom': { data: [], meta: { may: [] } } });
    await page.click('Add a schedule');
    says(page, /you may not give work in this office\. The summary of the day you can set/);
    saysNot(page, /Nobody at work here can be given/);
    page.close();
});

test('what failed on a day and was put right later says what was done since', async () => {
    const page = await open('/workforce/day?office=21');
    says(page, /Failed\s*It went wrong three times[\s\S]*Taken up again by Sara\.\s*Under way/);
    page.close();
});

test('a part of the rhythm that fits is taken with its own words and hour', async () => {
    const page = await open('/workforce/schedules?office=21', { 'POST /schedules': { data: SCHEDULES.week } });
    await page.click('Use this: Money');
    await page.fire(page.all('button').filter((one) => one.text() === 'Use this').at(-1), 'click');
    assert.deepEqual(sent(page), [['POST', '/schedules', { does: 'work', every: 'day', at: '08:00', deployment: 12, method: 'cash_outlook' }]]);
    page.close();
});

test('whoever may only read is offered nothing, and is not asked what would fit', async () => {
    const page = await open('/workforce/schedules?office=21', { '/schedules': schedules(Object.values(SCHEDULES).map((one) => ({ ...one, may: [] })), { may: [], quiet_hours: null, off_days: null }) });
    assert.deepEqual(buttons(page).filter((one) => /Pause|Resume|Turn on|Add|Use this|quiet/i.test(one)), []);
    assert.ok(!page.asked.some(({ path }) => path.endsWith('/fits')));
    says(page, /No quiet hours\./, /The weekend of this country is not on record/);
    page.close();
});

test('the days ahead stand under their own day, and one without any says so', async () => {
    const page = await open('/workforce/schedules?office=21&show=coming');
    says(page, /Today\s*December 22\s*18:00\s*The end of the day/);
    await page.click('Friday December 25, Nothing comes on this day.');
    says(page, /Friday\s*December 25\s*Nothing comes on this day/);
    await page.click('Sunday December 27, 08:00 (1)');
    says(page, /Sunday\s*December 27\s*08:00\s*The week of sales/);
    page.close();
    assert.deepEqual(byDay(coming().data, 7, '2026-12-22').map(({ times }) => times.length), [1, 2, 0, 0, 0, 1, 0]);
    assert.deepEqual([todayIn('Asia/Kuwait', new Date('2026-12-22T21:30:00Z')), dayFrom('2026-12-31', 1)], ['2026-12-23', '2027-01-01']);
});

test('what was heard of says what came of it, and no fact of it is printed raw', async () => {
    const page = await open('/workforce/schedules?office=21&show=heard');
    says(page, /A law changed[\s\S]*for 2 employees[\s\S]*Critical/, /What the new rule means/, /Went to work that stood there\s*Work you may not see/, /Nothing came of it\s*There were too many of these/);
    saysNot(page, /7731|enough_for_today/);
    page.close();
});

test('a day says its sentence first, what a person closed without a result, and how many more there are', async () => {
    const page = await open('/workforce/day?office=21');
    says(page, /Finished: 3\. Did not succeed: 1\./, /Until now\s*3/, /Finished\s*The week of sales/, /Closed by a person, without a result/, /Failed\s*1\s*Read the price lists[\s\S]*It went wrong three times/, /and 58 more\s*See all/, /Tomorrow[\s\S]*By schedule[\s\S]*Due\s*Renew the licence/, /Work you may not see/);
    await page.click('The day before');
    assert.equal(page.where().query.on, '2026-12-21');
    says(page, /The whole day/, /As it is now, not as it was on that day/, /The day after it\s*What was set for the day after is not kept/);
    saysNot(page, /Nothing is planned/, /By schedule/);
    page.close();
});

test('what is due the day after says how many more there are than stand there, and nothing where all of them do', async () => {
    const { data } = day();
    const long = await open('/workforce/day?office=21', { '/day': { data: { ...data, counts: { ...data.counts, due_tomorrow: 53 } } } });
    says(long, new RegExp(`Due[\\s\\S]*and ${53 - data.tomorrow.due.length} more`));
    long.close();

    const all = await open('/workforce/day?office=21', { '/day': { data: { ...data, counts: { ...data.counts, due_tomorrow: data.tomorrow.due.length, open: data.open.length, finished: data.finished.length, failed: data.failed.length } } } });
    saysNot(all, /and \d+ more/);
    all.close();
});

test('health says that everything runs, or what does not in the order of what holds up most', async () => {
    const good = await open('/workforce/health?office=21');
    says(good, /Everything runs\./, /Half end within\s*42 seconds/, /95 of 100 end within\s*10 minutes/, /Another skill/, /What happens when something goes wrong/);
    saysNot(good, /gone_by_now|premier:workforce/);
    good.close();
    const bad = await open('/workforce/health?office=21', { '/health': troubled() });
    const text = bad.text();
    says(bad, /What needs a look\s*7\s/, /The application is busy/, /Search of public pages.? is left in peace until/);
    assert.ok(text.indexOf('has not looked at schedules') < text.indexOf('lost its worker') && text.indexOf('lost its worker') < text.indexOf('Look at the causes'));
    bad.close();
    const none = await open('/workforce/health?office=21', { '/health': health({ tools: [], runs: { ...health().data.runs, ended: 0, seconds_half: null, seconds_most: null } }) });
    says(none, /Nothing ended/, /No skill was used in this time/);
    none.close();
});

test('the whole installation is for whoever administers it, and names no company', async () => {
    const page = await open('/workforce/health?office=21');
    await page.click('The whole installation');
    says(page, /No company is named/, /The queue does not answer/, /6 On, 1 Paused/);
    assert.ok(!JSON.stringify(running()).includes('Rosalie'));
    page.close();
    const other = await open('/workforce/health?office=21', {}, { permissions: ['workforce.view', 'workforce.stop'] });
    saysNot(other, /The whole installation/);
    assert.ok(!other.asked.some(({ path }) => path.endsWith('/running')));
    other.close();
});

test('an answer that did not come is no quiet office', async () => {
    const failed = await open('/workforce/tower?office=21', { '/tower': () => new Response('{"message":"x"}', { status: 500 }) });
    saysNot(failed, /Nothing is stuck/);
    failed.close();
    const closed = await open('/workforce/day?office=21', { '/day': () => new Response('{"message":"x"}', { status: 403 }) });
    saysNot(closed, /Nothing was finished/);
    closed.close();
    assert.deepEqual(wrongIn({ work: {} }), []);
});

test('a tower whose server cannot be reached any more keeps its last numbers, and says that they are old', async (test) => {
    test.mock.timers.enable({ apis: ['setInterval'] });
    let isThere = true;
    const page = await open('/workforce/tower?office=21', { '/tower': () => { if (!isThere) throw new TypeError('gone'); return tower(); } });
    const before = page.text();
    saysNot(page, /last that was known/);
    isThere = false;
    test.mock.timers.tick(60000);
    await page.settle();
    says(page, /The server cannot be reached just now\. This is the last that was known\./);
    assert.ok(page.text().includes(before.slice(before.indexOf('Is anything wrong'), before.indexOf('Is anything wrong') + 200)), 'the numbers went');
    isThere = true;
    test.mock.timers.tick(60000);
    await page.settle();
    saysNot(page, /last that was known/);
    page.close();
});

test('in Arabic the pages hold no English word of their own', async () => {
    for (const path of ['/workforce/tower', '/workforce/schedules', '/workforce/schedules/4', '/workforce/day', '/workforce/health']) {
        const page = await open(`${path}?office=21`, {}, { locale: 'ar' });
        const strange = page.text().replace(/USD|Huda Nasser|The week of sales|Test reader|Call the landlord|Cash of the next month|Compare the prices of three rivals|Read the price lists|Renew the licence|Not before the audit|English|Premier\w*/g, '').match(/[A-Za-z]{3,}[^\n]{0,30}/g);
        assert.equal(strange, null, `${path}: ${strange}`);
        page.close();
    }
});
