/*
 * The way to connect a system and everything about one that is connected, opened with answers the server gave for an
 * invented shop in each state an account can be in (`testing/enterpriseConnect.json`).
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { daysOfHole, partsOf, rhythm, rhythms, rightBody } from '../../../lib/enterprise/connecting.js';

const TOLD = JSON.parse(readFileSync(new URL('../../../testing/enterpriseConnect.json', import.meta.url), 'utf8'));
const at = '/enterprise/companies/7/';
const ALL = Object.fromEntries(Object.entries(TOLD).filter(([key]) => /^[a-z]/.test(key) && key !== 'view').map(([key, answer]) => [at + key.split('?')[0], answer]));
const HERE = '/enterprise/integrations';
const open = (path, answers = {}, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter({ sources: { 7: 2 } }), ...ALL, ...answers }, ...rest });
const read = (page) => plain(page.text());
const ACCOUNTS = Object.fromEntries(TOLD.accounts.data.map(({ id, name }) => [name, id]));
const account = (name, over = {}) => ({ data: { ...TOLD[`accounts/${ACCOUNTS[name]}`].data, ...over } });
/** The codes of the server have words, and none of them is ever read by a person. */
const CODES = /\b(needs_authority|not_read|kept_aside|fixture_tested|blocked_external|given_up|look_at_the_run|renew_the_right|field_missing|unknown_word|state_paused|enterprise\.center)\b/;

test('days and rhythms are said as a person would', () => {
    const parts = partsOf({ from: '2026-12-01T00:00:00Z', to: '2026-12-10T23:59:59Z', holes: [{ from: '2026-12-03T00:00:00Z', to: '2026-12-04T23:59:59Z' }] });
    assert.deepEqual(parts.map(({ isHole }) => isHole), [false, true, false]);
    assert.ok(parts.every(({ share }) => share > 0));
    // A gap of an hour in two years is still seen.
    assert.ok(partsOf({ from: '2024-12-01T00:00:00Z', to: '2026-12-10T00:00:00Z', holes: [{ from: '2025-12-03T00:00:00Z', to: '2025-12-03T01:00:00Z' }] })[1].share >= 0.01);
    assert.deepEqual(partsOf({ from: null, to: null, holes: [] }), []);
    const word = (key, { from, to }) => [key, from, to].filter(Boolean).join(' ');
    assert.equal(daysOfHole({ from: '2026-12-03T06:00:00Z', to: '2026-12-03T09:00:00Z' }, word, 'en').split(' ')[0], 'reading.missingDay');
    // A day is one of the source: these are three in New York, whatever clock the business keeps.
    assert.equal(daysOfHole({ from: '2026-12-02T05:00:00Z', to: '2026-12-05T04:59:59Z', first_day: '2026-12-02', last_day: '2026-12-04' }, word, 'en'), 'reading.missingDays Dec 2, 2026 Dec 4, 2026');
    const tn = (key, count, { n }) => `${key.split('.').at(-1)} ${n}`;
    assert.deepEqual([10, 60, 180, 1440, 90].map((minutes) => rhythm(minutes, tn, 'en')), ['everyMinutes 10', 'everyHours 1', 'everyHours 3', 'everyDays 1', 'everyMinutes 90']);
    // No rhythm is offered that the provider would refuse, and the one it has is always among them.
    assert.deepEqual(rhythms({ least_minutes: 360, usual_minutes: 720, most_minutes: 1440 }, 500), [360, 500, 720, 1440]);
    assert.deepEqual(rightBody({ token: 'till-7-key', spare: '', ends_at: null }), { secrets: { token: 'till-7-key' } });
});

test('the catalogue tells of each provider what it tells, what it asks and how far it is proven, in both languages', async () => {
    const page = await open(`${HERE}/catalogue`);
    const said = read(page);
    for (const text of ['Shopify', 'A key of an app of yours', 'Tried on invented answers', 'Known, not built yet', 'Shops and marketplaces', 'Written connectors']) assert.match(said, new RegExp(text), text);
    assert.doesNotMatch(said, CODES);
    await page.close();
    const arabic = await open(`${HERE}/catalogue?area=technology`, {}, { locale: 'ar' });
    assert.match(read(arabic), /جُرّب على إجابات مُختلقة|جُرِّب|مُختلقة/);
    assert.doesNotMatch(read(arabic), /Shopify/);
    await arabic.close();
});

