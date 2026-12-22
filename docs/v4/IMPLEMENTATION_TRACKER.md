# V4 — Legal & Compliance Center: implementation tracker

This file is the live record of V4. It is written so that a different Claude account, given
nothing but this repository, can pick the work up at the next keystroke without redoing a line
of it. Everything below is either a fact the repository can confirm or a decision with its
reason attached. Where a test has not been run, this file says so rather than implying it passed.

The specification this implements is `docs/specifications/MASTER_V4.md`, §§0–35. The milestones
are the owner's own (§33 of that file), M0 through M10.

---

## 1. Where the work stands right now

| | |
|---|---|
| Branch | `claude/intelligent-wright-6fygyy` |
| Baseline (verified) | `6818316` — `main` as merged at the owner's instruction |
| Latest verified SHA on this branch | §2's newest row, which also says what was executed before it |
| Current milestone | **M1 done; M2 done; M3 done; M4a–M4e done; M5a–M5d done** — the obligation schema, the fact→evidence bridge, the applicability engine with its scheduled idempotent run, deadlines derived from reviewed `due_date` rules, the four routes that read and write obligations, the task half of §7's workflow primitive, §4's Control Tower as twenty-three derived figures with the task surface, §35's navigation shell on the web with §3's tax navigation migrated into it, and **the handset's half of both** — one entry in its menu behind `legal.view`, and §4's Control Tower drawn in all four corners. **M4a** is the tax position: what the ledger recorded against what an approved rule version says it should be, with the gap between them labelled an estimate and never a fact. **M4b** is which rate a given sale falls under — decided by evaluating each rate rule's own approved applicability against what the mirror records about the goods, through a fourth rule-input source and a closed catalogue of what this platform can honestly say about a sale. No rule covering the goods, several that disagree, and a rule that could not be answered are three separate answers, and **none of them is ever closed by choosing a rate.** **M4c** puts it on the wire and on both screens: the entity in the path and narrowed by its scope, the filing period required and never defaulted, the recorded half behind `finance.view_tax` and the modelled half behind `legal.view_financial_exposure`, and a reader holding one of the two shown every figure of the other **named** rather than a shorter screen. **M4d** answers the `derived` input source that nothing answered before — turnover and purchases, in two readings each, over six windows resolved against the day being asked about — and puts each figure beside the approved registration limit it is measured against, refusing the comparison wherever the figure, the window or the unit is not settled. **M4e** puts that on the wire and on both screens, with the limits and the figure behind different grants because they are different disclosures. **M5a** is not an addition at all: `ApprovalGate::approve()` and `reject()` had no caller and no route, so every act that spends an approval — accepting a source version, publishing a pack, activating a rule — could never succeed, and every engine above the registry would have answered *no approved rule* on every real tenant while passing every test. Four routes close it, and the first test puts a rule version into force **through HTTP alone**. **M5b** gives the grammar its first question about a *set* — `any_in` and `all_in` — and the whole of it is the answer each one withholds: what this platform holds is a lower bound on what exists, so a witness and a counterexample are sound from the record alone while *none of them is* and *all of them are* need somebody's claim that the list is whole, which no recorded fact can make. **M5c** corrects two pieces of shipped code that M5b's design review surfaced and that are the same mistake: the **row count** was a lower bound answered as a figure, so `compare(shareholders, '<', 3)` over two recorded rows asserted that no third row exists that nobody recorded; and **§4's approval binding did not cover the declarations**, in either the rule activation payload or the pack content digest, so a rule's `fact_key` could be changed between approval and activation with every digest the approver signed left identical. **M5d** builds §18's spine: two tables, and the local one has **no world column** — what a body decided here cannot be made to read as what an authority did, because the conflating write is a missing-column error. `legal_entities.kind` could be moved from `planned` to `registered` by one PATCH before this, which is the whole of what it took for the record to say a company legally exists. **Not a V4 milestone, and ahead of them:** §13's P1, the owner-reported invoice-line and quantity defect — **closed** — the data, the line detail and the journal items are all built and verified; and §13's P2, whose blocking half — authorising a host from inside the product, on both screens and on the handset, with the resolved address pinned so a record that changes between the check and the request cannot be reached — is built and verified too; what it still owes is the guided setup flow, as §13 says |
| Repository visibility | PUBLIC, and must stay public |
| Merged to `main` | no, and must not be without the owner's word |
| Deployed | no, and must not be without the owner's word |

**Two owner-reported production issues are registered in §13 and are ahead of the remaining V4
milestones.** P1, the quantity defect, has been reproduced from synthetic fixtures, traced to its
cause, corrected at the mirror, at every reader and in the Data Quality Center, and each protection
shown to fail when removed — §13 records all of it, including the three deployment steps, which are
**not authorized and have not been run**. The invoice line now carries the ten things the report
asks of it, on the web and on the handset, in both languages and both themes. What P1 still owes is
the journal-items view, which is now built too — **P1 is closed**. P2's blocking half is built:
the owner can authorise an Odoo host from inside the product, on a screen, and approve it for the
account, which are the two things that blocked them. What P2 still owes is in §13.

The owner's data-integrity report is written and committed:
`docs/v4/DATA_INTEGRITY_REPORT_AR.md`, in Arabic, answering the nine questions their report
enumerated in that order — root cause, affected modules, whether historical quantities were
inflated, whether any financial figure was affected, what was corrected, how production data can
be repaired safely, what still needs authorised live verification, the regression results, and the
commit identifiers. It is not one of §34's fifteen V4 documents; it belongs to §13's P1.

Documents that exist so far, of §34's fifteen: `docs/specifications/MASTER_V4.md`,
`docs/IMPLEMENTATION_TRACKER.md` (its §10 is V4's), `docs/v4/REQUIREMENT_COMPLETION_MATRIX.md`
(generated — 878 sub-capabilities across all 35 owner sections), `docs/v4/ARCHITECTURE_AND_REUSE.md`,
`docs/v4/DATA_MODEL_AND_MIGRATION.md`, `docs/v4/ISOLATION_AND_PERMISSIONS.md`,
`docs/v4/RULE_ENGINE_AND_SOURCE_VERSIONING.md`, this file and `docs/v4/RESUME_HERE.md`. The
remaining seven are named in §34 of the specification and arrive with the milestones that can fill
them honestly.

## 2. Commits, newest first

Each row records what the commit contains and what was actually executed before it was made.
A row is added when a commit is pushed, never in advance of one.

| SHA | What it carries | Executed before it |
|---|---|---|
| `0576d76` | M6b: what an adversarial review of this milestone found | Five reviewers over the eight M6b commits (money, isolation, disclosure, integrity, honesty), 24 findings, 22 reproduced by verifiers and fixed, 2 refuted; full backend regression **5,808 passed, 2 skipped, 0 failed, 60,777 assertions**, Architecture (370), node (512), `premier:openapi --check`, pint, two migrations rolled back and reapplied, negative checks 190–196 |
| `72b72f7` | M6b: where the exposure is heading, and what decided the answer | `LegalRiskApiTest` (39), `ModuleBoundaryTest` (40), `ExternalActionBoundaryTest`, Architecture + Legal + Api (1,476), `premier:openapi --check`, pint, negative checks 185–189 |
| `70e64a7` | M6b: an objection records the penalty it contests | `LegalCaseApiTest` (15), `JurisdictionRetentionTest` (5), `LegalEntityIsolationTest` (44), Architecture (359), Flutter (1,433), migration rolled back and reapplied, negative checks 180–184 |
| `115ae29` | M6b: a statutory deadline that says nothing a lock screen should not | `LegalDeadlineTest` (8), Notifications + `ModuleBoundaryTest` (140), `schedule:list`, pint, negative checks 175–179 |
| `1502651` | M6b: a model may propose, and never determine | `RiskRegisterTest` (21), `LegalRiskApiTest` (34), `RiskVocabularyCoverageTest` (17), Architecture (359), node (512), migration rolled back and reapplied, negative checks 171–174 |
| `84f6864` | M6b: a remediation plan has as many steps as it needs | `TaskBoardTest` (48), `LegalRiskApiTest` (31), Architecture + Legal + Api (1,436), `dart analyze`, migration rolled back and reapplied, negative checks 166–170 |
| `4bd1c05` | M6b: the grid, and what happened to each risk | `LegalRiskApiTest` (25), `CurrencyMembershipTest`, Architecture + Legal + Access (1,726), node (512), negative checks 162–165 |
| `ad5319b` | M6b: two penalties that cannot both apply are not a sum | `PenaltyExposureTest` (16), `RiskRegisterTest` (16), Architecture (373), `premier:openapi --check`, migration rolled back and reapplied, negative checks 155–158 |
| `4dc69dd` | M6b: a figure that is only known to fall between two bounds | `MetricRangeTest` (9), `MetricRangeCoverageTest` (5), node (512), `dart analyze`, `dart format`, pint, `premier:openapi --check`, negative checks 152–154 |
| `1bfabbd` | **M5d — a governance act, and the separate proof an authority registered it.** §18's own sentence, in capitals in the specification, is what this schema makes true: *"Local governance workflows and draft resolutions do not legally incorporate, authorize, transfer ownership or dissolve a company."* **Two tables, and the local one has no world column** — no `registered_on`, no authority, no reference, no `effective_from`, no `in_force`, no `status` — so the conflating write is `column "registered_on" ... does not exist` rather than a judgement call a reviewer has to catch, and `record_state`'s four words all describe the **record**. There is no `takes_effect_from` either, which is the subtler absence: the thing an act changes already carries its own dated effect, and a date here meaning *when it took effect* is the column a later reader turns into `effective === true`. **The world half is four facts, not a flag**: a date, a named counterpart, a quoted reference and an instrument kind, all four, and `requirement` starts at `unknown` with `not_required` having to name an approved rule version or a written basis. **The two refusals guard the columns that actually move**: `legal_entities.kind` could be taken from `planned` to `registered` by **one PATCH** before this — `STATUSES` has no `registered`, it is a `kind` value, and `writable()` lists `kind` — which was the whole of what it took for the record to say a company legally exists, with `scopeRegistered()` the denominator every compliance count reads; and `status` cannot move without a recorded `lifecycle_transition` act naming *this* transition, a dissolution needing the registration too. A **draft**, a **superseded** act and a **withdrawn** proof each satisfy neither gate. **Twenty-five kinds, all gated**, closed by a database CHECK unlike `fact_key` — the procedure for a capital increase differs everywhere, the act is a capital increase everywhere — with sensitivity **declared and not computed**, because computing it gets `dividend_declaration` exactly wrong and looks principled doing it | `pint --test` passed; migrate, rollback and re-migrate all clean; backend **5,315 passed / 2 skipped / 0 failed** (54,169 assertions, run alone on an idle database); web 504 passed; the three `--check` commands all exit 0; no Dart file changed; **47 new tests**, none removed and none weakened, and **four existing tests corrected rather than relaxed** — each a coverage guard firing as designed (seven columns nothing read, a table missing from the retention lists, two new delete rules, two scoped models missing from the isolation set); **twenty negative checks, twenty caught — after two rounds of the checks themselves being wrong**, because renaming a `create trigger` still creates it and dropping one from the live schema is undone by `RefreshDatabase` rebuilding per process; **the four that still came back green were findings about the tests**, including a future-date refusal with no test at all and a depth guard claimed proven by a cascade whose order can remove the act first — **and one of them found a defect in this commit's own schema**: `recorded_by` in `..._recorded_names_its_decider` made **a person who had ever recorded an act undeletable**, with no `pg_trigger_depth()` escape because a CHECK has none, so the CHECK now asks for the organ alone; secret and owner-data scans clean, with one disclosure recorded for the owner in §9 |
| `6400aa7` | **M5c — the row count is a lower bound, and §4's approval now binds the declarations.** Two corrections to shipped code, neither caused by M5b and both made visible by it. **(1)** `FactEvidence` answers an `integer` input over a multi-row kind with `count($facts)`, which is **a lower bound on how many there are** — the same containment a set read has — and it was returned bare and compared exactly, so `compare(shareholders, '<', 3)` over two recorded shareholders answered a determinate **yes**, asserting that no third shareholder exists that nobody recorded. The rule is **derived from the shape of a comparison** rather than reasoned operator by operator: with `h` held the true count is some `n >= h`, every comparison here is decided by `n <=> k`, so the ray `[h, ∞)` meets at most three regions and the verdict stands exactly when it agrees across the regions the ray meets — `n > k` always, `n = k` when `h <= k`, `n < k` when `h < k`. **That is not a convenience**: reasoning operator by operator is where `= k` goes quietly wrong, because it is false both below and above the literal while the true count may be exactly `k`. The half withheld is exactly the half that would **excuse** an entity; a threshold that creates an obligation above a number still answers in full, and a recorded figure (`employee_count`, which carries a real `count` field) is compared exactly. **No existing test weakened**: `a_kind_that_records_one_row_per_thing_answers_how_many` asserts the shape of the evidence and not a verdict, so it holds unchanged. **(2)** `expression_digest` covers `expression` alone and `activationPayload()` carried **nothing about `inputs`**, while the freeze trigger protects `inputs` only once a version is active — so between approval and activation a `fact_key` could move from `licensed_activity` to `actual_activity`, changing what the rule asks about the business, with every digest the approver signed left identical. `consume()` recomputes the digest from the payload, so folding one in closes it exactly. **The same gap existed one level up** in `CountryPackRegistry::contentDigest()` and is closed with it; `SourceRegistry::acceptancePayload()` was checked and has none. `RuleExpression::digest()` is reused rather than reimplemented, because two spellings of *sort the keys and hash it* is how one comes to treat a reordering as a change while the other does not. **This invalidates approvals in flight, and that is the correct failure**: §4's own words are *changes invalidate approval*, and more of the rule is now part of what was approved | `pint --test` passed; backend **5,268 passed / 2 skipped / 0 failed** (53,921 assertions, 771.61s, run alone on an idle database); web 504 passed and built; the three `--check` commands all exit 0; no Dart file changed, so the handset suite did not move; **13 new tests**, none removed and none weakened, every figure synthetic; **seven negative checks, six caught, and the seventh came back green — which was the finding, for the second milestone running**: the guard tested the declared *source* as well as the fact kind, and removing that test changed nothing any test could see, because `RuleInputs` refuses `fact_key` on any source but `fact` — so a source test could never be what decided it. An unreachable condition no test can distinguish is a condition nobody can be sure of, so it is gone; the guard now names the one thing that makes the number a row count, a replacement check confirms that condition is load-bearing, and the code is now the answer that stays right if a `fact_key` is ever allowed on a `supplied` input; secret and owner-data scans clean over all 10 files |
| `09ef62d` | **M5b — a rule can ask a question of a set, and must not answer it the unsafe way.** `FactEvidence`'s own docblock named the gap: `in` compares one held value against a list of literals, not a set against a set, and fourteen of the seventeen fact kinds record **one row per thing** — so a scalar read answers `the_entity_has_several_and_the_rule_reads_one` the moment a second row is in force, and *"is any of this entity's activities in Schedule 2?"* had no expression at all. **The containment generates every answer**: what we hold is a lower bound on what exists (H ⊆ T), so a conclusion monotone in H is sound from H alone — a witness we hold is a witness in the world, a counterexample cannot be rescued by rows we have not seen — while an anti-monotone one needs H = T, **which is somebody's claim that there are no rows we do not hold, and nobody has made it.** `any_in` therefore answers **yes** on a witness whatever the claim says and **withholds the no** while the record is open; `all_in` answers **no** on a counterexample and **withholds the yes** — the more dangerous of the two in practice, because the code reads as a clean pass and an entity would take a preferential regime on the strength of rows nobody promised were all of them. **The gate is inside the leaf**, not applied afterwards: `not(unknown)` carries nothing but `not(a fabricated no)` is a fabricated yes, and `not` is the operator a pack author reaches for to write *none of ours is in the list*. No `none_in`, which `not(any_in)` already is; `all_in` is **not** redundant that way, because enumerating 249 country codes is not expressing it. **The claim is a word and never a default** — a boolean invites `?? false`, which withholds answers nobody needed withheld, and `?? true`, which fabricates the one answer §9 forbids — and `fact` may only ever say the record is open, enforced in `FactEvidence` **and independently in the evaluator** from the declared source, because `simulate()` hands a caller's request body straight to the evaluator and never passes the gatherer. The reading lives in the **expression** rather than only in `inputs`, because `expression_digest` covers the expression alone and `activationPayload()` does not carry `inputs` at all. An empty set resolves to **missing** rather than refused, which is what makes `known` answer no for an entity nothing is recorded against and stops the two operators disagreeing about a set with no members. A set may **not** be read from a protected kind: a matched count of one beside a list of one literal names that shareholder's country exactly | `pint --test` passed; backend **5,255 passed / 2 skipped / 0 failed** (53,841 assertions, 751.20s, run alone on an idle database); web 504 passed and built; the three `--check` commands all exit 0 with `docs/openapi.json` unmoved, because the grammar endpoint's envelope already covered the keys it gained; no Dart file changed, so the handset suite did not move; **58 new tests**, none removed and none weakened, every figure synthetic; **twelve negative checks, eleven caught, and the twelfth came back green — which was the finding**: composing `->current()` into `factsFor()`, the change the design was most divided about and the one the whole *do not narrow by `superseded_by_id`* decision rests on, did not break the past-date test, because the fixture wrote `effective_to` and left `superseded_by_id` null — `LegalEntityDirectory::recordFact()` writes **both** in one update, so the fixture now supersedes the way production supersedes and the check bites; **four defects in already-shipped code** were found while designing this and are recorded in §9, each verified by reading the file — the integer count read fabricating one direction exactly as a set operator would, §4's approval binding not covering `inputs`, the scalar trace carrying the evidence value into a persisted and served trace, and one corrupted stored rule aborting an entity's whole evaluation; secret and owner-data scans clean over all 18 files |
| `036c58f` | **M5a — an approval can be decided, which repairs a defect that made the engine inert.** Not a feature. `ApprovalGate` could raise, approve, reject, withdraw, supersede and spend a request, with the digest, the expiry, the single use and the second person all enforced inside it — and **nothing ever called `approve()` or `reject()`, and no route reached them**. Three routed acts spend an approval (accepting a source version, publishing a pack, activating a rule version) and `consume()` refuses `not_approved` unless the row is approved, so on a real installation a curator could raise a request, watch it sit `pending` for ever, and **never put a single rule in force** — and every engine above the registry reads only *active* versions, so the obligation engine, the deadline resolver, M4a, M4b and M4d would all have answered "no approved rule" on every real tenant, permanently, **while passing every test**. The suite was green because the fixture calls the gate from PHP, which no HTTP caller can; the first test here therefore goes **through HTTP only** and drives a rule version to `active`, which could not have been written before this commit. Four routes: the queue, one request with its payload, and three decisions. **Deciding carries no route permission at all**, deliberately — the authority is the *operation's* own (`permissionFor()`, eleven operations against four permissions) and middleware would be a second, coarser gate that could only disagree with it and would have to be widened to the union of all four; reading costs `legal.view`, because seeing that something needs a decision is not deciding it. **The digest is a parameter and not a lookup**: a decider echoes what the screen showed them, so a payload changed between the drawing and the press is refused — reading it from the row would compare the payload with itself, which is why `show` returns the payload **in full** beside its hash. **`may_decide` is per row, not per reader**: the two operations needing a second person refuse the requester however senior, the owner included, and both clients draw their buttons from the server's own answer rather than from the reader's permission. **Approving does not perform the act**, and both screens say so in the server's sentence. `ApiException` gained `problems` so the gate's own machine keys reach the handset, which parsed only the validation shape | `pint --test` passed; backend **5,197 passed / 2 skipped / 0 failed** (53,679 assertions, 799.52s, run alone on an idle database); web 504 passed and built; Flutter **+1403 ~1 all passed**; `dart analyze` clean; the three `--check` commands all up to date after regenerating `docs/openapi.json` for the five new routes; **19 new tests**, none removed and none weakened, every figure synthetic; **seven negative checks, seven caught** — six against the backend (the `not_permitted` 403 flattened to a 422, `may_decide` ignoring who raised the request, the digest read from the row, the payload withheld from `show` while its hash is still returned, the stated qualification dropped on the way to the gate, and `ApprovalScope` removed from the model) and one against the handset (the `problems` parsing dropped, leaving a generic message and no way to name the rule); **rendered and looked at** in all four corners on both clients, which is how the decision sheet's *"Vertical viewport was given unbounded height"* was found — `PanelSkeleton` defaults to `scrollable: true` and its own docblock says to pass `false` inside something that already scrolls; secret and owner-data scans clean over all 24 files |
| `0b66b5d` | **M4e — registration thresholds on the wire and on both screens, which closes M4's threshold half.** **Two grants, and the split is deliberately not the tax position's**: `legal.view` reaches the route **and the limits**, because an approved limit is public legal knowledge already readable through the rule registry and a reader who may open the compliance centre may see what the law says; the **figure** beside each is this business's own turnover and costs `finance.view`, and **`crossed` goes with it**, because one bit saying *this business is over 375,000* is the same disclosure in one character. The tax position uses `finance.view_tax` instead, since there the recorded figure *is* posted tax — each surface costs what the figure it serves costs elsewhere, which is §2's rule against a parallel system applied to permissions rather than to code. A reader holding `legal.view` alone therefore gets a screen worth opening and no figure, which is a real audience. **No period is taken**: a threshold is not *of* a period, each rule states its own window, and the only question a caller could ask is as at when — §4's Control Tower is the precedent, and a caller that offers one is answered the same way rather than refused because there is nothing it could have meant. **Neither screen says registered, must register or liable**, and the handset test asserts the three words are nowhere on it; neither offers a date for when a limit will be reached, which §10 allows only with assumptions and coverage this platform does not have. A row that could not be compared shows the limit, the reason **once**, and **no bar** — one drawn at nought would say the business is comfortably clear of a limit nobody compared it against — and the bar's width is capped while the percentage beside it is not, because a bar that stops at the end with a figure that stops with it tells a reader they are *at* the limit when they are twice past it | `pint --test` passed; backend **5,187 passed / 2 skipped / 0 failed** (53,572 assertions, 1232.65s, run alone on an idle database); web 504 passed and built; Flutter **+1394 ~1 all passed**; `dart analyze` clean; the three `--check` commands all up to date after regenerating `docs/openapi.json` for the new route; **16 new tests**, none removed and none weakened, every figure synthetic; **five negative checks, five caught** — serving turnover without `finance.view`, keeping the crossing when the figure is withheld, drawing a bar where nothing was compared, printing the refusal twice, and capping the percentage along with the bar; **rendered and looked at** in all four corners on both clients, which is how **three defects were found and fixed**: a dinar limit printed to two decimals because the statute's own number carries no decimal point (the currency and its scale now travel with the row, from `CurrencyPrecision`), a negative figure under a label promising *room left* (the label now follows the sign), and an Arabic window that read from its end to its start because isolating each date separately leaves the *order* of the two to the paragraph's direction; secret and owner-data scans clean over all 25 files |
| `972e191` | **M4d — the figures a registration threshold is tested against, and where an entity stands.** `RuleInputs` has four sources and `derived` was the one **nothing answered**: `FactEvidence` reported `nothing_computed_it_yet` for every one, so a registration threshold read `unknown` however much the business sold. A derived input could not say what it meant — it carried a variable name the pack author chose, and matching on the spelling would make a pack's figures depend on it — so it names a `derived_key` from a catalogue of four: turnover and purchases, each in **two readings**, what was traded and the base Odoo's own tax rows were computed on. The two are not the same figure and a threshold has to say which it means, because one jurisdiction writes its limit against taxable supplies and another against total turnover. **No profit, margin or cost** — those need a cost basis, and a statutory threshold decided by a valuation this platform estimated is a figure nobody could defend — and **no forecast**, which §10 allows only "with appropriate assumptions and coverage" and neither exists yet. The key is **optional**, because a validator that newly rejects what it previously stored makes those rows *throw* rather than answer. Six of the vocabulary's ten windows are computed and the other four are accounted for rather than omitted; **`fiscal_year` comes from the entity's own recorded period and is refused where nobody recorded one**, since a business whose year ends in March measured over a calendar year is measured over a window its accounts do not have, and the rolling year opens twelve months back **plus one day** — one day out and a business that crossed a threshold this morning reads as one that did not. `ThresholdPosition` puts each figure beside its approved limit, refusing the comparison wherever the **figure**, the **window** or the **unit** is not settled — a limit in dirhams against turnover in dinars needs a rate neither the rule nor the figure names — and carries `crossed` with a signed `headroom`. **Nothing in the answer says registered or must-register**: a figure over a limit means the figure is over the limit, and whether the business must register is the obligation engine's question. `EntityBooks` extracts the two questions every figure about an entity answers first, which were private to `TaxPosition` until these needed the same answers | `pint --test` passed; backend **5,181 passed / 2 skipped / 0 failed** (53,499 assertions, 695.49s, run alone on an idle database); the three `--check` commands all up to date; no web or handset file changed, so neither client suite moved; **39 new tests**, none removed and none weakened, every figure synthetic; **seven negative checks, and one came back green — which was the finding**: a cost posting is two equal and opposite halves, so a *monetary* total is right with or without the commercial-line narrowing, which is exactly why §13's P1 went unnoticed for so long; the halves are separate rows that `SyncRunner::markRemoved` marks one at a time, so the fixture now removes one and the check bites; **three failures from the platform's own guards, all three right** — `LegalEntityScopeOptOutTest` caught a fiscal-period read that dropped the legal-entity scope, **restored rather than declared** because `FactEvidence` reads the same table the same way and a second answer to *whose facts may this caller see* is the one question §29 is about, and two tests pinned the `registration_threshold` field list which legitimately gained `measures`; secret and owner-data scans clean over all 16 files |
| `809848c` | **M4c — the tax position on the wire and on both screens, which closes M4's tax half.** The engine was M4a and M4b; this is the period, the permission and the sentences. **Two grants, two halves:** `legal.view` reaches the route, the recorded figures cost `finance.view_tax` and the modelled ones `legal.view_financial_exposure`. The recorded half costs the **finance** grant and not `legal.view`, because §2 forbids a parallel system and a legal surface serving posted tax for less would be a side door around a permission that already gates the same amounts in the report catalogue — the judgement `LedgerDisclosure` records about income and the profit grant. Neither is middleware: a reader holding one of the two gets that half and **every figure of the other named**, carrying the grant that would open it, because a figure that vanishes from a payload reads as a figure that is nought; one holding neither is refused outright, since a position where every figure is withheld answers no question they asked. `TaxPosition::for()` takes a `TaxDisclosure` and **has no default**, for the reason `CompanyContext::$unscoped` defaults to false. **The entity is bound from the path** and narrowed by `LegalEntityScope` — a tax position belongs to the legal person that *files*, and one outside the scope answers **404 and not 403**, because a 403 confirms that an entity with that id exists. **The period is required and never defaulted**, and longer than three years is refused with its reason; both screens carry their **own** filing-period chooser rather than the shared analytics range, because a calendar quarter is a filing period and *last 30 days* is not, and the year prints as an identifier rather than grouped. §3 held the handset to one menu entry, so the second module became the first entry on a **strip inside the centre** — which is what *one unified workspace, multiple internal modules* asks for, and what M3b's Control Tower deliberately shipped without while only one module existed | `pint --test` passed; backend **5,142 passed / 2 skipped / 0 failed** (53,189 assertions, 790.40s, run alone on an idle database); web 504 passed and built; Flutter **+1384 ~1 all passed**; `dart analyze` clean; the three `--check` commands all up to date after regenerating `docs/openapi.json` for the new route; **24 new tests** (9 payload, 2 engine, 13 handset), none removed and none weakened, every figure synthetic; **five negative checks, five caught** — serving posted tax without the finance grant, dropping a withheld figure instead of naming it, defaulting the period, answering 403 rather than 404 for an entity outside the scope, and comparing the estimate against a record the reader may not see; **three defects in code already shipped, all three real** — `TaxPosition` returned its net, estimate and difference as bare decimals, so a tax figure drew with **no currency beside it** at the engine's six-place working precision (they are `Money` now, which rounds at the edge); `finance.view_tax` **refines** `finance.view` and a refinement whose parent is not held is dropped, which three tests found by granting the child alone; and the handset's invoice line **overflowed by 44 pixels in all four corners** because a unit is a name somebody typed and some are sentences, which the suite never saw because `screen_shots.dart` is deliberately not a `*_test.dart` file; **rendered and looked at** in all four corners on both clients, which is how the year printed as `2,026`, a refusal printed twice, and every money tile abbreviated to `18.4K` were each found and fixed; secret and owner-data scans clean over all 29 files |
| `9b2843c` | **M4b — which rate a sale falls under, which is M4's second half.** M4a could estimate only where exactly one approved rate was in force; a jurisdiction states standard, reduced and zero, and choosing between them would have been a guess. This decides between them the only way that is not one: **each rate rule's own approved applicability expression, evaluated against what the mirror records about the sale.** The real work was that the rule DSL could not ask about a sale at all — its three input sources are a recorded entity fact, a derived figure, or whatever the caller passed in. The shortcut was to fill `supplied` inputs from the mirror, which works and is wrong: §7's trace exists so that *nobody supplied it* and *Odoo records no category for this product* read as the different findings they are, with different remedies. So **`sale` is a fourth source**, with a `sale_key` validated against a closed catalogue exactly as `fact_key` is validated against `LegalFactKey` — the product's category path, kind and reference, the customer's country, whether it is a business, whether a tax number is recorded against it, the place of supply, and the document's fiscal position. **What is not in the catalogue matters more than what is**: not the tax charged on the line or its rate, because a rule reading those estimates the tax from the tax and the estimate would then agree with the record always; not the line's price, which is the base a rate applies *to*; and nothing read out of free text, because word-matching a product name is the assumed classification §7 forbids. `fiscal_position` is in, with the caution written into it. **Three ways not to decide, kept apart and none of them closed by choosing a rate**: no rule said yes; several said yes and disagreed, which is a defect in the pack and not a question about the records (several that *agree* are not ambiguous and do decide, naming every rule that agreed); or a rule could not be answered, which §9 forbids converting to not-applicable. The unit of decision is a **shape of sale** — lines grouped by exactly the attributes the pack's rules read, derived from the expression itself — and past 2,000 distinct shapes the answer is refused with a reason rather than run. **The estimate's base moved from `invoice_taxes` to the sale lines**, because a line that should have borne the standard rate and bore nothing has no tax row at all and is exactly the discrepancy this exists to surface; `taxable_base` stays as it was, the lines are narrowed by `display_type` as §13's P1 established, and `sales_base`, `base_at_a_decided_rate` and `base_without_a_decided_rate` are three figures rather than one with two derivable parts. An estimate over part of a period is published and says how much of the period it covers; **the difference is withheld while any shape is unsettled**, gated on the count and not the value | `pint --test` passed; backend **5,131 passed / 2 skipped / 0 failed** (53,038 assertions, 814.71s, run alone on an idle database); web 504 passed; Flutter +1371 ~1 all passed; the three `--check` commands all up to date, `docs/openapi.json` unmoved because no route changed and the grammar endpoint's envelope already covered the vocabulary it gained; **30 new tests**, none removed and none weakened, every figure synthetic; **eight negative checks, eight caught** — the commercial-line narrowing, picking the first of several rates, folding unknown into not-applicable, comparing an estimate over part of a period, guessing an unrecognised Odoo product type, grouping by attributes nobody reads, accepting any `sale_key`, and running past the signature cap; **three refusals from the platform's own guards, each right** — the registry refuses a declaration the expression never reads, which turned one test into a stronger one about what cannot be *stored*; `PHPUnit\Framework\TestCase::groups()` is final, which caught a helper named over it; and M4a's fixture wrote tax rows and no line, so the estimate had nothing to work from once it moved to the lines — the fixture now writes both sides, which is what a real invoice has; **the signature cap was made drivable rather than described**, for the reason `HostGuard` takes a resolver, since the only other way to reach it is to write two thousand products; secret and owner-data scans clean over all 19 files |
| `1c44c3a` | **M4a — the tax position, which is the first half of §33's M4.** Its acceptance turns on one sentence: *"independently verified calculations, recorded versus estimated tax separated, unknowns visible, approved rule versions reproducible."* Recorded is `invoice_taxes` — collected, paid, and the base those taxes were charged on, all of it what Odoo posted. Estimated is an approved rule version's rate applied to that base. **The difference between them is returned `estimated`, never `ok`**, because it is no more certain than the estimate, and labelling it `ok` would launder an interpretation into a fact — the single thing this engine exists to prevent. **Nothing is stored:** a position computed last night and read this morning is a figure about a mirror that has moved, and the first time it disagrees with the ledger the owner holds two numbers and nothing to say which is the business. **Where no approved rule states a rate there is no estimate and the record stands alone** — no fall back to the rate the business has been charged, which is the recorded figure wearing an estimate's name, and none to a standard rate for the country, which §11 forbids in as many words. **Where several rates apply there is no estimate either**: a jurisdiction usually states standard, reduced and zero, choosing between them needs each rule's applicability evaluated against what was sold, and that is M4b — picking the first, the highest or the most common would each be a guess, and a guessed tax liability is the most dangerous figure this product could print. Every estimate carries the rule version id, the rule key and the rate, so it reproduces from the version it came from. **Only verified company links are counted** and the exclusions travel with the answer, because a proposed link is somebody saying a company *probably* belongs to this entity and attributing tax on a probably is how a figure becomes evidence in the wrong file. Figures are taken in the entity's own functional currency where it declares one, and refused rather than summed where it declares none and its companies disagree. Three things changed outside the engine: `RulesInForce`, which lifts *which rules are in force on a date* out of `ObligationEngine` because two copies of that answer drift and the symptom is two screens disagreeing about what a business owes; `tests/Support/BuildsAnApprovedRule`, replacing a fifth independent fixture, whose ceremony is the point since the schema refuses every shortcut and a test that could fabricate an approved rule would test a state the product cannot reach; and two new `Unavailable` reasons in all five hand-written lists | `pint --test` passed; backend **5,101 passed / 2 skipped / 0 failed** (52,702 assertions, 774.87s, run alone on an idle database); web 504 passed; Flutter +1371 ~1 all passed; the three `--check` commands all up to date, `docs/openapi.json` unmoved because no route changed; **14 new tests**, none removed and none weakened, every figure synthetic; **five negative checks, five caught** — the fallback to the charged rate, picking the first of several rates, the difference defaulting to the record, the estimate labelled `ok`, and proposed links counted as verified; **four refusals from the schema while building the fixture, each of them correct** — two wrong column names, `country_pack_versions_active_is_approved` on an active version nobody approved, and `pack_version_is_already_published` on a second rule, which is why the trait drives the real registries end to end; **two architecture tests failed and both were right**, fixed in the order they exist to enforce — `ARCHITECTURE.md` §2 first, the test second |
| `6a10d43` | **M3b steps 5b and 5c — the handset's half, which closes M3b.** §35 asks for Arabic RTL and English LTR, light and dark, on the web and on both handsets; the web half shipped in step 5a and this is the other one. **One** entry in the menu behind `legal.view`, in the position the web's side navigation puts it, because §3 asks for one place and forbids the same subject being reachable from two items — and **no module strip**, since one module is reachable from a phone and a strip of one tab makes the centre look fuller than it is. The Control Tower is built around §4's rule rather than merely obeying it: the score is the one large figure and the layout is for it reading **Unknown**, because an owner on a tenant with no published pack must see in the largest type on the screen that nothing is claimed. The six figures §4 names and does not measure are collected under one heading — six tiles reading "Not measured" would look like six faults of the screen, and omitting them would be worse, since a figure absent from a dashboard reads as zero. Only the company selection is sent: §4's figures are as-at-now by definition, and the shared filter's period would imply a period they do not have | Flutter **+1371 ~1, all passed** (1,360 before); `dart analyze` clean; no backend or web file changed, so neither suite was re-run and neither number moved; **11 new tests**, none removed and none weakened; **four negative checks, four caught** — printing the score without its state deciding first, dropping the six unmeasured figures, removing the no-entity branch, and leaving the denominator's figures unisolated for the bidirectional pass; **one real mistake caught by a guard before any test of this change** — the score formatted by hand with a literal precision, which `money_precision_test` forbids, and which the house widget draws correctly *and* isolates; rendered and **looked at** in all four corners through `test/screen_shots.dart`, which is deliberately not a `*_test.dart` file because a rendering that differs by a pixel between machines is not a defect |
| `50a443f` | **The DNS-rebinding window on the Odoo path, closed.** `HostGuard::assertSafe()` returned void, so the guard resolved a name, judged the answer, and handed the **name** to Guzzle, which resolved it again — and a record that changed between those two lookups reached the address the check would have refused. `HostResolver`'s docblock states that principle about the Legal fetcher, which pins; this path had not followed it. The guard now returns the addresses it judged and `OdooClient` pins with `CURLOPT_RESOLVE`. **Two things fell out of it that matter more than the fix.** A spread would have pinned nothing — `CURLOPT_*` are integers and array unpacking renumbers integer keys, so the option becomes `0` silently; the entry goes under `curl` and a test forbids the spread by name. And **the guard's address path could not be driven at all**, found by deleting the whole return value and watching the suite stay green: every host here is a `.test` name with no A record, so the ranges could be driven with a literal in the host position and what a *name* resolves to could not be driven by anything. `HostGuard` now takes a resolver, for the reason `HostResolver` exists, and the rebind is driven rather than described — one answer judged, a different answer after, the pin still naming the first. Both refusals the address path can give stay separate, because the second was itself a fix | backend **5,087 passed / 2 skipped / 0 failed** (52,554 assertions, 1307.99s, run alone on an idle database); web 504 passed; `pint --test` passed; the three `--check` commands all up to date; **11 new tests**, none removed and none weakened; **four negative checks** — discarding the guard's return, spreading instead of nesting, dropping the IPv6 bracketing, and the guard not returning what it judged; the fourth **came back green the first time**, which is what exposed the untestable path and is why the resolver went in |
| `e854fec` | **§13's P2's blocking half** — the owner could not add an Odoo account because the only answer to *may this installation reach that host* was `ODOO_ALLOWED_HOSTS`, an environment variable on a machine they have no shell on; and even once a host was allowed, `store()` writes no approval row and the `approveHost`/`revokeHost` routes **had no caller in any client**, so an account created from the product was refused at its first live request with no way to see why. `odoo_authorized_hosts` gives the first question a record — who authorised, who revoked, when — and `HostGuard::fromConfig()` **unions** it with the environment rather than replacing it, so a deployment that lists its hosts there keeps working unchanged. **The union widens one clause and only one**: an authorised host over http, on a disallowed port, with credentials in the URL, or resolving into a private, loopback, link-local or reserved range is refused exactly as before, each with its own test. No patterns (a wildcard authorises tenants nobody has looked at), no IP addresses (a literal cannot be re-checked by name, which is what makes the rebinding protection work), no bare internal names, and **no private addresses** — the report requires an explicitly approved security policy first, so that is §10's fifth owner decision rather than a capability quietly enabled. The guard runs **before** the row is written; revocation is immediate, because the list is memoised for the life of the process and never cached. Both refusals gained Arabic, and the one an owner meets names a screen. **Both screens now exist** — authorised hosts above the accounts, the per-account approval on the account, each printing the server's own sentence | backend **5,076 passed / 2 skipped / 0 failed** (52,536 assertions, 949.32s, run alone on an idle database); web 504 passed and built; Flutter +1354 ~1 all passed (no Dart changed, run for the record); `pint --test` passed; the three `--check` commands all up to date after regenerating `docs/openapi.json` for three new routes; **20 new tests**, none removed and none weakened; **five negative checks, five caught** — the union, the memo clearing on revoke, the pre-write guard, normalisation, and the routes' place in the re-authentication group; **two failures the repository's own guards found and both fair** — a logged exception message kept raw, which a database error can fill with its connection string, and a test pinning the old wording, rewritten to pin the property and strengthened while open; **rendered and looked at** in English, Arabic and dark with no console errors, which also closed a harness gap that predated this change: no fixture matched the bare `admin/odoo` index, so the screen was answered 401, logged out, and **could not be photographed at all**; owner-data scan clean over all 23 files, and a test host derived from the owner's own tenant name replaced before it was committed |
| `019c92c` | **§13's P1's last piece, which closes P1** — the ledger's own record of an invoice, in a card of its own beside its lines and never among them. Built as `RelatedDocuments::ledgerItemsOf()`, beside the three blocks the same controller method already serves, and walking `move_odoo_id` and **not** the `invoice_id` foreign key, which is a cache `PostSyncPasses` backfills and is empty exactly when somebody is most likely to ask. **The part that needed the thought:** `LedgerDisclosure` is an allowlist over five account shapes and **two legs of an ordinary invoice are none of them** — the tax posts to a liability, the valuation half of a cost posting to a current asset — so the most privileged account on the system sees three rows of five and they do not balance. Not a fault in the map, which is written against Odoo's own portable classification rather than account codes; a fault only if the list does not say so. It carries `lines_in_entry` against `lines_shown`, declares `balance_shown` to be the balance **of what is shown**, sets `partial`, and both surfaces draw that in words. **Who may read a tax or an inventory account is now §10's fourth owner decision**; no segment was invented to make the figures look tidy. A refusal and an empty entry stay apart, and the clients print **the server's own sentence** rather than one of their own, in both languages | backend **5,056 passed / 2 skipped / 0 failed** (52,429 assertions, 943.10s, run alone on an idle database); web 504 passed and built; Flutter **+1354 ~1 all passed**; `pint --test` passed; the three `--check` commands all up to date; **14 new tests** (8 payload, 6 handset), none removed and none weakened; **five negative checks, five caught** — the segment narrowing, the partiality, the `move_odoo_id` walk, the server's own refusal, and the handset's banner; **rendered and looked at** in Arabic, English and dark with no console errors; **two queries in a test's arrange step found to run under a closed company scope and touch nothing** — the delete failed loudly, the count beside it would have passed while asserting nothing had been looked at, and that is now trap 30; secret and owner-data scans clean over all 12 files |
| `24515ab` | **§13's P1, the presentation half** — what each line *says*, now that they are the right lines. Four of the owner's ten fields were served and two more were served and never drawn; the four that were missing are the ones that make a line checkable against paper, and three of those are stored nowhere. The product's name and reference beside the text it was billed as, because a line may have been edited after the product was named and the invoice says what the customer was told; the unit from the line where it names one and the product otherwise, resolved as the sales and purchase sides already resolve it and always by the unit's **own** name, never its category reference, which would publish forty boxes as forty pieces; the price after the discount as `price_unit` less `discount`, the arithmetic Odoo itself used to reach `price_subtotal`; the tax as `price_total` less `price_subtotal`, the difference of two figures Odoo posted and **never a rate applied to a base**, which §11 forbids; and which taxes applied, named through `TaxRate::label()`, without apportioning the line's tax between them. **A guard on the tax, because `price_total` is optional in `ModelRegistry` and its column is not nullable**: an instance that does not serve it leaves a total of zero beneath a subtotal that is not, and the difference is the whole subtotal sign-flipped — a 900.000 sale printed as 900.000 of tax. A tax and its base share a sign; a difference that does not is withheld with a reason and the two figures are published untouched. **Three states that all print as a dash and are not the same fact** — no unit recorded, a tax that could not be derived, and `[]` (Odoo charged none) against `null` (never read) — kept apart in words on every surface. Lines **ordered** at last: `invoice_items` has no `sequence`, so the same invoice could list them differently on two consecutive requests. The shared `_Line` widget carries the reference, unit, discount and tax to the order, delivery and purchase screens on the handset wherever their endpoints serve them | backend **5,048 passed / 2 skipped / 0 failed** (52,379 assertions, 871.11s, run alone on an idle database); web 504 passed and built; Flutter **+1348 ~1 all passed**; `pint --test` passed; the three `--check` commands all up to date; **24 new tests** (14 payload, 10 handset), none removed and none weakened, every figure synthetic; **six more negative checks, six caught** — the handset's unread-taxes sentence, its reference, its unit, a withheld tax drawn as `0` rather than `—`, the server's discount derivation, and the server's sign test; **rendered and looked at** in five configurations (Arabic and English, light and dark, and a 414px phone) with no console errors, which is how the duplicated rate was found — Odoo names most taxes after their own rate, so `VAT 5%` drew as `VAT 5% · 5%`; **two defects caught by the repository's own guards** — a monospaced reference on a handset that ships no fonts (empty boxes), and a duplicate `orders.tax` key the parity test would have rejected; secret and owner-data scans clean over all 11 files |
| `9ef6060` | **§13's P1, the data half** — not a V4 milestone and ahead of them. The cost of a sale was being mirrored as a second sale of the same goods: `invoice_items` is built from `account.move.line`, the mapper asked for every line carrying a `product_id` on an invoice move, and where stock is valued at invoicing Odoo posts the cost onto the invoice itself as a debit and a credit that both carry the revenue line's product **and its quantity**. One sale of N units arrived as three rows of N. Invisible in money, because the pair cancels out of every total — which is also why `IncompleteInvoiceLines`, the check that exists to notice lines disagreeing with their invoice and which compares money, passes on this data; and the demo generator models cost of goods sold as a separate `entry` move the mapper's own domain excludes, so **no fixture could produce the shape and the path was never exercised by anything**. Corrected at three depths so no single omission undoes it: `domain()` stops requesting them (which is what lets a full pass retire the rows already mirrored and keeps `CompletenessVerifier` comparing like with like), a new `invoice_items.display_type` records what Odoo said each row was, and every reader that counts a line filters — `FactSource::INVOICE_LINES` and with it `invoiced_qty`, `returned_qty` and everything downstream, `CustomerProducts`, the invoice endpoint, the untaxed-sales report. **Deliberately no backfill**: the mirror cannot invent what Odoo said about a row it wrote before it asked, and inferring it from the sign of a price is the one thing the report forbids. No accounting record is lost — the ledger step already mirrors every line of every move with an empty domain. A **twenty-fifth Data Quality condition** answers for it in the Centre rather than beside it, and its third state is the point: a row whose kind was never recorded reads **unknown, not healthy**, because `display_type` is required only from Odoo 16.0 and every pre-migration row is null, so a real installation reads unknown for every company between deploying and synchronising — which is the truth. `IncompleteInvoiceLines`' join narrowed too: the cost rows never moved its comparison but were counted, and its tolerance scales with that count | backend **5,034 passed / 2 skipped / 0 failed** (52,308 assertions, 984.64s, run alone on an idle database, at this exact tree); web 504 passed and built; Flutter **+1338 ~1 all passed**, which matters because `strings.dart` gained twelve entries; `pint --test` passed in the same invocation as the suite; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date; **fourteen new tests, none removed and none weakened**, every figure from synthetic fixtures; **six negative checks, six caught** — the old blocklist, the raw-builder grouping, the engine-side filter, the narrowed join, the unknown branch and the kind test, each removed in turn and each failing the test that guards it; **one negative check came back green and that was the finding** — Eloquent wraps the conditions a scope adds when one is an `or`, so the grouping assertion was proving the framework and not the code, and was retargeted at the raw-builder path where nothing protects you; **a handset test caught what this left there** — `data_quality_test.dart` reads every quoted array key out of the checks directory and demanded a name in both languages for each new evidence key; secret and owner-data scans clean over all 27 files, with no customer, invoice number, host, database name, price or quantity from the report anywhere in the tree |
| `bed123c` | M3b step 5a: §3's navigation consolidation on the web — **one** Compliance entry in the main menu, the Control Tower as the centre's landing view, the tax screen migrated to `/legal/tax` with `/admin/tax` redirecting there and the admin group's tax item removed; the module list as one file (`lib/legalModules.js`) that the sidebar, the centre's strip and the tests all read, because three copies drift and the way it shows is a reader following a tab into `/forbidden`; **§3's migration established as navigation-only** — the four tax API routes stay where they are permanently, since §3 says reuse them and in the same paragraph forbids duplicated tax modules, and `the_migrated_tax_routes_keep_their_own_gate` now pins their exact middleware so consolidating a menu cannot revoke or widen a screen; every one of §4's twenty-three figures rendered through its `state` and never through `value`, the score leading alone because on an uncovered tenant "Unknown" in the largest type is the point, and the six unmeasurable ones as a labelled list rather than tiles; whole-sentence translation keys with placeholders through `isolateFigures()`; the orphaned `nav.adminTax` key removed from both dictionaries; **and §13 opened** — the owner's two production reports registered as the priority queue, with the one fact established by reading the source: `HostApprovals` (per account) is built, `HostGuard`'s allowlist (per deployment) reads `ODOO_ALLOWED_HOSTS` and has no interface | backend 5,020 passed / 2 skipped / 0 failed (52,244 assertions, 683.63s, run alone); Architecture and Legal 900 passed (10,851 assertions, 77.41s); web 504 passed and built; Flutter 1,338 passed — no Dart changed in this step, run for the record; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date; lang parity 73/73 with no blank Arabic value; negative checks on the new gate test in both directions (re-gate behind `legal.view`; remove the gate) each failing the right test; **two defects caught by this round's own tests before any commit** — the sidebar offering tax in two places for one revision, and every sentence containing a figure laid out in source order, which is correct in English and the wrong order in Arabic; rendered and inspected in five configurations with no console errors; secret and owner-data scans clean |
| `9cc5f4a` | M3b step 4: §4's Control Tower as **twenty-three derived figures**, and §7's task surface — nothing stored, no `compliance_score` column, no snapshot, no cache, held by `ControlTowerIsDerivedTest` three ways (no table stores such a figure, nothing assigns one, the one file that names them contains none of seven write verbs) with a fourth test asserting the figures still exist, so the suite cannot go green by their disappearing; §4's "no coverage means unknown, not 100% compliance" held in the type as three outcomes — `no_legal_coverage`, `no_obligations_on_record`, and `estimated` where coverage is partial or an applicability undecided, `ok` only when nothing was excluded — with a test that a hand-recorded obligation does not make an unresearched country covered; the score publishing its denominator and carrying no weights, pinned; six figures unmeasurable and saying so rather than returning zero, three of them money behind `legal.view_financial_exposure` with the permission answer winning over the measurement state and withheld figures staying in the response **by name**; three new `Unavailable` reasons across all five hand-written lists in both languages and three platforms; a task opened on the **obligation** and never carrying a due date, the board on its own paginated route, and a presenter that always emits `deadline_absence` beside `statutory_due_on`; `CoverageIsDerivedTest` gaining one `echoes` declaration pinned in both directions; 47 new tests (§4, §7) | backend 5,018 passed / 2 skipped / 0 failed (52,240 assertions, 801.15s, run alone, at this exact tree); Architecture and Legal 898 passed (10,847 assertions); web 503 passed and built; Flutter 1,338 passed — which matters here because `strings.dart` gained six entries; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date; lang parity measured at 73/73 with no blank Arabic value; the five new routes confirmed in `route:list`; **twelve negative checks, twelve caught** — three of which first came back green because the break had been written against text not in the file, re-run against the real lines and then correct, recorded because a green negative check is indistinguishable from a weak test until you check which it is; **one real bug found that way** — the route first asked `can()`, which registers no ability by permission key in this codebase and so answers false for everybody, withholding the figures from the readers entitled to them; secret and owner-data scans clean |
| `71a2459` | M3b step 3: the task half of §7's workflow primitive — `tasks` with thirteen CHECK constraints and **no statutory date column at all**, because the obligation holds that date and a copy on the task drifts the moment an authority moves a deadline; `Task::statutoryDueOn()` reading it through the subject and `Task::deadlineAbsence()` naming which of four things a null means, so a date the caller cannot reach is never presented as no deadline; `tasks_one_live_per_subject_and_kind` as a partial unique index — partial on the live states so settling frees the subject, partial on a stated subject so two general tasks do not collide, both halves pinned from `pg_indexes`; `TaskBoard` as the only writer, with the scope lifted for its idempotency lookup on a premise a test holds (a task's scope is derived from its subject, so holding the subject entails holding its tasks) and the scheduled-run case that lift exists for given a test of its own; the assigner a required argument rather than a nullable one defaulting to the assignee; settled terminal; `TaskScope` mirroring `ApprovalScope` minus one claim of its docblock that proved false; `tasks` counted by the jurisdiction retention guard; 44 new tests (§7) | backend 4,971 passed / 2 skipped / 0 failed (51,934 assertions, 819.20s, run alone); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date; the migration applied, rolled back and re-applied with its thirteen CHECK constraints and five indexes confirmed in `pg_constraint` and `pg_indexes`; twelve negative checks — eleven failed the right test and one left the suite green, chased down to this query builder compiling an empty `whereIn` to `0 = 1` and recorded as inconclusive rather than as tested; one real gap found that way, since closed — no test had exercised the scheduled-run path the scope lift exists for; secret and owner-data scans clean |
| `dd7ac1f` | M3b step 2: the obligation HTTP surface — four routes across two permission tiers, scoped by `LegalEntityScope` on the model so a refusal is a 404 and not a 403; the three axes presented as three, always a word and never a dash, with a negative check that renders `unknown` as `-` and watches the suite fail; `no_due_date_because` carrying the named reason beside an empty date; `overdue` computed on read rather than stored; `ObligationRegistry::markCompliant()` as the only path to compliance, stating §9's three conditions with reasons and keeping the evidence when a status move is refused; closure that leaves the status alone and says so; `coverage_note` on every response; seven language keys in both languages and four OpenAPI descriptions; 21 new tests (§9) | backend 4,927 passed / 2 skipped / 0 failed (51,798 assertions, 970.85s, run alone); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date, and `premier:openapi --output` exits 0; six negative checks, each failing the right test; one defect found by the tests — `markCompliant()` was stricter than `legal_obligations_compliant_rests_on_a_rule` and left every manual obligation permanently non-compliant — and one caught by `OpenApiResponseContractTest`, which named the evidence route answering 201 where the document declared 200; secret and owner-data scans clean |
| `a0a3812` | M3b step 1: deadlines from a reviewed `due_date` rule and nothing else — `dated_by` on the filing requirement's own outcome naming the rule that dates it (declared, never inferred from a key's shape), the rule pinned while its version is not, the shape checked by `RuleOutcome` and the referent by `LegalRuleRegistry`, one `KEY_SHAPE` for both; `DeadlineResolver` evaluating the dating rule rather than reading its outcome, so only a `yes` yields a date; six anchors resolved and three refused by name with a test pinning the division; the offset order fixed and tested, months clamped rather than rolled over, no weekend or holiday shift and `due_basis` saying so; the zone inherited down the jurisdiction chain and no date at all where none states one; `due_rule_version_id` with `legal_obligations_due_date_names_its_rule` making "no date without a rule behind it" a database invariant; 27 new tests (§9) | backend 4,906 passed / 2 skipped / 0 failed (51,660 assertions, 950.70s, run alone); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date; the migration applied, rolled back and re-applied with its CHECK and foreign key confirmed in `pg_constraint`; eleven negative checks — nine failed the right test, one inconclusive, and one passed and exposed a test-helper defect that made both database-refusal tests vacuous, since fixed; secret and owner-data scans clean |
| `e7f9018` | M3a: §9's obligations — `legal_obligations` and `legal_obligation_evidence` with thirteen CHECK constraints, a two-column foreign key that keeps one entity's evidence off another entity's obligation, and a trigger that refuses `compliant` with no evidence row; the §9 deduplication key as a unique index with the entity first; `FactEvidence` (an unanswered input is an absence with a named reason, never a zero, and `ai_proposed` cannot answer a rule), `ObligationPeriod` (no fiscal year assumed where no `fiscal_period` fact is recorded), `ObligationRegistry` (the only writer; a filed obligation frozen, an unchanged one not written at all) and `ObligationEngine` (three of the eight rule kinds can put anybody under a duty; nothing derived is ever called compliant); `EvaluateLegalObligations`, `premier:evaluate-obligations` and its 03:20 schedule, choosing entities by `registered()` AND `live()`; `runUnscoped` given the guard its docblock had promised; no deadline derived, `due_on` null by design; four defects fixed and 55 new tests (§9) | backend 4,879 passed / 2 skipped / 0 failed (50,936 assertions, 810.72s, run alone); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date; the migration applied, rolled back and re-applied with its thirteen plus three CHECK constraints confirmed in `pg_constraint`; fourteen negative checks, one of which passed and exposed a real coverage gap, since closed; secret and owner-data scans clean |
| `166aa5e` | M2c: `SourceFetcher` as the only way anything in the codebase may reach a source URL — GET only, two separate authorisations, the allowlist matched against the stored `fetch_host`, redirects followed by hand with every check re-run per hop, every resolved v4 and v6 address judged, size enforced on the declared and the actual length, and the request pinned with `CURLOPT_RESOLVE`; `legal_source_checks` with a fourteen-reason closed vocabulary, both digests, the version compared against and a three-valued `changed` the database enforces; `CheckLegalSource` on the `default` queue, `premier:check-legal-sources` and its hourly schedule; three routes that make the monitoring readable; six language keys in each language; two defects fixed in `recordCheck()` — a dead staleness branch and `withdrawn` overwritten by a 200 — and 44 new tests (§8) | backend 4,820 passed / 2 skipped / 0 failed (50,100 assertions, 648.79s, run alone); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date, and `premier:openapi` itself exits 0; the migration applied, rolled back and re-applied with its partial index, four CHECK constraints and two foreign keys confirmed against `information_schema`; five negative checks each named the guard it broke; secret and owner-data scans clean |
| `76142cb` | M2b: `CountryPackRegistry` and `LegalRuleRegistry` as the only writers of the packs and rules, `CountryPackController` and `LegalRuleController` behind 24 routes across three permission tiers with `reauth` on the three acts whose consequence leaves the building, coverage derived from the packs and held to two writers by `CoverageIsDerivedTest`, simulation on the wire, 21 language keys in each language including the twelve trace reasons, 24 OpenAPI descriptions, and 80 new tests (§§6, 7) | backend 4,776 passed / 2 skipped / 0 failed (49,593 assertions, 712s); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date, and `premier:openapi` itself exits 0; secret and owner-data scans clean |
| `06a0056` | M2a: the country packs and the rules they carry — five tables with two plpgsql triggers and nineteen CHECK constraints, the restricted declarative DSL (`RuleExpression`), the typed input catalogue (`RuleInputs`), the three-valued engine and its trace (`RuleEvaluator`, `RuleVerdict`), the per-kind outcome contract (`RuleOutcome`), five models, 152 new tests, `JurisdictionRetention` taught about packs, and `LegalBoundaryTest`'s public-knowledge guard widened from two tables to nine (§§6, 7) | backend 4,696 passed / 2 skipped / 0 failed (48,513 assertions, 501s); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date; migration applied, rolled back and re-applied |
| `6adb88a` | M1d: closing M1 — `LegalEntityScopeOptOutTest` (eight cases, four verifiable kinds of opt-out, verified to bite), the `LegalEntityScoped` docblock corrected, and the `source_note` disclosure its stale-claim check found (§6) | backend 4,544 passed / 2 skipped / 0 failed (48,172 assertions, 494s); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date |
| `b70cfd5` | M1c: the Country Builder's administration — `JurisdictionRegistry`, `JurisdictionRetention`, `PublicUrl`, `LegalServiceProvider`, eight routes, eight language keys in both languages, the duplicate-registration check behind `legal_entities_registration_unique`, and 53 new tests; plus three defects they caught (§6), one of them a 500 on `GET jurisdictions/{id}` for every jurisdiction with a parent | backend 4,535 passed / 2 skipped / 0 failed (48,125 assertions, 495s); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date |
| `71f557f` | M1b: the versioned source registry — two tables with two plpgsql triggers and twenty CHECK constraints, `SourceDigest`, `SourceRegistry`, twelve routes across three permission tiers, four new language keys in both languages, and 103 new tests; plus one narrow widening of `Redactor::array()` and two defects it and the architecture tests caught (§6) | backend 4,482 passed / 2 skipped / 0 failed (47,726 assertions, 652s); web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date |
| `55a8567` | M1a: the legal identity foundation, the shared approval primitive, eleven permissions, five migrations, nine routes, 109 new tests, and six of §34's fifteen documents | backend 4,379 passed / 2 skipped / 0 failed; web 503 passed and built; Flutter 1,338 passed; `pint --test` passed; `premier:openapi --check`, `premier:metrics-doc --check` and `premier:ai-corpus --check` all up to date |
| `59c594a` | The V4 specification at `docs/specifications/MASTER_V4.md`, redacted; the Flutter V3 closeout (reauthentication sheet, mobile user administration, user creation and editing) | `pint --test` passed; web 503 passed; `npm run build` green; `flutter test` 1,338 passed |
| `6818316` | V3 baseline merged into `main` | the V3 release gate |

## 3. The gate the handoff required, and what it actually showed

The owner's addendum reported a pre-V4 baseline and asked for it to be verified rather than
trusted. Verified, on this container, against this branch:

| Claim in the handoff | What was found |
|---|---|
| `main` at `6818316` | confirmed — it is the parent of `59c594a` |
| Repository PUBLIC | confirmed |
| Backend 4,266 tests passing | confirmed at the baseline; see §6 for the current figure |
| Web 503 tests passing | confirmed — 503 passed, 0 failed |
| Flutter 1,300 tests passing | 1,300 at the baseline; 1,338 after the V3 closeout in `59c594a` |
| CI 7/7 | not re-run on this container; CI runs on push |
| 270 findings adjudicated, 257 resolved, 11 critical + 52 high closed | taken as read. The handoff forbids another unrestricted audit cycle, so this was not re-adjudicated. The regression protections those findings left behind are exercised by the suites above, which pass. |

**Two V3 items the addendum listed as open were closed in `59c594a`**, before V4 work began:
the Flutter password reconfirmation mechanism, and mobile user administration including user
creation forms, with authorization and regression tests (`mobile/test/reauth_test.dart`,
15 tests; `mobile/test/user_admin_test.dart`, 23 tests). The existing protection was preserved,
not bypassed: the handset asks for the password and the server stamps the Sanctum token exactly
as the web client does. Nothing on the handset can reach an administrative route without that
stamp.

## 4. Milestones

| Milestone | State | Note |
|---|---|---|
| M0 — preflight and V3 completion gate | **done** | §3 above; `docs/v4/ARCHITECTURE_AND_REUSE.md`; the specification saved and redacted |
| M1 — shared foundation and legal identity | **done** | identity, the shared approval primitive, the versioned source registry, the Country Builder's administration and the scope guard, all green (§5). The only thing §7 still records is the task half of the workflow primitive, which belongs with M3's obligation tasks |
| M2 — legal knowledge, Country Builder, research | **done** | M2a: the pack and rule tables, the declarative DSL, the three-valued engine and the outcome contract, with every guard in §7 of `docs/v4/RULE_ENGINE_AND_SOURCE_VERSIONING.md` asserted against Postgres. M2b: both registries, 24 routes across three permission tiers, coverage derived from the packs and held to two writers by `CoverageIsDerivedTest`, and simulation on the wire. M2c: `SourceFetcher` as the only way anything may reach a source URL, two separate authorisations, hand-followed redirects, address checks over v4 and v6, and `legal_source_checks` with a three-valued `changed` the database enforces. §8's semantic diff is **not** built and is recorded in §9 rather than counted here |
| M3 — obligations, Control Tower, legal navigation | **done** | M3a: `legal_obligations` and `legal_obligation_evidence` with thirteen CHECKs, a two-column foreign key and the evidence trigger; `FactEvidence` turning recorded facts into evidence a rule may read, with a named reason for every gap; `ObligationPeriod`; `ObligationRegistry` as the only writer; `ObligationEngine`; and the daily `premier:evaluate-obligations`, proven idempotent rather than asserted to be. M3b step 1: a filing requirement names the `due_date` rule that dates it (`dated_by`), one regex for a rule key across the pure class and the registry, `DeadlineResolver` evaluating that rule rather than reading its outcome, six anchors resolved and three refused by name, the offset order fixed and tested, no weekend or holiday shift, the zone inherited down the jurisdiction chain, and `legal_obligations_due_date_names_its_rule` making "no date without a rule behind it" a database invariant. Steps 2 to 5c are all done: the obligation surface, §7's task half, §4's Control Tower as twenty-three derived figures, §35's navigation shell on the web with §3's tax navigation migrated into it, and the handset's half of both. What M3 does **not** carry is §8's semantic diff, recorded in §9 |
| M4 — tax, audit, readiness, filings | **in progress** | §12 is the work order. **M4a done**: `TaxPosition`, recorded tax from `invoice_taxes` against an estimate from an approved rule version, the gap between them returned `estimated` and never `ok`, no estimate where no rule states a rate and none where several do, every estimate naming the rule version and rate it came from, only verified company links counted and the exclusions carried with the answer, nothing stored. `RulesInForce` extracted so one answer to *which rules are in force* serves both engines (§5b). **M4b done**: the rate decision itself — a fourth rule-input source (`sale`) with a closed catalogue of what the mirror can tell a rule about the goods, each rate rule's own approved applicability evaluated against each distinct shape of sale, and the three ways not to decide (no rule, several that disagree, a rule that could not be answered) kept apart and never resolved by picking one. **M4c done**: `GET legal/entities/{entity}/tax-position` with a `TaxDisclosure` that `TaxPosition::for()` requires and does not default, and the screen on the web and the handset — each with its own filing-period chooser, because a calendar quarter is not an analytics range; §3's one-menu-entry rule put the handset's second module on a strip inside the centre rather than in the menu. **M4d done**: `DerivedFigure` and `DerivedFigures`, which answer the `derived` input source nothing answered before — four figures over six windows, in the entity's own currency over verified links only — and `ThresholdPosition`, which puts each figure beside the approved limit it is measured against, refusing a comparison whose figure, window or unit is not settled and never reporting a crossing as an obligation. **M4e done**: `GET legal/entities/{entity}/thresholds`, which takes no period because a threshold has none of its own, with the limits at `legal.view` because an approved limit is public legal knowledge and the figure beside each at `finance.view` because it is this business's turnover — and the crossing withheld with the figure, since one bit saying a business is over a limit is the same disclosure in one character; drawn on the web and the handset, with no bar where nothing was compared. **M4f done**: §10's other tax types, and most of what it delivers is a refusal. `TaxType` makes a rate rule say which tax it is for — a declared `tax` field on a rate outcome, falling back to the key the curator already wrote (`vat.standard`, `withholding.services`) so no rule in force becomes unattributed. That closed a **latent defect in shipped code**: `TaxPosition::ratesInForce()` took every percentage rate in the jurisdiction, so the first withholding rate a curator approved would have been applied to the sale base, and nobody would have caught a quarter's estimate 5% high from the figure. The first fix was itself incomplete and a test caught it — `RateDecision` was still passed the unfiltered version list, so a withholding rule competed to rate a sale and the period came back `rate_not_settled`: not a wrong estimate but an absent one, which is quieter and worse. `OtherTaxPosition` then answers the three: **payroll and customs are `BASE_NOT_MIRRORED`**, a new reason that says the KIND of record does not exist here and no period will produce it — this platform mirrors no employees, no payroll runs, no customs values and no tariff codes, and inferring a payroll base from a wage expense account is an accounting entry read as a payroll fact while inferring a customs value from a movement is a number invented and then called tax. Their approved rules are still listed, because *no rule exists* and *a rule exists and its base cannot be measured* send a reader to different places. **Withholding is answered in part**: supplier documents whose partner's country differs from the entity's, returned `estimated` and never `ok` because country is a proxy for tax residence and not the legal test, with suppliers of unrecorded country excluded from the base **and counted**, since assuming resident understates it and assuming foreign overstates it. Several rates with nothing to decide between them is `RATE_NOT_SETTLED` — a supplier payment carries no product, category or fiscal position for an applicability to read. 15 engine tests, 6 API tests, negative checks 230–232. **M4 still owes** §10's forecast of when a threshold will be crossed, §11's continuous audit, §12's closing workspaces and §13's filing exports |
| M5 — governance, cross-border, industries, product compliance | **in progress** | **M5a done**, and it repairs a defect rather than adding a feature: `ApprovalGate::approve()` and `reject()` had **no caller in `backend/app` and no route**, while three routed acts spend an approval through `consume()`, which refuses `not_approved` unless the row is approved — so on a real installation a curator could raise a request, watch it sit `pending` for ever, and never put a single rule in force, and every engine reading *active* rule versions would answer "no approved rule" permanently. Four routes now close it: the queue, one request with its payload, and three decisions. The first test drives a rule version to `active` **through HTTP alone**, which could not have been written before this commit. **M5b done**: `any_in` and `all_in`, the `reads: set` declaration, `SetCompleteness` and `HeldSet` — a set travels with the claim that backs it, the claim is a word and never a default, and the per-source restriction is enforced in the **evaluator** as well as in `FactEvidence`, because `simulate()` reaches the evaluator without passing the gatherer. No `none_in`, which `not(any_in)` already is; no migration; no completeness attestation, so a fact-sourced set answers only the direction that creates an obligation and never the one that would excuse an entity from one. **M5c done**: the row count narrowed to the direction a lower bound supports, by a rule derived from the shape of a comparison rather than reasoned operator by operator, and `inputs` folded into both §4 payloads. **M5 still owes** an ordered quantifier over a set (the UBO and licence-expiry limbs), entity lifecycle events, §15's verified industry activities, obligation merging with provenance, intercompany relationships (whose consolidation half waits on §10's open owner decision), and §16's product compliance |
| M6 — risk, expansion, simulator, additional modules | **in progress** | **M6a done**: §21's register — `legal_risks` and `legal_risk_evidence`, nineteen CHECKs keeping a suspicion, an established finding and an authority's determination as three claims rather than one row with a flag, severity/likelihood/confidence as three independent columns nothing multiplies, and `RiskRegister` as the only writer. **M6b done**: `Metric` gained a fourth state, `range`, which carries two bounds and no value and so fails closed on every client that has not been taught it (R4.21); penalty bands and exclusivity groups, so two penalties the law offers as alternatives are reported as the band they bound and never as their sum (R4.13, R4.14); `PenaltyExposure`, which rolls exposure up per entity, jurisdiction and period, keeps imposed money apart from modelled money, excludes and COUNTS a model's proposals and closed risks, and refuses a total rather than shrinking one when a rate is missing (R21.16); the server-side heatmap with each cell's count, overdue count and the filter that drills into exactly those rows (R21.15); the per-risk history, read out of the append-only audit log and carrying the shape of each change and never its words, because that table has no notion of either of the module's narrower grants (R21.14); corrective actions as tasks on the shared board, the one kind a subject may hold several of and the only kind the database requires an assignee for (R21.11); the §33 guardrails a model cannot pass — no imposed penalty, no determining document, no uncited claim (R21.19, R21.22); the statutory-deadline detector, whose push says "a compliance deadline" and carries no figure, no title and no counterparty (R21.10); `legal_cases` and `legal_case_risks` with the chain violation → penalty → objection → appeal, and a cycle check in code because a row-level CHECK sees one hop (R21.18); and the explainable projection, which publishes its input series, the chosen method, every candidate with its backtest error and the rule versions used, carries no probability of liability in any field, and excludes imposed penalties so a projection and a liability are never added (R21.21). `ExternalActionBoundaryTest` holds R21.19's other half: no route in the centre sends, files or submits anything today, and the first one that does will need `legal.approve_actions`. **M6b was then reviewed adversarially** — five independent reviewers over its eight commits, one each on the arithmetic of money, company and entity isolation, what leaks past the two gates, the integrity of a claim, and whether the payloads tell the truth about what is missing — and the review earned its cost: 24 findings, 22 of them reproduced by verifiers before being fixed. The three that mattered most were all §35 breaches the roll-up's own docblock claimed to prevent: an imposed penalty inside an exclusivity group was published as the top of a potential estimate while the imposed figure denied it existed; a reviewer establishing the cheaper alternative made an imposed amount vanish from every figure; and the forecast's input series summed the alternatives the total refuses, publishing a monthly figure above the exposure screen's own band ceiling and projecting from it. Beside those: a heatmap cell that could report more overdue risks than risks, an empty jurisdiction row that denied something about the whole entity, a corrective action's words readable on the shared task board, four guards narrower than the constraints behind them (which turn a refusal into a 500), `?? $existing` reading the old value when a request sent an explicit null, and two foreign keys naming any case and any obligation where their neighbours in the same migration named one legal person. **M6c done**: §19's expansion advisor. `ExpansionDimension` as sixteen named dimensions with five shapes and four outcomes; `ExpansionStudy` and `StudyLibrary`, which stamp the definition version on save and name each reason a replay cannot be honoured rather than quietly returning fewer rows; `ExpansionFact` and its ten CHECKs, so an unresearched cell is a cell that says it is unresearched and never a blank one; `ComparisonMatrix`, which decides the money gate ONCE per matrix and withholds a figure by naming the permission it wants rather than zeroing it; `ProfileOutcome`, which answers what a jurisdiction allows against what this owner actually wants, keeps a prohibition prohibited, answers `UNKNOWN` naming the activity nobody has researched, and answers `CAPPED` for a threshold inside the turnover band; `CostTotals`, whose total is dated by its OLDEST item and which refuses a total outright rather than shrinking one when an item cannot be priced; and `MarketRequirements`, which keeps a requirement with no market attached and sets aside — and counts — the ones no chosen market matches. R19.22 was a real privacy gap found in this module's own code during review: the comparison was publishing formation costs and renewal schedules to anyone holding `legal.view`, and the gate now sits on the figure and its breakdown while deliberately NOT withholding the eligibility answers, which are legal knowledge rather than this business's money. 27 matrix tests, 11 API tests, negative checks 200–215. **M6 still owes** §21's own screens (R21.23 and R21.24, which are M9), §19's R19.13 (taxes and reliefs read from the same approved rule versions the Tax Center uses, with no second tax table) and R19.19 (recommendations cited from the study's own facts, excluding `ai_proposed`), §20's simulator, §24's additional modules, and §4's R4.10 and R4.18 |
| M7 — documents, advisors, correspondence | not started | |
| M8 — AI CLCO, collaboration, continuous monitoring | not started | |
| M9 — unified Web/Flutter UX and integration | not started | |
| M10 — release verification | not started | |

## 5. What M1 has actually built

### The decision that shapes everything after it

A legal entity is **not** a row in `companies`. `companies` mirrors Odoo: every row has a
NOT NULL `odoo_connection_id`, a NOT NULL `odoo_id`, and a unique index across the pair. It is
a mirror, and a mirror cannot hold a company that does not exist in Odoo — which is precisely
what §5 of the specification asks for when it asks for *planned* entities and for entities whose
books live somewhere else entirely.

Extending `companies` to allow a null `odoo_connection_id` was considered and rejected, for four
reasons that are written out in full in the migration that creates `legal_entities`:
`CompanyContext::connectionIds()` would pluck a null into a `whereIn`; the unique index would stop
meaning anything; every sync path would have to learn the difference between a mirrored row and a
typed one; and a planned entity would become indistinguishable from a real one.

So: `legal_entities` is the canonical legal identity, beside `companies`, never instead of it.
`legal_entity_companies` is the audited link between the two. The link is a fact a person
verifies, not a guess a job makes.

### Tables (6 migrations, all reversible — `migrate:rollback` and re-`migrate` both exercised)

| Table | What it holds | Scoped how |
|---|---|---|
| `jurisdictions` | country / state / emirate / free zone / municipality, with a self-referencing parent, fiscal year start, and a `coverage_status` that starts at `unknown` | **not scoped** — §29 permits public legal knowledge to be shared, and this table holds no company fact |
| `legal_authorities` | the bodies that issue registrations, per jurisdiction | not scoped, same reason |
| `legal_entities` | the canonical identity: kind (`registered` \| `planned`), status, names in both languages, country, form, registration and tax numbers, formation and dissolution dates, functional currency | `LegalEntityScope` on `id` |
| `legal_entity_companies` | the audited link to a `companies` row, with `link_state` (`proposed` \| `verified` \| `rejected` \| `unlinked`) and who did what when | `LegalEntityScope` on `legal_entity_id` |
| `user_legal_entity_access` | direct grants, for entities no company can reach | not scoped — it *is* the grant table |
| `legal_entity_facts` | dated legal facts: `fact_key`, a jsonb `value`, provenance, an effective period on the legal clock and a `recorded_at` on the system clock, with supersession | `LegalEntityScope` on `legal_entity_id` |
| `legal_entity_establishments` | branches, offices, warehouses, with an optional link to a `warehouses` row | `LegalEntityScope` on `legal_entity_id` |
| `legal_entity_registrations` | registrations with an authority: number, status, period in force, filing period in days | `LegalEntityScope` on `legal_entity_id` |
| `legal_sources` | §8's registry: one row per place law comes from — kind, authority, URL and the host parsed out of it, `fetch_allowed` (default FALSE), licence permission for the text, monitoring health, and a review state that starts at `proposed` | **not scoped** — a published law is public knowledge about a country, not a fact about anybody's business |
| `legal_source_versions` | the text itself, versioned: label, article or section, the permitted original text **or** an evidence reference, both digests, translation and interpretation under their own keys, the legal clock (`published_on`, `effective_from`, `effective_to`) kept apart from the system clock (`retrieved_at`, `recorded_at`), verification state and confidence, the supersession chain, and the approval the acceptance was granted on | not scoped, same reason |
| `approvals` | the shared approval record: operation, payload and its digest, scope, jurisdiction, version, recipient, expiry, single-use claim, idempotency key | `ApprovalScope`, three branches |
| `approval_events` | every transition, refusals included | not scoped — it carries no company fact and every read goes through its scoped parent |

Four constraints in that set are worth naming, because they put a rule of the specification into
the database rather than into a service that can be bypassed:

- `legal_entity_companies_one_live_per_company` — a partial unique index on `company_id` where
  `link_state IN ('proposed','verified')`. §5's "do not duplicate a real company", enforced by
  PostgreSQL. The reverse is deliberately *not* constrained: one legal entity may hold companies
  in two Odoo accounts, which is §5's multi-source case.
- `legal_entities_planned_is_unregistered` — a planned entity may not carry a registration number.
- `legal_entities_dissolution_agrees` — `(status = 'dissolved') = (dissolution_date IS NOT NULL)`.
  The status and the date cannot disagree.
- `legal_entity_facts_confidence_is_a_proposal` — a confidence figure may exist only on an
  `ai_proposed` fact, and only between 0 and 1. An observed fact has no confidence; it has a source.

### Scope

`LegalEntityContext` (a scoped singleton, built from `CompanyContext`) answers one question: which
legal entities may this reader cite. The answer is the union of

- entities **verified**-linked to a company in the reader's `user_company_access`, and
- entities granted directly in `user_legal_entity_access`,

and for the owner, all of them. A *proposed* link grants nothing until a person verifies it — a
bug found by a test, not by reading (see §6).

`LegalEntityScope` is a global Eloquent scope with a single predicate and no nullable variant. It
fails closed: an empty scope becomes `whereRaw('1 = 0')`, exactly as `CompanyScope` does. There is
deliberately no `LegalEntityScopedNullable` trait, and `LegalSchemaScopeTest` fails the build if
one appears, because a nullable scope column is a row that belongs to everybody.

`ResolveLegalEntityContext` runs in the api group directly after `ResolveCompanyContext` and before
`SubstituteBindings` — verified empirically, positions 11, 12 and 13 in the resolved priority list.
A request with no `entities` parameter gets the reader's default scope; `?entities=all` widens to
every entity the reader may reach; `?entities=` that parses to nothing resolves to *nothing*, not
to the default, so an explicit narrowing cannot silently widen.

### Permissions

Eleven keys were added to `Permissions::catalogue()` in group `legal`, each with English and Arabic
names and descriptions:

`legal.view`, `legal.manage_entities`, `legal.manage_rules`, `legal.approve_rules`,
`legal.manage_obligations`, `legal.manage_filings`, `legal.manage_documents`,
`legal.manage_advisors`, `legal.approve_actions`, `legal.view_sensitive_parties`,
`legal.view_financial_exposure`.

Two are refinements of `legal.view` — the sensitive-parties and financial-exposure keys cannot be
held without it. Five are marked sensitive. **No system role receives any of them.** Every key
opens something that did not exist before, which is the same judgement `finance.plan_cash` and
`inventory.decide_reorder` already record; the owner holds all of them through `is_owner` and grants
the rest deliberately.

### The permission migration on a live database

`2026_12_30_090000_the_eleven_legal_permissions_on_a_live_database.php` is insert-only. It reads
`Permissions::catalogue()`, inserts the keys the `permissions` table does not yet hold, and
continues `sort_order` from the current maximum. Its `down()` deliberately does nothing: dropping a
permission row would cascade to every grant that references it, and an accidental rollback must not
silently revoke a colleague's access. This is the pattern `2026_12_18_040000` established.

### API

Nine routes under `api/v1/legal/`, all behind `permission:legal.view`:

| Method | Path | Extra gate |
|---|---|---|
| GET | `legal/fact-keys` | — |
| GET | `legal/entities` | — |
| GET | `legal/entities/{entity}` | — |
| POST | `legal/entities` | `permission:legal.manage_entities` |
| PATCH | `legal/entities/{entity}` | `permission:legal.manage_entities` |
| POST | `legal/entities/{entity}/facts` | `permission:legal.manage_entities` |
| POST | `legal/entities/{entity}/companies` | `permission:legal.manage_entities`, `reauth` |
| PATCH | `legal/entities/{entity}/companies/{link}` | `permission:legal.manage_entities`, `reauth` |
| DELETE | `legal/entities/{entity}/companies/{link}` | `permission:legal.manage_entities`, `reauth` |

Linking a legal entity to a company decides which readers can see that entity's facts, so all three
link routes sit behind `EnsureRecentAuthentication`, the same protection the user administration
routes use.

Every refusal of an out-of-scope id is **404, never 403**. A 403 would confirm the row exists.

### Fact keys

`LegalFactKey` declares seventeen keys with, for each, whether it is sensitive and which value
fields are required and optional. Six are sensitive: shareholder, ultimate beneficial owner,
director, bank account, accounting source and assigned advisor. Sensitivity is **not a column** —
it is derived from the key, so it cannot drift per row, and `isSensitive()` returns `true` for an
unknown key, which fails safe. `LegalBoundaryTest` fails the build if a fact key appears anywhere in
the codebase without being declared here.

### Approvals — the shared primitive §2 asks for

§2's reuse table: "Workflow/approval capability (if absent or incomplete, implement shared reusable
primitives) … never build a legal-only competing workflow engine". The repository had no general
one. `PlanningAssumptionLog` is approval-shaped but belongs to cash-flow planning: its row is a
planned figure, its statuses are that figure's lifecycle, and its scope is a single `company_id`.
Nothing in it generalises to "a person authorised this exact payload, to this exact recipient, under
this rule version, until this moment".

So `App\Domain\Approvals` is a module of its own, beside `Domain\Legal` and not inside it. The legal
centre is its first caller, not its owner.

§4 requires an approval be "specific to recipient, payload, company, jurisdiction, version, expiry
and operation" and asks that approvals be bound "to exact immutable payload hashes; changes
invalidate approval". Seven bindings, seven columns — `operation`, `payload` + `payload_digest`,
`scope_kind` + `company_id`, `jurisdiction_id`, `subject_version`, `recipient`, `expires_at`.

| Piece | What it is |
|---|---|
| `ApprovalDigest` | Canonical encoding then SHA-256. Keys sorted recursively; list order preserved; **floats and objects refused outright**, because a figure that matters is a decimal string in this codebase and a float that round-trips differently would silently invalidate an approval |
| `ApprovalOperation` | Eleven declared operations, each with the permission a decider must hold, whether a second person is required, whether the approval is spent when acted on, how long it stands, and whether §4's "qualified human review" applies |
| `ApprovalGate` | `request`, `approve`, `reject`, `withdraw`, `supersede`, `consume`, `standingFor`. Returns `[$row, $problems]`, the shape the legal controllers already understand |
| `ApprovalScope` | Three branches — `global`, `company`, `legal_entity` — each built only when its id set is non-empty |
| `approval_events` | Every transition **including the refusals**, which is the only way §29's replay scenarios can be asserted on |

Four decisions worth recording:

- **The digest is checked twice.** Once when the decider decides, against the digest they were
  shown; once when the act is performed, against the payload actually about to be acted on. One
  check alone leaves the other half open — the first lets a payload change between decision and act,
  the second lets a decider approve a description of something they never saw.
- **A single-use approval is claimed by one conditional `UPDATE`.** Two submissions racing for the
  same approval both run it; exactly one affects a row. A read followed by a write would let both
  pass, and §29 asks for repeated external attempts to be tested.
- **Dual control does not exempt the owner.** `Escalation` exempts the owner from the escalation
  rule, because the owner's authority is what everything else is measured against. Dual control is
  not about authority; it is about a second pair of eyes on an act that cannot be undone, and one
  person is one person whoever they are. Two operations require it — enforcement activation and
  cross-connection consolidation — so for a single-owner business both are unavailable until a
  second person holds the permission. That is the correct answer, not a gap.
- **Approving does not perform the act.** §4 says approval "is necessary but not sufficient" and
  needs "a supported separately authorized connector"; §29 forbids any legal workflow writing to
  Odoo. The gate grants authority and records that it was spent. The thing that acts is elsewhere,
  and asks here first.

Two foreign keys on `approvals` were wrong when first written. Both were found by holding the CHECK
constraints against the delete behaviour — not by a test — and the correct answer turned on a fact
about this codebase that had to be checked rather than assumed: **`User` is soft-deleted
everywhere, and nothing in `app/` calls `forceDelete()`, while `Company`, `OdooConnection` and
`LegalEntity` are all hard-deleted.**

- **`company_id` nulled on delete, and this key does fire in real operation** — purging an Odoo
  connection deletes its companies. `approvals_company_scope_agrees` asserts
  `(scope_kind = 'company') = (company_id IS NOT NULL)`, so nulling the column while `scope_kind`
  still said `company` would violate it: the DELETE would fail, and a single stale company-scoped
  approval would be enough to block removing a company or purging the connection it hangs off. It
  cascades now. An approval for a company that no longer exists authorises an act with nothing left
  to act on.
- **`requested_by` cascaded on delete.** A hard delete of the person who asked for an approval
  would have **silently deleted the record of the official act it authorised** — approved,
  consumed, externally filed, gone because an employee left. It nulls now, like
  `audit_logs.user_id`. `requested_at` stays NOT NULL, so the moment survives, and the gate's
  comparisons against a live user fail closed on NULL because `(int) null` is `0` and no user has
  id `0`.

The attribution CHECKs were **left strong on purpose**, which was the harder call.
`approvals_consumption_follows_approval` demands `consumed_by IS NOT NULL`, and `consumed_by` is
`ON DELETE SET NULL`, so a hard delete of the consumer is **refused** by a constraint violation.
Relaxing the CHECK would let a row say that an authority was spent, by nobody. The refusal is the
better of the two failures: loud, recoverable, and it leaves no false record behind.
`legal_entity_companies_verified_is_attributed` and `legal_entity_facts_verified_is_attributed` are
the same decision — §9 lets a verified fact close an obligation, so a verification with no name on
it is worse than no verification. None of these refusals arises today, because users are
soft-deleted; a future erasure path has to decide what becomes of such rows rather than discover it.

Three tests pin all of it, written against the gate rather than hand-built rows:
`a_hard_delete_of_the_requester_keeps_the_record_of_the_act`,
`a_hard_delete_is_refused_while_a_consumed_approval_bears_the_person_s_name`, and
`a_company_scoped_approval_goes_with_its_company_rather_than_blocking_the_delete`.

### Removing an Odoo connection, after V4

`ConnectionRetention` enumerated every table keyed by `odoo_connection_id` in three lists, and
`ConnectionRetentionTest::the_table_list_covers_every_table_keyed_by_a_connection` compares that
union against the live schema so a table added later cannot escape the inventory. V4 added one —
`legal_entity_companies` — and it fits none of the three:

| List | Why not |
|---|---|
| `SCOPED_TABLES` (the mirror) | A link is not mirrored from Odoo. Odoo has never heard of it and a resync cannot restore it. Counting it as mirrored data would make `holdsData()` report a never-synchronised connection as holding business records — the mis-reporting the `odoo_host_approvals` note already exists to avoid |
| `CONNECTION_RECORD_TABLES` | It describes a business, not where this account may connect |
| `CONNECTION_FILTER_TABLES` | That list's contract is "survives its removal". This key cascades |

So there is a fourth: `LEGAL_IDENTITY_TABLES`, reported under its own heading in `inventory()`,
refused under its own message, and purged first — because `legal_entity_companies.company_id`
cascades too, and once `companies` goes the rows are already gone and the purge's own account of
what it removed would be untrue.

What the owner is told before removing a connection: how many live legal links name it, and **which
legal entities would be left with no company at all** — computed by
`entitiesLosingTheirLastCompany()`, which excludes an entity that also holds a live link in another
Odoo account, because one business keeping two sets of books still has a route. The entity itself is
never deleted; it is not keyed on any connection. What it loses is its route to that account's
books, and an entity whose only verified link was there becomes unreachable to every reader who held
it only through that company. §29 asks that provenance be explicit; dropping the one row that
records it, silently, is the opposite.

The removal is refused at the controller with a 409 and a reason, before the model's `deleting`
guard would raise it as a 500. Purging the connection's data is the other way out, and the message
says so.

Scope needed one correction to make this work cleanly. `LegalEntityContext` was moved from
`Domain\Legal` to `Domain\Access`, where `CompanyContext` already lives. It is an access context —
it answers "which of these may this reader cite", exactly as `CompanyContext` does — and leaving it
in `Legal` would have made the shared approvals module depend on one of its own callers. `Access`
gained a class and no dependency; `Approvals` depends on `Access` alone.

### The source registry — M1b, §8

One promise, and everything below is a way of keeping it: **a rule can always name the version of
the text it came from, and that version cannot have changed since.** §1 forbids fabricating a legal
obligation and §30 forbids "silent retroactive rewriting of prior filings or decisions"; both reduce
to that sentence.

**Registering is not accepting, and neither is permission to read.** Three authorities, three
permissions, because §8 asks for the fetch to be "separately authorized":

| Act | Costs | Re-authentication |
|---|---|---|
| Register a source, edit it, record a version of its text | `legal.manage_jurisdictions` | no |
| Decide the source is trustworthy; ask for, or refuse, an acceptance | `legal.approve_rules` | no |
| **Put a text in force, or take it out of force** | `legal.approve_rules` | **yes** |
| **Permit this platform to read the source over the network** | `legal.manage_settings` | **yes** |

`fetch_allowed` is never writable through the registration or update payload — `SourceRegistry`
hardcodes `false` on create — because a caller that could set it while registering would have given
itself the fetch permission in the same breath as the claim that a law exists. Moving a source's URL
to a different host withdraws the permission, since §8's allowlist is a permission for a *host*.

**Immutability is in the database, not in a service.** Two plpgsql triggers on
`legal_source_versions`:

- `..._accepted_is_frozen`, `BEFORE UPDATE ... WHEN (OLD.status = 'accepted')`, raises if any of
  twenty-six content columns changes. `status`, `superseded_by_id` and `updated_at` stay writable,
  because a frozen text may still be superseded and the chain recording which version replaced it
  has to move.
- `..._accepted_is_undeletable`, `BEFORE DELETE ... WHEN (OLD.status = 'accepted' AND
  pg_trigger_depth() = 0)`. The depth test is what separates *editing history in place* from
  *retiring a source registered by mistake*: a direct `DELETE` is refused, while the cascade from
  `legal_sources` passes through. Withdrawal is a status change and keeps the words readable, since
  a rule that cited a version still cites it.

A partial unique index, `..._one_accepted_per_date ON (legal_source_id, effective_from) WHERE status
= 'accepted'`, refuses two texts claiming to be the law on the same day from the same source — which
is not a version history but a question nobody downstream could answer, and §9 would have to pick
one at random to date an obligation from.

**Two digests, because the two questions are different.** `SourceDigest::content()` hashes the bytes;
`SourceDigest::normalised()` hashes the text after NFKC, the removal of invisible marks, Arabic
diacritics and tatweel, the folding of Arabic-Indic and Persian digits and Arabic punctuation to
ASCII, the unification of alef and alef-maksura forms, lowercasing and whitespace collapse. §8 asks
that meaningful change be detected "by normalized hashes": a reflowed government page must not raise
a review task, and a rate changing from 5% to 9% must. **Teh marbuta is deliberately not folded to
heh** — ة and ه distinguish words, and folding them would call two different sentences the same one.

Both digests are computed inside `recordVersion()` and never taken from the caller. §8 asks for a
checksum, and a checksum somebody else calculated is a claim about a checksum. The caller may still
*see* what will be compared: `POST /api/v1/legal/sources/normalise` returns both digests and the
normalised text for any string, at the cost of `legal.view` alone, because a reviewer told "this is
an amendment" who cannot see what was compared is being handed an oracle.

**Acceptance goes through the shared gate.** `ApprovalOperation::SOURCE_ACCEPT` — `legal.approve_rules`,
a stated qualification, fourteen days — and the approval's payload names both digests. If the draft
is edited between the request and the acceptance, the digest moves with it and the approval stops
matching: that is §4's "changes invalidate approval", working rather than declared. The acceptance
and the consumption are one transaction, and the predecessor is closed inside it.

`normalise`, the registry and `show` cost `legal.view` and nothing more, which is correct for a
published law and would not be correct for anything else — so nothing private may enter these two
tables, and `LegalBoundaryTest::the_public_knowledge_tables_hold_nothing_private` holds them to it.

### One shared helper had to change: `Redactor`

`Redactor::string()` masks any run of 32 or more hex characters, because an opaque blob in an error
body is usually a key somebody pasted. Every audit row V4 writes carries a digest, so every one of
them read `[redacted]` — and an audit trail that answers "which text was put in force?" with
`[redacted]` cannot answer the only question §30's trail exists for.

`Redactor::array()`, which only the audit logger and one sync context use, now passes a short list
of named digest keys through — `content_digest`, `normalised_digest`, `payload_digest`,
`subject_version` and four others — **but only when the value is a bare lowercase hex digest and
nothing else**. The shape test is the control: naming a field `payload_digest` is not enough to
carry a bearer token, an `sk-` key or a password past the mask, because none of those is a bare run
of hex. The sensitive-key list is still checked first. `Redactor::string()` is untouched, so every
free-text error message is masked exactly as before.

Thirteen tests in `tests/Feature/Support/RedactorTest.php` hold both halves of the claim: a secret
never survives (including one hiding under a digest's name, and a digest under an unlisted key), and
a named checksum always does.

### The Country Builder's administration — M1c, §6

`jurisdictions` and `legal_authorities` had existed since M1a with nothing able to curate them, so
every source registered in M1b had to leave `jurisdiction_id` and `authority_id` null. Eight routes
close that: five on the registry, three on the authorities beneath one.

`JurisdictionRegistry` holds what a row has to satisfy before M3 can compute a deadline from it:

- **A tree that is a tree.** A child's country must match its parent's, a jurisdiction may not be its
  own ancestor at *any* depth, and `economic_bloc` is the one level exempt from the country check,
  because a bloc's children are sovereign states with codes of their own. The one-step cycle is also
  refused by `jurisdictions_not_own_parent` in the database; the multi-step one cannot be, because a
  CHECK constraint compares columns of one row and that cycle lives across three.
- **A fiscal calendar a date can be derived from.** Month and day are both null or both set — half of
  one would make M3 guess the other half, and a guessed due date is §1's fabricated deadline. The
  29th of February is refused along with the 31st of April: a fiscal year start has to arrive every
  year, and the 29th arrives in one year of four.
- **A timezone that exists.** A deadline is computed in it. An invented zone moves every due date in
  the jurisdiction by hours, silently.
- **Both names.** A jurisdiction with no Arabic name renders as English inside an Arabic sentence,
  which is the one place a reader cannot tell a missing translation from a deliberate one.

**`coverage_status` cannot be written through this API at all**, and a payload naming it is refused
with a message of its own rather than dropped by the validator. §4's "No coverage means unknown, not
100% compliance" is only true while the field that says what is known is moved by the thing that
knows — a sourced, approved pack in M2 — and not by whoever typed the country's name in. The list
endpoint carries the sentence as `meta.coverage_note`, and every row carries `has_coverage`
alongside `coverage_status`, because three of the nine states mean a figure can be trusted and
"not unknown" is not the question a reader is asking.

**Nothing is deleted out from under a dependent.** `JurisdictionRetention` counts what points at a
row and refuses while anything does, as a model `deleting` event registered in the new
`LegalServiceProvider` — the same shape `OdooServiceProvider` uses for `ConnectionRetention`, so a
console script or a queued job meets the same guard an endpoint does. The 409 carries the counts,
because "this is in use" is not an answer an owner can act on and "one child jurisdiction, one
authority and two registrations" is. The dependent that matters most is the quietest:
`approvals.jurisdiction_id` is ON DELETE SET NULL, so an unguarded delete would leave a record of an
authorisation that can no longer say which jurisdiction it was granted for — §4 requires exactly
that specificity and §30 forbids rewriting the record of a decision, and nothing would have errored.

Two smaller pieces came with it. `PublicUrl` carries the "is this a URL this platform would follow"
rule that `SourceRegistry` had kept private — no credentials in the authority, no bare IP, no host
without a dot, http(s) only — so an authority's website is held to the same standard as a source's,
from one place. And `LegalEntityDirectory::problemsWith()` now reports a registration number already
claimed in that country, closing the 500 behind `legal_entities_registration_unique`. That query is
**unscoped on purpose**, because the index is: the conflicting entity is often one the reader cannot
see, which is precisely the case the 500 was hiding. The problem key names no entity and the message
says nothing about which one — that a number is claimed is what an owner needs; who holds it is a
company fact §29 does not let a validation message leak.

### Closing M1 — M1d, §§5 and 29

Two items this file had carried since M1a. Checking them is what the milestone was, and both turned
out to be mis-recorded.

**`LegalEntityScopeOptOutTest`**, not `LegalHttpScopeTest`. Every `withoutLegalEntityScope()` call in
`app/` is in the domain layer — the directory that writes legal records, the context that derives the
scope — and there is none in `app/Http` at all. A test walking `app/Http`, as the company twin does,
would have found nothing and passed for as long as that stayed true, which is the worst kind of
guard: one reporting a clean tree because it is looking at the wrong half of it. So it walks `app/`,
and the HTTP layer's emptiness became an assertion instead of an assumption.

An allowlist whose only requirement is "be on the list" excuses the tree rather than describing it,
so each of the five entries declares a kind the test verifies mechanically: `rechecks` (the method
asks `allows()` or `isGranted()` about the record in the same method), `creates` (the opt-out is on an
insert, so no scope could have contained the row), `probes` (an existence check, held to calling
`exists()` and never `first()`, `get()`, `pluck()` or `value()` — there is no row to leak a field
from), and `derives` (pinned to `LegalEntityContext`, the one file where checking against the scope
would be the cycle it exists to break). It fails in both directions, and it was verified to bite: an
opt-out injected into `JurisdictionController` failed both the allowlist case and the HTTP-layer case,
and the tree was restored.

`LegalEntityScoped`'s own docblock said the opt-out list "starts at zero". Five of the six call sites
shipped in the same commit as the trait. That sentence is the reason the test's last case asserts the
docblock no longer contains it — a reader who believed it would have stopped looking for the grant
check in exactly the five methods that have one.

**The sensitive-fact gate was already built and already tested.** `presentFact()` has required
`legal.view_sensitive_parties` since M1a, and `LegalEntityApiTest` proved it through the endpoint:
masked value, bulleted shape, the protected name absent from the whole payload, and a second reader
holding the key who reads it. This file said otherwise from M1a to M1c. Verifying the claim rather
than building to it is what found the defect in §6 — one field on the wrong side of the mask.

### The rule engine and the country packs — M2a, §§6 and 7

`docs/v4/RULE_ENGINE_AND_SOURCE_VERSIONING.md` is the full account; this is what was added and why.

**Five tables**, in `2026_12_30_100000_country_packs_and_the_rules_they_carry.php` — applied, rolled
back and re-applied cleanly.

```
country_packs                 (jurisdiction, topic, test_only) — 13 topics, closed
  country_pack_versions       one active per pack, active requires an approval
legal_rules                   the question; 8 kinds; key unique within its pack
  legal_rule_versions         the answer in a period; expression + inputs + outcome as jsonb
    legal_rule_version_sources  the citation → legal_source_versions
```

**A pack is per topic, not per country.** §6 demands per-topic independence: corporate tax moves on
its own evidence, and a pack keyed only by country would make every VAT correction a new version of
everything anybody had reviewed.

**`test_only` is part of the identity.** §33's M2 acceptance distinguishes "synthetic rules tested"
from "real rules have official evidence"; those stay distinguishable because a synthetic pack cannot
become a real one — there is no flag to flip, only a different row. The citation trigger exempts
synthetic packs, which is what keeps the engine testable without teaching anybody to attach a fake
citation.

**Four classes**, all under `app/Domain/Legal/Rules/`:

- `RuleExpression` — the closed grammar. Seven operators, six comparisons, no arithmetic, no pattern
  match, `MAX_DEPTH = 12`, `MAX_NODES = 200`. A tree that validates is safe to run. `digest()`
  canonicalises by sorting keys recursively, so §4's "changes invalidate approval" is mechanical and a
  reviewer is never asked to re-approve a reordering.
- `RuleInputs` — the typed evidence. Six types; **a PHP float is refused for every one of them**;
  ordered comparisons refused on the unordered types; a decimal must declare a unit; a `fact` input
  must name a declared `LegalFactKey`.
- `RuleEvaluator` + `RuleVerdict` — Kleene's three-valued logic, not boolean. `all` can answer **no**
  with evidence missing and `any` can answer **yes**, but neither can answer the determinate way round
  while anything it reads is unknown. `not unknown` is unknown. No short-circuit, because the trace is
  the deliverable. Units are checked and **never converted**: a figure in the wrong currency is
  refused, because converting it would need a rate and a threshold decided by an unstated rate is a
  figure the engine invented.
- `RuleOutcome` — what follows when a rule holds, as a closed field table per kind. Every figure is an
  exact decimal with a unit and a named period. `applicability` carries nothing, because a rate riding
  along on a yes/no is a rate nobody approved as a rate.

**`known` is the only operator that escapes `unknown`, and it is explicit.** §9 forbids the *implicit*
conversion; "a company with no recorded residency is treated as non-resident" is a statement the law
does make, and `known` is how a rule says it in the open.

**Two plpgsql triggers**, because a service is bypassed by a console command, a seeder or a future
endpoint nobody routed through it:

- `legal_rule_versions_cites_its_source` — refuses to activate a rule version with no citation, or
  whose cited texts are none of them `accepted` or `superseded`. Two distinct messages, because "you
  cited nothing" and "everything you cited is still a draft" are different mistakes.
- `legal_rule_versions_active_is_frozen` — raises on any change to the content of an active version.
  Status and `superseded_by_id` stay writable: a version is superseded after the fact by definition.

**Two refusals a model meets.** `legal_rule_versions_ai_cannot_activate` refuses `active` with
`provenance = 'ai_proposed'`: §7 lets a model propose, §29 requires a human to enact, and the
provenance has to be rewritten by whoever takes responsibility.
`legal_rule_versions_confidence_is_a_proposal` refuses a confidence score on anything else — a number
beside a reviewed rule reads as a measurement of how true the law is.

**Two foreign keys restrict** where the rest of the legal graph nulls: `country_packs.jurisdiction_id`
(a pack belonging to no country would still be readable and would answer for nowhere) and
`legal_rule_version_sources.legal_source_version_id` (a citation whose text was deleted reads as
evidence and resolves to nothing).

**`JurisdictionRetention::KNOWLEDGE_TABLES` gained `country_packs`,** and
`JurisdictionRetentionTest`'s pinned foreign-key table gained the `RESTRICT` row. Both guards were
re-run and pass, so the live schema and the refusal message still agree.

**`LegalBoundaryTest::the_public_knowledge_tables_hold_nothing_private` was extended from two tables
to nine** — the §29 scoping exemption now covers the source registry (M1b) and the pack tables (M2a)
rather than only the jurisdiction ones. A new unscoped legal table that is not named there is covered
by nothing.

Nothing in M2a is reachable over HTTP. The tables exist, the engine runs and the guards hold; no
reader can see any of it until M2b.

### The registries, the HTTP surface and coverage — M2b, §§6 and 7

M2a built the tables and the engine and left them unreachable. M2b is the two registry services that
write them, the HTTP surface that exposes them, and the derivation that makes a country's stated
coverage a reading of its packs rather than an assertion beside them.

**`CountryPackRegistry`** is the only writer of the four pack tables and the only thing that may move
`jurisdictions.coverage_status`. `coverageFor()` takes the highest coverage rank across a
jurisdiction's **real** pack versions — `researched` < `draft` < `verified` < `reviewed` < `active` —
falling back to `unsupported`, then `unavailable`, then `unknown`. `superseded`, `unavailable` and
`unsupported` are deliberately absent from the rank table: a superseded pack is history, and the other
two are findings about a country rather than coverage of it. `refreshCoverage()` writes only when the
derived value differs, so republishing the same pack does not touch the row or its `updated_at` — the
audit trail never shows coverage moving on a day it did not.

**`LegalRuleRegistry`** is the only writer of the rules. Every write runs all three validators —
`RuleInputs::problemsWith()`, then `RuleExpression::problemsWith()` plus a `declared_but_never_read:`
check, then `RuleOutcome::problemsWith()` — and returns every problem at once. An invalid rule never
becomes a row: a stored rule the engine throws on is a 500 waiting for whichever unlucky moment
somebody asks it a question. `write()` computes `expression_digest` itself and refuses one from any
payload, because §4's "changes invalidate approval" is true only while the digest is of what is
actually stored.

**Publication and activation are each two requests.** `POST .../publication` and `POST .../activation`
return an approval to be decided; `POST .../publish` and `POST .../activate` consume it. The approval
is bound to a digest — of the pack's rules and their expressions for a publication, of the expression
tree for a rule — so editing either between the two requests makes the approval stop matching and the
second request fails with `digest_mismatch`. A single endpoint could not do this: there would be
nothing for the approval to have been granted *before*. `CountryPackApiTest` and `LegalRuleApiTest`
both drive the invalidation, not only the happy path.

**A model may propose and a person enacts.** `propose()` writes `provenance = ai_proposed` with a
confidence score; `takeResponsibilityFor()` is the only path to `human`, and it clears the confidence
with the provenance — a number beside a rule somebody has signed for reads as a measurement of how
true the law is. Until somebody takes responsibility, three separate routes refuse activation before
the database would, and `legal_rule_versions_ai_cannot_activate` refuses it after.

**Simulation is available for drafts, on purpose.** `POST .../simulate` runs a version against
supplied evidence, writes nothing, and returns the verdict beside the version's own status and
`is_active`. An `unknown` comes back as `unknown` with the evidence it lacked named in `missing` —
never as a `no`. A threshold nobody supplied a turnover for is not a turnover under the threshold, and
a client shown `no` would tell somebody they need not register.

**24 routes, under the one `legal/` prefix §35 requires.** Reads cost `legal.view`; drafting costs
`legal.manage_jurisdictions`; publishing, activating and withdrawing cost `legal.approve_rules`.
`reauth` sits on exactly three: `packs.versions.publish`, `packs.versions.withdraw` and
`packs.rules.versions.activate`. The test of which acts carry it is not how destructive they are but
whether their consequence leaves the building — these are the moments a figure starts, and stops,
being shown to somebody as the law. Recording a draft is not one of them: a draft is a note.

**The coverage view lists every known topic, including the ones with no pack.** §4 again: a topic
nobody has researched appears saying so, rather than being absent from a list a reader could mistake
for complete. A synthetic (`test_only`) pack is returned with `test_only: true`, is never counted
toward coverage, and reports `has_content: false` even while active.

**`CoverageIsDerivedTest`** (new, `tests/Architecture`) holds the tree to exactly two statements that
assign `coverage_status`: the `unknown` a new jurisdiction is born with, and the derivation. It walks
every `.php` under `app/` with comments stripped by `token_get_all()`, collects every line matching
the assignment shape, and requires each to be declared with a kind the test can verify — `derives`
(must use `forceFill` in `CountryPackRegistry`), `defaults` (must assign `COVERAGE_UNKNOWN`),
`validates` (must be presence-only and under `Http/`) or `echoes` (must assign a read of the same
column). This matters more than usual because `Jurisdiction` is `$guarded = ['id']`: mass assignment
*can* reach the field, and nothing in the model or the schema stops a third writer. A separate
assertion pins the difference check that guards the write.

**Two prose claims in `CountryPackRegistry` were wrong and were corrected.** Its class docblock said
`CoverageIsDerivedTest` "fails the build if a second writer appears" and `refreshCoverage()` called
itself "the only writer in the codebase" — but the creation default *is* a second writer. Both now say
two, and name the other.

**21 new language keys in each of `lang/en/legal.php` and `lang/ar/legal.php`,** verified at equal
count and identical key sets, covering the pack and rule messages and the twelve trace reasons the
evaluator emits. The two that matter most are `rule_trace_no_evidence` and `rule_trace_incomparable`:
both are reasons an answer is unknown, and a client rendering either as "does not apply" would make
exactly the mistake the three-valued logic exists to prevent.

**The OpenAPI generator's status map gained nine entries** — eight 201s and the one 204 from removing
a citation. `OpenApiResponseContractTest` caught seven of them by reading the controllers, which is
what that test is for. It also forced a real change: `storeVersion()` and `propose()` originally
delegated their response to a shared private method, so the 201 was invisible to a scan that reads
the method a route points at. Both now build their own response, and the shared method hands back the
row. The status a route answers belongs in the method that route names.

### The read-only fetcher and change monitoring — M2c, §8

§8 asks for "a separately authorized, allowlisted read-only fetch mechanism" and for source
"outages/staleness" and change to be monitored. Before this, `fetch_allowed` was a column nothing
read, `SourceRegistry::recordCheck()` was a method with no caller, and every source in the registry
read `not_monitored` — which was at least honest. M2c is the half that makes the column mean
something.

**Four pieces, and the split between them is the design.**

`App\Domain\Legal\Fetch\SourceFetcher` is the only thing in the codebase that may reach a source
URL. It issues GET and has no method parameter, so "read-only" is a property of the class rather than
a convention. `HostResolver` is DNS behind an injectable class. `FetchOutcome` is the result: a named
reason or a body, never an exception for an expected refusal, because the caller is a scheduled job
whose purpose is to write down what happened. `App\Jobs\CheckLegalSource` is fetch-hash-compare-record
for one source, and `premier:check-legal-sources` selects which sources are due.

**Two authorisations, held by different people, and both required.**

`legal_sources.fetch_allowed` is a reviewer's decision that the publication is worth reading, and it
already cost `legal.manage_settings` plus the password again. `premier.legal.fetch.allowed_hosts` is
the operator's decision that this installation may reach that host at all, and **it is empty by
default** — a fresh installation can reach nothing until somebody says otherwise. A source's own URL
is never an authorisation: it is somebody's claim about where a law lives.

The allowlist is matched against the stored `fetch_host`, not against the URL as given. A URL can be
edited after permission was granted; the host that was authorised is the one recorded at the time, and
a URL moved to a different host — even one the operator allows — is refused `host_moved`.

**The redirect is where an allowlist is normally lost, so it is followed by hand.**
`allow_redirects => false`, and each hop is a new request that re-runs every check: scheme, host,
allowlist, resolution and address range. A chain that leaves the allowlist is refused at the hop that
leaves it. A relative `Location` is resolved against the current URL and then re-checked like any
other, so a relative hop cannot smuggle in a different host.

**Every resolved address is checked, not the first.** `FILTER_FLAG_NO_PRIV_RANGE |
FILTER_FLAG_NO_RES_RANGE` over both IPv4 and IPv6, so loopback, the private ranges, link-local —
`169.254.169.254`, the cloud metadata endpoint — and the documentation ranges are all refused. A host
answering with one public and one loopback address is refused outright: which one a client would pick
is not a decision to leave to chance.

**The DNS-rebind gap, and the one thing here that is reasoned about rather than proven.** Judging a
host's addresses and then handing the *name* to an HTTP client judges one answer and fetches another.
The request is therefore pinned with `CURLOPT_RESOLVE` to the address that was judged. That pin is
**not exercised by the tests**: `Http::fake()` replaces the transport, so no curl option reaches curl.
It is stated in the class docblock, in the test file's docblock and here, so that nobody reading any
of the three comes away thinking it was covered.

**`legal_source_checks` — the history the five health columns summarise.**

A table rather than two more columns on the source, for three reasons. A change is detected by
comparing two digests and the comparison has to be reviewable, so the row names the version it was
compared against and carries both digests. The next check would otherwise erase the evidence that
anything ever differed. And "never checked", "unchanged" and "changed" are three answers, which one
mutable column cannot hold.

`changed` is a **nullable** boolean and that is the whole point. NULL means this check could not
answer the question — nothing was fetched, or the source has no accepted version to compare against
yet. §1 forbids converting an unknown into a "no", and a NOT NULL boolean would force exactly that: a
source that has never been reachable would read `changed = false`, which is a claim that the law is as
it was, made by a check that never saw the law. `legal_source_checks_change_is_answerable` holds the
same rule in the database, so a later caller cannot write `false` onto a refused check even by
mistake — and the negative check below shows the constraint firing when the code was broken on
purpose.

`FetchOutcome::REASONS` is a closed list of fourteen, because the reason is read by grouping: eleven
refusals only read as eleven of the same thing if the eleven rows say the same word.
`legal_source_checks_outcome_known` holds the same fourteen plus `fetched`, and
`FetchOutcome::refused()` throws on anything else. The detail that varies per occurrence — a timeout's
message — goes in a separate `detail` column with credentials stripped by `Redactor::string()`.

**What this must never learn to do, and what the tests assert instead.**

Nothing on this path accepts anything. There is no `User` anywhere in it. A detected difference is a
*candidate* amendment that lands in `legal_source_checks` with `changed = true` and
`reviewed_at = null`; deciding it is an amendment means recording a version and taking it through the
approval gate, which costs `legal.approve_rules` plus an approval plus re-authentication, and already
worked. `a_text_that_differs_in_what_it_says_raises_a_review_task_and_no_more` asserts the whole of
that: no version row appears, the source's review state is untouched, and the only thing that moves is
a row in a queue.

**"Nobody authorised this" is not an outage.** Where `fetch_allowed` was revoked between the scan and
the worker, the job records **nothing at all** — no check row and no incremented failure counter.
Recording a refusal there would move the source toward `unreachable` after three ticks, which is a
claim about an authority's site caused by a decision taken in this building. It is logged on the
`security` channel instead.

**Two defects in existing code that writing this found.**

`SourceRegistry::recordCheck()` re-evaluated staleness only after a *successful* check — where
`last_succeeded_at` has just been set to now, so `isStale()` cannot be true. The branch was dead code
wearing the clothes of a safety net, and the live case was the other one: a source that fails once
keeps its old `last_succeeded_at`, which recedes until the window it was given has passed, and such a
source read `healthy` right up to its third consecutive failure. The state is now computed from the
row as it stands after the counters moved, with `unreachable` winning over `stale`, and the docblock
says plainly which branch is reachable and which is not.

`recordCheck()` also overwrote `withdrawn` with `healthy` on any successful fetch. `withdrawn` is a
statement about the publication — the authority pulled it — and a 200 from a URL does not undo that.
A check on a withdrawn source now records the check and leaves the state alone.

**The cadence is its own setting, not `staleness_days`.** `premier.legal.monitoring.recheck_hours`
(24) is how often the platform looks; `staleness_days` is the window a reviewer gave the source.
Driving the cadence from the window would mean a source given a generous thirty-day window was only
ever looked at on day thirty — so the first day it could possibly be reported stale is the first day
anybody looked. `batch_size` (25) caps one tick, and the scan orders by `last_checked_at` ascending
with never-checked first, so a registry larger than one batch rotates through itself instead of half
of it never being looked at.

**Three routes make it visible, because monitoring nobody can read is not monitoring.**
`GET sources/{source}/checks` is one source's history, `GET sources/pending-changes` is the review
queue the partial index was built for, and `POST sources/{source}/checks/{check}/reviewed` records that
a person read a difference. The acknowledgement costs the curator's permission rather than
`legal.approve_rules`, because it puts no text in force — and the response says so. `changed` crosses
the wire as the three-valued thing it is, with `change_was_answered` beside it so the third state
cannot be missed by a client.

### What an entity owes, and the engine that works it out — M3a, §9

Three tables' worth of thinking in two tables, one bridge, one calculator, one writer and one engine.

**`legal_obligations`.** What one legal entity owes, in one jurisdiction, for one period. Its identity
is §9's deduplication key written as a unique index — `(legal_entity_id, jurisdiction_id,
obligation_key, period_key, trigger_key)` — and that order matters: beginning with the entity is why
two entities under the same rule for the same quarter are two obligations rather than one overwriting
the other. `trigger_key` is NOT NULL with a default of `''`, because a nullable column in a unique
index makes every row distinct in Postgres, which would have turned the whole index into decoration.

Two vocabularies, deliberately separate, with a CHECK each:

- `applicability` — `yes`, `no`, `unknown`, built from `RuleEvaluator::ANSWERS` so the two cannot
  drift. What the **law** says about this entity.
- `compliance_status` — compliant, pending, at risk, non-compliant, unknown, not applicable, under
  review. What is **true of the work**.
- `lifecycle_state` — draft, assigned, in progress, submitted, accepted, rejected, remedied, closed.
  Where the work **has got to**.

Nothing derives one from another. Three CHECKs hold the line between them: `not_applicable` is
refused unless applicability is literally `no`; an applicability of `unknown` may only sit beside a
status of unknown, under review or pending, so an undecidable obligation can never read as a clean
bill; and `compliant` must name the rule version it rests on.

**The evidence rule is half in the database.** §9 says compliance "requires evidence", and a CHECK
cannot count rows in another table — so a trigger does. `premier_obligation_compliant_has_evidence()`
fires before insert or update when the new status is `compliant` and raises if no evidence row
exists. Anything that writes the row meets it: a controller, a fixture, a migration, a hand-typed
`UPDATE` in psql. The test that proves it does exactly that last thing.

**`legal_obligation_evidence`** carries both `legal_obligation_id` and `legal_entity_id`, joined to
the parent by a hand-written two-column foreign key onto `legal_obligations (id, legal_entity_id)`.
That is why there is also a second unique index on `(id, legal_entity_id)`, which looks redundant
beside the primary key and is not: it is what the composite key references. The effect is that one
entity's filing receipt cannot be attached to another entity's obligation even by a caller who tries.

**`FactEvidence`** is the bridge from `legal_entity_facts` to the shape `RuleEvaluator` reads, and
almost all of it is about refusing to answer:

- An unanswered input is **absent**, never a zero, an empty string or a `false`. Each of those is a
  claim, and "this entity has no employees" is a different statement from "nobody recorded how many".
  Every gap comes back with a named reason — `nobody_recorded_it`, `nothing_computed_it_yet`,
  `the_entity_has_several_and_the_rule_reads_one` — so a screen can say which fact it wants.
- `authoritative()` excludes `ai_proposed`, so no AI reading can put an entity under a duty or take
  it out of one. A proposal a person verifies is read like any other fact; the gate is review.
- Facts are read **as of a date**, which is what lets a past period be re-evaluated to the answer it
  gave then.
- A rule input names a `fact_key` but not a field, and `RuleInputs`' key list is closed, so the
  field mapping is a written table in `FactEvidence::ANSWERS` — one field per kind and type, chosen
  as the field that identifies the thing rather than describes it. `licensed_activity` answers from
  `code`, never from `label`, because comparing free text is the assumed classification §7 forbids.
- Three fact kinds record one state over time and answer from the newest row in force. The other
  fourteen record one row per thing, so a **scalar** read of one is answered only when exactly one
  row is in force. Answering from the newest otherwise would let "do you sell to Germany?" come back
  `no` because Germany happened to be recorded second.
- A `decimal` input must declare a unit — `RuleInputs` enforces that — and the only unit any fact
  field is denominated in is `percent`, on a shareholding. A `currency:AED` input is therefore never
  answered from a fact; M4's derived figures arrive through the `derived` branch with units of their
  own. Nothing is converted here, and a figure stored as a float is refused as inexact rather than
  rounded.

**`ObligationPeriod`** turns a rule's stated frequency into a period key a person recognises —
`2026-Q4`, `2026-12`, `FY2026` — and refuses where it cannot. A `fiscal_year` is read off the
entity's own `fiscal_period` fact; with no such fact there is no fiscal year to compute and the
obligation is **declined, not dated from January**. `rolling_12_months`, `since_inception` and
`per_transaction` describe measurement rather than a filing window, so they answer `once`: you
register once, not once per window.

**`ObligationRegistry`** is the only writer, and the three rules that make a nightly run safe live in
it. A filed obligation — submitted, accepted, rejected, remedied or closed — is **frozen**, so a
later run cannot rewrite history to say a filed return never applied. The engine owns
`compliance_status` only while the lifecycle is still `draft`; once somebody picks the work up the
status is theirs, because a job that reset a reviewer's `under_review` every night would make the
status worthless. And an obligation whose derivation has not changed is **not written at all**, so
`updated_at` keeps meaning something. `close()` is the only way to close one, and the database
refuses a closed obligation with a blank reason.

**`ObligationEngine`** walks the entity's jurisdictions and their ancestors — so a branch in an
emirate picks up the country's packs — then the real packs whose version is both active and in force,
then the rule versions that are active and in force, and evaluates each. Only three of the eight rule
kinds can put anybody under a duty: a filing requirement, a record-keeping duty, a registration
threshold. A rate, a penalty or an exemption describes the law's shape, and an entity cannot be
compliant with a rate. Synthetic packs are excluded by `real()`.

**No deadline is invented.** A filing requirement states a form and a frequency, not a date; a
separate `due_date` rule states that, and matching the two is M3b's work with its own evidence and
review. So an obligation carries its period and no `due_on`, and
`legal_obligations_due_date_carries_its_zone` means nothing can slip a bare date in meanwhile.

**The scheduled run.** `premier:evaluate-obligations` chooses the entities — `registered()` **and**
`live()`, because `live()` filters on status and says nothing about kind, so a planned entity whose
status is `active` passes it — and queues one `EvaluateLegalObligations` job each. One entity per
job, so a timeout leaves one entity unevaluated rather than half the estate judged against last
week's law. Daily at 03:20, `onOneServer`, `withoutOverlapping`.

**The scope lift, and the guard that was missing.** A nightly scan runs as nobody, so
`LegalEntityScope` would fail closed and the engine would find that every entity owes nothing — a
false clean bill, which §4 forbids more strongly than it forbids a gap. `LegalEntityContext::
runUnscoped()` exists for exactly this and its docblock promised that "every caller is listed in
`LegalHttpScopeTest`" — **a test that was never written**. It is now listed in
`LegalEntityScopeOptOutTest`, which gained a second allowlist and three tests: every `runUnscoped`
caller under `app/` is named with its kind and reason, a caller claiming `given_its_subject` really
is handed one entity (a `LegalEntity` parameter or the id of one), and a caller claiming `enumerates`
writes nothing at all — no `create`, `update`, `save`, `delete` or `forceFill` — so a scheduled
enumerator may choose what to look at but never what to change.

### When a filing is due — M3b step 1, §9

M3a wrote obligations with no deadline on purpose. §9 allows a date from one place only — an approved
`due_date` rule citing a source — so the question M3b had to answer first was not how to do the
arithmetic but **which `due_date` rule dates which filing**.

**The link is declared, not inferred.** A filing requirement's reviewed outcome gained one optional
field, `dated_by`, holding the key of a `due_date` rule in the same pack. The alternative considered
and rejected was a naming convention matched at runtime (`<key>_due`): the first pack whose author
names a rule `vat.return.due` meaning something else would date every VAT return in the system
wrongly, and nothing on screen would look wrong. A reviewer approving the filing requirement now
approves the link along with it.

The *rule* is named, not a version of it. A deadline moves without the filing requirement changing,
so pinning the version would force a new filing-requirement version — with its own approval — every
time an authority shifted a date by a week. The engine resolves whichever version of the named rule
is active and in force on the day it runs.

**Validated in two places, because one is not enough.** `RuleOutcome` checks the shape — a dotted
identifier of at most 96 characters, governed by `RuleOutcome::KEY_SHAPE`, which `LegalRuleRegistry`
now also uses so there is one regex for a rule key rather than two that can disagree.
`LegalRuleRegistry` checks the substance: the key names a rule that exists, in this pack, of kind
`due_date`. A pure value class cannot ask the second question and a registry should not own the
first.

**`DeadlineResolver` and `Deadline`.** The resolver reads the named rule, evaluates it against the
entity's facts, and only a `yes` yields a date — a `no` means the dating rule does not cover this
entity and an `unknown` means nobody has the facts to settle its condition, and in both cases taking
the outcome anyway would publish the conclusion of a rule whose condition was never established.
`Deadline` carries either a date with its zone, its basis and its rule version, or a named reason
there is none; `columns()` returns all four together, so a partial write is not expressible.

**Six anchors resolve, three are refused by name.** `period_end`, `period_start`,
`financial_year_end` (from the entity's own `fiscal_period` fact, via
`ObligationPeriod::financialYearOf()`, which M3a's fiscal-year code became so there is one answer to
"when does this company's year end"), `registration_date`, `incorporation_date` and `fixed_date`.
`event_date`, `notice_date` and `invoice_date` are anchored to something no entity-level record
holds, and a test pins that division so an anchor added later cannot quietly join the unresolvable
set.

**The arithmetic is stated rather than left to the library.** Month, then day, then months, then days
— fixed in that order and tested, because "the 28th of the month three months after the period ends"
and "three months after the 28th" are different dates and a reviewer needs to know which they
approved. Adding months clamps rather than rolls over: one month after 31 January is 28 February.

**No weekend or holiday shift, and the basis says so.** §9 forbids adjusting a deadline by a generic
holiday assumption, so a date landing on a Gulf Friday stays on that Friday. A jurisdiction whose law
moves a deadline off a non-working day states that in a rule with a source. The sentence stored in
`due_basis` ends with "No weekend or holiday shift applied." so a reader is not left wondering whether
one was.

**The zone travels with the date,** taken from the nearest jurisdiction up the lineage that states
one — a free zone sits physically inside its emirate, so that inheritance is geography rather than
law. Where nothing in the chain states a zone there is no date at all, because defaulting to UTC
would move every deadline in the Gulf by four hours.

**One new column and one new CHECK.** `legal_obligations.due_rule_version_id`, nullable, restrict on
delete, with `legal_obligations_due_date_names_its_rule` refusing a `due_on` that names no version.
`due_basis` already carried the human sentence, but text can say anything, including something that
was true when it was written. This is the machine-checkable half, and it answers the question a
reviewer asks after a correction: which deadlines did this rule date?

Only a filing requirement gets a deadline. A record-keeping duty runs for a span and a registration
threshold is crossed rather than met by a date; giving either a `due_on` would put a date on screen
that no rule stated.

### The obligation surface — M3b step 2, §9

M3a wrote obligations nobody could see; fifty-six legal routes existed and not one read one. Four
routes now do, and the work was less about the queries than about what a presenter can quietly
destroy on the way to a screen.

**Four routes, two permission tiers.** `GET legal/obligations` and `GET legal/obligations/{id}` cost
`legal.view`; `POST .../evidence` and `POST .../close` cost `legal.manage_obligations`. No route sets
a status on its own — §9's "compliant requires evidence" holds only if the two move in one request,
and a status endpoint beside an evidence endpoint is two writes that can disagree.

**Scoped by the model, not by a clause.** `LegalEntityScope` is on `LegalObligation`, so another
reader's obligation was never in the query. `show`, `recordEvidence` and `close` therefore answer 404
rather than 403 for one outside the scope, which is what §29 asks for: a refusal that distinguishes
"exists but not yours" is itself a disclosure.

**Three axes presented as three.** `applicability`, `compliance_status` and `lifecycle_state` are
always present, always a word, never null and never a dash. This is where §9's ban on "implicit
conversion of unknown to not applicable" is easiest to break and hardest to notice: `unknown`
rendered as an empty cell is indistinguishable from `not_applicable` rendered as one, and no test of
the engine would see it. A negative check renders `unknown` as `-` and the suite fails.

**The absence of a deadline is presented, not left blank.** `no_due_date_because` carries the reason
from `applicability_reason['deadline']` beside the empty date. A blank with no reason reads as
something nobody got round to rather than as a rule that states no date.

**`overdue` is computed, never stored.** An obligation becomes overdue by the calendar turning over,
not by anything happening to the row, so a stored column would be wrong every day until something
rewrote it. The filter reads `due_on` against today and excludes `FILED_STATES`; the presenter's
`is_overdue` does the same for one row.

**`ObligationRegistry::markCompliant()` is the only path to compliance,** and it states §9's three
conditions with a reason rather than leaving them to the trigger — a 500 from plpgsql tells a caller
that something is wrong and nothing about what. The duty must apply, it must rest on a rule version
*or* a manual origin whose provenance stands in its place, and evidence must exist. Where the status
move is refused the evidence is still kept: it records something that happened, and discarding it
because a status could not move would lose it.

**The list says what it is.** `coverage_note` on every response: an empty list is not a clean bill,
because a jurisdiction with no compliance pack contributes nothing to it. §4's rule, on the screen
rather than only in the tracker.

### Who is doing something about it — M3b step 3, §7

§7 asks for approvals *and* tasks. M1a built the approval half and this file has carried the other
half as an open debt in §7 ever since, deliberately: a task table built before anything opened a task
would have been a guess about what a task needs. The obligations are now real, so it arrives.

**A task has no statutory date, and that is the design.** `tasks` has `target_on` — the team's own
target — and no `due_on`, `due_at` or `deadline`. The statutory date belongs to the obligation, which
derived it from a reviewed `due_date` rule and recorded the rule version it came from (step 1).
Copying it onto the task would create two dates that can disagree, and they would: when an authority
moves a deadline the nightly run re-dates the obligation, and a copy on the task keeps the old date
until somebody notices. Then somebody files late against a screen that says they are early.
`Task::statutoryDueOn()` reads it through the subject instead, every time.

**A null date is not an answer on its own.** Reading the date through the subject has a failure mode
the stored column would not have had: `LegalEntityScope` fails closed for a caller with no resolved
reader, so a queue worker sees `subject_type` and `subject_id` on the row and no subject behind them,
and a naive `statutoryDueOn()` would answer null — indistinguishable from "no deadline". That is §4's
missing-figure rule in miniature, and reading it as "nothing to miss" is exactly the false clean bill
the specification forbids. `Task::deadlineAbsence()` names which of four things a null means, and
`the_subject_is_out_of_this_callers_reach` is one of them. `targetMissesTheDeadline()` says in its own
docblock that a `false` means "not shown to miss", never "meets the deadline".

**One live task per subject per kind, guaranteed by the database.** The caller that will open most of
these is a nightly scan, and a scan that opened a second "file the return" task every night would
bury the first under a week of duplicates. `TaskBoard::openFor()` checks before inserting, but a
check is only as good as what the checking query can see — and `TaskScope` fails closed for exactly
the caller a scheduled run is. So the guarantee is a partial unique index,
`tasks_one_live_per_subject_and_kind`, partial on the live states so that settling a task frees the
subject for next quarter's work, and partial on a stated subject so two unrelated general tasks do
not collide. Both halves of that predicate are pinned by a test that reads `pg_indexes`, because
neither is visible from the behaviour of a single insert and a later migration rebuilding the index
without them would pass every other test in the file.

**`openFor()` lifts `TaskScope` for its idempotency lookup, and the lift is provably safe.** A task's
scope is *derived* from its subject by `TaskBoard::scopeOf()` and never passed in by a caller, so
every live task on a subject carries that subject's own scope: a caller holding the subject is by
construction entitled to its tasks. There is no boundary between a subject and its own tasks to
cross. `TaskBoardTest::the_scope_is_taken_from_the_subject_and_not_from_the_caller` holds the premise
the lift rests on, and `::the_nightly_run_opens_one_task_even_though_it_can_see_none` is the case it
exists for — without the lift the second night collides with the index and the job dies on an
exception instead of finding yesterday's task.

**Attribution is never guessed.** `assign()` takes the assigner as a required argument rather than a
nullable one defaulting to the assignee. The first draft defaulted it, which would have recorded
somebody as having assigned work to themselves whenever a caller passed nobody — a scheduled run,
most likely. A false attribution is worse than a missing one, and self-assignment is real and is
written as `assign($task, $user, $user)` by a caller that means it.

**Done and cancelled are the end.** Nothing moves out of them. §9 asks that the history of what was
decided under the rules of the day survive a change in the law, and that holds only if the record of
the work survives too. New work is a new task, which is also how `Approval` treats a decided row.

**Thirteen CHECK constraints, and `TaskBoard` is the only writer.** Several of them describe states
that are only reachable together — done implies a moment and a person, blocked implies a reason, an
assignment implies an assigner and a time — so code that set one half and forgot the other would meet
PostgreSQL rather than a validation message. One writer means those pairings are written once, and
the last group of tests reaches past it with raw inserts to watch the database refuse them anyway.

**`TaskScope` mirrors `ApprovalScope` exactly**, including the three branches by `scope_kind` and the
CHECKs that make the nullable scope columns safe. One claim was not copied: `ApprovalScope`'s docblock
says an unconditional `whereIn('company_id', [])` would match *everything*, and this query builder
renders it `0 = 1`, so it matches nothing. A negative check that removed the condition left the whole
suite passing. `TaskScope`'s docblock says what actually holds the closed default — `scope_kind` and
the CHECK behind it — and why the condition still earns its place.

**`tasks` is counted by the jurisdiction retention guard**, in `RECORD_TABLES` rather than among the
authorisations: nulling a task's jurisdiction loses a filter, where nulling an approval's rewrites a
decision. `JurisdictionRetentionTest` caught the new foreign key the moment it existed and refused to
pass until both its table and its delete rule were named, which is what that test is for.

### What the whole thing says at a glance — M3b step 4, §4 and §7

`app/Domain/Legal/ControlTower.php` answers §4's dashboard as **twenty-three figures**, and
`ControlTowerIsDerivedTest` holds that not one of them is stored anywhere. There is no
`compliance_score` column, no nightly snapshot, no cache. A stored score is a score that goes stale:
the evaluation re-dates obligations overnight, a reviewer records evidence at noon, an authority
publishes an amendment — and a number written last Tuesday keeps saying what was true last Tuesday
while the screen presents it as today's. The same reasoning that makes `jurisdictions.coverage_status`
a reading of the packs rather than an assertion beside them.

**§4's rule is "no coverage means unknown, not 100% compliance", and it is implemented as three
outcomes rather than one number.** With no covered jurisdiction in scope the score is
`unavailable/no_legal_coverage` — the reason exists precisely so this case cannot be rendered as a
percentage. With coverage but nothing evaluated it is `unavailable/no_obligations_on_record`, which
is a different sentence to a reader and says which of the two situations they are in. With some of
the scope covered and some not, **or with any obligation whose applicability is still undecided**,
it is `estimated`, carrying a basis in both languages naming exactly what it left out. It is `ok`
only when nothing at all was excluded. A hand-recorded obligation in an unresearched country does
not make that country covered — a test says so by name, because that is the exact shape of the false
clean bill §4 forbids.

The score **publishes its denominator**. `meta` carries `numerator`, `denominator`, prose saying what
each one *is*, the two exclusion counts, the covered and uncovered jurisdiction counts, and the breach
and at-risk counts. What it deliberately does **not** carry is a weight. The score is one ratio over
one population, not a blend of weighted sub-scores, and a test pins that: a weighted composite is
untraceable from the screen back to the rows, and §4 asks for a figure a reader can act on.

**Six of the twenty-three figures are not measurable yet, and each says so rather than returning
zero.** Three are money — estimated tax liability, potential penalty exposure, the legal cost
forecast — and three are not: open cases, audit readiness, legal health. Each returns
`unavailable/not_yet_measured`, because a zero in a money field reads as "you owe nothing" and this
platform does not know that, and because averaging the two composite scores out of figures that do
not exist would hide which part is missing — which §4 forbids by name.

The `legal.view_financial_exposure` permission gates the three money figures and **does not reach the
other three**, which are not money and whose absence tells a reader nothing about the business's
finances. Where it applies, **the permission answer wins over the measurement state**: a reader
without it gets `not_permitted`, not a hint about what is or is not yet measured — on the day the tax
engine lands, the reason they see must not change under them. Withheld figures stay in the response
**by name** — a figure that vanishes from a payload reads to a client as a figure that is zero.

`app/Http/Controllers/Api/V1/Legal/LegalTaskController.php` is §7's surface, and it gives `TaskBoard`
its first production caller. Opening a task is `POST obligations/{obligation}/tasks` — on the
obligation, because a person takes responsibility for a *named duty* and because `scopeOf()` can only
scope a subject it can resolve. The request **cannot carry a due date**: it accepts `target_on`, which
is when someone intends to do the work, and the statutory date is read through the subject every
time. Reading the board is `GET legal/tasks`, its own route, because "what is everyone working on" is
not a question about one obligation. The presenter always emits **both** `statutory_due_on` and
`deadline_absence`: a null date can mean the caller could not reach the subject, and printing that as
"no deadline" is the same false clean bill in a smaller frame.

### One entry in the main menu — M3b step 5a, §35 and §3

This is the first V4 work with a screen. §35 is binding and it says one thing plainly: **one legal
main-menu entry, one unified workspace, several internal modules.** Not a legal item per module, and
not a second tax area beside the existing one.

`resources/js/lib/legalModules.js` is that reading made into a single source of truth. It is a plain
module, not part of any component, because three things have to agree about what the centre contains
— the sidebar, the strip of modules inside the centre, and the test that counts them — and three
copies of a list drift. It declares two modules today: the overview at `/legal`, gated by
`legal.view`, and tax at `/legal/tax`, gated by `admin.view` **and** `admin.manage_settings`, which
is what the existing tax settings page already required and is not widened here.

`components/LegalModuleNav.vue` draws that list as the centre's internal navigation. Each module is a
`<RouterLink>`, not a button in a tab strip, because a module of the centre has a URL and a reader
must be able to send one to a colleague. It filters by `auth.can()` and hides itself entirely when
one module survives the filter, so a reader entitled only to the overview sees a workspace rather
than a strip with one pill in it.

`pages/legal/ControlTowerPage.vue` is the centre's landing view and the first reader of §4's figures.
Its shape is a judgement, and the judgement is this: a figure's `state` decides where on the screen
it can appear at all. The compliance score leads alone because it is the one figure the page exists
to answer. Four figures that **need a person** — breaches, overdue, approvals waiting, source changes
to review — are grouped under that heading. Eight that describe **what is owed** follow, then two for
work in progress and two for scope. The six §4 requires but nothing can yet measure are not tiles:
they are a `<dl>` of label and reason, because a tile shaped like the others, holding no number, reads
as a number that failed to load. Each of the twenty-three is rendered through its `state` and never
through `value` alone.

§3's migration is **navigation only, and deliberately so.** The four tax API routes keep their paths
and their own gates. §3 asks to "reuse existing tax routes and services" and in the same paragraph
forbids "duplicated tax/compliance modules elsewhere" — and a second URL reaching the same controller
method is exactly such a duplicate, needing either a second gate over one dataset or a widened one.
What moves is what §3 names: navigation and deep links. `/admin/tax` is now a redirect to
`/legal/tax`, the sidebar's admin group no longer offers tax, and `Compliance` is a group of one
entry pointing at the centre. `LegalBoundaryTest::OUTSIDE_THE_CENTRE` therefore keeps those four
route names permanently rather than emptying, and a new test,
`the_migrated_tax_routes_keep_their_own_gate`, pins the exact middleware on each so the migration
cannot quietly become a widening.

## 5b. What M4 has built so far

### M4a — the tax position: a fact, an interpretation, and the gap between them

§33's acceptance for M4 turns on one sentence: *"independently verified calculations, recorded
versus estimated tax separated, unknowns visible, approved rule versions reproducible."* M4a is
the engine that makes the second and fourth of those true, and it is built around what must **not**
happen between the two halves.

| Figure | Where it comes from | What it is |
|---|---|---|
| `tax_collected` | `invoice_taxes` on customer documents | a fact Odoo posted |
| `tax_paid` | `invoice_taxes` on supplier documents | a fact Odoo posted |
| `tax_net` | collected less paid | arithmetic on two facts |
| `taxable_base` | the base those taxes were charged on | a fact |
| `tax_estimated` | an approved rule version's rate applied to that base | an **interpretation** |
| `estimate_difference` | the estimate less what was recorded | no more certain than the estimate |

**Nothing is stored.** A tax position computed last night and read this morning is a figure about
a mirror that has moved, and the first time it disagrees with the ledger the owner has two numbers
and no way to tell which is the business. Derived per request, as the Control Tower is.

**The separations, each with a test and each with a negative check that bites:**

- **No estimate without an approved rule.** Where none states a rate the estimate is unavailable
  and the recorded tax stands alone. The platform does **not** fall back to the rate the business
  has been charging — that is the recorded figure wearing an estimate's name — nor to a standard
  rate for the country, which §11 forbids in as many words.
- **No estimate from a rate nobody matched to the goods.** A jurisdiction usually states standard,
  reduced and zero, and choosing between them needs each rule's applicability evaluated against
  what was actually sold — which M4a could not do and M4b does, below. Picking the first, the
  highest or the most common would each be a guess, and **a guessed tax liability is the most
  dangerous figure this product could print.** M4a refused to estimate wherever more than one rate
  was in force; M4b replaced that refusal with the decision, and kept the refusal for the cases the
  rules themselves do not settle.
- **A difference needs two sides.** Where either is missing the gap is unavailable: not the one
  side on its own, which would report the whole of the recorded tax as a discrepancy, and not
  nought, which would report an agreement nobody tested.
- **An estimate stays an estimate.** The difference between an estimate and a fact is returned
  `estimated`, not `ok`. Labelling it `ok` would launder one into the other, which is the single
  thing this engine exists to prevent.
- **Reproducible.** Every estimate carries the rule version id, the rule key and the rate it was
  computed from, because a figure that does not name its version cannot be reproduced from it.
- **Only verified companies.** A proposed link is somebody saying a company *probably* belongs to
  this entity, and attributing tax on a probably is how a figure becomes evidence in the wrong
  file. Excluded, and the count of what was excluded travels with the answer.
- **Currencies are not added blind.** The entity's own functional currency where it declares one,
  because a legal entity files in the currency of its jurisdiction and not in whichever currency
  its Odoo company keeps books in. Where it declares none and its companies disagree, the figures
  are refused rather than summed.

### What M4a changed outside itself, and why each was right

**`RulesInForce`.** The walk from a jurisdiction to the approved rule versions that speak on a
date was two private methods inside `ObligationEngine`, and the tax engine needed the same answer.
A second copy of *which rules apply* is the worst thing in this codebase to have two of: the copies
drift, one starts admitting a version the other refuses, and the symptom is two screens disagreeing
about what the business owes with nothing in either to say why. Extracted, and both engines read
it. The kinds stay the caller's, because what counts as a rule that can decide something depends on
the question.

**`tests/Support/BuildsAnApprovedRule`.** Four test files had independently built an approved rule;
a fifth copy is how copies start disagreeing about what "approved" means. The ceremony is
unavoidable and is the point — **the database refuses the shortcut**. Writing `status = 'active'`
through the model is rejected by `country_pack_versions_active_is_approved`, which is §29 doing its
job, so a fixture must record, review, cite, request, and have a *second* person decide. A test
that could fabricate an approved rule would be testing a state the product cannot reach.

**Two new `Unavailable` reasons**, `no_rate_rule_in_force` and `nothing_to_compare`, carried into
both web dictionaries, the web's own iteration list, and both handset tables — five hand-written
lists, as the guard requires.

**Two architecture declarations, made in the order the tests demand.** `Legal` may now import
`Money`, declared in `ARCHITECTURE.md` §2 first and in `ModuleBoundaryTest` second, *so the table
stays a description of the tree*. And `Domain/Legal/Tax` joins the financial engine's list, which
is the same move the rule's own comments record for budgets and for reconciliation: the rule
follows the work into the room it moved to. The narrower path and not `Domain/Legal`, because the
rest of that module holds dates and rules and should stay outside the exemption.

### What M4a does not do

- **It does not decide which rate a given sale falls under.** That needs each rate rule's
  applicability expression evaluated against the goods, and it is M4b's work, below.
- **It has no HTTP surface and no screen.** M4c, as M3a → M3b went.
- **It reads only `invoice_taxes`.** Withholding, payroll, customs and the rest of §10's list are
  not in the mirror in a form this can read, and nothing here pretends otherwise.

### M4b — which rate a sale falls under, decided by the rules and not by this platform

M4a could estimate tax only where **exactly one** approved rate was in force, because a
jurisdiction states standard, reduced and zero, and choosing between them would have been a guess.
This decides between them the only way that is not one: by evaluating each rate rule's **own**
approved applicability expression against what the mirror records about the sale.

**The rule DSL could not ask about a sale, and that was the real work.** `RuleInputs` declared
three places an input's evidence can come from — a recorded entity fact, a derived figure, or
whatever the caller passed in — and a sale is none of them. The tempting shortcut was to fill
`supplied` inputs from the mirror, which works and is wrong: §7's trace exists so that *nobody
supplied it* and *Odoo records no category for this product* read as the different findings they
are, with different remedies. So `sale` is a **fourth source**, with a `sale_key` validated against
a closed catalogue exactly as `fact_key` is validated against `LegalFactKey`.

| What a rate rule may ask | Type | Read from |
|---|---|---|
| `product_category` | string | `product_categories.complete_name`, the full path, so a pack can match a subtree |
| `product_kind` | string | `products.product_type`, normalised to goods / service / combination |
| `product_reference` | string | `products.default_code` |
| `customer_country` | country code | `partners.country_code`, via the invoice's own partner |
| `supply_country` | country code | `companies.country_code` — the place of supply |
| `customer_is_a_business` | boolean | `partners.is_company` |
| `customer_has_a_tax_number` | boolean | whether `partners.vat` holds anything |
| `fiscal_position` | string | `fiscal_positions.name`, via the invoice |

**What is deliberately not in it, and why each would have been worse than the gap it fills.** The
tax actually charged on the line and its rate: a rate rule reading those estimates the tax from the
tax, which is the recorded figure wearing an estimate's name, and the estimate would then agree
with the record always and the agreement would mean nothing. The line's price: that is the base a
rate applies *to*, not evidence about which rate applies. Anything read out of free text: the
product's name is what the customer was told and was editable per invoice; the category is what
somebody classified the product as, and §7 forbids the assumed classification that word-matching a
name would be. `fiscal_position` **is** in the catalogue, with a caution written into it — it is
the business's own mapping of which regime a customer falls under, so a pack deciding a statutory
rate from it is deferring to that mapping, and the reviewer approving such a rule is approving the
deferral.

**Normalisation lives beside the catalogue.** Odoo's `product.template.type` says `consu` and has
said `product`; a Postgres boolean arrives as `0` on some drivers and `false` on others. A pack is
written against the catalogue's words, not against whichever Odoo version filled the mirror — and a
value Odoo serves that the catalogue does not name is **not guessed at**: the rule answers
`unknown` and the gap says the platform does not recognise it, which is the sentence a curator
needs the week a new Odoo release adds a product type.

#### Three ways not to decide, and all three are kept apart

- **No rule said yes.** The pack states rates and none of them covers these goods.
- **Several said yes and disagreed.** Not resolved by precedence, by order, or by taking the
  highest. A pack whose standard rate and reduced rate both match the same goods is a pack with a
  defect, and the remedy is the curator's: narrow the standard rate to exclude what the reduced
  rate covers. Resolving it here would be this platform deciding tax law by the order rows came
  back in. **Several that agree are not ambiguous** — a pack zero-rating exports in one rule and
  medicines in another gives two yeses on exported medicine and the figure is nought either way —
  so that case decides and names every rule that agreed.
- **A rule could not answer.** §9: unknown is never converted to not-applicable. The goods are
  unsettled and the gap travels with them, named per rule and per input, with the three causes kept
  apart because they have three different remedies — record the attribute in Odoo, supply the
  input, or fix the evidence that was refused.

#### The unit of decision is a shape of sale, not a line

Two lines that look the same to every rule in the pack get the same answer, so they are asked once.
The group key is built from **exactly the attributes the pack's rules read** — derived from
`RuleExpression::inputsRead`, so an input a rule declares and never references does not widen it
either — which keeps the number of questions proportional to the pack's complexity rather than to
the number of invoices. It also makes the answer publishable: *these 412 lines all look alike to
the rules, and here is why none of them could be placed* is a sentence a curator can act on, where
412 identical traces is not. Past **2,000** distinct shapes the answer is refused with a reason
rather than run, because a request that takes four minutes and a figure nobody waits for are the
same outcome and only one of them says so.

#### Two bases, from two sources, and they are not the same figure

`taxable_base` is read from `invoice_taxes`: the base Odoo's own tax rows were computed on, which
exists **only where a tax applied**. The estimate is built on `sales_base`, read from the sale
lines themselves, which covers the sale whether a tax was charged on it or not — because a line
that should have borne the standard rate and bore nothing is exactly the discrepancy this engine
exists to surface and it has no `invoice_taxes` row at all. The lines are narrowed by
`display_type` as §13's P1 established: Odoo posts the cost of goods sold onto the invoice carrying
the revenue line's product, so without that narrowing the same goods would be classified and taxed
a second time.

#### What the position publishes now

`sales_base`, `base_at_a_decided_rate` and `base_without_a_decided_rate` are three figures and not
one with two derivable parts, because a figure absent from a dashboard reads as nought and the part
no rate was settled on is the part a reader most needs named. The basis carries every rate in force
whether or not it decided anything, the attributes the rules read, how many shapes of sale the
period held, how many were settled, and a count of the unsettled ones by reason. The full
group-by-group answer travels under `classification`, which is what makes the estimate checkable.

**An estimate over part of a period is published and says so.** Withholding it because one shape of
sale could not be placed would leave an owner with nothing where the answer is *this much, over
this much of the business* — §4's discipline about publishing a denominator, applied to a figure
rather than to a score. **The difference is a different matter and is withheld.** An estimate over
three of five shapes, set against tax recorded on all five, produces a gap that is mostly the two
shapes nobody placed: a figure that reads as under-collection and is arithmetic about coverage.
Gated on the *count* of unsettled shapes and not on their value, because an unsettled shape whose
base nets to nought through a credit note is still a shape no rate was settled on.

### What M4b changed outside itself

**`RuleInputs` gained a source and `FactEvidence` gained a branch for it.** A `sale` input reaching
the obligation engine now reports `this_question_is_not_asked_of_a_sale` rather than falling
through to the fact reader and reporting a missing fact key: an obligation is owed by an entity
over a period, there is no sale to read, and picking one would decide an entity's obligation from
whichever line the query happened to return.

**The grammar endpoint publishes the catalogue.** `GET legal/rules/grammar` already derives the
operators, types and outcome fields from the classes that declare them; `sale_attributes` joins
them, so an attribute added to the catalogue reaches the curator's editor without a second list to
keep in step.

**`tests/Support/BuildsASale`**, for the same reason `BuildsAnApprovedRule` exists. The decision
reads a sale through six left joins — the line, its invoice, that invoice's partner and fiscal
position, the line's product and that product's category — and a fixture that writes only the line
proves nothing about the joins. `BuildsAnApprovedRule` also gained an `inputs` parameter, because a
rule that asks a question has to declare it.

**One new `Unavailable` reason**, `rate_not_settled`, in all five hand-written lists. Distinct from
`no_rate_rule_in_force`, which says there is no rate to apply at all: keeping them apart is what
tells a reader whether the gap is in the pack or in the match between the pack and the goods.

### What M4b does not do

- **It has no HTTP surface and no screen.** M4c, as M3a → M3b went.
- **It decides a rate per shape of sale, not per tax.** A jurisdiction levying two taxes on one
  sale — VAT and a municipal levy — would need each rate rule to name which tax it states, and the
  outcome contract has no field for that. Recorded in §9 rather than guessed at.
- **It cannot express "any of ours is in this list".** `RuleExpression`'s `in` compares one held
  value against a list of literals, which is a limit of the expression language `FactEvidence`
  already records and which a sale attribute inherits.
- **It reads only customer documents.** Tax paid is still summed from `invoice_taxes` and is not
  classified, because a recoverable input tax is a different question from which rate a sale bore.

### M4c — the tax position on the wire and on both screens, which closes M4's tax half

The engine was M4a and M4b. This is the period, the permission and the sentences.

#### Two grants, two halves, and a reader holding one gets the other named

`legal.view` reaches the route. Beyond that:

| Half | What it is | Grant |
|---|---|---|
| recorded | tax Odoo posted, and the sales it was posted against | `finance.view_tax` |
| modelled | what an approved rule says it should have been | `legal.view_financial_exposure` |

**The recorded half costs the finance grant and not `legal.view`.** §2 is explicit that V4 adds no
parallel system, and a legal surface serving posted tax to anyone holding `legal.view` would be a
side door around `finance.view_tax` — which already gates the same amounts in the report catalogue.
The narrower permission would become decorative, which is the judgement `LedgerDisclosure` records
at length about income and the profit grant. The modelled half costs the grant whose catalogue
entry names exactly this figure: *"Modelled statutory tax liability, potential penalty exposure and
the legal cost forecast. None of these is a posted amount."*

Neither is middleware. A reader holding one of the two gets that half and **every figure of the
other named**, carrying `not_permitted` and the grant that would open it — because a figure that
vanishes from a payload reads as a figure that is nought, which is §4's rule about coverage applied
to money. A reader holding neither is refused outright: a position where every figure is withheld
answers no question the reader asked, and a 200 with a body of refusals would put an empty tax
screen in the menu of an account that has no business opening one. The classification goes with the
recorded half, because it is a decomposition of the ledger — the goods, the customers, the amounts
— and the refusal is a *state* on it rather than an absence.

`TaxPosition::for()` takes a `TaxDisclosure` and has **no default**, so a caller that forgets gets a
type error rather than the whole position. The same reason `CompanyContext::$unscoped` defaults to
false: an unresolved disclosure must close, not open.

#### The entity is in the path and the period is required

A tax position is a filing position: it belongs to the legal person that *files*, not to a
selection of ERP companies. So the entity is bound from the path and `LegalEntityScope` decides
whether this reader reaches it — one outside the scope answers **404**, as the directory and the
obligations do, because a 403 would confirm that an entity with that id exists.

`from` and `to` are required and are never defaulted. The first thing anybody does with a tax figure
is copy it onto a return, and a figure under a period nobody chose is the worst thing to copy. A
period longer than three years is refused with its reason rather than answered slowly, which is the
same judgement `RateDecision`'s shape cap makes about the other axis.

#### A filing period is not an analytics range

Both screens carry **their own** period control rather than the shared filter's: a filing period is
a calendar quarter or a calendar year, and "last 30 days" is not a period anybody files. The chooser
offers the last eight quarters and the last three years, and the year is printed as an identifier
and never grouped — `2026`, not `2,026`, which is what the number formatter does to every other
figure on the screen and must not do to this one.

#### What both screens draw

The net on record is the one large figure, because it is the only figure on the screen that is a
measurement rather than an interpretation; the estimate sits under its own heading with the sentence
saying what it is not. Money is written **in full** and never abbreviated: `18.4K` is not a number
anybody can copy onto a return or read aloud to an accountant. The three bases are three figures and
not one with two derivable parts. The group-by-group answer is drawn last, each shape carrying its
state as a **word** beside a shape rather than a colour, its attributes with "Not recorded" where
the mirror holds nothing, and the server's own sentence for why no rate was settled.

**§3 held the handset to one menu entry, and that is where the module strip came from.** The spec
forbids the same subject being reachable from two menu items and `navigation_test` holds the menu
to it, so a second module could not become a second row in More. It became the first entry on a
strip inside the centre — which is what §3's "one unified workspace, multiple internal modules"
asks for, and what M3b's Control Tower deliberately shipped without while only one module existed.

### M4d — the figures a threshold is tested against, and where an entity stands

`RuleInputs` has four sources, and `derived` was the one nothing answered. `FactEvidence` reported
`nothing_computed_it_yet` for every one of them, so a **registration threshold** — the thing §10
asks this platform to monitor — read `unknown` however much the business sold. M4d closes it.

#### A catalogue, because a derived input could not say what it meant

A `fact` input names a `LegalFactKey`; a `sale` input names a `SaleAttribute`. A `derived` input
named nothing at all: it carried a variable name the pack author chose — `turnover_12m`,
`revenue`, `sales` — and none of those tells an engine what to add up. Matching on the author's
spelling would make a pack's figures depend on it, and the first pack to call its input `revenue`
meaning something else would be measured against the wrong number. So a derived input names a
`derived_key` from `DerivedFigure`.

| Figure | What it adds |
|---|---|
| `turnover` | the untaxed value of posted customer documents |
| `taxable_turnover` | the base Odoo's own tax rows were computed on, customer side |
| `purchases` | the untaxed value of posted supplier documents |
| `taxable_purchases` | the same base, supplier side |

**The two readings of each side are not the same figure**, and a threshold rule has to say which
it means: a VAT registration threshold is usually written against taxable supplies and not against
every sale, and a different jurisdiction writes it the other way. Collapsing them into one
"revenue" would decide that question on every pack's behalf. `TaxPosition` publishes the same pair
under `sales_base` and `taxable_base` for the same reason.

**No profit, no margin, no cost, no forecast.** The first three need a cost basis, and a statutory
threshold decided by an inventory valuation this platform estimated is a figure nobody could
defend in front of the authority that asked for it. The fourth is §10's own qualification —
forecast threshold crossing "only with appropriate assumptions and coverage" — and a projection
drawn from a trend line has neither; a date this platform invented, printed beside a statutory
limit, is what a business would plan a registration around.

**`derived_key` is optional, deliberately.** Rules were storable before the catalogue existed, and
a validator that newly rejects what it previously stored makes those rows *throw* rather than
answer — which `RuleEvaluator` documents as meaning the row was changed outside the registry. One
without a key is answered with a named gap instead, and the curator is told the rule does not say
which figure it means.

#### A window has to mean something on a date

A threshold is tested *as at* a day, so each window is resolved against that day and travels with
the figure: "turnover" without one is not a figure. Six of the rule vocabulary's ten periods are
computed — `rolling_12_months`, `calendar_year`, `fiscal_year`, `quarter`, `month`,
`since_inception` — and the other four are accounted for in the guard rather than left out by
omission: `day` and `half_year` name no window without saying which one, `per_transaction` is not
a window, and `year` is `calendar_year` or `fiscal_year` and the rule has to say.

**`fiscal_year` comes from the entity's own recorded fiscal period and is refused where nobody
recorded one.** A business whose year ends in March, measured against a calendar year, is measured
against a window its own accounts do not have, and a threshold crossed in the wrong window is an
obligation asserted on the wrong day. The rolling year opens on the day **twelve months back plus
one**, inclusive of both ends: one day out, and a business that crossed a threshold this morning
reads as one that did not.

#### Where an entity stands — and what that is not

`ThresholdPosition` puts the figure beside each approved limit in force. Three things have to
agree and all three are refused rather than coerced. **Which figure** comes from the threshold's
own `measures` field — new on the `registration_threshold` outcome, optional for the same reason
`derived_key` is — or, where it names none, from the single derived figure the rule's own
expression reads, which the curator wrote and which is evidence rather than a guess; two of them,
or none, and nothing is compared. **Which window** is the outcome's `measured_over`. **Which
unit** is not converted: a limit in dirhams against turnover in dinars needs a rate chosen for a
date and a source neither the rule nor the figure names, and a statutory limit crossed on an
unstated rate is a conclusion this platform invented.

The answer carries `crossed` and `headroom` — signed, so a reader gets *how far to go* and *how
far over* from one figure — and **nothing in it says registered or must-register.** A figure over
a limit means the figure is over the limit; whether the entity must register depends on
residency, activity and exemptions, which is the obligation engine's question and is decided from
evidence this class does not gather. §10's own words separate the two, and conflating them would
have a screen telling an owner to register on the strength of a sum.

#### What M4d changed outside itself

**`EntityBooks`**, holding the two questions every figure about an entity answers before it adds
anything — whose books, and in what currency. They were private to `TaxPosition` and the derived
figures needed the same two answers; a second copy of *which companies count* is a bad thing to
have two of, because the copies drift and the symptom is two screens disagreeing about one
business's turnover. The same move `RulesInForce` was.

**A derived input's `period` is now held to the closed vocabulary** the outcome side already uses.
"Annually" and "yearly" and "per year" in three packs are three strings nothing can group, and a
window nothing can group is a threshold nothing can compare.

**`Domain/Legal/Derived` joins the financial engine's list**, which is the same move `Domain/Legal/Tax`
made in M4a and for the same reason: a statutory threshold compared against a figure a float
rounded is the one case where being nearly right is being wrong.

### What M4d does not do

- **No forecast of when a threshold will be crossed.** §10 asks for one "with appropriate
  assumptions and coverage", and neither exists yet. Recorded here rather than approximated.
- **No HTTP surface and no screen.** M4e, as M4a → M4c went.
- **It reads four figures.** §10's list runs to payroll, customs, digital services and more;
  those are not in the mirror in a form this can add up, and nothing here pretends otherwise.

### M4e — registration thresholds on the wire and on both screens, which closes M4's threshold half

The comparison is M4d's. This is the date, the permission and the sentences.

#### Two grants, and the split is **not** the tax position's

`legal.view` reaches the route **and the limits**, because an approved limit is public legal
knowledge: it is already readable through the rule registry, and a reader who may open the
compliance centre may see what the law says. The **figure** beside each limit is this business's
own turnover, which is a finance disclosure, so it costs `finance.view` — and `crossed` goes with
it, because a single bit saying *this business is over 375,000* is the same disclosure in one
character. The window the figure was measured over goes with it too.

That is deliberately a different split from the tax position's, which uses `finance.view_tax`:
there the recorded figure *is* posted tax, and here it is turnover. **Each surface costs what the
figure it serves costs elsewhere**, which is the whole of §2's rule against a parallel system
applied to permissions rather than to code.

A reader holding `legal.view` alone therefore gets a screen worth opening — which limits exist,
what each measures and over what window — and no figure. That is a real audience: a compliance
reader who is not a finance reader.

#### No period, because a threshold has none

The tax position takes a filing period and refuses to default it. A threshold is not *of* a
period: each rule states its own window — twelve rolling months, a fiscal year — and the only
question a caller could ask is *as at when*, which is today. So the route takes nothing, §4's
Control Tower being the precedent, and a caller that offers a period is answered the same way
rather than refused, because there is nothing it could have meant.

#### What the screens must never say, and do not

**Registered. Must register. Liable.** A figure over a limit means the figure is over the limit,
and nothing more: whether the business must register depends on its residency, its activities and
the exemptions that apply to it, which the obligation engine decides from evidence these screens
do not gather. Both clients print the server's sentence rather than composing a shorter one, and
the handset test asserts the three forbidden words are nowhere on the screen.

**When you will cross it.** The absence is stated rather than left for a reader to notice.

#### Three states a row can be in, and the third is why there is no bar

Over the limit, under it, and **not compared** — the last where the rule does not say which figure
it measures, or its limit is in another currency, or the window cannot be placed. That row shows
the limit, the reason **once**, and no progress bar: one drawn at nought would say the business is
comfortably clear of a limit nobody compared it against. The figure's cell takes a dash where the
row already carries the sentence, because the server sends the same words in both places and
printing them twice makes one refusal look like two separate problems.

**The bar's width is capped and the percentage beside it is not.** A business at 220% of a limit
fills the bar and reads 220%: a bar that stops at the end, with a figure that stops with it, tells
a reader they are *at* the limit when they are twice past it.

#### Three things the pictures found

**A dinar limit printed to two decimals.** The limit is the statute's own number, stored as the
curator typed it — `375000`, with no decimal point — and a client that guesses its scale from the
digits gets two places. The currency and its scale now travel with the row, from
`CurrencyPrecision`, which is where that answer already lives.

**"Room left: −37,880."** A negative headroom under a label that promises room is a subtraction
the reader has to perform. The label follows the sign — *Over by* — and the figure keeps its own
sign beside it.

**A window that read from its end to its start.** `2026-12-21 → 2025-12-21` in Arabic: isolating
each date separately leaves the *order* of the two to the paragraph's direction. One isolate
around the whole range fixes it, and on the web it goes on the run rather than the cell, so the
one left-to-right thing in the row is not also the only thing not lined up with the rest.

## 5c. What M5 has built so far

### M5a — an approval can be decided, which repairs a defect that made the engine inert

**This is not a feature. It is the repair of a defect that shipped in M1 and has been there since.**

`ApprovalGate` could raise a request, approve it, reject it, withdraw it, supersede it and spend
it, with the digest check, the expiry, the single use and the second person all enforced inside
it. **Nothing ever called `approve()` or `reject()`, and no route reached them.** Three routes
already spend an approval —

- `legal.sources.versions.accept`, through `SourceRegistry`,
- `legal.packs.versions.publish`, through `CountryPackRegistry`,
- `legal.rules.versions.activate`, through `LegalRuleRegistry`

— and `ApprovalGate::consume()` refuses with `not_approved` unless the row is approved. So on a
real installation a curator could raise a request, watch it sit `pending` for ever, and **never
put a single rule in force**. Every engine built on top of the rule registry reads only *active*
rule versions: the obligation engine, the deadline resolver, M4a's tax position, M4b's rate
decision, M4d's registration thresholds. All of them would have answered "no approved rule" on
every real tenant, permanently, while passing every test.

**Why the suite was green.** `tests/Support/BuildsAnApprovedRule::decideApproval()` calls
`ApprovalGate::approve()` from PHP. No HTTP caller could. The fixture was reaching through a door
that did not exist in the product — which is the general lesson, and the reason M5a's first test
is deliberately end to end and goes **through HTTP only**: request activation, see it in the
queue, decide it, spend it, and watch the rule version reach `active`. That test could not have
been written before this commit.

#### Four routes, and the authority is the operation's own

`GET legal/approvals` is the queue, `GET legal/approvals/{id}` one request with its payload, and
three posts decide: `approval`, `refusal`, `withdrawal`.

**Deciding carries no route permission at all**, deliberately. The authority an approval needs is
the one its *operation* names — `ApprovalOperation::permissionFor()`, eleven operations against
four different permissions — and a middleware on the route would be a second, coarser gate that
could only ever disagree with it, and would have to be widened to the union of all four to let
anybody through. Reading costs `legal.view`: seeing that something needs a decision is not
deciding it.

**The digest is a parameter and not a lookup.** A decider sends back the digest the screen
showed them. If the payload changed between the screen being drawn and the button being pressed,
the digests differ and the decision is refused — §4's *"changes invalidate approval"*. Reading it
from the row would compare the payload with itself and prove nothing, which is why `show` returns
the payload **in full** beside its hash: a decision recorded against something the decider could
not read is exactly what the digest exists to prevent.

**`may_decide` is per row, not per reader.** Two operations need a second person, and for those
the requester may not decide their own request however senior they are — the owner included,
because dual control is not about authority. Both clients draw their buttons from the server's
own per-row answer, because a button the gate will refuse teaches a reader the product is broken
rather than that the rule is deliberate.

**Approving does not perform the act**, and both screens say so in the server's own sentence. §4
is explicit that approval "is necessary but not sufficient"; keeping them apart is what makes the
second digest check, at spend time, mean anything.

#### What M5a changed outside itself

**`ApiException` gained `problems`.** The gate answers a refusal with its own machine keys —
`not_pending`, `digest_mismatch`, `needs_a_second_person` — and the handset's client parsed only
`message` and `errors`, which is a *validation* shape. A screen with the generic message and
nothing to say why is a screen that cannot tell a reader which rule turned them down, so the keys
are carried through and each client turns them into a sentence out of its own dictionary.


### M5b — a rule can ask a question of a set, and must not answer it the unsafe way

`FactEvidence`'s own docblock named this gap before M5b existed:

> *"A rule that needs 'any of ours is in this list' cannot be written at all today: the
> evaluator's `in` compares one held value against a list of literals, not a set against a set.
> That is a limit of the expression language, recorded in the tracker, not something evidence
> gathering can paper over."*

Fourteen of the seventeen fact kinds record **one row per thing** — four shareholders are four
rows, several licensed activities are several rows — and only three record one state over time. A
scalar read of a multi-row kind answers `the_entity_has_several_and_the_rule_reads_one` the moment
a second row is in force, which is right, because the alternative is picking a row and presenting
it as the entity's position. So *"is any of this entity's activities in Schedule 2?"* had no
expression in this grammar at all, and §15's "a company may have several activities" and §14's
related-party facts had nothing to ask with.

#### The containment that generates every answer

A set read out of `legal_entity_facts` is **a lower bound on the true set**. Write the held set H
and the true set T; then H ⊆ T, and that single fact decides what may be answered:

- A conclusion **monotone** in H — one that unseen rows can only reinforce — is sound from H alone.
  An existential witness is monotone: a member we hold that is in the list is in the list whatever
  else exists. A universal counterexample is monotone too: a member that falls outside the list
  cannot be rescued by rows we have not seen.
- A conclusion **anti-monotone** needs H = T. That is somebody's claim that there are no rows we do
  not hold, and **nobody has made it.**

So each operator may give one of its two answers and must withhold the other:

| | from what we hold alone | needs the list to be whole |
|---|---|---|
| `any_in` | **yes** — a member is in the list | **no** — none is |
| `all_in` | **no** — a member is outside the list | **yes** — every member is inside |

Answering *no, none of this entity's activities is in Schedule 2* makes two claims: that the rows
we hold do not match, and that there are no rows we do not hold. The second is exactly §9's
forbidden "implicit conversion of unknown to not applicable", and it is easy to miss because

```php
foreach ($held as $member) { if (in_array($member, $values, true)) { return YES; } }
return NO;                                      // <- fabricated
```

reads perfectly naturally. `all_in` is the more dangerous of the two in practice: the code reads as
a clean pass, and an entity would take a preferential regime on the strength of rows nobody
promised were all of them.

**The gate is inside the leaf**, not applied to its answer afterwards. `not(unknown)` is unknown and
carries nothing; `not(a fabricated no)` is a fabricated yes — and `not` is the operator a pack
author reaches for to write "none of ours is in the list". Withholding at the leaf is the only
placement `not` cannot defeat.

#### Two operators, and the one deliberately not added

There is **no `none_in`**: `['not' => ['any_in' => …]]` is exactly it, and the composition cannot
launder a withheld answer. This grammar refuses redundancy — no arithmetic, no `like`, no regular
expression — and an operator another already expresses is the same kind of cost. `all_in` is *not*
redundant in that way: `all_in(X, V)` is `not(any_in(X, V̄))`, and enumerating 249 country codes to
ask one question is not expressing it.

A set is restricted to `string` and `country_code`, and the honest reason is **not** that the other
types have no set story — `FIELD_UNITS` fixes a unit per field, so a set of shareholdings would
carry one unit as cleanly as the scalar read does, and five multi-row kinds record a date. It is
that membership against a list of literals is an **equality** question, while what those dates and
decimals are actually asked is a threshold or an expiry, which wants an ordered quantifier this
grammar does not have. Restricting to the two types that already carry a declared `values`
vocabulary leaves that door open rather than half-building it.

#### The claim is a word, it is never defaulted, and the evaluator checks the source itself

`SetCompleteness` is a closed vocabulary of two: `the_record_is_open` and
`the_caller_states_it_is_the_whole_list`. A **boolean** was refused because `complete => false`
invites `?? false`, and a default is precisely what must not exist: `?? false` withholds answers
nobody needed withheld and `?? true` fabricates the one answer §9 forbids. An unstated claim is
**refused**, in both directions.

`CLAIMABLE_BY` is keyed by `RuleInputs::SOURCES`. `fact` may only ever say the record is open;
`derived` and `sale` may claim nothing, because neither can produce a set. **That restriction is
enforced twice, and the duplication is the point.** `LegalRuleRegistry::simulate()` hands a
caller's request body straight to `RuleEvaluator::evaluate()` and never goes near `FactEvidence` —
and its route sits behind `legal.view`. A restriction enforced only where facts are gathered is a
restriction that route walks around, so the **evaluator** asks the question again from the input's
own declared source, which is in the stored rule.

#### Why the reading lives in the expression, not only in the declaration

`reads: 'one' | 'set'` is a new **optional** key on an input, absent meaning `one` — forced rather
than chosen, because `RuleEvaluator::evaluate()` revalidates the declarations on every run and
*throws*, and `premier_rule_version_is_immutable()` refuses an UPDATE to `inputs` once a version is
active. Anything newly required would turn stored active rules into uncaught exceptions with no
remedy. It is the same reason `derived_key` is optional.

But a *reading* declared only in `inputs` would sit outside §4's approval binding:
`expression_digest` covers the expression alone, and `LegalRuleRegistry::activationPayload()` does
not carry `inputs` at all. So **using a set operator is itself the question**, it is inside the
digested expression, and asking a different question of the same set does not hash alike. The
cross-check — a set read as one value, or one value read as a set — is refused in
`RuleExpression`, on both the membership path and `compare`, for the same reason.

#### An empty set is an absence

One rule settles three things at once: an empty member list resolves to `null` and is recorded as
**missing**, not refused. `known` then answers **no** for an entity nothing is recorded against,
which is the question `known` exists to answer honestly — it tests `=== null`, so an envelope that
merely existed would always have answered yes. Neither operator has a vacuous branch, so
`not(any_in)` and `all_in` cannot disagree about a set with no members. And the vacuous truth that
`RuleExpression::walkBranch()` already refuses for an empty `all` is refused here too.

"Nobody recorded any activity" stays a gap in the record. An empty set would be a claim that this
entity carries on none, which nobody made.

#### What M5b changed outside itself

**The single-state partition moved to `LegalFactKey`.** It was `FactEvidence::SINGLE_STATE` and it
now decides three separate things — whether a scalar read is ambiguous, whether counting rows
counts things or revisions, and whether a set read means anything — so it belongs to the catalogue
that knows what each kind means rather than beside any one reader.

**A set may not be read from a protected kind.** The trace carries `members_in_the_list`, which
discloses nothing on its own — but `any_in(shareholder_countries, ['AE'])` answering with a count of
one beside a list of one literal names that shareholder's country exactly, and `ObligationEngine`
persists the trace into `applicability_reason` and serves it. The masking line is held
mechanically, because a convention about trace contents that a one-element list breaks is not a
line. The eight kinds a set can be read from are therefore the open, multi-row ones, asserted as a
list so that a kind added without a thought about sets shows up in a test rather than in a verdict.

**Six trace sentences, in both languages, and the test that holds them.** Nothing held `lang/en` and
`lang/ar` in step before, and nothing connected the reasons the engine emits to the sentences
behind them: the reasons are string literals inside the evaluator's arms, written three different
ways. `RuleTraceReasonCoverageTest` now extracts all eighteen and holds both directions — a reason
with no sentence reaches a reader as a machine key, and a sentence with no reason is the leftover
of a rename that was never finished.

#### What M5b does not do

No migration, and none avoided by luck: `reads` is a new optional key inside the existing `inputs`
jsonb, the two operators are new values in a PHP const, `legal_rule_versions.expression` has no
CHECK on operator names, and `canonical()`/`digest()` are untouched — so no stored digest moves and
no approval stops matching. A backfill is not merely unnecessary but **impossible**, since the
freeze trigger refuses any UPDATE to an active version's `inputs` or `expression`.

**No completeness attestation**, and therefore no fact-sourced set can answer the direction that
needs one. That is not a gap left open by accident: the direction withheld is the one that would
*excuse* an entity from an obligation, and excusing on incomplete knowledge is the thing §9 exists
to prevent. The direction that creates an obligation — a witness — is available in full. An
attestation is a human legal assertion about the **absence** of records, with a reviewer and a
date, and it belongs with §5's governance acts; the seam is cut for it (`CLAIMABLE_BY` gains one
entry and nothing else changes) and `SetCompletenessCoverageTest` pins the current answer so that
changing it has to be deliberate.

**No ordered quantifier**, so "a natural person holding more than 25%", the UBO thresholds in EU
AMLD, UK PSC and the GCC registers, and licence-expiry questions over a set of dates are all still
unwritable. Named rather than designed away. A proportion ("a majority of directors are resident")
is further out still, and out of scope on principle rather than effort: a proportion has a
denominator, and the denominator is the open-world set.

**No client work.** No Vue or Dart file reads the grammar's operator list, and **nothing anywhere
renders a trace node by node** — the eighteen sentences in each language are displayed by nothing
today. Recorded here so the editor work is scoped against a known gap rather than discovered.


### M5c — two corrections to shipped code, both of them the same mistake M5b exists to refuse

Neither of these is M5b's doing. M5b is what made them visible: it had to settle *when may a lower
bound answer determinately*, and having settled it, found the same question already answered the
other way two methods along — and §4's approval binding covering less than it reads as covering.
Both were verified by reading the file before anything was changed.

#### The row count was a lower bound answered as a figure

`FactEvidence` answers an `integer` input over a multi-row fact kind with `count($facts)`, because
for those kinds a row is a thing: four shareholders are four rows. That number is **a lower bound
on how many there are**, the same containment a set read has — and it was returned as a bare
integer and compared exactly. So `compare(shareholders, '<', 3)` over an entity with two recorded
shareholders answered a determinate **yes**, which asserts that no third shareholder exists that
nobody recorded. §9's forbidden conversion, in shipped and tested code, beside the operators built
to refuse it.

**The rule is derived from the shape of a comparison, not reasoned operator by operator.** We hold
`h` rows and the true count is some `n >= h`; the answer stands only if the comparison gives the
same verdict for every such `n`. Every comparison in this grammar is decided by `n <=> k`, so the
ray `[h, ∞)` meets at most three regions and the verdict is constant exactly when it agrees across
the regions the ray actually meets:

| region | met when |
|---|---|
| `n > k` | always — the ray is unbounded above |
| `n = k` | `h <= k` |
| `n < k` | `h < k` |

One representative of each is enough, because the verdict cannot vary inside a region. **This is
not a convenience.** Reasoning operator by operator is where `= k` goes quietly wrong: it is false
both below and above the literal, so a rule of thumb like *"answer where the verdict matches its
unbounded value"* passes `< k` and `>= k` and then fabricates `= k` — the held count may be two and
the true count exactly three. The test drives all six operators at all three positions for that
reason, and a negative check that narrowed the guard to `<` and `<=` is caught by it.

**What is withheld is exactly the half that would excuse an entity.** Four recorded shareholders
really are at least four, so a threshold that *creates* an obligation above a number is answered in
full. *"You have fewer than three, so this does not apply to you"* is the answer that rests on rows
nobody promised were all of them, and it is now unknown with a named reason. A recorded figure —
`employee_count` carries a real `count` field and records one state over time — is still compared
exactly, because a headcount of two is two.

**A negative check found an unreachable condition and the code now says the real reason.** The
guard originally tested the declared source as well as the fact kind. Removing the source test
changed nothing any test could see, because `RuleInputs` refuses `fact_key` on any source but
`fact` — so a source test could never be what decided it. It is gone. What is left names the one
thing that makes the number a row count, and it is the answer that would still be right if a
`fact_key` were ever allowed on a `supplied` input to simulate a fact: *"assume we hold two
shareholders"* states what the record holds, which is a lower bound in exactly the same way.

#### §4's approval binding did not cover the declarations

`expression_digest` is a digest of `expression` alone, and
`LegalRuleRegistry::activationPayload()` carried `legal_rule_id`, `rule_key`, `version_id`,
`version_label`, `expression_digest`, `outcome`, the effective dates and the cited source versions
— and **nothing about `inputs`**. The freeze trigger protects `inputs` only once a version is
already `active`. So between an approval being granted and the activation being performed, a
version's declarations could be rewritten: moving one `fact_key` from `licensed_activity` to
`actual_activity` changes what the rule asks about the business, and M5b's `reads` changes whether
a node asks about one value or a set — while every digest the approver signed stayed identical.

`ApprovalGate::consume()` recomputes the digest from the payload handed to it, so folding a digest
of `inputs` into the payload closes it exactly: the activation is refused with `digest_mismatch`
and the curator asks again. **The same gap existed one level up** and is closed with it —
`CountryPackRegistry::contentDigest()` folded in each rule's `expression_digest` and nothing about
the declarations that expression reads, so a reviewer publishing a pack approved the expressions
and the question each rule asks could then be changed underneath them.

`RuleExpression::digest()` is reused rather than reimplemented, because the two digests must
canonicalise alike: a second spelling of *sort the keys and hash it* is how one of them comes to
treat a reordering as a change while the other does not, and then a reviewer is asked to re-approve
a reformatting.

**This invalidates approvals in flight, and that is the correct failure.** A pending activation or
publication approval now fails the digest check and has to be asked for again. There are none on a
fresh installation; on an existing one the refusal is `digest_mismatch`, which is what it should
say. §4's own words are *"changes invalidate approval"*, and the change here is that more of the
rule is now part of what was approved.

#### What M5c does not do

`SourceRegistry::acceptancePayload()` was checked and has no such gap: a source version is a
document, and the payload carries both its digests. The two other §9 findings recorded in §9 —
the scalar trace carrying an evidence value into a persisted and served trace, and
`ObligationEngine` having no catch — are **not** fixed here. The first needs the disclosure
decision in §10 rather than a code change alone; the second is engine control flow that the next
milestone to touch the engine should change deliberately rather than as a rider on this one.


### M5d — a governance act, and the separate proof an authority registered it

§18's own sentence is what this schema exists to make true, and it is in capitals in the
specification:

> "Local governance workflows and draft resolutions **do not legally incorporate, authorize,
> transfer ownership or dissolve a company.** Maintain supporting document versions, legal approval
> gates and proof of external registration. Preserve prior company records and authority changes
> historically."

That is the governance form of the principle this module already runs on — **this platform's record
is not the world.** `SetCompleteness` says it of a set of facts, provenance says it of one fact, and
here it is said of a decision. The failure mode is a schema where *"the board resolved to distribute
a dividend"* and *"the dividend was lawfully declared"* are the same row, or where a status slides
from `drafted` to `effective` without anybody naming the external act that made it so. It is easy to
miss, because the natural schema — one table with a status enum — reads perfectly well.

#### Two tables, and the local one has no world column

`legal_governance_acts` holds what a body decided here. `legal_governance_act_registrations` holds
what an authority did about it. There is **no `registered_on`, no `authority_id`, no
`authority_reference`, no `certificate_number`, no `gazette_date`, no `effective_from`, no
`takes_effect_from`, no `in_force` and no `status`** on the act. The conflating write is not a
judgement call a reviewer has to catch:

```
UPDATE legal_governance_acts SET registered_on = '2027-01-04';
ERROR:  column "registered_on" of relation "legal_governance_acts" does not exist
```

And `record_state`'s four words — `drafted`, `recorded`, `withdrawn`, `superseded` — **contain no
word for external effect**. Every one describes the record. Adding `effective` means altering a
named CHECK in a migration, which is a reviewable act rather than a line in a service.

The absence of `takes_effect_from` is the subtler one. A resolution operating from 1 January changes
something, and **the thing it changes already carries its own dated effect** — a fact's
`effective_from`, an establishment's `opened_on`, a registration's `effective_from`. A date on the
*act* meaning "when it took effect" is exactly the column a later reader turns into
`effective === true`. `operative_from` and `operative_to` are the instrument's **own term** — how
long a mandate runs, how long a liquidator is appointed — and are named "operative" for that reason.

#### The world half is four facts about an outside party, not a flag

Saying an authority registered something takes a **date**, a **named counterpart**, a **quoted
reference** and an **instrument kind**, all four, or the row is refused. The claim is not *set a
flag*: it is *name the registrar, transcribe their certificate number, and say what the instrument
is*. A drafting workflow, an import, a nightly job and a model pipeline all have nothing to put in
any of them.

`requirement` starts at **`unknown`**, and `not_required` must name an approved rule version or a
written basis. The slide §18 describes needs somebody to assert that no external act was needed;
this makes that assertion impossible to make silently, and makes the default the safe value — a row
created and forgotten blocks rather than waves through.

**Several rows per act, deliberately.** A capital increase in the Gulf routinely meets the
registrar, the licensing authority and sometimes the chamber. One `(authority, date, reference)`
triple could not record that, and many rows is also what makes the ordinary histories recordable:
filed, then registered; refused, then re-filed.

#### The two refusals the sentence actually rests on, and the columns they guard

- **`legal_entities.kind` cannot move from `planned` to `registered`** without a *recorded*, dated,
  unsuperseded `incorporation` act carrying a non-withdrawn registration whose outcome is
  `registered`. **That is the right column, and it was wide open**: `LegalEntity::STATUSES` has no
  `registered` — it is a `kind` value — and `LegalEntityDirectory::writable()` lists `kind`, so one
  PATCH carrying `{"kind":"registered"}` was the whole of what it took for this platform's record to
  say a company legally exists. `scopeRegistered()` is the denominator every compliance count reads.
- **`legal_entities.status` cannot move at all** without a recorded `lifecycle_transition` act whose
  particulars name *this* from-status and *this* to-status; a dissolution additionally needs the
  registration, because a company is not dissolved because a board resolved to dissolve it. R18.1
  asks for an append-only attributed lifecycle log and **the log is this table filtered to that
  kind** — no second events table, and `status` stays the materialised current value, which is §2's
  rule against a parallel system applied to a history.

A *draft* satisfies neither, a *superseded* act satisfies neither, and a *withdrawn* proof satisfies
neither. All three were defects in the design's own first draft and all three are tested.

#### Twenty-five act kinds, every one of them gated

`GovernanceActKind` is shaped like `LegalFactKey::catalogue()` so it is read the same way, and
**unlike `fact_key` it is closed by a database CHECK**. The facts table refuses one for §6's reason —
a jurisdiction can need a fact nobody anticipated, and adding a country must not mean changing code.
That argument does not transfer: the *procedure* for a capital increase differs everywhere, the
*act* is a capital increase everywhere.

**No ungated kind**, including minuting an ordinary board decision. The alternative was considered
and rejected: one ungated kind carrying free-form particulars is a complete substitute for every
gated one, and a dividend run's per-holder amounts recorded under a generic "resolution" would
publish in cleartext to every `legal.view` reader while the identical content under
`dividend_declaration` was masked. The hole closes only by gating everything.

**Sensitivity is declared, not computed.** Deriving it from the fact keys a kind may cause gets
`dividend_declaration` exactly wrong and looks principled doing it — it causes no standing fact, and
its distribution discloses the cap table as surely as the cap table does. Ten of the twenty-five are
protected while causing no fact at all, pinned as a list so that removing one means saying why.

#### What M5d does not do

No HTTP surface and no screens: this is the schema and the catalogue, the way M4a and M4b were the
engine and M4c the surface. No registry yet — the one writer — so nothing but a test writes these
tables today. The individual workflows §18 lists (a dividend run, an M&A, a capital increase's own
steps) fit on this spine without a second table and are later milestones. `register_attestation`
exists as a kind and **the seam M5b cut for a completeness attestation is still not built**: a
recorded fact still cannot claim a register is whole.


## 6. Tests — what was run, and what it said

Everything in this section was executed on this container. Nothing in it is inferred.

### New, written for M1

| Suite | Result |
|---|---|
| `tests/Feature/Legal/LegalEntityIsolationTest.php` — 15 methods, 23 cases | **23 passed, 54 assertions** |
| `tests/Feature/Legal/LegalEntityApiTest.php` — 17 tests | **17 passed, ~102 assertions** |
| `tests/Architecture/LegalSchemaScopeTest.php` — 4 tests | **4 passed** |
| `tests/Architecture/LegalBoundaryTest.php` — 5 tests | **5 passed, 9 assertions** |
| `tests/Feature/Approvals/ApprovalDigestTest.php` — 10 tests | **10 passed** |
| `tests/Feature/Approvals/ApprovalGateTest.php` — 32 tests | **32 passed, 179 assertions** |
| `tests/Architecture/ApprovalContractTest.php` — 8 tests | **8 passed** |
| `tests/Feature/Approvals/ApprovalGateTest.php` — 3 further tests on what a deletion does | **35 passed in total** |
| `tests/Feature/Odoo/ConnectionRetentionTest.php` — 7 further tests on what a connection's removal costs the legal records | **26 passed in total** |

109 test cases in all, every one of them executed.

### New, written for M1b (the source registry)

| Suite | Result |
|---|---|
| `tests/Feature/Legal/SourceDigestTest.php` — 36 cases (22 typography data sets, 8 substance data sets, 6 standalone) | **36 passed, 78 assertions** |
| `tests/Feature/Legal/SourceRegistryTest.php` — 28 tests | **28 passed, 351 assertions** |
| `tests/Feature/Legal/LegalSourceApiTest.php` — 26 tests | **26 passed, 348 assertions** |
| `tests/Feature/Support/RedactorTest.php` — 13 tests | **13 passed, 28 assertions** |
| `tests/Architecture/ModuleBoundaryTest.php` — the map widened to `'Legal' => ['Access', 'Approvals']` | **40 passed, 79 assertions** |

103 further cases, every one of them executed.

**Five findings, each from a test that failed first.** None was a fixture problem:

| Found by | What was actually wrong |
|---|---|
| `LegalSourceApiTest` | Every digest in every V4 audit row read `[redacted]` — see the `Redactor` section above. A trail that cannot say which text was put in force cannot answer the one question §30 asks of it |
| `EagerLoadColumnTest` | `LegalSourceController` eager-loaded `authority:id,name,name_ar,country_code`, and **`legal_authorities` has no `country_code`** — an authority's country comes through its jurisdiction. Postgres answers that select with an error, so `GET sources` and `GET sources/{id}` would have returned 500 **only for sources that actually name an authority**. Every fixture in the API test left `authority_id` null, so Laravel skipped the query and the suite passed. Fixed to `authority:id,jurisdiction_id,name,name_ar`, and `a_source_that_names_a_jurisdiction_and_an_authority_reads_with_both` now exercises it through a request |
| `PlatformRequirementsTest` | `ext-intl` was declared in `composer.json` and absent from `composer.lock`'s platform block, so `composer install` would not have enforced it and `Normalizer::normalize()` would have been a fatal on a host without intl. `composer update --lock` fixed it; the diff is the platform block and the content hash, no package version moved |
| `LegalSourceApiTest` | A trailing right-to-left mark is stripped by Laravel's `TrimStrings` before a controller sees it, so a test written with the mark last proved the middleware rather than the normaliser. The mark now sits inside the sentence |
| `SourceRegistryTest` | `supersedes_id => null` on a row whose `supersedes_id` was already null is no change, so Eloquent sends no UPDATE and the immutability trigger never fired. That case proved nothing until it pointed at a real row |

The first three are the kind of defect that reaches production: a 500 on a code path no fixture
covered, an unenforced extension requirement, and an audit trail quietly losing its evidence. All
three were caught by architecture tests that already existed and were doing exactly their job.

`SourceRegistryTest` needed one piece of plumbing worth knowing about: `RefreshDatabase` wraps each
test in a transaction and PostgreSQL aborts the whole transaction at the first refused statement, so
a test that checks several refusals in a row gets `SQLSTATE[25P02]` for every one after the first.
`SourceRegistryTest::refused()` wraps each attempt in a nested transaction — a savepoint — and rolls
back to it, so each refusal can be read on its own.

### New, written for M1c (the Country Builder's administration)

| Suite | Result |
|---|---|
| `tests/Feature/Legal/JurisdictionRegistryTest.php` — 24 tests | **24 passed, 200 assertions** |
| `tests/Feature/Legal/JurisdictionApiTest.php` — 21 tests | **21 passed, ~163 assertions** |
| `tests/Feature/Legal/JurisdictionRetentionTest.php` — 5 tests | **5 passed, 14 assertions** |
| `tests/Feature/Legal/LegalEntityIsolationTest.php` — 3 further tests on the duplicate-registration check | **26 passed in total** |

53 further cases, every one of them executed.

**Three findings, each from a test that failed first:**

| Found by | What was actually wrong |
|---|---|
| `JurisdictionApiTest` | **`GET jurisdictions/{id}` returned 500 for every jurisdiction that has a parent.** `show()` eager-loaded `parent:id,code,level,name,name_ar,country_code` and then called `lineage()`, which walks `->parent` up the chain. The first step lands on that partial model, and reading the next step needs `parent_id`, which was not selected — so Laravel raised `MissingAttributeException`. The M1b fixtures had no hierarchy, so nothing caught it until a test built a three-deep one. Fixed by selecting `parent_id` in both eager loads |
| `CurrencyMembershipTest` (an existing guard) | The controller wrote `'size:3'` for `currency_code`, and MCC-10's rule is that any request taking a currency must check it **exists** in the mirror's `currencies` table, not just that it is three letters. The rule is right and was not weakened. The controller's rule was a duplicate of one `JurisdictionRegistry` already owns, and is now a length bound alone, with the registry stating the shape — the same division this controller already used for `code` and `level`. Why the registry checks shape and not membership is a decision, recorded in §8 |
| `JurisdictionRegistryTest` | A `static` cache for the fixture user survived between tests while `RefreshDatabase` emptied the table, so every `created_by` after the first test was a foreign key to a row that no longer existed. An instance property is per-test |

The first is the kind that reaches production: a 500 on the single most-used read of a new feature,
invisible to a suite whose fixtures were all one level deep.

### New, written for M1d (closing M1)

| Suite | Result |
|---|---|
| `tests/Architecture/LegalEntityScopeOptOutTest.php` — 8 tests | **8 passed, 35 assertions** |
| `tests/Feature/Legal/LegalEntityApiTest.php` — 1 further test on the note beside a masked fact | **18 passed, 119 assertions** in total |

**One finding, and it is a disclosure:**

| Found by | What was actually wrong |
|---|---|
| `LegalEntityApiTest::the_note_beside_a_masked_fact_is_masked_with_it` | **`presentFact()` masked `value` and published `source_note`.** A source note is free text a person types beside the fact, and the natural thing to type beside a shareholding is where it was read and whose it is — so a reader without `legal.view_sensitive_parties` received the protected name one field below a visibly bulleted `value`. §5's masking and §29's "prevent cross-company disclosure" were both defeated by the field next door, on a payload that looked masked. Fixed: the note is masked with the value, and `source_note_masked` is published so a screen can tell "there is no note" from "there is a note you may not read" |

The test was written to fail first and did, on the exact assertion. It is the shape worth noting for
the rest of V4: the gate was correct, the permission was correct, the test that existed was correct —
and the disclosure was in a field nobody had classified, because nothing in the design *asks* that
question of a new field. §9 records that the field list is the control.

### New, written for M2a (the rule engine and the country packs)

| Suite | Result |
|---|---|
| `tests/Feature/Legal/RuleInputsTest.php` — 43 tests | **43 passed, 88 assertions** |
| `tests/Feature/Legal/RuleExpressionTest.php` — 28 tests | **28 passed, 54 assertions** |
| `tests/Feature/Legal/RuleEvaluatorTest.php` — 34 tests | **34 passed, 78 assertions** |
| `tests/Feature/Legal/RuleOutcomeTest.php` — 28 tests | **28 passed, 45 assertions** |
| `tests/Feature/Legal/CountryPackSchemaTest.php` — 19 tests | **19 passed, 61 assertions** |
| `tests/Architecture/LegalBoundaryTest.php` — the public-knowledge guard widened from 2 tables to 9 | **1 passed, 18 assertions** |
| `tests/Feature/Legal/JurisdictionRetentionTest.php` — re-run after `country_packs` joined the knowledge tables | **5 passed, 14 assertions** |

**The negative check.** The Kleene branch in `RuleEvaluator::runBranch()` was replaced with boolean
logic — unknown treated as not-holding, which is the "simplification" a future reader is most likely
to make — and the suite failed **six** tests: both truth tables' unknown rows, the missing-evidence
case and the end-to-end rule. The file was restored from a copy and re-verified at 34 passed. §9's
"no implicit conversion of unknown to not applicable" is therefore asserted, not asserted-about.

**Five defects these tests found, all in the tests themselves, and one in the code:**

| Found by | What was actually wrong |
|---|---|
| `pint --test` | **A docblock ended in the middle of a sentence.** `RuleVerdict`'s comment wrote the path `lang/*/legal.php`, whose `*/` closes the comment — and `php -l` reported the file clean, because what followed happened to parse. Only pint called it a parse error. Both language files are now named in full |
| `RuleOutcomeTest::an_applicability_rule_may_not_smuggle_a_figure` | **A field a kind does not have was also told it needed a unit.** `problemsWithCombination()` read the raw outcome, so a stray `rate` on an applicability rule produced two complaints, the second about a field that does not exist there. Now scoped to the kind's declared fields — a change to `RuleOutcome`, not to the test |
| `RuleExpressionTest::every_operator_validates_on_its_own` | The drift guard compares key order against `RuleExpression::OPERATORS`; the cases were listed in a different order. Reordered, so adding an operator without a case still fails |
| `CountryPackSchemaTest` (three at once) | A savepoint rolls back fixtures created inside it, so an `approvals` row made within `refused()` was gone by the next statement; the unique index is named `legal_rules_key_unique`, not for its columns; and M1b's undeletable trigger refuses an accepted text **before** the citation's foreign key is reached — the test now asserts both layers, the foreign key on a draft text M1b would have released |
| `LegalBoundaryTest::every_fact_key_in_the_codebase_is_declared` | `RuleInputsTest` needed an **undeclared** fact key to prove one is refused, written as the literal that guard greps for. Rather than exempt the file — which would put a hole in a guard that exists to catch typos — the key is assembled at run time and the test asserts `LegalFactKey::exists()` is false for it, so it fails loudly if anybody ever declares it |

### New, written for M2b (the registries, the HTTP surface and coverage)

| Suite | Result |
|---|---|
| `tests/Feature/Legal/CountryPackRegistryTest.php` — 21 tests | **21 passed, 261 assertions** |
| `tests/Feature/Legal/LegalRuleRegistryTest.php` — 26 tests | **26 passed, 346 assertions** |
| `tests/Architecture/CoverageIsDerivedTest.php` — 5 tests | **5 passed, 57 assertions** |
| `tests/Feature/Legal/CountryPackApiTest.php` — 13 tests | **13 passed, 144 assertions** |
| `tests/Feature/Legal/LegalRuleApiTest.php` — 15 tests | **15 passed, 176 assertions** |

**Three negative checks, each run by breaking the thing and watching the suite notice.**

| What was broken | What happened |
|---|---|
| The `cites_no_accepted_text` guard in `LegalRuleRegistry::activationProblemsWith()` was short-circuited | `LegalRuleRegistryTest::a_rule_cannot_be_activated_without_citing_an_accepted_text` failed. The database trigger `legal_rule_versions_cites_its_source` is the second layer and `CountryPackSchemaTest` already drives it directly, so no duplicate was added |
| A third writer of `coverage_status` was planted in `JurisdictionRegistry`, then a caller-supplied one (`$row->update(['coverage_status' => $request->input(...)])`) in `CountryPackController` | `CoverageIsDerivedTest` failed both times and named the offending line verbatim. The second is the exact shape the test exists for, and it is caught in the HTTP layer where the risk actually lives |
| `reauth` was removed from `packs.versions.publish` and `packs.rules.versions.activate` | Both reauth tests failed. Written with real bearer tokens rather than `actingAs()`, for the reason trap 1 records: `Reauthentication::isFresh(null)` is `true`, so an `actingAs()` version would have passed either way |

**Four defects these tests found — two in the tests, one in the code, one in the prose:**

| Found by | What was actually wrong |
|---|---|
| `OpenApiDocumentTest` (via `premier:openapi`'s exit code) | **24 routes shipped with no description, and `premier:openapi --check` said the document was up to date.** `--check` compares the committed file to a freshly generated one, and a route with no entry in `GenerateOpenApi::DESCRIPTIONS` still generates — so only the *generate* path exits 1. All 24 descriptions written. Recorded as trap 9 |
| `OpenApiResponseContractTest` | **Two statuses the server really sends were invisible to the document.** `storeVersion()` and `propose()` delegated their response to a shared private method, so the static scan — which reads the controller method a route points at — found no `201` literal. Fixed in the controller, not the test: both methods now build their own response and the helper hands back the row. Recorded as trap 10 |
| `CoverageIsDerivedTest`, as first written | **The guard netted eager-load select lists, which cannot write.** An allowlist of `with(['jurisdiction:id,...,coverage_status'])` strings would churn on every column added to a select while catching nothing. Narrowed to the assignment shape — how every write in this codebase is spelled — which both shrank the list and made each entry verifiable by what it assigns |
| `CoverageIsDerivedTest`, once it passed | **Two prose claims in `CountryPackRegistry` were false.** Its docblock said the test "fails the build if a second writer appears" and `refreshCoverage()` called itself "the only writer in the codebase" — but the `unknown` stamped at creation *is* a second writer. Both corrected to say two, and to name the other |
| `CountryPackApiTest::the_full_round_trip_moves_the_countrys_coverage` | **My assertion was wrong, not the code.** I expected coverage to stay `unknown` until publication; marking a version `reviewed` legitimately moves it to `reviewed`, which is a true and distinct statement from both "unknown" and "in force". The test now asserts the whole progression — unknown, reviewed, active, unknown again after withdrawal — which is a stronger claim than the one it replaced |

### New, written for M2c (the read-only fetcher and change monitoring)

| Suite | Result |
|---|---|
| `tests/Feature/Legal/SourceFetcherTest.php` — 18 tests | **18 passed, 180 assertions** |
| `tests/Feature/Legal/LegalSourceMonitoringTest.php` — 21 tests | **21 passed, 239 assertions** (first run) |
| `tests/Feature/Legal/LegalSourceApiTest.php` — 5 added, 31 total | **31 passed, 412 assertions** |

The fetcher's tests bind a fake `HostResolver` in the container throughout, and the reason is not
convenience. A test cannot resolve a host it invented: `tax.example.gov` has no A record, so against
the real resolver every case would come back `host_does_not_resolve` and nothing after that check
would ever run — the private-range refusal, the case the control exists for, could not be driven at
all. With the resolver replaced, pointing a name at `127.0.0.1` or `169.254.169.254` is how you find
out whether the check fires, rather than reading the code and assuming.

**Five negative checks, each run by breaking the thing and watching the suite notice.**

| What was broken | What happened |
|---|---|
| The private-range refusal in `SourceFetcher::problemWith()` was short-circuited (`if (false && ! $this->isPublic(...))`) | **2 failed.** `a_name_pointing_inside_is_refused_and_this_is_the_one_ssrf_is_about` and `one_private_address_among_public_ones_refuses_the_whole_host` both broke |
| The unknown was collapsed into a no (`$changed = $comparedTo?->normalised_digest !== $normalisedDigest`, so a missing version reads as "changed") | **4 failed**, and two of them with a `QueryException`: `legal_source_checks_change_is_answerable` refused the row before any assertion ran. The three-valued rule is enforced twice, and the database layer is the one that fired first |
| The `withdrawn` guard in `recordCheck()` was removed | **1 failed.** `a_withdrawn_publication_is_not_talked_back_into_health_by_a_200` |
| The `isStale()` branch in `recordCheck()` was removed | **1 failed.** `a_source_that_has_not_answered_inside_its_window_reads_stale_before_it_reads_unreachable` — which is the branch that did not exist before M2c, so this is the guard proving the fix as well as the test |
| `permission:legal.manage_jurisdictions` was lifted off `sources.checks.reviewed` | **1 failed.** `acknowledging_a_difference_needs_the_curators_permission_and_is_not_an_acceptance` |

**Three defects these tests found — one a false pass, one a false claim, two wrong expectations:**

| Found by | What was actually wrong |
|---|---|
| `SourceFetcherTest`, on its first run | **`Http::fake()` merges its stubs instead of replacing them, and the first match wins.** Two tests looped with the same `'*'` key expecting each call to install a new stub. One failed loudly (asserting 404 is 410); the other — `a_document_too_large_to_be_a_statute_is_refused_on_either_measure` — **passed while testing the declared-length branch twice and the actual-length branch never**. A false pass that reads as two cases. Both rewritten with one `Http::fake()` and a path per case, and the reason written into both test bodies so the next person does not re-make it |
| `SourceFetcherTest`, same run | **A claim about `Redactor` that `Redactor` does not make.** The fetcher's comment and the test both said the exception message was redacted because "it can carry the URL". `Redactor::string()` strips credentials — `Bearer …`, `sk-…`, long hex, `password=…`, and credentials inside a URL's authority — and does not strip a plain URL, which is not a secret here: it is a column on the same source and the check row stores it again. The comment now says what the redaction is for, and the test asserts it: a proxy password and a bearer token are gone, the host is still there, and the test name no longer promises otherwise |
| `LegalSourceApiTest`, two assertions | **Both wrong expectations of mine, not code faults.** The history endpoint was asserted to report `healthy`, but the test's own helper writes a check row directly and only `recordFetch()` moves the health columns — so `not_monitored` beside a `fetched` row is what proves the meta block reads the source rather than reconstructing a state. And "acknowledging put nothing in force" was asserted as *no version rows at all*, when the helper has to create a draft for the check to name; narrowed to no **accepted** version, which is the claim that was meant |

### Existing, re-run to prove nothing regressed

| Command | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test --filter='Architecture'` | **217 passed, 5,303 assertions** |
| `php artisan test --filter='PermissionCatalogueTest\|NarrowedGrantTest\|EffectivePermissionTest'` | 30 passed |
| `php artisan premier:openapi --check` | up to date |
| `php artisan premier:metrics-doc --check` | matches the registries |
| `php artisan premier:ai-corpus --check` | matches, 303 cases, version `427babef7d698111` |
| `php artisan migrate` then `migrate:rollback --step=3` then `migrate` | reversible and re-appliable |
| `npm test` (web) | 503 passed, 0 failed |
| `npm run build` (web) | green |
| `flutter test` | 1,338 passed |
| `php artisan test` (whole backend suite, run alone, 483.96s) | **4,379 passed, 2 skipped, 0 failed (46,882 assertions)** |

Three of the four failures the first clean full-suite run reported were real and are fixed; the
fourth was a wrong expectation in a test written this session. In order:

| What failed | What it actually was |
|---|---|
| 15 × `LegalEntityApiTest` — `ReflectionException: Class "App\Domain\Legal\LegalEntityContext" does not exist` | The namespace move rewrote only *fully-qualified* references. `LegalEntityDirectory` named the class unqualified and had been relying on same-namespace resolution. Fixed with the import. One verification subagent had reported exactly this and it was wrongly dismissed as concurrency noise — **the agent was right** |
| `ConnectionRetentionTest::the_table_list_covers_every_table_keyed_by_a_connection` | A real gap: `legal_entity_companies` carries `odoo_connection_id` and was in none of the lists. Fixed with the fourth list, above |
| `OpenApiDocumentTest::every_route_carries_a_written_description` | The nine legal routes had no prose. Written, and `premier:openapi` regenerated |
| 3 × new `ConnectionRetentionTest` cases | Wrong expectations of mine: `seedCompanies()` mirrors two companies and `companies` is itself a mirror table, so `mirror_total` is never 0 and `holdsData()` is never false while a link exists. Corrected, and the honest consequence recorded: `holdsLegalIdentity()` is a backstop that cannot decide a refusal on its own today |

### Two real isolation bugs these tests found

Both were found by a test, not by reading the code, and both are fixed with the test that found
them kept in place.

1. **`LegalEntityContext::connectionIds()` leaked the other Odoo account.** It derived connections
   from the *entity*, so a reader holding one of two linked companies was handed both accounts —
   re-opening exactly the cross-account exposure V3 closed. Fixed by intersecting with
   `CompanyContext::connectionIds()`. The distinction the fix records: what a record's provenance
   *is*, and what a reader may *cite*, are two different questions.
2. **A proposed link made its entity vanish.** The default-scope subquery excluded entities with
   any *live* link, and a proposed link counts as live, so an entity whose first link had just been
   proposed fell into neither branch of the union and became unreachable — including to the person
   who had to verify it. Fixed by narrowing the join to `verified` alone.

A third defect was found in the tests themselves: `LegalBoundaryTest::OUTSIDE_THE_CENTRE` listed six
tax route names that do not exist, and the test passed anyway because `tax` was not in the vocabulary
it searched. The list was replaced with the four real names and a test was added —
`every_exemption_names_a_route_that_exists` — so the list cannot rot again.

### New, written for M3a (obligations and the applicability engine)

| Suite | Result |
|---|---|
| `tests/Feature/Legal/FactEvidenceTest.php` — 17 tests | **17 passed, 54 assertions** (first run: 16 passed, 1 failed — the fixture wrote a `verified` fact naming nobody and `legal_entity_facts_verified_is_attributed` refused it, correctly) |
| `tests/Feature/Legal/ObligationEngineTest.php` — 33 tests | **33 passed, 752 assertions** (first run: 19 passed, 4 failed — one real idempotency defect and three fixture faults, all listed below) |
| `tests/Architecture/LegalEntityScopeOptOutTest.php` — 5 new tests, 13 in all | **13 passed, 56 assertions** |
| `tests/Feature/Legal/JurisdictionRetentionTest.php` — the pinned delete-rule map gained one line | passed within the architecture run |
| `tests/Feature/Legal/LegalEntityIsolationTest.php` — both new scoped models added to its data set, 30 tests in all | **30 passed, 69 assertions** (was 23; the first full-suite run failed here, because `LegalObligation` and `LegalObligationEvidence` carried `LegalEntityScoped` and were not in the data set — the guard working as intended) |

Fifty new feature test cases and five new architecture tests — fifty-five in all. The architecture
suite went from 245 to **250 passed (5,704 assertions)**.
The full backend suite, run alone after the isolation-test fix: **4,879 passed, 2 skipped, 0 failed
(50,936 assertions, 810.72s)** — up from 4,820 at M2c.

**Fourteen negative checks, each run by breaking one guard and confirming a test named it:**

| Guard broken | Result |
|---|---|
| `unknown` collapsed into `not_applicable` in `statusFor()` | **2 failed** |
| The freeze on a filed obligation removed from the registry | **1 failed** |
| The engine allowed to call an applicable duty `compliant` | **1 failed** |
| `real()` removed, so synthetic packs became real law | **1 failed** |
| An unrecorded fact answered with a zero | **3 failed** |
| `authoritative()` removed, so AI proposals could answer a rule | **1 failed** |
| A missing `fiscal_period` fact assumed to be January | **1 failed** |
| A reviewer's status overwritten by the nightly run | **1 failed** |
| Several rows in force collapsed to an arbitrary one | **1 failed** |
| The engine removed from the `runUnscoped` allowlist | **1 failed** |
| Planned entities admitted by the scan | **1 failed** |
| A failed `--entity` lookup reported as exit 0 | **1 failed** |
| The job's unique lock stopped naming its entity | **1 failed** |
| The job's own planned-entity guard removed | **passed — a real coverage gap**, closed by `the_job_refuses_a_planned_entity_even_when_something_queued_one`, after which the same break fails |

That last row is why the negative checks are worth the time: the command filtered planned entities and
the job's own guard was covered by nothing, so a job dispatched directly — or queued before an entity's
kind changed — would have recorded an obligation against a company nobody has formed.

**Four defects found and fixed during M3a, three of them by the tests:**

1. **Every nightly run rewrote every obligation.** `ObligationRegistry::sameValue()` compared
   `applicability_reason` by `json_encode`, and PostgreSQL's `jsonb` does not preserve key order — it
   stores keys sorted. Identical data came back rearranged, so the comparison always differed,
   `refreshed` was reported every run and `updated_at` and `determined_at` meant nothing. M3's
   "scheduled evaluations are idempotent" would have been false in the one way nobody would notice.
   Both sides are now canonicalised recursively with `ksort` before comparison —
   `ksort` rather than `sort` so a list keeps the order it was built in. Found by
   `running_the_engine_again_changes_nothing` on its first run, and diagnosed by printing the column
   the registry thought had changed.
2. **`premier:evaluate-obligations` queued planned entities.** `LegalEntity::live()` filters on
   *status* — not dissolved, not an unfinished draft — and says nothing about *kind*, so a planned
   entity whose status is `active` passed it, while the command's own docblock said `live()` excluded
   them. Now `registered()` **and** `live()`, with the docblock saying why neither is enough alone.
   Found by `the_scan_queues_one_job_for_each_entity_the_law_applies_to`.
3. **`LegalEntityContext::runUnscoped()` cited a test that did not exist.** Its docblock promised
   every caller was listed in `LegalHttpScopeTest`. No such file was ever written, so a reader
   checking the promise would have found nothing and concluded the lift was guarded. It is guarded
   now, and a test asserts the docblock names a test that exists.
4. **Pint imported a test class into production code.** Writing the guard's name as `{@see ...}`
   made it resolvable, and `fully_qualified_strict_types` turned it into
   `use Tests\Architecture\LegalEntityScopeOptOutTest;` inside `app/Domain/Access`. Caught by
   reading the formatter's diff rather than by a test; the reference is in backticks now, with the
   reason written beside it.

**Three fixture faults, fixed in the tests rather than worked around in the code:**

- A `verified` fact naming nobody: the database refused it, and rightly — "somebody checked this"
  with no somebody is the claim §7's provenance exists to prevent. The fixture now attributes it.
- An expectation that two entities' ids would come back in the order the test created them, when the
  helpers create them in the other order. Both sides are sorted now.
- A test that amended an **active** rule version's dates to put it out of force.
  `premier_rule_version_is_immutable` refused, which is the whole point of freezing an active
  version, so the fixture sets the date at creation instead.

One more trap worth recording, found while tidying: removing an apparently redundant
`$this->entity() instanceof LegalEntity ? ... : ...` from a fixture broke the suite, because the
discarded call was what created `$this->reader`, read on the next line. The dependency is explicit
now, on its own line, with a comment saying why.

### New, written for M3b step 1 (deadlines)

| Suite | Result |
|---|---|
| `tests/Feature/Legal/DeadlineResolverTest.php` — 27 tests | **27 passed, 689 assertions** |
| `tests/Architecture` and `tests/Feature/Legal` together, after the change | **786 passed, 10,262 assertions** |

**Eleven negative checks. Nine failed the right test, one was inconclusive, and one passed — which
was the useful one:**

| Guard broken | Result |
|---|---|
| A missing timezone defaulted to UTC | **1 failed** |
| The dating rule's outcome taken whatever its verdict | **2 failed** |
| `addMonthsNoOverflow` replaced with `addMonths` | **1 failed** |
| The offsets applied in the opposite order | **12 failed** |
| A generic Friday-to-Sunday shift applied | **2 failed** |
| The registry's dating-key check removed | **2 failed** |
| Several registrations collapsed to the earliest | **1 failed** |
| Every kind of obligation given a deadline, not just filings | **1 failed** |
| The date stopped naming its rule version | **13 failed** — the CHECK refuses every date without one |
| The CHECK removed from the migration file | **passed — inconclusive**: `RefreshDatabase` reuses the already-migrated schema, so editing the migration changes nothing for a test run. Re-done by dropping the constraint inside the test's own transaction |
| The constraint dropped inside the test transaction | **passed — a real defect**, see below. After the fix, the same break **fails** |

**The defect that negative check found was in the test helper, not the code.** The first draft of
`assertRefused()` called `self::fail()` inside its own `try`. PHPUnit's failure is a `Throwable`, so
the `catch (\Throwable $e)` caught it and then asserted that `$e->getMessage()` — which reads
"Expected legal_obligations_due_date_names_its_rule to refuse this" — contains
`legal_obligations_due_date_names_its_rule`. It always does. **Both database-refusal tests passed
with the constraint dropped.** The helper now records the message and raises the failure after the
catch. `ObligationEngineTest::refused()`, written for M3a, returns the message instead of failing
inside the `try` and never had the fault — checked rather than assumed.

### New, written for M3b step 2 (the obligation surface)

| Suite | Result |
|---|---|
| `tests/Feature/Legal/LegalObligationApiTest.php` — 21 tests | **21 passed, 122 assertions** |
| `tests/Architecture/OpenApiResponseContractTest.php` — re-run | **7 passed**, after it caught the evidence route answering 201 where the document declared 200 |
| `tests/Architecture` and `tests/Feature/Legal` together | **807 passed, 10,400 assertions** |
| The full backend suite, run alone | **4,927 passed, 2 skipped, 0 failed (51,798 assertions, 970.85s)** — up from 4,906 at step 1 |

**Six negative checks, each failing the right test:**

| Guard broken | Result |
|---|---|
| An `unknown` applicability rendered as `-` | **1 failed** |
| The deadline's absence reason dropped from the presenter | **1 failed** |
| The entity scope lifted on the list | **1 failed** |
| `markCompliant` no longer requiring evidence | **1 failed** |
| Closing also setting a compliant status | **1 failed** |
| A write reaching an obligation outside the reader's scope | **1 failed** |

**One defect the tests found, and it was in the new code.** `markCompliant()` required
`determined_rule_version_id`, which a manual obligation does not have by definition — so a
hand-recorded obligation could never be marked compliant, and the API was stricter than
`legal_obligations_compliant_rests_on_a_rule`, which accepts a manual origin and its stated
provenance instead. Corrected to mirror the constraint.

**The contract test earned its keep.** `premier:openapi` derived 200 for the evidence route while the
controller answers 201; `OpenApiResponseContractTest` reads the literal statuses out of the
controller method and named the mismatch. Declared, regenerated, green.

### New, written for M3b step 3 (the task half of the workflow primitive)

`tests/Feature/Legal/TaskBoardTest.php` — **44 tests, 158 assertions**, all passing. Grouped as the
file is:

- **Six on the statutory date not being here**, which is the point of the step. That the columns do
  not exist; that the date is read through the subject; that **moving the obligation's deadline moves
  what the task reports, with nothing touching the task**; that a target past the deadline is reported
  rather than refused; that a target on or before it is not a miss; and that a subject with no date
  says `the_subject_states_no_date` rather than reading as today.
- **Two on the absence naming itself** — out of reach distinguished from undated, and a subjectless
  task distinguished from both.
- **Seven on opening a task**: idempotent per subject and kind; a second kind is a second task; a
  settled task does not stand in the way of fresh work; the nightly run opens one task though it can
  see none; unknown kind, blank title and an unscoped subject each refused by name.
- **One on the scope being taken from the subject and not the caller**, which is the premise both the
  lift and the derived jurisdiction rest on.
- **Three on who can see a task**: invisible to a reader of another legal entity; nothing at all for a
  reader entitled to no entity; and the fail-closed default proved directly — an unresolved context
  sees zero, and a deliberate `runUnscoped` sees everything.
- **Eleven on assignment, state and progress**, including that finishing records the person, the
  moment and a hundred per cent; that moving out of blocked clears the reason; and that progress on a
  live task is capped below complete.
- **Fourteen on what the database refuses on its own**, reaching past `TaskBoard` with raw inserts:
  all thirteen CHECK constraints by name, the partial unique index refusing a duplicate live task, the
  index letting a settled task be followed by a new one, and the index's predicate pinned from
  `pg_indexes`.

`tests/Feature/Legal/JurisdictionRetentionTest.php` gained one pinned delete rule
(`tasks.jurisdiction_id -> jurisdictions` → `SET NULL`) and `tasks` in the table list its first
assertion compares against `information_schema`.

**Twelve negative checks, eleven correct and one inconclusive.** Each break made a specific test fail:
the statutory date frozen at open time (5 failed); out-of-reach reported as simply undated; a
subjectless task not distinguished; the idempotency lookup left scoped; the scope not derived from the
subject (27 failed); an unknown subject defaulting to `global`; a blank title not refused; done not
reaching 100%; live progress not capped; a stale blocked reason kept; settled tasks reopenable; done
without a person not refused; the unique index dropped; and the index rebuilt without its predicate.

**The inconclusive one is recorded as inconclusive.** Removing the `$entityIds !== []` condition from
`TaskScope` left all 43 tests passing at the time. That is not a gap in the tests — it is because this
query builder compiles `whereIn('legal_entity_id', [])` to `0 = 1`, so the branch matches nothing
either way, which `DB::table('tasks')->whereIn('legal_entity_id', [])->toRawSql()` confirms directly.
The condition is defensive rather than load-bearing, and `TaskScope`'s docblock now says so instead of
repeating `ApprovalScope`'s claim that the unconditional form would match everything.

**One real gap the negative checks found, since closed.** The first run of "idempotency lookup left
scoped" left all 43 tests passing, because every test resolved a reader who could see the task and so
never exercised the scheduled-run path the lift exists for.
`the_nightly_run_opens_one_task_even_though_it_can_see_none` was written for it; with that test in
place the same break fails, as it should.

### New, written for M3b step 4 (the Control Tower and the task surface)

| File | Tests | What it holds |
|---|---|---|
| `tests/Feature/Legal/ControlTowerTest.php` | 21 | §4's rule from every side: no coverage is unknown and emphatically not a hundred per cent; a hand-recorded obligation does not make an unresearched country covered; coverage-but-nothing-evaluated says which of the two it is; a reader entitled to nothing gets unknown rather than an error or a clean bill; a complete score is exact and publishes its denominator; an undecided applicability makes it an estimate; partial coverage names what it left out; the score is one ratio and not a blend of weighted sub-scores; a confirmed breach stays visible whatever the score says; a risk is not a breach; overdue counts only what is applicable, dated, past and unmet; an undated obligation is neither overdue nor due soon; the unmeasurable figures say so rather than returning zero; the money figures are withheld by name without the permission; the permission answer wins over the measurement state; coverage is a ratio of the jurisdictions *in scope*; the uncovered ones are named so a reader can act on them; another company's obligations are not in this reader's figures; and three route tests over the same ground |
| `tests/Feature/Legal/LegalTaskApiTest.php` | 22 | The four routes: opening a task on an obligation and never with a due date; the board's filters; state, progress and target in one request; assignment; isolation between companies; and that the presenter emits `deadline_absence` beside `statutory_due_on` |
| `tests/Architecture/ControlTowerIsDerivedTest.php` | 4 | No table stores a legal compliance figure, nothing in the codebase assigns one, the one file that names them writes nothing at all (seven write verbs, checked), and the Tower still publishes the figures this test is about — so the test cannot pass by the figures having quietly disappeared |

`CoverageIsDerivedTest` gained one declaration: the Control Tower reads `jurisdictions.coverage_status`
and hands it back beside each uncovered country, declared `echoes` with its reason. The declaration is
pinned in both directions — a negative check confirmed that an actual assignment in that file is still
caught, and that removing the echo breaks the `times` count rather than passing quietly.

**Negative checks — twelve breaks, twelve caught.** The score computed with no coverage at all (4
tests failed); a partial score presented as complete (2); the breach figure removed (3); unmeasured
money reported as zero (18); the exposure permission not checked on the route (1); the permission
branch removed from `money()` (3); coverage counted over every country known rather than those in
scope (1); overdue counting obligations of unknown applicability (1); `deadline_absence` dropped from
the presenter (2); assignment attributed to the assignee rather than the assigner (1); an assignment to
`coverage_status` added inside `ControlTower` (1); and the declared echo removed (1).

**Three of those breaks first came back green and were wrong, not the tests.** Each had been written
against text that is not in the file — `$user?->hasPermission` where the code says
`$request->user()?->hasPermission`, `LegalObligation::APPLICABILITY_YES` where it says `'yes'`, and
`$task->assigned_by =` where the assignment is inside a `forceFill` array. A replacement that matches
nothing changes nothing and the suite passes for the most boring possible reason. Re-run against the
real lines, all three failed the right test. Recorded here because a green negative check is the one
result that is indistinguishable from a weak test until you check which it is.

### New, written for M3b step 5a (the navigation shell)

Executed: `npm test` — **504 passed, 0 failed** (503 before; the web suite gains one test and several
existing assertions).

| Test | What it holds |
|---|---|
| `LegalBoundaryTest::the_migrated_tax_routes_keep_their_own_gate` | The four tax routes still carry exactly `permission:finance.view` + `permission:finance.view_tax` (reads) and `permission:admin.manage_settings` (writes). Negative checks: re-gating them behind `legal.view`, and removing the gate entirely — **each failed this test** |
| `layout.test.mjs::the tax settings screen is reachable` | Rewritten for the migration: tax lives at `/legal/tax`, `/admin/tax` redirects there, exactly **one** sidebar entry points into the centre, no navigation item points at `/admin/tax`, and each module's declared permissions match what its route requires |
| `router.test.mjs::every redirect lands on a route that exists and declares its own requirement` | **New.** A redirect may not point at a missing route, nor at one with no permission of its own — which is how a compatibility redirect becomes an authorization hole |
| `router.test.mjs::every admin route sits under the admin section` | Widened to exclude redirect rows, which carry no `meta` |
| `i18n` parity (`en` vs `ar`) | The whole `legal` block, including the three score sentences, exists in both languages with no blank value |

Two defects this round's own tests caught, both before any commit:

1. **Two destinations for one subject.** The new sidebar entry went in before the old `/admin/tax`
   item came out, so for one revision the menu offered tax in two places — precisely what §35
   forbids. `layout.test.mjs`'s "exactly one" assertion failed and named it.
2. **A sentence with a figure in it was forced left-to-right.** The score's explanatory lines were
   built by concatenating translated fragments around `.num` spans in template order, which in Arabic
   puts the fragments in the wrong order on screen. The fix was whole-sentence keys with
   `{counted}` / `{total}` / `{n}` placeholders, `isolateFigures()` to wrap each figure in
   U+2066/U+2069, and `.figures` (tabular only) rather than `.num` (tabular plus a direction
   override, which is for a bare figure and wrong inside a sentence).

**Rendered and looked at**, per the `premier-ui-excellence` gate, at `/legal`: Arabic light, English
light, Arabic dark, English dark, and a phone viewport in Arabic. No console errors in any of the
five. The two §4 notes render in the reader's own language, which required a second fixture: the
server composes those sentences per request locale, so a single frozen fixture would have shown
Arabic prose on the English screen.

### New, written for M3b steps 5b and 5c (the handset's navigation and Control Tower)

Executed: `flutter test` — **+1371 ~1, all passed** (1,360 before); `dart analyze` clean. No
backend or web file changed, so neither suite was re-run and neither number moved.

| Test | What it holds |
|---|---|
| `legal_control_tower_test.dart` (10, new) | §4's rule, from both sides. An uncovered tenant reads **Unknown** and **no percentage of any size** stands where the score is; a measured score carries its denominator and both exclusions; an estimate carries the basis the server gave it; the four groups are drawn; **the six unmeasured figures are named rather than dropped or zeroed**; an uncovered jurisdiction is named and said to be excluded; a tenant with no legal entity gets a different screen rather than an empty score; the request carries no period, currency or tax basis; and the whole of it in Arabic, including that the denominator is one sentence with its figures isolated |
| `navigation_test.dart` (+1, amended) | The centre is one entry in the menu, reachable, and **absent without `legal.view`** |

**Four negative checks, four caught:** printing the score without its state deciding first,
dropping the six unmeasured figures, removing the no-entity branch, and leaving the denominator's
figures unisolated for the bidirectional pass.

**One guard caught a real mistake before any test did.** `money_precision_test.dart` forbids a
widget stating how many decimals a currency has, and the score was being formatted by hand with
`decimals: 2`. A percentage is not money and its precision is a presentation choice — the guard
allows a literal where the call says `percent: true`, which is the house widget's way of drawing
one. Hand-formatting was the wrong thing for a second reason it did not have to catch: `MoneyText`
also isolates the figure, so the sign cannot travel to the far end of an Arabic line.

**Rendered and looked at** in all four corners — Arabic light, Arabic dark, English light, English
dark — through `test/screen_shots.dart`, which is deliberately not a `*_test.dart` file: it asserts
nothing and writes pictures, because a rendering that differs by a pixel between machines is not a
defect.

### New, written for M4a (the tax position)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,101 passed, 2 skipped, 0 failed** — 52,702 assertions, 774.87s |
| `npm test` | **504 passed, 0 failed** |
| `flutter test` | **+1371 ~1, all passed** |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,087 → 5,101. Fourteen new tests, none removed, none weakened. No route and no screen
changed, so `docs/openapi.json` did not move; the two new `Unavailable` reasons are why the web and
handset suites were re-run.

| Test | What it holds |
|---|---|
| `TaxPositionTest` (14, new) | The recorded tax is `invoice_taxes` and nothing else; a credit note reduces what was collected; a draft or a removed row is not a recorded tax; **a company linked but not verified is excluded and the exclusion is counted**; one approved rate gives an estimate that names the version it came from; **with no approved rate there is no estimate and the record stands alone**; **several approved rates give no estimate rather than a chosen one**; a rule version that is not active states no rate; a rule that takes effect after the period states no rate for it; a rate that is not a percentage is not applied to money; the difference is the estimate less the record; **with no estimate the difference is unavailable and not the whole record**; the net needs both sides too; and an entity with no declared currency whose companies disagree adds nothing |

**Five negative checks, five caught:** falling back to the rate the business has been charged when
no rule states one; picking the first of several approved rates; defaulting the difference to the
recorded figure where there is nothing to compare it with; returning the difference `ok` rather
than `estimated`; and counting a proposed company link as a verified one.

**The fixture had to be built the long way, and that is the finding.** Three attempts to write an
approved rule directly were each refused by the schema — `kind`/`is_sandbox` are not the columns
(`level`/`test_only` are), and `country_pack_versions_active_is_approved` rejects an active version
nobody approved. A fourth, recording every rule before publishing the pack version, was refused by
`pack_version_is_already_published`. The trait now drives the real registries end to end — record,
review, cite, request, and a **second** person decides — because a test that can fabricate an
approved rule is testing a state the product cannot reach.

**Two architecture tests failed and both were right.** `ModuleBoundaryTest` and
`FinancialEngineTest` rejected `Domain/Legal/Tax` for importing `Money` and for aggregating it
outside the engine's list. Fixed in the order those tests exist to enforce: `ARCHITECTURE.md` §2
first, the test second, so the table stays a description of the tree rather than a record of what
the tests were made to accept.

### New, written for M4b (the rate decision)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,131 passed, 2 skipped, 0 failed** — 53,038 assertions, 814.71s |
| `npm test` | **504 passed, 0 failed** |
| `flutter test` | **+1371 ~1, all passed** |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,101 → 5,131. Thirty new tests, none removed, none weakened. No route and no screen
changed, so `docs/openapi.json` did not move — the grammar endpoint's envelope already covered the
vocabulary it gained. The one new `Unavailable` reason is why the web and handset suites were
re-run.

| Test | What it holds |
|---|---|
| `RateDecisionTest` (17, new) | **A rule answers and the engine does not** — the category a product is in picks one of two rates; the customer's country zero-rates an export; **several rates that disagree settle nothing and the reason names the overlap with both rates**, while the base is still reported because a sale nobody could place is still a sale; **several that agree do settle** and name every rule that agreed; and a pack covering none of the goods is a different answer from a rule that could not be asked. **Unknown is not no** — a product nobody classified leaves the rate *unsettled* with the gap naming the attribute and the input, a line with no product at all the same, **an Odoo product type this platform does not name is a gap and not a guess**, and one unanswerable rule does not stop another from settling the rate. **The grouping is derived from the question** — three products in three categories from two countries with two references are *one* shape of sale to a rule that asks about nothing; a rule cannot declare an attribute its expression never reads, which is why the two lists cannot diverge; and more shapes than the platform will classify is refused with a reason rather than run. **And the mirror's own traps** — a cost-of-sale posting carrying the same product is not classified as a second sale, a draft and a removed line are not sales and a credit note reduces the base, **a sale that bore no tax at all is still classified**, and a tax number recorded against a customer is read as recorded rather than as valid |
| `SaleAttributeCoverageTest` (7, new) | The catalogue from the other side: every declared attribute **is read by the query that classifies a sale**, answers a type the normaliser has a branch for, says which column answers it, and is a readable identifier; the product-kind vocabulary and the Odoo map are one list; and a rule that reads no sale attribute is recognised as one |
| `RuleInputsTest` (+5, amended) | The fourth source, validated when a rule is written: a `sale` input must name a declared attribute, one naming none is refused, **an attribute that does not answer the declared type is refused** (a category path compared with `>`), a `sale_key` on another source is refused as a `fact_key` on a derived input is, and a well-formed one is accepted |
| `TaxPositionTest` (+1, amended) | A period only partly settled **estimates the settled part and refuses the difference**: the estimate says how much of the period it covers, all three bases are published, and the gap is withheld with the count of unsettled shapes and the reason for each |

**Eight negative checks, eight caught:**

| Removed | What failed |
|---|---|
| the commercial-line narrowing in `salesBy` | the cost-of-sale posting is classified as a second sale |
| `oneRateAmong`'s agreement test — pick the first | several disagreeing rates settle on one |
| the `NOT_SETTLED` branch — fold unknown into not-applicable | a product nobody classified reads as not covered |
| the difference's gate on unsettled shapes | an estimate over one shape is set against tax recorded on two |
| the unrecognised-product-type gap — guess it as goods | a type Odoo invented is silently taxed as goods |
| deriving the grouping from what the rules read | one shape of sale becomes twelve |
| the `sale_key` catalogue check in `RuleInputs` | a rule stores an attribute nothing can answer |
| the signature cap | a period with more shapes than the platform will classify runs anyway |

**Three refusals from the platform's own guards while this was built, and each was right.**
`RuleInputs` and the rule registry refused a declaration the expression never reads
(`declared_but_never_read`), which turned a test asserting that such a declaration does not widen
the grouping into a test asserting it cannot be stored at all — a stronger property and the reason
the two lists cannot diverge. `PHPUnit\Framework\TestCase::groups()` is final, which caught a test
helper named over it. And `TaxPositionTest`'s existing fixture wrote `invoice_taxes` and no line, so
the estimate — now built on the sale lines — had nothing to work from; the fixture now writes both
sides, which is what a real invoice has, and `BuildsASale` exists so no later test writes one half.

**The cap was made drivable rather than described.** `RateDecision` takes its signature limit in the
constructor, for the reason `HostGuard` takes a resolver: the only other way to reach the refusal is
to write two thousand distinct products, which proves the same thing a hundred times more slowly,
and a guard nothing exercises is a guard nobody has seen work.

### New, written for M4c (the tax position's surface and its two screens)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,142 passed, 2 skipped, 0 failed** — 53,189 assertions, 790.40s |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `flutter test` | **+1384 ~1, all passed** |
| `dart analyze lib/ test/` | clean |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,131 → 5,142; Flutter 1,371 → 1,384. Twenty-four new tests, none removed, none weakened.

| Test | What it holds |
|---|---|
| `TaxPositionApiTest` (9, new) | A reader with both grants gets the record, the estimate and the trace, with the three notes the screen prints rather than invents; **the recorded half costs `finance.view_tax` and is withheld by name without it**, the classification going with it and the estimate still readable; the modelled half costs `legal.view_financial_exposure`; **a reader with neither figure grant is refused rather than served a body of refusals**; the route is closed without `legal.view`; **an entity this reader does not reach is not found rather than forbidden**; the period is required, ordered and well-formed, and is never defaulted; a period longer than a filing period is refused with its reason; and **`finance.view_tax` without the `finance.view` it refines reads nothing** |
| `TaxPositionTest` (+2, amended) | A reader who may not see posted tax gets **every** recorded figure named with the grant that would open it, the classification refused as a state, and the difference withheld for the missing *grant* rather than reported as incomparable; and a reader who may not see modelled tax still sees what Odoo posted |
| `legal_tax_position_test.dart` (13, new) | The handset, from both sides: the net leads **in full and with its currency**; an estimate is badged and says how much of the period it covers; a difference no rate was settled for carries its reason; **every rate in force is named with its version, whether or not it answered**; a shape no rate was settled on says so and names the attribute as *Not recorded*; rules that agreed are named beside the one recorded; the denominator is published; **the period is a filing period and the year is not a quantity**; the request carries exactly the period shown and **no company selection**; a withheld half is named with its grant and the other stays readable; the whole of it in Arabic with the server's own Arabic reasons; and no legal entity is a different screen rather than a position of nought |

**Five negative checks, five caught:** serving the recorded figures without `finance.view_tax`;
dropping a withheld figure instead of naming it; defaulting the period to the shared analytics
range; answering 403 rather than 404 for an entity outside the scope; and comparing the estimate
against the record while the reader may see only one of them.

**Three defects this found in code already shipped, and all three were real.**

`TaxPosition` returned `net`, the estimate and the difference as bare `BigDecimal`s. A metric
holding a decimal serialises the **digits and nothing else** — no currency code and no scale — so
the screen drew a tax figure with no currency beside it, at the engine's six-place working
precision: `18,450.500000`. They are `Money` now, which rounds to the currency's own scale at the
edge, which is where rounding belongs. Invisible in the engine's own tests, which asserted the
string; visible the moment anything drew it.

`finance.view_tax` **refines** `finance.view`, and `grantedPermissionKeys()` drops a refinement
whose parent is not held. Three API tests granted the child alone and read nothing — the right
behaviour, found the hard way, and now asserted at this surface rather than left to be
rediscovered.

And `record_detail_screens.dart`'s invoice line **overflowed by 44 pixels** on a handset, in all
four corners, because a unit is a name an administrator typed and some of them are sentences. The
suite never saw it: `screen_shots.dart` is deliberately not a `*_test.dart` file, so a render
exception in it is only reached by taking the pictures. The unit now gives way with an ellipsis and
the quantity keeps its width, because the figure is what is being read.

**Rendered and looked at** in all four corners on both clients — the web through
`tools/screens/shoot.mjs` at desktop and at 414px with no console errors, the handset through
`test/screen_shots.dart`. Three things were wrong in the first pictures and are fixed: the year
printed as `2,026`, the refusal sentence printed twice under the estimate group, and every money
tile abbreviated to `18.4K` on a screen whose figures get copied onto returns.

### New, written for M4d (derived figures and registration thresholds)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,181 passed, 2 skipped, 0 failed** — 53,499 assertions, 695.49s |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,142 → 5,181. Thirty-nine new tests, none removed, none weakened. No web or handset file
changed, so neither client suite was re-run and neither number moved; `docs/openapi.json` moved
only for the grammar endpoint's new vocabulary, which needed no new route.

| Test | What it holds |
|---|---|
| `DerivedFiguresTest` (17, new) | **A figure is a sum of what Odoo posted:** turnover is the untaxed value of posted customer documents, a credit note reduces it, a draft and a removed row are not in it, and **a cost-of-sale posting is not turnover**; the taxable reading is a different figure from the whole of trade; the purchase side reads supplier documents; only verified company links count and the exclusions travel with the answer. **A window has to mean something on a date:** a rolling year is the twelve months *ending* on it, a calendar year runs from the first of January to it, **a fiscal year comes from the entity's own recorded period** and one that began last calendar year is placed there, a fiscal year nobody recorded is **refused rather than read as a calendar one**, `since_inception` needs a formation date, and a window the platform cannot place is refused by name. **A gap is not a nought:** no verified company, companies that disagree on a currency, and a figure the catalogue does not hold are three named answers; and every figure carries its currency and its window |
| `ThresholdPositionTest` (11, new) | A threshold that names its figure is compared against it, with a signed headroom; **a figure at or over the limit is crossed**; **crossing is never reported as an obligation** — asserted over the whole key list, not one field; a threshold that names no figure falls back to the single derived figure its own rule reads, and **one whose rule reads none settles nothing**; **a limit in another currency is refused and never converted**, with both units named; a window the platform cannot place leaves it uncompared; **an entity with no verified company is uncompared rather than under the limit**; a jurisdiction with no threshold rule says so; an entity with no jurisdiction has no rule to be measured against; and the window measured travels with the answer |
| `DerivedFigureCoverageTest` (6, new) | The catalogue from the other side: every figure declares which side of trade and which table it is read through and both readers exist; every window is one a rule may actually name; **every period a rule may write is computed or deliberately accounted for**, so leaving one out stays a decision; a threshold may name the figure it measures; the catalogue resolves; and every figure is named in both languages |
| `RuleInputsTest` (+4, amended) | A derived input naming a figure nothing computes is refused; **one naming no figure at all is accepted** and answered with a gap, because a validator that newly rejects what it previously stored makes those rows throw; a `derived_key` on another source is refused; and a window outside the closed vocabulary is refused |
| `FactEvidenceTest` (+1, amended) | The two halves of an unnamed derived input: no figure named, and no window named, are different gaps with different remedies |

**Seven negative checks, and one came back green — which was the finding.**

| Removed | What failed |
|---|---|
| the commercial-line narrowing in the turnover sum | **green at first**, see below |
| the fiscal-year resolver — read it as a calendar year | a business whose year starts in April is measured over January |
| the rolling year's inclusive start | a sale on the first day of the window falls out of it |
| the unit check in `ThresholdPosition` | a limit in dirhams is compared against turnover in dinars |
| the single-figure rule in the threshold's fallback | a threshold is measured against whichever figure came first |
| the no-company gap in `DerivedFigures` | a business nobody could measure reads as comfortably under every limit |
| the unnamed-figure gap in `FactEvidence` | a rule that says nothing is measured against turnover |

**The first check came back green, and the reason is §13's P1 restated.** A cost posting is two
equal and opposite halves, so a *monetary* total is right with or without the narrowing — which is
exactly why P1's absence went unnoticed for so long, and which made the original fixture prove
nothing: deleting the guard left the figure unchanged. The two halves are separate rows and
`SyncRunner::markRemoved` marks them one at a time, so a partial sync or a line Odoo itself removed
leaves one standing and the pair no longer cancels. The fixture now removes one half, which is a
state the mirror really reaches, and the check bites.

**Three failures from the platform's own guards, all three right.** `LegalEntityScopeOptOutTest`
caught `DerivedFigures` dropping the legal-entity scope to read a fiscal period — a second answer
to *whose facts may this caller see*, which is the one question §29 is about. The scope was
restored rather than declared, because `FactEvidence` reads the same table the same way, and the
fixture now resolves the scope as `FactEvidenceTest` does. And two tests pinned the
`registration_threshold` field list, which legitimately gained `measures`; both were updated, and
the API test now also holds the grammar endpoint to publishing the figure catalogue, so a curator's
editor needs no second list.

### New, written for M4e (the threshold surface and its two screens)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,187 passed, 2 skipped, 0 failed** — 53,572 assertions, 1232.65s |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `flutter test` | **+1394 ~1, all passed** |
| `dart analyze lib/ test/` | clean |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,181 → 5,187; Flutter 1,384 → 1,394. Sixteen new tests, none removed, none weakened.

| Test | What it holds |
|---|---|
| `ThresholdApiTest` (6, new) | A finance reader gets the limit, the figure and the headroom with both notes; **a reader without finance gets the limit and not what the business has done against it** — the figure withheld by name and `crossed`, `headroom` and the window withheld with it; the route is closed without `legal.view`; an entity this reader does not reach is **not found** rather than forbidden; no threshold rule is a sentence and not an empty list; and **the route takes no period and ignores one offered** |
| `ThresholdPositionTest` (+1, amended) | The key list gained `currency` and `decimals`, and still holds the property it was written for: **not one key says registered or must-register** |
| `legal_thresholds_test.dart` (10, new) | The handset, from both sides: a row puts the limit beside what the business has done, **the bar's width is capped and the percentage beside it is not**; the gap is labelled by its sign rather than printed as a negative room left; the figure is named from the server's own catalogue; **the window prints as one left-to-right run**; the server's sentence about crossing is printed rather than composed and **the three forbidden words are nowhere on the screen**; a row with no comparison shows the limit, the reason **once** and no bar; a reader without finance sees neither the figure nor the crossing; the whole of it in Arabic; no legal entity is a different screen; and the request carries no period and no company selection |

**Five negative checks, five caught:** serving turnover without `finance.view`; keeping the
crossing when the figure is withheld; drawing a bar where nothing was compared; printing the
refusal twice; and capping the percentage along with the bar.

**Rendered and looked at** in all four corners on both clients — the web through
`tools/screens/shoot.mjs` at desktop and at 414px with no console errors, the handset through
`test/screen_shots.dart`. Three things were wrong in the first pictures and all three are fixed:
a dinar limit printed to two decimals because the statute's own number carries no decimal point,
a negative figure under a label promising room left, and an Arabic window that read from its end
to its start.

### New, written for M5a (deciding an approval)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,197 passed, 2 skipped, 0 failed** — 53,679 assertions, 799.52s |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `flutter test` | **+1403 ~1, all passed** |
| `dart analyze lib/ test/` | clean |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,187 → 5,197; Flutter 1,394 → 1,403. Nineteen new tests, none removed, none weakened.

| Test | What it holds |
|---|---|
| `LegalApprovalApiTest` (10, new) | **`a_rule_can_now_be_put_in_force_through_http_alone`** is the headline and the proof the defect is gone: a reviewed, cited, unpublished rule version; activation requested over HTTP; the request found in the queue with `may_decide` true; approved against the digest the queue returned; the act performed naming the approval it spends; and the version asserted `active` — *"the whole point: a rule version can reach `active` without anybody touching PHP"*. Then: a decision against a digest the decider never saw is refused with `digest_mismatch`; **the authority is the operation's own and not the route's** — a reader holding `legal.view` and the wrong decide permission is refused `not_permitted` with 403 and sees `meta.may_decide` empty; an operation needing two people refuses the person who asked, **and says so in the row before the button is drawn**; one needing a qualified reviewer refuses a bare approval; a decided request cannot be decided again (`not_pending`); a withdrawal needs no digest because it claims nothing about the payload; `show` returns the payload the decision is about **and its history**; the queue is scoped and **an id alone is not an authority** — an approval outside the reader's scope answers 404 and not 403, because it is never in the query; and **approving does not perform the act** |
| `legal_approvals_test.dart` (9, new) | The handset, from both sides. The queue: what is waiting, each operation under the server's own label, **and the sentence that approving is not acting**; no decision offered on a row the gate would refuse; a reader whose authority is somebody else's entirely told so rather than shown dead buttons; and an empty queue as a sentence and not a blank screen. Deciding: the payload shown **before** the buttons; **the digest the screen rendered is the one it sends back**; a qualification asked for only where the operation needs one; and **a refusal names the rule that turned it down**, out of the client's own dictionary rather than the server's prose. And the whole of it in Arabic, with the state and the refusal in the reader's own language |

**Seven negative checks, seven caught.** Six against the backend — turning the gate's
`not_permitted` into a 422 like any other refusal; letting `may_decide` ignore whether the
reader raised the request; reading the digest from the row instead of from the decider;
withholding the payload from `show` while still returning its hash; dropping the stated
qualification on the way to the gate; and removing `ApprovalScope` from the model. One against
the handset: dropping the `problems` parsing from `ApiException`, which left the screen with a
generic message and no way to name the rule — caught by *"a refusal names the rule that turned
it down"*.

**Rendered and looked at** in all four corners on both clients — the web through
`tools/screens/shoot.mjs` with no console errors, the handset through `test/screen_shots.dart`.
One thing was wrong in the first drawing and is fixed: the decision sheet threw *"Vertical
viewport was given unbounded height"*, because `PanelSkeleton` defaults to `scrollable: true`
and its own docblock says to pass `false` inside something that already scrolls. The sheet now
also bounds its own height on the route rather than inside the builder.

### New, written for M5b (set questions in the rule DSL)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,255 passed, 2 skipped, 0 failed** — 53,841 assertions, 751.20s |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,197 → 5,255. Fifty-eight new tests, none removed, none weakened. No Dart file changed,
so the handset suite did not move and was not re-run; `docs/openapi.json` did not move either,
because the grammar endpoint's envelope already covered the keys it gained.

| Test | What it holds |
|---|---|
| `RuleSetQuestionTest` (28, new) | The two Kleene tables driven exhaustively rather than sampled — both operators against a set that matches wholly, partly and not at all, under both claims. **`any_in` answers yes on a witness whatever the claim says, and withholds the no while the record is open**; `all_in` answers no on a counterexample whatever the claim says, and withholds the yes. Then: **negation cannot launder a withheld answer** — `not(any_in)` over an open record is unknown and over a closed one is the `none_in` this grammar deliberately does not have; the two operators never disagree about a set with no members, and that set is recorded **missing rather than refused**; an empty set is not `known`; **a fact-sourced set cannot be claimed whole however it arrives**, with the refusal keyed and the honest reading of the same evidence shown beside it; the claim is never defaulted in either direction (absent, unknown, or a boolean); seven shapes that are not the envelope are refused rather than read; **one unusable member refuses the whole set** even when a usable one matched; a set past the cap is refused and never truncated; the trace carries the counts and the claim and **no member of the set**; and a country-code set matches case-insensitively, as `in` already does |
| `RuleSetDeclarationTest` (14, new) | Where saying "this reads a set" is refused, all at **authoring** time — because the evaluator revalidates and throws and `ObligationEngine` has no catch, so a declaration only the engine notices aborts an entity's whole walk rather than degrading one obligation. Absent means one value, so every rule written before this still parses *and* is still refused a set question; a set is read one way in one rule (`compare` and `in` both refused, `known` allowed, because it asks about the record); six declaration refusals — a word that is not a reading, a derived figure, a sale attribute, a type with no set story, a kind whose rows are revisions, and **a protected kind**, asserted over every sensitive key; the eight kinds a set *can* be read from pinned as a list; the literal cap applied to the new operators and **not** to `in`; a problem path that names the set operator it is about; and the question proven to be inside the digest |
| `FactEvidenceTest` (+6) | Through the real gatherer and the real database. Every row in force, projected through `code` and never `label`; **a set read as of a past date is the record as it stood**; nothing recorded is a gap and not an empty set; one row missing the field refuses the whole set; an AI proposal stays out until somebody verifies it; and the end-to-end property — **no arrangement of recorded facts makes `any_in` answer no or `all_in` answer yes**, while both sound directions are given in full |
| `SetCompletenessCoverageTest` (6, new, architecture) | The two tables held from outside. Every source says what it may claim and in `SOURCES` order; no source may claim something that is not a claim; **only the caller may say a list is whole**, with `fact` pinned to the open record alone — *"the day this assertion is changed is the day a human attestation exists to back it"*; a claim added and not reasoned about leaves the record open, which is why `isClosed()` is a positive test; every set operator names the answer it may not give, and **the two forfeits are opposite, because the operators are duals** |
| `RuleTraceReasonCoverageTest` (4, new, architecture) | Nothing held the engine's trace reasons to the sentences behind them, and nothing held the two legal dictionaries in step at all. All eighteen reasons extracted from the three shapes they are written in — a plain literal, a ternary, and a `match (true)` — pinned as a list; every one with a sentence in **English and Arabic**; and no sentence without a reason behind it, which catches the leftover of an unfinished rename |

**Twelve negative checks, eleven caught, and the twelfth came back green — which was the finding.**
The eleven: the completeness gate removed from both operators; the per-source gate removed (the
`simulate` hole); the claim defaulted to closed rather than refused; an empty set treated as a
value; the set branch moved below the arm that refuses every array; one unusable member dropped;
the member cap removed; `compare` allowed over a set input; a set allowed over a protected kind;
`FactEvidence` claiming a recorded set is whole; and `authoritative()` dropped, admitting AI
proposals into the set.

**The green one mattered.** Composing `->current()` into `factsFor()` — the change the design review
was most divided about, and the one the whole "do not narrow by `superseded_by_id`" decision rests
on — did **not** break `a_set_read_as_of_a_past_date_is_the_record_as_it_stood`. The fixture wrote
`effective_to` and left `superseded_by_id` null, so `whereNull('superseded_by_id')` filtered
nothing and the test asserted the right answer while proving nothing.
`LegalEntityDirectory::recordFact()` writes **both** columns in one update, so the fixture now
supersedes the way production supersedes — and the check then bites, dropping for a past date
exactly the row that was in force then. The test was green for the wrong reason until a negative
check asked it to be green for the right one.

### New, written for M5c (the row count, and §4's binding)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,268 passed, 2 skipped, 0 failed** — 53,921 assertions, 771.61s |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,255 → 5,268. Thirteen new tests, none removed, **none weakened — and one existing test
re-read rather than changed**: `a_kind_that_records_one_row_per_thing_answers_how_many` asserts the
shape of the evidence (`['holders' => 3]`) and not a verdict, so the count read still answers and
the test still holds. What changed is what a *comparison* against it may conclude, which that test
never asserted. No Dart file changed, so the handset suite did not move.

| Test | What it holds |
|---|---|
| `RuleCountComparisonTest` (11, new) | **Every operator at every position of the held count**, worked out from the containment rather than read off the implementation: `>=` and `>` answer from a count at or above the literal and withhold below it; `<` and `<=` answer at or above and withhold below; and **`=` and `!=` withhold everywhere but above**, which is the case a rule of thumb gets wrong, because `= 3` is false at two held and false at four held while the true count may be exactly three. Then: **the direction a threshold actually needs still answers in full** — four recorded shareholders really are at least four — while the direction that would *excuse* an entity is withheld; the trace names `an_unrecorded_row_would_change_this` **and still shows the count**, with nothing refused and nothing missing, because the evidence was fine and the inference was not; a recorded figure (`employee_count`, which carries a real `count` field) is compared exactly; a number naming **no fact kind** is a premise and compared exactly; and the guard asks `LegalFactKey` rather than keeping its own list, asserted over every kind in the catalogue |
| `LegalApprovalApiTest` (+1) | **Rewriting a rule's declarations after the approval invalidates it.** Drives the whole thing over HTTP — request, approve, then rewrite one `fact_key` from `licensed_activity` to `actual_activity` — and asserts first that `expression_digest` is *unchanged* (which is the point: every digest the approver saw still matches) and then that the activation is refused `digest_mismatch` and the version is not active |
| `CountryPackRegistryTest` (+1) | The same gap one level up: a pack publication approved, a rule's declarations rewritten underneath it, `expression_digest` again unchanged, `contentDigest()` now different, and `publish()` refusing with `digest_mismatch` |

**Seven negative checks, six caught, and the seventh came back green — which was the finding, for
the second milestone running.** The six: the lower-bound guard removed entirely; the guard narrowed
to `<` and `<=` so that `=` fabricates; the `n = k` region dropped from the agreement test; the
guard widened to a recorded figure; `inputs` dropped from the activation payload; and `inputs`
dropped from the pack content digest.

**The green one removed a condition rather than adding a test.** The guard originally tested the
declared *source* as well as the fact kind, and removing the source test changed nothing any test
could see — because `RuleInputs` refuses `fact_key` on any source but `fact`, so a source test
could never be what decided it. An unreachable condition that no test can distinguish is a
condition nobody can be sure of, so it is gone, and the guard now names the one thing that makes
the number a row count. A replacement check confirms that condition is load-bearing: inverting it
turns a supplied figure into a narrowed count and the premise test goes red. The code is also now
the answer that stays right if a `fact_key` is ever allowed on a `supplied` input — *"assume we
hold two shareholders"* states what the record holds, which is a lower bound in exactly the same
way.

### New, written for M5d (governance acts and their proof)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `migrate` / `migrate:rollback` / re-`migrate` | all three clean |
| `php artisan test` (whole backend suite) | **5,315 passed, 2 skipped, 0 failed** — 54,169 assertions |
| `npm test` | **504 passed, 0 failed** |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,268 → 5,315. Forty-seven new tests, none removed, **none weakened — and four existing
tests corrected rather than relaxed**, each of which is a coverage guard that fired exactly as
designed: `SchemaColumnUseTest` found seven columns nothing read, `JurisdictionRetentionTest` found a
table missing from the retention lists and two new delete rules, and `LegalEntityIsolationTest` found
two scoped models missing from its data set. No Dart file changed.

| Test | What it holds |
|---|---|
| `GovernanceSpineTest` (30, new) | Every guarantee asked of real PostgreSQL, because every mechanism is a CHECK, a trigger or a missing column and a mocked version would be testing the mock. **Nine columns that would let one UPDATE say the world moved are asserted absent**; the state vocabulary is asserted to contain no word for external effect, with a complete row so that only the vocabulary can be what refuses it. Then §18's sentence, four ways: a company is not registered because somebody patched a field (and a draft does not do, and a recorded resolution alone does not do); a **withdrawn proof** stops holding it in existence; a **superseded act** stops holding it; the lifecycle moves only where an act names *this* transition; a dissolution needs the registrar and not only the board; and an entity is not born dissolved — tested **with** its dissolution date, because without one a pre-existing CHECK refuses the row and the test passes without the trigger existing. Then the proof's own demands: four facts and not a flag, `not_required` naming its ground, proof of a draft being proof of nothing. Then the history: a recorded act cannot be rewritten, cannot go back to being a draft, and is withdrawn or superseded rather than deleted while a draft is freely deletable; **deleting a person does not abort on a frozen act they recorded**; a board cannot have decided something tomorrow; an act on one entity can never name another entity's act; a fact can name the decision that caused it and **can never be reattributed**; and reading it back — `standing()`, an act with no term not answering *who held authority that day*, and the fail-closed scope |
| `GovernanceActCoverageTest` (11, new, architecture) | The catalogue held from outside: the database CHECK refuses exactly the kinds the catalogue does not declare; both vocabularies are in the migration; **no kind may cause a fact the fact catalogue does not declare**; a kind that may cause a protected fact is itself protected; the ten protected kinds that cause no fact are pinned as a list, because that is what computing sensitivity would have got wrong; every kind requires at least one particular, since a kind recording only its own name would have one approval covering every act of it; the digest is stable under key order and moves with the content; particulars are typed per kind, with `per_holder` refused by name; and a kind nobody classified is treated as protected |

**Twenty negative checks, twenty caught — after two rounds of the checks themselves being wrong,
which is the part worth recording.** The first script renamed each `create trigger`, which still
creates it, so eighteen checks came back green meaning nothing. The second dropped triggers from the
live test schema, which `RefreshDatabase` rebuilds per process, so all eighteen came back green
again. The third neuters the trigger *function* in the migration source, and then thirteen of fifteen
bit at once.

**The four that still came back green were findings about the tests, and all four are fixed:** the
record-state test passed because `..._recorded_names_its_decider` refused every non-drafted row
before the vocabulary was consulted; the born-dissolved test passed because
`legal_entities_dissolution_agrees` refused it for a missing date; the future-date refusal had **no
test at all**; and the depth guard on the freeze was claimed to be proven by the entity cascade and
was not — the cascade's own order can remove the act before anything nulls its columns, so the
demonstration is now a route with no luck in it: deleting the person who recorded it.

**And one of those four found a defect in the schema this milestone wrote.**
`..._recorded_names_its_decider` originally required `recorded_by` as well as `decided_by_body`.
`recorded_by` detaches when a user row is deleted, the CHECK re-evaluates on that UPDATE, and the
delete is refused — so **a person who had ever recorded an act could never be removed**, with no
`pg_trigger_depth()` escape available because a CHECK has none. The CHECK now asks for the organ
alone: the approval names the people and `approvals`' own constraints protect them, while the clerk
at the keyboard was never the authority §18 asks to preserve. Two further instances of the same class
were found the same way and fixed in the migration: the entity cascade meeting a `restrict` on the
proof's approval, and two triggers that read another table re-firing against rows the cascade had
already removed.

### New, written for §13's P1's journal items

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,056 passed, 2 skipped, 0 failed** — 52,429 assertions, 943.10s |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `flutter test` | **+1354 ~1, all passed** |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,048 → 5,056 and Flutter 1,348 → 1,354. Fourteen new tests, none removed, none weakened.

| Test | What it holds |
|---|---|
| `InvoiceLedgerItemsTest` (8, new) | The walk and the disclosure. The journal items served as a block apart from `items`; **the tax line withheld from the most privileged account on the system**, and the stock-valuation leg with it, so three of five rows reach a reader; the balance of what is shown being 450 on a 5-leg entry and declared as such; a receivables-only reader seeing one leg; a reader holding no segment refused **by name**, with nothing in the answer reading as "this invoice has no journal"; the walk proven to start from `move_odoo_id` with every fixture row's `invoice_id` left null; another Odoo account numbering its moves from one not reaching this entry; and an unsynchronised journal saying so |
| `invoice_line_detail_test.dart` (+6) | The handset card. Drawn apart from the lines, with the account code beside each posting; the count sentence and *"does not balance and is not meant to"*; the side named in words beside each figure, because a narrow screen has no column headings to read a position against; and **the server's own refusal rendered rather than a wording of the client's**, in English and in Arabic |

**Five more negative checks, five caught:**

| Removed | Result |
|---|---|
| `LedgerDisclosure::narrow()`, so every reader sees the whole entry | 4 failed |
| `partial`, so the list stops saying how much of itself is missing | 1 failed |
| the `move_odoo_id` walk, replaced by the `invoice_id` cache | 5 failed |
| the handset rendering the server's refusal, replaced by its own wording | failed |
| the handset's partiality banner | failed |

**What this round's own failures taught, recorded as trap 30.** Two queries written in a test's
arrange step ran under a closed company scope and touched nothing: `CompanyContext::$unscoped`
defaults to false, so until a context is resolved `CompanyScope` compiles to `1 = 0`. The `delete()`
removed no rows and the test failed loudly, which was luck — the `count()` beside it would have
**passed**, asserting a cache was empty when nothing had been looked at. Both go through
`DB::table()` now, and the delete asserts how many rows it removed.

And the fixture taught something the design had not anticipated: the stock-valuation leg of a cost
posting is a current asset, so it is withheld for the same reason the tax is. Two of five legs, not
one — which made the case for reporting the count stronger, not weaker.

### New, written for §13's P1's presentation half (what a line says)

Executed, in this order, on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,048 passed, 2 skipped, 0 failed** — 52,379 assertions, 871.11s |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `flutter test` | **+1348 ~1, all passed** |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,034 → 5,048 and Flutter 1,338 → 1,348. Twenty-four new tests, none removed, none weakened.

| Test | What it holds |
|---|---|
| `InvoiceLineDetailTest` (14, new) | The payload. The product's name and reference beside the text it was billed as; the unit from the line, from the product, or stated as absent; `6.000` less 45% is `3.300` and 1,200 × 3.300 is the 3,960.000 Odoo posted; the tax as the difference of two recorded totals; **a line whose `price_total` was never served does not publish its own subtotal as tax**; a credit note's tax carrying its base's sign; a tax named with the rate Odoo recorded; a tax named on the line and absent from the mirror still named, so a line with two does not read as having one; `[]` told from `null`; a deterministic order; and the cost of the sale still absent |
| `invoice_line_detail_test.dart` (10, new) | The handset. The reference, the unit, the em dash with `No unit recorded` as its accessible name, the discount row drawn only where there is one, the subtotal and tax together, the two tax absences kept apart in words, a withheld tax as a dash and **never as a zero**, and the whole of it in Arabic with the product code still left-to-right |

**Every new protection shown to fail when removed** — six more negative checks:

| Removed | Result |
|---|---|
| the handset's "taxes were never read" sentence | failed |
| the handset's reference | failed |
| the handset's unit | failed |
| the withheld tax drawn as `0` instead of `—` | failed |
| the server's derivation of the price after the discount | failed |
| the server's sign test, so a negative difference publishes as tax | failed |

**Two defects this round's own checks caught.** A guard on the handset — *no screen may name a
typeface the app does not ship* — rejected the monospaced reference: this app declares no fonts and
draws through the platform's face, so a named family is a row of empty boxes on a handset that
lacks it. And rendering caught what review had not: Odoo names most taxes after their own rate, so
`VAT 5%` drew as `VAT 5% · 5%`.

A third thing the Dart test suite caught before it was written: `orders.tax` already existed in both
string tables, and adding it again would have been a duplicate the parity test rejects.

### New, written for §13's P1 (the invoice-line and quantity defect)

Executed, in this order and on a database nothing else was touching:

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,034 passed, 2 skipped, 0 failed** — 52,308 assertions, 984.64s |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `flutter test` | **+1338 ~1, all passed** |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

The backend total moves 5,020 → 5,034: fourteen new tests, no test removed and none weakened.

| Test | What it holds |
|---|---|
| `CommercialInvoiceLinesTest` (5, new) | The mapper, from a synthetic Odoo payload. One sale of 1,000 units at 5.000 less 20%, costed at 1.500, arriving as three `account.move.line` rows — one `product`, two `cogs`, each carrying quantity 1,000. Holds that the cost entry is not mirrored as a second sale, that a quantity summed over the move is the quantity sold, that **the money was right before this fix and is right after it**, that the domain's `or` is grouped on the raw builder and cannot leak past an earlier `where`, and that a row the mirror cannot classify is still counted |
| `CommercialQuantityTest` (3, new) | The query engine, over rows inserted as they would have been written *before* the fix. `invoiced_qty` reads 1,000 and not 3,000; `invoiced_revenue` reads 4,000.000 before and after; a null-kind row of 200 units is still counted, giving 1,200 |
| `DataQualityCenterTest` (6, new) | The twenty-fifth condition. A cost posting reported as **confirmed/high** with the quantity it adds; a fully classified mirror reported **healthy**; a row with no recorded kind reported **unknown and not healthy**, with the two causes told apart by whether any sibling row carries a kind; one company's rows never in another's finding; and the tolerance of `IncompleteInvoiceLines` no longer widened by a cost pair |
| `DataQualityCoverageTest` (amended) | §30's twenty-four conditions still compared to the registry word for word and in order, with `ADDED_AFTER_V3` declaring anything beyond them and why. A condition added without saying who asked for it now fails |

**Every protection shown to fail when removed** — six negative checks, each run against the test that
guards it:

| Removed | Result |
|---|---|
| `isCommercialLine()` back to the old `line_section`/`line_note` blocklist | 2 failed |
| the grouping in `commercialLineCondition()` | 1 failed |
| `commercialLineCondition()` out of `FactSource::INVOICE_LINES` | 2 failed |
| `narrowLines()` off `IncompleteInvoiceLines` | 1 failed |
| the unknown branch, so an unrecorded kind passes in silence | 2 failed |
| the kind test, so `cogs` counts as a line of the document | 2 failed |

**One negative check came back green and that was the finding.** `scopeCommercialLines()` was first
written with a top-level `->orWhereNull()`, and the test asserting its grouping passed with the
grouping removed — because Eloquent wraps the conditions a scope adds whenever one is an `or`. The
test was proving the framework's behaviour, not the code's. It was retargeted at
`commercialLineCondition()`, the raw-builder path where nothing protects you, and the docblock that
had given a false reason was corrected. Trap 28 in `RESUME_HERE.md`.

**A test on the handset caught the gap this correction left there.**
`mobile/test/data_quality_test.dart` reads every quoted array key out of
`backend/app/Domain/Quality/Checks` and asks for a name in both languages for each, so the new
evidence keys failed it until they were named in `lib/l10n/strings.dart` and in both web
dictionaries. It also named three keys that were the check's own internal grouping; rather than
widen that guard's allowlist with words no reader can see, the grouping was rewritten to carry no
quoted keys at all.

### New, written for §13's P1's quantity half (deposits)

The last of P1's quantity limitations, and the one the §30 check could not see: a deposit is an
ordinary `display_type = 'product'` line at quantity 1 against a deposit service product, so every
test about *which rows are lines of the document* passes while it is counted as a carton.

| File | What it is |
|---|---|
| `database/migrations/2027_01_04_090000_record_whether_odoo_called_an_invoice_line_a_down_payment.php` | Nullable `is_downpayment` on `invoice_items`, after `display_type`, with a partial index on `(company_id, is_downpayment)` for the check that reads it. Nullable on purpose: null is a third answer |
| `app/Domain/Quality/Checks/DownPaymentInvoiceLines.php` | The twenty-sixth condition. Unknown for a row carrying no answer, healthy otherwise, and the healthy sentence says whether any deposit was found — "nothing found" over a mirror with deposits and over a mirror with none are different statements |
| `tests/Architecture/PhysicalQuantityFilterTest.php` | A metric that filters its own aggregate filters its companions. Written after that exact defect was found in this work |

| File | What changed |
|---|---|
| `app/Domain/Sync/Support/OdooValue.php` | `nullableBool()` — null for silence, `false` for a real answer. `bool()` could not express the difference |
| `app/Domain/Odoo/ModelRegistry.php` | `is_downpayment` added to `account.move.line`'s **optional** fields, so a database that does not carry it is never asked for it |
| `app/Domain/Sync/Mappers/InvoiceLineMapper.php` | Stores Odoo's answer, or null. Two docblock paragraphs that said this mirror does not read the field corrected |
| `app/Models/InvoiceItem.php` | `physicalQuantityPredicate()` — the one definition of *this line counts as a physical unit* |
| `app/Domain/Intelligence/MetricRegistry.php` | `invoiced_qty` and `returned_qty` filter it out of their aggregates **and their companions** |
| `app/Domain/Analytics/Kpi/CustomerProducts.php` | The same, for the per-product quantity on the customer's products tab, which sums the column itself |
| `app/Domain/Quality/QualityRegistry.php`, `tests/Architecture/DataQualityCoverageTest.php` | The new condition registered below §30's twenty-four, with who asked for it |
| `resources/js/i18n/{en,ar}.js`, `mobile/lib/l10n/strings.dart` | Three evidence keys named in both languages on both surfaces |

**Why the row is kept and only the quantity narrowed.** A deposit and the deduction that cancels it
on the final invoice are a pair, and both belong to the document's revenue. Dropping either half
would make the invoice total disagree with Odoo, which is a worse error than the one being corrected.
So every money measure still reads the row and only the quantity measures leave it out. The owner's
invoice total is unaffected by this change in either direction.

**Why null is counted.** The field is requested as optional, so an instance that does not carry it is
never asked and the key never arrives; every row mirrored before the column existed is null too.
Treating that silence as a deposit would drop ordinary sales from every quantity on such an
installation — a much larger error in the opposite direction. So null is counted, and
`down_payment_invoice_lines` reports how many such rows there are rather than leaving the owner to
infer it. Where the line carries no answer this mirror does **not** go looking: a deposit can also be
identified through the sale order that raised it, and that is a join across two models the invoice
line mapper does not hold. That limitation is stated rather than worked around.

**Verification.** Targeted suites, run on a database nothing else was touching:

| Suite | Result |
|---|---|
| `tests/Architecture` + `Feature/{Quality,Intelligence,Analytics,Sync,Odoo,Ai}` | **2,746 passed, 0 failed** after the three findings below were fixed |
| `tests/Feature/Intelligence/CommercialQuantityTest` | 7 passed |
| `tests/Feature/Quality/DataQualityCenterTest` | the six new tests passed, 35 assertions |
| `tests/Feature/Analytics/CustomerProductsTest` | 17 passed |
| `npm test` | **504 passed, 0 failed** |
| `flutter test` | **+1404 ~1, all passed**; `dart analyze` no issues |
| `pint --test` / `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all pass, all exit 0 |

**Ten negative checks, each run against the test that guards it. All ten bit:**

| Broken | Result |
|---|---|
| the companions on `invoiced_qty` left unfiltered | 1 failed |
| null treated as a deposit (`coalesce(…, true)`) | 1 failed |
| the exclusion inverted (`= true`) | 1 failed |
| the check's unknown branch removed, so an unanswered row passes in silence | 1 failed |
| the check's filter to lines of the document removed | 1 failed |
| the quantity kept out reported net instead of gross | 1 failed |
| `CustomerProducts`' quantity left unfiltered | 1 failed |
| the companions on `returned_qty` left unfiltered | 1 failed (the structural guard) |
| `invoiced_qty`'s own aggregate left unfiltered | 1 failed (the structural guard) |
| the predicate renamed so the structural guard matches nothing | 1 failed (the guard's own vacuity test) |

**Three findings from the suite, two of them in this work.**

1. **The field was never requested.** `MapperFieldContractTest` — *"A mapper reads a field the
   registry never requests, so the column it writes can only ever be null"* — caught
   `account.move.line.is_downpayment`. The mapper read it, the column existed, every test over
   hand-inserted rows passed, and a real synchronisation would have written null forever. The field
   is now in the model registry's optional list.
2. **A fallback that could never fire.** The mapper read
   `$record['is_downpayment'] ?? $invoice['is_downpayment']`, and `$invoice` is the *mirrored*
   `invoices` row reshaped into six named keys — it has no such key and `invoices` has no such
   column, so the second arm was always null. Removed rather than made to work: making it work means
   mirroring a move-level field whose existence this container cannot verify against a live Odoo, and
   the docblock claiming it would have been a fabricated Odoo fact. Every version claim about where
   the field lives was removed from the code with it.
3. **The companions were a second reading of the figure.** `UnitBasis` does not decorate a quantity;
   in its third case it *replaces* it with `uom_converted`, an aggregate computed beside the metric's
   own `SUM` from the same rows. The exclusion was in the sum and not in the companions, so it held
   on companies billing in one unit and was undone on companies billing in several — correct on
   every fixture, wrong on the owner's data. Found by asking what else reads these rows, not by a
   failing test; `PhysicalQuantityFilterTest` is the guard written so the next quantity measure
   cannot repeat it.

### Amended for §13's P1's unit half (`InvalidUnitConversions`)

| File | What changed |
|---|---|
| `app/Domain/Quality/Checks/InvalidUnitConversions.php` | `LINE_TABLES` — one declared list of the mirrored line tables that carry a unit and are summed as a quantity — read by all three legs. `narrowToLinesOfTheDocument()` keeps a cost posting out. `nouns()` names each table's document and its line in both languages |
| `tests/Feature/Quality/DataQualityCenterTest.php` | Four tests, one per leg over `invoice_items` plus the narrowing; `product()` and `invoiceLine()` extended to carry a unit and a product |

**What the gap actually was.** The check's docblock said it reports units *that documents actually
use*, and two of its three legs read `sales_order_items` alone. So a unit with no convertible
reference used only on invoices was reported as not in use, and a line measured outside its product's
conversion group was reported on an order and not on the invoice raised from it — while `invoiced_qty`
and `returned_qty` sum `invoice_items.quantity` and put it through the same `UnitBasis` decision. A
sale invoiced without an order, or whose order lines were never mirrored, got no warning at all. The
third leg already read three tables and named them inline, which is why the other two were easy to
forget: there was no list to add to.

**Why all four tables rather than a fourth copy.** Expressing the list once is what makes "add
invoice lines" a one-line change instead of a third and fourth copy of the same query, and it
closes the same hole on purchase lines and stock moves — a unit with no factor used only on a
goods receipt was equally unreported. That is wider than the owner asked for and is the same
change, not an extra one.

**Verification.** `tests/Feature/Quality` + `tests/Architecture`: **359 passed, 0 failed**, 6,896
assertions. `pint --test` passed.

**Six negative checks, all six bit:**

| Broken | Result |
|---|---|
| `invoice_items` taken off the watched list | 3 failed |
| the narrowing to lines of the document removed, so a cost posting is reported | 1 failed |
| leg one (units in use) back to sales orders alone | 1 failed |
| leg two (units not mirrored) back to the old three tables | 1 failed |
| leg three (lines across groups) back to sales orders alone | 1 failed |
| the Arabic noun taken from the wrong table | 2 failed |

### New, written for §13's P1's repair half (safeguards)

| File | What it is |
|---|---|
| `database/migrations/2027_01_05_090000_record_what_a_reconciliation_declined_to_retire.php` | `sync_jobs.records_removal_refused`. A pass that refuses a removal writes nought to `records_removed` — truthfully — and an owner reading that column alone could not tell it from a pass with nothing to remove, which is the opposite situation |
| `app/Domain/Sync/MirrorRepair.php` | Names each retirement pass by its own `removed_at` and restores one, exactly. Dry run by default |
| `app/Console/Commands/MirrorRepairCommand.php` | `odoo:mirror-repair` — the report, the refusals, and the undo |
| `tests/Feature/Sync/MirrorRemovalSafeguardTest.php` | Ten tests across both halves |

| File | What changed |
|---|---|
| `config/odoo.php` | `max_removal_share` (0.25) and `max_removal_floor` (100) |
| `app/Domain/Sync/SyncRunner.php` | Counts what a pass would retire *before* writing, refuses past the ceiling, and records the refusal. `allowLargeRemoval()` is the authorisation, for one run |
| `app/Http/Controllers/Api/V1/Admin/SyncController.php` | `allow_large_removal`, refused on any mode that retires nothing, recorded in the audit trail with who asked |
| `app/Jobs/{SyncOdooStep,RunOdooSyncCycle}.php` | Carry the authorisation to the runner |

**Why a timestamp and not a journal of marks.** Every row one pass retires carries the same
`removed_at` to the microsecond, because `markRemoved()` writes one `now()` for the whole statement.
That makes the timestamp the pass's name, and an undo keyed on it touches that pass's rows and no
other's — not a row an earlier, correct pass retired, and not one the next step retires a second
later. A table of marks would be a second copy of a fact the mirror already holds, and the two would
eventually disagree.

**Why the ceiling is a refusal and not a warning.** The existing guard refused the cliff — a pass that
brought back nothing at all — which is the right instinct applied to the one case that almost never
happens. A permission removed from one model, or a company unticked, takes *most* of a table and not
all of it, sails through that guard, and retires the lot. A warning in a log is read after the
dashboard has already changed.

**What this deliberately does not do.** It does not delete, and it has no option that marks a record
as gone: the reverse direction belongs to a synchronisation, which has the source in front of it.
Restoring a record Odoo really did delete is recoverable — the next pass retires it again — and
deleting one is not, so the asymmetry is the design.

**Verification.** `tests/Feature/Sync/MirrorRemovalSafeguardTest`: **11 passed**, 46 assertions.
`tests/Feature/{Sync,Odoo,Admin}` + `tests/Architecture` together: **833 passed, 0 failed**, 21,091
assertions. `php artisan migrate` applied the new column clean.
`pint --test` passed; the three `--check` commands exit 0 (the OpenAPI document does not describe
request bodies for these routes, so there was nothing to regenerate).

**Eight negative checks, all eight bit:**

| Broken | Result |
|---|---|
| the ceiling removed entirely | 1 failed |
| the floor ignored, so an ordinary day is refused | 1 failed |
| the authorisation ignored, so no pass can ever retire a large share | 1 failed |
| the undo not scoped to one pass, so it clears every mark on the table | 1 failed |
| the `--apply` flag ignored, so the dry run writes | 2 failed |
| the authorisation dropped between the route and the job | 1 failed |
| the authorisation accepted on a mode that retires nothing | 1 failed |
| the repair accepting any table name a caller types | 1 failed |

**One finding from the suite.** `ReadOnlyGuaranteeTest` — *"no exception message is kept without
passing through the redactor"* — caught the command printing `$e->getMessage()` for a table name it
could not repair. The message held nothing secret, and the guard is right as a blanket rule: a raw
exception message reaching a terminal is the path by which a credential in one gets there. The check
moved into the command, which now says it in its own words and lists the tables it can repair.

### New, written for §13's P1's downstream half (every reader asking one question)

| File | What changed |
|---|---|
| `tests/Architecture/PhysicalQuantityFilterTest.php` | Three tests beyond the companions guard: which files hold a quantity figure at all, that a figure over invoice lines passes the exclusion to its companions, and that the predicate is **called** and not merely mentioned |

**What the sweep found.** Two readers of `invoice_items` quantities, not one: the BI engine's two
measures and the customer's products tab, which sums the column itself. Both were corrected in the
commits above. Everything else that touches the table reads rows rather than quantities —
`untaxedSales` lists documents, `IncompleteInvoiceLines` compares money, `RelatedDocuments` walks
links, the invoice screen renders one line at a time — and the reports, the forecast, the ABC
analysis and the assistant all take their quantities from the metric registry, so the registry's fix
is theirs.

**The guard is the call site, not the query.** `UnitBasis::columns()` is where a quantity becomes a
figure: it is the only place that decides what a sum of mixed units may be published as. So its call
sites are the complete list of quantity figures in the application, and the test lists them with the
table each reads. A fifth figure fails the test, which is the point — somebody has to say which table
it reads and therefore whether it needs the exclusion.

**A finding against the guard's own first form.** Replacing the predicate's call in `CustomerProducts`
with the same SQL written out by hand left the test green, because a docblock in that file still said
the word. A guard a comment can satisfy stops working the moment somebody documents the thing they
just stopped doing, so the scan now tokenises the file and drops every comment before looking.

**Four negative checks, all four bit:**

| Broken | Result |
|---|---|
| the row filter dropped from `CustomerProducts`' companions | 1 failed |
| a fifth quantity figure added without a decision | 1 failed |
| the predicate written out by hand instead of called | 1 failed (after the guard was fixed) |
| a figure listed as reading invoice lines that reads none | 1 failed |

## 7. What M1 still owes

- ~~**The task half of the workflow primitive.**~~ **Closed in M3b step 3.** `tasks`, `Task`,
  `TaskScope` and `TaskBoard`, with assignment, state, progress and the team's own target — and
  deliberately no statutory date, which is read through the subject instead. The reasoning is in §5.
  It has **no production caller yet**: the obligation surface and the Control Tower are where tasks
  get opened, and that is recorded as a limitation in §9 rather than claimed as done.

Nothing else. The two items this section carried through M1a–M1c are closed in M1d, and
both were carried wrongly:

- The scope guard is built, as `LegalEntityScopeOptOutTest` rather than `LegalHttpScopeTest` — the
  legal opt-outs are all in the domain layer and *none* is in `app/Http`, so a test walking `app/Http`
  would have found nothing and passed forever. It walks `app/`, and the HTTP layer's emptiness is one
  of its assertions. Verified to bite: an opt-out injected into a controller failed two of its cases.
- **The route-level gate on sensitive fact values already existed, and was already tested.** This file
  said "nothing yet requires `legal.view_sensitive_parties` before a sensitive value is returned" from
  M1a onward. `LegalEntityController::presentFact()` has required it since M1a, and
  `LegalEntityApiTest` proved it through `GET entities/{id}` — masked value, bulleted shape, the name
  absent from the whole payload, and a second reader holding the key who sees it. The claim was simply
  wrong. Checking it is what found the real defect, in §6.

## 8. Architectural decisions, with their reasons

| Decision | Why |
|---|---|
| `legal_entities` beside `companies`, never extending it | `companies` is an Odoo mirror with a NOT NULL connection and a unique `(connection, odoo_id)`; planned and standalone entities cannot live there without making every sync path ambiguous |
| The company↔entity link is a verified fact, not a guess | §5 forbids duplicating a real company; a job that guesses would eventually guess wrong, and the wrong guess would widen someone's scope |
| `user_legal_entity_access` exists only for entities no company reaches | Two grant paths for the same entity would mean two places to revoke |
| Public legal knowledge (jurisdictions, authorities) is not company-scoped | §29 permits it, and scoping it would force every country lookup through a reader's scope for no gain |
| Fact sensitivity is derived from the key, not stored per row | A stored flag drifts; a derived one cannot. Unknown keys read as sensitive |
| Link routes sit behind re-authentication | Linking decides who can see an entity's facts. That is an access change, and access changes ask for the password |
| Out-of-scope ids answer 404 | A 403 confirms existence |
| Cross-Odoo consolidation is designed for but **disabled** | The owner's addendum: no automatic consolidation across independent connections until the methodology is approved. Nothing in M1 consolidates anything |
| `coverage_status` is unwritable through the jurisdiction API, and naming it is a refusal rather than a silent drop | A client that sent it has misunderstood what the field is. Dropping it leaves the misunderstanding in place, and the next screen shows a compliance figure for a country nobody has researched |
| `has_coverage` is presented beside `coverage_status`, not instead of it | Three of the nine states mean a figure can be trusted. "Not unknown" is not the question, and a client computing the distinction itself will eventually compute it differently from the server |
| A jurisdiction's `currency_code` is checked for shape, never for membership in `currencies` | MCC-10's rule is right for a currency that *labels a money figure*: an invented code falls back to two decimals and renders a dinar wrongly. A country's statutory currency is a different thing — a fact about that country, true whether or not this installation has ever synchronised it. §6 names Syria and Iraq as research targets, and a membership rule would make them unrecordable. The exemption is only safe while the field stays a label: `ModuleBoundaryTest` forbids `app/Domain/Legal` from importing the Money module at all, and `JurisdictionApiTest::the_legal_http_layer_never_turns_a_jurisdiction_currency_into_a_money_figure` says the same of the Legal controllers. When a statutory amount is computed in a jurisdiction's currency, membership must be checked **there** |
| No `reauth` on any jurisdiction route | Re-authentication here guards an access change or an act whose consequence leaves the building. A jurisdiction is neither: it names a place and grants nobody anything, and §29 says in as many words that a "jurisdiction filter is not an authorization grant". The acts that *are* guarded are the ones that put a text or a rule in force |
| Removal is refused by a model event, not only by the controller | A controller guard holds for one caller. `JurisdictionRetention`'s `deleting` hook holds for a console script, a queued job and a tinker session too — the same shape `ConnectionRetention` already uses |
| An authority is addressed as `{jurisdiction}/authorities/{authority}` and a mismatch is a 404 | The pair is the identity. A 403 would confirm that the authority exists somewhere else, and an unscoped lookup would let a curator edit another country's registrar through a URL they guessed |
| A sensitive fact's `source_note` is masked with its `value`, and `source_note_masked` is published | A note typed beside a shareholding names the shareholder. Publishing it while bulleting the value returns the protected name one field lower, on a payload that looks masked. And a null alone cannot say whether there is no note or a note the reader may not have — a screen that cannot tell will show the first |
| The scope opt-out allowlist requires a *kind* the test can verify, not just an entry | An allowlist whose only requirement is "be on the list" excuses the tree instead of describing it. Four kinds, each with a mechanical check: re-checks the grant here, creates a row no scope could hold, probes existence and cannot return a row, or is the scope's own derivation |
| The duplicate-registration query is unscoped, and its message names nobody | The index it mirrors is unscoped. The conflicting entity is often one the reader cannot see — precisely the case the 500 was hiding. That a government-issued number is already claimed is what an owner needs to resolve a duplicate; which entity holds it is a company fact §29 keeps out of a validation message |
| A version's immutability is a database trigger, not a service rule | A service rule is bypassed by the next caller; §30's "no silent retroactive rewriting" has to survive a migration script and a console command too |
| `pg_trigger_depth() = 0` on the undeletable trigger | Separates editing history in place (refused) from retiring a source registered by mistake (the cascade from `legal_sources`, permitted). Without it, an accepted version would make its own source undeletable |
| Both digests computed inside the registry, never accepted from the caller | A checksum somebody else calculated is a claim about a checksum, and the approval is bound to it |
| Teh marbuta is **not** folded to heh in normalisation | ة and ه distinguish Arabic words. Folding them would report two different sentences as the same text, which is the one error this function must not make |
| `fetch_allowed` is unreachable from any create or update payload | Otherwise a caller claims a law exists and authorises the platform onto that host in one request. §8 asks for the fetch to be separately authorised, and separately means a second route, a second permission and a second password |
| Withdrawal is a status change and the reason goes to the audit log | The accepted row is frozen. Editing it to record why it was withdrawn is exactly the retroactive rewriting §30 forbids, however well meant |
| `Redactor::array()` lets named digest keys through, on an exact hex shape | An audit trail whose every digest reads `[redacted]` cannot say which text an act was about. The shape test, not the key name, is the control; `Redactor::string()` is unchanged |

The last row is the only change M1b made outside `app/Domain/Legal` and its routes. It is a
widening of what the audit trail may record, not of what any reader may see.

Added by M2a:

| Decision | Reason |
|---|---|
| The rule is a tree of typed nodes, never a string anybody runs | §6 forbids "arbitrary code, SQL, eval or model-generated executable scripts". It is what makes §7's permission for a model to *propose* a rule safe: the worst a malicious proposal can do is fail validation |
| No arithmetic in the grammar | A computed threshold is a question about the evidence. Putting the arithmetic in the rule would make the rule the place where a number is invented |
| Kleene's logic, with both truth tables asserted cell by cell | §9's "no implicit conversion of unknown to not applicable" is broken on the first line of a boolean interpreter, because `false` is what a missing value becomes the moment anything coerces it |
| Every child is evaluated even once the answer is settled | The trace is the deliverable. A reader asking why they are registered for VAT is owed the state of every condition, not the ones visited before the answer was decided |
| A unit mismatch is refused, never converted | Converting needs a rate, and a threshold decided by an unstated rate is a figure the engine invented. It is also why `Legal` does not import `Money` |
| A malformed *expression* throws; malformed *evidence* is reported | A stored rule was validated before writing and frozen once active, so a bad one is corruption. Evidence arrives at run time from a simulator or a model, so a bad figure is news rather than a bug |
| A pack is keyed `(jurisdiction, topic, test_only)` | §6 wants per-topic independence, and a synthetic pack that could be promoted to a real one would make §33's first and second acceptance clauses the same clause |
| `applicability` outcomes carry no fields at all | A rate riding along on a yes/no is a rate nobody approved as a rate — and it would still be displayed |
| `day_of_month` stops at 28 | A statutory "last day of the month" is an anchor with an offset. Writing it as 31 is how a February deadline becomes a date that does not exist |
| Periods and anchors are closed vocabularies | "Annually", "yearly" and "per year" in three packs are three strings nothing can group, and a coverage report that cannot group them reports three regimes where there is one |
| `country_packs.jurisdiction_id` restricts, unlike every older legal FK | A body of law belonging to no country is still readable, still cited, and answers for nowhere — worse than a refused delete |
| Coverage is derived on every publication and withdrawal, never stored by a caller | §4's "No coverage means unknown, not 100% compliance" is true only while the field that says what is known is moved by the thing that knows |
| `superseded`, `unavailable` and `unsupported` are absent from the coverage rank | A superseded pack is history; the other two are findings *about* a country rather than coverage *of* it. Ranking them would let a failed research attempt raise a country's stated coverage |
| `refreshCoverage()` writes only on a difference | An unchanged publication that still bumped `updated_at` would show coverage moving on a day it did not, and a reader comparing two reports would hunt a change that never happened |
| `reviewed` counts as coverage, before anything is published | It is a true and different thing to say from both "unknown" and "in force": somebody has researched and reviewed this country's law. What is not in force is reported separately, by `is_active` on the version |
| Publication and activation are each two requests, not one | The approval has to be bound to a digest of what exists *before* it is granted. A single endpoint leaves nothing for it to have been granted against, so "changes invalidate approval" could only be a claim |
| `takeResponsibilityFor()` is its own route, not a flag on activation | Signing for a model's reading of the law is an act with a name and a person attached. A boolean on another request would make it a side effect of something else |
| A simulation is offered on drafts | Seeing what a rule would answer before it is law is the point of writing it down. It writes nothing, and the verdict is returned beside the version's own status so a draft's answer cannot be read as a determination |
| `CoverageIsDerivedTest` nets assignments, not every mention of the column | An allowlist of eager-load select lists churns on every column added to a `with()` and catches nothing. The assignment shape is how every write in this codebase is spelled |
| The 201 lives in the method the route names, not in a shared helper | `OpenApiResponseContractTest` reads the controller method a route points at, so a status behind a delegate is a status the document cannot learn — which is the failure mode that test exists for |

- **Two authorisations for one fetch, held by different people, and the allowlist is matched against
  the stored `fetch_host` rather than the URL as given.** §8 says "separately authorized,
  allowlisted". A source's own URL is somebody's claim about where a law lives, not a permission to
  go there; and a URL can be edited after permission was granted, so the host that was authorised is
  the one recorded at the time. A URL moved to a host the operator *does* allow is still refused.
- **Redirects are followed by hand, not by the HTTP client.** An allowlist is worthless if the first
  hop can hand the fetcher anywhere. `allow_redirects => false`, and each hop re-runs scheme, host,
  allowlist, resolution and address checks, so a chain is refused at the hop that leaves rather than
  at the end.
- **Every resolved address is judged, not the first.** A host answering with one public and one
  loopback address is refused outright. Which address a client would have picked is not a decision to
  leave to chance.
- **A refusal is a named reason, never an exception.** The caller is a scheduled job whose whole
  purpose is to record what happened; an exception from inside one is a stack trace in a log, and a
  reason is a row a reviewer can read. The vocabulary is closed — fourteen reasons in
  `FetchOutcome::REASONS`, the same fourteen in a CHECK constraint, and `refused()` throws on a
  fifteenth — because the column is read by grouping.
- **`legal_source_checks` is a table, not two more columns on the source.** A change is detected by
  comparing two digests and the comparison has to be reviewable, which needs the version it was
  compared against and both digests on the same row. A mutable column would also erase, on the next
  check, the evidence that anything ever differed.
- **`changed` is a nullable boolean, and the database enforces the three values.** NULL is "this
  check could not answer", never "no change". `legal_source_checks_change_is_answerable` refuses
  `false` on a refused check, so §1's rule against converting an unknown into a no survives a caller
  who forgets it — and the negative check above shows it firing.
- **Recording the observation and moving the health columns are one transaction and not separable.**
  A caller able to do one without the other could record a fetch that left `monitoring_state` saying
  something else, or move the state with no row to say why.
- **A revoked `fetch_allowed` records nothing at all, rather than a refusal.** Writing a refused
  check would increment `consecutive_failures`, and three of those read `unreachable` — a claim about
  an authority's site caused by a decision taken in this building. "Nobody has authorised a fetch" is
  not an outage. Logged on the `security` channel instead.
- **`withdrawn` is never written or overwritten by a check.** It is a statement about the
  publication, and a 200 from a URL does not undo it.
- **The check cadence is its own setting.** `recheck_hours` (24) is how often the platform looks;
  `staleness_days` is the window a reviewer gave the source. Driving one from the other would mean a
  source with a thirty-day window was first looked at on day thirty — the first day it could possibly
  be reported stale.
- **The batch has an order as well as a ceiling.** `last_checked_at` ascending with never-checked
  first, so a registry larger than `batch_size` rotates through itself rather than half of it never
  being looked at. A ceiling without an order is a quiet way to never check some sources.
- **The job takes one try.** A failed fetch is a fact about the source worth recording, not a
  transient to paper over, and a retrying job would hit an authority three times for one scheduled
  check and record one row describing the third attempt.
- **Acknowledging a difference costs the curator's permission, not `legal.approve_rules`.** It puts
  no text in force. Deciding the difference *is* an amendment goes through `versions.accept`, which
  costs the approval and the password again, and already worked.

### M3a — obligations (§9)

- **Three vocabularies, never derived from one another.** Applicability is what the law says,
  compliance status is what is true of the work, lifecycle is where the work has got to. The
  temptation is to compute the status from the applicability; the reason not to is that `unknown`
  applicability has no corresponding status at all except "we do not know", and any mapping would
  have to invent one. Three CHECKs keep them apart.
- **The deduplication key begins with the legal entity.** §9 lists the components and not their
  order. Beginning with the entity is what makes two entities' identical duties two rows; a key
  beginning with the rule would have made the second entity's obligation overwrite the first's, and
  the unique index would have been the thing that did it.
- **`trigger_key` is NOT NULL with a `''` default.** A nullable column in a unique index makes every
  row distinct in PostgreSQL, so a nullable `trigger_key` would have left the identity index
  enforcing nothing while looking as though it enforced everything.
- **The evidence requirement is a trigger, not a service check.** A CHECK cannot count rows in
  another table. Putting it in `ObligationRegistry` would have left every other writer — a
  controller, a fixture, a migration, psql — able to call an obligation compliant with nothing behind
  it, and §9's "pending approval is not proof of fulfillment" is the sort of rule that has to hold
  against the careless path as well as the deliberate one.
- **Evidence carries its entity, and a two-column foreign key.** `legal_obligation_evidence` names
  both the obligation and the entity, referenced against `legal_obligations (id, legal_entity_id)`,
  which is why that second unique index exists beside the primary key. It makes attaching one
  entity's receipt to another entity's obligation a database error rather than a code review.
- **Only three rule kinds can create an obligation.** Filing requirement, record keeping,
  registration threshold. A rate, a penalty, an exemption, a due date and a bare applicability
  describe the law rather than a duty, and nobody can be non-compliant with a rate. The other five
  are read by M4's calculations and M3b's deadlines.
- **No deadline is derived in M3a.** A filing requirement states a form and a frequency; the date is
  a separate `due_date` rule, and linking the two needs its own design, evidence and review. An
  obligation therefore carries its period and no `due_on`. The alternative — deriving a plausible
  deadline from the period's end — would have put an invented statutory date on a screen, and §9
  forbids adjusting a real one on so much as "a generic holiday assumption".
- **A fiscal year with no `fiscal_period` fact is declined, not assumed.** January is a guess, and a
  guessed year start carries a guessed year end and a guessed filing deadline behind it.
- **A scalar read of a multi-row fact kind is refused where several rows are in force.** The
  alternative is picking the newest, which reads as the entity's position and is not one. The cost is
  that a rule asking "is any of your markets in this list?" cannot be answered at all today, which is
  recorded as a limitation rather than worked around, because the fix belongs in the expression
  language and needs review.
- **The field a rule input reads is a written table, not a convention.** `RuleInputs`' key list is
  closed and has no `fact_field`, so either the mapping is written down in one reviewable place or it
  is guessed per call. `FactEvidence::ANSWERS` is that place.
- **`compliance_status` is the engine's only while the lifecycle is `draft`.** Applicability is about
  law and facts and is always refreshed; status is about work, and once someone has picked the work
  up it is theirs. A nightly job that reset `under_review` to `pending` every night would be
  reporting its own opinion as the reviewer's.
- **An unchanged obligation is not written.** Not merely "no duplicate is created" — no `UPDATE` is
  issued, so `updated_at` and `determined_at` go on meaning what they say. This is the difference
  between idempotency as a property and idempotency as a claim, and it is what the `jsonb` key-order
  defect had quietly broken.
- **The scope is lifted at the engine and the job, never inside `FactEvidence`.** Read from a request,
  `FactEvidence` sees exactly what the requester may see; read from the scheduled walk it sees
  everything, because the walk lifts the scope around itself. One place to look for the lift, and a
  simulator reaching that class from a controller cannot quietly read another entity's facts.
- **`runUnscoped` now has an allowlist of its own, with two checkable kinds.** `given_its_subject`
  means the method names one entity the caller chose, so its boundary was decided by whoever chose
  it. `enumerates` means the method lists entities for a schedule — the one thing that cannot be
  handed a subject — and is held to writing nothing at all, so it may choose what to look at but
  never what to change. A method that both enumerated and wrote would be picking its own scope and
  then acting on it, which neither kind permits.
- **One job per entity.** The alternative is one job for the estate, which is one timeout away from
  leaving half the estate evaluated against this week's law and half against last week's.
- **`$tries = 1` on the evaluation job.** A re-run is free, because the engine writes nothing when
  nothing has changed, so a retry buys only the chance of racing the next scheduled run.
- **`legal_obligations.jurisdiction_id` is `RESTRICT`, the second in the schema.** It cannot be
  nulled — it is part of the identity index — and an obligation detached from the country whose law
  imposed it would be a duty owed nowhere. The jurisdiction guard refuses the delete and the
  inventory tells the owner how many obligations are holding it up.
- **Daily at 03:20, not hourly.** What an entity owes changes when the law changes, a fact is
  recorded or a period turns over, and none of those happens on the hour.

### M3b step 1 — deadlines (§9)

- **A filing names the rule that dates it; nothing is inferred from a key's shape.** `dated_by` is an
  optional field on the filing requirement's own reviewed outcome. A runtime naming convention was
  the obvious cheap alternative and is the one failure mode nobody would catch: a mis-linked deadline
  renders as a confident date.
- **The rule is pinned, the version is not.** An authority moving a deadline must not require a new
  version — and a new approval — of every filing requirement that depends on it.
- **The key's shape and the key's referent are checked by different layers.** `RuleOutcome` stays
  pure so a pack importer can validate an outcome with no database; the registry asks the question
  that needs rows.
- **One regex for a rule key.** `RuleOutcome::KEY_SHAPE` is now the only definition and
  `LegalRuleRegistry` refers to it. Two copies would eventually disagree, with the registry accepting
  a key the outcome then refuses — or the reverse, which is worse.
- **A dating rule is evaluated, not merely read.** Only a `yes` yields a date. A `no` or an `unknown`
  is recorded as the reason there is no deadline, because publishing the outcome of a rule whose
  condition was never established is how a deadline comes to rest on an assumption.
- **The absence of a date carries a reason.** `applicability_reason['deadline']` names it. A blank
  date with no reason reads as something nobody got round to; §9 asks for the absence to be as
  explainable as the date.
- **Six anchors, and the other three refused by name rather than approximated.** An anchor the
  platform holds no record of — the day a notice arrived, the date on one invoice — produces no date
  and says which anchor stopped it.
- **The offset order is fixed and documented**: month, day, months, days. Not incidental, because the
  orderings disagree by weeks.
- **Months clamp rather than roll over.** One month after 31 January is 28 February. A convention,
  and listed as one in §9's limitations.
- **No weekend or holiday shift, and the basis says so explicitly.** The sentence a reader sees ends
  with the fact that none was applied, so an unexpected Friday deadline reads as the law rather than
  as a bug.
- **The timezone is inherited down the jurisdiction chain, and its absence blocks the date.**
  Geography, not law. No zone anywhere in the chain means no date, never UTC.
- **A deadline's provenance is a foreign key, not a sentence.** `due_rule_version_id` with
  `ON DELETE RESTRICT`, and a CHECK refusing a date without it. `due_basis` remains the human half.
- **Only filing requirements fall due.** A retention span and a crossed threshold are not deadlines.

### M3b step 2 — the obligation surface (§9)

- **No route sets a status by itself.** Evidence and the move to compliant travel in one request.
  Two endpoints would be two writes that can disagree, and the one that gets forgotten is the
  evidence.
- **The scope is the model's, so a refusal is a 404.** No controller filters by entity; the scope
  means the row was never in the query, and `show` cannot distinguish "gone" from "not yours" — which
  is the point.
- **Three axes, three fields, no derivation and no dash.** A presenter that flattens `unknown` to an
  empty cell has made the conversion §9 forbids, in the one place no engine test would see it.
- **`overdue` is computed on read.** A stored flag would be wrong from the moment the clock passed
  midnight until something rewrote it, and the thing that would rewrite it is a nightly job — so the
  flag would be correct for twenty-three hours a day at best.
- **The absence of a deadline is a field, not a blank.** `no_due_date_because` is presented beside the
  empty date.
- **The API states §9's compliance conditions before the trigger does.** The database refuses a
  compliant obligation with no evidence, but as a 500. `markCompliant()` refuses it with a reason.
- **Evidence survives a refused status move.** It is a record of something that happened; the caller
  is told which half succeeded.
- **`markCompliant()` mirrors the CHECK rather than exceeding it.** A manual obligation has no rule
  version and its provenance stands in place of one. An API stricter than the constraint it protects
  is a bug that looks like caution.

### M3b step 3 — the task half of the workflow primitive (§7)

- **A task stores no statutory date.** Two dates that can disagree will, and the statutory one loses
  when the nightly run re-dates the obligation and the copy on the task does not move. Read through
  the subject, every time.
- **A null date names its reason.** Reading through a scoped relation can answer null because the
  caller cannot reach the subject, which is not the same as no deadline. Four named absences, so a
  screen cannot print "on schedule" over a gap.
- **The no-duplicate guarantee is a partial unique index, not a lock-and-check.** The scan that opens
  most tasks is the one the scope hides everything from, so the guarantee has to live where no scope
  applies. Partial on the live states, or the platform stops working in its second quarter.
- **`openFor()` lifts the scope for one lookup, and the lift is provable rather than argued.** A
  task's scope is derived from its subject, so holding the subject entails holding its tasks. A test
  holds the premise.
- **The assigner is a required argument.** A nullable one defaulting to the assignee would record a
  false attribution for every caller that passed nobody. Self-assignment is written explicitly.
- **Settled is terminal.** New work is a new task; §9's history of what was decided under the rules of
  the day needs the record of the work to survive too.
- **`TaskBoard` is the only writer**, because several CHECKs describe states only reachable in pairs.
- **A task's jurisdiction is derived from its subject too**, so the one piece of denormalisation here
  cannot disagree with the thing it was copied from.

### M3b step 4 — the Control Tower and the task surface

- **No compliance figure is stored, and an architecture test holds it.** The alternative — a
  `compliance_score` column refreshed nightly — is cheaper to read and wrong at every moment between
  refreshes, with no way for a reader to tell which moment they are in. `ControlTowerIsDerivedTest`
  checks three things rather than one: no table stores such a figure, nothing anywhere assigns one,
  and the single file that names them contains none of seven write verbs. Its fourth test asserts the
  Tower still publishes those figures, so the suite cannot go green by the figures disappearing.
- **The score has three unavailable-or-estimated outcomes instead of one number.** §4's sentence
  ("no coverage means unknown, not 100% compliance") is a statement about *meaning*, so it is held in
  the type rather than in a comment: `no_legal_coverage` and `no_obligations_on_record` are different
  sentences to a reader and a percentage cannot be rendered from either. Coverage that is partial, or
  an applicability still undecided, makes the figure `estimated` with a basis in both languages. `ok`
  is reserved for nothing-excluded, which on a real tenant will be rare and should be.
- **Three new `Unavailable` reasons rather than reuse of a near-fit.** `no_legal_coverage`,
  `no_obligations_on_record` and `not_yet_measured`. `data_not_available` would have covered all three
  and told the reader nothing about which, and these three carry different actions: commission a pack,
  run the evaluation, wait for a feature. The cost is five hand-written lists kept in step across two
  languages and three platforms, which `UnavailableReasonCoverageTest` enforces.
- **The score publishes its denominator and carries no weights.** A weighted composite cannot be
  traced from the screen back to the rows, and an owner asking "why is it 72%" deserves an answer
  better than a weighting table. One ratio over one stated population, with both exclusion counts
  beside it. A test pins the absence of weights, because this is the kind of thing a later change
  adds in good faith.
- **The money figures are absent by name, not by omission.** `not_yet_measured` rather than `0.00`,
  because a zero in a tax-liability field is a claim this platform cannot support, and present-but-
  withheld rather than removed, because a missing key reads to a client as a zero too. The permission
  answer deliberately wins over the measurement state: telling a reader without the permission that a
  figure is "not yet measured" would leak the roadmap, and `not_permitted` is the honest answer to
  what they asked.
- **Opening a task lives on the obligation; reading the board lives on its own route.** `scopeOf()`
  can only scope a subject it can resolve, so a generic task-creation route taking `subject_type` and
  `subject_id` would be an invitation to pass something it refuses. And "what is everyone working on"
  is not a question about one obligation, so it is not a sub-resource of one.
- **The task request cannot carry a due date at all.** It accepts `target_on` — an intention — and
  the statutory date is read through the subject on every read. The column does not exist on `tasks`
  and the route does not accept the field, which are two halves of the same decision made in step 3
  and honoured here.
- **The presenter always emits `deadline_absence` beside `statutory_due_on`.** A null date has four
  distinct meanings and one of them is "the caller cannot reach the subject". Printing that as "no
  deadline" is a false clean bill at the scale of a single row, and the only way a client can
  distinguish them is if the server says which.

### M3b step 5a — the navigation shell (§35, §3)

- **§3 migrates navigation, not API routes.** The four tax endpoints stay where they are, on their
  own gates. Reasons, in order of weight: §3 says reuse the existing tax routes and services in the
  same breath as it forbids duplicated tax modules, and a second path to one controller method is a
  duplicate; a route inside the centre gated by `legal.view` would hand tax figures to every legal
  reader, and one gated by `finance.view_tax` would put a finance permission inside the centre's
  gate, which `every_route_in_the_centre_is_gated_by_legal_view` exists to prevent. So
  `OUTSIDE_THE_CENTRE` is not a list to empty; it is a list of four routes with a standing reason,
  and the reason is now stated in the file and pinned by a test. The comment that previously called
  it a work order was wrong and has been corrected.
- **The module list is data, not markup.** Three things must agree on what the centre contains. A
  list in a module that all three import cannot disagree with itself.
- **A module is a link, not a tab.** Deep links are a §35 requirement; a tab strip of buttons has no
  URLs to link to.
- **`/admin/tax` redirects rather than 404s.** An owner with the old URL bookmarked, or an old mobile
  build deep-linking into it, lands on the screen rather than on an error. The redirect declares no
  permission of its own — the destination does — and a new test refuses any redirect whose
  destination has none.
- **Unmeasurable figures are a list, not tiles.** Six of §4's twenty-three cannot be measured yet. A
  tile with no number in it reads as a failure to load; a labelled line with a sentence beside it
  reads as what it is. This is the honest-unavailability rule applied to layout rather than to a
  payload.
- **Whole sentences are translated, not fragments.** Any sentence containing a figure is one key with
  placeholders. Concatenating translated fragments around a number works in English and silently
  reorders in Arabic, which is a correctness bug in a bidirectional product, not a cosmetic one.

## 9. Known limitations

**Found while designing M5b, in code that has already shipped, and each verified by reading the
file rather than taken on report.** None is caused by M5b; M5b is what made them visible, because it
had to settle the same question — when may a lower bound answer determinately — and then found the
same question already answered the other way elsewhere.

- **The integer count read fabricates one direction, exactly as a set operator would.**
  `FactEvidence` answers an `integer` input over a multi-row kind with `count($facts)` — the rows in
  force — as a bare integer with no qualifier. A rule asking `compare(shareholders, '<', 3)` of an
  entity with two recorded shareholders is therefore answered a determinate **yes**, which asserts
  that no third shareholder exists that nobody recorded. It is the same §9 violation M5b exists to
  prevent, in shipped and tested code. The sound half is genuinely sound — `|H| >= 3` does imply
  `|T| >= 3`, so `>= 3` answering yes and `< 3` answering no are both fine — and the test that pins
  the behaviour (`a_kind_that_records_one_row_per_thing_answers_how_many`) asserts the shape of the
  evidence rather than a verdict, so correcting it is a correction and not a weakening. **Fixed as
  M5c**, with the same machinery, because shipping scrupulous set operators beside a count
  read that fabricates the same answer would be incoherent.
- **§4's approval binding does not cover `inputs`.** `expression_digest` is a digest of `expression`
  alone, and `LegalRuleRegistry::activationPayload()` carries `legal_rule_id`, `rule_key`,
  `version_id`, `version_label`, `expression_digest`, `outcome`, the effective dates and the cited
  source versions — and **not `inputs`**. The freeze trigger protects `inputs` only once a version
  is `active`. So between an approval being granted and the activation being performed, a version's
  declarations can be rewritten — swapping a `fact_key` from `licensed_activity` to
  `actual_activity` changes what the rule asks while the digest the approver signed is unchanged.
  M5b routed around it by putting the set question inside the expression, which is the right
  placement independently; it does not close the gap. **Fixed as M5c**, in both payloads — the
  same gap existed in `CountryPackRegistry::contentDigest()`, which folded in each rule's
  `expression_digest` and nothing about the declarations it reads.
- **The scalar trace carried the evidence value into a persisted, served trace.** **Fixed** under
  the owner's evidence-privacy decision. `ProtectedEvidence` classifies from the declaration and
  `RuleEvaluator` writes `•••` instead of the value, for every reader — masking is not a permission
  check, because a reader-dependent trace would make a verdict depend on who asked and both §9's
  re-runnability and `ObligationRegistry`'s idempotence rest on it not doing that. The classification
  asks `LegalFactKey::isSensitive()` and keeps no list, so it cannot disagree with the mask applied
  everywhere else, and it covers the integer row count by the same line (a count of an entity's
  shareholders discloses as surely as a name). Existing rows are redacted by a one-time migration
  that classifies through the same class and **fails closed** on a leaf it cannot classify. What is
  lost is stated: for a pre-policy row there is no record of which fact rows were read, and a dump
  taken earlier still holds the values.
- **One corrupted stored rule aborted an entity's whole evaluation.** **Fixed** under the owner's
  fault-isolation decision. The obligation is recorded as `unknown` with a named reason rather than
  declined, because a declined rule writes no row and a row that is not there is an obligation the
  Control Tower does not count — §4's false clean bill reached by omission. The reason is a fixed key
  and never the exception's message, the walk reports `complete` on every line, and `incomplete`
  names the rules a curator must repair.
- **Nothing renders a rule trace.** No code in `app/`, `tests/`, `backend/resources/js` or
  `mobile/lib` reads any `rule_trace_*` key. The eighteen sentences in each language file — twelve
  shipped earlier, six added by M5b — are displayed by nothing today. §7 makes the trace a
  deliverable, so this is editor work still owed, scoped here against a known gap rather than
  discovered later.

**The owner's privacy decision, carried out — and the historical exposure, reported separately as
they asked.**

Every real owner-specific identifier is out of the working tree and replaced by a synthetic
equivalent. Each one was verified present before it was replaced, and each is now asserted absent by
`NoLiveOdooHostTest`, which no longer watches four runtime files but **walks the whole repository**:

**The old values are deliberately not written here.** This document is in the public repository and
is itself in scope; naming them to record that they were removed would undo the removal, and
`NoLiveOdooHostTest` refused this very table until they came out, which is the guard working. The
owner knows their own identifiers, and the shape of the mapping is what a reader needs.

| What it was | What it is now | Where it was |
|---|---|---|
| The live Odoo tenant | `your-company.odoo.example` | 44 occurrences in 39 files — the architecture diagram, five documents, V3's own Arabic owner report, thirty agent definitions |
| A staging tenant on Odoo's own hosting | `your-company.odoo.sh` | one test's expectation of hosting detection |
| The Odoo database name | `your-company-db` | a connection header's expected value, and three documents |
| The owner's Kuwait company | `Cedarline Medical Supplies` | `DemoDatasetGenerator`'s first `res.company` row, and every fixture derived from it |
| The owner's UAE company | `Cedarline Trading FZ` | the second, likewise |
| Both companies' contact addresses | `ops@cedarline.invalid`, `ops@cedarline-trading.invalid` | the same two rows; already on the reserved `.invalid` domain |
| A brand slug naming the Kuwait company | `cedarline-pharmaceuticals` | one fixture |
| The production API host | a build-time `--dart-define` | `Env.apiBaseUrl`, **compiled into every build of the Flutter app** |

**The customer names were checked and left alone, with evidence.** Eighty-eight distinct
customer-like names appear in the screen fixtures, and the Arabic ones read as real people —
`مريم العنزي`, `لطيفة السالم`, `سارة الشمري` and so on. They are generated:
`DemoDatasetGenerator` holds the surname list at line 347 and combines it with a given-name list,
which is also where every English name (`Pearl Bay Polyclinic`, `Gulfline Wellness`, `Orion
Pharmacy`) comes from. Replacing synthetic names with other synthetic names would be churn across
forty fixtures and every golden screenshot, for nothing. The generator's author was already careful
in the ways that matter: `.invalid` email domains, `KW-DEMO-100001` tax numbers, sequential phone
numbers. The company **names** were the one thing left, and they are the ones replaced above.

**A fifteenth identifier was found after that sweep, and the sweep is why it was found late.**

The table above was produced by looking for hosts, database names and company names. A **document
reference** is none of those, so an invoice reference the owner had sent in a screenshot during the
P1 investigation survived in fourteen places across `ErrorScrubber.php` and four of its test
files. The irony is exact: those are the privacy tests, and the hostname and
e-mail address sitting beside it in the same fixture strings had both been anonymised to
`synthetic-example.test`. Whoever anonymised the line anonymised two of its three identifiers.

Both it and the neighbouring reference used in one docblock to show two faults grouping together
are now `INV/2099/...` values, which keep the shape the scrubber's own regex must match — a
prefix, slashes and a digit run — while being unmistakably not real documents. **The old values
are not written here, for the reason given above:** this file is public and in scope, and
`NoLiveOdooHostTest` refused this very paragraph until they came out of it, which is the guard
working twice in one change.

**And the guard was widened rather than the strings merely changed**, because fixing fourteen
occurrences and leaving the hole open means the next screenshot's reference lands in the next
fixture. `NoLiveOdooHostTest::no_file_names_the_owners_own_business()` now forbids both references
over the whole tree — named in that file, which is the one place they belong, exactly as the
hosts and company names above are. Negative check 233: putting one back fails that test.

**Historical exposure, stated plainly.** This was published. It went out with OPS2 (`2712dac`) and
stayed through OPS3, OPS4 and OPS5 — roughly a day of this session's work — in a repository that
is public by the owner's own instruction. Anyone who cloned or browsed it in that window could
have read it, and **GitHub keeps the old commits**: the reference is still reachable in this
branch's history and in the two merged into `main`. It is **not** removed from history, because
the owner's instruction on that is explicit — *"Do not rewrite Git history or force-push"* — and
because rewriting a public branch's history does not retract what has already been fetched. What
is exposed is one invoice reference: a prefix, a year and a sequence number, with no customer, no
amount, no product and no company attached to it in any of the fourteen places it appeared. That
is the honest assessment of the harm, not a dismissal of it.

**Then a four-lens sweep found three more, and each had escaped for a different reason.**

Having found one thing the earlier sweep missed, assuming it was the only one would have been the
same mistake twice. Four searches ran in parallel, each looking a different way — document
references, hostnames and URLs, names and parties, figures and credentials — and each candidate
was then given to a second reader told to **refute** it. That second pass earned its keep: it
killed two document-reference candidates with real evidence (both are Odoo's own out-of-the-box
sequence formats, and the repository's own demo generator emits the same shapes), and it cleared
the 1,200 and 240 quantities, which belong to P1's arithmetic and are the figures that
investigation is *about*.

Three survived.

| What it was | Why the guard missed it | What it is now |
|---|---|---|
| The second company's real name **in Arabic**, in `tools/screens/fixtures/me-longnames.json`, in both `name` and `odoo_name` | The sweep matched Latin strings. A company name written in Arabic is not one — and the company beside it in the same fixture had already been anonymised | The synthetic brand, in Arabic, same length and shape |
| The production API host's **brand stem**, as `erp.<brand>.example` in `ServerIdentityTest` | The reserved `.example` suffix made it a synthetic *host* while leaving the real brand in place. The convention is `your-company`: the stem comes out, not just the suffix | `erp.your-company.example` |
| A live, registrable Kuwaiti commercial domain, named twice in `docs/v2.1/VERIFICATION_GAP_REGISTER.md` | The **tests** were corrected during the V2.1 review. That review's own register went on naming the original in order to record that it had been removed — in a file that is itself public and in scope | Described by shape, not named |

The third is the same error as the exposure note above, made two documents apart and nine months
of work earlier. A register of removed identifiers is the single most likely place for a removed
identifier to survive, because naming it feels like diligence.

All four — the document reference, the Arabic brand, the host stem and the live domain — are now
in `NoLiveOdooHostTest`'s blocklist, which walks the whole tree. Negative checks 233–236: putting
any one back fails that test. **The Android application id is deliberately not in the list**: it
carries the brand, but it is the identity the app ships under in the Play Store, public by its
nature, and changing it would orphan every installed copy.

**Two identifiers were kept deliberately**, and the reasons are written into `docs/RELEASE.md` where
somebody preparing a build will read them:

- **`com.premiercare.premier_dashboard`**, the bundle identifier. It is public by construction —
  visible on both store listings to anybody who opens them — and permanent: changing it after an
  upload orphans every install and starts a new app. Scrubbing it would cost the owner their app to
  hide something already on a store page.
- **The product's own name.** `premier-dash`, `Premier Dashboard`, the `premier:` artisan prefix and
  the `premier_dashboard` database. That is what this repository *is*; the decision was about
  identifiers that are unnecessary, and a product cannot be unnamed.

**Historical exposure, which no edit to the tip can undo.** Rewriting history was explicitly not
authorised and a force-push would be worse than the disclosure, so the git history still holds all of
it:

| Identifier | Commits that touched it | First appeared |
|---|---|---|
| The live Odoo tenant | 2 | 2026-12-18 |
| The Kuwait company's name | 4 | 2026-12-18 |
| The production API host | 2 | 2026-12-18 |
| The staging tenant | 1 | 2026-12-18 |

Anybody who cloned this repository before today has all of it, and so does any fork, any mirror and
any cache GitHub keeps. What the scrub achieves is that a reader of the repository *as it stands*
finds none of it, and that nothing puts it back. **What it does not achieve is undisclosure**, and
saying otherwise would be the fabrication this tracker is written to avoid. If the owner wants the
history clean the only honest route is a new repository with no history, which is a decision with
its own costs and is theirs to take.

**Carried over from §13's P1, because this is where a reader looks for them:**

- **The same deposit defect is still live on sales order lines.** `sale.order.line` carries an
  `is_downpayment` of its own, this mirror does not request it, and `sales_order_items` has no column
  for it. So the home dashboard's `units_sold` and the four order-line quantity metrics —
  `ordered_qty`, `qty_delivered`, `qty_invoiced` and the undelivered remainder — count a deposit line
  as one unit of a service product, exactly as the invoice side did. It is the same shape of error
  and the same fix: the field as an optional request, a nullable column, one predicate, the
  companions carrying it. It was not done here because the owner's report was about an invoice and
  because this container cannot verify a second Odoo field's availability against a live instance —
  the invoice-side claim about where `is_downpayment` lives was wrong once already in this work and
  was removed rather than guessed at again. `PhysicalQuantityFilterTest::QUANTITY_FIGURES` records
  that `ProductMetrics` reads `sales_order_items`, so the day the column exists the guard says which
  figure needs it.
- **An invoice's own screen shows a quantity the analytics deliberately does not count.** A deposit
  line renders its quantity of 1, because that is what Odoo's document says and the screen is the
  document. The dashboard counts nought for it, correctly. An owner reconciling one against the
  other finds a discrepancy with nothing on the screen to explain it. Closing that means the line
  payload carrying whether it counts as goods and both clients drawing it — and a field served and
  never drawn is the defect listed two bullets down about units, so it is recorded here rather than
  half-done.
- **The removal ceiling is a share of a table, and a share is a crude measure of belief.** A
  reconciliation that retires a quarter of `invoice_items` because a quarter of the invoices really
  were deleted is refused, and a pass that retires 24% because a company was unticked is not. The
  ceiling buys a pause on the removals large enough to notice, not a judgement about which removals
  are real — nothing in the mirror can make that judgement, because Odoo's answer is the same either
  way. What the ceiling does achieve is that the largest mistakes stop being silent.
- **An undo cannot restore what a pass retired before the ceiling existed.** It can: those rows carry
  a `removed_at` like any other and `odoo:mirror-repair` lists them. What it cannot do is tell a
  correct retirement from a mistaken one in that history — the owner decides, with the pass's date,
  its count and the sync job beside it.
- **The repair is a console command and has no screen.** An owner who wants to undo a pass needs a
  shell. The authorisation to *make* a large removal is on the administrative route, where the owner
  already is; the undo is not, because a screen that restores rows in bulk is a screen that can be
  pressed by accident. Whether it should have one is a judgement for the owner and is not recorded
  as a decision in §10, because nothing is blocked on it.

- ~~**Down-payment invoice lines are still counted as goods.**~~ **Closed.** The mirror now requests
  `is_downpayment` on the invoice line as an optional field, stores it as a nullable boolean, and
  `InvoiceItem::physicalQuantityPredicate()` is the one predicate every quantity measure reads it
  through. The row is deliberately kept: a deposit and the deduction that cancels it both belong to
  the document's revenue, and dropping either half would make the invoice total disagree with Odoo.
  Only the quantities leave it out. Where an instance does not carry the field the answer is null
  and the line is still counted — silence treated as a deposit would drop ordinary sales from every
  quantity — and the new `down_payment_invoice_lines` condition in the Data Quality Center reports
  those rows as an unknown instead of a clean bill.
- ~~**`InvalidUnitConversions` does not look at `invoice_items`.**~~ **Closed.** All three of its legs
  now read one declared list of line tables — sales order lines, invoice lines, purchase order lines
  and stock moves — instead of naming tables leg by leg. Two of the three read `sales_order_items`
  alone, so a unit with no convertible reference used only on invoices was reported as *not in use*,
  and a line measured outside its product's conversion group was reported on an order and not on the
  invoice raised from it. `invoiced_qty` and `returned_qty` are now named among the metrics the
  condition affects. A cost posting still in the mirror is deliberately left out: it is
  `non_commercial_invoice_lines`' finding, with the same remedy, and two findings about one row
  invite the owner to act on the wrong one.
- ~~**The invoice detail screen does not yet carry SKU, unit of measure, discounted unit price, tax
  or total including tax.**~~ **Closed.** What remains of that requirement is the separate
  journal-items view, which §12 is now.
- **Two web pages still throw away a unit the server sends them.** `OrderController::show()` and
  `PurchaseOrderController::show()` have served `unit`, `unit_basis` and `unit_unavailable_reason`
  on every line since the sales and purchase line fix, and `OrderDetailPage.vue` and
  `PurchaseOrderDetailPage.vue` read none of the three — a line of forty cartons reads as forty
  pieces on both. The handset draws them now, because `_Line` is shared by every record it renders,
  so the two web pages are the only surfaces left that do not. The invoice page's `#cell-quantity`
  template is the treatment to copy: `sentence: true` on the column so the cell takes `.figures`
  and not `.num`, the figure in a `<bdi>`, the unit after it, and an em dash with
  `t('orders.unitUnknown')` as its title where neither the line nor its product records one. Found
  while building the invoice line; not part of it.
- **A comment on the handset states something false about the server.**
  `mobile/lib/models/odoo_admin.dart:351` says the host-approval rows are *"counted because
  `ConnectionRetention::holdsData()` counts them"*. `holdsData()` iterates `SCOPED_TABLES` and
  `odoo_host_approvals` is not in that list — it is in `CONNECTION_RECORD_TABLES`, deliberately,
  under a docblock explaining that an approved-but-never-synced account must not read as holding
  data. The count the handset actually parses is `connection_records_total`, which is a different
  figure. Belongs with §13's P2, which is where that table is being worked on.

- The Legal & Compliance Center has **no user interface yet**, on either Web or Flutter. M1 is the
  server-side identity foundation. §3's single main navigation entry arrives in M3 and is finished
  in M9.
- No country has any legal content. `jurisdictions.coverage_status` starts at `unknown` for every
  row and stays there until M2b puts a researched, sourced, approved pack behind it. **A country
  that exists in the table is not a country that is supported.** M2a built the tables a pack lives in
  and the engine that reads it; not one pack, version or rule row exists in any environment.
- `legal_entity_registrations.filing_period_days` is nullable on purpose: where the filing period
  has not been researched it is null, not a guessed number.
- **The jurisdiction registry has no seed data and no seeder.** Not one row exists, in any
  environment. M1c built the API to curate it; filling it is M2's researched, sourced work, and a
  seeder written before then would be this platform asserting facts about countries nobody has
  checked. `jurisdictions.name_ar` is nullable in the schema and **required** by the registry, which
  is safe only while no row predates the registry — if a seeder or an import is ever added, the
  column needs a backfill before it can be made NOT NULL.
- **A jurisdiction's lineage is walked, not queried.** `Jurisdiction::lineage()` lazy-loads one
  ancestor per level, capped at twelve. §6's registry is country, level, sub-level, zone deep, so
  that is three or four queries on the deepest read this platform has. If a country is ever modelled
  more deeply than that, the walk wants a recursive CTE.
- **Deleting a jurisdiction still cascades to its authorities**, by `ON DELETE CASCADE`, and an
  Eloquent event cannot see a cascade. The hole is closed one level up instead: a jurisdiction
  holding even one authority is refused outright, so the cascade is unreachable through any Eloquent
  path. `JurisdictionRetentionTest::nothing_cascades_into_a_jurisdiction_so_its_guard_always_fires`
  is what keeps the rest of it true, and pins every delete rule the refusal was written against. A
  raw `DELETE` in psql bypasses all of it, which no application code does.
- **Masking is per field, and the field list is the control.** `presentFact()` masks `value` and, since
  M1d, `source_note`. Everything else it returns is metadata about the record rather than the fact: a
  key, a provenance, two clocks, a confidence. If a field is ever added to that payload, decide
  explicitly which side of the line it falls on — there is no mechanism that decides for you, and the
  `source_note` leak is what one field on the wrong side looks like.
- **The rule engine is unreachable.** Nothing routes to it: there is no controller, no registry
  service and no HTTP surface over the pack tables, so the only callers are the tests. The engine is
  verified in isolation and unverified in composition — that composition is M2b's first task, and
  `CountryPackRegistryTest` is where the gate and the constraints get tested together.
- **A rule's `inputs` declaration is validated but not yet bound to anything.** `RuleInputs` checks
  that a `fact`-sourced input names a declared `LegalFactKey`; nothing yet reads a
  `legal_entity_facts` row to fill it, and nothing computes a `derived` input. Until M4's evidence
  layer exists, every real evaluation would answer `unknown` with every input in `missing` — which is
  the correct answer, and not a useful one.
- **`RuleExpression` has no `between` and no arithmetic, and this will be felt.** A banded rate table
  is expressible only as several rules or as nested comparisons. That is deliberate (§2 of
  `docs/v4/RULE_ENGINE_AND_SOURCE_VERSIONING.md` says why), but when M4 meets a progressive tax it
  will want a band shape, and the answer is to grow the grammar in a reviewed commit rather than to
  add a free-text field beside it.
- **The trace is data and has no renderer.** `RuleVerdict::trace` carries reason keys and their
  parameters; the `legal` language files have no entries for them yet, because the screen that reads
  them does not exist. A key with no translation is an untranslated screen, so the keys and the
  language entries have to arrive together in M2b.
- **Erasing a user is refused while a verified or consumed record bears their name.** `User` is
  soft-deleted everywhere in this codebase, so this does not arise today. But a hard delete — an
  erasure request, a console script, a future purge — is refused by
  `approvals_consumption_follows_approval`, `legal_entity_companies_verified_is_attributed` or
  `legal_entity_facts_verified_is_attributed`, as a raw constraint violation with no readable
  message. That is the deliberate direction of failure (§5 explains why), but the message is
  missing and the erasure path that will need it does not exist. When it is built the options are:
  refuse with a reason naming the rows, or denormalise the name into a `*_by_label` column and then
  null the key. **Not** relaxing the CHECK.
- **The fetcher is built (M2c), and one of its defences is reasoned about rather than proven.** The
  `CURLOPT_RESOLVE` pin that closes the DNS-rebind gap — judging a host's addresses and then handing
  the *name* to an HTTP client judges one answer and fetches another — is **not exercised by any
  test**, because `Http::fake()` replaces the transport and no curl option reaches curl. Every check
  above it is driven and asserted. On a transport that ignores the option, the name is sent and the
  gap is open. Stated in `SourceFetcher`'s docblock, in `SourceFetcherTest`'s and here.
- **`premier.legal.fetch.allowed_hosts` is empty by default, so a fresh installation fetches
  nothing** however many sources carry `fetch_allowed`. That is the intended direction — the
  operator's authorisation is a separate decision from the reviewer's — but it means a reviewer who
  grants a fetch and sees nothing happen has to be told to ask an operator, and no screen says so
  yet. `isStale()` still returns false where no staleness window was set, which is "nobody decided
  how often to check" and not "this is current".
- **A fetched text is never stored, only its digests.** Storing every fetched copy of every
  monitored gazette would be a mirror of the web, and the digest is what a later citation is checked
  against. The consequence: a reviewer told "this differs" can see *that* it differs and not *how*,
  until somebody records the new text as a draft version by hand. The semantic diff below is the
  other half of the same gap.
- **A detected change raises no notification.** It lands in `legal_source_checks` with
  `changed = true` and `reviewed_at = null`, is listed by `GET sources/pending-changes`, and is
  logged on the `security` channel. Nobody is told. §9's obligation lifecycle is where a legal change
  becomes something a person is *asked* to act on, and alerting from the monitor would put the
  comparison in front of a reviewer before the queue that holds it exists. Until M3, a reviewer has
  to look.
- **Semantic diff is not implemented.** §8 asks for change detection "by normalized hashes **and**
  semantic diff". The normalised hash is built and tested; the semantic half is not. A change that
  rewords a rule without changing its wording's normalised form — a renumbered article, a
  restructured sentence carrying the same obligation — is reported as a change by hash, which is the
  safe direction, but no diff explains *what* changed. That explanation is M2's.
- **`SourceRegistry::hasMeaningfullyChanged()` returns `null` where nothing is in force**, and every
  caller must keep that apart from `false`. "Never read" and "unchanged" are different answers, and
  collapsing them would report a source nobody has ever accepted as current. One test pins it.
- **An accepted version's `source_note` cannot record why it was withdrawn.** The column is frozen
  with the rest of the content, so the reason lives in the audit row for
  `legal.source_version.withdrawn`. A reader looking only at the table sees a withdrawn version with
  no reason beside it. That is the correct trade (§30), and it means any UI showing a withdrawal has
  to read the audit trail to show its reason.
- Link verification is a two-person act by convention and re-authentication, not yet by the
  four-eyes guard. `ApprovalGate` now has one, and the link routes do not use it: linking is an
  access change rather than an external act, and routing it through an approval would mean an
  entity could not be linked until a second person existed. Recorded as a decision, not an
  oversight.
- **Evidence for a simulation is supplied by the caller; nothing yet derives it.** `RuleInputs`
  declares three sources — `fact`, `derived` and `supplied` — and only `supplied` has a path today.
  A rule declaring a `derived` input (a rolling twelve-month turnover, say) can be written, reviewed
  and activated, and a simulation of it will answer `unknown` with that input named as missing until
  the derivation layer exists. That is the honest answer rather than a wrong one, but it means no
  rule is yet answered from the business's own figures.
- **`uncite` reports `unknown:legal_source_version_id` as 404 for a citation that exists under a
  different rule version.** The registry checks whether the pair exists, not whether the text does,
  so a caller who has the wrong rule and the right text sees the same answer as one who has an
  invented text. Both are "not here", and distinguishing them would say whether a text exists to a
  caller who named the wrong rule. Recorded because the status code reads as a stronger claim than
  the check makes.
- **A rule's `simulate` endpoint costs `legal.view` alone.** Running a draft against made-up evidence
  reveals the draft's thresholds to anybody who may read the centre — which they may already read
  through `rules.show`. It is listed so the decision is visible rather than assumed: if a draft ever
  needs to be narrower than its pack, the route is where that is enforced.
- **The pack and rule lists are unpaginated**, like the sources and entities before them. A country
  has a handful of topics and a pack a handful of rules. A jurisdiction with hundreds of rules would
  need paging here, with the total, and the Country Builder's coverage view would need it first.

### M3a's limitations (§9's obligations)

- **No obligation has a deadline.** M3a derives what is owed and for which period; it does not derive
  when. A `due_date` rule exists in the DSL and nothing links one to the filing requirement it dates,
  so `due_on` is null on every obligation the engine writes. The calendar §9 asks for cannot be built
  until that linkage is designed and reviewed, which is M3b's first job. Nothing invents a date
  meanwhile, and the `legal_obligations_due_date_carries_its_zone` CHECK is what keeps that true.
- **There is still no screen.** Fifty-six `api.v1.legal.*` routes exist and obligations have none of
  them: nothing reads an obligation over HTTP, on Web or Flutter. The engine writes rows a person
  cannot yet see.
- **"Is any of ours in this list?" cannot be expressed.** `RuleEvaluator`'s `in` compares one held
  value against a list of literals, not a set against a set. So a rule like "do you sell to any
  country outside the GCC?" cannot be written, and the multi-row fact kinds — markets, customer
  countries, shareholders — answer only "how many". Extending the expression language is the fix and
  it needs its own review; `FactEvidence` returning an arbitrary row instead would have been worse
  than the gap.
- **`derived` inputs are never answered.** Every rule input sourced from a computed figure — turnover
  over a rolling twelve months, the one a registration threshold actually turns on — comes back as
  `nothing_computed_it_yet`, so such a rule's verdict is honestly `unknown`. M4's financial engine
  computes these under its own review. The consequence is worth stating plainly: **a VAT
  registration threshold cannot be evaluated yet.** The engine will record the obligation as unknown
  and name the missing input; it will not guess from the accounting mirror.
- **No currency-denominated fact exists.** Not one of the seventeen fact kinds records a money
  amount, so a `decimal` input declaring `currency:AED` is never answerable from a fact at all. That
  is by design — money comes from M4's derived figures with their own units and precision — but it
  means `FactEvidence`'s decimal path is exercised today only by a shareholding percentage.
- **The engine evaluates one entity at a time, with no batching.** Each entity's walk re-queries its
  jurisdictions' packs and rules; two entities in the same jurisdiction repeat that work. Fine at the
  scale of an owner's estate and wrong at the scale of a tenant with thousands, which this platform
  is not. Worth a cache keyed by jurisdiction and date if it ever is.
- **Obligations are generated for the period containing the date asked about, and no other.** A
  history is not back-filled. An entity onboarded today gets this quarter's obligation, not the
  sixteen quarters before it, and nothing pretends otherwise. Whether past periods should be
  generated — and from what date, given that the rule versions covering them may not exist in the
  pack — is a question for M3b with the calendar.
- **`premier:evaluate-obligations` has never run against real data**, because no pack, version or
  rule row exists in any environment. Everything in §6 was proven against fixtures the tests build.
  The command and its schedule are verified to queue the right entities and to be idempotent; they
  have not been verified to produce a correct obligation from a real country's law, and cannot be
  until a researched pack exists.

### M3b step 1's limitations (deadlines)

1. **The month-end convention is clamped, not reviewed per jurisdiction.** One month after 31 January
   is 28 February here. Most statutes this platform has seen work that way, but it is a convention
   this code chose rather than a rule anybody approved. A jurisdiction that rolls forward needs its
   own reviewed rule, and until one exists its deadlines in the last three days of a long month could
   be a day or three early.
2. **No weekend or holiday shift at all.** Deliberate, and correct under §9 — but it means a deadline
   shown as falling on a Friday or a public holiday is the statutory date, not the date an authority
   would actually accept a filing on. The jurisdictions that move such a deadline do so by law, and
   that law has to be entered as a `due_date` rule before the platform reflects it.
3. **Three anchors resolve to nothing.** `event_date`, `notice_date` and `invoice_date` need a record
   of the event, which no table holds. A pack using one produces filings with no deadline and the
   anchor named as the reason.
4. **`registration_date` refuses an entity registered twice in one jurisdiction** rather than
   choosing. Correct, but it means a data-entry duplicate presents as a missing deadline, and nothing
   yet points the reader at the duplicate.
5. **A fixed date takes its year from the obligation's period.** For a quarterly filing with a fixed
   annual date this produces the date in that period's year, which may already have passed when the
   obligation is derived late in the year. Whether a passed fixed date should roll to the next year is
   a question about the statute, not about the arithmetic, and no rule states it yet.
6. **Nothing yet warns that a deadline has passed.** `due_on` is recorded and the status stays
   `pending`; the escalation to `at_risk` or `non_compliant` by elapsed time is M3b's later steps and
   the Control Tower's.
7. **A superseded dating rule leaves its dates in place.** An obligation keeps the
   `due_rule_version_id` it was computed from until the next evaluation refreshes it. The nightly run
   does refresh it, so the window is one day — but a correction published today does not retro-date
   obligations until tomorrow's run, and nothing yet re-dates them on demand.

### M3b step 2's limitations (the obligation surface)

1. **No route derives obligations on demand.** The nightly `premier:evaluate-obligations` is the only
   thing that writes derived obligations, so a newly onboarded entity shows none until the next run.
   Deliberate for now — an on-demand evaluation endpoint is a write that costs real time and wants its
   own rate limit — but it means the first day of an entity's life looks empty rather than pending.
2. **A superseded dating rule leaves its dates until the next nightly run.** The surface shows what
   was last derived; nothing re-dates an obligation on request.
3. **No assignment route.** `owner_id` is presented and set as a side effect of recording evidence or
   closing, but there is no endpoint that assigns an obligation to a person. That belongs with the
   task half of the workflow primitive, which is the next step.
4. **No pagination cursor, only page numbers.** Fine at the scale obligations reach per entity; a
   tenant with tens of thousands would want a cursor.
5. **Filters are exact matches, not ranges or sets.** One status, one topic, one jurisdiction at a
   time, plus a due-date window. The Control Tower may want several statuses at once, which is a
   query-shape change rather than a new concept.
6. **Evidence cannot be withdrawn.** There is no delete, which is right for an audit trail, but there
   is also no way to mark a piece of evidence as entered in error, so a mistake stays on the record
   with no correction beside it.

### M3b step 3 — the task half of the workflow primitive (§7)

1. ~~**Nothing in production opens a task yet.**~~ **Closed in step 4.** `POST
   /api/v1/legal/obligations/{obligation}/tasks` is the caller: a person taking responsibility for a
   named duty, which is the only subject `scopeOf()` can scope.
2. ~~**Tasks have no HTTP surface.**~~ **Closed in step 4.** Four routes, five language keys in both
   languages, and OpenAPI entries for each.
3. **`scopeOf()` knows one kind of subject.** An obligation is legal-entity scoped; anything else is
   refused by name rather than defaulted to `global`, which is the safe direction but means the four
   other task kinds the enum declares — `source_review`, `rule_review`, `registration_renewal`,
   `general` — cannot actually be opened against anything yet. Each needs its scope rule written when
   its caller arrives.
4. **A target date is not validated against anything but its own shape.** A target in the past is
   accepted, and so is one years away. `targetMissesTheDeadline()` reports the one comparison that
   matters and no screen reads it yet.
5. **Progress is a claim about work, not about compliance**, and nothing downstream reads it. A task
   at 99% says nothing about whether the obligation is met; only `ObligationRegistry::markCompliant()`
   can say that, and it requires evidence.
6. **No notifications, no escalation, no reminders.** §7's workflow is assignment and progress; the
   nudging it implies is not built and is not scheduled here.
7. **`LegalEntityScopeOptOutTest` does not cover `TaskScope` lifts.** It scans for `runUnscoped` and
   `withoutLegalEntityScope`, so the `withoutGlobalScope(TaskScope::class)` in `TaskBoard::openFor()`
   is outside its allowlist — as any `ApprovalScope` lift would be. The lift is argued in §5 and held
   by a test, but it is not held by the architecture guard, and widening that guard to cover the two
   model-level scopes is worth doing when a second lift appears.

### M3b step 4 — the Control Tower and the task surface (§4, §7)

1. **Six of §4's twenty-three indicators are not measured.** Three money figures — estimated tax
   liability, potential penalty exposure, legal cost forecast — and three others: open cases, audit
   readiness, legal health. Each returns `not_yet_measured`. The figure is honest and the screen will
   say so, but §4 asks for the numbers and this does not supply them. Penalty exposure needs penalty
   schedules in the packs; tax liability needs §13's calculation engine; cases need a case register
   that does not exist; and the two composites are deliberately *not* averaged out of what is
   available, because an average over three missing inputs hides which three. Nothing is estimated
   from anything in the meantime.
2. **Nothing here is cached, by decision, and it has not been measured under load.** The figures are
   counts and two grouped counts over one tenant's obligations. On a tenant with a hundred thousand
   obligations that may be slow, and the fix at that point is an index, not a snapshot. No benchmark
   has been run, and none is claimed.
3. **The Control Tower has no screen.** It answers a route. §35's navigation shell is step 5 and the
   figures are shaped for it, but nothing renders them on web or either handset, so §4 is not finished.
4. **`as_of` is the server's today, not the entity's.** Overdue and due-soon compare against one date
   for every jurisdiction in scope. An obligation in a zone a day behind can read as overdue for a few
   hours before it is. The obligation carries `due_timezone` and the honest fix is to compare per
   entity; it is not done, and the figure's `meta` publishes the `as_of` it used so the discrepancy is
   at least visible rather than silent.
5. **`due_soon` is a fixed thirty days.** `DUE_SOON_DAYS` is a constant, not a setting, and
   jurisdictions differ in how much notice a filing really needs. It is published in the response's
   `meta` so a client is never guessing which window it is looking at.
6. **The figures' linked id lists truncate silently.** Each count that carries `obligation_ids` caps
   the list at fifty (`LINK_LIMIT`) and publishes no flag saying it truncated, so a reader holding
   fifty ids beside a count of four hundred has to infer the cap from the numbers. The count itself is
   always exact; it is the list beside it that is partial. (`GET legal/tasks` does paginate — fifty a
   page, two hundred maximum, with `assignee` and `subject` eager-loaded — so the board itself is not
   affected.)
7. **A target that misses its statutory deadline is reported but not counted.** The task presenter
   emits `target_misses_the_deadline` on every row, so a client can show it — but **no Control Tower
   figure counts them**, so nothing aggregates "how many duties are we planning to be late for", which
   is exactly the question §4's dashboard exists to answer. Adding that figure is cheap and was left
   out deliberately: it is a judgement about what the screen should lead with, and step 5 is where the
   screen gets designed. Progress likewise feeds nothing downstream; only
   `ObligationRegistry::markCompliant()` can say a duty is met, and it requires evidence.

### M3b step 5a's limitations (the navigation shell)

1. **Every unmeasured row repeats the same opening clause.** `Unavailable::describe()` prefixes a
   generic sentence ("this figure is not counted yet…") before the specific reason, so the six rows
   in the "not measured yet" list each begin the same way. The prefix is right in a payload read by
   one client and repetitive in a list of six. It was left alone because `describe()` is shared with
   every other screen that reports an unavailable figure, and changing it to suit this layout would
   change those. The section's own explanatory note was removed instead, since it said what each row
   already says.
2. **The centre has one real module and one migrated one.** `/legal` and `/legal/tax` are what exists.
   The remaining modules §35 names arrive with the milestones that can fill them honestly; until then
   the strip shows two pills, and for a reader without the tax permissions, none at all.
3. **The Flutter half of §35 is not built.** Step 5a is web only. The mobile navigation entry and the
   Control Tower screen are step 5b/5c, and until they land the parity §35 requires is not met. No
   Dart changed in this step.
4. **The tax page and the tax read API disagree about who may read tax.** The page requires
   `admin.view` + `admin.manage_settings`; the read API requires `finance.view` + `finance.view_tax`.
   This predates V4 and was not introduced or widened here — the migration carried each gate across
   unchanged — but a reader holding the finance pair and not the admin pair can call the API and
   cannot open the screen. It is recorded in §10 as an owner decision rather than resolved by
   guesswork, because either direction changes who sees tax settings.

## 10. Outstanding owner decisions

Recorded here so that development does not stop on them, as the addendum directs.

1. **Cross-Odoo financial consolidation.** The architecture is to be extensible, the calculations
   are to stay disabled, and the methodology and authorization policy need the owner's explicit
   approval before anything consolidates. Nothing in the code consolidates across connections today.
2. **Account recovery.** A colleague who loses both their phone and their recovery codes currently
   has no path back. A secure, owner-authorized mechanism needs: identity verification,
   re-authentication by the authorizing owner, an audit trail, a notification to the account's own
   address, and a delay or second approver so a single compromised owner session cannot take an
   account over. No insecure administrative bypass of MFA will be built, whatever the convenience.
3. **Who may read tax settings.** The tax *page* requires `admin.view` + `admin.manage_settings`;
   the tax *read API* requires `finance.view` + `finance.view_tax`. Both predate V4 and the
   navigation migration carried each across unchanged, so nothing was widened — but a reader holding
   the finance pair and not the admin pair can call the API and cannot open the screen it feeds.
   Resolving it means deciding which of the two is the intended audience for tax settings, which is
   the owner's call and not a technical one. Recorded rather than guessed.
4. **Who may read a tax or an inventory account in the ledger.** `LedgerDisclosure` discloses five
   account shapes — expense, income, receivable, payable, liquidity — each behind its own finance
   permission. **Two legs of an ordinary invoice are in none of them**: the tax, which posts to a
   liability, and the valuation half of the cost of a sale, which posts to a current asset. So the
   journal items of an invoice read three of five rows to the most privileged account on the system,
   and the rows shown do not balance. The list says so rather than hiding it, in a count and a
   sentence on both surfaces. Closing the gap means deciding who may read those accounts and adding
   segments for them — a permission decision, not a technical one. **Nothing has been widened**, and
   no segment was invented to make the figures look tidy. Raised by §13's P1; recorded rather than
   guessed.
5. **Whether this installation may reach a private or internal Odoo endpoint, and under what
   policy.** The report says *"private or internal self-hosted endpoints must require an explicitly
   approved security policy"*. There is no such policy, so the capability does not exist:
   authorising a host does not get it past `HostGuard`'s address check, and a name that resolves
   into a private, loopback, link-local or reserved range is refused whoever authorised it. That is
   the safe order — the policy first, then the capability — and it means a self-hosted Odoo on an
   internal network cannot be reached today. Stated rather than quietly enabled. Raised by §13's
   P2.

## 11. Release conditions carried forward from V3

Both remain open and must stay in this file until they are met.

1. **Real deployment verification of the updated application image.** Not done. Not fabricated.
   Requires the owner's authorization to deploy.
2. **Repetition of the performance benchmark on the original benchmark hardware.** Not done. The
   figures from the original run stand as the figures from the original hardware; this container is
   not that hardware and any number measured here would not be comparable.

## 12. Exact next implementation step

**§13's P2, owner-managed authorization of Odoo hosts.** P1 is closed: the data, the line detail and
the journal items are all built, verified and committed, and what it still owes is recorded in §9 and
§10 rather than left implicit.

The owner cannot add an Odoo account without editing an environment variable, and the report says in
as many words that they must not have to. The design, established by reading the source:

There are **two** notions of an allowed host and only one of them has an interface. `HostGuard`
reads `config('odoo.allowed_hosts')` from `ODOO_ALLOWED_HOSTS` and nothing in the product writes it.
`HostApprovals` is per-connection, database-backed, has `approveHost`/`revokeHost` routes behind
`admin.manage_odoo`, a section in `OdooPage.vue`, sixteen tests in `HostApprovalTest`, and a
migration that grandfathers pre-existing connections with `state = 'grandfathered'`. The fix is a
second, database-backed source for the **first** of those, **unioned with** the environment variable
so that existing deployments keep working, reusing the approval pattern that already exists rather
than building a second one beside it.

**Never by disabling the allowlist or weakening SSRF protection**, which the report forbids
explicitly. Owner or admin permission plus password reconfirmation; HTTPS only; hostname
normalisation; DNS and resolved-IP validation; rebinding and redirect protection; a persistent audit
trail; immediate revocation; strict connection and company isolation. A private or internal endpoint
needs an explicitly approved policy, and an arbitrary user-supplied URL is never authorised
automatically.

**One verified gap to close with it.** The Legal fetcher pins the resolved IP —
`SourceFetcher.php:96-102` passes `'curl' => $this->pin($url)` with the comment *"Pinned to the
address judged safe"* — and **the Odoo path does not**. That is the actual DNS-rebinding exposure
the report asks about, and it is a difference between two fetchers in the same codebase rather than
a missing feature.

Then the guided flow the report enumerates: name and URL, authorise the host, detect version and
capabilities, decide whether a database name is required, credentials, connectivity, read-only
verification, company discovery, company selection, activation. **For an Odoo 19 JSON-2 connection
an omitted database name must stay supported** — the previously resolved mandatory-database-header
defect must not come back.

Still unexamined and worth looking at first: how the allowlist is cached, how the database name is
validated, and whether `HostGuard` runs before a connection row exists.

**Do not modify or disturb a working connection.** Existing credentials, company mappings,
synchronisation history and financial data are preserved; Odoo stays read-only; nothing is reset.

**M3b is closed.** Its handset half followed the three rules step 5a paid to learn, and each of
them earned its place again: a figure's `state` decides where it may appear — four negative checks
hold it — a sentence containing a figure is one translated key with placeholders, and the figure
list is data both clients read in the same order. One rule did not transfer and was learned here
instead: a percentage is not money, and the handset has a guard that says so.

**Next is M4 to M10 per specification §33**, and the eight documents of §34 that do not yet exist.

M3b's one open question for the handset: it draws no module strip, because one module is reachable
from a phone and a strip of one tab makes the centre look fuller than it is. When a second module
arrives on the handset, the strip arrives with it, and the module list should become data there as
`lib/legalModules.js` is on the web — the web's test holds its tabs to the router's own permission
table, and the handset will want the same.

What the rest of M3b must not do: present an AI reading as a verified legal fact; show a jurisdiction
with no pack as compliant; let an obligation's status be set to `compliant` by anything but a person
acting on evidence — `ObligationRegistry::markCompliant()` is the only path, and it states its three
conditions with reasons; copy a statutory date onto anything that can then disagree with the
obligation; or print a figure's `value` without reading its `state`.

The traps that will cost the most time are in `docs/v4/RESUME_HERE.md`, which now lists thirty-one. The
newest is what the journal view paid for: **a model query in a test runs under a closed company
scope until something resolves a context**, so an Eloquent `count()` or `delete()` in a test's
arrange step silently touches nothing and the test then passes for the wrong reason. Use the query
builder there. Before it, P1's two: a scope that adds an `or` is auto-wrapped by Eloquent, so assert
the grouping on the raw-builder path where nothing protects you; and `display_type` is NOT NULL on
`account.move.line` from Odoo 16.0 but nullable on `sale.order.line`. Before those, step 5a's:
`Brick\Math\RoundingMode` is an **enum**, so `RoundingMode::HalfUp`, never `HALF_UP`; permissions
are asked with `$user->hasPermission($key)` and **never** with Laravel's `can()`; a negative check
written against text that is not in the file leaves the suite green and proves nothing; `UiCard`
puts its slot inside `card__body`; concatenating translated fragments around a figure renders
correctly in English and in the wrong order in Arabic; and `pkill -f "artisan test"` leaves the
PHPUnit child alive, so the next suite deadlocks against a process you believe you killed.

## 13. Owner-reported production corrections — the priority queue

Two issues were reported by the owner during V4 and are registered here, as instructed, as priority
production-related corrections. They are ahead of the remaining V4 milestones in §12 and behind the
checkpoint that was already in flight when they arrived, because the instruction was to register them
and execute them "at the next safe checkpoint without abandoning existing work".

**Nothing in this section is a finding.** Neither issue has been investigated yet. What is recorded
is what the owner reported and what will be looked at — the hypotheses are the owner's own and are
written down so the investigation can refute them, not so it can confirm them.

**A note on what this file may contain.** The reports named a production Odoo host, a database name,
a customer, an invoice number, and the quantities and prices on its lines. **None of those appear
here or anywhere else in this repository, and none may.** The repository is public. The shape of the
defect is recorded; the owner's commercial data is not. Fixtures written for either task will be
synthetic.

### P1 — Invoice lines and quantity accuracy (data integrity)

**Priority: first.** The owner's reason is recorded because it also sets the order: V4's legal, tax
and compliance intelligence is derived from the same commercial and financial records, so a quantity
that is wrong underneath it makes every figure above it wrong in a way no legal rule can catch.

**Reported.** An invoice renders six lines for two products — three lines per product. Per product,
two lines are positive and one is negative, and one of the positives is cancelled exactly by the
negative. The monetary subtotals therefore reconcile and the invoice total is right. **Quantities do
not**: a naive sum over the displayed lines counts each product's quantity three times.

**What that means, stated carefully.** The symptom is at minimum a presentation defect — accounting
rows are being shown on a commercial invoice view. Whether it is *also* an aggregation defect, i.e.
whether the analytics engine sums the same rows and inflates product quantities everywhere, is the
first thing to establish and is **not yet known**.

**The owner's hypotheses**, to be tested and individually refuted or confirmed with evidence:
importing `line_ids` where `invoice_line_ids` was meant; treating COGS entries, stock valuation
adjustments, tax lines, receivable/payable lines, payment-term lines, rounding lines or down-payment
lines as commercial product lines; repeated or retried imports creating duplicates; Odoo record ids
not scoped per connection; a SQL join multiplying rows; sale-order, invoice and inventory quantities
added together as if independent; sign misinterpretation; discount or subtotal arithmetic; failure to
distinguish refunds, credit notes and cancellations.

#### Root cause — found, reproduced, and failing in a test

This part is no longer a hypothesis. It was established by reading the source and is reproduced by
`tests/Feature/Sync/CommercialInvoiceLinesTest.php`, which is built from synthetic figures only.

**`App\Domain\Sync\Mappers\InvoiceLineMapper` decides what a sale is by asking the wrong
question.** It asks Odoo for `account.move.line` rows matching
`[['product_id','!=',False], ['move_id.move_type','in',<invoice types>]]`, and then in `map()`
discards only those whose `display_type` is `line_section` or `line_note`. Everything else becomes a
row in `invoice_items` carrying a quantity, a unit price and a subtotal.

Carrying a product was taken as sufficient evidence of being a sale. **It is not.** Where stock is
valued at the point of delivery, Odoo posts the cost of the sale onto *the invoice move itself*: a
debit to Cost of Goods Sold and a credit to Stock Interim. Both halves carry the product, because
Odoo must record what was costed, and **both carry the quantity**.

So one sale of N units arrives as three rows of N.

**Why money is right and quantity is wrong.** The two cost halves are equal and opposite, so they
vanish from every monetary total. The revenue figure, the invoice total, the tax base — all correct,
all still correct today. Quantity is the one column where a cancelling pair does not cancel, because
both halves carry a *positive* quantity. A `SUM(quantity)` therefore returns a whole multiple of the
truth: a plausible number, in the right units, with nothing about it that looks like an error.

**Why no test caught it, which matters as much as the defect.** Two independent reasons:

1. `IncompleteInvoiceLines`, the Data Quality Center check that exists precisely to catch invoice
   lines disagreeing with their invoice, compares **money**. On this data it passes, because the
   money does reconcile. The check is structurally blind to the one column that is wrong.
2. `DemoDatasetGenerator` does model cost of goods sold — but as a **separate move**, named
   `COGS/<invoice>` with `move_type` `entry`. `InvoiceLineMapper::domain()` filters on
   `move_id.move_type in <invoice types>`, and `entry` is not one, so the demo data cannot produce
   this shape. Every fixture in the suite describes the arrangement where the cost entry is its own
   document; the owner's instance uses the arrangement where it is not. **The code path was never
   exercised, by anything.**

**The reproduction**, three tests, from synthetic data — 1,000 units sold at 5.000 less 20%, costed
at 1.500:

| Test | Today |
|---|---|
| `the_cost_of_goods_sold_entry_is_not_a_second_sale_of_the_same_goods` | **fails** — 3 rows where 1 was sold |
| `a_quantity_summed_over_the_move_is_the_quantity_sold` | **fails** — 3,000.0 against 1,000.0 |
| `the_money_was_never_wrong_which_is_why_this_was_not_caught` | **passes** — 4,000.000, correct |

The factor of three matches the owner's report exactly, and so does the signature: two positive
lines and one negative per product, the negative cancelling one positive, money reconciling.

**No accounting record is lost by fixing this.** The ledger's own step
(`MapperRegistry`'s `ledger_lines`, `AccountingEntryLineMapper`) reads `account.move.line` with
`'domain' => []` — every line of every move, unfiltered — so the cost halves are already mirrored
into `accounting_entry_lines` and stay there. Narrowing `invoice_items` removes a duplicate, not a
record. This directly satisfies the report's requirement that records needed for financial reporting
be preserved rather than deleted.

**What this does *not* yet establish**, and must not be written up as though it did: the exact
`display_type` vocabulary Odoo 19 uses, which decides what the corrected filter should test; whether
any *other* line kind carrying a product (a down payment, an early-payment-discount line, a rounding
line) is also being mirrored; the full list of screens and metrics affected; and whether the owner's
specific invoice is this case rather than one that merely resembles it — that needs the authoritative
Odoo records, which this container cannot reach.

**What the investigation must produce before any code changes:** a reproducible failing case built
from synthetic fixtures, and evidence of which stage first goes wrong — adapter, sync, mapper,
schema, aggregation, API, or presentation. The owner's instruction is explicit that these are
hypotheses and that evidence comes first.

**Constraints that bind the fix**, from the report:
- Classification must be version-aware and must use `invoice_line_ids` and `line_ids` separately,
  with `display_type`, `move_type` and account classification. **Not every `account.move.line` with a
  `product_id` is a product sale**, and **nothing may be classified by the sign of its price alone.**
- Accounting records required for financial reporting are to be **preserved**, not deleted, merely
  because they must not appear in commercial quantities. The separation is a *view* concern as much
  as a *data* one: a journal-items view for authorized readers, never mixed into the commercial lines.
- Deduplication may **never** key on product name, SKU, quantity or unit price. Identity comes from
  the source record, scoped to its connection.
- The quantity vocabulary must stay distinct — ordered, invoiced, delivered, returned, refunded, net
  of each, purchased, received, on hand, reserved, available. **A financial refund is not a physical
  return.** UoM and packaging conversions apply; company, connection, warehouse and currency
  boundaries hold.
- A UI filter that hides the rows while the analytics engine still sums them is **not** a fix.
- Historical repair, if any is needed, is dry-run first, scoped, idempotent, reversible, audited, and
  **not executed against production without the owner's explicit authorization**. Odoo is read-only
  and is not written to under any circumstance.
- The integrity checks that come out of this belong in the existing Data Quality Center, not in a new
  monitoring system beside it.
- Regression tests must derive their expected figures independently, and each must be shown to fail
  when its protection is removed.

#### What was corrected

**Commit:** recorded in §2 below. **Branch:** `claude/intelligent-wright-6fygyy`. Nothing merged to
`main`; nothing deployed.

The correction is one idea applied at three depths, because the owner's report is explicit that *"a
UI filter that hides the rows while the analytics engine still sums them is not a fix"*.

**1. The mirror stops asking for them.** `InvoiceLineMapper::domain()` gained a third clause,
`['display_type', 'in', ['product', false]]`. Odoo's own answer to "which lines belong to the
document" is the domain on `account.move.invoice_line_ids`; this is that domain, less the section,
sub-section and note markers the mirror has always dropped, plus `false` for an Odoo too old to
answer. Narrowing the domain rather than filtering after the fact is what makes
`SyncRunner::markRemoved()` retire the rows already mirrored, and what keeps `CompletenessVerifier`
honest — it compares rows held against Odoo's `search_count` over this same domain, so a filter
applied anywhere else would have made the mirror look permanently incomplete.

**2. The mirror records what each row was.** A migration adds `invoice_items.display_type`
(nullable, indexed with `company_id`), and `InvoiceLineMapper::map()` writes it and returns `null`
for any row that is not a line of the document. `InvoiceItem::COMMERCIAL_LINE_KINDS` is the single
declaration of which kinds count, with `scopeCommercialLines()` for Eloquent readers and
`commercialLineCondition()` for raw ones. **There is deliberately no backfill in the migration**:
the mirror cannot invent what Odoo said about a row it wrote before it asked, and guessing from the
sign of a price is exactly what the report forbids.

**3. Every reader that counts a line filters.** `FactSource::INVOICE_LINES` (which is where
`invoiced_qty` and `returned_qty` come from, and with them the Data Explorer, forecasts, ABC,
statistics, the returns report and six AI tools), `CustomerProducts`, `InvoiceController::show()`
and the `untaxed_sales` report definition. This is belt and braces on purpose: the read-side filter
makes every figure right the moment the code is deployed, before any synchronisation runs, and keeps
being right if a future mapper change ever reintroduces such a row.

**4. The Data Quality Center answers for it.** A twenty-fifth condition,
`non_commercial_invoice_lines`, registered as *"accounting lines mirrored as invoice lines"* — the
owner asked for *"reusable integrity checks"* covering *"misclassification"* and *"quantity
multiplication"*, *"integrated with the existing Data Quality Center rather than creating a separate
monitoring system"*. One check answers both, because the misclassification is the cause and the
multiplied quantity is its only visible effect. It reports three states, and the third is the point:

| What the mirror holds | What the check says |
|---|---|
| Every live row carries a kind Odoo counts | healthy |
| A row carries `cogs`, or any kind Odoo does not count | **confirmed, high** — with the quantity those rows add |
| A row carries no kind at all | **unknown** — not healthy |

The unknown is not pedantry. `display_type` became required in Odoo 16.0; before that Odoo answers
`false`, which this mirror stores as null, and *every row written before the migration is null too*.
So between deploying this correction and running a full synchronisation, a real installation reads
**unknown for every company** — which is the truth. Reporting it as healthy would tell an owner their
quantities had been verified when nothing had been looked at. Where some other row in the same
company does carry a kind, the finding says the rows merely predate the column; where none does, it
says the two causes cannot be told apart from here.

**5. A check that had been quietly blinded was unblinded.** `IncompleteInvoiceLines` compares the
money, which reconciles, so the cost rows never moved its comparison — but they were counted, and
`IncompleteLines::tolerance($decimals, $lines)` scales with that count. Each cost pair widened the
noise floor by two smallest units of the currency. The join now narrows to commercial lines through
a `narrowLines()` hook on the base class; the regression test is a five-line invoice with a seven
-thousandth gap, which the old tolerance (eight thousandths, counting two cost rows) swallowed and
the new one (six) reports.

#### Verification actually run

| Check | Result |
|---|---|
| `CommercialInvoiceLinesTest` (mapper, 5 tests) **before** the fix | **2 failed** — 3 rows where 1 was sold; 3,000.0 against 1,000.0 |
| `CommercialInvoiceLinesTest` after | **5 passed** |
| `CommercialQuantityTest` (query engine, 3 tests) after | **3 passed, 12 assertions** |
| `DataQualityCenterTest` new condition (6 tests) | **6 passed, 37 assertions** |
| `tests/Feature/Quality` + `DataQualityCoverageTest` | **65 passed** |
| Full backend suite, read-side filters | **5,028 passed, 2 skipped, 0 failed** (52,262 assertions, 950.57s) |
| `vendor/bin/pint --test` | passed |

**Each protection shown to bite when removed** — the report requires this explicitly:

| Protection removed | Result |
|---|---|
| `isCommercialLine()` back to the old `line_section`/`line_note` blocklist | 2 failed |
| the raw-builder grouping in `commercialLineCondition()` | 1 failed |
| `commercialLineCondition()` out of `FactSource::INVOICE_LINES` | 2 failed — 3,000.0 against 1,000.0, and 3,200.0 against 1,200.0 |
| `narrowLines()` override off `IncompleteInvoiceLines` | 1 failed |
| the unknown branch, so an unrecorded kind passes in silence | 2 failed |
| the kind test, so `cogs` counts as a line of the document | 2 failed |

The money test — `the_money_was_never_wrong_which_is_why_this_was_not_caught` — passes before and
after, by construction. It is the assertion that this correction did not move a figure that was
already right.

#### Deploying it on the existing installation

Three steps, in order. **None of them is authorized yet** and none has been run anywhere but this
container's test database.

1. `php artisan migrate` — adds the column and its index. Additive; no data is read or written.
2. Deploy the code. **Every figure is correct from this moment**, because the readers filter. The
   Data Quality Center will report *unknown* for each company until step 3, since no existing row
   carries a kind yet.
3. **A full synchronisation of the invoice lines step — not an incremental one.** Only a full pass
   builds the "seen" set that `SyncRunner::markRemoved()` anti-joins against, and only that marks the
   already-mirrored cost rows `removed_at`. An incremental pass will write `display_type` onto rows
   it happens to touch and will clear nothing.

What step 3 does and does not do: it sets `removed_at` on rows Odoo no longer returns, and records
the count in `sync_jobs.records_removed`. **Nothing is deleted.** The same records remain in
`accounting_entry_lines`, written by the ledger step which reads `account.move.line` with an empty
domain, and the mark lifts by itself if Odoo ever returns them again.

**That was described here as "reversible and audited" and as needing no repair command, and both
claims were thinner than they read.** A pass marks every record Odoo did not return — correct when
records were deleted, a catastrophe when the *read* was narrowed instead by a changed domain, a
permission taken off the integration user, a company unticked in that user's allowed list or a
filter left on a saved search. From inside the synchroniser those are indistinguishable. Reversible
meant "fix the cause and run another full pass", which costs a second full read and does nothing at
all while the cause persists; audited meant a count. So two safeguards were added, and §9 records
what they are:

- **A share of a table that one pass may retire**, past which it retires **nothing** and reports what
  it would have done, in `sync_jobs.records_removal_refused`. The refusal is therefore itself the
  dry run the report asks for: it costs the read and writes none of it. A removal that large is not
  refused for ever — it is refused until a person authorises that pass, with
  `allow_large_removal: true` on the administrative route or `--allow-large-removal` on the console.
  A floor sits under the share so an ordinary Tuesday is not refused.
- **`odoo:mirror-repair`**, which names each retirement pass by the moment it marked and restores one
  of them exactly. Dry run unless `--apply`. It restores and never retires, never deletes, and never
  contacts Odoo.

#### The presentation half: what an invoice line now says

The report asks each commercial line to carry ten things — product, reference, quantity, unit,
unit price, discount, the price after it, net, tax, gross — and adds the condition that decides
all of them: *"if a field is unavailable, present an honest unavailable state rather than
inventing a value."*

Four were already served and two more were served and never drawn. The four that were missing are
the ones that make a line checkable against paper, and three of those are not stored anywhere:

| | Where it comes from |
|---|---|
| product name, reference | `products.name` and `products.default_code`, joined — the line's own `name` is the text as it was *billed* and stays beside it, because a line may have been edited after the product was named |
| unit | the line's `uom_id` where it names one, the product's otherwise — resolved exactly as `OrderController` and `PurchaseOrderController` already resolve it, and always the unit's **own** name, never its category reference, since labelling forty boxes with the reference publishes them as forty pieces |
| price after the discount | `price_unit` less `discount`, which is the arithmetic Odoo itself used to reach `price_subtotal`. Derived from the discount and not from `price_subtotal / quantity`, which is the same figure wherever both exist and undefined on a line of zero quantity |
| tax | `price_total` less `price_subtotal` — the difference between two figures Odoo posted, never a rate applied to a base, which §11 forbids and `TaxRate` explains at length |
| which taxes | resolved from `tax_odoo_ids` through `taxes`, each with `TaxRate::label()`. Not an apportionment of the line's tax between them: that is Odoo's arithmetic |

**The tax has a failure mode worth stating.** `price_total` is *optional* in `ModelRegistry` and the
column is `default(0)` and not nullable, so an instance that does not serve it leaves a line whose
total is zero beneath a subtotal that is not — and the difference is then the whole subtotal with
its sign flipped. A 900.000 sale would print 900.000 of tax. A tax and the base it was charged on
share a sign; a difference that does not is withheld with a reason and the two figures it was
derived from are published untouched.

**Three states that would all print as a dash and are not the same fact.** A unit neither the line
nor its product records; a tax that could not be derived; taxes Odoo recorded as none (`[]`) against
taxes this mirror never read (`null`). The last pair is the one the migration that added
`tax_odoo_ids` already warned about: folding null into `[]` turns a gap in our own history into a
statement about the owner's business. Every surface now keeps them apart in words.

**The lines are ordered.** `invoice_items` has no `sequence` column, so until now the same invoice
could list its lines differently on two consecutive requests — which, on a document somebody is
reconciling by eye, reads as rows appearing and disappearing. Ordered by Odoo's own row id, which
is deterministic; it is not a claim to be the order the document prints in.

Rendered and **looked at** on the web in five configurations — Arabic light, English light, Arabic
dark, English dark, and a 414px phone — with no console errors in any. The phone falls to a card per
line, which is what the design standard asks of a table on a handset. One thing the pictures caught
that review had not: Odoo names most taxes after their own rate, so `VAT 5%` was rendering as
`VAT 5% · 5%`.

#### The journal items, beside the lines and never among them

*"Do not mix accounting entries with commercial product lines."* `items` now holds only what Odoo
counts as a line of the document; `ledger_items` is where the rest of the move went, in a card of
its own on the web and a section of its own on the handset. It is what makes the correction legible
rather than a disappearance: an owner who watched four rows leave an invoice can see where they are.

Built as `RelatedDocuments::ledgerItemsOf()`, beside `reversalsOf`, `settlementsOf` and
`sourceDocumentsOf` — the three blocks the same controller method already serves — rather than as a
new route. It walks `move_odoo_id` and **not** the `invoice_id` foreign key, for the reason
`settlementsOf()` records at length: that key is a cache `PostSyncPasses` backfills, and the moment
somebody asks this question is most likely mid-sync, which is precisely when the cache is empty and
the raw fact is not. A test asserts the whole fixture leaves it null.

**The part that needed more thought than the walk.** `LedgerDisclosure` is an allowlist. It narrows
the ledger to five account shapes — expense, income, receivable, payable, liquidity — and **two of
the five legs of an ordinary invoice are none of them**: the tax posts to a liability, and the
valuation half of the cost of the sale posts to a current asset. Both are withheld from every
reader, including one holding all six finance permissions. That is not a fault in the map, which is
written against Odoo's own portable classification rather than against account codes, and nobody has
yet decided who may read a tax or an inventory account. It is a fault only if the list does not say
so — because a journal entry whose rows do not sum to zero is not a journal entry, and a reader who
adds these up and finds they do not balance has been told something false by omission.

So the answer carries `lines_in_entry` against `lines_shown`, declares `balance_shown` to be the
balance **of what is shown**, and sets `partial`. Both surfaces draw that as a warning in words. A
count of rows is not their content; being unable to say how much is missing is what would make this
list dangerous. **Who may read tax accounts is an owner decision** and is recorded in §10 — until it
is answered, this reports the gap rather than inventing a permission to close it.

A refusal and an empty entry are kept apart, in both languages, and the clients print **the
server's own sentence** rather than one of their own: a second wording is free to drift from the
rule it describes.

#### Known limitations, stated rather than closed

- ~~**Down-payment lines are still counted.**~~ **Closed** — see §13's P1 closure above. The field is
  now requested, stored and read by the quantity measures alone; rows that carry no answer are
  reported as an unknown rather than counted as verified.
- ~~**`InvalidUnitConversions` does not look at `invoice_items`.**~~ **Closed** — see §13's P1 closure
  above. Every leg of the check now reads the same declared list of line tables, invoice lines
  included.
- **The invoice detail screen is not yet what the owner asked for.** The report asks for SKU, unit of
  measure, discounted unit price, tax and total inclusive of tax on each commercial line, and a
  separate journal-items view for authorized readers. `invoice_items` holds every column needed
  (`product_odoo_id`, `uom_id`, `discount`, `price_unit`, `price_subtotal`, `price_total`,
  `tax_odoo_ids`), so this is presentation work on both Web and Flutter. Only the filtering half of
  that requirement is done: the endpoint no longer returns the ledger's rows as invoice lines.
- **The owner's own invoice has not been verified against Odoo.** Every figure above comes from
  synthetic fixtures. That the reported factor of three, the sign pattern and the reconciling money
  all match this defect's signature is strong evidence and is not proof; confirming it needs a read
  of the authoritative Odoo records, which this container cannot reach and which needs the owner's
  authorization.

### P2 — Owner-managed authorization of Odoo hosts

**Priority: second. The blocking half is built, verified and committed.**

**Reported.** Adding a new Odoo account fails with a message saying the host is not in the
configured allowlist and to add it to `ODOO_ALLOWED_HOSTS` before connecting — a server
environment variable, on a deployment the owner has no shell on. They could find no interface for
managing allowed Odoo hosts, and there was none.

#### What the source actually said, before anything was written

There are **two** host questions in this product and they are easy to confuse.

| | Question | Where it lived |
|---|---|---|
| `HostGuard` | May this installation reach that host **at all**? | `ODOO_ALLOWED_HOSTS` → `config/odoo.php` → `HostGuard::fromConfig()`. **No interface, anywhere.** |
| `HostApprovals` | May **this account** use a host the installation already allows? | `odoo_host_approvals`, with routes, sixteen tests, and a grandfathering migration — **and no caller in any client** |

Both must say yes: `OdooClient` runs the guard and then the approval, and an approval narrows and
never widens. So the owner was blocked twice over. The first question had no screen, and even once
a host was allowed, `store()` writes no approval row and nothing in the web or the handset could
write one — so a connection created from the product was refused at its first live request with no
way to see why.

Three more facts established by reading rather than assuming, each of which shaped the fix: the
allowlist is not cached in any Laravel store but **is** baked into the config cache in production,
so a change to it needed a source that is read rather than compiled; `database_name` is already
optional everywhere and `OdooClient` sends the `X-Odoo-Database` header only when it is filled, so
**the previously resolved mandatory-database defect is not back and must not be reintroduced**;
and the refusal message existed in English only.

#### What was built

**A second, database-backed source for the first question, unioned with the environment.**
`odoo_authorized_hosts` holds one row per host with who authorised it, when, who revoked it and
when. `HostGuard::fromConfig()` now reads `[...config('odoo.allowed_hosts'), ...AuthorizedHosts::all()]`.
A deployment that lists its hosts in the environment keeps working unchanged and nothing already
reachable becomes unreachable — the report requires exactly that.

**It widens one clause and only one.** `assertSafe()` checks the scheme, the port, embedded
credentials, the name, and the address the name resolves to. Authorising answers the **name** and
nothing else: an authorised host over http, on a port nobody allowed, with credentials in the URL,
or resolving into a private, loopback, link-local or reserved range is refused exactly as before.
Three tests assert each of those on an authorised host, because *"do not solve this problem by
disabling the allowlist or removing SSRF protection"* is the sentence the whole design answers to.

**What the table cannot say.** No patterns — a wildcard authorises tenants nobody has looked at,
and the environment keeps its wildcards for compatibility. No IP addresses — a literal cannot be
re-checked by name, which is what makes the rebinding protection work. No bare internal names —
they resolve differently on every network. And **no private addresses**: the report requires an
*"explicitly approved security policy"* before internal endpoints are allowed, and that policy does
not exist, so the capability waits for it rather than the other way round. Recorded in §10, not
guessed at.

**The guard runs before the row is written**, so a host this server could not reach is refused with
the reason rather than stored as a record that authorises nothing. That is the *"validate URL and
securely authorize host"* step of the owner's guided flow.

**Revocation is immediate.** `AuthorizedHosts` memoises for the life of the process and is never
put in a cache, because a cached allowlist is one that outlives its revocation. The next request is
refused, not the next deploy.

**Both refusals now speak Arabic**, and the one an owner actually meets points at a screen instead
of a file on a server.

**Both screens exist.** An *Authorised hosts* panel above the accounts, because authorising is a
precondition for adding one; and an *Approved host for this account* card on the account itself,
drawing the state `present()` has always sent and nobody ever rendered. The server's own sentence
is printed in both, rather than a wording of the client's that is free to drift from the rule.

#### Verification

| Check | Result |
|---|---|
| `AuthorizedHostTest` (19, new) | the gate, the union, revocation, the three protections that stay untouched, what may be authorised, who may do it, and the audit trail |
| `NoLiveOdooHostTest` (amended, +1) | *"an unset allowlist refuses every host"* now has two sources to be empty of, and a second test asserts the union works in the other direction |
| negative checks | **five, five caught** — the union, the memo clearing on revoke, the pre-write guard, normalisation, and the routes' place in the re-authentication group |

**Two failures the repository's own guards found**, both legitimate: a logged exception message
kept raw, which `ReadOnlyGuaranteeTest` forbids because a database error can carry the connection
string that produced it; and `NoLiveOdooHostTest` pinning the old wording, which was rewritten to
pin the property rather than the sentence — and strengthened while it was open.

#### Verification actually run

| Suite | Result |
|---|---|
| `vendor/bin/pint --test` | passed |
| `php artisan test` (whole backend suite) | **5,087 passed, 2 skipped, 0 failed** — 52,554 assertions, 1307.99s, including the pinning below |
| `npm test` | **504 passed, 0 failed** |
| `npm run build` | built |
| `flutter test` | **+1354 ~1, all passed** (no Dart changed; run for the record) |
| `premier:openapi --check` / `premier:metrics-doc --check` / `premier:ai-corpus --check` | all exit 0 |

Backend 5,056 → 5,087: thirty-one new tests, none removed, none weakened — twenty for the authorisation and eleven for the pinning that followed it. Rendered and **looked at** on
the Odoo administration screen in English, Arabic and dark, with no console errors — which also
fixed a screenshot-harness gap that had nothing to do with this change: `**/api/v1/admin/odoo/*`
does not match a bare `odoo`, so the page asked the real server, was answered 401 and was logged
out. **This screen could not be photographed at all** until a fixture row for the index was added.

#### What P2 still owes

- ~~**IP pinning on the Odoo path.**~~ **Closed.** `HostGuard::assertSafe()` now returns the
  addresses it judged and `OdooClient` pins the request to them with `CURLOPT_RESOLVE`, the way
  the Legal fetcher always has. Without it the guard resolved the name, judged the answer and then
  handed the **name** to Guzzle, which resolved it again — and a record that changed between those
  two lookups reached the address the check would have refused. `HostResolver`'s docblock states
  that principle in as many words; this path had not followed it.

  Two things fell out of closing it, and both matter more than the fix. **A spread would have
  pinned nothing**: `CURLOPT_*` are integer constants and `[...$a, ...$b]` renumbers integer keys,
  so the option becomes `0` silently — the entry goes under `curl`, as Guzzle takes it and as the
  Legal fetcher writes it, and a test forbids the spread by name. And **the guard's address path
  was untestable**, which was found by removing the whole return value and watching the suite stay
  green: every host in this suite is a `.test` name with no A record, so the ranges could be
  driven with a literal in the host position and what a *name* resolves to could not be driven at
  all. `HostGuard` now takes a resolver, for the reason `HostResolver` exists for the Legal
  fetcher, and the rebind itself is driven — one answer judged, a different answer after, the pin
  still naming the first.
- ~~**The creation flow still writes no approval row.**~~ **Answered, and deliberately not by
  writing one.** Adding an account now hands back the whole guided sequence, which names approving
  the host as the next step, says why it is not done and gives the route that does it. Approving as
  a *side effect* of creating a row was refused: the host's two answers — allowed on this
  installation, approved for this account — are the whole of P2's security half, and granting one of
  them automatically would make the second a formality. What the owner needed was not for the step to
  vanish but to know it is next.
- ~~**The handset has neither screen.**~~ **Answered, and not by building them.** Reading
  `OdooAdminRepository`'s docblock settled it: source and credential administration is a
  **written parity exception**, recorded in `docs/v3/FEATURE_PARITY_MATRIX.md` and permitted by
  V4's own specification, because the screen that installs a third party's credential belongs at
  a desk. Shipping authorise and approve buttons on a handset would have broken a deliberate
  decision, not closed a gap.

  What the handset was missing is the **answer**, not the buttons. Both host questions must say
  yes before an account reads anything, so an owner looking at an account that is connected,
  keyed and reading nothing deserves to be told which of the two said no rather than concluding
  the synchronisation is broken. The account card now carries its host and its approval state,
  read-only, with the server's own sentence in the reader's own language and a line saying where
  approving is done. **Three states and not two**: a grandfathered row is approved in the table
  and by nobody in person, and drawing it as approved would turn a record of what was already
  happening into a decision somebody made. A test asserts the screen writes no approval.
- ~~**Version and capability detection, company discovery and selection** are separate endpoints and
  not one guided sequence.~~ **Closed.** `GET admin/odoo/{connection}/setup` answers the sequence:
  eleven steps in dependency order, each `done`, `waiting` or `blocked`, with the reason and the
  named route that advances it, in both languages.

  **It stores nothing**, and that is the design rather than an economy. §2 forbids a parallel system
  and a stored step is the clearest kind: the moment somebody revokes a host or clears a key, it
  becomes a claim about the past that reads as a claim about the present. Every answer is derived
  from the tables the other endpoints already maintain, so the guide **moves backwards** when state
  is withdrawn — revoke the host and the account is at step one, which is the honest reading, because
  nothing it could do afterwards would work. A test pins that, and another pins that no
  `setup_step` column or `odoo_setup_steps` table exists.

  Three states and not two: `blocked` (something earlier must happen first) is kept apart from
  `waiting` (it is this step's turn), because eleven identical "to do" rows is what made the separate
  endpoints hard to use. One step is optional — the database name, since most Odoo installations
  serve one database and need no header — and it is `done` either way with the reason saying which,
  while being excluded from the `done`/`total` counts so a brand-new account does not report
  progress before anybody has done anything. Activation reads `provider` and not `is_active`, because
  an account on the demo dataset is configured and reading nothing real.
- ~~**A comment on the handset states something false** about `ConnectionRetention::holdsData()`.~~
  **Corrected, and only the comment.** It claimed `holdsAnything` mirrors that method and that
  narrowing it would under-report; both are wrong. `holdsData()` reads `SCOPED_TABLES` alone, and the
  docblock beside `CONNECTION_RECORD_TABLES` says why — an account that never synchronised anything
  would otherwise refuse removal over a single approval row. The handset's OR of all three counts is
  nonetheless right for the question the card asks (*does this account hold anything*), since removal
  takes all three, so the behaviour is unchanged and the comments now say what is true.

### P1 reopened — the Customer 360 quantities, and why the correction did not reach them

**Reported.** Months after P1 was closed, the purchased-products tab still shows quantities
"significantly greater than the actual quantities purchased", and every one of them is divisible by
three.

#### The root cause, reproduced before anything was changed

The correction was complete in the code and absent from the data, and the reason is one line:

```php
public const COMMERCIAL_LINE_KINDS = [null, 'product'];
```

`commercialLines()` asks Odoo's own question — *is this a line of the document* — and it is right.
What it cannot do is answer it where Odoo never said. The `null` is deliberate and load-bearing:
excluding an unclassified row would empty every quantity in the application on an Odoo too old to
answer the field, which is a far louder failure than the quiet one being fixed. So an unclassified
row is **counted**.

**On a mirror written before this field was requested, every row is unclassified.** Where stock is
valued at invoicing, Odoo posts the cost of a sale onto the invoice as two further rows carrying the
sale's product *and its quantity*, so one sale of ten is three rows of ten — and all three are
counted. The money stays right, because the cost pair is equal and opposite, which is exactly why
this survived a correction that was otherwise complete and why nothing in the product disagreed.

Reproduced first, as a test, from a customer with one sale and its two cost rows, all with no kind:
the tab published the inflated figure with `state: ok`. That is the defect. **It is not a quantity
that is wrong by a factor. It is a quantity that is unknown being published as a fact.**

#### The owner's nine hypotheses, answered

| Hypothesis | Answer |
|---|---|
| The production installation runs an older version | Possible, and not needed to explain this: the newest version reads the same unclassified rows the same way |
| The correction did not cover the Customer 360 path | **No.** `CustomerProducts::lineQuery()` calls `commercialLines()`; the path is covered and the data is not classified |
| Historical imported records have not been reclassified | **This is it** |
| Cached or materialised aggregates remain incorrect | The KPI and quality caches are keyed on `KpiCacheVersion`, which every sync cycle bumps, and on `MetricRegistry::version()`, a digest of the definitions that this change moves. One documented limit stays: a `stateResolver` change alone does not move that fingerprint, bounded by a TTL of at most one sync interval |
| Accounting and COGS lines still inflate quantities | Yes — **because they are unclassified**, not because the filter is missing |
| SQL joins multiply legitimate records | No. One row per `invoice_items` row, grouped by product, with left joins to `products` and `units_of_measure` on their primary keys |
| Multiple source datasets incorrectly combined | No. One source, `invoice_items` |
| Historical synchronisation created duplicates | No. Identity is `(odoo_connection_id, odoo_id)` and every write is an upsert on it |
| Refunds, down payments or unit conversions handled incorrectly | Each has its own test and its own mechanism — `sign` for a credit note, `physicalQuantityPredicate()` for a deposit, `UnitBasis` for units |

#### The permanent correction

`App\Domain\Analytics\Support\CommercialBasis` — the owner's own words, *one authoritative shared
commercial-line classification and aggregation policy* — gives three answers rather than two:

- **every row classified** — the figure stands;
- **no row classified** — `unavailable`, with the reason `lines_not_classified`. Thirty is not an
  estimate of ten: there is no basis on which to call it approximately anything;
- **some rows classified** — `estimated`, naming how many could not be, and keeping `UnitBasis`'
  own sentence rather than replacing it.

It runs **after** `UnitBasis` and not before: both demote the same figure, the last to speak owns
the sentence, and whether these rows are goods at all is the more fundamental refusal.

| File | What changed |
|---|---|
| `app/Domain/Analytics/Support/CommercialBasis.php` | The policy, and the two companion aggregates it decides from |
| `app/Domain/Analytics/Support/Unavailable.php` | `lines_not_classified`, with its sentence in both languages, and named in all five lists the vocabulary requires |
| `app/Domain/Intelligence/MetricRegistry.php` | `invoiced_qty` and `returned_qty` carry the classification companions and go through `quantityState()`. **That is what reaches Product 360, the dashboards, ABC, forecasting, Smart Reorder, the reports, the exports, the AI tools and V4's legal and tax intelligence** — all of them read these two measures rather than the table |
| `app/Domain/Analytics/Kpi/CustomerProducts.php` | The same two decisions, in the same order, for the per-product figure the owner was looking at |

**Not a presentation filter.** The metric's own state changes, so every consumer of it — the API,
the exports, the AI corpus, the handset — gets the refusal rather than a number with a warning
drawn around it.

#### Historical reconciliation

There is one correct mechanism and this platform already has it: **a full synchronisation of the
invoice lines**, which asks Odoo for the kind of every row it still returns and writes it onto the
row. It is idempotent, it writes nothing to Odoo, it deletes nothing, and a second run changes
nothing. An incremental pass does not do it, and saying so is most of the Data Quality Center's
value here — `non_commercial_invoice_lines` has reported exactly this condition as an **unknown**
since P1, per company, with the remedy attached.

What changes now is that the figures themselves stop pretending while that is outstanding. Nobody
has to correct an invoice by hand, nothing is reset, and no Odoo connection is touched.

### P2's second report — a newly added account failed every dataset

**Reported.** A second, independent Odoo account was added beside the working one. All thirty
synchronisation datasets failed, zero records were imported, five errors were shown against each
dataset, and — the owner's own sentence — *"no actionable error explanation visible to the owner"*.
The first account was to remain unaffected.

#### What every dataset failing at once actually tells you

It is not thirty faults. Thirty datasets go through **one** host, **one** key, **one** company scope
and **one** field map, so when every one of them fails the cause is something they share. The
platform's answer was to try all thirty anyway and report a count, which is the defect underneath
the defect: whatever the shared cause turns out to be, an owner was going to be shown thirty
failures and no cause.

So the corrections below are of two kinds, and they are worth keeping apart. The first kind makes
the cause **visible** — those are certain, verified here, and would have answered this report
whatever the cause was. The second kind is a candidate cause, and this container cannot confirm
which one it was: there is no live account here, and claiming one from a mocked test would be the
fabrication this tracker exists to avoid.

#### The five code-level findings, each verifiable without a live account

1. **Nothing checked a single prerequisite before queueing thirty datasets.**
   `RunOdooSyncCycle::handle()` built the chain and dispatched it; neither the host allowlist, the
   per-account approval, the key, the recorded verification, the capabilities nor the company
   selection was consulted. `OdooSetupGuide` — built for P2's first half — already knew all eleven
   and was used by nothing but a screen.
2. **Every transport failure was reported as a timeout.** Guzzle raises one `ConnectionException`
   for an address that does not resolve, a connection refused, a certificate that does not verify
   and a request that genuinely ran out of time; `OdooClient` turned all four into
   `OdooTimeoutException`, which is `retryable: true`. So a **new account on a new address whose
   name does not resolve** — a typo, a tenant that does not exist — was reported to its owner as
   *the server did not answer in time*, and retried, thirty times over. This is the finding that
   fits the report most closely and is still a candidate rather than a conclusion.
3. **A failed step counted as a step done.** `steps_done` is incremented for every step that
   finishes, failures included, so a run in which all thirty failed reported thirty of thirty — and
   a client drawing a bar from `steps_done / steps_total` drew a full one. The run's own *status* was
   already honest (`failed`), which is why this was invisible from the data and plain on the screen.
4. **A failure's token was the whole explanation.** `sync_checkpoints.last_error_code` carries
   `unsafe_host`, `auth`, `invalid_field`; nothing turned one into what happened, whether it would
   happen again, or what to do.
5. **The circuit breaker's threshold is five.** After five transport-class failures a connection
   stops being called and the remaining datasets fail with `circuit_open` — a second cause stacked
   on the first, and the one most likely to be the only thing an owner sees. It is also the most
   plausible reading of *"five errors per dataset"*, though the count could equally be five runs.

#### What was corrected

| File | What it is |
|---|---|
| `app/Domain/Sync/SyncFailure.php` | Twenty-six failure categories. Each says whether it recurs however many times it is tried, and names the setup step that answers it where the guided setup has one |
| `app/Domain/Odoo/Exceptions/OdooTransportException.php` | The four transport failures told apart, by cURL's own error numbers with a phrase fallback. `dns_failure` and `tls_failure` are **not** retried |
| `lang/{en,ar}/odoo.php` | A title and a corrective action for each of the twenty-six, in both languages. Neither names a host, a key, a database or anything Odoo said about a record |
| `database/migrations/2027_01_06_090000_say_which_setup_step_stopped_a_synchronisation.php` | `sync_runs.blocked_by_step` and `blocked_reason` — a run that never began has no jobs to carry its reason |
| `tests/Feature/Odoo/SecondAccountSynchronisationTest.php` | Twelve tests over two synthetic accounts with overlapping Odoo ids |
| `tests/Architecture/SyncFailureCoverageTest.php` | The taxonomy is exhaustive, read out of the exceptions and the classifier rather than listed twice |
| `GET admin/odoo/{connection}/diagnostics` | *What is wrong with this account*, in one call and without contacting anything: the step in the way, the last attempt with the stage it reached, the data sets grouped by what they are failing on, and when the account last connected and last synchronised |

| File | What changed |
|---|---|
| `app/Domain/Odoo/OdooSetupGuide.php` | `blockingSynchronisation()` — the preflight. Reads only what is on record and contacts nothing, which it must: a preflight that made a live call would fail for the reasons it exists to report |
| `app/Jobs/RunOdooSyncCycle.php` | Asks it before queueing anything. A blocked account fails its run with the step and the reason and dispatches no dataset |
| `app/Http/Controllers/Api/V1/Admin/SyncController.php` | The owner's own button answers 422 with the step, the reason, the route that advances it and the whole guide; each step carries its failure in words; the run carries `steps_succeeded` and `anything_synchronised` beside `steps_done` |
| `app/Domain/Odoo/OdooClient.php` | Classifies the transport failure from the **redacted** message — the cause survives redaction, so the raw text is never held |
| `tests/TestCase.php` | `readyToSynchronise()`: the columns a real setup writes, so a test driving the real path is the account a real owner would have |

**The demo dataset is exempt, deliberately.** It reads fixtures shipped with this application: no
address is contacted and no key is sent, so every step the guide checks is a question about
something that does not happen. `ACTIVATED` still reports a demo account as *not set up* — an owner
looking at demo figures should be told they are demo figures — because whether an account is set up
and whether a synchronisation may be attempted are different questions.

#### What the two screens say now

| Surface | What changed |
|---|---|
| `resources/js/pages/admin/SyncPage.vue` | A banner when the run never began, naming the step and what it means; one card saying the cause the most data sets share, how many are on it, whether it will fix itself and what to do; a column on the data-set table saying what each is failing on rather than only counting; and a progress bar drawn from the data sets that **succeeded**, hidden entirely when none was attempted |
| `mobile/lib/ui/screens/odoo_accounts_screen.dart` | The same two answers on the handset's synchronisation card, above the error count it used to show alone |
| `resources/js/i18n/{en,ar}.js`, `mobile/lib/l10n/strings.dart` | The new strings, both languages on both surfaces |
| `tools/screens/fixtures/admin-sync-status-blocked.json` | A captured report of exactly the owner's situation — every data set failing on one cause, a run blocked before it began — so the screen can be photographed in that state rather than only in a healthy one |

**The sentences travel in both languages, not the reader's.** `last_failure`, `blocked_by_step_title`
and `blocked_reason_text` are each `{en, ar}` pairs. This payload is read by two clients and is
cached and re-read, so a sentence resolved against whichever locale the request carried would be the
wrong one as soon as either happened — which the first screenshot showed, with English inside an
Arabic page.

**Rendered and looked at**, Arabic and English, light and dark, with no console errors: the blocked
banner, the one-cause card and the per-data-set column all read in the reader's own language, and
the bar no longer fills on a run that imported nothing.

#### Verification

| Suite | Result |
|---|---|
| `tests/Feature/Odoo/SecondAccountSynchronisationTest` | **15 passed**, 240 assertions |
| `tests/Architecture/SyncFailureCoverageTest` | **5 passed** |
| `tests/Architecture` + `tests/Feature/{Odoo,Sync,Admin}` | **856 passed, 0 failed**, 21,398 assertions |
| the same after the client half | **762 passed, 0 failed**, 20,566 assertions |
| `npm test` / `npm run build` | **504 passed**, built |
| `flutter test` / `dart format` / `dart analyze` | **1,407 passed**, clean, clean |
| `pint --test`, `premier:openapi --check`, `premier:metrics-doc --check`, `premier:ai-corpus --check` | all pass; the OpenAPI document regenerated for the diagnostics route |

Both migrations applied clean.

**Eight negative checks, all eight bit:**

| Broken | Result |
|---|---|
| the preflight removed from the scheduled cycle | 2 failed |
| the preflight removed from the owner's own button | 1 failed |
| the demo exemption dropped, so the demo dataset is blocked | 1 failed |
| every transport failure called a timeout again | 1 failed |
| a permanent transport failure retried again | 1 failed |
| a category dropped from the taxonomy | 2 failed |
| an Arabic sentence left as the English one | 1 failed |
| the diagnostics carrying the encrypted key | 1 failed |

**One finding from the suite.** `ModuleBoundaryTest` caught `app/Domain/Odoo` importing `Sync`: pint
had turned a `{@see}` docblock reference into a `use`, and the dependency runs the other way — the
sync module reads the Odoo module. Reworded to prose. Trap 15, for the third time.

**One behaviour change worth stating.** `setApiKey()` clears `verified_at` — a replaced key has
never been proven against the server — so after a key rotation the preflight now stops a
synchronisation until the connection is tested again. The key-install screen already lists *"test
the connection"* among its next steps, so this enforces what the product already instructed; what
it replaces is a nightly cycle failing thirty datasets with authentication errors.

#### What is still needed to name the actual cause

The corrections above make the cause visible on the next attempt, whatever it is. Naming *this*
occurrence needs evidence this container does not have, and the owner's own instruction allows
asking for it rather than guessing:

1. **The first failure of the first run, in full.** From the Integration Center's error list for
   that account, or `sync_errors` ordered by id ascending, limit 1: its `error_code`, `context`
   (which carries the stage and the sanitised Odoo message) and `created_at`. The *first* one — the
   later failures are mostly consequences of it, and `circuit_open` will dominate them.
2. **The account's own setup state**, which the new diagnostics now answer in one call:
   `GET /api/v1/admin/odoo/{connection}/setup`. If `next` is `host_authorized` or `host_approved`,
   the cause is settled and the preflight would have said so in one line.
3. **Whether the address resolves from the server**, which separates finding 2's `dns_failure` from
   everything else. One line on the application host, and nothing about it is sensitive to publish
   in redacted form.

#### The owner sent the evidence, and it named a third defect

A screenshot of the **new** diagnostics running against the real second account. What it says:

| | |
|---|---|
| Last run | field discovery, **failed** |
| Data sets | **0 of 33 succeeded, 33 failed**, nothing imported |
| The honest sentence | *"This run processed every data set and brought nothing across. Processing finished; synchronisation did not."* — drawn, and correct |
| Errors per data set | **78–79 consecutive**, not the five of the first report |
| The account | healthy, live JSON-2, a key with **one day left** |
| The cause | **`unknown` — "the cause of this failure has not been classified"**, and reported as *may work on the next attempt* |

So the preflight passed it, which means the account's eleven setup steps are all done and the
failure is at request time. And the category is `unknown`, which is `SyncRunner`'s
`catch (\Throwable)` arm: **something that is not an `OdooException` is thrown on every data set**,
in about 700 ms each — long enough to be a round trip, so the request goes out and something here
throws on the way back.

**Two defects in what I had just built.**

1. **`unknown` was transient, so a fault in this platform was retried for ever.** That is how one
   account reached seventy-eight consecutive failures per data set with nothing learned between
   them. Anything that is not an `OdooException` is this platform's own fault, not Odoo's, and a bug
   does not get better by being asked again. Two new categories: `internal_error` (**permanent** —
   the scheduler stops asking) and `mirror_write_failed` for the one case that genuinely might work
   next time, a write against our own database.
2. **The advice pointed at evidence that was not on the screen.** Every category's `fix` ends by
   naming the sanitised message and the stage; `unknown`'s says so in as many words. Neither was
   published. `sync_errors` has held all three facts since M1 — `message` (redacted where stored),
   `context.stage`, and `context.exception`, the class basename, which for an unclassified failure
   is the single most diagnostic thing there is. The diagnostics endpoint and the health payload now
   carry them and both screens draw them: *What threw: `TypeError` · Where in the step: `discovery`
   · Data set: `res.partner` · What it said: …*.

A true sentence nobody can act on is the defect this whole module was opened for, written by me, one
level down. **Rendered and looked at** in Arabic and English, light and dark, against a fixture of
exactly the state the owner photographed.

#### The owner sent the error, and it named the root cause

> *"Odoo returned no field definitions for account.move. The field map cannot be built, so nothing
> is requested."*

That sentence came off the owner's own screen, through the evidence line added an hour earlier. It
is raised by `CapabilityDiscovery::discover()` when `fieldsGet()` answers an empty array — and
reading what makes `fieldsGet()` answer an empty array explains **every symptom at once**.

**`OdooClient::interpret()` had no branch for a 3xx.** It handles 401, 403, 404, 429 and then
anything `>= 400`; a redirect is none of those. And `allow_redirects` is `false` on every Odoo
request — deliberately, because following one could leave the allowlisted host — so a redirect
arrives as *the response*. It fell through to the success path, `$response->json()` answered `null`
for a redirect body, and then **every caller turned that null into an answer of its own**:

| Caller | What it did with `null` | What the owner saw |
|---|---|---|
| `searchCount()` | `is_numeric(null)` is false → **`0`** | `testConnection()`: *"Connected. 0 company(ies) visible"*, `ok: true`, `verified_at` written, the account **healthy** |
| `searchRead()` | `default => []` → **an empty page** | zero records imported |
| `fieldsGet()` | `is_array(null)` is false → **`[]`** | *"Odoo returned no field definitions for account.move"*, on all 33 models |

An Odoo Online database answers a request it will not authenticate by **redirecting to its login
page**. So an account whose key that database does not accept produces exactly this: healthy,
JSON-2, verified, thirty-three datasets failing identically in one round trip each, and a preflight
that passes it because the connection test said so.

One missing branch, every symptom. It is a defect in this platform whatever the owner's server
actually returned, which is why it is stated as a finding and not as a guess.

#### The correction

**The rule is now: a result comes from a 2xx and from nothing else.**

| File | What changed |
|---|---|
| `app/Domain/Odoo/OdooClient.php` | A 3xx is refused as `redirected`, **permanent**, with a sentence naming both causes — a key the database will not accept, or a proxy answering instead of Odoo. And a 2xx whose body is not JSON is refused too, through the diagnosis that already reads a non-JSON body as *something in front of Odoo answered* |
| `app/Domain/Odoo/Providers/Json2OdooProvider.php` | `fieldsGet`, `searchCount` and `searchRead` refuse an answer of the wrong shape instead of turning it into an empty map, a nought and an empty page. Defence in depth, each with a test of its own — a guard whose only witness is another guard is a guard nobody has watched work |
| `app/Domain/Sync/SyncFailure.php`, `lang/{en,ar}/odoo.php` | `redirected`, `not_a_field_map`, `not_a_count`, `not_a_page`, each with a title and a corrective action in both languages |

**An empty field map Odoo really did send is still Odoo's own answer**, and a test holds that line:
the correction must not turn every empty answer into a transport failure, because a model that
genuinely exposes nothing to this integration user is a different fact from a server that never
answered.

**Six negative checks, all six bit:** the 3xx branch removed; the non-JSON body read as an answer;
and each of the three provider guards reverted, with the field-map guard proved separately from the
client's so that neither stands only on the other.

#### What this settles and what it does not

It settles the mechanism, from the owner's own error message rather than from a hypothesis. What it
does not settle is **why that database would not authenticate the key** — expired, revoked, issued
on another database, or a proxy in the way — and nothing in this container can tell those apart.
What changes is that the next attempt says which of them it is instead of reporting an empty field
map, and that the connection stops calling itself healthy on the strength of a login page.

#### What is still needed to name the actual cause

The owner's screenshot answers the second of the three questions below — the setup is complete — and
narrows the first to a class name. The remaining ask is one line:

Until one of those arrives, this tracker records a defect in how failures were reported — fixed
twice now — and a candidate cause — not confirmed. No live synchronisation is claimed to have
succeeded.

### What is not yet true of either

P1 is closed: its root cause was found, reproduced and corrected, and its four remaining
limitations are closed above. P2's first half — the guided setup and owner-managed host
authorisation — is built; its second half above makes a failing account explain itself, and the
actual cause of the owner's second account awaits the evidence named above. Deployment
instructions for both are in §15.

---

## P1 reopened, and the Customer 360 audit — closed

**What the owner reported.** Quantities on the purchased-products tab still about three times
actual, every one divisible by three.

**The cause, read out of the code and then reproduced.** `InvoiceItem::COMMERCIAL_LINE_KINDS` was
`[null, 'product']` — an unclassified row is *counted*, which is right when a few rows lack a kind
and wrong when every row does. A mirror written before `display_type` was requested holds null on
all of them, so the two COGS rows carrying the sale's product and quantity are counted and the
figure is exactly 3×, while the money stays right because those rows carry `price_subtotal = 0`.
Nothing was divided by three and no correction factor was introduced.

**The fix.** One class, `CommercialBasis`, asked by both readers of a quantity: available when
every row is classified, **unavailable** (`lines_not_classified`) when none is, **estimated** when
some are — never a figure published as a fact when it may be three times the truth. The refusal is
the server's; both clients carry it.

**The audit.** Four independent reviewers over the module's four figure families (quantities,
money, time, identity), then four adversarial verifiers, each trying to refute the others' finds.
**21 of 23 findings survived**, each reproduced against the real endpoint before being fixed. The
two that did not survive were left alone: a line count no screen draws, and the "Recent activity"
tabs whose own card title states their basis.

Fixed, by family:

| Family | What was wrong |
|---|---|
| Quantities | a 500 on the whole tab when a figure was refused for its units *and* part-classified; the unclassified count taken over rows the figure excludes; an estimate printed bare on both clients; the handset saying "units do not convert" about a one-unit product; an invoice both open and undated subtracted twice, hiding a sync gap; the fold ceiling counting a product-less line as a product |
| Money | a credit note drawn as a debt in both web registers; a share divided by a negative total (−200 %); a cut list's footer totalling rows it did not return; a settled balance with no currency; top customers ranking an unconvertible revenue as nought |
| Time | new-versus-returning bound a business-local `date` against UTC instants, shifting the window a whole day at both ends; "Last taken" including the return date; the dormant view's "Last order" null by construction; the settlement history not saying it ignores the period; the handset's "All customers" note missing the web's second sentence; a date-only value read in the reader's zone |
| Identity | a payment from a branch Odoo merged away dropped from "collected" while the balance counted it; `meta.total` counting identities the page then refuses; `sort=name` keyed on a name the row does not publish; the RFM monetary band following the reader's tax switch |

**Found while fixing, not by the audit.** Five record registers — invoices, orders, payments,
purchase orders, targets — called `moneyDecimals(...)` in their templates without importing it. In
a `<script setup>` component an unbound identifier compiles to a render-context lookup, so the call
reaches `undefined` and throws while the row is drawn: every money cell on those five pages. Fixed
in all five, with a node test that reads the real `.vue` files and refuses a helper a template
calls and the component does not import.

**Verification.** Eighteen negative checks, each reverting one correction and watching its guard
fail, then restoring it. Targeted suites green; `pint --test` clean.

---

## M5e — the governance registry and its surface — **done**

Built from a judged design: three independent designs (minimal, spec-led,
adversarial) scored by four judges (database, authority, reader, fit), all four of
whom recommended the adversarial spine with grafts from the other two.

**The digest was the hole every judge found.** `GovernanceActKind::digestOf()`
covered kind, title and particulars — three of the twenty columns
`premier_governance_act_is_frozen` protects. So this sequence got a different decision past both
triggers: draft, raise the approval, move `decided_on` from this week to last March and
`decided_by_body` from the manager to an extraordinary general meeting, record. It now covers
every frozen column a person writes, and `GovernanceDigestCoverageTest` reads the trigger out of
the migration so the two sets cannot drift.

**A live trap in M5d's own schema.**
`premier_act_registration_attests_a_recorded_act` fired `before insert OR UPDATE` and demanded a
`recorded` act, while the only UPDATE the proof's freeze permits is a withdrawal — so once a
correction superseded the act, its proofs could never be retracted. On an incorporation act: the
one row that lets the record say a company legally exists, standing for ever because somebody
corrected the minute. Proven with a failing test first, then narrowed to the insert.

| Piece | What it is |
|---|---|
| `GovernanceRegistry` | The only writer of both tables, and the only place an approval for one is composed. 25 methods, every CHECK and trigger restated as an actionable key, plus the four things no constraint can ask. Stays inside `LegalEntityScope`. |
| Two new operations | `legal.governance_act.withdraw` and `legal.governance_registration.withdraw`. The database gates recording and gates nothing on the way out, so without these one person could take back what two people recorded. |
| Payload shape | Identifiers and digests, never the act's words: `approvals.payload` is read by a queue with no notion of `legal.view_sensitive_parties`. The act id is in it although the trigger does not read it, because the trigger cannot tell two identical drafts apart. |
| 17 routes | Nouns ask (202) and verbs act (200/201). `reauth` on exactly two: writing or retracting the proof. The index filters on shape and refuses one over a masked field. |
| Two readiness reads | `existenceReadiness()` answers `ready` and `supported` separately — they part company for a registered entity whose proof was withdrawn, which is the only place that is ever said. |
| Both screens | §18's sentence in both languages, and four UI truths held by tests. |

**The four UI truths**, each a way the screen could have lied while every test stayed green:

1. `recorded` is **not** «مسجَّل» — that is the word for *registered with an authority*, so the
   separation would hold in English and vanish in Arabic. The four words are «مسوّدة», «مُدوَّن في
   هذه المنصة», «مسحوب», «مُستبدَل».
2. No proof row renders **"no authority record is held here"**, never "not registered".
3. `requirement: unknown` renders **"nobody has determined whether this needs registering"**,
   never "not required".
4. `operative_from` is labelled **the instrument's own term**, never "in effect from" — M5d
   refused that column, and the label would rebuild it where no CHECK can object.

**Rendering found two defects source review did not.** The act kinds printed as raw machine keys
on an Arabic screen (`i18n.test.mjs` reads literal keys and cannot see a template literal), and
`body` was declared twice in the dictionary so the label resolved to an object.
`GovernanceVocabularyCoverageTest` walks from the server's five vocabularies to both dictionaries
and reads the one Arabic entry rather than counting it.

**Verified:** 1,578 backend tests across Legal, Architecture, Access and Api; 1,425 Flutter;
507 node; the page photographed in Arabic, English and dark with no console error. Twenty-one
negative checks across the five commits.


---

## M5f — §15's industry compliance profiles

Four commits, each closing a numbered requirement rather than a theme.

### The seven kinds of business §15 names and this registry did not have (R15.1, R15.2)

`ActivityRegistry` offered six of §15's thirteen under their own names, plus `projects`, which V3
added and §15 does not name. Cosmetics, food supplements, import/export, hosting, mobile
applications, logistics and digital services had **no key at all**, so an owner running a cosmetics
import business could not say so, and every compliance question that turns on what a business
actually does had nothing to turn on.

Each new activity's *figures* are modelled on the nearest of the eight already there, because an
activity declaring metric groups nothing serves would narrow the product to an empty screen — the
one thing a relevance filter must never do. What is genuinely new about each is the families of
obligation it brings into play.

**An obligation family is a topic of law**, and that vocabulary already existed: every obligation
carries `legal_obligations.topic`, checked in the database against `CountryPack::TOPICS`. So an
activity names families out of that one list. §15's word and the column's word are the same thing.

**What `obligationFamilies` is not:** a statement that the activity is subject to those laws. It is
a statement that those topics are worth *researching* — the question, never the answer.

No activity declares a legal word. The Legal Center's obligation screens are not built, and a key
outside the clients' own term lists resolves to the default on both — so a declared word would be a
word no screen can render. A word arrives with the screen that renders it.

`the_nine_profiles_section_fifteen_names_are_all_offered` was **rewritten, not deleted**, and names
the thirteen keys as literal strings: a list of the registry's own constants agrees with the
registry by construction, so renaming a constant would move both sides while the activity was gone.

### A claim about what a business does is not a finding about what it owes (R15.6, R15.7)

`FactEvidence` read every fact kind to one standard — `authoritative()`, which admits `observed` and
`asserted`. So an owner typing "cosmetics importer" into onboarding was enough for a cosmetics
obligation to be derived, decided and shown.

`LegalFactKey::NEEDS_VERIFICATION` names §15's five: licensed activity, actual activity, market,
customer country, supplier country. For those, a conclusion waits for `verified`. Every other kind
keeps the ordinary standard — an employee count is an administrative fact, not a claim about legal
character, and holding those to verification would make almost every obligation unknown for almost
every entity, which is a different dishonesty.

**The half-verified case is why the check is asked of the kind, not of what survived the filter.**
An entity with a verified `trading` and an asserted `cosmetics` would otherwise hand a rule
`['trading']`, and "is any of this entity's activities a cosmetics activity?" would come back **no**
— §9's forbidden conversion of unknown into not-applicable, arrived at quietly.

Two gaps kept apart: `recorded_but_not_verified` sends a reader to whoever can check the licence,
`nobody_recorded_it` to onboarding. A proposal is not "recorded".

`LegalApplicabilityBoundaryTest` closes R15.6's raw-query path — `ModuleBoundaryTest` already
refuses an *import* of the dashboard profile, and cannot see `DB::table('company_business_activities')`.

### One filing, however many activities ask for it (R15.9, R15.10)

A trading-and-cosmetics business files one monthly VAT return. The obligation key was the rule's own
key, so a pack carrying a general VAT rule and a cosmetics-sector rule produced two rows for the
same return — both due the same day, both counted, and filing one left the other overdue for ever.

`legal_rules.obligation_identity` is written by the curator. Two rules merge because a person said
they are the same filing, never because their titles are close. A rule that declares nothing is its
own identity, so no obligation already recorded changes key. It lives on the **rule**, not the
version: putting it on the version would let an amendment silently split one obligation in two.

`legal_obligation_contributions` keeps one line per rule — its version, what that version answered
**on its own**, and which activity it read. That is how a reader tells a filing two laws agree on
from one resting on a single leg.

`ObligationMerge`: **yes beats unknown beats no.** An `unknown` beating a `no` is §9 restated — a
rule that could not be evaluated has established nothing, and combining nothing with a `no` is not a
`no`. An empty set is unknown, which is the quietest way an undecided obligation could have come out
as inapplicable.

### An exemption is a record, not a dropped obligation (R15.11)

`exempt` is a fourth applicability, deliberately not `no`: `no` means the law does not reach this
entity, `exempt` means it does and then lets it go. A **partial** exemption is recorded and leaves
the duty where it is; `legal_obligations_exempt_rests_on_an_exception` refuses the word without a
full one behind it.

### Two rules that look alike wait for somebody to decide (R15.12)

`legal_rule_merge_reviews`, one pending review per pair in either direction. Approving consumes an
approval needing a second person; rejecting costs neither approval nor password, because making a
reviewer's *refusal* expensive pushes people towards the decision that has consequences.
`RuleMergeBoundaryTest` asks what writes `obligation_identity` and allows exactly two answers.

Obligations under the superseded key are closed **by the next evaluation of each entity**, one
entity at a time, inside the walk already authorised for it — closing them where the merge is
approved would mean writing to every entity's obligations on a permission about curating rules.

### What applies, per jurisdiction and per activity (R15.13)

Every row comes from obligations the engine derived and the contributions behind them, so the
activity on a row is one a contributing rule actually read from a verified fact. Unknowns are
counted under their own name; an activity with no approved rule naming it is reported with a
machine-readable reason rather than left out, because an empty cell reads as nothing owed.

Scoped by `LegalEntityScope` on the obligation, not by a clause in the matrix.

**Verified:** 1,387 backend tests across Legal, Architecture, Unit/Legal, Api, Approvals and the
OpenAPI document; migrations rolled back and reapplied. Twenty-six negative checks across the five
commits, two of which came back green first and were redone against what actually guards them.

---

## P2 — the 303, the protocols, and the versions

The owner's new evidence: Odoo answering `contract.line.fields_get` with HTTP 303 on the second
account, and the Odoo screen offering no way to choose a protocol or a version.

### The diagnosis the owner is reading is this platform's own

The sentence in the screenshot — *"Odoo answered contract.line.fields_get with a redirect (303)
instead of a result"* — comes from the branch added the week before. It is working. What it was not
doing was reading the `Location` header.

`RedirectDestination` reads it and says **which** redirect: `/web/login` is Odoo knowing the
database and refusing to authenticate (on Odoo Online, a key minted elsewhere); the database
selector is Odoo not knowing which database (name one; the key is irrelevant); another host is a
proxy answering instead of Odoo. Five categories, each with its own advice in both languages and its
own place in the sync failure table.

The destination is sanitised to scheme, host and path, **rebuilt from the parsed parts**: a login
redirect carries the original URL in `?redirect=`, a selector can carry a database name, and an SSO
portal can carry a token.

### One account's ladder was drawn under another account's name

`ladder` was a page-level ref set by a test and never cleared on account change. Testing the working
account and switching to the failing one drew the working account's eight green rungs — its 228
fields, its 3 companies, its 448 records — under the failing account's name, beside its own 303.
Both halves of what P2 forbids in one render.

The ladder now carries the id it came from and renders only when that id is selected, so a future
path that sets it and forgets the id renders nothing — an empty panel asks to be tested, a wrong one
is believed.

### An unprobed account no longer queues thirty datasets

`connection_tested` asks whether a call came back. `capabilities_verified` asks whether field
discovery, company access and data access were established, answered from the stored ladder and
**false when there is no ladder at all**. That is what "stop repeated automatic retries for
unresolved configuration or authentication failures" means here: the retries stop because the cycle
never starts.

### Three protocols, three real adapters

`OdooWire` decides the URL, the headers and body, and how to read a successful reply. Nothing else:
the allowlist, the model registry, the breaker, the SSRF guard with pinned addresses, the per-account
host approval, `allow_redirects = false` and the retry classification all stay in `OdooClient` and
are passed through by every protocol. `WireBoundaryTest` refuses a wire that names the HTTP client.

| Protocol | Endpoint | Since | Authenticates with |
|---|---|---|---|
| JSON-2 | `/json/2/{model}/{method}` | Odoo 19 | A Bearer key, no round trip |
| JSON-RPC | `/jsonrpc` | Odoo 8 | Database + login + key, via `common.authenticate` |
| XML-RPC | `/xmlrpc/2/common` and `/object` | Every version | The same three |

Both RPC protocols answer a refusal at **HTTP 200**. A reader taking `result ?? []` would turn an
access error, a missing model and a wrong database into an empty answer — the same failure that cost
a week on JSON-2, twice over. Odoo answers `false` for a credential it does not accept, so the uid
check is for a *positive integer*: `(int) false` is 0, and 0 is a real uid.

XML-RPC is encoded and parsed by hand, because `ext-xmlrpc` left PHP in 8.0 and its encoder coerced
what it could not represent. This one refuses, and the parser leaves entity loading off.

### What the owner can set, and what setting it may not do

Protocol, mode, series 14.0–20.1, hosting, edition and the RPC login, behind the password again.
Switching protocol **clears the ladder, the verification and the health state** — what was verified
was verified over the old protocol. Correcting the version alone clears nothing. A pairing whose
endpoint does not exist is refused; one merely untested is saved and warned about. Nothing is
deleted.

**Verified:** 1,077 backend across Odoo, Sync, Architecture, Unit/Odoo, Api and the OpenAPI
document; 1,428 Flutter; 512 node; the panel photographed in Arabic, English and dark with no
console error; migrations rolled back and reapplied. Thirteen negative checks.

---

## R10.13 — forecasting when a registration threshold will be crossed

§10 asks for "monitoring registration thresholds and forecasting when they will be reached — only
with appropriate assumptions and coverage". M4d built the monitoring. This is the forecast, and the
qualification is most of the work.

### Where it lives, and why not in one place

`ModuleBoundaryTest` allows `Legal` only `Access`, `Approvals` and `Money`, so Legal cannot see
`ForecastEngine`; `FinancialEngineTest::money_is_only_aggregated_inside_the_engine` excludes `Http`,
so the arithmetic cannot live in the controller. The seam that satisfies both already existed:
R21.21's penalty projection has `PenaltyExposure` return plain buckets, `ForecastEngine` consume
them, and `LegalRiskController` hold both. This follows it exactly.

| Piece | Where | What it does |
|---|---|---|
| Monthly series | `DerivedFigures::seriesFor()` | The same rows and the same `MoneySum` that `sum()` reads, bucketed by month |
| Coverage floor | `DerivedFigures::importedFromFor()` | The backfill floor for the entity's **own verified** companies |
| Projection | `ForecastEngine::project()` | Unchanged; handed a `Series`, returns a `Projection` |
| Window fold | `ThresholdCrossing::fold()` | Re-sums each rule's own window at every projected month |
| Composition | `LegalThresholdController::forecast()` | The one place holding all three |

The engine buckets a month as its first day and the fold counts in `Y-m`. That seam was verified by
running a projection through it rather than assumed — guessing wrong would have silently refused
every forecast, with the refusal reading as "insufficient history".

### The arithmetic, which is the whole correctness question

The window is re-resolved and re-summed at every evaluated month. It is never accumulated. A rolling
twelve months drops a month as it gains one, so its total can fall for five consecutive months while
every projected month is positive; calendar, fiscal and quarterly windows reset to nought at their
boundary. An accumulator is right for exactly one of the six windows — `since_inception` — and right
for the three resetting ones **until the first reset**, which is how the bug ships green: a
two-month horizon run in October passes for `calendar_year`. Every reset test here spans a reset.

On the worked fixtures the accumulator dates the crossing **eleven months early** (rolling-12, where
the window is at its trough while the projection rises) and **eight months early** (calendar year),
both in the direction that tells a business to register before it must.

### What is refused, and what is said instead of a number

| Situation | Answer |
|---|---|
| Already crossed | No date. A date for an event that has happened is a contradiction. |
| Position could not compare | That reason, unchanged — not a second one invented here. |
| No monthly series | Refused, with the coverage that was available. |
| `since_inception` window | Not projected at all. |
| Too little history | The engine's own `observations_needed` / `observations_available`. |
| Gap inside a future window | The walk **stops** rather than skipping the month. |
| Fiscal year not starting on the 1st | Refused by name, with the day quoted. Whole months cannot fold it. |
| Month the backfill only partly reached | Leaves the series with the months before it. |

That last one was a defect in my own first draft, found by an independent design pass: the comment
above the guard described the hazard — "a part-month summed as if it were whole understates that
month, which, in a series a trend is fitted to, reads as a dip the business never had" — and the
condition underneath compared the floor against the month's **end**, admitting exactly that month.
Comparing against the first day costs at most one month of history and removes a fabricated dip from
the middle of it.

`importedFromFor()` deliberately duplicates `HistoricalCoverage::importedFrom()`'s rule rather than
calling it: that helper takes a `MetricContext`, which derives from the **selected** companies, and
this series reads the companies **verified against the entity**. Asking about the wrong set would
hide imported months or, worse, fit a projection to months nobody has read. Documented in both
places to change together.

### What the reader is given with every date

The whole `Projection` — `method`, `methodology`, `accuracy`, `caveat`, in both languages — plus
`coverage` (months in span, measured, not imported, the floor, companies counted and excluded). The
crossing is `YYYY-MM`, never a day: a monthly history cannot locate a crossing inside a month, and a
`YYYY-MM` string cannot be rendered as a statutory due date, every real one here being `YYYY-MM-DD`.
Where the engine published an error band, the same fold runs against its upper bound and returns the
earliest crossing the band admits; where it withheld the band, this is withheld too.

`finance.view` gates the whole payload, not individual fields. On the position screen a limit
without its figure still says what the law requires; a crossing date without the figure behind it is
this business's own turnover expressed as a date.

### Claims that had to be withdrawn

Four places published "no forecast". Each was revised rather than left to contradict the new route:
`ThresholdPosition` and `DerivedFigure` now say why *those classes* still hold none and where the
projection is; `legal.threshold_has_no_forecast` in both languages, and the position route's OpenAPI
description, now say these figures are measured and the projection is served separately and labelled.

**Verified:** `ThresholdForecastApiTest` 7 tests / 125 assertions; `ThresholdCrossingTest` 13 / 93;
1,554 Legal and Architecture tests, 18,977 assertions; pint clean; 317 paths in the API document.
Negative checks 237 (accumulate instead of re-sum — 6 of 13 failed), 238 (skip an unknown window
rather than stopping), 239 (drop the mid-month fiscal guard) and 240 (admit the part-traded current
month — 2 failed) each bit and were restored byte-identical. The two client renderers are held by
the M9 workstream and land with it.
