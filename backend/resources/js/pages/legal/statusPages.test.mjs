/*
 * How an entity stands, and one duty with everything behind it: opened and read.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import { givenRecords, legalEntities, unavailable } from '../../testing/legal.mjs';
import { movedOn, stays } from '../../testing/legalCalendar.mjs';
import {
    counts, dutyRow, evaluation, everyEntity, evidence, finding, findings, piece, place, proof, statusReport, wholeDuty, worded,
} from '../../testing/legalDuty.mjs';

const WRITER = ['legal.view', 'legal.manage_obligations'];

async function read(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, { permissions: ['legal.view'], ...options, answers: { '/legal/entities': legalEntities(), ...answers } });
    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

const status = (report, options, look, others = {}) => read('/legal/status', {
    '/legal/status/1': report, '/legal/status': everyEntity(), ...others,
}, options, look);

const duty = (answer, options, look, others = {}) => read('/legal/status/16', {
    '/legal/obligations/16': answer, '/legal/obligations/16/evaluations': { data: [evaluation()], meta: { total: 1 } }, ...others,
}, options, look);

const before = (text, first, second) => {
    assert.ok(text.includes(first), `"${first}" is not on the page`);
    assert.ok(text.includes(second), `"${second}" is not on the page`);

    return text.indexOf(first) < text.indexOf(second);
};

/* ── Every duty of one entity ──────────────────────────────────────────────────────────── */

const mixed = () => [
    dutyRow({ id: 16, status: 'non_compliant', because: worded('accepted_evidence_shows_it_was_not_met', 'Accepted evidence shows that the duty was not met.') }),
    dutyRow({ id: 3, status: 'compliant', title: { en: 'Commercial licence (example)', ar: 'الرخصة (مثال)' }, topic: 'licensing', period_key: '2026', due_on: null, owner: null, rests_on: proof({ kind: 'document', occurred_on: '2026-01-14', valid_until: '2027-01-10', freshness: { age_days: 342, days_left: 19, running_out: true } }) }),
    dutyRow({ id: 2, status: 'not_applicable', title: { en: 'Registration (example)', ar: 'التسجيل (مثال)' }, period_key: 'once', due_on: null }),
];

test('what is confirmed wrong stands above the share, however good the share is', async () => {
    const text = await status(statusReport({ rows: mixed(), confirmed_critical: findings(finding()), score: { state: 'ok', value: '98.00', meta: {} } }));

    assert.ok(before(text, 'Confirmed breaches', 'Duties shown to be met'));
    assert.match(text, /Sales tax return \(example\)\nKuwait, Q3 2026\nAccepted evidence shows that the duty was not met\.\nDue Oct 30, 2026\s*53 days ago/);
    assert.match(text, /98\.00%/);
});

test('an adviser given the standing of the whole entity is led on to the duties they were given, and reads the others by name', async () => {
    const names = { user: givenRecords({ obligation: [3] }, ['obligations'], 'page:compliance_standing') };
    const text = await status(statusReport({ rows: mixed(), confirmed_critical: findings(finding()) }), {}, (page) => {
        const to = page.all('a').map((one) => one.props.href).filter((one) => /^\/legal\/status\/\d/.test(one ?? ''));
        assert.deepEqual([...new Set(to.map((one) => one.split('?')[0]))], ['/legal/status/3']);
    }, { '/auth/me': names.user });

    assert.match(text, /Sales tax return \(example\)/);
});

test('the share says how many of how many, and leaves out what does not apply by name', async () => {
    const text = await status(statusReport({ rows: mixed() }));

    assert.match(text, /Duties shown to be met\n50\.00%/);
    assert.match(text, /1 of the 2 duties that apply\n1 duty does not apply\nJudged on Dec 22, 2026/);
});

test('a duty shows what it rests on, how long that lasts, and never less than its reason', async () => {
    const text = await status(statusReport({ rows: mixed() }));

    assert.match(text, /Commercial licence \(example\)\s*Kuwait, 2026/);
    assert.match(text, /Document, Jan 14, 2026\s*Runs out in 19 days/);
    assert.match(text, /Non-compliant\s*Accepted evidence shows that the duty was not met\./);
    assert.match(text, /Oct 30, 2026\s*53 days ago/);
    assert.match(text, /No date/);
    assert.ok(!text.includes('4711'), 'the number of a row in a table says nothing to a reader');
});

