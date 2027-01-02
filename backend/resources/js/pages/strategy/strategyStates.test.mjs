/* What the pages of the strategy say in the states no walk comes to: one half missing, nothing yet, a day that was put right since. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../testing/openPage.mjs';
import { strategyCompanies } from '../../testing/strategy.mjs';

const read = (name) => JSON.parse(readFileSync(new URL(`../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const AT = '/strategy/companies/7';
const wrong = () => { throw new Error('this part does not answer'); };
const none = { data: [], meta: { total: 0, current_page: 1, per_page: 25, last_page: 1, asked: null } };

/** The words of a page once it has opened, with what stands behind its marks. */
async function told(address, answers = {}, over = {}) {
    const view = await openPage(address, {
        companies, selected: [1],
        answers: { '/strategy/center/companies': strategyCompanies(), [`${AT}/choices`]: { data: {} }, ...answers },
        otherwise: none, ...over,
    });
    const text = view.text();
    view.close();

    return text;
}

test('a day without a brief still says that somebody looked for what is critical, when, and what could not be asked', async () => {
    const { data } = read('office-today');
    const text = await told('/strategy/briefing?entity=7', { [`${AT}/office/today`]: { data: { ...data, brief: null, grave: [] } } });

    assert.match(text, /Parts that could not say anything in the last look: 2 of 11/);
    assert.match(text, /Last looked/);
});

test('a figure the brief leads with keeps its day, that the day was put right since, how grave it is and what it rests on', async () => {
    const { data } = read('office-today');
    const books = data.brief.sections.find(({ section }) => section === 'books');
    const figure = { ...books.facts[0], stale: 'corrected' };
    const brief = { ...data.brief, sections: [{ ...books, some_are_withheld: true, facts: [{ ...figure, figure: { ...figure.figure, metric: { ...figure.figure.metric, state: 'estimated', basis: 'Worked out from the last month.', basis_ar: 'محسوب من الشهر الماضي.' } } }] }] };
    const text = await told('/strategy/briefing?entity=7', { [`${AT}/office/today`]: { data: { ...data, brief } } });
    const lead = text.slice(0, text.indexOf('What it is made from') + 1 || undefined);

    assert.match(lead, /4,512\.750/);
    assert.match(lead, /20 Dec(ember)? 2026/);
    assert.match(lead, /corrected/i);
    assert.match(lead, /Medium/);
    assert.match(lead, /Worked out from the last month/);
});

test('a point of a brief says in a word how grave it is, and not in a colour alone', async () => {
    const { data } = read('office-today');
    const text = await told('/strategy/briefing?entity=7', { [`${AT}/office/today`]: { data: { ...data, grave: [] } } });

    assert.match(text, /lowered the price of its gift boxes[^.]*\.\d+ KWD to [\d.]+ KWD\.\s*High/);
});

test('what was sent stands under a list of briefs that is empty, and says nothing where nothing was sent either', async () => {
    const empty = { [`${AT}/office/briefs`]: none };

    assert.match(await told('/strategy/briefings?entity=7', { ...empty, [`${AT}/office/sent`]: read('office-sent') }), /Something at Rosalie Trading needs you now/);
    assert.doesNotMatch(await told('/strategy/briefings?entity=7', { ...empty, [`${AT}/office/sent`]: none }), /Nothing (was|has been) sent/);
});

test('a meeting that does not come leaves the earlier ones where they are', async () => {
    const meetings = read('office-meetings');
    const ended = { ...meetings.data[0], id: 2, ended_at: '2026-12-21T06:00:00+00:00', brief: { ...meetings.data[0].brief, title: { key: 'x', text: 'Weekly brief of the week before', text_ar: 'الموجز الأسبوعي السابق' } } };
    const text = await told('/strategy/office?entity=7&meeting=3', { [`${AT}/office/meetings`]: { ...meetings, data: [...meetings.data, ended] }, [`${AT}/office/meetings/3`]: wrong });

    assert.match(text, /Weekly brief of the week before/);
    assert.match(text, /Try again|Retry/i);
});

const ADVISER = { permissions: ['strategy.view', 'strategy.prepare', 'strategy.approve', 'strategy.view_finance'] };
const planAnswers = (over = {}) => ({
    [`${AT}/plans/1`]: read('plans-1'),
    ...Object.fromEntries(['scorecard', 'roadmap', 'evidence', 'tasks', 'reviews', 'links', 'difference'].map((part) => [`${AT}/plans/1/${part}`, read(`plans-one-${part}`)])), ...over,
});