test('what a provider asks is told in its own words, and the way begins with a name', async () => {
    let sent = null;
    const page = await open(`${HERE}/catalogue/shape_shop`, { [`POST ${at}accounts`]: ({ body }) => { sent = body; return account('Described'); }, [`${at}connectors/shape_shop`]: TOLD['connectors/shape_shop'] });
    const said = read(page);
    for (const text of ['Settings, Apps, a private app with the two rights that read', 'read_orders', 'Anything that writes, changes or pays', 'Cost of goods', '60 days', 'Asking costs nothing']) assert.ok(said.includes(text), text);
    await page.fill('Name of the account', 'Avenues till');
    await page.fill('Name of the shop', 'my-shop');
    await page.fire(page.all('form')[0], 'submit');
    assert.deepEqual(sent, { provider: 'shape_shop', name: 'Avenues till', settings: { shop: 'my-shop' } });
    assert.equal(page.where().fullPath, `${HERE}/accounts/${ACCOUNTS.Described}/connect?entity=7&back=${HERE}/catalogue/shape_shop?entity=7`);
    await page.close();
});

test('whoever may not connect reads what there is and is offered nothing', async () => {
    const id = ACCOUNTS['Avenues store'];
    const seen = Object.fromEntries(Object.entries(TOLD).filter(([key]) => key.startsWith('VIEWER ')).map(([key, answer]) => [at + key.slice(7).split('?')[0], answer]));
    const page = await open(`${HERE}/accounts/${id}`, seen, { permissions: ['enterprise.view'] });
    const said = read(page);
    assert.match(said, /Reads with gaps/);
    assert.match(said, /Days are missing/);
    for (const act of ['Disconnect', 'Pause', 'Read now', 'Choose', 'Change the right', 'Take back', 'More']) assert.doesNotMatch(said, new RegExp(`\\b${act}\\b`), act);
    await page.close();
    const provider = await open(`${HERE}/catalogue/shape_shop`, {}, { permissions: ['enterprise.view'] });
    assert.match(read(provider), /Accounts are opened by whoever may connect systems/);
    await provider.close();
});

for (const [name, says, acts] of [
    ['Draft', 'Not known yet', ['Go on with connecting']], ['Avenues store', 'Read the missing days', ['Read what is missing', 'Pause']], ['Paused', 'Not being read', ['Go on']], ['Failing', 'Failing', ['Disconnect']],
    ['Needs authority', 'Give the right to read again', ['Renew the right']], ['Stopped', 'Decide that reading goes on', ['Stop reading']], ['Left', 'Disconnected', ['At the provider']],
]) {
    test(`an account that is "${name}" says how it does and the one next step`, async () => {
        for (const locale of ['en', 'ar']) {
            const page = await open(`${HERE}/accounts/${ACCOUNTS[name]}`, {}, { locale });
            // What ends an account stands with what is rarely done, behind one button that names it.
            if (acts.some((act) => ['Pause', 'Disconnect', 'Stop reading'].includes(act)) && locale === 'en') await page.click(`More: ${name}`);
            const said = read(page);
            assert.doesNotMatch(said, CODES);
            if (locale === 'en') [says, ...acts].forEach((text) => assert.ok(said.includes(text), `${name}: ${text}\n${said.slice(0, 1500)}`));
            await page.close();
        }
    });
}

test('what is handed out whole each time is said to be all there is, on the page of an account and of a source', async () => {
    const [account, source] = [`${HERE}/accounts/${ACCOUNTS['Ends soon']}`, `${HERE}/sources/12`];
    for (const [path, locale, all, nothing] of [[account, 'en', 'Everything there is was read.', 'Nothing was read whole yet'], [source, 'en', 'Everything there is was read.', 'Nothing was read whole yet'], [account, 'ar', 'قُرئ كل ما هو موجود.', 'لم يُقرأ شيء كاملاً بعد']]) {
        const page = await open(path, {}, { locale });
        const said = read(page);
        assert.ok(said.includes(all), `${path}: ${said.slice(0, 900)}`);
        // Of its orders beside it nothing was read yet, and that is said once.
        assert.equal(said.split(nothing).length, 2, path);
        await page.close();
    }
});