test('evidence that no longer proves anything says so beside the duty', async () => {
    const gone = proof({ standing: worded('rule_changed', 'Accepted under a rule that has changed since.') });
    const text = await status(statusReport({ rows: [dutyRow({ status: 'at_risk', rests_on: gone, evidence_awaiting: 1 })] }));

    assert.match(text, /Accepted under a rule that has changed since\.\s*1 waits for a decision/);
});

test('narrowing the list asks again and leaves what is true of the entity where it was', async () => {
    const report = ({ query }) => (query.get('status') === 'non_compliant'
        ? statusReport({ rows: [mixed()[0]], counts: counts({ total: 3, applicable: 2, compliant: 1, non_compliant: 1, not_applicable: 1 }), topics: ['value_added_tax', 'licensing'] })
        : statusReport({ rows: mixed() }));

    await status(report, {}, async (page) => {
        await page.fill('Status', 'non_compliant');
        assert.equal(page.where().query.status, 'non_compliant');
        assert.match(page.text(), /1 of the 2 duties that apply/);
        assert.ok(!page.text().includes('Commercial licence (example)'));

        await page.click('Clear filters');
        assert.equal(page.where().query.status, undefined);
        assert.match(page.text(), /Commercial licence \(example\)/);
    });
});

test('what nothing is recorded about is in no share, is not called late, and is listed where it is asked for', async () => {
    const untold = dutyRow({
        id: 40, status: 'unknown', period_key: '2025-Q1', due_on: '2025-04-30', owner: null,
        because: worded('nothing_is_recorded_about_it', 'Nothing is recorded about it.'),
    });
    const tally = counts({ total: 4, applicable: 3, compliant: 1, pending: 1, unknown: 1, not_applicable: 1, nothing_recorded: 1 });
    const earlier = {
        state: 'looked', from: '2024-12-01', looked_at: '2026-12-21T01:10:00+00:00', months: 24, nothing_recorded: 1, could_not_tell: 3,
        gaps: [{ code: 'facts_of_then_are_missing', en: 'What “Example rule” asks about is not on record for some earlier periods.', ar: 'ما تسأل عنه القاعدة غير مسجّل.', how_many: 3 }],
    };
    const report = ({ query }) => statusReport({ rows: query.get('due') === 'nothing_recorded' ? [untold] : mixed(), counts: tally, earlier });

    await status(report, {}, async (page) => {
        assert.match(page.text(), /1 of the 2 duties that apply/);
        assert.match(page.text(), /Looked back on Dec 21, 2026 as far as Dec 1, 2024/);
        assert.match(page.text(), /Nothing is recorded about 1 duty of an earlier period\./);
        assert.match(page.text(), /For 3 more, nobody can say whether they were asked for\./);
        assert.ok(!page.text().includes('Q1 2025'));

        await page.click('Open the list');
        assert.equal(page.where().query.due, 'nothing_recorded');
        assert.match(page.text(), /Q1 2025/);
        assert.ok(!page.text().includes('Passed'));
    });
});

test('a piece nobody recorded is named once, with what it holds up and where to record it', async () => {
    const held = [16, 17].map((id) => ({ id, title: { en: `Example duty ${id}`, ar: `التزام ${id}` }, jurisdiction: 'KW', period_key: '2026' }));
    const missing = { obligations_unknown: 2, obligations_undated: 0, pieces_missing: 1, items: [{ ...piece(), obligations: held }] };

    const text = await status(statusReport({ rows: [dutyRow({ status: 'unknown' })], missing }), {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/entities/1/who'));
    });

    assert.match(text, /Employees\nNobody has recorded this for the entity\. Record it on the entity, with where it came from\.\nHolds up Example duty 16, Example duty 17\./);
    assert.match(text, /Open the entity/);
});

test('subjects with no approved rule are listed as unknown and never as met', async () => {
    const uncovered = {
        ...statusReport().data.uncovered, subjects_uncovered: 2,
        jurisdictions: [{ ...place(), coverage_status: 'none', topics_covered: 0, topics: [{ topic: 'employment', why: 'no_approved_rules', periods: [] }, { topic: 'licensing', why: 'part_of_the_year', periods: [{ from: '2026-01-01', to: '2026-03-31' }] }] }],
    };
    const text = await status(statusReport({ uncovered }));

    assert.match(text, /2 subjects have no approved rule/);
    assert.match(text, /Kuwait\nEmployment, Licensing \(Jan 1 – Mar 31, 2026\)/);
});

