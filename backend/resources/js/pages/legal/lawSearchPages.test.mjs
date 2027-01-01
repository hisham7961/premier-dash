/*
 * The law as it is looked for by itself: what was found, where it is looked for, and the walks through the
 * public bodies of a place. Every place, site and text is invented.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { fromOutside, legalEntities } from '../../testing/legal.mjs';
import { worded } from '../../testing/legalDuty.mjs';
import { change, copy, copyList, look, placeOnRecord, source, sourceList, wholeSource } from '../../testing/legalSources.mjs';
import { companySearch, errand, foundList, placeAnswers, searchRules, seen, site, STATES, walk, walkList, wholeSeen, wholeWalk } from '../../testing/lawSearch.mjs';

const none = { data: [], meta: {} };
const READS = ['legal.view'];
const KEEPS = ['legal.view', 'legal.manage_jurisdictions'];
const RULES = '/legal/law-research';

const SOURCES = { '/legal/sources': sourceList(source()), '/legal/sources/coverage': { data: [placeOnRecord()] } };
const ONE = { '/legal/changes': none, '/legal/sources/41/texts': copyList(), '/legal/sources/41/checks': none };
const observed = (over = {}) => wholeSource({ id: 41, review_state: 'observed', found_by_itself: true, versions: [], ...over });

async function visit(path, answers, { permissions = READS, ...options } = {}, look = () => {}) {
    const page = await openPage(path, { permissions, ...options, answers: { '/legal/entities': legalEntities(), ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').at(-1);
/** The button of an open dialog, which may say the same as the one that opened it. */
const confirm = (page, label) => page.fire(page.all('footer').flatMap((footer) => footer.all('button')).find((one) => one.text() === label), 'click');

/* ── What was found ────────────────────────────────────────────────────────────────────── */

test('a page found by itself stands apart from the sources on record and says it is only observed', async () => {
    await visit('/legal/sources?part=found', { ...SOURCES, '/legal/observed-sources': foundList([seen({ open_changes: 1, not_read: worded('robots', 'The site does not want it read.') })]) }, {}, (page) => {
        const text = page.text();
        assert.match(text, /No rule and no answer rests on it until a person has taken it up and accepted it\./);
        assert.match(text, /Act on value added tax\s*Example Land, Tax on sales\s*Found Dec 20, 2026, In the list of pages the site gives itself\s*Not read: The site does not want it read\.\s*1 change in it waits/);
        assert.match(text, /law\.example\.test\/acts\/value-added-tax\s*Only observed/);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/sources/41'), 'it opens');
        assert.doesNotMatch(text, /Changed texts waiting for a decision/);
        assert.ok(!page.asked.some(({ path }) => path === '/legal/changes'), 'the other part is not asked for');
    });
});

test('what was set aside is asked for apart, with who did it and why', async () => {
    const aside = seen({ review_state: STATES.rejected, standing: null, set_aside: { by: 'Example officer', at: '2026-12-21T08:00:00+00:00', why: 'A summary, and not the act.' } });
    await visit('/legal/sources?part=found', { ...SOURCES, '/legal/observed-sources': ({ query }) => foundList(query.get('state') === 'set_aside' ? [aside] : []) }, {}, async (page) => {
        assert.match(page.text(), /Nothing has been found yet\. A place is searched once the site of one of its public bodies is known\./);
        await page.click('Set aside');
        assert.equal(page.where().query.found, 'set_aside');
        assert.match(page.text(), /Set aside by Example officer, Dec 21, 2026[^\n]*\s*A summary, and not the act\./);
    });
});

test('a list that could not be loaded says so and does not pass for an empty one', async () => {
    const page = await openPage('/legal/sources?part=found', { permissions: READS, answers: { '/legal/entities': legalEntities(), ...SOURCES, '/legal/observed-sources': new Response('{}', { status: 500 }) } });
    try {
        assert.match(page.text(), /could not|again/i, 'a failure is said and is not an empty list');
        assert.doesNotMatch(page.text(), /Nothing has been found yet/);
    } finally {
        page.close();
    }
});