test('the first and the last day of a source are those of its own clock', async () => {
    const streams = structuredClone(TOLD['sources/12/streams']);
    Object.assign(streams.data[0].coverage, { state: { code: 'whole', en: 'Complete', ar: 'مكتمل' }, from: '2026-12-01T05:00:00Z', to: '2026-12-23T04:59:59Z', first_day: '2026-12-01', last_day: '2026-12-22' });
    const page = await open(`${HERE}/sources/12`, { [`${at}sources/12/streams`]: streams });
    assert.match(read(page), /Dec 1, 2026\s*Dec 22, 2026/);
    await page.close();
});

test('an account whose sources belong to other companies is not told as never read', async () => {
    const id = ACCOUNTS['Ends soon'];
    const health = structuredClone(TOLD[`accounts/${id}/health`]);
    Object.assign(health.data, { why: { code: 'not_here', en: 'No source of this account belongs to this company.', ar: 'لا مصدر من هذا الحساب ينتمي إلى هذه الشركة.' }, next: null });
    Object.assign(health.data.evidence, { whole_at: null, is_elsewhere: true });
    const page = await open(`${HERE}/accounts/${id}`, { [`${at}accounts/${id}/health`]: health });
    assert.match(read(page), /No source of this account belongs to this company/);
    assert.doesNotMatch(read(page), /Last reading that came to its end/);
    await page.close();
});

test('a right that ends within a week is seen before it does', async () => {
    const page = await open(`${HERE}/accounts/${ACCOUNTS['Ends soon']}`);
    assert.match(read(page), /ends within a week/);
    assert.match(read(page), /Dec 28, 2026/);
    await page.close();
});

test('the days that are missing are asked for as they stand', async () => {
    let sent = null;
    const id = ACCOUNTS['Avenues store'];
    const page = await open(`${HERE}/accounts/${id}`, { [`POST ${at}sources/1/streams/orders/runs`]: ({ body }) => { sent = body; return { data: TOLD['runs?account=1']?.data[0] ?? {} }; } });
    await page.click('Read what is missing: Orders of a store');
    await page.click('Read what is missing', { nth: -1 });
    assert.deepEqual(sent, { mode: 'backfill', from: '2026-12-02', to: '2026-12-05' });
    await page.close();
});

test('what its connector does not tell any more can be turned off, and nothing else is asked about it', async () => {
    let sent = null;
    const [one, ...others] = TOLD['sources/1/streams'].data;
    const gone = { ...TOLD['sources/1/streams'], data: [{ ...one, offers: null, every_minutes: null, may: ['choose'] }, ...others] };
    const page = await open(`${HERE}/accounts/${ACCOUNTS['Avenues store']}`, { [`${at}sources/1/streams`]: gone, [`PUT ${at}sources/1/streams/orders`]: ({ body }) => { sent = body; return { data: one }; } });
    assert.match(read(page), /Orders of a store/);
    // Nobody knows how often it was read, so no rhythm is told of it.
    assert.equal(page.all('li').find((row) => row.text().includes('Orders of a store')).text().includes('Every'), false);
    await page.click('Do not read it any more: Orders of a store');
    assert.match(read(page), /Its connector does not tell this any more\. What was read stays\./);
    await page.click('Do not read it any more');
    assert.deepEqual(sent, { is_on: false, every_minutes: null, from_day: null });
    page.close();
});

test('the readings of an account name whoever asked, and the words nobody described yet', async () => {
    const [run] = TOLD['runs?account=1'].data;
    const told = { ...run, asked_by: { id: 5, name: 'Example Reader' }, unknown: { words: { 'status: held_back': 3, 'kind: gift': 1 }, left: [] } };
    const page = await open(`${HERE}/accounts/${ACCOUNTS['Avenues store']}?part=runs`, { [`${at}runs`]: { ...TOLD['runs?account=1'], data: [told, { ...run, id: 99 }] } });
    assert.match(read(page), /Example Reader/);
    assert.equal(read(page).split('status: held_back, kind: gift').length, 2);
    page.close();
});