test('an entity nobody has worked anything out for is unknown, and there is no share of nought', async () => {
    const text = await status(statusReport({ rows: [], score: unavailable('no_obligations_on_record') }));

    assert.match(text, /Nobody can say yet\nNo duty has been worked out for this entity\. That is not the same as owing nothing\./);
    assert.ok(!text.includes('0%'));
});

test('every entity has a line, the one with a confirmed breach first, and choosing it opens it', async () => {
    const entities = everyEntity(
        { id: 1, name: 'First Trading' },
        { id: 2, name: 'Second Trading', confirmed: 1, counts: counts({ total: 2, applicable: 2, non_compliant: 1, at_risk: 1 }) },
    );
    await status(statusReport(), {}, async (page) => {
        assert.ok(before(page.text().split('Every entity')[1], 'Second Trading', 'First Trading'));
        await page.click('Second Trading');
        assert.equal(page.where().query.entity, '2');
        assert.ok(page.asked.some((request) => request.path === '/legal/status/2'));
    }, {
        '/legal/entities': legalEntities({ name: 'First Trading' }, { name: 'Second Trading' }), '/legal/status': entities, '/legal/status/2': statusReport(),
    });
});

test('an entity nothing was worked out for has no counts, because zeros would say that it owes nothing', async () => {
    const entities = everyEntity(
        { id: 1, name: 'First Trading' },
        { id: 2, name: 'Second Trading', planned: true, counts: counts(), score: unavailable('no_obligations_on_record') },
    );
    const text = await status(statusReport(), {}, undefined, {
        '/legal/entities': legalEntities({ name: 'First Trading' }, { name: 'Second Trading' }), '/legal/status': entities,
    });

    assert.match(text.split('Every entity')[1], /First Trading\s*0\s*0\s*0\s*0\.00%\s*Nobody can say yet:\s*Second Trading\s*\(Planned\)/);
});

test('in Arabic the report reads in Arabic and no figure drifts', async () => {
    const report = statusReport({ rows: mixed(), confirmed_critical: findings(finding()) });
    const text = await status(report, { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), []));

    assert.match(text, /مخالفات مؤكدة/);
    assert.match(text, /1 من أصل التزامين منطبقين/);
    assert.match(text, /الكويت، الربع 3 2026/);
    assert.match(text, /مخالف/);
});

test('the control tower lists what is confirmed wrong above its score, whose it is, and links to it', async () => {
    const tower = {
        data: {
            as_of: '2026-12-22T08:00:00+00:00', confirmed_critical: findings(finding()), scope: { jurisdictions_without_a_pack: [] },
            figures: { compliance_score: { state: 'ok', value: '98.00', meta: { numerator: 49, denominator: 50 } } },
        },
        meta: { due_soon_days: 30 },
    };
    const text = await read('/legal', { '/legal/control-tower': tower }, {}, (page) => {
        assert.ok(page.all('a').some((link) => link.props.href === '/legal/status/16?entity=1'), 'the finding does not open');
        assert.ok(page.all('a').some((link) => /^\/legal\/status(\?|$)/.test(link.props.href)), 'the share does not lead to the duties behind it');
    });

    assert.ok(before(text, 'Confirmed breaches', '98.00%'));
    assert.match(text, /Sales tax return \(example\)\nFirst Trading, Kuwait, Q3 2026/);
});

test('the amounts say when a year of books was last read for them', async () => {
    const money = { state: 'ok', value: '120.000', currency: 'KWD', decimals: 3, meta: { worked_out_at: '2026-12-22T08:00:00+00:00' } };
    const tower = {
        data: { as_of: '2026-12-22T08:05:00+00:00', scope: { jurisdictions_without_a_pack: [] }, figures: { compliance_score: { state: 'ok', value: '98.00', meta: { numerator: 49, denominator: 50 } }, tax_recorded: money } },
        meta: { due_soon_days: 30 },
    };

    assert.match(await read('/legal', { '/legal/control-tower': tower }), /Taxes and readiness for an audit were worked out on Dec 22, 2026.* 11:00/);
});

