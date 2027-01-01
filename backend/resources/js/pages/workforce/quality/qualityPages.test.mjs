/* The pages of quality, performance and models: what waits, one review in its states, the verdict, the rules and the measures, in both languages. */
import { ruleFields } from '../../../lib/workforce/quality.js';
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { SALEM, advice, beside, byAnAi, carriedOut, checks, contradiction, line, measure, models, noQuality, oneOf, performance, quality, review, reviews, rules, sentBack, sharing, workQuality } from '../../../testing/workforceQuality.mjs';
import { costOf } from '../../../testing/workforceCost.mjs';
import { orderIn, resultLine, results, run, runs } from '../../../testing/workforceWork.mjs';

const HERE = '/workforce/offices/21';
const PAGES = ['quality', 'quality.reviews', 'quality.item', 'quality.rules', 'performance', 'performance.item', 'performance.advice', 'models', 'work', 'work.item', 'results.item', 'staff.item', 'employee', 'academyEmployee'].map((id) => `workforce.${id}`);
const refused = (status, message = 'Not here.') => () => new Response(JSON.stringify({ message, details: [{ en: message, ar: message }] }), { status });
const open = (path, answers = {}, { locale = 'en', offices = workforceOffices(), ...held } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf(PAGES, { locale, ...held }), '/workforce/center/offices': offices, ...answers },
    // The list of the server is written once for the whole center, and this goes with it.
});
const read = (page) => page.text().replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
const told = (page) => page.all('button').map((piece) => piece.text());
const leads = (page, to) => page.all('a').some((link) => [link.props.href, link.props.to].includes(to));
const askedOf = (page, path) => page.asked.filter((it) => it.path === HERE + path && it.method === 'GET').map(({ query }) => Object.fromEntries(query));
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path.replace(HERE, ''), body]);
/** The form on the page itself is sent as a browser does when its button is pressed. */
const submit = (page) => page.fire(page.all('form').at(-1), 'submit');
const all = (page, ...said) => said.forEach((one) => assert.match(read(page), one));

test('quality says what waits, whose it is and since when, how results were judged, and which checks fail', async () => {
    const queue = quality().data.needs_a_look;
    const page = await open('/workforce/quality', { [`${HERE}/quality`]: quality(), [`${HERE}/quality/reviews`]: reviews(queue, 12) });
    assert.deepEqual(askedOf(page, '/quality/reviews').map(({ state, per_page: size }) => [state, size]), [['waiting', '50']]);
    all(page, /Results that wait for a review ?12.*since Dec 18, 2026/, /3 ?Waiting for you/, /Accepted.*33.*Sent back.*6/, /By people: 28.*By AI: 13/, /Right company.*4/, /5 ?Wrong figure/, /9 more wait/, /They do not promise that every result is right/);
    assert.equal(leads(page, '/workforce/quality/reviews/41?office=21'), true);
    page.close();

    const none = await open('/workforce/quality', { [`${HERE}/quality`]: noQuality(), [`${HERE}/quality/reviews`]: reviews([]) });
    all(none, /Nothing waits/, /No result was reviewed in these days/, /No result was checked in these days/);
    none.close();

    // Where the list of those that wait cannot be had, the first of them stand on their desks all the same.
    const alone = await open('/workforce/quality', { [`${HERE}/quality`]: quality(), [`${HERE}/quality/reviews`]: refused(500) });
    all(alone, /Results that wait for a review ?12/, /Hessa/, /9 more wait/);
    alone.close();
});

