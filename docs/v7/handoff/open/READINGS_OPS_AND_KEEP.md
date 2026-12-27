# What the independent readings of `ops` and `keep` found, and what is not mended yet

Both pieces are built and joined. On 27 December 2026 the mending of these findings had begun and was stopped, because the account ran out. **None of them is mended in the tree.** What was begun for `ops` lies beside this page as `ops-mending-begun.patch`: it does not run yet as it is, so read it and take from it what helps. Mend each with a test that is red before, then take the finding out of this page.

## `ops`

### ops-1 (high): A step that did not happen yet to anybody is told as 'recorded by nobody', and the process then ends without it

- **Where:** backend/app/Domain/Enterprise/Operations/Looks.php:152 (with Intelligence/Process/Template.php endsSeen)
- **What happens:** Ten paid orders, each with a parcel at a connected carrier, none delivered: told as 10 cases, 0 open, usual 0.1 hours, 100% as meant, and 'Delivered is recorded by nobody'. When one arrives, 9 are open. A posted Odoo bill marked not_paid: the purchase is told as ended after 61 hours, although 'paid' is in the usual end.
- **What was promised:** Brief: 'no process invents a step it has not seen'. RULES §3: 'Nothing found' and 'not asked', 'zero' and 'unknown' are told apart everywhere. An order is not money.
- **How it was shown:** True
- **What would mend it:** Let each MakesCases say which steps it could see: a step is unseen only when no source of that dataset (or no book) could tell it, not when no row has it in the span. Until then, never drop a step from an end because of unseen. The same fault sits in every maker with an end (OrderToCash, OrderInTheBooks, ProcureToPay, Fulfilment, ImportToStock, SupplierOrders) and in Template::required.

### ops-2 (high): The cost of one finished case is brought down by cases that have only begun, and is told as sure

- **Where:** backend/app/Domain/Enterprise/Operations/Costs.php:55-65
- **What happens:** Ten finished repairs cost 1 + 9 = 10 KWD each, and ten more have only had the first step of 1 KWD. By hand one finished repair costs 10. The page says '5.5 KWD', without an estimate mark, under 'For each finished case', and a target of at most 6 KWD is told as 'Met'. The more new work there is, the cheaper it looks.
- **What was promised:** RULES: nothing missing or estimated is told as sure. D08.06: cost per outcome. The tile itself says 'For each finished case'.
- **How it was shown:** True
- **What would mend it:** Mining::paid should keep the costs of cases ended here apart from the others, and Costs should divide only those by the finished cases that carry a cost. HowWorkRunsTest holds '~3.909 KWD' with the open case c1 in it, so that expected value has the same fault. The figure also feeds TodayView, BesideView, targets and their 'was'.

### ops-3 (high): A parcel that is told as tried three times counts as delivered at the first try, and the score is 100

- **Where:** backend/app/Domain/Enterprise/Operations/Cases/Fulfilment.php:54 and OperationalScore.php:127,130
- **What happens:** Four parcels have tries = 3, first_try_at and a failure on their own row, but no parcel events. The score shows 'Delivered at the first try 100' and 'Without doing it again 100', with a total of 100 at 81.82% covered. Processes whose steps can never repeat (approvals, purchases, freight) also give a sure 100 for 'Without doing it again'.
- **What was promised:** §11.1: missing applicable metrics degrade confidence and may make the score unavailable rather than artificially improving it. DATASETS: parcels carry tries, first_try_at and failure.
- **How it was shown:** True
- **What would mend it:** Take tries, first_try_at and failure into the case. Count only parcels whose source tells tries, and leave the part unknown where none does. For right_first, count only processes that can show work done again. TodayView, ProcessView and BesideView show the same nought for 'done again'.

### ops-4 (high): Two parcels with the same key at two sources become one, and one parcel told by a shop and a carrier becomes two

