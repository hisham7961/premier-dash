/*
 * Competitors from the list to what came of an answer: what does not compare shows no distance, a forecast,
 * an assumption and a change that was seen are told apart by their words, no intention is claimed, and each
 * reader is shown the acts that are theirs.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const RIGHTS = ['strategy.view', 'strategy.view_sources', 'strategy.manage_watchlists', 'strategy.evaluate_sources', 'strategy.prepare', 'legal.view'];
const AT = '/strategy/companies/7';
const RECORDS = {
    '/rivals': 'rivals', '/rivals/1': 'rivals-one', '/rivals/1/items': 'rivals-one-items', '/rivals/1/items/1': 'rivals-one-items-one', '/rivals/1/sightings': 'rivals-one-sightings', '/rivals/1/evidence': 'rivals-one-evidence',
    '/rival-comparisons': 'rival-comparisons', '/rival-comparisons/series': 'rival-comparisons-series', '/rival-matches': 'rival-matches', '/rival-changes': 'rival-changes', '/rival-changes/16/effect': 'rival-changes-one-effect',
    '/rival-outlooks': 'rival-outlooks', '/rival-outlooks/5/effect': 'rival-outlooks-one-effect', '/rival-responses': 'rival-responses', '/rival-responses/1': 'rival-responses-one',
};
const under = (path) => path.replace(/^(?:(\w+) )?\//, (all, method) => `${method ? `${method} ` : ''}${AT}/`);
const answersOf = (over = {}) => ({
    '/strategy/center/companies': strategyCompanies(),
    ...Object.fromEntries(Object.entries(RECORDS).map(([path, name]) => [`${AT}${path}`, fixture(name)])),
    ...Object.fromEntries(Object.entries(over).map(([path, answer]) => [under(path), answer])),
});
const open = (path, { answers = {}, permissions = RIGHTS, ...over } = {}) => openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}entity=7`, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over,
});
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace(AT, ''), body]);
const refused = (status, code, en) => () => new Response(JSON.stringify({ message: en, message_ar: en, problems: [code], details: [{ code, en, ar: en }] }), { status, headers: { 'Content-Type': 'application/json' } });
const askedOf = (page, path) => page.asked.filter((one) => one.path === `${AT}${path}`).at(-1)?.query;
const PAGES = [
    'competitors', 'competitors/1', ...['items', 'prices', 'offers', 'changes', 'evidence', 'items&item=1'].map((tab) => `competitors/1?tab=${tab}`),
    'comparisons', 'comparisons?offer=offer.shampoo', 'comparisons?view=matches', 'changes', 'changes?view=ahead', 'changes?view=answers', 'changes?change=16', 'changes?outlook=5', 'changes?view=answers&response=1',
];

test('every page is whole in both languages, and no figure drifts in an Arabic sentence', async () => {
    for (const locale of ['en', 'ar']) {
        for (const path of PAGES) {
            const page = await open(path, { locale });
            const text = page.text();
            assert.ok(text.length > 300, path);
            assert.ok(!/strategy\.(?:rivals|fetch|parts)\.|undefined|\[object|\bNaN\b|\{\w+\}/.test(text), `${locale} ${path}: ${text.match(/strategy\.\w+\.\S+|undefined|\[object|NaN|\{\w+\}/)?.[0]}`);
            if (locale === 'ar') assert.deepEqual(page.driftingFigures(), [], path);
            page.close();
        }
    }
});

test('one offer in full: what each side names, and only prices on the basis of ours stand in one line', async () => {
    const page = await open('comparisons?offer=offer.shampoo', { answers: { '/rival-comparisons': fixture('rival-comparisons-one') } });
    const text = page.text();
    for (const words of ['Without sulphate', 'Not named', 'Where one is silent, it is not known whether it has it.', 'Ours comes to 0.800 KWD on the same basis today.', 'Does not compare']) assert.ok(text.includes(words), words);
    assert.equal(askedOf(page, '/rival-comparisons').get('offers[]'), 'offer.shampoo');
    assert.equal(askedOf(page, '/rival-comparisons/series').get('price'), 'list');
    page.close();
});

test('what does not compare shows no distance and says why, and the recorded price stands', async () => {
    const page = await open('comparisons');
    const cell = page.all('div').find((piece) => piece.props.class === 'cell' && piece.text().includes('2.250 KWD')).text();
    assert.match(cell, /The two prices hold in different countries\./);
    assert.ok(!/below ours|above ours|%/.test(cell), cell);
    assert.match(page.text(), /10% below ours[\s\S]*For 100 ml: ours 0\.800 KWD, theirs 0\.720 KWD/);
    assert.ok(page.text().includes('Paid on average'), 'what customers paid stands apart from the stated price');
    page.close();
});

test('the four kinds of what may follow each have their word, and what is known too little about is no forecast', async () => {
    const page = await open('changes?view=ahead');
    const text = page.text();
    for (const words of ['Forecast', 'Observed change', 'Assumption', 'To watch', 'It could also be something else', 'A forecast needs readings from at least 4 months.', 'None of it says what they intend.']) assert.ok(text.includes(words), words);
    assert.equal(page.all('button').filter((button) => button.text() === 'Make it a task').length, 6, 'only what is to be watched');
    page.close();

    const one = await open('changes?outlook=5');
    for (const words of ['Straight-line trend, from 14 months, for 3 months ahead.', 'What was seen says nothing about what they intend.', 'Too few months were tested to give a range.', 'Beside theirs, if the forecast holds']) assert.ok(one.text().includes(words), words);
    one.close();
});

test('doing nothing comes first, and choosing an answer sends what was supposed with the reason', async () => {
    const page = await open('changes?change=16', { answers: { 'POST /rival-responses': fixture('rival-responses-one') } });
    const text = page.text();
    assert.ok(text.indexOf('Do nothing') < text.indexOf('Watch more closely'));
    for (const words of ['Two readings on different days show it. Why they did it was not seen.', 'Speaks against it', 'It worked if', 'No price of ours is changed.', 'The cases are assumptions.', 'Not looked into']) assert.ok(text.includes(words), words);

    await page.fill('Our sales move by', '-15');
    await page.fire(page.all('form')[0], 'submit');
    assert.deepEqual([askedOf(page, '/rival-changes/16/effect').get('suppose[1][volume]'), askedOf(page, '/rival-changes/16/effect').get('suppose[1][price]')], ['-15', '0']);

    await page.click('Choose this');
    await page.fill('Why this one', 'Wait a month');
    await page.fill('Look at it again on', '2027-08-01');
    await page.click('Choose this');
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path, body.change, body.chosen, body.because, body.review_on], ['POST', '/rival-responses', 16, 'do_nothing', 'Wait a month', '2027-08-01']);
    assert.deepEqual(body.suppose, [{ volume: 0, price: 0 }, { volume: -15, price: 0 }]);
    assert.equal(page.where().query.response, '1');
    page.close();
});

test('an answer goes from chosen to carried out to looked at, and what came of it claims no cause', async () => {
    const chosen = fixture('rival-responses-one');
    Object.assign(chosen.data, { state: { value: 'chosen', label: null }, outcome: null, carried_out_on: null, looked_at_on: null, lesson: null });
    const page = await open('changes?view=answers&response=1', { answers: { '/rival-responses/1': chosen, 'PATCH /rival-responses/1': chosen } });
    await page.click('It was carried out');
    await page.fill('On which day', '2027-06-20');
    await page.click('It was carried out');
    assert.deepEqual(sent(page).map(([method, path, body]) => [method, path, body.state, body.on]), [['PATCH', '/rival-responses/1', 'carried_out', '2027-06-20']]);
    page.close();

    const done = await open('changes?view=answers&response=1');
    assert.match(done.text(), /This is what was seen before and after\. It does not show what caused it\./);
    done.close();
});

test('a competitor is named with what is known, and the list keeps to its state, kind and words', async () => {
    const page = await open('competitors?state=suggested&kind=direct', { answers: { 'POST /rivals': fixture('rivals-one') } });
    assert.deepEqual(['state', 'kind'].map((key) => askedOf(page, '/rivals').get(key)), ['suggested', 'direct']);
    await page.click('Name a competitor');
    await page.fill('Name', 'Quay Goods');
    await page.click('Name a competitor');
    const [[, path, body]] = sent(page);
    assert.deepEqual([path, body.name], ['/rivals', 'Quay Goods']);
    assert.equal(page.where().path, '/strategy/competitors/1');
    page.close();
});

test('the tabs of a competitor ask only for their own side, and a price entered by hand names its day', async () => {
    const offers = await open('competitors/1?tab=offers');
    assert.equal(askedOf(offers, '/rivals/1/sightings').get('dimension'), 'marketing');
    assert.ok([...askedOf(offers, '/rivals/1/items').keys()].some((key) => /offer/.test(key)), 'only what is on offer');
    offers.close();

    const page = await open('competitors/1?tab=items&item=1', { answers: { 'POST /rivals/1/items/1/prices': fixture('rivals-one-items-one') } });
    await page.click('Enter a price');
    await page.fill('Price', '1.750');
    await page.fill('Seen on', '2027-06-20');
    await page.click('Enter a price');
    const [[, path, body]] = sent(page);
    assert.deepEqual([path, body.amount, body.currency, body.seen_on], ['/rivals/1/items/1/prices', '1.750', 'KWD', '2027-06-20']);
    page.close();
});

test('two that were laid beside each other are judged by a person, and a refusal says why', async () => {
    const page = await open('comparisons?view=matches', { answers: { 'PUT /rival-matches': fixture('rival-matches') } });
    await page.click('Does not match');
    await page.fill('Reason', 'Another shampoo');
    await page.click('Does not match');
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path, body.verdict, body.because], ['PUT', '/rival-matches', 'refused', 'Another shampoo']);
    page.close();
});

test('a match one side of which has changed since says so and is asked about again', async () => {
    const decided = fixture('rival-matches').data.find((one) => one.look_again);
    const shown = async (one) => {
        const page = await open('comparisons?view=matches', { answers: { '/rival-matches': { ...fixture('rival-matches'), data: [one] } } });
        const text = page.text();
        page.close();

        return text;
    };
    assert.ok((await shown(decided)).includes(decided.look_again.text));
    assert.equal((await shown({ ...decided, look_again: null })).includes(decided.look_again.text), false);
});

test('somebody who may only look is shown no act, and no figure that was withheld', async () => {
    const effect = fixture('rival-changes-one-effect');
    Object.assign(effect.data, { accounts: [], subscriptions: null });
    effect.meta.withheld = true;
    for (const path of ['competitors', 'competitors/1', 'competitors/1?tab=items&item=1', 'competitors/1?tab=evidence', 'comparisons?view=matches', 'changes?view=ahead', 'changes?change=16', 'changes?view=answers&response=1']) {
        const page = await open(path, { permissions: ['strategy.view'], answers: { '/rival-changes/16/effect': effect } });
        const said = page.all('button').map((button) => button.text());
        for (const act of ['Name a competitor', 'Read their pages now', 'Stop following', 'Enter a price', 'Enter what you saw', 'Does not match', 'Make it a task', 'Choose this']) assert.ok(!said.includes(act), `${path}: ${act}`);
        if (path.includes('change=16')) assert.match(page.text(), /Some of these figures are not open to you, and are left out\./);
        page.close();
    }
});

test('nothing on record yet, a competitor that is gone and a server that fails each say so', async () => {
    const none = { data: [], meta: { ...fixture('rivals').meta, total: 0, last_page: 1 } };
    const empty = await open('competitors', { answers: { '/rivals': none } });
    assert.match(empty.text(), /No competitor is on record yet\. Name one, or let the research suggest some\./);
    empty.close();
    const narrowed = await open('competitors?kind=direct', { answers: { '/rivals': none } });
    assert.ok(!narrowed.text().includes('No competitor is on record yet'));
    narrowed.close();
    const gone = await open('competitors/1', { answers: { '/rivals/1': refused(404, 'not_found', 'Not here') } });
    assert.match(gone.text(), /This competitor is not here/);
    gone.close();
    const failed = await open('changes', { answers: { '/rival-changes': refused(500, 'failed', 'It failed') } });
    assert.ok(failed.all('button').some((button) => /again/i.test(button.text())), 'it can be asked for again');
    failed.close();
    const bare = fixture('rival-comparisons');
    bare.data = { ...bare.data, rows: [], rivals: [] };
    Object.assign(bare.meta, { rivals_to_choose: [], offers_to_choose: [] });
    const nobody = await open('comparisons', { answers: { '/rival-comparisons': bare } });
    assert.match(nobody.text(), /No competitor is followed yet\./);
    nobody.close();
});

test('entries that are all no longer seen are said to be hidden, on every side of a competitor', async () => {
    for (const [tab, name] of [['evidence', 'sightings'], ['items', 'items']]) {
        const all = fixture(`rivals-one-${name}`);
        const none = { ...all, data: [], meta: { ...all.meta, total: 0, last_page: 1 } };
        const page = await open(`competitors/1?tab=${tab}`, { answers: { [`/rivals/1/${name}`]: ({ query }) => (query.get('gone') ? all : none) } });
        assert.ok(askedOf(page, `/rivals/1/${name}`).get('gone'), `${tab} asks for what is hidden`);
        assert.match(page.text(), /hidden/, tab);
        assert.ok(!page.text().includes('has been seen yet'), tab);
        page.close();
    }
});

test('what is of before two were joined says so in the list, on the page and by itself', async () => {
    const before = { text: 'Of before they were joined.', text_ar: 'من قبل الضم.' };
    const [list, one, outlook] = ['rivals', 'rivals-one', 'rival-outlooks-one-effect'].map(fixture);
    list.data = [{ ...list.data[0], fit: null, kind: { ...list.data[0].kind, is_said_by_a_person: false, out_of_date: before } }];
    one.data = { ...one.data, fit: null, kind: { ...one.data.kind, is_said_by_a_person: false, out_of_date: before } };
    outlook.data.about = { ...outlook.data.about, out_of_date: before, state: { value: 'replaced', label: { text: 'Replaced', text_ar: 'حلّ محله غيره' } }, settled_on: '2026-10-02' };

    for (const [path, at, answer] of [['competitors', '/rivals', list], ['competitors/1', '/rivals/1', one], ['changes?outlook=5', '/rival-outlooks/5/effect', outlook]]) {
        const page = await open(path, { answers: { [at]: answer } });
        assert.ok(page.text().includes(before.text), path);
        if (path.includes('outlook')) assert.ok(page.text().includes('Replaced. Oct 2, 2026'));
        page.close();
    }
});

test('two answers on a term of their prices are both told, and settled by nobody who did not choose one', async () => {
    const one = fixture('rivals-one');
    one.data = { ...one.data, tax: 'included', shipping: 'unknown', terms: { said_by: 'Huda', said_at: '2026-09-02T09:00:00+00:00', disputed: ['tax'], also_said: [{ tax: 'excluded', shipping: 'unknown', scope: null, by: null, at: '2026-08-20T09:00:00+00:00' }] } };
    const page = await open('competitors/1', { answers: { '/rivals/1': one, 'PATCH /rivals/1': { data: {} } } });
    assert.ok(page.text().includes('Two answers stand against each other: Tax included, Without tax. Delivery not stated.'));
    await page.click('Terms of their prices');
    assert.ok(page.text().includes('What is chosen here settles it.'));
    await page.click('Save');
    assert.deepEqual(sent(page), []);
    page.close();
});

test('every form is whole in both languages', async () => {
    const forms = {
        en: [['competitors', 'Name a competitor'], ['competitors/1', 'Correct the kind'], ['competitors/1', 'Terms of their prices'], ['competitors/1', 'Follow a page'], ['competitors/1', 'Stop reading'], ['competitors/1', 'Stop following'], ['competitors/1?tab=items', 'Enter an item'],
            ['competitors/1?tab=items&item=1', 'Enter a price'], ['competitors/1?tab=items&item=1', 'Lay beside an offer of ours'], ['competitors/1?tab=evidence', 'Enter what you saw'], ['changes?view=ahead', 'Make it a task'], ['changes?change=16', 'Choose this']],
        ar: [['competitors', 'إضافة منافس'], ['competitors/1', 'تصحيح النوع'], ['competitors/1', 'شروط أسعارهم'], ['competitors/1', 'متابعة صفحة'], ['competitors/1', 'إيقاف القراءة'], ['competitors/1', 'إيقاف المتابعة'], ['competitors/1?tab=items', 'إدخال عرض لهم'],
            ['competitors/1?tab=items&item=1', 'إدخال سعر'], ['competitors/1?tab=items&item=1', 'ربطه بأحد عروضنا'], ['competitors/1?tab=evidence', 'إدخال ما رأيته'], ['changes?view=ahead', 'تحويله إلى مهمة'], ['changes?change=16', 'اختيار هذا']],
    };
    for (const [locale, all] of Object.entries(forms)) {
        for (const [path, act] of all) {
            const page = await open(path, { locale });
            await page.click(act);
            const dialog = page.all('div').findLast((piece) => String(piece.props['aria-modal']) === 'true');
            assert.ok(dialog, `${path} ${act}`);
            assert.ok(!/strategy\.|undefined|\{\w+\}/.test(dialog.text()), `${locale} ${act}: ${dialog.text().match(/strategy\.\S+|undefined|\{\w+\}/)?.[0]}`);
            if (locale === 'ar') assert.deepEqual(page.driftingFigures(), [], act);
            page.close();
        }
    }
});

test('what weighed at them stands where the list is narrowed to nobody and where it does not come, and a field that is a page of more says so', async () => {
    const heavy = { ...fixture('rival-changes'), data: fixture('rival-changes').data.filter(({ weight }) => weight.value === 'material').slice(0, 1) };
    const all = fixture('rivals');
    const nobody = { ...all, data: [], meta: { ...all.meta, total: 0 } };
    for (const list of [nobody, () => new Response('{"message":"down"}', { status: 500 })]) {
        const page = await open('competitors?words=nobody', { answers: { '/rivals': list, '/rival-changes': heavy } });
        assert.ok(page.text().includes('What weighed most at them lately'), page.text());
        assert.ok(page.asked.some(({ path }) => path.endsWith('/rival-changes')));
        assert.ok(page.all('a').some(({ props }) => props.href?.includes(`change=${heavy.data[0].id}`)), 'the change itself is one press away');
        page.close();
    }
    const part = await open('competitors', { answers: { '/rivals': { ...all, meta: { ...all.meta, total: 40, pages: 10, last_page: 10 } } } });
    assert.ok(part.text().includes('Here are 4 of 40.'), part.text());
    part.close();
    const whole = await open('competitors');
    assert.doesNotMatch(whole.text(), /Here are/);
    whole.close();
});

test('whom only the research suggested says so beside our offers, and what was paid is said of each offer where it is known of one', async () => {
    const said = fixture('rival-comparisons');
    const compares = said.data.rows[0].cells.find(({ state }) => state === 'compares').party_id;
    const over = { ...said, data: { rivals: said.data.rivals.map((one) => (one.id === compares ? { ...one, state: 'suggested' } : one)), rows: said.data.rows.map((row, at) => (at === 2 ? { ...row, cells: row.cells.map((cell) => ({ ...said.data.rows[1].cells[0], party_id: cell.party_id })) } : row)) } };
    const page = await open('comparisons', { answers: { '/rival-comparisons': over } });
    const cells = page.all('div').filter(({ props }) => props.class === 'cell').map((cell) => cell.text());
    assert.equal(cells.filter((text) => text.includes('Suggested')).length, said.data.rows.slice(0, 2).flatMap(({ cells: some }) => some).filter((cell) => cell.party_id === compares && cell.state !== 'nothing_like_it').length);
    assert.equal(page.text().match(/Paid on average/g).length, 3, 'each offer, the one that is known and the two that are not');
    assert.equal(page.text().match(/Stated /g).length, 3, 'every price of ours has its day');
    page.close();
});

test('the line of what moved says where it holds the latest of more', async () => {
    const some = fixture('rival-changes');
    const page = await open('changes', { answers: { '/rival-changes': { ...some, meta: { ...some.meta, total: 130 } } } });
    assert.ok(page.text().includes(`Changes on record: 130. The latest ${some.data.length} of them are looked at here.`));
    page.close();
    const whole = await open('changes', { answers: { '/rival-changes': { ...some, meta: { ...some.meta, total: some.data.length } } } });
    assert.doesNotMatch(whole.text(), /Changes on record/);
    whole.close();
});
