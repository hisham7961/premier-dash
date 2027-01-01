/* Messages, meetings with their minutes, the talk with an AI employee and the assistant of the reader, as they meet them. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import {
    TALK_PAGES, answered, assistant, bare, closedNow, heldWithoutMe, meeting, meetings, message, messages, minutesOf, noAssistant, now, offer, request, talk, talkAnswers, thread,
} from '../../../testing/workforceTalk.mjs';
import { PEOPLE_PAGES, whole } from '../../../testing/workforcePeople.mjs';
import { formatTime } from '../../../lib/format.js';
import { recordOf, refsOf } from '../../../lib/workforce/talk.js';

const RIGHTS = ['workforce.work', 'workforce.work.item', 'workforce.results.item', 'strategy.decisions'];
const open = (path, over = {}, { locale = 'en', ...held } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf([...TALK_PAGES, ...PEOPLE_PAGES, ...RIGHTS], { locale, ...held }), '/workforce/center/offices': workforceOffices(), ...talkAnswers(over) },
});
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace('/workforce/offices/21', ''), body]);
const read = (page) => page.words().join(' ').replace(/[\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
const says = (page, ...all) => all.forEach((one) => assert.match(read(page), one));
const saysNot = (page, ...all) => all.forEach((one) => assert.doesNotMatch(read(page), one));
const told = (page) => page.all('button').map((piece) => piece.text().trim());
const leads = (page, to) => page.all('a').some((link) => [link.props.href, link.props.to].includes(to));
const submit = (page) => page.fire(page.all('form').at(-1), 'submit');
const refused = (status, en) => () => new Response(JSON.stringify({ message: 'This was not done.', details: [{ code: 'x', en, ar: en }] }), { status });

test('a message says who wrote it for whom, that an AI employee is one, and opens what it is about with one step', async () => {
    const page = await open('/workforce/messages');
    says(page, /Nour \(AI employee\) for Test Reader to Salem \(AI employee\)/, /New/, /You are mentioned/, /One record is withheld from you\./, /Unread \(1\)/, /Messages stay inside this office/);
    assert.ok(leads(page, '/workforce/work/4?office=21'));
    page.close();
});

test('every box says in its own words that nothing is in it, and a refusal is not an empty box', async () => {
    const none = messages([], { unread: 0 });
    for (const [box, words] of [['', /Nobody has written to you yet/], ['?box=unread', /You have read everything/], ['?box=mentions', /Nobody has mentioned you yet/], ['?kind=review', /No message matches this choice/]]) {
        const page = await open(`/workforce/messages${box}`, { '/messages': none });
        says(page, words);
        page.close();
    }
    const closed = await open('/workforce/messages', { '/messages': refused(403, 'No.') });
    saysNot(closed, /Nobody has written to you yet/);
    closed.close();
});

test('opening a thread reads what was unread and nothing else, and "told" stands only where a notice was', async () => {
    const page = await open('/workforce/messages/51');
    assert.deepEqual(sent(page), [['POST', '/messages/51/read', {}]]);
    says(page, /About this work Compare the glove suppliers/, /Rana Example was told, .* and has not opened it/, /It stands in the inbox of Faisal Example\. No notice was shown\./);
    page.close();
});

test('a message that is in no box of the list is told there from the one that is read beside it', async () => {
    const page = await open('/workforce/messages/51', { '/messages': { data: [], meta: { page: 1, pages: 1, total: 0, unread: 0, may: [] } }, '/messages/51': thread([request({ id: 51, words: 'What do the gloves cost us' })]) });
    assert.match(page.text().split('About this work')[0], /What do the gloves cost us/, 'its row stands before what is read, and says its words');
    page.close();
});

test('a request shows the work it became and what came of that, and a result that is not the reader’s is said to be there', async () => {
    const page = await open('/workforce/messages/51', { '/messages/51': thread([request()]) });
    says(page, /This became work: Cost of the gloves/, /The second supplier is 4\.2% cheaper/, /3 sources/, /One point is not known/);
    page.close();
    const closed = await open('/workforce/messages/51', { '/messages/51': thread([request({ asked: { id: 5, title: null, came_out: null } })]) });
    says(closed, /This became work: work that is not open to you/);
    saysNot(closed, /cheaper/);
    closed.close();
});

test('an answer goes to the person who wrote last, about the same work, and asking for work is offered to whoever may', async () => {
    const page = await open('/workforce/messages/51', { '/messages/51': thread([message(50)]), 'POST /messages': { data: message(60) } });
    await page.click('Answer');
    await page.fill('Your message', 'I will use it.');
    await page.click('Send the answer');
    const [, path, { key, ...body }] = sent(page).at(-1);
    assert.deepEqual([path, body], ['/messages', { kind: 'answer', words: 'I will use it.', about: { kind: 'order', id: 4 }, to: 'u7', answers: 50 }]);
    assert.ok(key.length > 8);
    page.close();

    const reader = await open('/workforce/messages/51', { '/messages/51': thread([message(50)], ['write']) });
    await reader.click('Answer');
    // The list beside it has a choice of kinds of its own; what the answer may be is chosen in the dialog.
    const kinds = (['div', 'dialog', 'section', 'form'].flatMap((tag) => reader.all(tag)).find(({ props }) => props.role === 'dialog')?.all('option') ?? []).map((one) => one.text());
    assert.ok(kinds.includes('Answer') && !kinds.includes('Request'), String(kinds));
    reader.close();
});

test('meetings stand with what they are, who called or asked for them, and those of others are only counted', async () => {
    const page = await open('/workforce/meetings', { '/meetings/now': now([closedNow]) });
    says(page, /Running/, /3 people, 2 AI employees/, /Asked for by Nour/, /No time proposed/, /One more meeting runs now\. It is not open to you\./);
    assert.ok(told(page).includes('Call a meeting') && leads(page, '/strategy/decisions'));
    page.close();
    const reader = await open('/workforce/meetings', { '/meetings': meetings([], []) });
    says(reader, /No meeting runs or is planned/);
    assert.ok(!told(reader).includes('Call a meeting'));
    reader.close();
});

test('the minutes say who said what with which source, what is open, where they disagree, what was decided and who does what by when', async () => {
    const page = await open('/workforce/meetings/70');
    const text = read(page);
    const order = ['Decisions', 'Who does what', 'Questions', 'Where they disagree', 'Who said and found what'].map((title) => text.lastIndexOf(title));
    assert.ok(order.every((at, i) => at > 0 && (i === 0 || at > order[i - 1])), String(order));
    says(page, /Asked to find out: Which supplier is cheaper/, /3 sources/, /Found between two sources by the work itself/, /Approved by Test Reader, /, /For one year\./, /It is decided on the board of the strategic center/, /by Dec 27/, /One record is withheld from you/);
    // What is open stands before what was answered, and an answer beneath its question.
    assert.ok(text.indexOf('Can they deliver before the season?') < text.indexOf('Is the quality the same?') && text.indexOf('Is the quality the same?') < text.indexOf('both have the same certificate'));
    page.close();
});

test('somebody who was only invited is never told to have been there, and an employee without a result gave none', async () => {
    const page = await open('/workforce/meetings/70');
    says(page, /Faisal Example.*Invited, did not join/, /Rana Example.*Joined and left/, /Works on its part/, /An invitation is no attendance/, /There is no recording of sound or picture/);
    page.close();
    const before = await open('/workforce/meetings/70', { '/meetings/70': bare('open', { may: ['join'] }) });
    says(before, /Join the meeting to write in it/, /Nothing has been said yet/, /No question was asked/, /Nobody was given anything to do/);
    before.close();
});

test('each stay in a meeting has its own hours, and one of a moment has one', async () => {
    const [from, back] = ['2026-12-21T08:02:00Z', '2026-12-21T09:55:00Z'];
    const page = await open('/workforce/meetings/70', { '/meetings/70': meeting('open', {}, { people: [{ ...minutesOf().people[1], joined_at: from, left_at: back, stays: [{ from, to: '2026-12-21T08:05:00Z' }, { from: back, to: back }] }] }) });
    const at = (moment) => formatTime(moment, 'en').replace(/[\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
    assert.ok(read(page).includes(`${at(from)} to ${at('2026-12-21T08:05:00Z')}`) && read(page).includes(`at ${at(back)}`));
    assert.ok(!read(page).includes(`${at(from)} to ${at(back)}`));
    page.close();
});

test('whoever joins is asked whether their words may be kept, and a no is a no', async () => {
    const page = await open('/workforce/meetings/70', { '/meetings/70': bare('open', { may: ['join'] }), 'POST /meetings/70/join': meeting() });
    await page.click('Join');
    await page.fill('May your words be kept?', 'no');
    await page.click('Join');
    assert.deepEqual(sent(page), [['POST', '/meetings/70/join', { agrees_to_keep: false }]]);
    page.close();
});

test('only the acts of the server are drawn, a decision goes out as it was read, and a no needs its reason', async () => {
    const page = await open('/workforce/meetings/70', { 'POST /meetings/70/items/20/decide': meeting(), 'POST /meetings/70/items/30/give': meeting() });
    await page.click('Approve');
    await page.click('Approve');
    assert.deepEqual(sent(page), [['POST', '/meetings/70/items/20/decide', { yes: true, seen: 1 }]]);
    await page.click('Turn down');
    await page.click('Turn down');
    assert.equal(sent(page).length, 1);
    await page.fill('Reason', 'Not before the test.');
    await page.click('Turn down');
    assert.deepEqual(sent(page)[1][2], { yes: false, seen: 1, note: 'Not before the test.' });
    await page.click('Give as work');
    assert.equal(sent(page)[2][1], '/meetings/70/items/30/give');
    page.close();

    const reader = await open('/workforce/meetings/70', { '/meetings/70': bare('planned', { may: [] }) });
    for (const one of ['Begin now', 'Call it off', 'Approve', 'Add to the minutes']) assert.ok(!told(reader).includes(one), one);
    reader.close();
});

test('what is laid before a meeting goes out with its kind, and something to be done names who does it', async () => {
    const page = await open('/workforce/meetings/70', { 'POST /meetings/70/items': meeting() });
    await page.fill('What do you want to say?', 'The second one.');
    await submit(page);
    assert.deepEqual(sent(page), [['POST', '/meetings/70/items', { kind: 'said', words: 'The second one.' }]]);
    await page.click('To do');
    await page.fill('What has to be done?', 'Call them.');
    await submit(page);
    says(page, /Choose who does it/);
    await page.fill('Who does it', 'u7');
    await submit(page);
    assert.deepEqual(sent(page)[1][2], { kind: 'action', words: 'Call them.', to: 'u7' });
    page.close();
});

test('whoever was away reads in short what was done and what is theirs, and that the minutes changed since they were confirmed', async () => {
    const page = await open('/workforce/meetings/70', { '/meetings/70': heldWithoutMe() });
    says(page, /You did not join\. This is what you need to know\./, /Joined: 2 of 3 people/, /Yours to do Ask the second supplier/, /Something has changed since then/, /These words are not kept/);
    page.close();
});

test('a meeting nobody began to write is left with one key, and one that was begun asks first', async () => {
    const heard = new Set();
    const { addEventListener: adds, removeEventListener: takes } = document;
    document.addEventListener = (name, act) => name === 'keydown' && heard.add(act);
    document.removeEventListener = (name, act) => heard.delete(act);
    const page = await open('/workforce/meetings');
    const escape = async () => { for (const act of [...heard]) act({ key: 'Escape', preventDefault() {} }); await page.settle(); };
    try {
        await page.click('Call a meeting');
        await escape();
        assert.doesNotMatch(page.text(), /What it should come to/);
        assert.doesNotMatch(page.text(), /Leave without saving/);
        await page.click('Call a meeting');
        await page.fill('Subject', 'Gloves');
        await escape();
        assert.match(page.text(), /Leave without saving/);
        await escape();
        assert.doesNotMatch(page.text(), /Leave without saving/, 'one more key goes on writing');
        assert.match(page.text(), /What it should come to/);
    } finally {
        page.close();
        Object.assign(document, { addEventListener: adds, removeEventListener: takes });
    }
});

test('a meeting is called with its aim and with what each employee has to find out, and nothing goes out before', async () => {
    const page = await open('/workforce/meetings', { 'POST /meetings': meeting() });
    await page.click('Call a meeting');
    await page.click('Choose who takes part');
    assert.equal(sent(page).length, 0);
    await page.fill('Subject', 'Gloves');
    await page.fill('What it should come to', 'To choose a supplier');
    await page.fill('Agenda', 'Prices\nDates');
    await page.click('Choose who takes part');
    await page.fill(page.all('label').map((one) => one.text()).find((words) => words.includes('Nour')), true);
    await page.fill('What should Nour find out?', 'Who is cheaper?');
    await page.click('Begin now');
    const { key, ...body } = sent(page)[0][2];
    assert.deepEqual(body, { subject: 'Gloves', aim: 'To choose a supplier', kind: 'work', keeps_words: false, people: [], employees: [{ id: 12, asked_for: 'Who is cheaper?' }], agenda: ['Prices', 'Dates'] });
    assert.ok(key);
    page.close();
});

test('nobody has an assistant until they ask for one, and one that is not at work yet says so', async () => {
    const none = await open('/workforce/assistant', { '/assistant': noAssistant(), 'POST /assistant': assistant() });
    says(none, /You have no assistant here yet/, /It approves nothing and writes to nobody in your name/);
    await none.click('Ask for an assistant');
    assert.deepEqual(sent(none).map(([method, path]) => [method, path]), [['POST', '/assistant']]);
    none.close();
    const early = await open('/workforce/assistant', { '/assistant': assistant({ context: null, is_ready: false }) });
    says(early, /It is there and not at work yet/);
    assert.ok(!told(early).includes('Send'));
    early.close();
});

test('every tick says what it means, and what taking one away cancels stands there before it is saved', async () => {
    const page = await open('/workforce/assistant', { 'PUT /assistant': assistant() });
    says(page, /Every report and its figures\. It needs this for: Report as a file\./, /Nothing is allowed until you tick it/, /It answers out of records only/, /It approves nothing for you/, /Unread messages 1/);
    saysNot(page, /is cancelled|are cancelled/);
    assert.equal(page.all('input').find((one) => one.props.type === 'checkbox').props.checked, true);
    await page.fill('View reports', false);
    says(page, /It loses at once: View reports/, /View reports: 2 pieces of open work are cancelled\./);
    await submit(page);
    assert.deepEqual(sent(page), [['PUT', '/assistant', { permissions: [] }]]);
    page.close();
});

test('the talk is the one conversation about this employee, and what it offers becomes work only after a press', async () => {
    const page = await open('/workforce/assistant', { 'POST /ai/conversations/ask': answered([{ type: 'paragraph', text: 'My records do not answer this.' }, offer()]), 'POST /employees/12/work': { data: { id: 7, to: '/workforce/work/7?office=21' } } });
    await page.click('What waits for me?');
    assert.deepEqual([sent(page)[0][1], sent(page)[0][2].question, sent(page)[0][2].context.kind, sent(page)[0][2].context.id], ['/ai/conversations/ask', 'What waits for me?', 'workforce_assistant', '40']);
    says(page, /My records do not answer this/, /Can be taken as work/);
    assert.equal(sent(page).length, 1);
    await page.click('Give this as work');
    assert.deepEqual(sent(page)[1], ['POST', '/employees/12/work', { question: 'Compare the freight', offered_in: 91 }]);
    assert.ok(leads(page, '/workforce/work/7?office=21'));
    page.close();

    const no = await open('/workforce/assistant', { 'POST /ai/conversations/ask': answered([offer({ can_make: false, why_not: { en: 'The office is not at work now.', ar: 'لا' } })]) });
    await no.click('What waits for me?');
    says(no, /The office is not at work now/);
    assert.ok(!told(no).includes('Give this as work'));
    no.close();
});

test('where one speaks with an employee it is said what is heard, and that nothing is spoken aloud because there is no voice', async () => {
    const typed = [/Nothing is recorded here\. What you write is all that is read/, /The platform makes no voice, so nothing is spoken aloud/];
    const [talk, meeting70] = [await open('/workforce/assistant'), await open('/workforce/meetings/70')];
    says(talk, ...typed);
    says(meeting70, ...typed);
    talk.close();
    meeting70.close();

    // Where a question can be dictated and the device reads out, both are said, and whose voice it is.
    const recorder = class { static isTypeSupported() { return true; } };
    const page = await open('/workforce/assistant', { '/ai/capabilities': { data: { voice: { input: true, max_seconds: 60 } } } }, { locale: 'ar' });
    Object.assign(window, { MediaRecorder: recorder, speechSynthesis: { getVoices: () => [], cancel() {} }, SpeechSynthesisUtterance: class {} });
    Object.defineProperty(window.navigator, 'mediaDevices', { value: { getUserMedia() {} }, configurable: true });
    try {
        await page.go('/workforce/meetings');
        await page.go('/workforce/assistant');
        says(page, /ما تمليه يُسجَّل حتى تتوقف، ثم يتحول إلى كلمات يمكنك تصحيحها، ولا يُحفظ التسجيل/, /«اقرأ بصوت مسموع» هي صوت جهازك/);
    } finally {
        for (const key of ['MediaRecorder', 'speechSynthesis', 'SpeechSynthesisUtterance']) delete window[key];
        delete window.navigator.mediaDevices;
        page.close();
    }
});

test('whoever may not use the assistant is told so in place of the box to write in', async () => {
    const page = await open('/workforce/assistant', { '/employees/40/talk': talk() }, { permissions: ['workforce.view', 'workforce.use_ai'] });
    says(page, /You do not have the permission to use the assistant/);
    assert.ok(!told(page).includes('Send'));
    page.close();
});

test('where there is work that is not open to the reader the page does not say that there is none', async () => {
    const page = await open('/workforce/employees/12?part=talk', { '/deployments/12': whole(12), '/orders': { data: [], meta: { total: 0 } }, '/employees/12/talk': talk({ doing: [], held_up: [], has_more: ['doing', 'held_up'] }) });
    says(page, /What there is is not open to you\./);
    saysNot(page, /Nothing at the moment/);
    page.close();
});

test('the pages speak Arabic without a word of English of their own', async () => {
    for (const [path, words] of [['/workforce/messages', /نور \(موظف ذكاء اصطناعي\) نيابةً عن قارئ التجربة/], ['/workforce/meetings', /3 أشخاص وموظفا ذكاء اصطناعي/], ['/workforce/meetings/70', /من يفعل ماذا/], ['/workforce/assistant', /يحتاجها من أجل: تقرير في ملف/]]) {
        const page = await open(path, {}, { locale: 'ar' });
        says(page, words);
        saysNot(page, /workforce\.|undefined/);
        page.close();
    }
});

test('the record keeps the order in which things were said and found, and records are pointed to once', () => {
    const minutes = meeting().data.minutes;
    assert.deepEqual(recordOf(minutes).map(({ key }) => key), ['point-13', 'point-14', 'found-d12']);
    assert.deepEqual(refsOf([{ ref: 'result:9' }, { ref: 'result:9' }, { ref: '' }, { ref: 'order:4' }]), [{ kind: 'result', id: 9 }, { kind: 'order', id: 4 }]);
});

test('an employee is spoken with on their page, beside what they do, what holds it up, what came out and what it cost', async () => {
    const at = (more = {}, held = {}) => open('/workforce/employees/12?part=talk', { '/deployments/12': whole(12, more), '/orders': { data: [], meta: { total: 0 } } }, held);
    const page = await at();
    says(page, /I am Nour, an AI employee\. I answer out of my records/, /Works on Cost of the gloves/, /It asks which company you mean/, /Charged: /, /Estimated: /);
    assert.ok(told(page).includes('Give work') && told(page).includes('What did your work cost?'));
    page.close();

    // Without the permission, and with somebody else's assistant, there is no talk to offer.
    for (const other of [await at({}, { permissions: ['workforce.view'] }), await at({ assistant_of: { kind: 'person', id: 9, name: 'Faisal Example' } })]) {
        saysNot(other, /I answer out of my records/);
        assert.ok(!told(other).includes('Talk'));
        other.close();
    }
});
