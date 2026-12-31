#!/usr/bin/env python3
"""wave.py OUT.js LANES KEY… — writes the workflow for these pieces, in this order, out of tools/design-wave.js. LANES as 'web,web,phone,web+phone'."""
import json, os, sys
P = {}
def taken(key):
    """The piece as it goes on here: what another machine handed over of it (over.py) stands for its parts."""
    try: over = json.load(open(f'/tmp/premier-v4/wt/design/docs/design/handoff/over/{key}.json', encoding='utf8'))
    except FileNotFoundError: over = {}
    return {**P[key], **over}
def piece(key, center, port, title, parts=(), judge=(), say='', runs=(), phone=False, effort=None, left=(), settled=()):
    P[key] = {k: v for k, v in dict(key=key, center=center, port=port, title=title, say=say, runs=list(runs), phone=phone, effort=effort, left=list(left), settled=list(settled),
        parts=[dict(pages=a, say=b) for a, b in parts], judge=[dict(pages=a, say=b) for a, b in judge]).items() if v not in ('', None, False, [])}

L = 'The names here are without `legal.`.'
piece('dl2', 'legal', 8501, 'rules, what keeps them, and what would happen if (32 pages)', say=L + ' Twelve pages have their line already (`notes/dl2.md`).', parts=[
    ('`controls.module` and `technology.module` (one file), `controls.record`, `controls.requirement`, `technology.record`, `technology.requirement`', 'The first window of an area stands; the fifteen panels under it (`components/legal/compliance/panels/`, `RegisterSection`, `RequirementsOfEvery`, `RegistersOfEvery`, `EachCompany.vue`) are the old ones. What fails leads, what was shown to hold is one line, the rest is folded with its name.'),
    ('`simulator`, `scenario`, `guardrails`, `guardrail-policy`, `guardrail-decision`, `guardrail-policy-write`, `governance`', ''),
    ('`industries`, `industry-coverage`, `monitoring`, `discovery`, `discovery.duties`, `by-country`, `by-country-records`, `presence`, `rule.write`', 'Coverage is a map of what is known and what is not, and what is not covered is told first.'),
], judge=[
    ('`rules`, `rule`, `rule.write`, `jurisdictions`, `jurisdiction`, `sources`, `source`, `change`, `monitoring`, `discovery`, `discovery.duties`', ''),
    ('`controls`, `controls.module`, `controls.record`, `controls.requirement` and the same four of `technology`, `governance`, `industries`, `industry-coverage`', ''),
    ('`simulator`, `scenario`, `scenarioCompare`, `guardrails`, `guardrail-policy`, `guardrail-decision`, `guardrail-policy-write`, `by-country`, `by-country-records`, `presence`', ''),
])
piece('dl3', 'legal', 8502, 'the companies, their papers and their contracts (23 pages)', say=L + ' All 23 pages have their line (`notes/dl3.md`).', parts=[
    ('what `notes/dl3.md` names as left, over all 23 pages', 'Five dialogs were never seen because the world holds no record for them: look at each in a small page of its own or with an answer given by hand, and say so in `looked`. `useLegalScope.js` leads to "not found" when the company is changed on the page of a record: it goes to the register of that record instead. Then go over all 23 as the owner would, and rethink those that are the old order in new clothes.'),
], judge=[
    ('`entities`, `entities-compared`, `entity` (its nine parts), `entity-day`, `entity-file`, `entity-access`, `related-parties`, `related-party`, `onboarding`, `onboarding.steps`, `settings`', ''),
    ('`documents`, `document`, `decision`, `letter`, `correspondence`, `agreements`, `agreement`, `contractTexts`, `contractText`, `redacted-copy`, `data-rooms`, `data-room`', ''),
])
piece('dc0', 'dashboard', 8503, 'the main dashboard and its tools, the closing and the audit (20 pages; the closing has the centre `closing` and its own files)', say='All twenty have their line (`notes/dc0.md`).', parts=[
    ('what `notes/dc0.md` names as left, over all twenty', 'The dashboard is the first thing the owner sees every morning: hold it against `docs/design/handoff/pictures/web-home` with the eyes of somebody who pays for it, and make it the best page of the house. Then the closing and the audit: what stands between today and a closed month. Seen by the lead on `/insights`: a decision is sent with `follow_up_on` where it went without it before (what the server is asked does not change: a day nobody chose is not sent), and the Latin name of a company in an Arabic heading wants its isolation, for its full stop jumps to the wrong end.'),
], judge=[
    ('`dashboard` (every arrangement, its panels, the way one is built), `dashboards`, `reports` with its catalogue, `exports`, `targets`, `definitions`', ''),
    ('`insights`, `decisions`, `statistics`, `explorer`, `abc`, `subscriptions`; and of the centre `closing`: `legal.closing`, `legal.closing.period`, `legal.closing.people`, `legal.audit`, `legal.audit.year`, `legal.audit.check`, `legal.audit.finding`, `legal.audit.comparison`', ''),
])
S = 'The names here are without `strategy.`.'
piece('ds1', 'strategy', 8504, 'brands, rivals, presence and what we know (28 pages)', say=S + ' All 28 have their line (`notes/ds1.md`).', parts=[
    ('`rivals`, `rival`, `rivalsCompare`, `rivalsChanges`, `sources`, `coverage`, `assets`, `presence`, `brandScore`, `reputation`', 'The note names what is weak in each (the head of a rival, what leads the sources and the coverage, the table of assets, the comparisons, signals that are half empty) and two changes that were laid down: the note of the rose wants its word `strategy.parts.score.note`, and `Posts` of the reputation wants an axis.'),
    ('`brands`, `brand`, `budget`, `find`, `finds`, `watchlist`, `watchlists`, `watched`, `research`, `run`, `knowledge`, `readPage`, `exclusions`, `gaps`, `accountability`, `channels`, `presenceSite`, `presenceAdvice`', 'They stand; look at each as the owner would, rethink those that are the old order in new clothes, and have all of them proven, for no proof ran over most of them.'),
], judge=[
    ('`rivals`, `rival`, `rivalsCompare`, `rivalsChanges`, `presence`, `presenceSite`, `presenceAdvice`, `brandScore`, `channels`, `reputation`, `brands`, `brand`, `assets`, `gaps`', ''),
    ('`knowledge`, `sources`, `readPage`, `watchlists`, `watchlist`, `watched`, `research`, `run`, `finds`, `find`, `coverage`, `exclusions`, `budget`, `accountability`', ''),
])
W = 'The names here are without `workforce.`.'
piece('dw1', 'workforce', 8505, 'the academy, the studio, the skills and the rooms (24 pages)', say=W + ' All 24 have their line (`notes/dw1.md`).', parts=[
    ('what `notes/dw1.md` names as left, over all 24', 'The dialogs it lists were never pictured: open each. The dialog that moves somebody wants a title that says who goes where, and `PickSeveral` a list of the house and not a bare one. Then go over all 24 as the owner would, and rethink those that are the old order in new clothes.'),
], judge=[
    ('`academy`, `academyEmployee`, `trial`, `materials`, `material`, `exercises`, `feedback`, `lessons`, `lesson`, `skills`, `skill`, `skillReviews`', ''),
    ('`studio`, `studio.new`, `studio.version`, `studio.compare`, `studio.preview`, `studio.templates`, `studio.template`, `rooms`, `rooms.arrange`, `rooms.versions`, `employee.look`, `look`', ''),
])
E_ = 'The names here are without `enterprise.`.'
piece('dn1', 'enterprise', 8506, 'the nine areas of the connected companies (13 pages, 102 views)', say=E_ + ' All 13 have their line (`notes/dn1.md`).', parts=[
    ('the front page, `integrations`, `data`, `marketing`, `commerce` with all their views', 'The note names what is weak: a lead that repeats the counts of the blocks beside it (the audit, the connected systems, the campaigns), much that stands only behind "a row".'),
    ('`treasury`, `supply`, `technology`, `excellence` with all their views, `settings`, `weights`, `alert`, `request`', 'The settings say "company by company" twice. The note names the rest.'),
], judge=[
    ('the front page, `integrations`, `data`, `marketing`, `commerce`, `settings` and every view of them', ''),
    ('`treasury`, `supply`, `technology`, `excellence`, `weights`, `alert`, `request` and every view of them', ''),
])
piece('df0', 'finance', 8507, 'finance, the group and the treasury (22 pages; the treasury has the centre `treasury` and its own files)', say='All were built; some lines carry a judgement and some want their words still.', parts=[
    ('all 22: `finance`, `invoices`, `invoice`, `consolidation` with its pages, `cash`, `payments`, `cash-flow`', 'Money is what the owner looks at most. Hold `finance` against `docs/design/handoff/pictures/web-finance`, then each of the others against it, rethink what is the old order in new clothes, and complete every line.'),
], judge=[
    ('`finance`, `invoices`, `invoice`, and of the centre `treasury`: `cash`, `payments`, `cash-flow`', 'A judge before you wrote words for most of these on 29 December, before the last mending: look anew, and write your own where the page is another one now.'),
    ('`consolidation` and every page under it', 'The same.'),
])
piece('ma0', 'dashboard', 8508, 'the app: the dashboard, finance and treasury (32 screens; centres `dashboard`, `finance`, `treasury`, each with its own files)', phone=True, say='All 32 have their line (`notes/ma0.md`), and the kit of the app came out of this piece (`docs/design/PHONE.md`).', parts=[
    ('what `notes/ma0.md` names as left, over all 32', 'The sheets and parts of the kit without a line; the page of the pairs, where two of five lists lie beyond the edge at 390; the reasons for its two proofs. Then go over the 32 as the owner would, telephone in hand and in the street: what do they want first in the morning, and is it there without scrolling. Look at `DashboardScreen` and `FinanceScreen` on a tablet as well (834 and 1194 wide): two columns where the room is there.'),
], judge=[
    ('DashboardScreen, PanelScreen, DashboardsScreen, InsightsScreen, DecisionsScreen, StatisticsScreen, ExplorerScreen, DefinitionsScreen, ConcentrationScreen, SubscriptionsScreen, TargetsScreen, ReportsScreen, ExportsScreen, SearchScreen, RecordDetailScreen, the filters', ''),
    ('FinancePage, FinanceScreen, InvoicesScreen, AccountKindsScreen, CashFlowScreen, PaymentsScreen and every screen of the group (GroupsScreen … GroupEntriesScreen, PaperScreen, VersionsScreen)', ''),
])
# Built in the first round, before the owner's last word.
F = 'Built in the first round, before the owner\'s last word, and given the new look by the foundation since.'
piece('dl1', 'legal', 8509, 'taxes and filings (29 pages)', say=L + ' Finished and judged once; its judge changed ten pages much, and those were never judged by another.', judge=[
    ('the first fifteen of the 29 lines in `docs/design/coverage/done/legal.dl1.json`', '`git log` of `judge-dl1` tells which ten were changed much: look at those with the most care. Your words take the place of the older judgement.'),
    ('the other fourteen of the 29 lines in `docs/design/coverage/done/legal.dl1.json`', 'The same.'),
])
piece('dl0', 'legal', 8510, 'the front rooms of the law, its risks and its cases (18 pages)', say=L + ' ' + F, judge=[
    ('`overview` (the control tower), `status`, `duty`, `calendar`, `inbox`, `inbox.everybody`, `approvals`, `outside`, `workspace`', ''),
    ('`reviews`, `review`, `legalHistory`, `officer`, `officerRun`, `risks`, `risk`, `cases`, `case`', ''),
])
piece('ds0', 'strategy', 8511, 'the front rooms of the strategy, its board and its plans (18 pages)', say=S + ' ' + F, judge=[
    ('`tower`, `officer`, `workspace`, `office`, `briefings`, `briefing`, `brief`, `warRoom`, `boardSession`', ''),
    ('`decisions`, `decision`, `request`, `plans`, `plan`, `objectives`, `health`, `settings`, `onboarding`', ''),
])
piece('dw0', 'workforce', 8512, 'the office of the AI employees: who works on what (22 pages)', say=W + ' ' + F + ' No page of it has a line yet.', parts=[
    ('the front page `workforce`, `office`, `tower`, `tower.count`, `day`, `organisation`, `employees`, `employee`, `people`, `person`, `mine`', 'Hold each against the brief: is it thought anew, or the old order in new clothes? What is thought anew gets its line, what is not is rethought first. The portraits and the office with its rooms stay as they are.'),
    ('`work`, `work.item`, `results`, `results.item`, `meetings`, `meetings.one`, `messages`, `messages.one`, `ask`, `approvals`, `approvals.one`', 'The same.'),
], judge=[
    ('all 22 pages of the piece', ''),
])
piece('dt0', 'settings', 8513, 'the settings of the house (20 pages)', say=F + ' No page of it has a line yet.', parts=[
    ('`settings`, `admin.users`, `admin.roles`, `admin.permissions`, `admin.companies`, `admin.brands`, `admin.recoveries`, `admin.recovery`, `admin.audit`, `admin.files`', 'Hold each against the brief: is it thought anew, or the old order in new clothes? What is thought anew gets its line, what is not is rethought first.'),
    ('`admin.integrations`, `admin.odoo`, `admin.sync`, `admin.dataQuality`, `admin.reconciliation`, `admin.accounts`, `admin.thresholds`, `admin.ai`, `admin.benchmarks`, `admin.errors`', 'The same. `admin.integrations` is weak on the phone and is named by the owner: at 390 every service is one row that says whether it answers, what it is for and since when, and opens.'),
], judge=[
    ('all twenty', ''),
])
piece('de0', 'entrance', 8514, 'the way in, the assistant and the notices (12 pages; the assistant has the centre `assistant` and its own files)', say=F, judge=[
    ('`login`, `password`, `unreached`, `forbidden`, `not-found`, InvitationPage, RecoverPage, RoomPage, StopRecoveryPage, `server`, `assistant`, `notifications`, and every part, dialog and step of them that has a line of its own', 'The door is the first thing anybody sees of the house. The assistant is asked a real question and its answer is looked at, with a drawing and with a refusal.'),
])
piece('dg0', 'sales', 8515, 'sales, customers, stock, supply and forecasts (19 pages; centres `sales`, `customers`, `stock`, `supply`, `forecasts`, each with its own files)', say=F + ' No page of it has a line yet.', parts=[
    ('`sales`, `orders`, `order`, `customers`, `customer`, `outlook`, `budgets`, `what-if`, `reorder`', 'Hold each against the brief and against `docs/design/handoff/pictures/web-order`: is it thought anew, or the old order in new clothes? What is thought anew gets its line, what is not is rethought first.'),
    ('`inventory`, `products`, `product`, `stock`, `deliveries`, `delivery`, `purchase-orders`, `purchase-order`, `suppliers`, `supplier`', 'The same.'),
], judge=[
    ('all nineteen', ''),
])

if __name__ == '__main__':
    # A proof of every page that stood when the wave began: "RUN PARTSFILE" in tmp/wave/proof.txt, the parts as specs.py names them.
    try:
        run, parts = open('/tmp/premier-v4/tmp/wave/proof.txt').read().split()
        for words in map(str.split, open(parts)):
            if words[0] in P: P[words[0]]['runs'] = [f"{run} {' '.join(words[1:])}: every page of the piece that had its line, as it stood before this wave began (`told.sh {run} {' '.join(words[1:])}`)"]
    except FileNotFoundError: pass
    out, lanes, keys = sys.argv[1], [one.split('+') for one in sys.argv[2].split(',')], sys.argv[3:]
    try:
        from waves import more; more(piece)
    except ImportError: pass
    s = open('/tmp/premier-v4/tools/design-wave.js', encoding='utf8').read().replace('__DATA__', json.dumps(dict(lanes=lanes, pieces=[taken(k) for k in keys]), ensure_ascii=False, indent=1))
    open(out, 'w', encoding='utf8').write(s)
    print(out, len(keys), 'pieces', sum(len(taken(k).get('parts', [])) + len(taken(k).get('judge', [])) + 2 for k in keys), 'agents at most')