- **Where:** backend/app/Domain/Enterprise/Operations/Cases/Fulfilment.php:40
- **What happens:** Source one has parcel '77' for order 1, delivered. Source two has another parcel '77' for order 900, made on 10 May and not delivered. Only the first is counted and the undelivered one is gone. The other way round, a shop tells 'shipment-1' and a carrier 'TRACK9' for the same order 1: two cases stand, one of them open for ever.
- **What was promised:** RULES §3: 'A key of the source is only unique in that source.' The class itself says: 'Where a shop and a carrier both tell of one parcel it is one case.'
- **How it was shown:** True
- **What would mend it:** Join two rows by the tie both have to the same order (and carrier), as OrderToCash does, and never by an equal key alone. Where nothing ties them, both stand and it is said that they may be one.

### ops-5 (high): The time of a team of one person can be read beside the large team

- **Where:** backend/app/Domain/Intelligence/Process/Mining.php:461-467 and Views/ProcessView.php:206
- **What happens:** Hall A has 6 people and one desk has 1 person, 25 cases each. The desk is left out of the teams table. But 'What goes with a longer time' says: team hall a, 25 cases, 48 hours with it, 5 hours without it. The 5 hours are those of the one person. Their number of cases follows from 50 steps in all less the 25 shown.
- **What was promised:** Brief: 'teams and not people: under five people nothing is shown by team, and nobody is ranked'. D08.08: no intrusive individual monitoring.
- **How it was shown:** True
- **What would mend it:** Do not take a team as a trait in Mining::marks. Where a team is hidden, show no count of the others from which it can be subtracted: show teams only when no team is hidden, or when the hidden ones together have at least five people.

### ops-6 (high): An order that began more than 90 days before the span is missing, so the slowest cases vanish and none is told as open

- **Where:** backend/app/Domain/Enterprise/Operations/Looks.php:33 and the its() of each record maker
- **What happens:** An order of 5 January that was never delivered is looked at over 1 to 15 May, beside one order of May. The page says 1 case, 0 open, and nothing under 'what is not whole' says that an older one was left out. A purchase paid after 120 days is lost in the same way, so slow payers make the process look fast. EventsTold reads a case from its beginning; the records do not.
- **What was promised:** Brief: 'a case that began before the span is not fast'. The page's method says 'Cases that moved in these days'. The class says what began earlier is 'told', and it is not.
- **How it was shown:** True
- **What would mend it:** its() should also take records that are still open or whose last step falls in the span, whatever their first day. Where that is too many, count the older open ones and say the number under not_whole. Holds for OrderToCash, OrderInTheBooks, ProcureToPay, Fulfilment, SupplierOrders, ImportToStock, SoftwareDelivery and Approval.

### ops-7 (high): An order counts as finished when a tenth is paid and one of its two parcels has arrived

- **Where:** backend/app/Domain/Enterprise/Operations/Cases/OrderToCash.php:66-70
- **What happens:** An order of 100 KWD whose payment_state is partly_paid, with one charge of 10 KWD and two parcels, one delivered and one on its way. It is told as 'Ordered, Paid, Delivered', ended 1, open 0. The first charge makes it paid, and max(delivered_at) skips the parcel that has no day.
- **What was promised:** Brief: no process invents a step it has not seen. RULES: no missing thing is told as sure; what is not paid is not money.
- **How it was shown:** True
- **What would mend it:** Paid is the moment at which the captured sum reached the total of the order, or none. Delivered needs every parcel that is not cancelled to have its day (case when bool_and(delivered_at is not null) then max(...)). By reading only, max(s.date_done) has the same fault in OrderInTheBooks and ProcureToPay, where a back order is still open.

### ops-8 (medium): The score of a company is 27 for one reader and 100 for another, and says it is as sure