test('somebody from outside is not shown what is only observed, whatever the address says', async () => {
    await visit('/legal/sources?part=found', {
        '/auth/me': fromOutside(['rules'], 'page:law'), ...SOURCES, '/legal/changes': none, '/legal/changes/forthcoming': none, '/legal/rules/conflicts': none,
    }, {}, (page) => {
        assert.doesNotMatch(page.text(), /Found by itself|Pages found by themselves/);
        assert.ok(!page.asked.some(({ path }) => path.includes('observed') || path.includes('law-research')), 'and none of it is asked for');
    });
});

/* ── One of them ───────────────────────────────────────────────────────────────────────── */

test('the days of a found text stay four days, and one it does not give is said to be missing', async () => {
    const doubt = worded('several_days', 'The text names more than one day on which it takes effect.');
    const text = await visit('/legal/sources/41', { ...ONE, '/legal/sources/41': observed(), '/legal/observed-sources/41': wholeSeen({ effective_doubt: doubt }, { may_decide: false }) }, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/jurisdictions/1?walk=7'), 'the walk it came from opens');
        assert.ok(!page.all('button').some((one) => one.text() === 'Take it up as a source'), 'a reader decides nothing');
    });

    assert.match(text, /Only observed\s*Found by itself\. Nobody has said yet what it is, and nothing is cited from it\./);
    // The day it takes effect leads, with what is in doubt about it, and the three others stand under it by their names.
    assert.match(text, /Takes effect\s*Mar 1, 2026\s*The text names more than one day/);
    assert.match(text, /Published\s*Feb 3, 2026\s*Changed by its publisher\s*The text does not say\s*Read here\s*Dec 20, 2026/);
    assert.match(text, /This Act takes effect on 1 March 2026\./);
    assert.match(text, /Article 1\. The rate is five percent\./);
    assert.doesNotMatch(text, /Reading it over the network|Record a text/);
});

test('a day that is not plain is not settled, and the sentence that speaks of it is there to read', async () => {
    const doubt = worded('counted_from_another_day', 'The day is counted from another one.');
    const over = { effective_on: null, effective_quote: 'It takes effect ninety days after 1 March 2026.', effective_doubt: doubt };
    const text = await visit('/legal/sources/41', { ...ONE, '/legal/sources/41': observed(), '/legal/observed-sources/41': wholeSeen(over) });

    assert.match(text, /Takes effect\s*Not settled\s*The day is counted from another one\./);
    assert.match(text, /This is the sentence that speaks of it\s*[^\n]*It takes effect ninety days after 1 March 2026\./);
    assert.doesNotMatch(text, /was read from this sentence/);
});

test('taking one up says what it is and makes a proposal of it', async () => {
    await visit('/legal/sources/41', {
        ...ONE, '/legal/sources/41': observed(), '/legal/observed-sources/41': wholeSeen(), '/legal/authorities': { data: [] }, 'POST /legal/observed-sources/41/take-up': wholeSeen({ review_state: STATES.proposed, standing: null }),
    }, { permissions: KEEPS }, async (page) => {
        await page.click('Take it up as a source');
        assert.match(page.text(), /Somebody still has to accept it before anything rests on it\./);
        await page.fill('What a citation from it weighs', 'official');
        await confirm(page, 'Take it up as a source');
        const { path, body } = sent(page);
        assert.equal(path, '/legal/observed-sources/41/take-up');
        assert.deepEqual([body.name, body.kind, body.trust_tier, body.original_language], ['Act on value added tax', 'other_official', 'official', 'en']);
        assert.ok(!('url' in body) && !('jurisdiction_id' in body));
    });
});

