/* The strategy adviser and the workspace: what is said of its state, who can act on it, and what goes to the server. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const { default: AskPanel } = await import('../../../components/AskPanel.vue');

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const AT = '/strategy/companies/7/officer';
const officer = (over = {}) => ({ data: { ...fixture('officer').data, ...over } });
const workspace = (over = {}) => ({ data: { ...fixture('officer-workspace').data, ...over } });
const none = { administer: false, pause: false, resume: false, stop: false, propose: false, answer_steps: false };
const open = (path, answers = {}, over = {}) => openPage(path, {
    companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }], selected: [1],
    answers: {
        '/strategy/center/companies': strategyCompanies(), [AT]: officer(), [`${AT}/runs`]: fixture('officer-runs'), [`${AT}/runs/30`]: fixture('officer-runs-one'),
        [`${AT}/mandates`]: fixture('officer-mandates'), [`${AT}/people`]: fixture('officer-people'), [`${AT}/workspace`]: workspace(),
        '/ai/conversations': fixture('conversations'), '/ai/conversations/7001': fixture('conversation'), '/ai/capabilities': { data: {} },
        '/ai/status': { data: { ready: true, blockers: [] } }, ...answers,
    },
    ...over,
});
const missing = () => new Response(JSON.stringify({ message: 'Not found.' }), { status: 404, headers: { 'Content-Type': 'application/json' } });
const OFFICER = '/strategy/officer?entity=7';
const WORKSPACE = '/strategy/workspace?entity=7';
const waitFor = async (met) => { for (let turn = 0; turn < 500 && !met(); turn += 1) await new Promise((resolve) => setTimeout(resolve, 1)); assert.ok(met()); };
const sent = (view, end) => view.asked.filter(({ path, method }) => method !== 'GET' && path.endsWith(end)).map(({ body }) => body);

test('it says how it stands, what asks first, what was not possible and why, and holds back what is not theirs', async () => {
    const view = await open(OFFICER);
    const text = view.text();

    for (const words of [
        /It is working/, /Asks before it goes on[\s\S]*Looking for companies and brands/, /The books of one company behind it have not been read/,
        /Something went wrong\. It is tried again/, /Tried 3 times/, /rests on records that are not open to you/, /Pieces of work begun: 7/,
    ]) assert.match(text, words);
    view.close();
});

test('what it does alone, prepares and never does stand apart, and what is only not in the mandate is not called forbidden', async () => {
    const view = await open(OFFICER);
    const text = view.text();
    const at = (words) => { const place = text.indexOf(words); assert.ok(place >= 0, words); return place; };

    assert.ok(at('Does by itself') < at('Prepares, and a person decides') && at('Prepares, and a person decides') < at('Never does'));
    assert.ok(at('No mandate can allow this.') < at('Change anything in Odoo'));
    assert.ok(at('Not in the mandate of this company') < text.indexOf('Tasks in this platform', at('Not in the mandate of this company')));
    assert.ok(at('Prepares, and a person decides') < at('Changing a price') && at('Changing a price') < at('Never does'));
    view.close();
});

test('it is paused and stopped with the reason, and a stop is asked about once more', async () => {
    const view = await open(OFFICER, { [`POST ${AT}/pause`]: officer(), [`POST ${AT}/stop`]: officer() });

    await view.click('Pause');
    await view.fill('Last day of the pause', '2026-12-31');
    await view.fill('Reason', 'Year end');
    await view.click('Pause');
    assert.deepEqual(sent(view, '/pause'), [{ until: '2026-12-31', because: 'Year end' }]);

    await view.click('Stop');
    assert.match(view.text(), /its mandate ends\. It begins again only with a new mandate/);
    assert.equal(sent(view, '/stop').length, 0);
    await view.click('Stop');
    assert.equal(sent(view, '/stop').length, 1);
    view.close();
});

test('paused it can only be let go on or stopped, and the pause says since when, until when and by whom', async () => {
    const pause = { since: '2026-12-21T10:00:00+03:00', until: null, by: 'Noura Al Sabah', because: 'Stocktaking' };
    const view = await open(OFFICER, { [AT]: officer({ state: 'paused', pause, may: { ...fixture('officer').data.may, resume: true } }) });
    const labels = view.all('button').map((one) => one.text().trim());

    assert.match(view.text(), /Until somebody lets it go on[\s\S]*Noura Al Sabah[\s\S]*Stocktaking/);
    assert.ok(labels.includes('Let it go on') && !labels.includes('Pause'));
    view.close();
});

test('stopped it has no mandate, and the usual one is not said to hold', async () => {
    const view = await open(OFFICER, { [AT]: officer({ state: 'stopped', mandate: null, is_usual: true, proposed: null }), [`${AT}/mandates`]: { data: [] } });

    assert.match(view.text(), /It has no mandate since it was stopped/);
    assert.doesNotMatch(view.text(), /the usual one holds|Pieces of work a day, at most/);
    view.close();
});

test('a mandate is approved by the fingerprint of what was read, and refused only with a reason', async () => {
    const view = await open(OFFICER, { [`POST ${AT}/mandates/5/approve`]: { data: {} }, [`POST ${AT}/mandates/5/refuse`]: { data: {} } });
    assert.match(view.text(), /A new mandate waits for approval[\s\S]*Asks before each time: Public research, Tasks in this platform/);

    await view.click('Refuse');
    await view.click('Refuse');
    assert.equal(sent(view, '/refuse').length, 0);
    await view.fill('Reason', 'Too much at once');
    await view.click('Refuse');
    assert.deepEqual(sent(view, '/refuse'), [{ note: 'Too much at once', digest: 'c'.repeat(64) }]);

    await view.click('Approve');
    await view.click('Approve');
    assert.deepEqual(sent(view, '/approve'), [{ digest: 'c'.repeat(64) }]);
    view.close();
});

test('a new mandate opens on what holds now and names every duty and every limit', async () => {
    const view = await open(OFFICER, { [AT]: officer({ proposed: null }), [`POST ${AT}/mandates`]: { data: {} } });
    const { terms } = fixture('officer').data;

    await view.click('Write a new mandate');
    await view.fill('Tasks in this platform', 'alone');
    await view.fill('Tasks it may open a day, at most', '5');
    await view.fill('Reason', 'It may open tasks');
    await view.click('Ask for approval');
    assert.deepEqual(sent(view, '/mandates'), [{
        duties: { ...terms.duties, local_tasks: 'alone' }, limits: { ...terms.limits, tasks_a_day: 5 }, quiet: { from: '20:00', to: '07:00' },
        hears: [3, 5], responsible_id: 3, until: '2027-12-31', because: 'It may open tasks',
    }]);
    view.close();
});

test('a piece of work that asks first is answered with yes or no, by whoever may', async () => {
    const view = await open(OFFICER, { [`POST ${AT}/steps/18/answer`]: { data: {} } });
    await view.click('Leave it out: Looking for companies and brands');
    assert.deepEqual(sent(view, '/steps/18/answer'), [{ yes: false }]);
    view.close();

    const reader = await open(OFFICER, { [AT]: officer({ proposed: null, may: none }) });
    const labels = reader.all('button').map((one) => one.text().trim());
    for (const act of ['Go ahead', 'Leave it out', 'Pause', 'Stop', 'Write a new mandate']) assert.ok(!labels.includes(act), act);
    assert.match(reader.text(), /Whoever administers the center for this company can set another one/);
    reader.close();
});

test('where it never worked and nobody set a mandate it says both, and shows no day', async () => {
    const view = await open(OFFICER, { [AT]: officer({ state: 'never_worked', today: null, mandate: null, is_usual: true, proposed: null }) });

    assert.match(view.text(), /It has not worked for this company yet[\s\S]*Nobody has set a mandate[\s\S]*Nothing yet\./);
    assert.doesNotMatch(view.text(), /Earlier days|It is working/);
    view.close();
});

test('its days come as many at a time as the server gives', async () => {
    const runs = fixture('officer-runs');
    const view = await open(OFFICER, { [`${AT}/runs`]: ({ query }) => ({ ...runs, meta: { ...runs.meta, total: 60, last_page: 6, per_page: Number(query.get('per_page')) } }) });
    const size = view.all('select').findLast((one) => one.options.length === 3);
    assert.deepEqual(size.options.map((one) => one.text()), ['10', '25', '50']);
    view.close();
});

test('another day opens from its address, and one that is not there says so', async () => {
    const view = await open(`${OFFICER}&run=30`);
    assert.match(view.text(), /What it did on Dec 21, 2026[\s\S]*Pieces of work begun: 25/);
    view.close();

    const gone = await open(`${OFFICER}&run=99`, { [`${AT}/runs/99`]: missing });
    assert.match(gone.text(), /That day is not on record for this company/);
    gone.close();
});

test('a question of the workspace names the company and whose records are read, whatever was chosen elsewhere', async () => {
    const view = await open(WORKSPACE, {
        [`${AT}/workspace`]: workspace({ in_view: { entities: [7], companies: [1, 4] } }),
        'POST /ai/conversations/ask': { data: { conversation: { id: 7001 }, question: { role: 'user', state: 'answered', content: 'x', blocks: [], sources: [] }, message: { id: 9, role: 'assistant', state: 'answered', blocks: [{ type: 'paragraph', text: 'One plan is behind.' }], sources: [] } } },
    });
    await view.click('Which goals of our plan are behind, and why?');

    assert.deepEqual(sent(view, '/ai/conversations/ask'), [{
        context: { kind: 'strategy_company', id: '7' }, entities: [7], companies: [1, 4], question: 'Which goals of our plan are behind, and why?',
    }]);
    assert.match(view.text(), /One plan is behind/);
    assert.equal(view.where().query.conversation, '7001');
    assert.ok(view.asked.some(({ path, query }) => path === '/ai/conversations' && String(query?.about ?? query?.get?.('about')) === 'strategy_company:7'));
    view.close();
});

test('without a model it says why, what is open all the same, and lets nothing be asked', async () => {
    const view = await open(WORKSPACE, { [`${AT}/workspace`]: workspace({ may_ask: false, why_not: { key: 'not_set_up', en: 'No model is approved.', ar: 'لا يوجد نموذج معتمد.' } }) });

    assert.match(view.text(), /Nothing can be asked now[\s\S]*No model is approved\.[\s\S]*Control tower/);
    assert.ok(view.all('textarea').every((one) => one.props.disabled !== undefined && one.props.disabled !== false));
    view.close();
});

test('an earlier answer marks what kind of statement a line is, and what it offers is made only when pressed', async () => {
    const view = await open(`${WORKSPACE}&conversation=7001`, {
        'POST /strategy/companies/7/decisions': { data: { id: 12 } }, '/strategy/companies/7/decisions/12': missing, '/strategy/companies/7/board-material': missing, '/strategy/companies/7/decisions/people': missing,
    });
    const marks = view.all('span').filter((one) => String(one.props.class).startsWith('chip ')).map((one) => one.text().trim());

    for (const kind of ['Draft', 'Suggestion', 'Approved decision']) assert.ok(marks.includes(kind), kind);
    assert.equal(sent(view, '/decisions').length, 0);
    await view.click('Create the draft');
    assert.deepEqual(sent(view, '/decisions'), [{ kind: 'other', language: 'en', question: 'Move the spring campaign?', why: 'Two competitors begin in March.', offered_in: 2 }]);
    assert.equal(view.where().path, '/strategy/decisions/12');

    // Whoever comes back to the answer finds the draft it made, and does not make another.
    await view.go(`${WORKSPACE}&conversation=7001`);
    assert.doesNotMatch(view.text(), /Create the draft/);
    assert.ok(view.all('a').some((one) => one.props.href === '/strategy/decisions/12?entity=7' && one.text().includes('Open the draft')));
    assert.equal(sent(view, '/decisions').length, 1);
    view.close();
});

test('whoever leaves while a draft is being made finds it under way, then finds the draft', async () => {
    let made = null;
    const view = await open(`${WORKSPACE}&conversation=7001`, {
        'POST /strategy/companies/7/decisions': () => new Promise((resolve) => { made = () => resolve({ data: { id: 12 } }); }),
    });
    const button = () => view.all('button').find((one) => one.text().includes('Create the draft'));
    const pressed = view.click('Create the draft');
    await view.leave(OFFICER);
    await view.leave(`${WORKSPACE}&conversation=7001`);
    await waitFor(() => button() !== undefined);
    assert.equal(button().props['aria-busy'], 'true');

    made();
    await pressed;
    assert.equal(sent(view, '/decisions').length, 1);
    assert.equal(view.where().path, '/strategy/workspace');
    assert.ok(view.all('a').some((one) => one.props.href === '/strategy/decisions/12?entity=7' && one.text().includes('Open the draft')));
    view.close();
});

test('an answer that knows its draft leads there, also after the page was loaded again', async () => {
    const talk = structuredClone(fixture('conversation'));
    Object.assign(talk.data.messages[1].blocks.find(({ type }) => type === 'offer'), { made: '/strategy/decisions/12?entity=7' });
    const view = await open(`${WORKSPACE}&conversation=7001`, { '/ai/conversations/7001': talk });

    assert.doesNotMatch(view.text(), /Create the draft/);
    assert.ok(view.all('a').some((one) => one.props.href === '/strategy/decisions/12?entity=7' && one.text().includes('Open the draft')));
    view.close();
});

test('a draft made from the panel takes nobody away from the page they went to meanwhile', async () => {
    let made = null;
    const [, answered] = fixture('conversation').data.messages;
    const view = await open(OFFICER, {
        'POST /ai/conversations/ask': { data: { conversation: { id: 7001 }, question: { id: 8, role: 'user', state: 'answered', content: 'Move it?', blocks: [], sources: [] }, message: answered } },
        'POST /strategy/companies/7/decisions': () => new Promise((resolve) => { made = () => resolve({ data: { id: 12 } }); }),
    }, { beside: AskPanel });
    await view.openPanel({ kind: 'strategy_company', id: '7', label: 'Gulf Harbour' });
    const field = view.all('textarea').at(-1);
    field.value = 'Move it?';
    await view.fire(field, 'input');
    await view.fire(view.all('form').at(-1), 'submit');

    const pressed = view.click('Create the draft');
    await waitFor(() => made !== null);
    await view.leave(WORKSPACE);
    made();
    await pressed;
    assert.equal(view.where().path, '/strategy/workspace');
    assert.ok(view.all('a').some((one) => one.props.href === '/strategy/decisions/12?entity=7' && one.text().includes('Open the draft')));
    view.close();
});

test('a mandate that was refused says by whom and why, and is not told as approved', async () => {
    const { data } = fixture('officer-mandates');
    const refused = { ...data[0], id: 90, state: { ...data[0].state, key: 'refused', en: 'Refused', ar: 'مرفوض' }, decided_by: 'Noura Invented', decided_at: '2027-02-10T08:00:00+00:00', refused_because: 'Too much at once' };
    const view = await open(`${OFFICER}&mandate=90`, { [`${AT}/mandates`]: { data: [refused] } });

    assert.match(view.text(), /Refused by[\s\S]*Noura Invented[\s\S]*Why it was refused[\s\S]*Too much at once/);
    view.close();
});

test('the main assistant leads to the workspace with the same conversation', async () => {
    const view = await open('/assistant', { '/ai/conversations': fixture('conversations') });
    await view.fire(view.all('a').find((one) => one.text().includes('What waits for a decision')), 'click');

    assert.ok(view.all('a').some((one) => String(one.props.href).endsWith('/strategy/workspace?entity=7&conversation=7001')));
    view.close();
});

test('in Arabic no figure drifts', async () => {
    for (const path of [OFFICER, `${WORKSPACE}&conversation=7001`]) {
        const view = await open(path, {}, { locale: 'ar' });
        assert.deepEqual(view.driftingFigures(), []);
        view.close();
    }
});