- **Where:** backend/app/Domain/Enterprise/Operations/OperationalScore.php:104
- **What happens:** Ten parcels are late and failed once; one repair was in time. With the right to supply the score is 27.28 at 81.82% covered. Without that right the same company shows 100 at 63.64% covered, still a score. Only a gap line says that one process is closed. A process still being read or failed is dropped by the same filter, so a long log would lift the score too.
- **What was promised:** Brief: 'what is missing lowers confidence and at some point leaves no score'. §11.1: missing applicable metrics may make the score unavailable rather than artificially improving it.
- **How it was shown:** True
- **What would mend it:** When a process of the company is closed to the reader, waiting or failed, make every part that sums over processes (in_time, right_first, as_agreed) not known, or give no score, and say why in the tile.

### ops-9 (medium): One person takes a missed target out for the whole span with an exception of one day, and a target is judged on days before it counted

- **Where:** backend/app/Domain/Enterprise/Operations/Targets.php:53-59
- **What happens:** Target: 24 hours, in force from 15 May. All cases ran from 4 to 9 May and took 120 hours. It is told as 'Missed' over 1 to 15 May, although no case falls after its first day. Then the owner of the target alone records an exception for 15 May only (201): the whole span becomes 'Excepted', and it leaves the list of what stands out and the score.
- **What was promised:** Brief: 'a target nobody agreed is no target'. Report: 'Two people for each time and target'. The code: 'Some days on which a target is not asked ... changes neither the target nor what was measured'.
- **How it was shown:** True
- **What would mend it:** Measure over the days on which the target counts, without the excepted ones, and judge those. Say 'excepted' only when no day is left. Otherwise show the value with the exception beside it.

### ops-10 (medium): A second log that began later makes its cut-off cases look fast

- **Where:** backend/app/Domain/Enterprise/Operations/Cases/EventsTold.php:49
- **What happens:** One source has told 'repair' since March, a second one only since 10 May. Six cases of the second were already under way: the first thing seen is 'repaired' at 08:00 and 'handed over' at 10:00. The page says usual 2 hours, as a sure figure, and none of them is told as cut off, because the first day on record is taken over all sources together.
- **What was promised:** Brief: 'a case that began before the span is not fast', and 'what is cut off at the edge of the span'. §11.1: censored cases.
- **How it was shown:** True
- **What would mend it:** Take the first day per source (min(on_day) group by connect_source_id) and give Mining the 'since' of the source the case belongs to.

### ops-11 (medium): A bill read since the last day of a month is told as grown by 2900%

- **Where:** backend/app/Domain/Enterprise/Operations/Views/RecurringView.php:104 (PaidAgain::byService)
- **What happens:** A service costs 10 USD every day and has been read since 31 March. The page says last month 300 USD, the month before 10 USD, grown 2900%, all as sure, and no gap says that only one day of March is known.
- **What was promised:** RULES §3: nothing missing is told as sure; a list that ends early says so. Point 3: a percentage without its whole.
- **How it was shown:** True
- **What would mend it:** Ask the coverage of cost_lines for each source. Where a month is not covered from its first to its last day, give no growth and mark that month as partial.

### ops-12 (medium): One plan told by two sources is counted twice in what is paid and not used; and some traits have no words

- **Where:** backend/app/Domain/Enterprise/Operations/PaidWithoutUse.php:57 and lang/{en,ar}/enterprise_ops.php:60
- **What happens:** One plan of 10 seats for 50 USD, 2 used, told by two sources of the company with the same key and name: 80 USD a month not used instead of 40, as sure. The page of doubles only asks whether it is one. Apart from that, 'goes with a longer time' shows raw text to the owner: 'enterprise_ops.traits.team: hall a', 'enterprise_ops.traits.strange: extra' and a bare 'back'.
- **What was promised:** Brief: 'what is spent without use (from the findings of all areas, each once)'. RULES: the same money is never counted twice. Every text stands in both languages.
- **How it was shown:** True
- **What would mend it:** Where Rented::together finds the same name and kind within one company, leave it out of the sum or give the sum as a range that says the two may be one. Add words for team, back, skipped, strange and out_of_place in both languages and name the step by Processes::step.