test('setting one aside asks for a reason, and it can be put back', async () => {
    const aside = wholeSeen({ review_state: STATES.rejected, standing: null, set_aside: { by: 'Example officer', at: '2026-12-21T08:00:00+00:00', why: 'Not for us' } });
    await visit('/legal/sources/41', { ...ONE, '/legal/sources/41': observed(), '/legal/observed-sources/41': wholeSeen(), 'POST /legal/observed-sources/41/set-aside': aside }, { permissions: KEEPS }, async (page) => {
        await page.click('Set aside');
        await page.fill('Why', 'Not for us');
        await confirm(page, 'Set aside');
        assert.deepEqual([sent(page).path, sent(page).body], ['/legal/observed-sources/41/set-aside', { why: 'Not for us' }]);
    });
    await visit('/legal/sources/41', { ...ONE, '/legal/sources/41': observed({ review_state: 'rejected' }), '/legal/observed-sources/41': aside, 'POST /legal/observed-sources/41/put-back': wholeSeen() }, { permissions: KEEPS }, async (page) => {
        assert.match(page.text(), /Set aside by Example officer/);
        await page.click('Put it back');
        assert.equal(sent(page).path, '/legal/observed-sources/41/put-back');
    });
});

test('a page found by itself keeps its copies, its changes and its readings where what is known of it does not answer', async () => {
    const broken = () => new Response('{}', { status: 500 });
    const all = { ...ONE, '/legal/sources/41': observed({ text_is_permitted: true }), '/legal/changes': { data: [change()], meta: {} }, '/legal/sources/41/texts': copyList(copy()), '/legal/sources/41/checks': { data: [look()], meta: {} } };
    const copies = (text) => text.match(/\nCopies that came in/g)?.length ?? 0;

    const whole = await visit('/legal/sources/41', { ...all, '/legal/observed-sources/41': wholeSeen() });
    const without = await visit('/legal/sources/41', { ...all, '/legal/observed-sources/41': broken }, { permissions: KEEPS }, (page) => {
        assert.equal(page.all('button').filter((piece) => piece.text() === 'Bring the text').length, 1);
    });
    for (const text of [whole, without]) {
        assert.equal(copies(text), 1);
        assert.match(text, /Changes found in it[\s\S]*1 passage changed, 1 passage added/);
        assert.match(text, /Every reading\nDec 22, 2026[^\n]*It says something other than what is on record\./);
    }
    assert.match(without, /Try again/);
    assert.match(await visit('/legal/sources/41', { ...all, '/legal/observed-sources/41': wholeSeen(), '/legal/changes': broken }), /Changes found in it[\s\S]*Try again/);
});

/* ── Where it is looked for ────────────────────────────────────────────────────────────── */

const LOOKING = { ...SOURCES, [RULES]: searchRules(), '/legal/entities/1/law-research': companySearch() };

test('the limits of the day stand beside what today has taken, and nothing paid is hidden', async () => {
    const text = await visit('/legal/sources?part=looking', { ...LOOKING, [RULES]: searchRules({ only_these_hosts: ['gazette.example.test'] }, false) });

    assert.match(text, /Pages read in a day\s*12 of 200 today/);
    assert.match(text, /Megabytes taken in in a day\s*3\.5 of 100 today/);
    assert.match(text, /Days between two walks of one place\s*7/);
    assert.match(text, /Paid research\s*Turned off\. Only what is free is used\./);
    assert.match(text, /The operator has narrowed the law to these sites\.[^\n]*\s*gazette\.example\.test/);
    assert.match(text, /law\.example\.test\s*Example Land/);
    assert.doesNotMatch(text, /Name a site|Take it off/);
});

test('only what was changed of the limits is sent', async () => {
    await visit('/legal/sources?part=looking', { ...LOOKING, '/legal/entities/1/law-research': companySearch({}, [], { may_change: false }), [`PUT ${RULES}`]: searchRules() }, {}, async (page) => {
        await page.click('Change');
        await page.fill('Pages read in a day', '50');
        await confirm(page, 'Save');
        assert.deepEqual(sent(page).body, { is_unattended: true, limits: { pages_a_day: '50' } });
    });
});