test('a count of the duties that is not known is named with its reason, beside what else could not be measured', async () => {
    const tower = {
        data: {
            as_of: '2026-12-22T08:00:00+00:00', scope: { jurisdictions_without_a_pack: [] },
            figures: {
                compliance_score: { state: 'ok', value: '98.00', meta: { numerator: 49, denominator: 50 } },
                obligations_overdue: { state: 'ok', value: '2' },
                obligations_due_soon: { state: 'unavailable', value: null, reason: 'data_not_available', detail: 'Nobody kept the dates.', detail_ar: 'لم تُحفظ المواعيد.' },
            },
        },
        meta: { due_soon_days: 30 },
    };

    assert.match((await read('/legal', { '/legal/control-tower': tower })).replace(/[\u2066-\u2069]/g, ''), /30 days[^]*Nobody kept the dates\./);
});

/* ── One duty ──────────────────────────────────────────────────────────────────────────── */

test('a duty opens on its status, why, and how far off its date is', async () => {
    const text = await duty(wholeDuty({ evidence: [evidence()] }));

    assert.match(text, /Kuwait, Q3 2026\nDue\nDec 31, 2026\s*In 9 days\nPending\s*The duty applies and nothing accepted shows yet that it was met\./);
    assert.match(text, /Counted from\nThe end of the period, Sep 30, 2026/);
    assert.match(text, /Dated by\nDate of the return, version 2026\.02/);
    assert.ok(!text.includes('Moved from'));
});

test('a duty is said to be of the entity that owes it, whichever entity is in view', async () => {
    const text = await duty(wholeDuty({ legal_entity_id: 2, legal_entity: 'Second Trading', legal_entity_ar: 'الثانية للتجارة' }));

    assert.match(text, /Second Trading\n[^]*Kuwait, Q3 2026\nDue\nDec 31, 2026/);
    assert.ok(!text.split('Kuwait, Q3 2026')[0].includes('First Trading'), 'the entity in view does not owe it');
});

test('a date its rule moved says from which day off, and one the rule leaves there says so', async () => {
    const holiday = { ...worded('holiday', 'Official holiday', 'عطلة رسمية'), holiday: { name: 'Example holiday', name_ar: 'عطلة تجريبية' } };
    const moved = { day: { ...worded('working', 'Working day'), holiday: null }, moved_from: { on: '2026-12-30', day: holiday }, says: movedOn };

    const text = await duty(wholeDuty({ due_day: moved }));
    assert.match(text, /Dec 31, 2026\s*In 9 days\n[^]*\nIt would have fallen on a day off there\. The rule that dates it moves it to the next working day\./);
    assert.match(text, /Dated by\nDate of the return, version 2026\.02\nMoved from\nExample holiday, Dec 30, 2026/);

    const kept = await duty(wholeDuty({ due_day: { day: holiday, moved_from: null, says: stays } }));
    assert.match(kept, /In 9 days\n[^]*\nThis is a day off there\. The rule that dates it does not say whether the date moves, so it has not been moved\./);
    assert.ok(!kept.includes('Moved from'));

    assert.match(await duty(wholeDuty({ due_day: moved }), { locale: 'ar' }), /نُقل من\nعطلة تجريبية، 30 ديسمبر 2026/);
});

test('a date that passed says how long ago, and a duty that is met says nothing of the kind', async () => {
    assert.match(await duty(wholeDuty({ due_on: '2026-10-30', is_overdue: true, status: { status: 'at_risk' } })), /Oct 30, 2026\s*53 days ago/);
    assert.ok(!(await duty(wholeDuty({ due_on: '2026-10-30', status: { status: 'compliant' } }))).includes('days ago'));
});

test('a duty without a date says which piece is missing and where it is supplied', async () => {
    const gap = piece({ stops: 'date', input: null, fact_key: null, why: worded('the_filing_rule_names_no_dating_rule', 'The filing rule does not name the rule that dates it.'), remediation: { ...worded('correct_the_rule', 'The rule has to be corrected.'), path: '/legal/sources' } });
    const text = await duty(wholeDuty({ due_on: null, due_from: null, due_by_rule: null, missing: [gap] }));

    assert.match(text, /Due\nNo date\n[^]*\nThe filing rule does not name the rule that dates it\./);
    assert.match(text, /The due date\n.*The rule has to be corrected\.\nOpen the sources/);
});