test('the list narrows by what is chosen, keeps it in its address, and tells a list without reviews from one that nothing fits', async () => {
    const page = await open('/workforce/quality/reviews', { [`${HERE}/quality/reviews`]: reviews() });
    all(page, /هامش الربح لشهر نوفمبر/, /مخزون الفروع.*Accepted/, /Sent back/);
    await page.click('Waiting');
    assert.equal(page.asked.some(({ path, query }) => path === `${HERE}/quality/reviews` && query.get('state') === 'waiting' && !query.get('reviewer')), true);
    // The drawing and one's own work ask for the most there is at once. What is left is the list itself.
    assert.equal(askedOf(page, '/quality/reviews').filter(({ per_page: size }) => size !== '50').at(-1).state, 'waiting');
    page.close();

    const none = await open('/workforce/quality/reviews', { [`${HERE}/quality/reviews`]: reviews([]) });
    all(none, /Nothing has been reviewed here yet/);
    none.close();
    // Whatever it is narrowed by, the list and the drawing over it are of the same reviews.
    const chosen = { kind: 'third_look', verdict: 'returned', reviewer: 'me' };
    const some = await open(`/workforce/quality/reviews?${new URLSearchParams(chosen)}`, { [`${HERE}/quality/reviews`]: reviews() });
    const asked = askedOf(some, '/quality/reviews').filter(({ state }) => state !== 'waiting');
    for (const isDrawing of [false, true]) {
        const { kind, verdict, reviewer } = asked.findLast(({ per_page: size }) => (size === '50') === isDrawing) ?? {};
        assert.deepEqual({ kind, verdict, reviewer }, chosen, isDrawing ? 'the drawing' : 'the list');
    }
    some.close();
    const narrow = await open('/workforce/quality/reviews?verdict=refused', { [`${HERE}/quality/reviews`]: reviews([]) });
    all(narrow, /No review fits what is chosen/);
    await narrow.click('Clear the filters');
    assert.equal(askedOf(narrow, '/quality/reviews').at(-1).verdict, undefined);
    narrow.close();
});

test('a review shows the result and its checks before it asks for the verdict, and says which result was read', async () => {
    const page = await open('/workforce/quality/reviews/41', { [`${HERE}/quality/reviews/41`]: review(), [`POST ${HERE}/quality/reviews/41/give`]: { data: line(41, { verdict: 'accepted' }) } });
    all(page, /The result, version 2.*The margin fell by 2.4%.*Checks.*Your verdict/, /Says what is missing ?Holds, with a remark.*3 checks hold.*1 does not apply/);
    assert.doesNotMatch(read(page), /Your qualification/);
    await page.fill('Verdict', 'accepted');
    await submit(page);
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path, body.verdict, body.seen, body.digest], ['POST', '/quality/reviews/41/give', 'accepted', 3, 'a'.repeat(64)]);
    page.close();
});

test('what is sent back takes its findings with it, and a result that changed meanwhile is read again and nothing typed is lost', async () => {
    const page = await open('/workforce/quality/reviews/41', { [`${HERE}/quality/reviews/41`]: review(), [`POST ${HERE}/quality/reviews/41/give`]: refused(409, 'It is another result by now.') });
    await page.fill('Verdict', 'returned');
    await page.click('Add a finding');
    await page.fill('Fault', 'wrong_figure');
    await page.fill('Weight', 'material');
    await page.fill('What exactly', 'تذكر الدفاتر مبلغاً آخر');
    const before = askedOf(page, '/quality/reviews/41').length;
    await submit(page);
    const [finding] = sent(page)[0][2].findings;
    assert.deepEqual([finding.issue, finding.severity, finding.said], ['wrong_figure', 'material', 'تذكر الدفاتر مبلغاً آخر']);
    all(page, /It is another result by now/);
    assert.equal(askedOf(page, '/quality/reviews/41').length, before + 1);
    assert.ok(page.all('textarea').some((piece) => [piece.value, piece._value].includes('تذكر الدفاتر مبلغاً آخر')), 'what was typed stands there still');
    page.close();
});

test('whoever may not judge reads why, and is offered nothing', async () => {
    const why = [{ code: 'did_the_work', en: 'Whoever did the work does not review it.', ar: 'من أنجز العمل لا يراجعه.' }];
    const page = await open('/workforce/quality/reviews/41', { [`${HERE}/quality/reviews/41`]: review({ may: [], why_not: why }) });
    all(page, /You cannot give this review.*Whoever did the work does not review it/);
    assert.equal(told(page).includes('Give the verdict'), false);
    page.close();
});

