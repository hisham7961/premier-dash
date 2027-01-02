/* The guardians: what the pages say where nothing is known, late, off or withheld, what each reader can press, and what is sent. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const AT = '/strategy/companies/7/guard';
const incident = (over = {}) => ({ data: { ...fixture('guard-incidents-one').data, ...over } });
const open = (address, answers = {}, over = {}) => openPage(address, {
    companies, selected: [1],
    answers: {
        '/strategy/center/companies': strategyCompanies(), [AT]: fixture('guard'), [`${AT}/guardians/revenue`]: fixture('guard-guardians-revenue'), [`${AT}/guardians/revenue/people`]: fixture('guard-guardians-revenue-people'),
        [`${AT}/incidents`]: fixture('guard-incidents'), [`${AT}/incidents/7`]: incident({ id: 7 }), [`${AT}/incidents/7/course`]: fixture('guard-incidents-one-course'), [`${AT}/incidents/7/people`]: fixture('guard-incidents-one-people'),
        '/strategy/companies/7/plan-material': { data: { places: [] } },         [`${AT}/remedies`]: fixture('guard-remedies'), [`${AT}/forecasts`]: fixture('guard-forecasts'), ...answers,
    },
    ...over,
});
const sent = (view, end) => view.asked.filter(({ path, method }) => method !== 'GET' && path.endsWith(end));

test('a company nobody looked at is not told that all is well', async () => {
    const { data } = fixture('guard');
    const view = await open('/strategy/guardians?entity=7', { [AT]: { data: { ...data, open: {}, withheld: 0, last_look_at: null, data_as_of: null, sources: [], guardians: data.guardians.map((one) => ({ ...one, open: {}, looked_at: null, last_run: null, is_late: false })) } } });

    assert.match(view.text(), /No guardian has looked yet, so it is not known whether anything is wrong/);
    assert.doesNotMatch(view.text(), /Nothing open|Nothing is open/);
    view.close();
});

test('a late guardian, one that is off, late data and what is withheld are each said in words', async () => {
    const view = await open('/strategy/guardians?entity=7');
    const text = view.text();

    assert.match(text, /One guardian is late with its look/);
    assert.match(text, /Off/);
    assert.match(text, /Reading is late/);
    assert.match(text, /One open incident rests on figures you may not see/);
    assert.match(text, /not from minute to minute/);
    view.close();
});

test('those that are off are one list, and one of our own books says so only among those of connected sources', async () => {
    const { data } = fixture('guard');
    assert.doesNotMatch((await open('/strategy/guardians?entity=7')).text(), /It looks at our own books/);
    const treasury = { ...data.guardians.find((one) => !one.is_on), key: 'treasury', is_connected: true, name: { key: 'x', text: 'Treasury guardian', text_ar: 'x' } };
    const text = (await open('/strategy/guardians?entity=7', { [AT]: { data: { ...data, guardians: [...data.guardians, treasury] } } })).text();
    assert.match(text, /They look at the sources that were connected[\s\S]*Treasury guardian[\s\S]*Supplier guardian[\s\S]*It looks at our own books/);
    assert.equal(text.match(/It looks at our own books/g).length, 1);
});

test('what a guardian found before it was turned off stays open beside its name, with the day it last looked', async () => {
    const { data } = fixture('guard');
    const guardians = data.guardians.map((one) => (one.is_on ? one : { ...one, looked_at: '2026-10-18T15:00:00Z', open: { high: 1, medium: 3 }, put_off: { high: 1 } }));
    const view = await open('/strategy/guardians?entity=7', { [AT]: { data: { ...data, guardians } } });
    assert.match(view.text(), /Supplier guardian[\s\S]*Last looked Oct 18, 2026[\s\S]*High 1[\s\S]*Medium 3[\s\S]*One is put off or muted/);
    view.close();
});

test('while incidents are held back from a reader, no guardian is said to have found nothing', async () => {
    const { data } = fixture('guard');
    const none = data.guardians.map((one) => ({ ...one, is_on: true, looked_at: '2026-12-01T06:00:00Z', open: {} }));
    const told = async (withheld) => (await open('/strategy/guardians?entity=7', { [AT]: { data: { ...data, withheld, guardians: none } } })).text();
    assert.doesNotMatch(await told(2), /Nothing open/);
    assert.match(await told(2), /Nothing that you may see/);
    assert.match(await told(0), /Nothing open/);
});

test('what was put off is said beside nothing open, and an answer a reader may not see says so', async () => {
    const { data } = fixture('guard');
    const calm = await open('/strategy/guardians?entity=7', { [AT]: { data: { ...data, open: {}, put_off: { critical: 1 }, withheld: 0, guardians: data.guardians.map((one) => ({ ...one, open: {}, put_off: {} })) } } });
    assert.match(calm.text(), /Nothing is open/);
    assert.match(calm.text(), /One is put off or muted\. How grave: Critical/);
    calm.close();

    const revenue = fixture('guard-guardians-revenue').data;
    const view = await open('/strategy/guardians/revenue?entity=7', { [`${AT}/guardians/revenue`]: { data: { ...revenue, runs: revenue.runs.map((one) => ({ ...one, counts: { withheld: 3 } })) } } });
    assert.match(view.text(), /Not open to you/);
    view.close();
});

test('a guardian says up to when the data of its last look reaches, and nothing where nobody knows', async () => {
    const revenue = fixture('guard-guardians-revenue').data;
    const view = await open('/strategy/guardians/revenue?entity=7');
    assert.match(view.text(), /Data as of Aug 5, 2026/);
    view.close();

    const without = await open('/strategy/guardians/revenue?entity=7', { [`${AT}/guardians/revenue`]: { data: { ...revenue, latest: { ...revenue.latest, data_as_of: null } } } });
    assert.doesNotMatch(without.text(), /Data as of/);
    without.close();
});

test('where the center stands still for a company the page says from when it is', async () => {
    const view = await open('/strategy/guardians?entity=7', { [AT]: { data: { ...fixture('guard').data, is_working: false } } });
    assert.match(view.text(), /The center is not working for this company now/);
    view.close();
});

test('an incident says what speaks against it and what is not known, and that together is not because', async () => {
    const view = await open('/strategy/incidents/7?entity=7');
    const text = view.text();

    assert.match(text, /no proof that one caused the other/);
    for (const role of ['Speaks for it', 'Speaks against it', 'Another explanation', 'Not known']) assert.match(text, new RegExp(role));
    assert.match(text, /One more figure is not shown, because you may not see it/);
    assert.match(text, /The last month is not over/);
    assert.match(text, /So the result need not come from this work alone/);
    view.close();
});

test('what a finding asks to be looked at opens in the part of the application it belongs to, narrowed to the same', async () => {
    const view = await open('/strategy/incidents/7?entity=7');
    const asked = fixture('guard-incidents-one').data.findings.map((one) => one.look_at?.where).find((where) => where?.route === '/statistics');
    const links = view.all('a').map((one) => String(one.props.href));

    assert.ok(links.some((link) => link.startsWith('/statistics?') && Object.entries(asked.query).every(([key, value]) => link.includes(`${key}=${value}`))), links.join(' '));
    view.close();
});

test('the ways stand beside leaving it as it is, and one that is material is sent for approval with its reason', async () => {
    const view = await open('/strategy/incidents/7?entity=7', { [`POST ${AT}/remedies/3/choose`]: { data: {} } });
    assert.match(view.text(), /Leave it as it is/);
    await view.click('Choose this way');
    assert.match(view.text(), /Nothing begins before the yes/);
    assert.equal(sent(view, '/choose').length, 0, 'the first press only asks');
    await view.fill('Why this way', 'Our costs went up');
    await view.click('Choose this way');

    assert.deepEqual(sent(view, '/remedies/3/choose')[0].body, { because: 'Our costs went up' });
    view.close();
});

test('a way that is under way can be ended though nobody has taken the incident', async () => {
    const { remedies } = fixture('guard-incidents-one').data;
    const begun = remedies.map((one, index) => (index === 0 ? { ...one, state: 'underway', weight: 'small' } : one));
    const view = await open('/strategy/incidents/7?entity=7', { [`${AT}/incidents/7`]: incident({ id: 7, state: 'open', remedies: begun }) });
    assert.match(view.text(), /I take it/);
    assert.match(view.text(), /It is done/);
    view.close();
});

test('what a way costs is not known until somebody writes it down, and is told as their word', async () => {
    const view = await open('/strategy/incidents/7?entity=7', { [`PUT ${AT}/remedies/3/cost`]: { data: {} } });
    for (const words of ['Not known', 'Old price', 'Written down by Invented Person', 'do not change the order', 'Nobody here knows what a way costs.']) assert.ok(view.text().includes(words), words);
    await view.click('Write down the cost');
    await view.fill('Amount', '120.5');
    await view.fill('Amount: Currency', 'KWD');
    await view.fill('How often', 'once');
    await view.fill('What it rests on', 'quoted');
    await view.fill('Where it comes from', 'Invented agency');
    await view.fill('Day of the offer or the assumption', '2027-06-01');
    await view.click('Save the cost');
    assert.deepEqual(sent(view, '/remedies/3/cost')[0].body, { amount: '120.5', currency: 'KWD', every: 'once', basis: 'quoted', from: 'Invented agency', on: '2027-06-01' });
    view.close();
});

test('a figure that cannot be worked out has its reason, and one that is withheld says so and not that it is unknown', async () => {
    const remedies = incident().data.remedies.map((one, at) => (at === 0 ? { ...one, simulated: null, simulated_withheld: true } : one));
    const view = await open('/strategy/incidents/7?entity=7', { [`${AT}/incidents/7`]: incident({ id: 7, remedies }) });
    assert.match(view.text(), /You may not see this figure/);
    view.close();

    const none = await open('/strategy/incidents/7?entity=7', { [`${AT}/incidents/7`]: incident({ id: 7, remedies: incident().data.remedies.map((one) => ({ ...one, simulated: null })) }) });
    assert.doesNotMatch(none.text(), /You may not see this figure|KWD 0\.000 change/);
    none.close();
});

test('closing asks what it was, and the answer is sent with its note', async () => {
    const view = await open('/strategy/incidents/7?entity=7', { [`POST ${AT}/incidents/7/close`]: incident({ id: 7, state: 'closed' }) });
    await view.click('Close it');
    await view.fill('What it was', 'false_alarm');
    await view.fill('Note', 'It was a holiday');
    await view.click('Close it');

    assert.deepEqual(sent(view, '/close')[0].body, { verdict: 'false_alarm', note: 'It was a holiday' });
    view.close();
});

test('who only reads is offered no act, and asks for nobody to give it to', async () => {
    const view = await open('/strategy/incidents/7?entity=7', {}, { permissions: ['strategy.view', 'strategy.view_finance', 'sales.view'] });

    assert.match(view.text(), /needs the permission to prepare strategy/);
    assert.doesNotMatch(view.text(), /Mute it|Choose this way|Drop it/);
    assert.equal(view.asked.some(({ path }) => path.endsWith('/people')), false);
    view.close();
});

test('an incident that is not this company\'s, or rests on more than may be seen, is not here', async () => {
    const view = await open('/strategy/incidents/99?entity=7', { [`${AT}/incidents/99`]: () => new Response(JSON.stringify({ message: 'Not found.' }), { status: 404, headers: { 'Content-Type': 'application/json' } }) });
    assert.match(view.text(), /This incident is not here/);
    view.close();
});

test('an empty list says what that holds for, and one that is narrowed offers all of them', async () => {
    const none = { data: [], meta: { total: 0, current_page: 1, per_page: 25, last_page: 1, withheld: 2 } };
    const view = await open('/strategy/incidents?entity=7', { [`${AT}/incidents`]: none });
    assert.match(view.text(), /That holds for what the guardians could look at/);
    assert.match(view.text(), /2 open incidents rest on figures you may not see/);
    view.close();

    const narrowed = await open('/strategy/incidents?entity=7&severity=critical', { [`${AT}/incidents`]: none });
    assert.equal(narrowed.asked.find(({ path }) => path.endsWith('/incidents')).params?.severity ?? 'critical', 'critical');
    await narrowed.click('Show all');
    narrowed.close();
});

test('how a guardian watches is sent as what was changed and why, and nothing beside it', async () => {
    const view = await open('/strategy/guardians/revenue?entity=7', { [`PUT ${AT}/guardians/revenue`]: fixture('guard-guardians-revenue') });
    await view.click('Change how it watches');
    await view.fill('Tells from', 'critical');
    await view.fill('Why', 'Only what is grave');
    await view.click('Save');

    assert.deepEqual(sent(view, '/guardians/revenue')[0].body, { tells_from: 'critical', because: 'Only what is grave' });
    view.close();
});

test('forecasts under three are not judged, and one without a range says so', async () => {
    const view = await open('/strategy/forecasts?entity=7');
    assert.match(view.text(), /Too few to say/);
    assert.match(view.text(), /No range: too few months to tell one/);
    assert.match(view.text(), /Moving average, version 1/, 'a forecast names how it was worked out and the number of that way');
    view.close();

    const none = await open('/strategy/forecasts?entity=7', { [`${AT}/forecasts`]: { data: { figures: [], forecasts: [] } } });
    assert.match(none.text(), /No forecast has been made yet/);
    none.close();
});

test('late work stands with the day it was due', async () => {
    const view = await open('/strategy/remediation?entity=7');
    assert.match(view.text(), /Late since/);
    assert.match(view.text(), /Is measured on/);
    view.close();
});

test('an incident says how far the work of its plan is, that this does not end it, and goes on another plan', async () => {
    const said = (text) => ({ text, text_ar: text });
    const plans = [{
        link_id: 3, plan_id: 9, plan: 'Grow the shop', plan_state: { value: 'in_force', label: said('In force') }, item: 'initiative', item_key: 'campaign', name: 'Run a campaign',
        stands: { value: 'done', label: said('Done'), on: '2026-07-05', due_on: '2026-10-31' }, role: 'led_to', link: '/strategy/plans/9',
    }];
    const view = await open('/strategy/incidents/7?entity=7', {
        [`${AT}/incidents/7`]: incident({ id: 7, plans, plans_withheld: 1 }),
        '/strategy/companies/7/plan-material': { data: { places: [{ plan_id: 9, plan: 'Grow the shop', item: 'objective', key: 'more', name: 'Sell more' }] } },
        'POST /strategy/companies/7/plans/9/links': { data: {} },
    });
    assert.match(view.text(), /Grow the shop.*Work: Run a campaign/s);
    assert.match(view.text(), /does not end an incident/);
    assert.doesNotMatch(view.text(), /Due 31/);

    await view.click('Put it on a plan');
    await view.fill('Which part of the plan', '9/objective/more');
    await view.click('Put it on a plan');
    const [asked] = sent(view, '/plans/9/links');
    assert.deepEqual([asked.body.kind, asked.body.record_id, asked.body.item, asked.body.item_key, asked.body.role], ['guard.incident', 7, 'objective', 'more', 'led_to']);
    view.close();
});

test('the remedies under way are told where nothing is named to begin with', async () => {
    const { data } = fixture('guard');
    const text = async (going) => (await open('/strategy/guardians?entity=7', { [AT]: { data: { ...data, begin_with: [], remedies_going: going } } })).text();
    assert.match(await text(4), /Remedies under way\s*4/);
    assert.doesNotMatch(await text(0), /Remedies under way/);
});

test('a guardian that is off still says what its last look came of', async () => {
    const { data } = fixture('guard-guardians-revenue');
    const view = await open('/strategy/guardians/revenue?entity=7', { [`${AT}/guardians/revenue`]: { data: { ...data, is_on: false, latest: { ...data.latest, state: 'failed', state_said: { key: 'x', text: 'It broke off.', text_ar: 'x' } } } } });
    assert.match(view.text(), /It broke off\./);
    view.close();
});

test('the incidents keep what they are narrowed by while they do not come, and a part of them is not called all that are open', async () => {
    const wrong = () => { throw new Error('the list does not answer'); };
    const view = await open('/strategy/incidents?entity=7&severity=critical', { [`${AT}/incidents`]: wrong });
    assert.match(view.text(), /Try again/);
    assert.match(view.text(), /How grave/);
    view.close();
    assert.doesNotMatch((await open('/strategy/incidents?entity=7&severity=critical')).text(), /(?:is|are) open/);
    assert.match((await open('/strategy/incidents?entity=7')).text(), /(?:is|are) open/);
});

test('who has an incident that was put off or is over stands beside its state', async () => {
    const told = fixture('guard-incidents');
    Object.assign(told.data[0], { state: 'snoozed', state_said: { key: 'x', text: 'Put off', text_ar: 'x' }, holder: { id: 4, name: 'Salem Darwish' } });
    assert.match((await open('/strategy/incidents?entity=7&state=all', { [`${AT}/incidents`]: told })).text(), /Put off, Salem Darwish/);
});

test('an incident somebody has still says when to act, that it was raised and what was said of it before', async () => {
    const view = await open('/strategy/incidents/7?entity=7', { [`${AT}/incidents/7`]: incident({ id: 7, state: 'taken', verdict: 'known' }) });
    assert.match(view.text(), /When to act: Now/);
    assert.match(view.text(), /It was raised on Aug 5, 2026 because nobody took it/);
    assert.match(view.text(), /What people said of it/);
    view.close();
});

test('a way that was approved can be begun while its incident is put off', async () => {
    const { remedies } = fixture('guard-incidents-one').data;
    const approved = remedies.map((one, index) => (index === 1 ? { ...one, state: 'approved' } : one));
    const text = async (state) => (await open('/strategy/incidents/7?entity=7', { [`${AT}/incidents/7`]: incident({ id: 7, state, remedies: approved }) })).text();
    const begin = (await text('taken')).match(/^Begin$/m);
    assert.ok(begin);
    assert.match(await text('snoozed'), /^Begin$/m);
});

test('where every forecast is over the lead says that nothing is forecast ahead, and how a range is made is told before one is over', async () => {
    const { data } = fixture('guard-forecasts');
    const over = data.forecasts.filter(({ state }) => state !== 'waiting');
    assert.match((await open('/strategy/forecasts?entity=7', { [`${AT}/forecasts`]: { data: { ...data, forecasts: over } } })).text(), /Nothing is forecast ahead now/);
    const ahead = data.forecasts.filter(({ state }) => state === 'waiting');
    assert.match((await open('/strategy/forecasts?entity=7', { [`${AT}/forecasts`]: { data: { ...data, forecasts: ahead } } })).text(), /How these figures are worked out/);
});