**Not tried by the reading:** Pages on web and phone in both languages, both themes and on a narrow screen: only the answers of the addresses were read. No browser or device was used, so the raw words of finding 12 were seen in the answer and not in a picture. · Fixed cost beside cancelled orders: 1 delivered and 3 cancelled printed 375 KWD of 1500 KWD for each, so cancelled ones count as finished. The tile speaks of finished cases, and whether a cancellation is one is for the lead to decide. · A source given to another company in the middle, and an account of one company that holds a source of another: not run here; the foundation holds them and this piece only reads by company and source. · A worker that dies while a long log is read, and two workers on one log: read in the code only, not run. · Whether the edges of a day differ for the records of Odoo where the company is west of UTC: suspected from the comparison of a moment with a day, not run. · V1 to V6 with the center off: no suite was run, as the brief allows no whole suites. · The probe stays uncommitted at /tmp/premier-v4/wt/ops/backend/tests/Feature/Zz/OpsProbeTest.php; run it with DB_DATABASE=pd_ops.

## `keep`

### keep-1 (critical): A passage from a restricted paper reaches people who may not open that paper, through what an employee keeps

- **Where:** backend/app/Providers/Enterprise/Keep/ProceduresForEmployees.php:88 (needs), used at :69 and in known()
- **What happens:** A procedure is a paper of the archive. An employee works for somebody who may open it, is told a passage, and keeps an observation from it. The passage carries only enterprise.view and enterprise.view_operations; the archive's rights (legal.view, sensitive parties) are missing. The kept item is then told to a reader who sees operations but may not open the archive. Orders and results take their rights from the same list (read in code, not run).
- **What was promised:** D11.07: an unauthorized employee cannot retrieve hidden source snippets through search, embeddings, summaries or delegated tasks. Brief: narrowed in kept answers and handing on alike; a passage somebody may not read is not hinted at.
- **How it was shown:** True
- **What would mend it:** For a version with a paper, needs() adds legal.view, and legal.view_sensitive_parties where the paper names a party. stands() answers for such a version only where Papers::mayRead holds for the person asking. Add a test with a kept item and a second reader.

### keep-2 (high): What was kept from a replaced version is told as if it still held, even after its words were taken away

- **Where:** backend/app/Providers/Enterprise/Keep/ProceduresForEmployees.php:49-69 (stands with '9.1', atSource)
- **What happens:** Asked about 2020, an employee gets version 1 (14 days), marked as no longer holding, and keeps an observation from it. Asked today without a year, it is told version 2 (3 days) and beside it the kept 14 days, with no sign that it is out of date. The mark of an old version never changes, so its check always passes. The kept words also stay after Keeping took that version's words away.
- **What was promised:** D11.07 acceptance: a superseded SOP does not govern a current recommendation. Brief: an old version is named as such, in kept answers alike; words are kept only as long as was said.
- **How it was shown:** True
- **What would mend it:** AtSource should say that a version no longer holds, so Bearings returns MOVED_ON for any id 'procedure.version' that is not in force today. A version whose forgotten_at is set is not answered by stands(), so what was kept from it is gone too.

### keep-3 (high): An outage from a file brought in once is still "Down" months later

- **Where:** backend/app/Domain/Enterprise/Continuity/Outages.php:63; same reading at Continuity/Views/ContinuityView.php:278
- **What happens:** A source fed by files brings one list with an open outage. Coverage answers WHOLE for a file without holes, however old, and Outages takes WHOLE as watching that goes on. 150 days later the page says down: 1, "Whoever watches it says it is down", coverage complete, state ready. By the same reading, an old file without an outage would give a sure "0 down" (read in code, not run).
- **What was promised:** Brief: an outage comes from service.down with watching that worked; watching that ended is no outage. D11.06: disconnected monitoring does not prove a service is down. RULES §3: 'down' and 'not watched' are told apart.
- **How it was shown:** True
- **What would mend it:** Outages, and the coverage of ContinuityView, count a source as watching only while `to` is recent (a small ceiling on lag, or never for why = brought_by_hand). Otherwise it is UNKNOWN with wasDown, and the coverage line is STALE. Use one shared test for both places and for silent().