test('a row that was not taken in is told in words and can be left out with a reason', async () => {
    let sent = null;
    const id = ACCOUNTS['Avenues store'];
    const row = TOLD['refused-rows?account=1&state=open'].data[0];
    const page = await open(`${HERE}/accounts/${id}?part=refused`, { [`POST ${at}refused-rows/${row.id}/give-up`]: ({ body }) => { sent = body; return { data: row }; } });
    assert.match(read(page), /Total: Something it cannot do without is not told/);
    assert.doesNotMatch(read(page), CODES);
    await page.click(`Leave out: ${row.key}`);
    await page.fill('Why', 'An order of the staff');
    await page.click('Leave out', { nth: -1 });
    assert.deepEqual(sent, { why: 'An order of the staff' });
    await page.close();
});

test('every step of connecting says what is proven, and the key that is typed is sent once and shown nowhere', async () => {
    const id = ACCOUNTS.Described;
    let sent = null;
    const page = await open(`${HERE}/accounts/${id}/connect`, { [`PUT ${at}accounts/${id}/secrets`]: ({ body }) => { sent = body; return account('Right given'); } });
    const said = read(page);
    for (const text of ['It is described. Nothing was asked of the provider yet.', 'never shown again', 'You can leave this page at any time', 'read_orders']) assert.ok(said.includes(text), text);
    await page.fill('Access token', 'till-7-key');
    await page.fire(page.all('form')[0], 'submit');
    assert.deepEqual(sent, { secrets: { token: 'till-7-key' }, lock_version: account('Described').data.lock_version });
    assert.doesNotMatch(read(page), /till-7-key/);
    await page.close();
});

test('a page that was read is shown before anything is switched on', async () => {
    const id = ACCOUNTS['Whose is said'];
    const tried = TOLD[`POST accounts/${ACCOUNTS.Tried}/test`];
    let proof = null;
    const page = await open(`${HERE}/accounts/${id}/connect`, { [`POST ${at}accounts/${id}/test`]: tried, [`POST ${at}accounts/${id}/proof`]: ({ body }) => { proof = body; return tried; } });
    await page.fire(page.all('form')[0], 'submit');
    assert.match(read(page), /Total/);
    await page.click('This is right');
    assert.deepEqual(proof, { change: tried.change, is_trial: false });
    await page.close();
});