test('law is signed with a qualification, and what an AI looked at says that it is no certificate', async () => {
    const page = await open('/workforce/quality/reviews/41', { [`${HERE}/quality/reviews/41`]: review({}, line(41, { level: 'qualified' })) });
    all(page, /Your qualification/);
    page.close();

    const byAi = await open('/workforce/quality/reviews/40', { [`${HERE}/quality/reviews/40`]: review({ may: [], before: [sentBack(39)] }, byAnAi(40)) });
    all(byAi, /The verdict.*Accepted.*Hessa.*It is no certificate of an auditor, a lawyer or an accountant/, /1 other review of the same work/);
    assert.equal(told(byAi).includes('Give the verdict'), false);
    byAi.close();
});

test('two results that contradict stand side by side, and one that may not be read says so', async () => {
    const page = await open('/workforce/quality/reviews/42', { [`${HERE}/quality/reviews/42`]: contradiction() });
    all(page, /Where they differ.*This result.*The other result.*Net sales.*1,250.500.*1,205.500/, /Both stand, the disagreement stays open/);
    await page.fill('Verdict', 'both_stand');
    assert.match(read(page), /Reason/);
    page.close();

    const hidden = await open('/workforce/quality/reviews/42', { [`${HERE}/quality/reviews/42`]: contradiction({ beside: null, beside_is_hidden: true, differences: [] }) });
    all(hidden, /The other result rests on something you may not see/);
    hidden.close();
});

test('only the checks that may be are set aside, and with a reason', async () => {
    const page = await open('/workforce/quality/reviews/41', { [`${HERE}/quality/reviews/41`]: review({ checks: checks({ form: false }), may: ['give', 'set_aside'], may_be_set_aside: ['is_what_was_asked'] }), [`POST ${HERE}/quality/reviews/41/set-aside`]: { data: line(41) } });
    all(page, /Checks ?Is what was asked for ?Does not hold ?It is not in the form/);
    await page.click('Set checks aside');
    all(page, /It opens nothing else: nothing is sent, paid or changed outside/);
    await page.fill('Reason', 'الشكل غير مهم هنا');
    await page.click('Set checks aside');
    assert.deepEqual(sent(page), [['POST', '/quality/reviews/41/set-aside', { checks: ['is_what_was_asked'], why: 'الشكل غير مهم هنا', seen: 3 }]]);
    page.close();
});

test('a review of another office, one that failed and one that is refused each say so', async () => {
    const none = await open('/workforce/quality/reviews/77', { [`${HERE}/quality/reviews/77`]: refused(404) });
    all(none, /There is no such review/);
    none.close();
    const failed = await open('/workforce/quality', { [`${HERE}/quality`]: refused(500), [`${HERE}/quality/reviews`]: refused(500) });
    assert.ok(told(failed).includes('Try again'));
    failed.close();
    const kept = await open('/workforce/quality', { [`${HERE}/quality`]: refused(403), [`${HERE}/quality/reviews`]: refused(403) });
    assert.doesNotMatch(read(kept), /Results that wait for a review/);
    assert.equal(told(kept).includes('Try again'), false);
    kept.close();
});

test('the rules say what holds in the end, and a change sends them whole with its reason and the version it was made on', async () => {
    const page = await open('/workforce/quality/rules', { [`${HERE}/quality/rules`]: rules(), [`PUT ${HERE}/quality/rules`]: rules() });
    all(page, /Law and tax.*A qualified person/, /30% drawn for a second look/, /Stricter in one department.*Finance.*A person/, /Never/, /Version 2/);
    await page.click('Change the rules');
    await page.fill('Reason', 'عينة أكبر');
    await page.fill('Results before a share is given', 40);
    await page.click('Change the rules');
    const [[method, path, body]] = sent(page);
    const { rules: held } = rules().data;
    assert.deepEqual([method, path, body.why, body.seen], ['PUT', '/quality/rules', 'عينة أكبر', 2]);
    assert.deepEqual(body.rules, { ...held, least_sample: 40 });
    page.close();

    const keys = ruleFields(rules().data, (key) => key, 'en').map(({ key }) => key);
    assert.deepEqual(keys.slice(0, 6), ['look_routine', 'sample_routine', 'look_moderate', 'sample_moderate', 'look_sensitive', 'sample_sensitive'], 'what is asked of one risk stands together, in a small window as well');

    const reader = await open('/workforce/quality/rules', { [`${HERE}/quality/rules`]: rules({ may: [], versions: [] }) });
    assert.equal(told(reader).includes('Change the rules'), false);
    all(reader, /The rules of the platform hold/);
    reader.close();
});