### keep-4 (high): An outage its source reports as closed is told as down now when no closing moment came with it

- **Where:** backend/app/Domain/Enterprise/Continuity/Outages.php:56
- **What happens:** Only an empty closed_at is asked and the column state is never read. The dataset allows state 'closed' without closed_at, and the intake takes such a row. An outage of nine days ago that arrives as closed is counted as "Down now: 1". A row in state 'unknown' is told as down in the same way (read in code, not run).
- **What was promised:** D11.06: no fabricated actual recovery status, and an actual outage is told apart from missing telemetry. DATASETS: incidents carry `state` beside `closed_at`.
- **How it was shown:** True
- **What would mend it:** Add whereIn('i.state', ['open','watched']), the open states Datasets already names for incidents. State 'unknown' becomes Outage::UNKNOWN. Look for other readers of fabric_incidents that ask closed_at alone.

### keep-5 (high): Somebody can approve a procedure whose paper they may not open

- **Where:** backend/app/Domain/Enterprise/Written/Versions.php:100 (objections)
- **What happens:** The rule says nobody approves what they may not read, but it asks only the rights in `needs` and never the paper. An approver who lacks the right to sensitive parties opens the page, sees neither title nor words of the paper, and their approval puts it in force. The same test is missing for the papers of a recovery plan (read in code, not run).
- **What was promised:** The code's own rule, "Nobody says yes to what they may not read", and D11.07: human approval before a draft becomes authoritative.
- **How it was shown:** True
- **What would mend it:** In objections(), for a version with legal_document_id, return not_permitted unless Papers::mayRead($one->legalDocument, $by). Do the same for every paper of a plan version, and show may_decide accordingly.

### keep-6 (medium): The words of an approved paper can change after approval, without a new version and unnoticed

- **Where:** backend/app/Domain/Enterprise/Procedures/Words.php:28; Written/Versions.php:67; ProceduresForEmployees.php:69
- **What happens:** A version of a paper keeps only its document number. What it says is always the latest reading of that document, and text_sha256 stays empty. A second reading with other words rules at once as the same approved version. Neither the approval digest nor the mark for kept knowledge moves, so an older kept statement also stands as current.
- **What was promised:** What stands is never changed: a change is another version, a draft until somebody else approves it (Writing). D11.07: a historical audit can recover the version then in force.
- **How it was shown:** True
- **What would mend it:** Keep the number or text_sha256 of the extraction on the version when it is asked for, put it into asked() and markOf(), and read that extraction. If a newer reading differs, show "the paper was read anew" and ask for a new version.

### keep-7 (medium): A reader without the right to a figure is told that one payer carries more than half of it

- **Where:** backend/app/Domain/Enterprise/Continuity/Weak.php:57, shown in Continuity/Views/HangsOnView.php (weak, glance); ContinuityTold::things uses the same
- **What happens:** The share is hidden as not permitted, but the weak place beside it stays. A reader with operations only sees "Most of it goes through one", the payer's name and "More goes through it than through all others together", plus the count in the tile. So the hidden figure is known to be above 50 %.
- **What was promised:** Brief: how much hangs on it comes from figures under the right to them. WeakSaid: a share "has rights of its own". Task: nothing a reader may not see is hinted at.
- **How it was shown:** True
- **What would mend it:** Weak::in takes the reader's rights and leaves out MOST_BY_ONE, and the ordering by share, where HowMuch::shown says not permitted. The tile then reads not permitted, not a number. Same in ContinuityTold::things.

### keep-8 (medium): A payer nobody uses any more still carries 80 %, and two of them each carry most