test('a source that looks like one that is connected already is asked about by its name', async () => {
    const id = ACCOUNTS['Looked into'];
    const [source] = TOLD[`accounts/${id}`].data.sources;
    const sent = [];
    const page = await open(`${HERE}/accounts/${id}/connect`, { [`PUT ${at}sources/${source.id}/company`]: ({ body }) => {
        sent.push(body);
        if (body.is_another) return { data: { ...source, state: 'given', company: { id: 7, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة' } } };

        return new Response(JSON.stringify({ error: 'x', problems: ['looks_like_one'], details: [{ code: 'looks_like_one', en: 'It looks like one that is read already.', ar: 'يشبه ما يُقرأ.' }], sources: [{ id: 1, name: 'Avenues store' }] }), { status: 422 });
    } });
    await page.click('Say whose');
    await page.click('Say whose', { nth: -1 });
    assert.match(read(page), /It looks like one that is read already/);
    assert.match(read(page), /Looks like: Avenues store/);
    assert.equal(sent[0].is_another, false);
    await page.close();
});

test('a source that was read before goes on from there when a person says that it is the same', async () => {
    const id = ACCOUNTS['Looked into'];
    const [source] = TOLD[`accounts/${id}`].data.sources;
    const sent = [];
    const page = await open(`${HERE}/accounts/${id}/connect`, { [`PUT ${at}sources/${source.id}/company`]: ({ body }) => {
        sent.push(body);
        if (body.goes_on_from) return { data: { ...source, state: 'given', company: { id: 7, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة' } } };

        return new Response(JSON.stringify({ error: 'x', problems: ['was_read_before'], details: [{ code: 'was_read_before', en: 'A source like this one was read before.', ar: 'قُرئ مصدر كهذا من قبل.' }], sources: [{ id: 31, name: 'Avenues store', ended_at: '2026-11-30T09:00:00Z' }] }), { status: 422 });
    } });
    await page.click('Say whose');
    await page.click('Say whose', { nth: -1 });
    assert.match(read(page), /It is Avenues store, read until Nov 30, 2026/);
    await page.fill('Is it one that was read before', '31');
    await page.click('Say whose', { nth: -1 });
    assert.deepEqual([sent[1].goes_on_from, sent[1].is_another, 'before' in sent[1]], [31, false, false]);
    await page.close();
});

test('what the page of a provider sends back goes to the account it was asked for, and stays in no address', async () => {
    let sent = null;
    const id = ACCOUNTS['Right given'];
    const page = await open(`/enterprise/connect/back?state=7.${id}.abc&code=once-only`, { [`PUT ${at}accounts/${id}/consent`]: ({ body }) => { sent = body; return account('Right given'); } });
    assert.deepEqual(sent, { state: `7.${id}.abc`, code: 'once-only' });
    assert.doesNotMatch(read(page), /once-only/);
    await page.close();
    const cut = await open('/enterprise/connect/back?code=once-only');
    assert.match(read(cut), /This address is not whole/);
    await cut.close();
});

test('a stop names what it stops, asks for a reason, and says before it is lifted what is behind', async () => {
    const [stop] = TOLD['reading-stops'].data;
    const sent = [];
    const page = await open('/enterprise/settings/stops', {
        [`${at}reading-stops/${stop.id}/look`]: { data: [{ key: 'rights_over', count: 1, look: true, label: 'The right of 1 account has ended.', label_ar: 'انتهى حق حساب واحد.' }, { key: 'laid_aside', count: 0, look: false, label: 'None', label_ar: 'لا شيء' }] },
        [`POST ${at}reading-stops/${stop.id}/end`]: ({ body }) => { sent.push(body); return { data: stop }; },
    });
    assert.match(read(page), /Stopped\s*One account/);
    await page.click('Let it go on: Stopped');
    assert.match(read(page), /The right of 1 account has ended/);
    await page.fill('Why', 'The count is over');
    await page.click('Let it go on', { nth: -1 });
    assert.deepEqual(sent, [{ why: 'The count is over' }]);
    await page.close();
});

test('a stop can be about one area, and one that stands is named by it', async () => {
    const [stop] = TOLD['reading-stops'].data;
    const [shops] = TOLD['reading-stops'].areas;
    const page = await open('/enterprise/settings/stops', {
        [`${at}reading-stops`]: { ...TOLD['reading-stops'], data: [{ ...stop, scope: { code: 'area', en: 'One area', ar: 'مجال واحد' }, account: null, area: shops }] },
    });
    assert.match(read(page), /Shops and marketplaces\s*One area/);
    await page.close();
});

test('servers, the time things are kept and the holders of rights are told with who decided', async () => {
    const hosts = await open(`${HERE}/hosts`);
    assert.match(read(hosts), /prices\.own\.example/);
    assert.match(read(hosts), /Waits for a second person/);
    await hosts.close();
    const keeping = await open('/enterprise/settings/keeping');
    assert.match(read(keeping), /Without an end/);
    await keeping.close();
    const holders = await open('/enterprise/settings/holders');
    assert.match(read(holders), /They hold every right/);
    assert.doesNotMatch(read(holders), CODES);
    await holders.close();
    const settings = await open('/enterprise/settings');
    for (const text of ['Stop reading', 'How long it is kept', 'Who holds which right']) assert.ok(read(settings).includes(text), text);
    await settings.close();
});

test('an account of another company is not there, and a source out of one says whose right it is not', async () => {
    const gone = () => new Response(JSON.stringify({ error: 'not_found', message: 'That does not exist.', message_ar: 'هذا غير موجود.' }), { status: 404 });
    const page = await open(`${HERE}/accounts/99`, { [`${at}accounts/99`]: gone, [`${at}accounts/99/life`]: gone, [`${at}accounts/99/health`]: gone });
    assert.match(read(page), /not here|does not exist|Not found|not there/i);
    await page.close();
    const source = Object.keys(TOLD).find((key) => /^sources\/\d+$/.test(key));
    const other = await open(`${HERE}/${source}`, { [`${at}runs`]: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } }, [`${at}refused-rows`]: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } } });
    assert.match(read(other), /an account that another company holds/);
    await other.close();
});

test('the whole way is one list of steps with names, and whoever goes it by keyboard lands on the step that comes', async () => {
    const [id, after] = [ACCOUNTS['Whose is said'], ACCOUNTS['Right given']];
    let isDone = false;
    // The same account before and after it was looked into, as the server tells it.
    const told = (part) => () => ({ data: { ...TOLD[`accounts/${isDone ? id : after}${part}`].data, ...(part === '' ? { id: after } : {}) } });
    const page = await open(`${HERE}/accounts/${after}/connect`, { [`${at}accounts/${after}`]: told(''), [`${at}accounts/${after}/life`]: told('/life'), [`POST ${at}accounts/${after}/sources`]: () => { isDone = true; return account('Whose is said'); } });
    const steps = page.all('li').filter(({ props }) => String(props.class ?? '').includes('step'));
    assert.equal(steps.length, 7);
    assert.deepEqual(steps.map(({ props }) => props['aria-current'] ?? null), [null, null, 'step', null, null, null, null]);
    assert.ok(steps.every((step) => step.all('h3').length === 1));
    await page.click('Ask the provider');
    assert.equal(page.all('li').filter(({ props }) => props['aria-current'] === 'step').length, 1);
    assert.match(read(page), /Read one page/);
    // What is asked for is read out under the name of its step.
    const groups = page.all('div').filter(({ props }) => props.role === 'group');
    assert.ok(groups.length > 0 && groups.every(({ props }) => page.all('h3').some((head) => head.props.id === props['aria-labelledby'])));
    // Every field has a name that is read out, and every button says what it does.
    for (const button of page.all('button')) assert.notEqual((button.props['aria-label'] ?? button.text()).trim(), '');
    await page.close();
});

test('the page of an account asks about a storage the provider named, in both languages', async () => {
    const id = TOLD.accounts.data[0].id;
    const told = TOLD[`accounts/${id}/life`];
    const host = 'invented-reports.example.com';
    const life = { data: { ...told.data, may: [...told.data.may, 'decide_storage'], storages: [{ id: 3, host, state: 'asked', says: 'Waits', says_ar: 'ينتظر', seen_at: '2026-12-22T08:00:00Z', decided_by: null, decided_at: null }] } };

    for (const locale of ['en', 'ar']) {
        const page = await open(`${HERE}/accounts/${id}`, { [`${at}accounts/${id}/life`]: life }, { locale });
        assert.ok(read(page).includes(host), locale);
        await page.close();
    }
});

const nobodyKnows = (over = {}) => ({
    id: 31, source: 4, dataset: 'orders', kind: 'state', field: 'state', word: 'SENT!', since: '2026-12-23', may_be: 'shipped', choices: ['placed', 'shipped'], can_be_taken: true,
    says: { en: '“SENT!” was never seen in “State” before. It is kept, and no figure guesses what it means.', ar: 'لم ترد «SENT!» من قبل.' }, dataset_title: { en: 'Orders of a store', ar: 'طلبات المتجر' },
    meanings: [{ value: 'placed', title: { en: 'Placed', ar: 'مسجّل' } }, { value: 'shipped', title: { en: 'Shipped', ar: 'مشحون' } }], ...over,
});

test('a word a source uses and nobody described is told, and what it means goes into the next version', async () => {
    const id = ACCOUNTS['Avenues store'];
    const sent = [];
    const page = await open(`${HERE}/accounts/${id}`, {
        [`${at}accounts/${id}`]: account('Avenues store', { origin: 'written' }), [`${at}accounts/${id}/words`]: { data: [nobodyKnows()] },
        [`POST ${at}accounts/${id}/words/31`]: ({ body }) => { sent.push(body); return { data: { proposal: 9, connector: 'own7_shop', lock_version: 1 } }; },
        [`${at}builder/proposals/9`]: { data: null }, [`${at}builder/beginnings`]: { data: [] },
    });
    for (const words of ['What nobody has described', 'SENT!', 'Orders of a store', 'the next version of the connector reads it']) assert.ok(read(page).includes(words), words);
    await page.click('Say what it means: SENT!');
    // What is nearly the same word is offered and not taken: a person looks at it.
    assert.match(read(page), /Look whether it is meant/);
    await page.click('Take it into the next version');
    assert.deepEqual(sent, [{ means: 'shipped' }]);
    assert.equal(page.where().path, '/enterprise/connectors/writing/9');
    page.close();
});

test('of a connector that is shipped nobody here says what a word means, and whoever only reads is not told', async () => {
    const id = ACCOUNTS['Avenues store'];
    const words = { [`${at}accounts/${id}/words`]: { data: [nobodyKnows({ can_be_taken: false })] } };
    const page = await open(`${HERE}/accounts/${id}`, words);
    assert.match(read(page), /needs the file for support/);
    assert.doesNotMatch(read(page), /Say what it means/);
    page.close();
    const reader = await open(`${HERE}/accounts/${id}`, words, { permissions: ['enterprise.view'] });
    assert.doesNotMatch(read(reader), /What nobody has described/);
    reader.close();
});

test('whoever administers the platform stops a provider for every company, and lets it go on', async () => {
    const sent = [];
    const everywhere = [{ scope: { code: 'provider', en: 'One provider', ar: 'مزود واحد' }, provider: 'shape_shop', since: '2026-12-23T12:02:00Z', until: null }];
    const told = { [`${at}reading-stops`]: { ...TOLD['reading-stops'], data: [], everywhere } };
    const center = '/enterprise/center/reading-stops';
    const page = await open('/enterprise/settings/stops', {
        ...told, [`PUT ${center}`]: ({ body }) => { sent.push(['PUT', body]); return { data: [] }; }, [`DELETE ${center}`]: ({ body }) => { sent.push(['DELETE', body]); return { data: [] }; },
    });
    await page.click('Stop for every company');
    assert.match(read(page), /for every company there is and every one that comes/);
    await page.fill('What', 'provider');
    await page.fill('Which', 'shape_shop');
    await page.fill('Why', 'Its answers are wrong');
    await page.click('Stop for every company');
    // The provider is called by the name it has among the accounts of this company.
    await page.click(`Let it go on: ${TOLD.accounts.data.find(({ provider }) => provider.key === 'shape_shop').provider.name}`);
    await page.click('Let it go on');
    assert.deepEqual(sent, [['PUT', { provider: 'shape_shop', why: 'Its answers are wrong' }], ['DELETE', { provider: 'shape_shop' }]]);
    page.close();
    // Whoever only connects a company stops its own and reads who can end the other.
    const connects = await open('/enterprise/settings/stops', told, { permissions: ['enterprise.view', 'enterprise.connect'] });
    assert.match(read(connects), /Whoever administers the platform lets it go on/);
    for (const act of ['Stop for every company', 'Let it go on']) assert.ok(!connects.all('button').some((one) => one.text().includes(act)), act);
    connects.close();
});

test('how long something is kept is sent as it was typed, so that the server refuses what is no number', async () => {
    const sent = [];
    const page = await open('/enterprise/settings/keeping', { [`PUT ${at}keeping/orders`]: ({ body }) => { sent.push(body); return { data: TOLD.keeping.data[0] }; } });
    for (const days of ['365', '365.5', '1e', '']) {
        await page.click('Change: Orders of a store');
        await page.fill('Days', days);
        await page.fill('Why', 'As agreed');
        await page.click('Save');
    }
    assert.deepEqual(sent.map((one) => one.days), [365, 365.5, '1e', null]);
    page.close();
});

test('an account nothing waits for still says since when it does not answer and until when it rests', async () => {
    const id = ACCOUNTS['Ends soon'];
    const health = structuredClone(TOLD[`accounts/${id}/health`]);
    Object.assign(health.data, { why: { code: 'not_here', en: 'No source of this account belongs to this company.', ar: 'لا مصدر من هذا الحساب ينتمي إلى هذه الشركة.' }, next: null });
    Object.assign(health.data.evidence, { whole_at: '2026-12-20T08:00:00Z', failing_since: '2026-12-21T08:00:00Z', resting_until: '2026-12-26T08:00:00Z' });
    const page = await open(`${HERE}/accounts/${id}`, { [`${at}accounts/${id}/health`]: health });
    assert.match(read(page), /Dec 21, 2026/);
    assert.match(read(page), /Dec 26, 2026/);
    await page.close();
});

test('a source whose readings do not come still says that it is held back and why', async () => {
    const source = structuredClone(TOLD['sources/12']);
    Object.assign(source.data, { held_back_at: '2026-12-20T08:00:00Z', held_back_why: 'Two shops of one name are being told apart.', held_back_why_ar: 'يجري التمييز بين متجرين باسم واحد.' });
    const broken = () => new Response('{"message":"broken"}', { status: 500 });
    const page = await open(`${HERE}/sources/12`, { [`${at}sources/12`]: source, [`${at}sources/12/streams`]: broken });
    assert.match(read(page), /Two shops of one name are being told apart/);
    await page.close();
});
