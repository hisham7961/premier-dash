# What the independent reading of `keep` found, and what is not mended yet

The findings about `ops` are settled: what holds now stands in `docs/v7/data/ops.md` and in the tests under `backend/tests/Feature/Enterprise/Operations`. Those about `keep` follow. Mend each with a test that is red before, then take the finding out of this page.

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