test('a site is named official for a place, and one that is ruled out asks for none', async () => {
    await visit('/legal/sources?part=looking', { ...LOOKING, [`POST ${RULES}/sites`]: { data: searchRules().data.sites[0] } }, {}, async (page) => {
        await page.click('Name a site');
        await page.fill('Site', 'gazette.example.test');
        assert.match(page.text(), /Whose law it publishes/);
        await page.fill('What it is', 'refused');
        assert.doesNotMatch(page.text(), /Whose law it publishes/);
        await confirm(page, 'Name a site');
        assert.deepEqual(sent(page).body, { host: 'gazette.example.test', standing: 'refused' });
    });
});

test('what a company wants is said in words, and what it asked for leads to the walk', async () => {
    await visit('/legal/sources?part=looking', {
        ...LOOKING, '/legal/entities/1/law-research': companySearch({ topics: ['employment'], left_out_places: [1] }, [errand()]), 'PUT /legal/entities/1/law-research': { data: {} },
    }, {}, async (page) => {
        assert.match(page.text(), /Search on its account\s*Yes\s*Paid research\s*Not allowed\s*Subjects\s*Employment\s*Languages\s*Every language\s*Places left out\s*Kuwait/);
        assert.match(page.text(), /Asked by Example owner, Dec 20, 2026/);
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/jurisdictions/1?walk=7'));
    });
});

test('leaving every subject open is sent as all of them and not as none', async () => {
    await visit('/legal/sources?part=looking', { ...LOOKING, [RULES]: searchRules({}, false), 'PUT /legal/entities/1/law-research': { data: {} } }, {}, async (page) => {
        await page.click('Change');
        await page.fill('Paid research', 'yes');
        await confirm(page, 'Save');
        assert.deepEqual(sent(page).body, { is_on: true, may_pay: true, topics: null, languages: null, left_out_places: [] });
    });
});

/* ── The public bodies of a place ──────────────────────────────────────────────────────── */

const WALKS = '/legal/jurisdictions/1/discoveries';
const onPlace = (answers, options, look) => visit('/legal/jurisdictions/1', { ...placeAnswers(), ...answers }, options, look);

test('a walk says what it read, what is new, what was known and what was refused with the reason', async () => {
    const text = await onPlace({ [WALKS]: walkList([walk()]), [`${WALKS}/7`]: wholeWalk() }, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/sources/41'), 'what it found opens');
    });

    assert.match(text, /law\.example\.test\s*A person listed it as a public body’s site\s*12 pages read in this search/);
    assert.match(text, /Somebody asked, Example officer, Dec 20, 2026[^\n]*\s*12 pages read, 1 search/);
    assert.match(text, /New, and only observed\s*Act on value added tax/);
    assert.match(text, /Known already\s*Older act\s*In the list of pages the site gives itself\s*Accepted as a source/);
    assert.match(text, /Not kept, 1\s*A law blog\s*A search\s*Nobody has said that a public body publishes on this site\./);
});

test('a site that could not be read says why, and a walk for a company names no company', async () => {
    const refusal = worded('blocked', 'The site refused to be read.');
    const text = await onPlace({
        [WALKS]: walkList([walk({ cause: worded('company', 'It was asked for a company'), asked_by: null, pages: 0 })]),
        [`${WALKS}/7`]: wholeWalk({ cause: worded('company', 'It was asked for a company'), asked_by: null, pages: 0, sites: [{ host: 'law.example.test', known_by: site().known_by, pages: 0, not_read: refusal }], finds: [] }),
    });

    assert.match(text, /Not read in this search: The site refused to be read\./);
    assert.match(text, /What it used is on the account of the company it was asked for\./);
    assert.match(text, /It turned up nothing on this\./);
    assert.doesNotMatch(text, /0 pages read/);
});