test('the rule is followed to the text it quotes and to how far anybody checked it', async () => {
    const text = await duty(wholeDuty({ meta: { rule_trust: { verification: worded('unverified', 'Nobody has compared it with the official text.'), is_stale: true, has_undecided_change: true, sources: [] } } }));

    assert.match(text, /It applies\nWhat is recorded about this entity meets the conditions of the rule\./);
    assert.match(text, /Version 2026\.01\. It rests on Article 3 of Example sales tax law\./);
    assert.match(text, /Approved, and in force for this period\. Nobody has compared it with the official text\. A text behind this rule was not read in time\. A text behind this rule has changed/);
});

test('a reader sees the evidence and has nothing to press', async () => {
    const text = await duty(wholeDuty({ evidence: [evidence({ review_state: 'awaiting', reviewed_by: null, standing: worded('awaiting_a_decision', 'Waiting for somebody to accept or refuse it.') })] }), {}, (page) => {
        for (const act of ['Accept', 'Refuse', 'Record evidence', 'Ask for another status', 'Give it to somebody', 'Close the duty']) {
            assert.equal(page.all('button').filter((one) => one.text().trim() === act).length, 0, act);
        }
    });

    assert.match(text, /EXAMPLE-RECEIPT-1\s*Filing receipt, Seen by the person who recorded it/);
    assert.match(text, /Waiting for somebody to accept or refuse it\./);
});

test('recording evidence sends what it is and what it shows, and nothing that was left empty', async () => {
    await duty(wholeDuty(), { permissions: WRITER }, async (page) => {
        await page.click('Record evidence');
        await page.fill('What it is', 'filing_receipt');
        await page.fill('Reference', 'EXAMPLE-RECEIPT-9');
        await page.click('Record it');

        const { body } = page.asked.find((request) => request.method === 'POST');
        assert.deepEqual(body, { kind: 'filing_receipt', shows: 'fulfilment', reference: 'EXAMPLE-RECEIPT-9', provenance: 'observed' });
        assert.equal(page.asked.filter((request) => request.method === 'GET' && request.path === '/legal/obligations/16').length, 2, 'the duty was not read again');
    }, { 'POST /legal/obligations/16/evidence': { data: { id: 2 } } });
});

test('a refusal is said in words and what was typed stays', async () => {
    const refusal = () => Response.json({ message: 'No.', problems: ['the_reviewer_is_the_recorder'], refusals: [worded('the_reviewer_is_the_recorder', 'Somebody else has to accept it.')] }, { status: 422 });
    const waiting = evidence({ review_state: 'awaiting', reviewed_by: null, standing: worded('awaiting_a_decision', 'Waiting for somebody to accept or refuse it.') });

    await duty(wholeDuty({ evidence: [waiting] }), { permissions: WRITER }, async (page) => {
        await page.click('Accept: EXAMPLE-RECEIPT-1');
        await page.fill('Note', 'Read against the receipt.');
        await page.fire(page.all('button').filter((one) => one.text().trim() === 'Accept').at(-1), 'click');
        assert.match(page.text(), /Somebody else has to accept it\./);
    }, { 'POST /legal/obligations/16/evidence/1/accept': refusal });
});

test('a judgement in place of the status is shown as one, with what the record itself says', async () => {
    const override = { id: 7, overridden_from: 'pending', status: 'at_risk', reason: 'The filing portal has been down for a week.', state: 'in_force', requested_by: 'Example owner', requested_at: '2026-12-20T08:00:00+00:00', decided_by: 'Example approver', decided_at: '2026-12-21T08:00:00+00:00', until: null, ended_at: null, ended_because: null, approval_id: 3 };
    const text = await duty(wholeDuty({ status: { status: 'at_risk', worked_out_status: 'pending', override }, overrides: [override] }));

    assert.match(text, /Judged by Example owner on Dec 21, 2026: "The filing portal has been down for a week\." Worked out from the record it would read "Pending"\./);
    assert.match(text, /"At risk" in place of "Pending"\n[^]*\nIn force/);
});