- **Where:** backend/app/Domain/Enterprise/Continuity/Proposals.php:118 (keep)
- **What happens:** A share from figures is renewed only when the new figures still name the thing. The gateway had 80 of 100 dinars; four months later all payments go through the wallet. The nightly look sets the wallet to 100 % and leaves the gateway at 80 %. Both rows say "More goes through it than through all others together", and the weak table shows no day.
- **What was promised:** Brief: how much hangs on it from figures, with day and source. Task: old is not told as today's.
- **How it was shown:** True
- **What would mend it:** In look(), where the whole of a figure is known, clear or set to 0 every share with basis 'figure' of that kind not found this time. Weak and shown() ignore or mark a share whose share_to is older than the last look. The same applies to a source given to another company.

### keep-9 (medium): A service that is still being checked is told as "its watching stopped"

- **Where:** backend/app/Domain/Enterprise/Continuity/Outages.php:91
- **What happens:** A source has two kinds of rows, checks and incidents. The checks go on whole and only the incidents are late. Every service of that source is then listed under "To be looked at" with "Its watching stopped. Nobody knows whether it works". The test for a source that goes on telling is used only for the source itself, not for its services.
- **What was promised:** Brief: 'down' and 'not watched' are told apart. The code's own rule: of a source that goes on telling something, one kind of rows that is late is no sign of anything.
- **How it was shown:** True
- **What would mend it:** List the services only where service_checks itself is lost. Where only incidents are late, say one line for the source: outages are not told at the moment, checks go on.

### keep-10 (medium): One person opens an approved, restricted procedure to everybody, with nobody else's yes

- **Where:** backend/app/Domain/Enterprise/Procedures/Writing.php:101 (about)
- **What happens:** Who may read is part of what the approver agrees to: `needs` is in the approval digest. Afterwards any single keeper can change it for every version at once. A procedure approved for holders of the profit right was opened to all readers of operations by one request. A reader who got 404 now gets the text, and no approval was asked.
- **What was promised:** RULES and D11.07: scope and permissions belong to the approved SOP; content changed after approval needs approval again. The report names only ending a procedure as a one-person act, not this.
- **How it was shown:** True
- **What would mend it:** Taking a right out of `needs` once a version was approved goes through the same approval; asking for more rights may stay a one-person act. If the owner wants it as it is, say so in the report and to the approver.

### keep-11 (low): A version that has not begun is told as one that was held and is over

- **Where:** backend/app/Domain/Enterprise/Procedures/InForce.php:41 and FoundBySearch.php:43; ProceduresForEmployees::known uses the same
- **What happens:** The year asked for may be the current one, and versions of the year are taken without asking whether they have begun. On 1 March, with a version to come in April and another in May, a search with "2026" shows the April version as "held from 1 April 2026 to 30 April 2026 and not today". An employee would get it marked as moved on (read in code, not run).
- **What was promised:** FoundBySearch and InForce: "with a year that is over, also what held in it". A version to come is told as to come.
- **How it was shown:** True
- **What would mend it:** In the clause for the year, also ask from_day <= today of the company, or word such a version as "holds from". One place in InForce serves the search and the employee.

**Not tried by the reading:** Two workers truly at the same moment: the test database runs each case in one transaction, so locks were only read · An adviser from outside with an engagement: not set up; only the shared company check was read · Screens in a picture, narrow width, dark theme and Arabic, on web and phone: no server or browser was started; only the web procedure page was read, and the phone screens were not · Behaviour of V1 to V6 with the center off: the whole suite was not run, only the new probes on pd_keep · The incidents file by the real upload way: the import rows were written straight into connect_imports · The route from a skill's result to an order and a deliverable for finding keep-1: read in code only, the kept item was run · The probes stay uncommitted in /tmp/premier-v4/wt/keep/backend/tests/Feature/Zz/ (KeepProbeTest.php, KeepEmployeeProbeTest.php); they print and mostly assert nothing, so they must not be committed as tests