test('performance goes by department and tells what is missing from nought, and never puts anybody first', async () => {
    const page = await open('/workforce/performance', { [`${HERE}/performance`]: performance() });
    all(page, /Finance.*Nour.*98.4?%.*Audit.*Hessa.*Nothing was counted yet.*Salem/, /Too few for a share/, /2 pieces of work are left out, because you may not open them/, /Nothing can be said about its work yet: Right results/, /4 open tasks/, /1 late/);
    assert.doesNotMatch(read(page), /rank|best|worst|score/i);
    page.close();

    const none = await open('/workforce/performance', { [`${HERE}/performance`]: performance({ staff: [] }) });
    all(none, /No AI employee works here yet/);
    none.close();
});

test('one employee shows its goals, its months by version, and is set beside another only over work both did', async () => {
    const page = await open('/workforce/performance/12', { [`${HERE}/performance/12`]: oneOf() });
    all(page, /Right results.*98.4?%.*99.*Short of the goal/, /Nothing was forecast in these days/, /Version 1.*91.2%.*Counted in another way than the months after it.*Version 2.*93.7%.*Not known.*Version 3.*97.5%/, /What 2 runs cost is not known/, /Version 3/, /2 pieces of work are left out/, /1 month is not shown, because it counts work you may not open/);
    await page.fill('Beside', 'd13');
    assert.equal(askedOf(page, '/performance/12').at(-1).with, 'd13');
    page.close();

    const two = await open('/workforce/performance/12?with=d13', { [`${HERE}/performance/12`]: oneOf({ beside: beside() }) });
    all(two, /Side by side.*Over 2 kinds of work both did.*Nour ?Salem ?Right results ?Nour ?98.4%.*Salem ?99.2%/);
    two.close();
    const apart = await open('/workforce/performance/12?with=d13', { [`${HERE}/performance/12`]: oneOf({ beside: beside(false), cost: null, may: [] }) });
    all(apart, /They cannot be compared.*They did no work of the same kind/);
    assert.doesNotMatch(read(apart), /What it cost/);
    apart.close();
});

test('how each measure is counted stands open under the work where nothing is unknown, and is folded where something is', async () => {
    const counted = [measure('accuracy', '98.4', 246, 250, { target: '99.0', reaches: false }), measure('accepted_first_time', '90.0', 27, 30, { state: 'sampled', of_all: 84, extra: { by_people: 18, by_ai: 12 } })];
    const open_ = await open('/workforce/performance/12', { [`${HERE}/performance/12`]: oneOf({ measures: counted, versions: [{ id: 73, number: 3, state: 'approved', results: 52 }] }) });
    for (const { how } of counted) assert.ok(read(open_).includes(how));
    all(open_, /How each is counted/, /18.*12/, /Only the results of the work are measured/);
    assert.equal(read(open_).split('How each is counted').length, 2);
    open_.close();
    const folded = await open('/workforce/performance/12', { [`${HERE}/performance/12`]: oneOf() });
    all(folded, /What is not known.*How each is counted.*Measure/);
    assert.equal(read(folded).split('How each is counted').length, 2);
    folded.close();
});

test('a cost nobody knows is not told as nothing, and one known in part is at least that', async () => {
    const costs = async (cost, locale = 'en') => {
        const page = await open('/workforce/performance/12', { [`${HERE}/performance/12`]: oneOf({ cost: { runs: 2, results: 2, ...cost } }) }, { locale });
        const text = read(page);
        page.close();
        return text;
    };
    const unknown = await costs({ unknown: 2, spent: [] });
    assert.match(unknown, /What it cost ?Not known ?What 2 runs cost is not known/i);
    assert.doesNotMatch(unknown, /Nothing was paid/);
    assert.doesNotMatch(await costs({ unknown: 2, spent: [] }, 'ar'), /لم يُدفع شيء/);
    assert.match(await costs({ unknown: 0, spent: [] }), /Nothing was paid/);
    assert.match(await costs({ unknown: 1, spent: [{ currency: 'USD', amount: '0.300000', per_result: null }] }), /At least [^.]*0\.30?/);
});