test('another status can be asked for with a reason, and "met" is not among the choices', async () => {
    await duty(wholeDuty(), { permissions: WRITER }, async (page) => {
        await page.click('Ask for another status');
        const offered = page.all('option').map((one) => one.text().trim());
        assert.ok(offered.includes('At risk'));
        assert.ok(!offered.includes('Compliant') && !offered.includes('Pending'), 'met, or what it already is, was offered');
    });
});

test('an old answer is worked out again from what was kept with it', async () => {
    const replay = { data: { evaluation: 5, verdict: 'the_same', said: { en: 'The same rule on the same readings gives the same answer.', ar: 'الجواب نفسه.' }, status: 'pending', because: null, applicability: 'yes', problems: [] } };

    await duty(wholeDuty(), {}, async (page) => {
        assert.match(page.text(), /Pending, as of Dec 22, 2026\n.*\nNightly check\n/);
        await page.click('Work it out again');
        assert.match(page.text(), /The same rule on the same readings gives the same answer\./);
    }, { '/legal/obligations/16/evaluations/5/replay': replay });
});

test('whoever was asked to step in can answer, and nobody else is offered it', async () => {
    const asked = { id: 1, raised_at: '2026-12-20T08:00:00+00:00', raised_by: null, raised_to: 'Example reader', raised_to_id: 99, reason: 'Nobody answered.', answered_at: null, answered_by: null };
    const text = await duty(wholeDuty({ escalations: [asked] }));

    assert.match(text, /Example reader was asked to step in on Dec 20, 2026, because nobody answered the reminders/);
    assert.ok(!text.includes('Answer that you are on it'));
});

test('a duty of another entity is not here, which is not an error', async () => {
    const text = await duty(() => Response.json({ message: 'Not found.' }, { status: 404 }));

    assert.match(text, /This duty is not here/);
    assert.ok(!/went wrong/i.test(text));
});

test('in Arabic a duty reads in Arabic and no figure drifts', async () => {
    const text = await duty(wholeDuty({ evidence: [evidence()] }), { locale: 'ar' }, (page) => assert.deepEqual(page.driftingFigures(), []));

    assert.match(text, /بعد 9 أيام/);
    assert.match(text, /تُحسب المهلة من\nنهاية الفترة، /);
    assert.match(text, /مقبول، وما زال يُثبت الوفاء\./);
});

/* ── Where a duty no rule produced came from ───────────────────────────────────────────── */

test('a duty recorded from a paper says which in the reader\'s language, and leads to it', async () => {
    const byHand = (over) => wholeDuty({
        origin: 'manual', recorded_by: 'Example officer', manual_provenance: 'Renewal of document 37, version 1.', contributions: [], ...over,
    });
    const from = {
        en: 'It rests on document 37, which ends on 28 February 2027.', ar: 'يستند إلى المستند رقم 37، وآخر يوم فيه 28 فبراير 2027.',
        link: '/legal/documents/37?entity=1',
    };
    const leads = (page, words) => page.all('a').find((link) => link.text().includes(words))?.props.href;

    const english = await duty(byHand({ came_from: from }), {}, (page) => assert.equal(leads(page, 'It rests on document 37'), from.link));
    assert.match(english, /Recorded by Example officer, and not worked out from a rule\.\s+It rests on document 37, which ends on 28 February 2027\./);
    assert.ok(!english.includes('Renewal of document 37'), 'the stored note repeats it');

    const arabic = await duty(byHand({ came_from: from }), { locale: 'ar' }, (page) => assert.equal(leads(page, 'يستند إلى المستند'), from.link));
    assert.ok(!arabic.includes('Renewal'));

    // One read off the company's own record was recorded by nobody, and no empty name is printed for it.
    const licence = { en: 'It rests on a licence on the company\'s own record.', ar: 'يستند إلى ترخيص في سجل الشركة.', link: '/legal/entities/1' };
    const read = await duty(byHand({ recorded_by: null, came_from: licence }), {}, (page) => assert.equal(leads(page, 'It rests on a licence'), licence.link));
    assert.ok(!read.includes('Recorded by'), read);

    // What a person wrote about it is shown as they wrote it, and a paper nobody may be told about is not hinted at.
    assert.match(await duty(byHand({ came_from: null, manual_provenance: 'Asked for by the landlord.' })), /Asked for by the landlord\./);
    assert.match(await duty(byHand({ came_from: null, manual_provenance: null })), /not worked out from a rule\.\n/);
});