test('what a walk did not come to is said, and one that read no site does not claim there is nothing', async () => {
    const why = worded('no_site_read', 'None of the sites could be read, so nothing is known of what they publish.');
    const stopped = { state: worded('stopped', 'Stopped'), why, observed: 0, known: 0, refused: 0, sites_not_read: 1 };
    const unread = await onPlace({ [WALKS]: walkList([walk(stopped)]), [`${WALKS}/7`]: wholeWalk({ ...stopped, sites: [{ host: 'law.example.test', known_by: site().known_by, pages: 0, not_read: why }], finds: [] }) });
    assert.match(unread, /None of the sites could be read[\s\S]*Its one site was not read/);
    assert.doesNotMatch(unread, /It turned up nothing/);

    const part = { sites_known: 6, sites_not_read: 1, left_over: 8 };
    assert.match(await onPlace({ [WALKS]: walkList([walk(part)]), [`${WALKS}/7`]: wholeWalk(part) }), /1 of 6 sites were not read, 8 pages it knows of were left for a later search/);

    const unlisted = { sites_known: 6, sites_not_read: 0, lists_not_read: 2, left_over: 0 };
    assert.match(await onPlace({ [WALKS]: walkList([walk(unlisted)]), [`${WALKS}/7`]: wholeWalk(unlisted) }), /The site maps of 2 sites could not be read whole, so they may publish pages this search does not know of/);
});

test('where no public body has a site nothing can be asked for, and the page says what is missing', async () => {
    const text = await onPlace({ [WALKS]: walkList([], { sites: [] }) }, { permissions: KEEPS });

    assert.match(text, /No site of a public body of this place is known\./);
    assert.doesNotMatch(text, /Search now/);
});

test('a search is asked for by subject, and the page shows it as under way', async () => {
    let asked = false;
    const running = { state: worded('running', 'Walking the sites'), is_under_way: true, ended_at: null };
    await onPlace({
        [WALKS]: () => walkList(asked ? [walk(running)] : []), [`${WALKS}/7`]: () => wholeWalk({ ...running, sites: [], finds: [] }),
        [`POST ${WALKS}`]: () => { asked = true; return { data: walk(running) }; },
    }, { permissions: KEEPS }, async (page) => {
        assert.match(page.text(), /They have not been searched yet\./);
        await page.click('Search now');
        await page.fill('Subject', 'employment');
        await confirm(page, 'Search now');
        assert.deepEqual(sent(page).body, { topic: 'employment' });
        assert.match(page.text(), /The sites are being read\. You may leave this page/);
        assert.doesNotMatch(page.text(), /It turned up nothing/);
    });
});

/* ── Drafts beside the approved law ────────────────────────────────────────────────────── */

test('a draft stands beside the approved rule it would replace, and changes nothing by it', async () => {
    const RUNS = '/legal/jurisdictions/1/rule-research';
    const run = { id: 4, topic: 'value_added_tax', topic_name: { en: 'Tax on sales', ar: 'ضريبة المبيعات' }, state: worded('done', 'Finished'), is_under_way: false, asked_by: 'Example officer', asked_at: '2026-12-20T08:00:00+00:00', why: null, begun_by_officer: false };
    const written = [{ version_id: 90, title: 'Rate of the tax', title_ar: 'نسبة الضريبة', kind_name: worded('rate', 'A rate'), gives: [], provenance: 'ai_proposed', confidence: 0.8, status: 'draft', worded: worded('draft', 'Draft'), stands_on: { passage: 'The rate is seven percent.', to_compare: [] } }];
    const line = {
        draft: { version_id: 90, title: 'Rate of the tax', title_ar: null, passage: 'The rate is seven percent.' }, approved: { version_id: 60, title: 'Standard rate', title_ar: null, effective_from: '2026-01-01', passage: 'The rate is five percent.' },
        says: worded('differs', 'It says something else than the approved rule'), differs: [{ code: 'rate', label: { en: 'Rate', ar: 'النسبة' }, was: [{ en: '5%', ar: '5%' }], now: [{ en: '7%', ar: '7%' }] }],
        passages: { passages: [{ kind: 'changed', label: null, before: null, after: null, parts: [{ do: 'same', words: 'The rate is' }, { do: 'removed', words: 'five' }, { do: 'added', words: 'seven' }] }], same: 0, shortened: false },
    };
    const text = await onPlace({
        [WALKS]: walkList([]), [RUNS]: { data: [run], meta: { may_ask: false, no_model: null, texts: [], subjects: [] } },
        [`${RUNS}/4`]: { data: { ...run, written, read: [], not_written: [] } }, [`${RUNS}/4/comparison`]: { data: [line] },
    }, {}, (page) => assert.ok(page.all('a').some((link) => link.props.href === '/legal/rules/60' || link.text().startsWith('Beside the approved rule Standard rate')), 'the approved rule opens'));

    assert.match(text, /It says something else than the approved rule\s*Beside the approved rule Standard rate, Jan 1, 2026\s*Rate/);
    assert.match(text, /5%[\s\S]*7%/);
    assert.match(text, /Compare the two passages/);
});