test('a finding of which no work came says so and why', async () => {
    const found = { ...sentBack(39).findings[0], order: null, not_given: { code: 'nobody_to_give_it', en: 'Nobody here may give work.', ar: 'لا يحق لأحد هنا توزيع العمل.' } };
    for (const [locale, said] of [['en', /No task was made of it\. Nobody here may give work/], ['ar', /لم تُنشأ له مهمة\. لا يحق لأحد هنا توزيع العمل/]]) {
        const page = await open('/workforce/quality/reviews/40', { [`${HERE}/quality/reviews/40`]: review({ may: [], before: [] }, { ...sentBack(40), findings: [found] }) }, { locale });
        all(page, said);
        page.close();
    }
});

test('whoever sees all offices is told that none holds a role twice, and nobody else is told of it', async () => {
    const answers = { [`${HERE}/quality/advice`]: advice(), [`${HERE}/quality/advice/carried-out`]: { data: [] } };
    const page = await open('/workforce/performance/advice', { ...answers, '/workforce/center/advice/sharing': { data: [] } });
    all(page, /No role is held twice with little work\. Nothing was carried out about an advice yet\./);
    assert.equal(/Between your offices/.test(read(page)), false);
    page.close();

    const reader = await open('/workforce/performance/advice', { ...answers, [`${HERE}/quality/advice`]: advice([]) });
    assert.equal(/No role is held twice/.test(read(reader)), false);
    reader.close();
});

test('advice says what speaks for it and leads to where it is decided, and only whoever may change staff is led there', async () => {
    const answers = { [`${HERE}/quality/advice`]: advice(), [`${HERE}/quality/advice/carried-out`]: carriedOut(), '/workforce/center/advice/sharing': sharing() };
    const page = await open('/workforce/performance/advice', answers);
    all(page, /Train.*Nour.*The same finding on 4 of 12 reviewed/, /Move work to another.*Nour.*to.*Salem.*14 open pieces/, /Between your offices.*The same role in 2 offices/);
    all(page, /Choose the work/, /Carried out.*Paused.*Pause until the reason is mended.*Nour.*3 pieces of work with a critical finding.*Salem/);
    assert.equal(leads(page, `/workforce/academy/employees/12?advice=${'a1'.repeat(10)}`), true);
    page.close();

    const reader = await open('/workforce/performance/advice', { [`${HERE}/quality/advice`]: advice([]), [`${HERE}/quality/advice/carried-out`]: { data: [] } });
    assert.equal(/Choose the work|Open the employee/.test(read(reader)), false);
    all(reader, /Nothing was carried out about an advice yet/);
    assert.equal(reader.asked.some(({ path }) => path.includes('sharing')), false);
    assert.deepEqual(askedOf(reader, '/quality/advice/carried-out').map(({ done }) => done), [undefined]);
    reader.close();

    // The way from a history names the one it means, which may be older than those of the list.
    const meant = await open('/workforce/performance/advice?done=4', { [`${HERE}/quality/advice`]: advice([]), [`${HERE}/quality/advice/carried-out`]: carriedOut() });
    assert.deepEqual(askedOf(meant, '/quality/advice/carried-out').map(({ done }) => done), ['4']);
    meant.close();

    // That one leads, with the way to what came of it, and what is advised now comes under it.
    const told = await open('/workforce/performance/advice?done=5', answers);
    all(told, /AI employees.*Carried out ?Paused.*Pause until the reason is mended.*Open what was done.*Move work to another/);
    assert.equal(leads(told, '/workforce/employees/12?part=history'), true);
    told.close();
});