test('the days the adviser worked say that they could not be read, and a step that waits says what of it is withheld', async () => {
    const officer = read('officer');
    const steps = [...officer.data.today.steps];
    const at = steps.findIndex(({ state }) => state.key === 'waits_for_a_yes');
    const waits = at < 0 ? { ...steps[0], state: { ...steps[0].state, key: 'waits_for_a_yes' } } : steps[at];
    const view = await openPage('/strategy/officer?entity=7', {
        companies, selected: [1], ...ADVISER, otherwise: none,
        answers: {
            '/strategy/center/companies': strategyCompanies(), [`${AT}/choices`]: { data: {} }, [`${AT}/officer/runs`]: wrong,
            [`${AT}/officer`]: { data: { ...officer.data, today: { ...officer.data.today, steps: [{ ...waits, withheld: true }] } } },
        },
    });
    const days = view.all('details').find((one) => /Try again|Retry/i.test(one.text()));
    const text = view.text();
    view.close();

    assert.ok(days && (days.props.open === true || days.props.open === ''), 'the failure stands open');
    assert.match(text, /rests on records that are not open to you/);
});

test('a plan in force says what of it is withheld, and on every part of it that it ended, when and why', async () => {
    const plan = read('plans-1').data;
    const version = { ...plan.version, state: { value: 'in_force', label: { key: 'x', text: 'In force', text_ar: 'سارية' } }, withheld: true };
    const ended = { ...plan, state: { value: 'ended', label: { key: 'y', text: 'Ended', text_ar: 'منتهية' } }, waiting_version: null, version, ended: { by: 'Huda', at: '2026-12-01T08:00:00+00:00', because: 'The market closed.' } };
    for (const tab of ['', '&tab=work', '&tab=reviews']) {
        const text = await told(`/strategy/plans/1?entity=7${tab}`, planAnswers({ [`${AT}/plans/1`]: { data: ended } }), ADVISER);
        assert.match(text, /The market closed\./, tab);
        assert.match(text, /Ended/, tab);
        assert.match(text, /Part of this version rests on something you may not see/, tab);
    }
});

test('an earlier look at a plan that still waits for a yes says so on its line', async () => {
    const [first] = read('plans-one-reviews').data;
    const open = { ...first, state: { value: 'open', label: { key: 'x', text: 'Open', text_ar: 'مفتوحة' } }, needs_approval: true };
    const text = await told('/strategy/plans/1?entity=7&tab=reviews', planAnswers({ [`${AT}/plans/1/reviews`]: { data: [{ ...open, needs_approval: false }, { ...open, id: 999 }] } }), ADVISER);

    assert.match(text, /Open[,.]? [^.]{0,40}approv/i);
});

test('an analysis can be begun, and what each kind is for is read, while the list of them does not answer', async () => {
    const wide = globalThis.matchMedia;
    for (const width of [1440, 390]) {
        globalThis.matchMedia = (asked) => ({ ...wide(asked), matches: width === 390 && /max-width/.test(asked) });
        const text = await told('/strategy/analyses?entity=7', { [`${AT}/analyses`]: wrong, [`${AT}/plans`]: read('plans') }, ADVISER);
        assert.match(text, /Try again|Retry/i);
        assert.match(text, /New analysis/, String(width));
        assert.match(text, /Which kind answers what[\s\S]*Five forces/, String(width));
    }
    globalThis.matchMedia = wide;
});

test('an analysis that is closed keeps the suggestions nobody decided on, and an empty one says what each place wants', async () => {
    const swot = read('analyses-1').data;
    const closed = { ...swot, state: { value: 'ended', label: { key: 'x', text: 'Closed', text_ar: 'مغلق' } } };
    assert.ok(swot.suggestions.length > 0);
    const said = swot.suggestions[0].said?.text ?? swot.suggestions[0].text;
    assert.ok((await told('/strategy/analyses/1?entity=7', { [`${AT}/analyses/1`]: { data: closed } }, ADVISER)).replace(/[\u2066-\u2069]/g, '').includes(said));

    const wanted = { key: 'x', text: 'A strength wants a figure of ours beside it.', text_ar: 'تحتاج نقطة القوة إلى رقم.' };
    const bare = { ...swot, items: [], suggestions: [], drawn: { ...swot.drawn, places: swot.drawn.places.map((one, at) => ({ ...one, missing: at === 0 ? wanted : null })) } };
    assert.match(await told('/strategy/analyses/1?entity=7', { [`${AT}/analyses/1`]: { data: bare } }, ADVISER), /A strength wants a figure of ours beside it/);

    const empty = { ...read('analyses-7').data, items: [], suggestions: [], state: closed.state };
    assert.match(await told('/strategy/analyses/7?entity=7', { [`${AT}/analyses/7`]: { data: empty } }, ADVISER), /No option was written\./);
});

test('what a use of capital comes to that nobody worked out is said of that one', async () => {
    const study = read('analyses-7').data;
    const options = study.drawn.options.map((one) => ({ ...one, figures: null, worst: null }));
    assert.match(await told('/strategy/analyses/7?entity=7', { [`${AT}/analyses/7`]: { data: { ...study, drawn: { ...study.drawn, options } } } }, ADVISER), /Not calculated/);
});

test('the rights of the centre that do not come say that it is the rights that are missing', async () => {
    const text = await told('/strategy/settings?entity=7', { '/strategy/center/switch': read('center-switch'), '/strategy/center/settings': wrong });

    assert.match(text, /Who may do what[\s\S]{0,120}No connection/);
});