test('several approved rules on the matter are each named, and one that begins later with its day', async () => {
    const RUNS = '/legal/jurisdictions/1/rule-research';
    const run = { id: 4, topic: 'value_added_tax', topic_name: { en: 'Tax on sales', ar: 'ضريبة المبيعات' }, state: worded('done', 'Finished'), is_under_way: false, asked_by: 'Example officer', asked_at: '2026-12-20T08:00:00+00:00', why: null, begun_by_officer: false };
    const written = [{ version_id: 90, title: 'Rate of the tax', title_ar: 'نسبة الضريبة', kind_name: worded('rate', 'A rate'), gives: [], provenance: 'ai_proposed', confidence: 0.8, status: 'draft', worded: worded('draft', 'Draft'), stands_on: { passage: 'The rate is seven percent.', to_compare: [] } }];
    const draft = { version_id: 90, title: 'Rate of the tax', title_ar: null, passage: 'The rate is seven percent.' };
    const rule = (id, title, from) => ({ version_id: id, title, title_ar: null, effective_from: from });
    const shown = (says, others) => onPlace({
        [WALKS]: walkList([]), [RUNS]: { data: [run], meta: { may_ask: false, no_model: null, texts: [], subjects: [] } },
        [`${RUNS}/4`]: { data: { ...run, written, read: [], not_written: [] } }, [`${RUNS}/4/comparison`]: { data: [{ draft, approved: null, others, says, differs: [], passages: null }] },
    });

    assert.match(await shown(worded('several', 'Several approved rules speak of this'), [rule(60, 'Standard rate', '2026-01-01'), rule(61, 'Reduced rate', '2026-01-01')]),
        /Several approved rules speak of this\s*Approved: Standard rate, from Jan 1, 2026\s*Approved: Reduced rate, from Jan 1, 2026/);
    assert.match(await shown(worded('later', 'A rule on this is approved and not yet in force'), [rule(62, 'Next rate', '2027-01-01')]),
        /A rule on this is approved and not yet in force\s*Approved: Next rate, from Jan 1, 2027/);
});

/* ── Arabic ────────────────────────────────────────────────────────────────────────────── */

test('in Arabic the parts are Arabic down to the reason', async () => {
    const found = await visit('/legal/sources?part=found', { ...SOURCES, '/legal/observed-sources': foundList([seen({ name_ar: 'قانون ضريبة القيمة المضافة' })]) }, { locale: 'ar' });
    assert.match(found, /قانون ضريبة القيمة المضافة/);
    assert.match(found, /مرصودة فقط/);
    const looking = await visit('/legal/sources?part=looking', LOOKING, { locale: 'ar' });
    assert.match(looking, /12[^\n]*من[^\n]*200[^\n]*اليوم/);
    assert.doesNotMatch(looking, /\bpages\b|legal\.lawSearch/i);
});