test('the models of each kind of work say whether they fit, on what cases, and what may not be handed to a cheaper one', async () => {
    const page = await open('/workforce/models', { [`${HERE}/quality/models`]: models() });
    all(page, /Law and tax.*95/, /Example Small.*Not good enough.*It answered too few cases right/, /House Model.*It was never evaluated/, /That two models give the same answer proves nothing/);
    // The first kind that a model is good enough for is told beside, and the one that is pressed after it.
    all(page, /Example Large.*Good enough.*96\.6%.*58 of 60.*2\.3 seconds.*23 of 25 accepted/);
    const kinds = () => page.all('button').filter((piece) => piece.props['aria-pressed'] !== undefined);
    assert.deepEqual(kinds().map((piece) => piece.props['aria-pressed']), [false, true, false]);
    await page.fire(kinds()[0], 'click');
    assert.deepEqual(kinds().map((piece) => piece.props['aria-pressed']), [true, false, false]);
    page.close();
    const none = await open('/workforce/models', { [`${HERE}/quality/models`]: models({ none: true, may: [] }) });
    all(none, /No model is approved yet/);
    none.close();
});

test('a piece of work shows its whole way: sent back with the reason, corrected and accepted; and both acts go where they belong', async () => {
    const answers = {
        [`${HERE}/orders/4`]: orderIn('completed'), [`${HERE}/orders/4/runs`]: runs(), [`${HERE}/orders/4/runs/31`]: { data: run() }, [`${HERE}/results`]: results([resultLine(9, 'passed')]), [`${HERE}/costs/of/order/4`]: costOf(),
        [`${HERE}/orders/4/quality`]: workQuality(), [`${HERE}/messages`]: { data: [], meta: { total: 0, may: [] } }, [`POST ${HERE}/quality/results/9/look`]: { data: line(50, { kind: 'sample' }) }, [`POST ${HERE}/orders/4/outcome`]: { data: line(51) },
    };
    const page = await open('/workforce/work/4', answers);
    all(page, /Result, version 2.*Accepted.*Result, version 1.*Figures agree with the books ?Does not hold ?A figure is not what the books say.*Sent back.*Wrong figure/, /What came of it is to be looked at on/);
    await page.click('Ask for a second look');
    all(page, /The result counts meanwhile/);
    await page.click('Ask for a second look');
    await page.click('Say what came of it');
    await page.fill('What was expected', 'partly');
    await page.fill('What happened', 'ارتفع الهامش في يناير');
    await page.click('Say what came of it');
    assert.deepEqual(sent(page), [['POST', '/quality/results/9/look', {}], ['POST', '/orders/4/outcome', { verdict: 'partly', note: 'ارتفع الهامش في يناير' }]]);
    page.close();
});

test('every page speaks Arabic', async () => {
    const pages = [
        ['/workforce/quality', { [`${HERE}/quality`]: quality(), [`${HERE}/quality/reviews`]: reviews() }], ['/workforce/quality/reviews', { [`${HERE}/quality/reviews`]: reviews() }], ['/workforce/quality/reviews/42', { [`${HERE}/quality/reviews/42`]: contradiction() }],
        ['/workforce/quality/reviews/40', { [`${HERE}/quality/reviews/40`]: review({ may: [], before: [sentBack(39)] }, byAnAi(40)) }], ['/workforce/quality/rules', { [`${HERE}/quality/rules`]: rules() }], ['/workforce/performance', { [`${HERE}/performance`]: performance() }],
        ['/workforce/performance/12?with=d13', { [`${HERE}/performance/12`]: oneOf({ beside: beside() }) }], ['/workforce/performance/advice', { [`${HERE}/quality/advice`]: advice(), [`${HERE}/quality/advice/carried-out`]: carriedOut(), '/workforce/center/advice/sharing': sharing() }], ['/workforce/models', { [`${HERE}/quality/models`]: models() }],
    ];
    for (const [path, answers] of pages) {
        const page = await open(path, answers, { locale: 'ar' });
        const left = page.all('main').map((piece) => piece.text()).join(' ').match(/[A-Za-z]{4,}/g) ?? [];
        assert.deepEqual([...new Set(left)].filter((word) => !['Example', 'Large', 'Small', 'House', 'Model', 'Provider', 'Server', 'example', 'large'].includes(word)), [], `${path} has words of the other language`);
        assert.doesNotMatch(page.text(), /workforce\.\w+\./, path);
        page.close();
    }
});
