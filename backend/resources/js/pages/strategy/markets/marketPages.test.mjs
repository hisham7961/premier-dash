/*
 * Markets on the screen: what is not known is never shown as nought, two sources that disagree both stand
 * there, what speaks against a gap is told as plainly as what speaks for it, a yes takes a paper, nothing
 * tried is kept, and each reader is shown the acts that are theirs.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const ALL = ['strategy.view', 'strategy.view_sources', 'strategy.manage_watchlists', 'strategy.evaluate_sources', 'strategy.prepare'];
const AT = '/strategy/companies/7';
const LISTS = ['markets', 'markets/choices', 'markets/places', 'market-papers', 'market-comparison', 'market-entries', 'market-gaps', 'partners'];
const ONES = { '/markets/3': 'markets-one', '/markets/3/facts': 'markets-one-facts', '/markets/3/series': 'markets-one-series', '/markets/3/offers': 'markets-one-offers', '/market-entries/1': 'market-entries-one', '/market-entries/1/versions/1': 'market-entries-one-versions-one', '/market-gaps/2': 'market-gaps-one', '/partners/1': 'partners-one' };
const answersOf = (over = {}) => ({
    '/strategy/center/companies': strategyCompanies(),
    ...Object.fromEntries(LISTS.map((path) => [`${AT}/${path}`, fixture(path.replaceAll('/', '-'))])),
    ...Object.fromEntries(Object.entries(ONES).map(([path, name]) => [`${AT}${path}`, fixture(name)])),
    ...Object.fromEntries(Object.entries(over).map(([path, answer]) => [path.replace(' /', ` ${AT}/`).replace(/^\//, `${AT}/`), answer])),
});
const open = (path, { answers = {}, permissions = ALL, ...over } = {}) => openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}entity=7`, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over,
});
const PAGES = ['expansion', 'expansion/1', 'expansion/1?version=1', 'markets', 'markets/3', 'gaps', 'gaps?gap=2', 'partners', 'partners/1'];

const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace(AT, ''), body]);
const asked = (page, path) => page.asked.filter((one) => one.method === 'GET' && one.path === AT + path);
const refused = (status, code, en) => new Response(JSON.stringify({ message: en, message_ar: en, problems: [code], details: [{ code, en, ar: en }] }), { status, headers: { 'Content-Type': 'application/json' } });
const nothing = { data: [], meta: { total: 0, page: 1, pages: 1 } };
const LEFT_OPEN = /strategy\.(markets|parts)\.|undefined|\[object|NaN|\{\w+\}/;

test('every page says what the server told, in both languages, and leaves no word open', async () => {
    for (const locale of ['en', 'ar']) {
        for (const path of PAGES) {
            const page = await open(path, { locale });
            assert.doesNotMatch(page.text(), LEFT_OPEN, `${path} ${locale}`);
            if (locale === 'ar') assert.deepEqual(page.driftingFigures(), [], path);
        }
    }
});

test('every form can be opened in both languages', async () => {
    const FORMS = [['markets', 'Add a market', 'إضافة سوق'], ['markets/3', 'Change', 'تعديل'], ['markets/3', 'Add what is known', 'إضافة معلومة'], ['markets/3', 'Write something down', 'تسجيل معلومة'], ['markets/3', 'Try a price: Rose cream', 'تجربة سعر: كريم الورد'],
        ['markets/3', 'Write a paper', 'كتابة دراسة'], ['expansion/1', 'Try other numbers', 'تجربة أرقام أخرى'], ['expansion/1', 'Write a new version', 'كتابة نسخة جديدة'], ['expansion', 'Choose markets', 'اختيار الأسواق'],
        ['gaps', 'Add a gap', 'إضافة فجوة'], ['partners', 'Add a business', 'إضافة منشأة'], ['partners/1', 'Change what is known', 'تعديل المعلومات']];
    for (const [path, ...names] of FORMS) {
        for (const [at, locale] of ['en', 'ar'].entries()) {
            const page = await open(path, { locale });
            const before = page.all('form').length;
            await page.click(names[at]);
            assert.ok(page.all('form').length > before, `${path} ${names[at]}`);
            assert.doesNotMatch(page.text(), LEFT_OPEN, `${path} ${names[at]}`);
        }
    }
});

test('without a right to change something no act is offered', async () => {
    const reader = { permissions: ['strategy.view'] };
    for (const [path, acts] of [['markets', ['Add a market', 'Follow', 'Set aside']], ['markets/3', ['Change', 'Add what is known', 'Replace', 'Set aside', 'Write a paper', 'Try a price']], ['expansion/1', ['Try other numbers', 'Write a new version', 'Set aside', 'Give out as a task']],
        ['gaps', ['Add a gap']], ['gaps?gap=2', ['Confirm', 'Set aside']], ['partners/1', ['Confirm', 'Leave out', 'Answer', 'Change what is known']]]) {
        const page = await open(path, reader);
        const buttons = page.all('button').map((one) => one.text().trim());
        for (const act of acts) assert.ok(!buttons.includes(act), `${path}: ${act}`);
    }
});

test('nothing yet, not permitted, and not to be had now each say so', async () => {
    for (const [path, list, words] of [['markets', '/markets', 'No market is followed yet.'], ['gaps', '/market-gaps', 'No gap is known yet.'], ['partners', '/partners', 'Nobody is on the list yet.']]) {
        assert.ok((await open(path, { answers: { [list]: nothing } })).text().includes(words), path);
        assert.ok((await open(`${path}?words=xyz`, { answers: { [list]: nothing } })).text().includes('Show all'), path);
        const failed = await open(path, { answers: { [list]: refused(500, 'failed', 'Down') } });
        assert.ok(failed.text().includes('Try again') && !failed.text().includes(words), path);
        assert.ok(!(await open(path, { answers: { [list]: refused(403, 'forbidden', 'No') } })).text().includes(words), path);
    }
    const none = await open('expansion', { answers: { '/market-comparison': { data: { ...fixture('market-comparison').data, order: [], markets: [] }, meta: { total: 0, shown: 0 } }, '/market-entries': nothing } });
    for (const words of ['There is no market to compare yet.', 'No paper is written yet.']) assert.ok(none.text().includes(words), words);
    for (const [path, answer, words] of [['markets/3', '/markets/3', 'This market is not here'], ['expansion/1', '/market-entries/1', 'This paper is not here'], ['partners/1', '/partners/1', 'This business is not here']]) {
        assert.ok((await open(path, { answers: { [answer]: refused(404, 'missing', 'Not found') } })).text().includes(words), path);
        for (const status of [404, 403, 500]) assert.equal((await open(path, { answers: { [answer]: refused(status, 'missing', 'Not found') } })).all('h1').length, 1, `${path} ${status}: the page is named`);
    }
});

test('a market too little is known of has no score, and nobody looking is not no competition', async () => {
    const text = (await open('expansion')).text();
    for (const words of ['63.6 of 100', 'Too little known', 'Two sources disagree', 'Trade magazine', 'Nobody has looked. This does not mean there is no competition.', 'There is no exchange rate for OMR.', 'It is not a chance of success.']) assert.ok(text.includes(words), words);
    assert.ok(!/(^|\D)0 of 100/.test(text));
});

test('chosen markets are asked for by name, and a filter goes to the server', async () => {
    const page = await open('expansion?among=1,3');
    assert.deepEqual(asked(page, '/market-comparison').at(-1).query.getAll('markets[]'), ['1', '3']);
    await page.fill('For which offer', 'offer:cream');
    assert.equal(asked(page, '/market-comparison').at(-1).query.get('offer'), 'offer:cream');
    const gaps = await open('gaps?of=3');
    assert.equal(asked(gaps, '/market-gaps').at(-1).query.get('market'), '3');
    await gaps.click('Beard oil');
    assert.deepEqual([gaps.where().query.gap, gaps.where().query.of], ['2', '3'], 'a gap opens over the list it was found in');
    const partners = await open('partners?works_in=OM');
    assert.equal(asked(partners, '/partners').at(-1).query.get('country'), 'OM');
});

test('a suggested market is followed at once and set aside only with a reason', async () => {
    const one = fixture('markets-one');
    // The answer is that of any market: the page reads its list again.
    const page = await open('markets', { answers: { 'POST /markets/4/decision': one } });
    await page.click('Follow: United Arab Emirates');
    await page.click('Set aside: United Arab Emirates');
    await page.click('Set aside');
    assert.equal(sent(page).length, 1, 'nothing is sent without a reason');
    await page.fill('Reason', 'Too far for now');
    await page.click('Set aside');
    assert.deepEqual(sent(page), [['POST', '/markets/4/decision', { decision: 'followed' }], ['POST', '/markets/4/decision', { decision: 'set_aside', because: 'Too far for now' }]]);
});

test('two sources that disagree both stand there, and a line that goes on is called an estimate', async () => {
    const text = (await open('markets/3')).text();
    for (const words of ['Two sources disagree', '7.2%', '9%', 'Trade magazine', 'Dashed years are estimated here and come from no source.', 'Not read yet', 'The law of the place allows it.']) assert.ok(text.includes(words), words);
});

test('a number that is pressed is read in full, with its source, its evidence and its years', async () => {
    const page = await open('markets/3');
    const other = fixture('markets-one').data.numbers.find((one) => !one.sources_disagree);
    await page.click(page.all('button').map((one) => one.getAttribute('aria-label') ?? '').find((name) => name.startsWith(`${other.measure.label.text}, `)));
    assert.equal(asked(page, '/markets/3/series').at(-1).query.get('measure'), other.measure.value, 'its years are asked for');
    assert.ok(page.text().includes(other.facts[0].source_name ?? other.facts[0].entered_by));
    await page.click(`What it rests on: ${other.measure.label.text}`);
    assert.equal(asked(page, `/markets/3/facts/${other.facts[0].id}/evidence`).length, 1);
});

test('a number is written down with its source, and official numbers are only asked for', async () => {
    const page = await open('markets/3', { answers: { 'POST /markets/3/facts': { data: fixture('markets-one-facts').data[0] }, 'POST /markets/3/reading': fixture('markets-one') } });
    await page.click('Read official numbers');
    await page.click('Add what is known');
    for (const [label, value] of [['What is measured', 'population'], ['Number', '4800000'], ['How it is known', 'observed'], ['Source', 'Yearbook'], ['Seen on', '2026-12-01']]) await page.fill(label, value);
    await page.click('Add');
    const [reading, fact] = sent(page);
    assert.deepEqual(reading, ['POST', '/markets/3/reading', {}]);
    assert.equal(fact[1], '/markets/3/facts');
    for (const [key, value] of Object.entries({ measure: 'population', basis: 'observed', source_name: 'Yearbook', seen_on: '2026-12-01' })) assert.equal(fact[2][key], value, key);
    assert.equal(Number(fact[2].value), 4800000);
});

test('a price that was tried shows what is left, and says that it is not kept', async () => {
    const page = await open('markets/3', { answers: { 'POST /markets/3/offers/offer:cream/margins': fixture('markets-one-margins'), 'POST /markets/3/margins': fixture('markets-one-margins') } });
    assert.ok(!page.text().includes('This was only tried and is not kept.'));
    await page.click('Try a price: Rose cream');
    await page.click('Add a cost');
    for (const [label, value] of [['Cost', 'Made and sent'], ['Amount', '3.100'], ['How it is known', 'assumed']]) await page.fill(label, value);
    await page.click('Work it out');
    assert.equal(sent(page).length, 1);
    assert.ok(page.text().includes('This was only tried and is not kept.'));
});

test('what could be sold elsewhere is a range with what it supposes, and what is not known says why', async () => {
    const page = await open('markets/3', { answers: { '/markets/3/stock': fixture('markets-one-stock') } });
    assert.equal(asked(page, '/markets/3/stock').length, 0, 'the warehouse is looked into when somebody asks');
    await page.click('Look into the warehouse: Rose cream');
    const text = page.text();
    for (const words of ['Could be sold elsewhere', '350', '430', 'What this supposes', 'Home takes 100 Units', 'The purchase orders of this company have not been read from Odoo yet.', 'In the words of the company profile.']) assert.ok(text.includes(words), words);
});

test('the stock of an offer says which source was not read lately, and how many of its products were looked at', async () => {
    const [one] = fixture('markets-one-stock').data;
    const [book] = one.books;
    const sources = book.sources.map((source) => (source.source === 'sales_lines' ? { ...source, is_old: true, read_at: '2027-02-15T06:00:00+00:00' } : source));
    const page = await open('markets/3', { answers: { '/markets/3/stock': { data: [{ ...one, looked_at: 100, in_all: 105, books: [{ ...book, sources }] }] } } });
    await page.click('Look into the warehouse: Rose cream');
    const text = page.text();
    for (const words of ['Stock: read from Odoo on', 'Sales orders: last read on', 'not lately', '100 of the 105 products']) assert.ok(text.includes(words), words);
    assert.ok(!text.includes('Purchase orders: '), 'what was never read has no day');
});

test('a paper says first what is in its way, cannot be made ready with that, and an earlier version stays as it was', async () => {
    const page = await open('expansion/1', { answers: { 'POST /market-entries/1/tasks': fixture('market-entries-one'), 'POST /market-entries/1/decision': fixture('market-entries-one') } });
    const text = page.text();
    assert.ok(text.indexOf('Has to be settled first') < text.indexOf('What it comes to'));
    for (const words of ['Not settled yet: Customs.', 'If it goes worse', 'Not available', 'approves nothing', 'Assumed', 'None named']) assert.ok(text.includes(words), words);
    assert.ok(!page.all('button').some((one) => one.text().includes('Make it ready')));
    await page.click('Give out as a task: Banking');
    await page.fill('What has to be done', 'Ask two banks');
    await page.click('Open the task');
    const [[, path, body]] = sent(page);
    assert.deepEqual([path, body.ask, body.detail], ['/market-entries/1/tasks', 'banking', 'Ask two banks']);

    const past = await open('expansion/1?version=1');
    assert.ok(past.text().includes('As it was written then.'));
    assert.equal(asked(past, '/market-entries/1/versions/1').length, 1);
    assert.ok(!past.text().includes('Has to be settled first'));

    const paper = fixture('market-entries-one').data;
    const free = await open('expansion/1', { answers: { '/market-entries/1': { data: { ...paper, holds_back: paper.holds_back.filter((one) => !one.is_in_the_way) } }, 'POST /market-entries/1/decision': { data: paper } } });
    await free.click('Make it ready');
    await free.click('Make it ready');
    assert.deepEqual(sent(free), [['POST', '/market-entries/1/decision', { decision: 'ready', on_version: paper.version }]]);
});

test('other numbers are worked out beside the paper and forgotten, and a refusal is told in its own words', async () => {
    const page = await open('expansion/1', { answers: { 'POST /market-entries/trial': fixture('market-entries-trial'), 'POST /market-entries/1/versions': refused(409, 'stale', 'Somebody else wrote a version in the meantime.') } });
    await page.click('Try other numbers');
    await page.click('Work it out');
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path], ['POST', '/market-entries/trial']);
    assert.equal(body.plan.lines.length, fixture('market-entries-one').data.newest.plan.lines.length);
    assert.ok(page.text().includes('Only tried, and not kept.'));
    await page.click('Write a new version');
    await page.click('Keep the version');
    const revised = sent(page).at(-1)[2];
    assert.equal(revised.written_on_version, 2);
    assert.deepEqual(revised.asks.find(({ key }) => key === 'customs'), { key: 'customs', state: 'open', note: 'Which heading the cream falls under' });
    assert.ok(page.text().includes('Somebody else wrote a version in the meantime.'));
});

test('what speaks against a gap stands beside what speaks for it, and a decision needs its reason', async () => {
    const page = await open('gaps?gap=2', { answers: { 'POST /market-gaps/2/decision': fixture('market-gaps-one') } });
    const text = page.text();
    for (const words of ['What is asked for', 'What is offered already', 'What we could offer', 'What speaks against it', 'That people ask for it does not say that they would pay for it.', 'Confidence: medium']) assert.ok(text.includes(words), words);
    await page.click('Confirm');
    await page.click('Set aside');
    await page.fill('Reason', 'Not our trade');
    await page.click('Set aside');
    assert.deepEqual(sent(page).map(([, , body]) => body), [{ decision: 'confirmed' }, { decision: 'set_aside', because: 'Not our trade' }]);
    const gap = fixture('market-gaps-one').data;
    assert.ok((await open('gaps?gap=2', { answers: { '/market-gaps/2': { data: { ...gap, against: [] } } } })).text().includes('That is no sign that nothing does.'));
});

test('a yes that has run out is not shown as one, a point that takes a paper says so, and nobody can be contacted', async () => {
    const page = await open('partners/1', { answers: { 'PUT /partners/1/checks/terms': fixture('partners-one'), 'POST /partners/1/decision': fixture('partners-one') } });
    const text = page.text();
    for (const words of ['Has run out', '3 of 10 points are settled.', 'Takes a paper or a public register to be answered with yes.', 'They work for a competitor as well.', 'Nothing is sent from here.']) assert.ok(text.includes(words), words);
    assert.ok(!page.all('a').some((one) => /^(mailto|tel):/.test(one.attributes?.().href ?? one.getAttribute?.('href') ?? '')));
    await page.click('Answer: Its terms are known');
    await page.fill('Answer', 'no');
    await page.click('Save the answer');
    await page.click('Leave out');
    await page.fill('Reason', 'Works for a rival');
    await page.click('Leave out');
    const [[method, path, answer], [, , decision]] = sent(page);
    assert.deepEqual([method, path, answer.answer], ['PUT', '/partners/1/checks/terms', 'no']);
    assert.deepEqual(decision, { decision: 'exclude', because: 'Works for a rival' });
});

test('a paper that was called ready says what holds it back now, and the law is told of every market', async () => {
    const [first, ...others] = fixture('market-entries').data;
    const said = { text: 'Something in the compliance center blocks it in Oman.', text_ar: 'يوجد في مركز الامتثال ما يمنع ذلك في عُمان.' };
    const held = { ...first, state: { value: 'ready', label: { text: 'Ready', text_ar: 'جاهزة' } }, in_the_way: [{ what: 'law_blocks_it', said, is_in_the_way: true }] };
    const page = await open('expansion', { answers: { '/market-entries': { ...fixture('market-entries'), data: [held, ...others] } } });
    for (const words of ['It was called ready, and is held back now.', said.text]) assert.ok(page.text().includes(words), words);
    await page.click('Show why: Salons that buy for their clients');
    assert.ok(page.text().includes('No country is named for this market.'));
});

test('the order of markets says what is sure and what is assumed, and what is withheld or left out is told', async () => {
    const page = await open('expansion');
    for (const words of ['Between 31.8 and 81.8, depending on what is missing', 'The order goes by the points that are sure']) assert.ok(page.text().includes(words), words);
    await page.click('Show why: Oman, The company wants to go there, Law: Partly known, 37.5');
    assert.ok(page.text().includes('These parts rest on what somebody assumes: Cost of'));

    const all = fixture('markets');
    const gone = { ...all.data[0], id: 99, name: 'Yemen', name_ar: 'اليمن', state: { value: 'gone', label: { text: 'Gone', text_ar: 'انتهى' } }, because: [{ text: 'Nothing speaks for it any more.', text_ar: 'لم يعد له سبب.' }] };
    const list = (await open('markets', { answers: { '/markets': { data: [{ ...all.data[0], left_out: [{ code: 'QA', name: 'Qatar', name_ar: 'قطر' }] }, gone], meta: { ...all.meta, withheld: true } } } })).text();
    for (const words of ['Part of this is not open to you.', 'The profile leaves out Qatar', 'One suggestion nothing speaks for any more']) assert.ok(list.includes(words), words);
});

test('whoever judges a partner brings a paper there, and opens none without the right to the profile', async () => {
    const papers = { data: [{ id: 5, title: 'Agency contract', file_name: 'contract.pdf', pages: 3, has_been_read: true, state: 'read', brought_at: '2026-07-01T08:00:00+00:00' }], meta: { total: 1, page: 1, pages: 1 } };
    const page = await open('partners/1', { permissions: ['strategy.view', 'strategy.evaluate_sources'], answers: { '/papers': papers } });
    assert.match(page.text(), /Agency contract/);
    assert.ok(page.all('button').some((one) => one.text().includes('Bring a paper')));
    assert.equal(page.all('a').some((one) => one.text().includes('Agency contract')), false);
    page.close();

    const reader = await open('partners/1', { permissions: ['strategy.view'] });
    assert.doesNotMatch(reader.text(), /Bring a paper/);
    assert.equal(asked(reader, '/papers').length, 0);
    reader.close();
});

const changed = (name, change) => { const its = fixture(name); change(its); return its; };
const WITHHELD = /Part of this is not open to you\./;
const buttonsOf = (page) => page.all('button').map((one) => one.text());

test('a list from which something is left out says so where no row is in view', async () => {
    for (const [path, list] of [['markets', 'markets'], ['gaps', 'market-gaps']]) {
        const page = await open(path, { answers: { [`/${list}`]: changed(list, (its) => { its.data = []; its.meta.withheld = true; }) } });
        assert.match(page.text(), WITHHELD, path);
        page.close();
    }
});

test('that no gap waits is said only where every gap is in view', async () => {
    const settled = (over) => ({ '/market-gaps': changed('market-gaps', (its) => { its.data = its.data.filter(({ state }) => state.value !== 'suggested'); Object.assign(its.meta, over); }) });
    const whole = await open('gaps', { answers: settled({ total: 1, page: 1, pages: 1 }) });
    assert.match(whole.text(), /No gap waits for our word\./);
    whole.close();
    for (const over of [{ total: 90, page: 2, pages: 2 }, { withheld: true }]) {
        const part = await open('gaps', { answers: settled(over) });
        assert.doesNotMatch(part.text(), /No gap waits for our word\./);
        part.close();
    }
});

test('a partner with a score says how much of it is known', async () => {
    const page = await open('partners');
    const row = fixture('partners').data.find(({ fit }) => fit?.value);
    assert.ok(Number(row.fit.coverage) > 0);
    assert.match(page.text(), /of 100[\s\S]{0,40}100%[^.]{0,6}of what counts is known/);
    page.close();
});

test('a paper that was made ready and is held since says what is in its way, and a draft who sent it back', async () => {
    const ready = await open('expansion/1', { answers: { '/market-entries/1': changed('market-entries-one', (its) => { Object.assign(its.data, { state: { value: 'ready', label: { text: 'Ready', text_ar: 'Ready' } }, decided_by: 'Sara', decided_at: '2026-12-01T08:00:00Z' }); }) } });
    const first = fixture('market-entries-one').data.holds_back.find((one) => one.is_in_the_way);
    assert.ok(ready.text().includes(first.text ?? first.said?.text), ready.text());
    ready.close();
    const draft = await open('expansion/1', { answers: { '/market-entries/1': changed('market-entries-one', (its) => { Object.assign(its.data, { decided_by: 'Sara', decided_at: '2026-12-01T08:00:00Z', decided_because: 'The rent rose.' }); }) } });
    assert.match(draft.text(), /The rent rose\./);
    assert.match(draft.text(), /Sara/);
    draft.close();
});

test('an earlier version that does not come leaves the way to the newest', async () => {
    const page = await open('expansion/1?version=1', { answers: { '/market-entries/1/versions/1': () => refused(500, 'server_error', 'It went wrong.') } });
    assert.ok([...buttonsOf(page), ...page.all('a').map((one) => one.text())].some((said) => /newest/i.test(said)), page.text());
    page.close();
});

test('where what was chosen leaves only suggested markets, all of them can be shown again from there', async () => {
    const suggested = changed('markets', (its) => { its.data = its.data.filter(({ state }) => state.value === 'suggested'); });
    assert.ok(suggested.data.length > 0);
    const page = await open('markets?state=suggested', { answers: { '/markets': suggested } });
    assert.ok(buttonsOf(page).includes('Show all'), buttonsOf(page).join(', '));
    page.close();
});

test('while an earlier version is read the paper still says how it stands, who decided it and why, and what other numbers come to', async () => {
    const paper = fixture('market-entries-one').data;
    const ready = { ...paper, holds_back: paper.holds_back.filter((one) => !one.is_in_the_way), state: { value: 'ready', label: { text: 'Ready', text_ar: 'جاهزة' } }, decided_by: 'Sara', decided_at: '2026-12-01T08:00:00Z', decided_because: 'The banks have answered.' };
    for (const past of [null, () => refused(500, 'server_error', 'It went wrong.')]) {
        const page = await open('expansion/1?version=1', { answers: { '/market-entries/1': { data: ready }, 'POST /market-entries/trial': fixture('market-entries-trial'), ...(past ? { '/market-entries/1/versions/1': past } : {}) } });
        for (const words of ['Ready', 'Sara', 'The banks have answered.', 'Back to draft']) assert.ok(page.text().includes(words), `${words} in ${page.text()}`);
        assert.ok(!page.text().includes('Has to be settled first'));
        await page.click('Try other numbers');
        await page.click('Work it out');
        assert.ok(page.text().includes('Only tried, and not kept.'), page.text());
        page.close();
    }
});

test('a market that is not followed takes a figure too, and keeps why it was named beside why it was set aside', async () => {
    const page = await open('markets/3', { answers: { '/markets/3': changed('markets-one', (its) => { Object.assign(its.data, { state: { value: 'set_aside', label: { text: 'Set aside', text_ar: 'Set aside' } }, decided_by: 'Sara', decided_at: '2026-12-01T08:00:00Z', decided_because: 'Too far.' }); }) } });
    assert.ok(buttonsOf(page).includes('Add what is known'), buttonsOf(page).join(', '));
    const text = page.text();
    assert.match(text, /Too far\./);
    assert.ok(text.includes('The profile of the company names it.'), text);
    page.close();
});
