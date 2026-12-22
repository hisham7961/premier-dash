# V2.1 Phase A — the verification gap register

What a focused verification pass found, and what is left to do about it.

## How this was produced, and what it is not

Seven disciplines, one verification agent each, in isolated worktrees against isolated test
databases (`premier_v1`–`premier_v8`), with the implementation work kept out of their hands:
financial accounting and Odoo semantics, BI and statistics, database and performance, AI
architecture and tool orchestration, AI security and privacy, web and Flutter product quality,
and QA and release. Each agent's findings then went to a second agent whose only instruction
was to refute them, finding by finding, against the code rather than against the claim.

**A separate Claude context is a separate verification pass. It is not an external human audit
and not a different AI model.** Every finding below points at a file and a line, a command that
was run, or a test that was executed; where a verifier could not establish something it is
marked `UNVERIFIED` rather than assumed either way. Sixteen agents, 929 tool calls.

**Re-checked 2026-12-18**, against the current tree rather than against the claim, and then
extended the same day by this branch's pre-review audit, and **re-derived row by row against
`456cee4`** when the effective-grant cycle landed. Of the hundred and seven, **eighty-two are
closed and five are withdrawn; twenty are open**. The twenty-six that moved in the first re-check
are evidence of how stale a register goes if nobody
re-runs its own checks: both criticals had been closed by the 302-case evaluation corpus and the
register still called them open. Each closure below carries the command or the file that settles
it, and nothing is marked closed on the strength of an intention.

Counting is mechanical and reproducible: the state column of the table below holds `closed`,
`withdrawn`, or `open` — and one row reads `open (partial)`, which counts with the open, because
most of it closed this cycle and two named parts of it did not. Anything that is not exactly
`closed` or `withdrawn` is counted as standing, which is the direction a register should round in.

**Withdrawn** is not a quieter word for closed. It is used for five rows in all, and they divide
three and two. **Three describe the verification run itself** rather than the software — its
baseline commit (`head-does-not-match-the-brief`), its working tree (`tree-not-clean`) and the
positive result of its own sweep (`fixed-findings-sweep-no-absent-fix`). **Two had a stated
remaining action that already read "none required"** — `qty-returned-absent` and
`uom-records-not-mirrored`, each withdrawn on its own evidence. Three plus two is the five the
state column holds. This sentence counted "five rows that describe the verification run itself"
and then "two" more, which is seven, and seven rows have never been withdrawn — the register's own
uncounted arithmetic, in the paragraph whose whole subject is why the word is used at all, and it
survived the `456cee4` re-derivation that recounted the totals above it. Each carries its reason,
because a finding that is withdrawn quietly is a finding that comes back.

Seventy of the hundred and seven came from the refutation pass. Three were filed later by V2.1 §24 as
the evaluation corpus was built — `grain-two-ladders`, `classifier-ties-unplaced` and
`prompt-names-not-minimised` — and two during the re-check, by carrying out a remaining action
rather than by reading code: `trend-chart-not-told-its-grain` and `bucket-read-as-an-instant`
both fell out of re-rendering the dashboard trend at a year, which `grain-two-ladders` asked for
in a single closing sentence. The verdict and severity tables below count the pass's seventy and
are left as the pass left them, so they do not add to the total by design.

**Twenty-three were filed by this branch's own pre-review audit**, run before the pull request was
offered for review rather than after: six read-only investigators over private data, documentary
claims, dead code paths, Odoo read-only enforcement, scope isolation and silent omissions, each
piped to an adversarial refuter whose only instruction was to overturn the finding against the
code. Forty-six findings came back and **not one was refuted**; twenty-three were already
registered rows and twenty-three are new. A twenty-fourth row was filed by CI, against this
branch's own change: see `allowed-hosts-declared-but-not-passed-to-the-containers`. The isolation batch is why the branch was not offered
for review on the day its suites first went green: it found a cross-connection leak in a financial
figure (`payment-behaviour-joins-unscoped-by-connection`) and eight more scope defects beside it,
every one of them fixed and held by a regression test that fails when the fix is reverted.

**Eight more were filed by the cycle that ends at `456cee4`**, and they divide three ways. **Three
the cycle created itself**, and found by reviewing its own work: two permission escapes that the
§27 narrowing opened and that no route could have caught — a gate that runs in process reads one
key and cannot stack two middlewares — and a gate test written in the same change as the screen it
guards, which asserted an absence against a list row that had never been built and so passed with
the permission it was testing removed. That last one is why the other two were looked for at all:
a suite that goes green on a gate it is not exercising is the failure mode §54 is about, and once
one vacuous assertion was found the question became which others were. **Three are older defects
the same review turned up beside them** — a flag naming a key its own list was not filled behind,
a counted Arabic label with a raw integer in it, and a screen contradicting itself about how many
conditions ran — none of them this cycle's doing and all of them closed in it. **Two are open**:
the client half of §27's narrowing and the permission centre's silence about refinements. Neither
is closed by the server-side work that closed its parent row, and both are counted as standing
rather than written up as a footnote to a closure.

The pass was launched against `046b0ac`. Twenty-one of the seventy closed in response to the pass
itself: four were overtaken by work that landed while the pass ran, and seventeen — including
the one critical privacy defect, both unit-of-measure findings, the duplicate change primitive, the collections
gates, both misstated performance citations, the absent runtime agents, the absent task
classification, both report-generation findings and the absent financial audit — were fixed in
response to it. Each says so under *Resolution*. Thirty-two more of the pass's seventy have closed
in the cycles since, so **fifty-three of the seventy are closed and five are withdrawn; twelve
stand** against the current tree and are the input to the rest of V2.1. Twenty-one closed plus
thirty-two closed since, plus the five withdrawn and the twelve standing, is the seventy. This
sentence read "the remaining 49 stand" until `456cee4`, which was the arithmetic of the day it was
written and had not been re-derived since — the same defect the register exists to catch, in the
register's own header.

One finding below — `grain-two-ladders` — was **not** produced by that pass. It was found later,
during V2.1 §24, by an evaluation case whose expected answer was derived from the documented
grain ladder and did not match the one the payload uses. It is recorded here because this is
where open findings live, not because the pass found it; the counts in the table below describe
the pass and are left as the pass left them.

## What the refutation pass changed

| Verdict | Count | Meaning |
|---|---:|---|
| CONFIRMED | 57 | Could not be refuted on any axis the refuter tried. |
| OVERSTATED | 10 | Real, but narrower or less severe than first written; the severity here is the corrected one. |
| UNDERSTATED | 2 | Worse than first written. |
| REFUTED | 1 | Not a defect. Kept in the register with its refutation, because a finding that is withdrawn quietly is a finding that comes back. |

By severity: 3 critical, 22 high, 25 medium, 20 low. By status: 27 partial, 19 missing, 13
incorrectly marked complete, 11 implemented-but-unverified.

## The register

`fixable here` distinguishes work this session can do from work that needs the owner (a
credential, a device, a paid provider) or infrastructure that does not exist in this container.

| Finding | Severity | Verdict | Status | Fixable here | State |
|---|---|---|---|---|---|
| `askedabout-subject-leaks-plaintext` | critical | CONFIRMED | MISMARKED | yes | closed |
| `eval-case-count-48-of-300` | critical | CONFIRMED | PARTIAL | yes | closed |
| `eval-corpus-absent` | critical | CONFIRMED | MISSING | yes | closed |
| `ai-refusal-widget-test-not-photographed` | high | UNDERSTATED | MISMARKED | yes | closed |
| `ai-withheld-states-never-rendered` | high | CONFIRMED | MISMARKED | yes | closed |
| `eval-arabic-questions-near-zero` | high | CONFIRMED | PARTIAL | yes | closed |
| `eval-zero-forecast` | high | CONFIRMED | MISSING | yes | closed |
| `classifier-ties-unplaced` | low | CONFIRMED | PARTIAL | yes | closed |
| `prompt-names-not-minimised` | medium | CONFIRMED | PARTIAL | partly | open |
| `grain-two-ladders` | medium | CONFIRMED | PARTIAL | yes | closed |
| `trend-chart-not-told-its-grain` | medium | CONFIRMED | PARTIAL | yes | closed |
| `bucket-read-as-an-instant` | medium | CONFIRMED | PARTIAL | yes | closed |
| `eval-zero-rankings-quantity-company` | high | CONFIRMED | MISSING | yes | closed |
| `eval-zero-reports-exports` | high | CONFIRMED | MISSING | yes | closed |
| `exports-synchronous-no-queue` | high | CONFIRMED | MISSING | yes | closed |
| `insights-residual-correlated-subquery` | high | CONFIRMED | PARTIAL | yes | closed |
| `no-ai-financial-audit` | high | CONFIRMED | MISSING | yes | closed |
| `no-ai-report-generation` | high | CONFIRMED | MISSING | yes | closed |
| `no-runtime-agents` | high | CONFIRMED | MISSING | yes | closed |
| `no-task-classification` | high | CONFIRMED | MISSING | yes | closed |
| `order-invoice-subject-never-minimised` | high | CONFIRMED | PARTIAL | yes | closed |
| `parity-auth-lock-setup-not-photographed` | high | CONFIRMED | MISMARKED | yes | closed |
| `parity-panelscreen-zero-coverage` | high | CONFIRMED | MISMARKED | yes | closed |
| `parity-supplier-profile-not-photographed` | high | CONFIRMED | MISMARKED | yes | closed |
| `performance-doc-mismarks-the-sql-fix-as-not-attempted` | high | UNDERSTATED | MISMARKED | yes | closed |
| `reconciliations-no-composite-index` | high | **REFUTED on measurement** | MISSING | yes | closed |
| `refused-functions-one-cell-from-re-refusal` | high | CONFIRMED | UNVERIFIED | yes | open |
| `refused-functions-unverified-at-head` | high | CONFIRMED | UNVERIFIED | yes | closed |
| `uom-line-level-never-synced` | high | CONFIRMED | PARTIAL | yes | closed |
| `uom-line-unit-not-mirrored` | high | CONFIRMED | MISMARKED | yes | closed |
| `ai-generated-reports-absent` | medium | OVERSTATED | MISSING | yes | closed |
| `askedabout-templates-asserted-only-by-length` | medium | CONFIRMED | UNVERIFIED | yes | open |
| `ceiling-test-only-exercises-the-slow-path` | medium | CONFIRMED | UNVERIFIED | yes | closed |
| `collections-permission-gate-ineffective` | medium | CONFIRMED | PARTIAL | yes | closed |
| `customer-analysis-not-specialised` | medium | CONFIRMED | PARTIAL | yes | open |
| `customer-document-history-capped` | medium | CONFIRMED | PARTIAL | yes | open |
| `customer-list-fold-unbounded` | medium | OVERSTATED | MISSING | yes | closed |
| `eval-categories-covered-only-as-component-tests` | medium | CONFIRMED | PARTIAL | yes | closed |
| `eval-zero-tax-presentation` | medium | OVERSTATED | MISSING | yes | closed |
| `export-ceiling-checked-after-the-file-is-written` | medium | CONFIRMED | PARTIAL | yes | closed |
| `growth-calculator-second-primitive` | medium | CONFIRMED | PARTIAL | yes | closed |
| `head-does-not-match-the-brief` | medium | CONFIRMED | UNVERIFIED | owner/infra | withdrawn |
| `mockchat-fixtures-untested` | medium | CONFIRMED | UNVERIFIED | yes | closed |
| `multi-step-is-a-tool-loop` | medium | CONFIRMED | PARTIAL | yes | open |
| `no-answer-export` | medium | CONFIRMED | MISSING | yes | open |
| `no-document-comparison` | medium | CONFIRMED | MISSING | yes | open |
| `no-result-cache-outside-the-four-kpi-views` | medium | CONFIRMED | MISSING | yes | open |
| `no-trigram-index-for-global-search` | medium | CONFIRMED | MISSING | yes | closed |
| `perf-citation-does-not-support` | medium | CONFIRMED | MISMARKED | yes | closed |
| `perf-still-open-understates` | medium | OVERSTATED | MISMARKED | yes | closed |
| `product-analysis-not-specialised` | medium | CONFIRMED | PARTIAL | yes | open |
| `shots-untracked-and-web-shotlist-uncommitted` | medium | CONFIRMED | UNVERIFIED | owner/infra | closed |
| `sumbykey-zero-nocurrency-divergence` | medium | CONFIRMED | PARTIAL | yes | closed |
| `uncached-dashboard-still-folds-in-php` | medium | CONFIRMED | PARTIAL | yes | open |
| `verification-not-independent` | medium | CONFIRMED | PARTIAL | yes | open |
| `attachment-manifest-prepended-after-outbound` | low | CONFIRMED | PARTIAL | yes | closed |
| `config-key-guard-reach` | low | OVERSTATED | PARTIAL | yes | closed |
| `customer-list-php-fold-not-on-sql-path` | low | REFUTED | PARTIAL | yes | closed |
| `fixed-findings-sweep-no-absent-fix` | low | CONFIRMED | UNVERIFIED | owner/infra | withdrawn |
| `gross-profit-unit-consistency` | low | CONFIRMED | UNVERIFIED | owner/infra | open |
| `list-screens-docstring` | low | CONFIRMED | PARTIAL | yes | closed |
| `locale-ref-guard-reach` | low | CONFIRMED | PARTIAL | yes | closed |
| `model-errors-not-minimised` | low | OVERSTATED | PARTIAL | yes | closed |
| `moneysum-null-amount-throws` | low | CONFIRMED | PARTIAL | yes | closed |
| `parity-saved-and-standing-sheets-not-photographed` | low | OVERSTATED | MISMARKED | yes | closed |
| `physical-returns-unmetered` | low | OVERSTATED | MISSING | yes | closed |
| `provider-log-suppression-unasserted` | low | CONFIRMED | UNVERIFIED | owner/infra | closed |
| `qty-returned-absent` | low | CONFIRMED | MISSING | owner/infra | withdrawn |
| `rate-calendar-not-scheduled-and-adds-per-request-probes` | low | OVERSTATED | PARTIAL | yes | closed |
| `reports-test-money-column` | low | CONFIRMED | PARTIAL | yes | closed |
| `stale-test-counts` | low | CONFIRMED | MISMARKED | yes | closed |
| `tool-arguments-echoed-unminimised` | low | CONFIRMED | PARTIAL | yes | closed |
| `tree-not-clean` | low | CONFIRMED | UNVERIFIED | owner/infra | withdrawn |
| `uom-description-overclaims` | low | OVERSTATED | MISMARKED | yes | closed |
| `uom-records-not-mirrored` | low | CONFIRMED | PARTIAL | owner/infra | withdrawn |
| `live-odoo-host-in-runtime-defaults` | high | CONFIRMED | MISSING | yes | closed |
| `live-odoo-host-remains-in-history-and-prose` | medium | CONFIRMED | PARTIAL | owner/infra | open |
| `gitleaks-config-misdescribes-its-own-exclusions` | low | CONFIRMED | MISMARKED | yes | closed |
| `contact-fixture-at-a-registrable-domain` | low | CONFIRMED | MISSING | yes | closed |
| `partner-identity-unscoped-by-connection` | high | CONFIRMED | MISSING | yes | closed |
| `handset-layout-five-of-eight-combinations` | low | CONFIRMED | PARTIAL | yes | closed |
| `renewal-partner-join-unscoped-by-connection` | high | CONFIRMED | MISSING | yes | closed |
| `payment-behaviour-joins-unscoped-by-connection` | high | CONFIRMED | MISSING | yes | closed |
| `audit-tool-rewidens-the-request-scope` | high | CONFIRMED | MISSING | yes | closed |
| `scheduled-report-combines-without-permission` | high | CONFIRMED | MISSING | yes | closed |
| `queued-export-runs-with-an-empty-company-scope` | medium | CONFIRMED | MISSING | yes | closed |
| `deselected-company-still-pushes-alerts` | high | CONFIRMED | MISSING | yes | closed |
| `dashboard-builder-accepts-any-connection-id` | high | CONFIRMED | MISSING | yes | closed |
| `sync-checkpoint-null-company-ignores-connection` | medium | CONFIRMED | MISSING | yes | closed |
| `handset-company-payload-keys-never-matched-the-api` | medium | CONFIRMED | MISSING | yes | closed |
| `record-views-name-neither-company-nor-connection` | medium | CONFIRMED | MISSING | yes | closed |
| `no-connection-selection-in-the-global-switcher` | medium | CONFIRMED | MISSING | yes | open |
| `handset-panel-widgets-claim-web-only-for-screens-that-exist` | low | CONFIRMED | MISMARKED | yes | closed |
| `section-27-named-permissions-with-no-counterpart` | medium | CONFIRMED | PARTIAL | yes | closed |
| `business-profile-terminology-is-served-and-read-by-nobody` | medium | CONFIRMED | MISSING | yes | open (partial) |
| `data-quality-web-only-is-justified-against-a-rule-46-does-not-contain` | medium | CONFIRMED | MISMARKED | yes | closed |
| `metric-unavailable-details-are-english-only` | low | CONFIRMED | PARTIAL | yes | open |
| `dashboard-store-silently-ignores-shared` | low | CONFIRMED | MISMARKED | yes | open |
| `allowed-hosts-declared-but-not-passed-to-the-containers` | high | CONFIRMED | MISSING | yes | closed |
| `report-definition-read-the-stored-grant-past-the-refinement-rule` | high | CONFIRMED | MISMARKED | yes | closed |
| `projection-reports-needed-a-second-key-no-refinement-could-supply` | medium | CONFIRMED | MISSING | yes | closed |
| `customer-payments-flag-named-a-key-its-list-was-not-filled-behind` | low | CONFIRMED | MISMARKED | yes | closed |
| `handset-navigation-absences-asserted-before-the-row-was-built` | medium | CONFIRMED | UNVERIFIED | yes | closed |
| `flutter-plural-count-unisolated-and-ungrouped-in-arabic` | low | CONFIRMED | PARTIAL | yes | closed |
| `quality-centre-contradicted-itself-on-how-many-conditions-ran` | medium | CONFIRMED | MISMARKED | yes | closed |
| `neither-client-knows-the-six-narrowed-keys` | medium | CONFIRMED | PARTIAL | yes | open |
| `permission-centre-does-not-surface-refinements` | medium | CONFIRMED | MISSING | yes | open |

## The three critical findings, in one sentence each

1. **`askedabout-subject-leaks-plaintext`** — under protected mode the subject of the current
   turn (a customer, supplier or product name) still reaches the hosted provider in plain text.
   This is a privacy defect in the product, not a missing feature.
2. **`eval-corpus-absent`** and **`eval-case-count-48-of-300`** — §24 asks for at least 300
   distinct evaluation cases with independently derived expected results. There are about 48,
   and no corpus file of any kind. Eight of the twenty-one categories are covered by component
   tests rather than by evaluation cases, and five categories have none at all.

## What was verified as genuinely working

The verifiers were asked to report what they confirmed as well as what they found, so that the
next pass does not reopen it. Recorded in full in each agent's own notes; the substantive ones:

* Sales rankings by revenue and by quantity, and metric switching that genuinely reorders the
  ranking (`QueryEngineTest::switching_the_metric_reorders_the_ranking`).
* **Sorting across the complete filtered dataset, never the page** — `QueryEngine` sorts every
  bucket and only then slices, pinned by four tests including one that ranks three groups and
  returns one.
* Mixed units of measure across products are flagged rather than silently summed, and the
  disclosure reaches both clients. The gap is narrower and is recorded as
  `uom-line-level-never-synced`: the unit a *line* was recorded in is not mirrored at all.
  **Both closed in V2.1** — see their *Resolution* entries.
* No fix recorded as applied in an earlier cycle was found absent from the code at HEAD
  (`fixed-findings-sweep-no-absent-fix`).

## Detail

### `askedabout-subject-leaks-plaintext`

**The subject of the current turn (a customer/supplier/product name) reaches the hosted provider in plain text under protected mode**

critical · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §21 (protected privacy must cover user-entered prompts and everything the application composes alongside them); V2 "never send protected data to an unapproved model" / "do not silently relax privacy restrictions"

*Evidence.* backend/app/Domain/Ai/Answer/Answerer.php:796 runs the AskedAbout manifest through `$minimiser?->apply(...)` ONLY. The minimiser is created empty at Answerer.php:179 and is taught names at exactly two places: from earlier turns' identities at Answerer.php:195-205, and from tool results at ToolRegistry.php:208-216 (`grep -rn '\->learn(' app/` returns only Answerer.php:198 and ToolRegistry.php:210). The current turn's `$about` is never learned, and Minimiser::apply() returns the text untouched when nothing has been learned (Minimiser.php:92-94). Verified in isolation: `php -r` on Minimiser gave `EMPTY MINIMISER apply(): The reader is asking from the customer screen for: "Al-Noor Trading Co."` …

*Remaining action.* Teach the minimiser from the current turn's `$about` (kind/id/label) before Answerer.php:796 — i.e. call `$minimiser->learn($about->kind, $about->id, $about->label)` in the same block as Answerer.php:195-205 — and send the manifest through `outbound()` rather than bare `apply()` so contacts are scrubbed too. Add a test asserting the subject's name is absent from the bytes sent on the FIRST turn. Correct the comment a…

*Resolution.* Fixed in this cycle. `Answerer::answer()` now teaches the minimiser the current turn's subject before the first byte, mapping an order or invoice to the customer its label actually names, and the manifest goes out through `outbound()` so it is contact-scrubbed as well as tokenised. `HistoryMinimisationTest::the_subject_of_the_very_first_turn_is_withheld_too` asserts the name is absent from the bytes sent with no history at all.

### `eval-case-count-48-of-300`

**Only ~48 distinct evaluation cases exist against a requirement of 300 (16%)**

critical · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §24 — at least 300 DISTINCT evaluation cases

*Evidence.* Counted from real files. Question-posing call sites: `grep -c -e '->answer(' tests/Feature/Ai/*.php` = 50 (AnswererTest 40, AttachmentAnswerTest 9, HistoryMinimisationTest 1); `grep -rn 'conversations/ask' tests/ --include=*.php | wc -l` = 40 (AiConversationTest, AskedAboutTest, AttachmentApiTest). That is 90 invocations. DISTINCT question strings = 48: 45 from the union of `answer($user, $this->scope($user), '<q>')` and `'question' => '<q>'` (written to /tmp/claude-0/s/893357922305/scratchpad/questions.txt), plus 3 multi-line call sites at AnswererTest.php:1082, :1191 and :1217. Six of the 48 are not questions at all but conversation-ownership placeholders ('Mine', 'Mine one', 'Mine two', '…

*Remaining action.* Add at least 252 further distinct cases. Each needs its own question and an expectation derived independently of the code under test.

*Resolution.* Closed. 302 cases, all with distinct `ask` strings and distinct ids, across 25 categories: brand 12, cash 12, company 12, compare 14, cust 16, export 6, fcast 14, follow 6, fresh 14, fx 8, growth 14, inject 3, metric 16, multi 6, opex 12, period 16, priv 14, qty 14, rank 14, recv 14, report 12, stock 12, sub 12, tax 17, whatif 12.

### `eval-corpus-absent`

**No AI evaluation corpus exists anywhere in the repository**

critical · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §24 — at least 300 distinct evaluation cases

*Evidence.* `find . -iname '*eval*'` (excluding vendor/node_modules/build) returns only three unrelated files: backend/app/Domain/Odoo/Support/DomainEvaluator.php, backend/app/Console/Commands/NotificationsEvaluate.php, .claude/agents/ai-evaluator.md. `grep -rn "eval|corpus|Corpus|Eval" --include=*.php tests app/Domain/Ai` returns matches only in backend/tests/Support/ConversionCorpus.php:31 (the CURRENCY conversion corpus from commit 70b1b81) and its three consumers under tests/Feature/Money/. `find backend/tests -type d` lists no eval directory. There is no question/expected-answer dataset, no fixture bank, no PHPUnit DataProvider in any AI test (`grep -cE '#\[DataProvider|@dataProvider'` = 0 in all 1…

*Remaining action.* Author an evaluation corpus (e.g. backend/tests/Support/AiEvaluationCorpus.php plus a driver test) holding >=300 distinct (question, independently-expected-answer) cases across the 21 named categories, with expectations hand-derived rather than captured from the implementation, run against the existing deterministic MockChat/scripted-fake provider.

*Resolution.* Closed. `backend/tests/Support/AiEvaluationCorpus.php` holds the corpus and `tests/Feature/Ai/EvaluationCorpusTest.php` drives it against the scripted provider; `resources/ai/evaluation-corpus.json` is the exported copy and `ExportAiCorpus` regenerates it. 302 cases, each with its own `ask`, the tool and arguments it should reach for, the figures expected, and a `why` deriving them by hand from the fixtures.

### `ai-refusal-widget-test-not-photographed`

**Row 112 claims an AI refusal is 'rendered' and 'photographed'; no recorded answer contains a refusal and the handset's coverage is a widget test, which the matrix's own legend ranks below photographed**

high · UNDERSTATED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §25 (AI chat error states) / docs/v2/PARITY_MATRIX.md:112, legend at :95-98

*Evidence.* docs/v2/PARITY_MATRIX.md:112 '**A refusal is drawn as a refusal** | ✅ rendered | ✅ photographed'. `grep -rln refus tools/screens/fixtures/` returns only ai-capabilities.json / ai-capabilities-ar.json (whose hit is the unrelated key `refused_extensions` at ai-capabilities.json:34) and analytics-forecast-holed.json (a forecast refusal sentence at line 55) — there is no AI answer fixture with a refused turn, and the conversation fixtures' four turns are all `state: answered`. The handset's real coverage is mobile/test/assistant_test.dart:429 `testWidgets('a refusal is drawn as one')`. docs/v2/PARITY_MATRIX.md:95-98 defines 'Widget tests' as weaker than photographed and says a row carrying that …

*Challenge.* The filed evidence holds (no fixture has state 'refused'; grep -rln refus tools/screens/fixtures/ returns only analytics-forecast-holed.json and ai-capabilities{,-ar}.json; legend at :95-98 ranks widget tests below photographed), but it is worse than filed: assistant_test.dart:429 opens conversation 5, whose four turns are all state 'answered', and asserts only the prose 'I cannot run SQL' and '1 lookup' — it never e…

*Remaining action.* Change the mobile cell for row 112 to 'widget tests' (the word the file already defines for exactly this case), or record a refused-answer fixture and shoot it.

*Resolution.* Closed, by recording the fixture rather than restating the claim. `tools/screens/fixtures/ai-conversation-withheld-{en,ar}.json` carries a turn in the `refused` state with its stated reason, and `mobile/test/screen_shots.dart` shoots it as `assistant-withheld` in both languages and both themes. The picture shows the amber **Refused** chip — the word, not a colour — above the refusal's own sentence.

### `ai-withheld-states-never-rendered`

**The AI Core rows for a withheld conversation title and for turns hidden by a lost permission claim rendered/photographed on both clients, but every recorded AI payload has title_withheld false and meta.withheld 0**

high · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §25 (AI chat, conversation memory) / docs/v2/PARITY_MATRIX.md:114, :115

*Evidence.* docs/v2/PARITY_MATRIX.md:114 '**A title the reader may no longer read** | ✅ rendered | ✅ photographed' and :115 '**Turns hidden by a permission since taken away** | ✅ rendered | ✅ photographed'. The recorded answers both clients are photographed against carry neither state: tools/screens/fixtures/ai-conversations-en.json:6 and :17 are `"title_withheld": false` (the whole file holds two conversations, both false), and tools/screens/fixtures/ai-conversation-en.json:174 is `"withheld": 0` with all four messages `"state": "answered"` (lines 16, 28, 141, 153); the Arabic copies scan the same. Neither shot harness patches them: `grep -n 'refus|withheld' mobile/test/screen_shots.dart` returns nothi…

*Remaining action.* Record a fixture with title_withheld true and at least one withheld turn, shoot both clients against it, or restate rows 114-115 as covered by unit tests only. Mobile shots can be produced here; the web half cannot (see shots-untracked-and-web-shotlist-uncommitted).

*Resolution.* Closed, both halves, on the handset. The thread: the same fixture carries `meta.withheld: 2`, and the shot shows *2 earlier turns cover companies you no longer have access to and are not shown.* The title: `tools/screens/fixtures/ai-conversations-withheld-{en,ar}.json` carries `title_withheld: true`, shot as `assistant-list-withheld`, and the row reads *يخصّ شركة لم تعد ضمن صلاحيتك* rather than drawing a blank. The thread's app bar deliberately says *Assistant* rather than the conversation's title, so the withheld title belongs to the list and is photographed there.

### `eval-arabic-questions-near-zero`

**Arabic questions: one server-composed case, zero free-text Arabic questions**

high · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §24 category — Arabic questions

*Evidence.* `grep -rnE "(question'? *=> *'[^']*[ء-ي]|answer\(.*[ء-ي].*\))" tests/ --include=*.php` returns NOTHING: not one Arabic question string is ever posed. The only Arabic-question test is AskedAboutTest.php:400-414 the_arabic_reader_gets_the_arabic_question, where the client sends `'intent' => 'analyse'` plus a context and the SERVER writes the question; the test asserts only `assertStringContainsString('حلّ' , ...)` and `('المنتج', ...)` (lines 411-412) — no expected answer. Arabic coverage that does exist is on the answer side only: FigureCheckTest.php:127-144 (4 Arabic-numeral figure cases), AnswererTest.php:588 and AiConversationTest::the_arabic_locale_produces_arabic_notes_on_a_withheld_turn…

*Remaining action.* Add free-text Arabic questions across every category, each with its own expected Arabic answer, so the Arabic path is evaluated and not merely compiled.

*Resolution.* Closed. 104 of the 302 cases are free-text Arabic, spread across the categories rather than gathered in one — e.g. `كم عدد الطلبات في الشهر الماضي؟` — each with its own expected answer.

### `eval-zero-forecast`

**Forecast interpretation: ZERO evaluation cases**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §24 category — forecast interpretation

*Evidence.* `grep -rni forecast tests/Feature/Ai/*.php tests/Unit/Ai/*.php` returns NOTHING. `grep -rn 'forecast|Forecast' app/Domain/Ai -r` returns only app/Domain/Ai/Gateway/MockChat.php:65-67, a demo-mode canned string. No AI tool exposes forecasting: the five registered tools are query_metrics (AnalyticsQueryTool.php:61), read_attachment (AttachmentTool.php:49), business_insights (InsightTool.php:43), list_metrics (MetricCatalogueTool.php:30) and data_freshness (SyncStatusTool.php:36); none accepts a forecast argument.

*Remaining action.* The decision is made and the blocker is cleared: the assistant **is** meant to interpret forecasts, and the tool now exists. What remains is the cases themselves, which belong to the corpus (`eval-corpus-absent`), so this entry stays open until they are written.

*Progress (V2.1).* The question the entry asked has been answered in code. `Intelligence\Forecast\Outlook` was extracted from the `/api/v1/analytics/forecast` controller body so the endpoint and the assistant share one forecast path (`AnalyticsController::forecast()` is now nine lines delegating to it; the 57 pre-existing forecast tests still pass). `Ai\Tools\Definitions\ForecastTool` (`forecast`) runs it, is registered in `AppServiceProvider`'s `ToolRegistry` binding as the eighth tool, and is on the Forecasting specialist's `tools`. Its schema deliberately has **no** `method` argument — a model that could name a method could pick the one whose line it preferred — and a test asserts that absence. `tests/Feature/Ai/ForecastAnswerTest.php` adds 17 tests, 85 assertions. Documented at `docs/v2/AI_CORE.md` §6d.

Building it turned up two defects on the forecast path, both fixed and both covered:

- The tool's default period was written `last_12_months`, which is not one of `DateRange::presets()`, so every call that omitted a range would have been refused. The default is now `last_365_days`, and `the_default_period_is_one_this_system_knows` fails if it regresses.
- `HistoricalCoverage::importedFrom` parsed `backfill_oldest_date` in the application timezone (UTC) while the bucket cursor it is compared against in `QueryEngine` runs in business time (Asia/Kuwait). Three hours was enough to put the first month of the imported history on the wrong side of the boundary, so the month the backfill had actually reached was reported as a month nobody had read. It now reads the date in business time, as `DateRange::day()` already did, and `CoverageHorizonTest::the_horizon_is_the_start_of_that_day_in_business_time` asserts the instant rather than only the date — the pre-existing assertion used `toDateString()` and could not see the error.

A third, smaller correction belongs to the tool rather than the engine: `last_365_days` at a monthly grain begins mid-month, and the engine answers honestly for the fortnight inside the window — a fortnight presented as a month, which tilts the fit. `ForecastTool` snaps its history window forward to the next whole bucket of the chosen grain (`Grain::bucketStart`, new, with four unit tests including the Saturday business week). It only narrows, and it is in the tool rather than in `Outlook` because the Outlook screen's ranges are the owner's own and may deliberately begin mid-period.

*Resolution.* Closed. 14 `fcast-*` cases, e.g. *What do you expect revenue to be next month?*

### `eval-zero-rankings-quantity-company`

**Product rankings, quantity analysis and company comparisons: ZERO evaluation cases**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §24 categories — product rankings; quantity analysis; company comparisons

*Evidence.* Every metric and dimension the AI tests ever request, counted across tests/Feature/Ai/*.php: `grep -rhoE "'metrics' => \[[^]]*\]"` gives revenue ×36, inventory_value ×2, plus two deliberately broken ones ('revenu', [['revenue']); `grep -rhoE "'dimensions' => \[[^]]*\]"` gives ['customer'] ×9 and nothing else. Against that, the registries declare 50 metrics and 25 dimensions (printed by booting the app and dumping MetricRegistry::all() and DimensionRegistry::all()): the metric list includes qty_ordered, qty_delivered, qty_invoiced, qty_undelivered, returned_qty, invoiced_qty and the dimension list includes product, brand, category and company. So no AI test ever requests a quantity metric, a …

*Remaining action.* Add cases that rank by product/brand/category, that read the qty_* metrics (including the stock-is-point-in-time trap), and that break revenue down by company for a multi-company reader.

*Resolution.* Closed. 14 `rank-*`, 14 `qty-*` and 12 `company-*` cases, e.g. *Which products sold best last month?*, *How many units did we sell four months ago?* and *Break last month's revenue down by company.*

### `eval-zero-reports-exports`

**Report generation and exports: ZERO evaluation cases, and no tool to reach them**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §24 categories — report generation; exports

*Evidence.* The tool registry exposes exactly five tools (file:line listed in eval-zero-forecast); none generates a report or an export. `grep -rniE "export|report_|'report'" tests/Feature/Ai/*.php` matches only attachment fixtures that happen to be named like exports (AttachmentApiTest.php:470 'odoo-export.csv', AttachmentReaderTest.php:96, :488, :496) and VoiceTest.php:588 'capabilities_report_voice_input_and_output_separately'. No test asks the assistant to produce a report or an export.

*Remaining action.* Either add the capability and its cases, or record both categories as not-applicable to the assistant with the reason.

*Resolution.* Closed, by adding the capability rather than recording it as inapplicable. 12 `report-*` and 6 `export-*` cases, e.g. *Run the sales by customer report for last month* and the same question carried through to an export.

### `exports-synchronous-no-queue`

**Report export generation is synchronous inside the HTTP request; no queued export job exists**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2 §50 'non-blocking long report execution'; PERFORMANCE.md §8

*Evidence.* backend/app/Http/Controllers/Api/V1/ExportController.php:139 `$export = $runner->run($request->user(), $data['report'], $data['format'], $filters, [...]);` inside `store()` (declared :85). `ls app/Jobs/` returns exactly RunOdooSyncCycle.php, RunPostSyncPasses.php, SendPushNotification.php, SyncOdooStep.php — no export job. The one out-of-request path is a cron command, not a queue: backend/app/Console/Commands/DeliverScheduledReports.php:188 calls the same `$runner->run(...)`, registered at backend/routes/console.php:101 as `Schedule::command('premier:deliver-scheduled-reports')`.

*Remaining action.* Move ExportController::store onto a queued job that writes the ReportExport row first and returns 202, with the existing download/streaming path unchanged.

*Resolution.* Closed at `6b20c8a` — `RunReportExport`, `BoundedRows`, `mode` on POST /exports, progress, cancel, both clients.

### `insights-residual-correlated-subquery`

**The insights miss is two full ledger aggregations whose per-row residual is a correlated subquery**

high · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* PERFORMANCE.md §3 'Insights and forecasting' (4,340.7 ms p95, the one miss that is not the currency fold)

*Evidence.* backend/app/Domain/Intelligence/Insights/Detectors/Receivables.php:70 `$now = $this->finance->receivablesAsOf($context, $asAt);` and :76 `$before = $this->finance->receivablesAsOf($context, $previouslyAsAt);` — two different as-of dates, so two different compiled statements and no hit in MoneyAggregator's statement memo (backend/app/Domain/Analytics/Kpi/MoneyAggregator.php:99-105). Each resolves to backend/app/Domain/Analytics/Kpi/FinanceMetrics.php:351-366, which sums `AccountingEntryLine::residualAsOfSql(...)` over `ledgerAsOfQuery()` (FinanceMetrics.php:578-585: `where('date','<=',$asOf)` over all posted receivable lines, no upper-bounded range). backend/app/Models/AccountingEntryLine.php…

*Remaining action.* Replace the per-row correlated subquery with a single pre-aggregated join over accounting_reconciliations (group the applied amount by move line once, then join), and consider memoising the pair of as-of readings the detector takes.

*Resolution.* The pre-aggregated join this asked for was built after the finding was filed and is
what every caller now uses. `AccountingEntryLine::joinReconciledUpTo()` groups the applied amount
by move line once and LEFT-joins it; `residualAsOfSql($literal, RECONCILED_ALIAS)` then reads a
column instead of interpolating a correlated subquery. All six call sites in `app/` pass the
alias — `FinanceMetrics` at :365, :393 and :499, `RecordSource` at :615, `OpenItemSchedule` at
:87 and :170 — so the correlated branch is unreachable from application code and from the tests.
Measured, not argued: `business_insights` went from **15,577 ms to 1.3 ms**
(`docs/v3/PERFORMANCE_RESULTS.md` §9), on 790,848 ledger lines and 58,036 reconciliations across
four companies and two Odoo connections.

The second half — memoising the detector's pair of as-of readings — was considered and not done.
`Receivables::detect()` reads the balance at two different dates on purpose, and the two figures
genuinely differ; there is nothing to memoise that would not be a wrong answer. `MoneyAggregator`
keys its memo by compiled statement, so the two miss each other correctly rather than by
oversight.

What was added is a guard, because the correlated form still exists and returns the *same figure*
— a caller that forgets the alias is not wrong, only slow, in a way no test of the answer can see
and which does not show on a development database at all.
`tests/Architecture/ResidualJoinTest.php` fails if any file in `app/` reads the residual without
the alias, or reads the aliased column without attaching the join. Proved non-vacuous by dropping
the alias at `OpenItemSchedule.php:87`, which the first test reports by file and line.

### `no-ai-financial-audit`

**No financial audit capability in the AI runtime**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §14 — financial audit

*Evidence.* `grep -rni "audit" backend/app/Domain/Ai/` returns only prose in comments (Chat/Conversations.php:85 and :308) — no audit tool, class, route or detector. The nearest runtime capability is the deterministic insight engine reached through the `business_insights` tool (backend/app/Domain/Ai/Tools/Definitions/InsightTool.php:43), whose six detectors run no model at all; /home/user/premier-dash/docs/v2/AI_CORE.md:13-15 says so explicitly: "the Insights Centre ... is not an AI feature at all: deterministic detectors, no model". Nothing reconciles ledgers, tests balances or flags accounting inconsistencies through the assistant.

*Resolution (closed, V2.1).* Specified, then built as arithmetic. `App\Domain\Intelligence\Audit`
holds seven checks, each a query with a stated rule, run by `BooksAudit` over a period and the
reader's own company scope and reached through one tool, `financial_audit`, which the Audit and
Accounting specialists hold. The three the finding named are the first three: posted moves whose
debits do not equal their credits (`entries_balance`), receivable and payable lines whose
settlement flag contradicts their residual (`reconciliation_consistency`), and invoices whose
stored tax total disagrees with the sum of their own tax lines (`invoice_tax_agreement`). Four
more were added because each is a way a figure on a screen can be wrong without looking wrong:
the owner's tax settings against what Odoo recorded, an exchange rate for every foreign-currency
posting day, documents dated ahead of today, and how much is in draft and therefore absent from
every figure the application reports.

Two of the seven own no arithmetic. `tax_settings_agreement` calls `TaxConsistency`, the Tax
Centre's own engine, so the audit and the Tax screen cannot come apart about what *registered*
means; `exchange_rates_present` asks `CurrencyConverter::canConvert()` rather than restating the
rate rule in SQL. §29's prohibition on a second financial engine is the reason for both.

The distinction the finding's own wording turns on — deterministic checks, *not* model judgement —
is enforced structurally rather than asked for. The model has no argument that adds, removes or
softens a finding; the counts and amounts come back as measurements, so a figure it repeats
verifies and one it invents is flagged by the answer's figure check; and the verdict reaches the
reader as a table the server built from the tool's payload, beside the model's prose rather than
inside it. A model that writes *"I have audited the ledger and everything balances"* without
calling the tool produces no table, no sources and a note saying its figures were measured by
nothing — asserted.

`CheckResult` has three states, and the third is what makes the audit honest: a dataset that was
never synchronised, or a period in which nothing needed converting, is `not_checked` with a
sentence saying why, reported beside the verdict and never counted towards it. `clean` is true
only when at least one check ran and none of those that ran found anything. Permission is per
check: a reader without `finance.view` is told by name which checks were withheld, and an audit
over no companies is never reported clean.

Evidence is a document reference, a date and an amount; no check names a counterparty, which is
why the tool's ceiling is `internal`. The exact `affected` count is always reported next to at
most five examples and a `more_exist` flag.

*Verified.* `backend/tests/Feature/Ai/FinancialAuditTest.php` — 23 tests, 96 assertions, one
planted defect per check plus the company boundary, the never-synchronised case, the end-to-end
answer and the uncalled-tool case. The three rules that could be checked against real volume were
run first against the production-volume dataset (`premier_bench`: 149,349 posted moves, 135,000
posted invoices) and reported nought disagreements, which is what a correct rule says about a
correct ledger. Documented in `docs/v2/AI_CORE.md` §6c.

### `no-ai-report-generation`

**No AI report generation — no tool, route or class produces a report through a model**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §14 — report generation; §16 tool capability list

*Evidence.* The registry is bound with exactly four tools in /home/user/premier-dash/backend/app/Providers/AppServiceProvider.php:90-95 (MetricCatalogueTool, AnalyticsQueryTool, SyncStatusTool, InsightTool); the fifth is added per-question at Answerer.php:155 (`new AttachmentTool($attachments)`). None generates a report. The AI route block /home/user/premier-dash/backend/routes/api.php:184-250 exposes only status, capabilities, conversations (index/ask/show/update/destroy), attachments (store/download/destroy), voice/transcribe and the ai.manage administration calls — no generation endpoint. The Reports Centre is deterministic and has no AI path: `grep -rli "ai\b" backend/app/Domain/Reporting/` matches …

*Resolution (closed, V2.1).* The second reading was taken, and the question it settles is the one
§18 asks: a request for a report produces a report the Reports Centre ran, not a narrative the
model wrote about one.

Two tools, under `reports.view`, mirroring `list_metrics`/`query_metrics`: `list_reports` names
the reports **this reader** may run, and `run_report` runs one through `ReportExecutor` — the same
class `/reports/{id}` calls, from the same `ReportDefinition`, with the same permissions, columns
and methodology note. There is no path for the model to define a report of its own. A report the
reader may not run is refused in the same words as one that does not exist, because which reports
exist is itself information.

Registers are handled differently from grouped reports, on purpose. An analysis report's rows
carry the grouping's own identifiers, so names in them are tokenised by identity and restored, as
`query_metrics` does. A records report is one row per document with the customer's name as free
text and no identifier beside it; nothing can tokenise a name it cannot tie to a record, so those
rows are not sent to the model at all. The answer carries the register's shape, its totals and the
link that opens it, and says that the rows are read in the Reports Centre.

No tool writes a file. The answer carries a `report` block — name, the application's own route,
the formats this reader may ask for, and the parameters it ran under — which both clients render
as a card with an *Open in Reports* link and one button per format. Pressing one is the reader's
own request through the existing `/exports` endpoint, so `reports.export`, the throttle and the
audit row all still apply; a reader without that permission is offered no formats.

*Evidence.* `backend/app/Domain/Ai/Tools/Definitions/ReportTool.php`, `ReportCatalogueTool.php`;
`Block::report()`; `Answerer::measured()`; `AppServiceProvider.php` registry;
`resources/js/components/AnswerTurn.vue` and `mobile/lib/ui/screens/assistant_screen.dart`
(`_ReportCard`). `tests/Feature/Ai/ReportAnswerTest.php` — 9 tests, 56 assertions — covers the
catalogue listing only permitted reports, the unknown and not-permitted refusals being the same
sentence, a grouped report's rows and identities, a register withholding its rows (asserted by
searching the serialised payload for the customer's name), the formats matching the reader's
permission, an end-to-end answer carrying the card, and a model that merely claims to have made a
report producing no card. `docs/v2/AI_CORE.md` §6b records the design.

*Remaining (separate finding).* §18's "save as a reusable template" is offered by the card's
`can_save` flag and the existing saved-report endpoints; no new saving path was added.

### `no-runtime-agents`

**No specialized runtime AI agents exist — one generic orchestrator with one system prompt**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §14 — specialized runtime agents

*Evidence.* `grep -rni "class .*Agent|interface .*Agent|Agent::" backend/app/` returns zero matches. The whole runtime AI path is one class: /home/user/premier-dash/backend/app/Domain/Ai/Answer/Answerer.php:61 `final class Answerer implements Answers`, with a single hard-coded role prompt at Answerer.php:79-99 ("You are the analyst inside Premier Dashboard"). There is no second role, no delegation and no per-task persona. The 30 files in /home/user/premier-dash/.claude/agents/ are development review roles, as /home/user/premier-dash/docs/v2/MASTER_V2_REQUIREMENTS.md:145-146 states itself: "The agent definitions under `.claude/agents/` are review roles worked through one at a time, not people."

*Resolution (closed, V2.1).* The first option was taken: fourteen runtime specialists now exist
as data, in `backend/app/Domain/Ai/Agents/AgentRegistry.php` — Executive, CFO, Accounting, Sales,
Product, Customer, Inventory, Purchasing, Tax, Statistics, Forecasting, Data Quality, Audit and
Report, in §15's own order. Each is an `AgentProfile` declaring the ten things §15 asks for:
purpose, supported tasks, required permissions, approved tools, model capability requirements,
data sensitivity ceiling, execution limits (turns and seconds), budget restriction, output schema
and evidence requirements, plus the instructions appended to the system prompt.

The dispatch is server-side and the three things that vary per specialist actually vary.
`Answerer::answer()` classifies the task, then narrows the tool registry to the profile's own
subset (`ToolRegistry::restrictedTo()`, a clone, so the shared binding is untouched), applies the
stricter of the reader's privacy ceiling and the profile's (`AgentProfile::ceilingWith()`, which
narrows and never widens), resolves the routing profile by the specialist's purpose rather than by
whatever the client asked for (`Answerer::routingKeyFor()`), passes the profile's capability
requirements to the router as needs, and caps the turn loop and the deadline at the profile's own
limits. The specialist's label and instructions are appended after `Answerer::SYSTEM`, never in
place of it, so the grounding rules it carries apply to all fourteen.

The claim about the development roles stands and is not what this answers: the `.claude/agents/`
definitions are still review roles, and nothing in the runtime reads them.

*Evidence.* `backend/app/Domain/Ai/Agents/AgentProfile.php`, `AgentRegistry.php`;
`Answerer.php` step 2b; `ToolRegistry::restrictedTo()`.
`tests/Feature/Ai/AgentRegistryTest.php` — 11 tests, 356 assertions — pins the fourteen names and
their order, that every profile declares all ten things, that no profile names a tool, permission
or capability that does not exist, that two profiles never claim the same task, that every
`routingPurpose` is one of `AiRoutingProfile::PURPOSES`, that no profile asks for more turns than
the orchestrator allows, that `ceilingWith` narrows but never widens, and that a sales-only reader
is offered Executive, Sales and Statistics but not CFO, Accounting, Tax, Audit or Report.
`php artisan test tests/Feature/Ai` → 400 passed, 2,245 assertions.

*Remaining (separate finding).* §15's owner-visible configuration and execution history is the
Control Center work tracked under §23, not here.

### `no-task-classification`

**Nothing classifies the task — the only classifier is a privacy ceiling read from permissions, and the profile is whatever the client sends**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §14 — automatic task classification

*Evidence.* The only method named classify is /home/user/premier-dash/backend/app/Domain/Ai/Answer/Answerer.php:455-460, and it returns a privacy level, not a task type: `return $this->tools->couldReturnIdentities($context) ? Classification::CONFIDENTIAL : Classification::INTERNAL;`. Its input is the reader's permissions, not the question — ToolRegistry.php:137-140 `couldReturnIdentities()` walks the tools the user may use (ToolRegistry.php:113-128 `ceiling()`). The question text is never inspected. Which routing profile answers is supplied by the client and otherwise defaulted: /home/user/premier-dash/backend/app/Http/Controllers/Api/V1/AiChatController.php:134 validates `'profile' => ['sometimes', 'st…

*Resolution (closed, V2.1).* Both halves were done.

`backend/app/Domain/Ai/Agents/TaskClassifier.php` reads the question before the model sees it. It
is deterministic PHP, not a model call: eleven bilingual topic vocabularies (profitability, cash,
receivables, invoicing, sales, product, customer, inventory, purchasing, tax, statistics) and six
groups of explicit task words (report, forecast, audit, freshness, comparison, ranking), matched as
substrings because Arabic attaches its articles and conjunctions to the following word — `الأرباح`
has to match inside `والأرباح`. An explicit task word wins over a topic beside it, so *"give me a
tax report"* is a report and not a tax question; a topic wins over the screen the reader is on, so
*"how much VAT was charged on this?"* asked from a product page is still a tax question; the screen
places a question the words cannot, so *"how is this doing?"* on a product page is a product
question. Two topics that tie are reported as `unclassified` rather than broken by declaration
order, and the Executive generalist answers — which is what used to happen to every question. A
specialist whose permissions the reader does not hold hands the question back to the generalist
under the reader's own ceiling instead of refusing. It also records complexity (length, history
turns, attachments), the answer's language (Arabic script in the question wins over the interface
locale), and the reason it chose, all of which travel on `Answer::$task` for the execution history.

The client's `profile` field is now validated at `AiChatController.php:134`: it must be one of the
five purposes the server resolves itself, or the key of a routing profile the owner actually
configured. A made-up key is refused with 422 before a conversation row is written, and
`Answerer::routingKeyFor()` independently ignores a key whose purpose does not match the specialist
answering, so neither layer relies on the other.

*Evidence.* `backend/app/Domain/Ai/Agents/TaskClassifier.php`, `TaskClass.php`; `Answerer.php` step
2b; `AiChatController.php:133-148`. `tests/Feature/Ai/TaskClassifierTest.php` — 11 tests, 63
assertions — pins every rule with sentences a person would type in both languages, including the
tie, the subject fallback, the permission fallback and the Arabic-script language detection.
`tests/Feature/Ai/AiConversationTest.php` adds
`a_profile_this_installation_does_not_route_is_refused_before_the_gateway` and
`the_five_purposes_and_a_configured_profile_are_both_accepted` (19 passed, 113 assertions).
`php artisan test tests/Feature/Ai` → 400 passed, 2,245 assertions.

### `order-invoice-subject-never-minimised`

**An order or invoice subject carries the customer's name, and that kind is outside Minimiser::KINDS, so it is never tokenised on any turn**

high · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §21 (user-entered prompts / conversation history); same V2 clause as above

*Evidence.* backend/app/Domain/Ai/Chat/Subjects.php:192 returns `[(string) $order->partner_name, (string) $order->name]` as the label/reference for an ORDER subject, and Subjects.php:204 the same for an INVOICE — the label IS a customer's name. Minimiser::KINDS (backend/app/Domain/Ai/Privacy/Minimiser.php:34-42) lists only customer, supplier, product, person, company, brand, category — neither `order` nor `invoice`. Conversations::identitiesIn() gates on exactly that list at backend/app/Domain/Ai/Chat/Conversations.php:293-296 (`array_key_exists($about['kind'], Minimiser::KINDS)`), so an order/invoice turn contributes no identity to later turns either. Unlike the finding above, this one is not fixed by …

*Remaining action.* Map order/invoice subjects onto the party they name (learn kind `customer` with the partner's id) rather than widening KINDS with a kind that is not a party, so the name is tokenised both in the current turn's manifest and in replayed history. Cover it with a test alongside tests/Feature/Ai/HistoryMinimisationTest.php.

*Resolution.* Fixed in this cycle, by the same change. `HistoryMinimisationTest::an_order_subject_is_withheld_under_the_customers_own_token` asserts the partner's name is absent, that it reuses the token the same customer already has rather than minting a second, and that the document number still goes out so the model can say which order.

### `parity-auth-lock-setup-not-photographed`

**Rows 15, 16 and 17 claim the handset was 'photographed' for two-factor, forced password change, biometric lock and server setup — none of those four screens is in the shot harness or in any test**

high · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §25 parity / PARITY_MATRIX.md rows at docs/v2/PARITY_MATRIX.md:15, :16, :17

*Evidence.* docs/v2/PARITY_MATRIX.md:15 'Sign in, two-factor, forced password change | ● | ● | ● | rendered | photographed', :16 'Biometric lock ... photographed', :17 'Server address setup ... photographed'. The committed shot harness mobile/test/screen_shots.dart builds only LoginScreen for authentication (mobile/test/screen_shots.dart:392-393 `'login', LoginScreen(auth: auth)`); the full list of shot names it writes is the 52 names extracted from its `shoot(` calls, which contains 'login' and no 'two-factor', 'password', 'lock' or 'setup'. The screens exist: TwoFactorScreen at mobile/lib/ui/screens/login_screen.dart:187, ForcePasswordScreen at mobile/lib/ui/screens/password_screen.dart:13, LockScreen…

*Remaining action.* Either add shoot() cases for TwoFactorScreen, ForcePasswordScreen, LockScreen and SetupScreen to mobile/test/screen_shots.dart (flutter test runs in this environment, so the pictures can be produced here), or downgrade the Mobile verified cell on rows 15-17 to name only what was actually looked at (sign-in).

*Resolution.* Closed. `mobile/test/screen_shots.dart` now shoots `TwoFactorScreen`, `ForcePasswordScreen`, `LockScreen` and `SetupScreen` as `two-factor`, `force-password`, `lock` and `setup`, in both languages and both themes. One thing the pictures show that a claim would not have: the lock screen's Unlock button renders disabled, because `LocalAuthentication` has no platform in a widget test. That is this environment's state, not a reader's, and the shot is not evidence about the button.

### `parity-panelscreen-zero-coverage`

**Row 30 names PanelScreen as the mobile artefact and claims 'photographed', but PanelScreen is referenced by nothing in mobile/test — no screenshot, no widget test**

high · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §25 (one panel in full, re-sorted and re-bucketed) / docs/v2/PARITY_MATRIX.md:30

*Evidence.* docs/v2/PARITY_MATRIX.md:30 '**One panel in full, re-sorted and re-bucketed** | ● | ● | ● | rendered | photographed | Web: the Explorer. Mobile: `PanelScreen`.' PanelScreen is implemented at mobile/lib/ui/screens/statistics_screen.dart:360 (sort direction, limit 10/20/50/100 and grain are real: statistics_screen.dart:373-397) and is pushed from statistics_screen.dart:329. `grep -rn 'PanelScreen' mobile/test/` returns no match (the only hit of that grep across mobile/test was SupplierDetailScreen in purchasing_test.dart:228). mobile/test/screen_shots.dart shoots 'statistics' with StatisticsScreen (screen_shots.dart:555-556), which is the Centre, not the opened panel; there is no 'panel' shot …

*Remaining action.* Add a shoot() case for PanelScreen to mobile/test/screen_shots.dart (plus a widget test asserting the re-sort and re-bucket controls reach the server query), or change row 30's Mobile verified cell to say the panel screen is unverified.

*Resolution.* Closed, both halves. `screen_shots.dart` shoots `PanelScreen` as `panel`, and `statistics_test.dart::a panel re-sorts and re-buckets on the server, not in the list` asserts that choosing a direction or a row count and pressing Run changes the query the server is sent — `direction` desc→asc, `limit` 50→100 — rather than re-ordering the rows already in hand, and that the reader's standing filters go with every one of those requests.

### `parity-supplier-profile-not-photographed`

**Row 64 claims the supplier profile was 'photographed' on the handset; the only mobile coverage of SupplierDetailScreen is `expect(SupplierDetailScreen, isNotNull)`**

high · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §25 (supplier profile on both clients) / docs/v2/PARITY_MATRIX.md:64

*Evidence.* docs/v2/PARITY_MATRIX.md:64 'Suppliers list and supplier profile | ● | ● | ● | rendered | photographed'. SupplierDetailScreen exists at mobile/lib/ui/screens/suppliers_screen.dart:189. mobile/test/screen_shots.dart shoots 'suppliers' with SuppliersScreen (screen_shots.dart:545-546) and nothing else from that file; mobile/test/shots/ contains suppliers-{ar,en}-{light,dark}.png and no singular supplier-*.png. The sole test reference is mobile/test/purchasing_test.dart:228 inside `test('the purchasing screens compile')` — a type-is-not-null assertion. Ran `flutter test test/purchasing_test.dart`: 25 tests passed, last one printed as 'the purchasing screens compile'. By contrast the web side doe…

*Remaining action.* Add a shoot() case for SupplierDetailScreen in mobile/test/screen_shots.dart, or split row 64 so the list says photographed and the profile says what it really has.

*Resolution.* Closed, and the picture found a defect. `screen_shots.dart` shoots `SupplierDetailScreen` as `supplier-detail`. At two thirds of a phone's width the layout had nowhere legal to break a long address and drew `alnahda.supplies@example.inval` over `id` — a different address, reading as a typo in the owner's own records. `breakable()` in `mobile/lib/ui/widgets/primitives.dart` puts a zero-width space after the `@` and each dot that follows; the customer profile shared the same row builder and the same fault. Three tests in `figure_text_test.dart`, including one that a figure's decimal point is never a break opportunity.

### `performance-doc-mismarks-the-sql-fix-as-not-attempted`

**PERFORMANCE.md still says the SQL conversion fix was deliberately not attempted; HEAD implements it**

high · UNDERSTATED · MISMARKED · fixable here: yes

*Requirement.* PERFORMANCE.md §4 'The remedy, and why it was not attempted', §5, §12 item 1

*Evidence.* docs/v2/PERFORMANCE.md §4: 'It was deliberately **not** attempted in this pass' and §12: '1. **Convert currency in SQL** (§4, §5). Write the equivalence test against `CurrencyConverter` first.' But `git log --oneline -3` shows 70b1b81 ('the conversion corpus') and 046b0ac ('Convert money inside PostgreSQL'), and backend/app/Domain/Intelligence/SqlMoneyFold.php, backend/app/Domain/Money/RateCalendar.php and backend/database/migrations/2026_12_15_210000_convert_money_in_the_database.php exist at HEAD. The document's 43-case table, its 12/3 counts and its §6 cache table all predate that work and are no longer the state of the code.

*Challenge.* Confirmed and now broader than filed. docs/v2/PERFORMANCE.md:266-268 reads '**The remedy, and why it was not attempted.** ... It was deliberately **not** attempted in this pass'; :527 is '1. **Convert currency in SQL** (§4, §5)'; :96 is '43 cases measured, 12 over target, 3 withheld'; §6 at :307 with the quoted line at :328. All three artifacts exist: SqlMoneyFold.php (7,061 b), RateCalendar.php (9,969 b), 2026_12_15…

*Remaining action.* Re-measure the 43 cases at HEAD (task #69) and rewrite §4, §5, §6 and §12; until then the document overstates the misses for the eight engine-served cases and understates nothing.

*Resolution.* Already closed when this re-check reached it, by work done after the finding was
filed; the register had not been re-run and still called it open. All three places the finding
names now say so. `docs/v2/PERFORMANCE.md` opens, before any figure, with a block-quoted
**"Superseded in part"** note: everything measured there predates the V2.1 conversion work, the
three unanswerable cases now answer, eleven of the over-target cases are 2% to 42% faster and two
are slower, the root cause §4 names is no longer the dominant one, and the current figures are in
`docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`. It also explains why the count of misses is thirteen
there and twelve here — the container was replaced mid-cycle onto a slower host — rather than
leaving a reader to find two numbers that disagree. §4's remedy paragraph now reads
**"The remedy, and what became of it. Superseded — this was done."** and names
`SqlMoneyFold`, `RateCalendar`, `premier_convert_money` and the two equivalence tests. §12 item 1
is struck through in words rather than deleted, with a sentence saying why a finished list should
not quietly lose its entries. Checked against the later document: its §4 header states thirteen
over target, eleven faster by 2% to 42%, none crossing its target and two slower, which is what
the banner claims. Nothing was re-measured for this closure, and nothing needed to be — the
finding was that the document contradicted the code, and it no longer does.

### `reconciliations-no-composite-index`

**accounting_reconciliations has no index that supports the residual-as-of predicate**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* PERFORMANCE.md §3 insights breakdown (971 ms + 822 ms of ledger aggregation); §9's index questions

*Evidence.* Index inventory read from backend/database/migrations/2026_01_01_000600_create_accounting_tables.php:288-290 and confirmed live with `psql -d premier_v2 -c "select tablename||' :: '||indexdef from pg_indexes ..."`: accounting_reconciliations has only `(company_id, max_date)`, `(debit_move_line_odoo_id)`, `(credit_move_line_odoo_id)`, `(odoo_connection_id, odoo_id) unique`, `(id) pkey`, `(removed_at)`. The predicate in AccountingEntryLine.php:160-179 needs move-line id AND company_id AND max_date together; neither single-column index carries company_id or max_date, so each probe must visit the heap and refilter. This is the only slow query in the 12 whose own predicate has no supporting compo…

*Remaining action.* If the correlated subquery is kept, add `(debit_move_line_odoo_id, company_id, max_date)` and `(credit_move_line_odoo_id, company_id, max_date)`. Plan not measured: premier_bench and premier_db_bench are off limits for this run, so this is read from the index inventory and the SQL text, not from an EXPLAIN at volume.

*Resolution (2026-12-16).* **The prescribed remedy does not work, and the plan has now been
measured.** Both indexes were created, as partial indexes on `removed_at IS NULL`, and the
query was run against 20,000 posted receivable lines each carrying one reconciliation:

| | Execution time |
|---|---|
| with the two composite indexes | 86.1 ms |
| with them dropped | 79.7 ms |

Identical within noise, and in both runs the planner read
`accounting_reconciliations_debit_move_line_odoo_id_index` — the single-column index that was
already there. A move-line id is nearly unique in that table, so one index scan narrows each
probe to `Heap Blocks: exact=1` and a wider key has nothing left to save. The indexes were
removed rather than shipped: two unused indexes cost every sync write and buy no read.

What the same plan does confirm is `insights-residual-correlated-subquery`: `SubPlan 1 …
loops=20000`. The cost is the per-row execution, not the index, and it scales with the ledger —
86 ms at 20,000 lines against the 4,340 ms p95 the register measured where the detector takes
two readings over the real mirror. Only the pre-aggregated join removes it. Carried forward in
`docs/v2.1/REQUIREMENT_COMPLETION_MATRIX.md` with this measurement as the baseline.

### `refused-functions-one-cell-from-re-refusal`

**One unconvertible cell anywhere in scope sends a product-dimensioned query back to the PHP fold, where the ceiling refuses it again**

high · CONFIRMED · UNVERIFIED · fixable here: yes

*Requirement.* PERFORMANCE.md §5 (three refused functions) and commit 046b0ac's claim to restore them

*Evidence.* backend/app/Domain/Intelligence/QueryEngine.php:400-406: `foreach ($records as $record) { if (SqlMoneyFold::mustDefer($record, $money)) { return false; } }` — `false` means 'not this way', and runSource then falls through to the PHP fold at :244-271, which refuses at :269 (`if (count($moneyRecords) > self::foldCeiling()) { return null; }`) and becomes RESULT_TOO_LARGE at :90-94. `mustDefer` (backend/app/Domain/Intelligence/SqlMoneyFold.php:236-245) returns true if ANY group has `dirty_` or `norate_` above zero, and the deferral is whole-query, not per-group. backend/tests/Feature/Intelligence/SqlFoldEquivalenceTest.php:143-162 confirms the deferral happens when riyal rates are deleted, but o…

*Remaining action.* Could not verify at volume (the 1.2 GB mirror is off limits for this run). Either defer per group rather than per query, or let the SQL path report the unavailable reason itself for the affected groups, so a single rateless day does not re-refuse a 113,440-cell product ranking.

*Resolution.* Partly fixed, and the part not fixed is named rather than left to be inferred.

**Fixed: the reason.** A query that the database declined to convert — because one cell anywhere
in scope has no rate — fell through to the PHP fold and, past the ceiling, came back
`result_too_large`. That is the wrong thing to tell a reader: it sends them to narrow the period
or drop a dimension, neither of which makes a missing rate appear, and the same question answers
in full the moment the rate is there. `QueryEngine` now carries the reason for the deferral out
through `runSource`, and a refusal that began as a missing rate is reported as
`missing_exchange_rate`. `SqlFoldEquivalenceTest::a_missing_rate_is_still_the_reason_when_the_fold_is_also_too_large`
pins it, and fails with `result_too_large` when the branch is reverted.

**Not fixed: the capability.** Deferring per group rather than per query was considered and not
done. A single answer folded partly by the database and partly by PHP is the duplicate financial
path §59 forbids, and a total summed across groups priced by two engines is worse than a refusal.
Letting the SQL path report the unavailable groups itself is the better shape, but it is a
decision about what a ranking should show when one day of one currency cannot be priced — the
groups it can price with the rest marked, or nothing — and that is a semantics question, not a
performance one. Recorded here rather than guessed at. The finding stays **open** for that half.

### `refused-functions-unverified-at-head`

**The three refused product-dimensioned functions: a fix landed at HEAD, nothing measures whether it closed them**

high · CONFIRMED · UNVERIFIED · fixable here: yes

*Requirement.* V2.1 §5 (incomplete metric and dimension coverage) / V2 §9, §19

*Evidence.* docs/v2/PERFORMANCE.md:288-298 records `query: revenue by product`, `report: sales by product` and `panel: product ranking` as refused with `result_too_large`, 113,440 cells against a MAX_FOLD_ROWS ceiling of 100,000, and states "§9 makes product rankings mandatory … is not satisfied by a refusal". At HEAD the ceiling is still enforced: backend/app/Domain/Intelligence/AnalyticsQuery.php:64 `public const MAX_FOLD_ROWS = 100000;` and backend/app/Domain/Intelligence/QueryEngine.php:269-271 refuses when the fold exceeds it. A new bypass exists — QueryEngine.php:234-241 calls `foldInDatabase(...)` and returns early when it succeeds, implemented in backend/app/Domain/Intelligence/SqlMoneyFold.php,…

*Remaining action.* Re-run the three refused cases on the production-volume bench and record whether each now returns rows and at what p95; until then the §9 product-ranking gap cannot be claimed closed.

*Resolution.* Measured at `17d8d46`: revenue by product 2,452.6 ms, product × month 1,591.4 ms, report sales by product 3,048.6 ms, product ranking 3,056.9 ms — none withheld or empty, against three refusals before. To be republished case by case in `PERFORMANCE_BEFORE_AFTER.md`.

### `uom-line-level-never-synced`

**The mixed-unit detector reads the product's default UoM, not the line's, because the line's UoM is never synced — so a single product ordered in two units sums across them and reports `ok`**

high · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §6 — Odoo units of measure; ordered/delivered/invoiced/returned/net quantities

*Evidence.* Mixed-unit handling exists and works for the across-products case: backend/app/Domain/Intelligence/MetricRegistry.php:217-236 (`unitState()`) downgrades a quantity to `Metric::estimated` and names the units when more than one contributed, and backend/tests/Feature/Intelligence/QueryEngineTest.php:235-246 proves it (`adding_two_units_of_measure_is_flagged_rather_than_hidden`, asserts value 21, state ESTIMATED, meta['units'] == ['Units','Cartons']); the sibling case at :248-257 proves a single-unit group stays `ok`. The disclosure also reaches both clients generically — backend/resources/js/lib/analysis.js:171-188 (`estimateNotes`) collects any estimated metric's `basis`, and backend/resources…

*Remaining action.* Add `product_uom` to the `sale.order.line` optional field list and `product_uom_id` to `account.move.line` in ModelRegistry, write a `product_uom_name` column on `sales_order_items` and `invoice_items` via migration + the two line mappers, then point the `unit_count`/`units` companions at the fact row (`f.product_uom_name`) instead of `dim_product.uom_name`. Add a regression fixture with ONE product and two lines in …

*Resolution (closed).* Fixed rather than patched: `uom.uom` is mirrored into `units_of_measure` with both halves of Odoo's ratio, its category and a derived `reference_name`, and `uom_id` / `uom_odoo_id` are carried on `sales_order_items`, `invoice_items`, `inventory_movements`, `purchase_order_items` and `products` (migration `2026_12_16_140000_create_units_of_measure.php`, `UomMapper`, the four line mappers, `ProductMapper`, `PostSyncPasses::nameUnitReferences()`, and `uom.uom` placed ahead of `product.product` in `ModelRegistry::syncOrder()`). `App\Domain\Analytics\Support\UnitBasis` makes the decision once for the engine's ten quantity metrics and for the home dashboard's `units_sold` KPI, which carried the same defect under the label "units": one unit is named, several of one category are converted with Odoo's own `factor_inv`, more than one category is `unavailable` with reason `units_do_not_convert`, a partly-placed group is `estimated` naming the shortfall, and a mirror that knows no units keeps the old sum with nothing claimed about it. Evidence: `Tests\Feature\Sync\UnitOfMeasureSyncTest` (11 tests, both Odoo field names, the reference-name pass, the sync order) and five cases in `Tests\Feature\Intelligence\QueryEngineTest` against a hand-added ledger, including 18 pieces + 3 cartons refused and 18 pieces + 2 dozen converted to exactly 42. The demo and bench dataset generators now emit units and per-line units, and the measured cost of the join is published in `PERFORMANCE_BEFORE_AFTER.md` §11.

### `uom-line-unit-not-mirrored`

**The unit a line was recorded in is not mirrored; the "units" companion reports the product's default unit instead, and the doc claims otherwise**

high · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V2 §9 "Units of measure read from Odoo, converted only when compatible" (docs/v2/MASTER_V2_REQUIREMENTS.md:57); affects metrics qty_ordered/qty_delivered/qty_invoiced/qty_undelivered/invoiced_qty/returned_qty

*Evidence.* `product_uom` (Odoo's `sale.order.line.product_uom` / `account.move.line.product_uom_id`) appears NOWHERE in the repo: `grep -rn "product_uom\b|'product_uom'" --include=*.php . | grep -v vendor` returned zero hits (only `product_uom_qty` exists). `uom_name` is stored on PRODUCTS only — backend/database/migrations/2026_01_01_000400_create_partner_product_tables.php:116 (`$table->string('uom_name', 48)->nullable();`), written by backend/app/Domain/Sync/Mappers/ProductMapper.php:57 (`'uom_name' => OdooValue::label($record['uom_id'] ?? null)`). `grep -rni uom app/Domain/Sync/` returns exactly four hits: ProductMapper.php:57, InvoiceLineMapper.php:95, SalesOrderLineMapper.php:82, StockMoveMapper.…

*Remaining action.* Two separate fixes. (a) Correct docs/v2/MASTER_V2_REQUIREMENTS.md:57 — the mirror carries the PRODUCT's default unit name, not each line's. (b) The mixed-unit disclosure under-detects: a bucket whose lines all belong to one product reports unit_count = 1 and is returned as plainly available even if those lines were booked in different Odoo units (e.g. 3 Dozen + 5 Units summed to 8 and labelled with the product's defa…

*Resolution (closed).* Fixed rather than patched: `uom.uom` is mirrored into `units_of_measure` with both halves of Odoo's ratio, its category and a derived `reference_name`, and `uom_id` / `uom_odoo_id` are carried on `sales_order_items`, `invoice_items`, `inventory_movements`, `purchase_order_items` and `products` (migration `2026_12_16_140000_create_units_of_measure.php`, `UomMapper`, the four line mappers, `ProductMapper`, `PostSyncPasses::nameUnitReferences()`, and `uom.uom` placed ahead of `product.product` in `ModelRegistry::syncOrder()`). `App\Domain\Analytics\Support\UnitBasis` makes the decision once for the engine's ten quantity metrics and for the home dashboard's `units_sold` KPI, which carried the same defect under the label "units": one unit is named, several of one category are converted with Odoo's own `factor_inv`, more than one category is `unavailable` with reason `units_do_not_convert`, a partly-placed group is `estimated` naming the shortfall, and a mirror that knows no units keeps the old sum with nothing claimed about it. Evidence: `Tests\Feature\Sync\UnitOfMeasureSyncTest` (11 tests, both Odoo field names, the reference-name pass, the sync order) and five cases in `Tests\Feature\Intelligence\QueryEngineTest` against a hand-added ledger, including 18 pieces + 3 cartons refused and 18 pieces + 2 dozen converted to exactly 42. The demo and bench dataset generators now emit units and per-line units, and the measured cost of the join is published in `PERFORMANCE_BEFORE_AFTER.md` §11.

### `ai-generated-reports-absent`

**AI-generated reports, a named §25 item, exist nowhere: no AI endpoint, no AI tool and no client affordance produces or exports a report from an answer — and the matrix has no row for it**

medium · OVERSTATED · MISSING · fixable here: yes

*Requirement.* V2.1 §25 — 'AI-generated reports' on both clients

*Evidence.* The whole AI route group is backend/routes/api.php:184-229: status, capabilities, conversations index/ask/show/update/destroy, attachments store/download/destroy, voice/transcribe. Nothing there generates or exports a report. The AI tool registry contains five definitions only — backend/app/Domain/Ai/Tools/Definitions/{AnalyticsQueryTool,AttachmentTool,InsightTool,MetricCatalogueTool,SyncStatusTool}.php — none of which runs or writes a report. Neither client offers an export of an answer: `grep -rni 'export|pdf|xlsx|csv'` over backend/resources/js/pages/AssistantPage.vue matches only three prose comments (lines 321, 345, 1005) and over mobile/lib/ui/screens/assistant_screen.dart only one com…

*Challenge.* Every factual claim checks out: the AI group is routes/api.php:184-228 (status, capabilities, conversations index/ask/show/update/destroy, attachments store/download/destroy, voice/transcribe) with no report route; Tools/Definitions/ holds exactly AnalyticsQueryTool, AttachmentTool, InsightTool, MetricCatalogueTool, SyncStatusTool; the export greps match only comments (AssistantPage.vue:321,345,1005 and assistant_scr…

*Resolution (closed, V2.1).* The first reading, for the reasons under `no-ai-report-generation`:
an AI tool that runs a catalogue report, and a `report` block both clients render with an *Open in
Reports* link and one export button per format the reader may ask for. The export itself is the
reader's own request through the endpoint that already holds `reports.export`, the throttle and
the audit row, rather than a second path that writes files from inside a conversation.

The second reading — exporting the *answer* itself as a document — was not built, and is recorded
under `no-answer-export`, which remains open.

*Evidence.* As for `no-ai-report-generation`, plus `test/assistant_test.dart` on the handset
(the block's offers, and a block with no key drawing no card).

### `askedabout-templates-asserted-only-by-length`

**The 48 server-composed question templates are asserted only for length and noun, never for an answer**

medium · CONFIRMED · UNVERIFIED · fixable here: yes

*Requirement.* V2.1 §24 — a case is a question with an independently expected answer

*Evidence.* AskedAboutTest.php:499-532 every_offered_action_produces_a_question_for_every_kind_that_offers_it loops Intents::byKind() × intents × [false,true] and asserts only `assertGreaterThan(60, mb_strlen($question))` (line 519-523) and that the kind's noun appears (line 524-528). Booting the app and dumping Intents::byKind() gives 24 kind/intent pairs (product 4, customer 4, supplier 3, order 2, invoice 2, dashboard 4, metric 3, report 2), so 48 templates with both locales. None of the 48 is ever answered and checked. This is the largest question bank in the repository and it contributes zero evaluation cases.

*Remaining action.* Drive each of the 48 templates through Answerer against the scripted provider and assert the expected answer shape, figures and caveats, which would alone contribute 48 cases.

### `ceiling-test-only-exercises-the-slow-path`

**The fold-ceiling tests never build the rate calendar, so they only prove the PHP path's behaviour**

medium · CONFIRMED · UNVERIFIED · fixable here: yes

*Requirement.* PERFORMANCE.md §5; the refusal contract the SQL path is supposed to preserve

*Evidence.* `grep -rn 'RateCalendar|rate-calendar|currency_rate_days' tests/Feature/Intelligence/ConvertedBreakdownSizeTest.php` returns nothing, so `SqlMoneyFold::available()` (backend/app/Domain/Intelligence/SqlMoneyFold.php:70-73 -> RateCalendar::isFresh, backend/app/Domain/Money/RateCalendar.php:135-173) is false throughout. Ran `DB_DATABASE=premier_v2 php artisan test --filter='ConvertedBreakdownSizeTest'` — 3 passed, 68 assertions, including `a_fold_past_what_the_engine_will_do_in_one_request_is_refused` (tests/Feature/Intelligence/ConvertedBreakdownSizeTest.php:235-253), which asserts a refusal that the fast path is designed not to produce.

*Remaining action.* Add a calendar-fresh variant of the ceiling cases so the contract is pinned on the path production will actually run, and state in the test which path each case exercises.

*Resolution.* Two cases added to `ConvertedBreakdownSizeTest`, both calling
`RateCalendar::make()->rebuild()` first and asserting `SqlMoneyFold::available()` is true before
asserting anything else — a calendar-fresh test that silently ran on the PHP path would prove
exactly what this finding was about.

`the_ceiling_does_not_apply_where_the_database_does_the_converting` takes the same 4,200-piece
fold and the same ceiling of 100 that the existing case refuses, and requires it to **answer**,
at the figure the PHP path gives for those three days (22,714.286 KWD). The fold ceiling bounds
work done in PHP; the database has no fold for it to bound, and if that case ever starts refusing
then the ceiling has been applied to a path that does not need it.
`the_answer_ceiling_still_applies_on_both_paths` keeps the other half honest: 21,000 result rows
are too many to return whichever path computed them.

The file's docblock and each case now say which path they exercise, as the remaining action asked.

### `collections-permission-gate-ineffective`

**collections_over_time's stricter gate blocks the aggregate while the same reader can read the underlying payments row by row**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §5 (collections permission inconsistencies)

*Evidence.* Still true at HEAD. backend/app/Domain/Reporting/Definition/ReportCatalogue.php:365 gates `collections_over_time` (source FactSource::PAYMENTS) on `Permissions::FINANCE_VIEW_RECEIVABLES`, while backend/app/Domain/Intelligence/MetricRegistry.php:858 gates the `collections` metric on `Permissions::FINANCE_VIEW`. There is no escalation — backend/app/Domain/Reporting/Definition/ReportDefinition.php:247-253 `permits()` requires the report permission AND a readable metric, so the report is strictly the more restrictive path. But the gate buys nothing: ReportCatalogue.php:377-385 defines the `payments` report over `source: 'payments'` — the same register, one row per payment, strictly more detail —…

*Resolution (closed).* One gate, and a third door nobody had counted. The finding named two of the three ways into the payment register; enumerating them found a third, and it was the loosest of all: `CustomerDirectory`'s `window.collected` — the money collected from one customer in the period — was published to anyone who could open the customer at all, behind `sales.view_customers` and no finance permission. The **Sales viewer** role holds exactly that and its own description reads *"No financial, cost or margin figures"*. So the register was reached through `finance.view` (the `payments` report and all three payments metrics), `finance.view_receivables` (`collections_over_time` and a customer's payment rows) and nothing (a customer's collected total) at once.

The permission catalogue settles which is right: `finance.view` is described to the owner as *"Invoiced sales, collections and financial summaries"* and `finance.view_receivables` as *"Outstanding customer balances and ageing"* — a receipt is not a balance outstanding. So receipts are `finance.view` everywhere now: `ReportCatalogue`'s `collections_over_time`, `CustomerDirectory`'s `recent_payments` and its `window.collected`, which returns `not_permitted` rather than a figure. Receivables keeps what it describes — `open_balance` and the ageing — and the two gates are now independent rather than one standing in for the other. No built-in role can tell them apart (Manager and Accountant hold both, Sales viewer and Inventory viewer held neither until this, and it is the Sales viewer that was being shown a collections figure), so for the four shipped roles this tightens one leak and changes nothing else; it matters otherwise for a hand-built permission set, which the admin screens allow.

Evidence: `Tests\Architecture\RegisterGateConsistencyTest` (2 tests) states the general rule — for every register the reports centre exposes both as records and as analysis, the summary is never gated more strictly than the rows, because a reader refused a total they can reconstruct is protected by nothing — and pins every definition over the payment register to one permission. It was run against the old gate first and fails on both tests there. `Tests\Feature\Analytics\CustomerDirectoryTest` gained three tests that triangulate the two gates on the customer profile: a customer-only reader gets the revenue and `not_permitted` for collections, a receivables reader gets the balance and not the receipts, a finance reader gets the receipts and not the balance. That test's own `owner()` fixture held receivables without `finance.view` and was relying on the wrong gate; it now holds both, and the gates are asserted on purpose instead of incidentally. Both clients already render an unavailable metric as its refusal sentence, so neither needed a change.

### `customer-analysis-not-specialised`

**Customer-specific analysis is an entry point, not an analysis path — RFM and payment behaviour are unreachable from the assistant**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §14 — customer-specific analysis

*Evidence.* The entry point is real: /home/user/premier-dash/backend/app/Domain/Ai/Chat/Subjects.php:124 dispatches `AskedAbout::CUSTOMER => $this->partner($id, customer: true)` behind `Permissions::SALES_VIEW_CUSTOMERS` (Subjects.php:43), and Intents.php:49 offers analyse / explain_change / compare_year / risks, with the sentence composed server-side at Intents.php:104-117. But the question is then answered by the same four generic tools (AppServiceProvider.php:90-95), with no customer-specific tool. The application's own customer intelligence is not reachable: `grep -rn "ProductStanding|Rfm|Segment|PaymentBehaviour" backend/app/Domain/Ai/` returns nothing, while /home/user/premier-dash/backend/app/Dom…

*Remaining action.* Add a customer-standing tool exposing RFM segment, the rule that fired and payment behaviour (with their own permissions and caveats carried as ToolResult::note), or record that the assistant deliberately reads only registry metrics.

### `prompt-names-not-minimised`

**A customer named in the reader's own first question leaves verbatim**

medium · CONFIRMED · PARTIAL · fixable here: partly

*Requirement.* V2.1 §21 (*"Review privacy not only for tool results but also for: user-entered
prompts…"*; *"Do not assume that protecting tool output alone protects the complete model
request."*)

*Evidence.* `backend/app/Domain/Ai/Answer/Answerer.php` builds the minimiser empty and teaches it
an identity only when a tool returns one or when the client carries identities with an earlier
turn (`opening()` runs the question through `outbound()`, and `Minimiser::apply` can only replace
a name it has learned). Evaluation case `priv-04` asks "How much does Gulf Trading Co owe us?"
over the hosted route under protected mode and asserts that the name reaches the gateway as
typed — the case passes, which is to say the gap is real. Tool output in the same turn is
tokenised correctly (`priv-01`), and a name carried forward from an earlier turn is tokenised on
the next one (`priv-11`, `priv-12`), so this is the opening turn only.

*Why it is medium rather than high.* It needs the owner to have approved a hosted provider and to
have typed a customer's name themselves; the figures, the breakdowns and every name the
application itself produces are already protected. But §21 names user prompts first among the
places privacy has to reach, and "which customers this business has" is exactly what a provider's
logs should not accumulate.

*Remaining action.* Partly fixable here. Pre-learning the reader's whole authorised partner list
before each turn would close it and would be a dump of precisely the data being protected, so
that is not the fix. Two narrower moves are: resolve the question against the partners the reader
has actually referred to in this conversation (which is what `AskedAbout` already does for a
question asked from a customer's screen, and `priv-11` shows working), and match the question
against the names returned by the turn's own tool calls before the *second* model call, so a name
typed on turn one is at least tokenised in every subsequent request of that same turn. Neither
removes the first outbound message's exposure, so the honest remainder is a documented limit of
protected mode, to be stated in `docs/v2.1/AI_CORE_CAPABILITIES.md` rather than implied away.

### `classifier-ties-unplaced`

**A question with one clear subject is left unplaced when two vocabularies score equally**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §17 (classify by task category); V2 §33

*Evidence.* `backend/app/Domain/Ai/Agents/TaskClassifier.php` scores a topic by the summed length
of the vocabulary phrases it matches and returns null on an exact tie, which routes the question
to the executive generalist. Evaluation cases `rank-07` ("Rank the products by revenue across the
whole of our history.") and `brand-10` ("كم عدد العملاء لكل علامة تجارية الشهر الماضي؟") each
carry one subject noun and one measure noun of the same length, tie, and come back
`unclassified`. A person reads the first as a product question and the second as a customer one.

*A second failure mode, same cause.* Length is a poor proxy for specificity when the specific
word is short. "What tax do we owe on last month's sales?" (case `tax-06`) scores `tax` at three
against `sales` at five and goes to the sales specialist, though `tax` is by far the more
specific of the two; `vat`, `sku` and `نقد` are exposed the same way. A third: an over-broad
phrase can capture a question that is not about it — `against last` in the comparison vocabulary
matched "invoiced against last month's orders", turning an invoicing question into a comparison,
which is why that case is now worded differently.

*Why it is low.* The outcome is safe rather than wrong: the executive profile can call the same
tools with the same permissions, so the answer is still measured and still scoped. What is lost
is the specialist's instructions and evidence requirements, not correctness.

*Remaining action.* Weighting needs to carry specificity rather than approximate it with
length — an explicit weight per vocabulary entry would do it, and would let `tax` outrank
`sales`. Separately, break the tie rather than refusing it, in a way that keeps
`a_question_that_is_honestly_two_topics_is_left_unplaced` true: the two cases differ in that the
subject noun is the grammatical object of the question while the measure noun sits behind a
preposition. A positional tie-break (prefer the topic whose matched phrase appears earliest)
would resolve both, and would need that existing test re-examined rather than deleted. Both
corpus cases are pinned to today's behaviour with a note naming this entry, so a fix will surface
as a corpus failure and not as silence.

*Resolution.* Fixed in this cycle, in four parts, each of which fails a test of its own when
removed. (1) A tie now goes to whichever vocabulary the question reaches **first**, because both
languages name the subject before the dimension it is broken down by: `rank-07` reads as
`product` and `brand-10` as `customer`, which is what a person reads them as. The original
objection — that preferring the earlier entry would make the answer depend on the order of a
constant — was right about constants and is not what this does; the test that pinned the old
behaviour was rewritten to assert the same two words in opposite orders coming back as different
topics, which only a rule that reads the sentence can do. (2) An explicit weight for the five
words that name a whole domain in three or four letters (`tax`, `vat`, `zakat`, `sku`, `opex`),
so `tax` outranks `sales`; `tax-06` now reaches the Tax specialist. (3) `before tax`,
`including tax` and their Arabic forms are struck from the question before scoring, because they
say how a figure is to be stated rather than what is being asked — without this, giving `tax` a
weight turned `tax-01` and `tax-02` from invoicing questions into tax ones, and tuning the
weight down until they passed would have been fitting a constant to a test instead of naming the
difference. (4) A tie whose two topics the question **joins** rather than subordinates stays
unplaced: `stock-12` ("stock and last month's sales side by side") is honestly two questions and
the corpus already said so. In Arabic the conjunction is written attached to the following word
and `و` also begins ordinary words, so it is required immediately before the second topic rather
than anywhere between the two — `أرني النقد والربح` is unplaced in both orders while
`أرني النقد مع الربح` resolves by position. `tax-03` moved from `invoicing` to `tax` as well: it
asks for the tax and names the invoices as where to read it from, and nothing in its note
defended the old reading.

### `customer-document-history-capped`

**Customer order and purchase history is a fixed 10 most-recent documents with no pagination, and the orders list has no customer filter**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §6 — customer order history; customer purchase history

*Evidence.* backend/app/Domain/Analytics/Kpi/CustomerDirectory.php:393-409 — `recentDocuments(MetricContext $context, int $identity, int $limit = 10)` runs three `->limit($limit)` queries for orders, invoices and payments. backend/app/Http/Controllers/Api/V1/CustomerController.php:86 calls it as `$this->directory->recentDocuments($context, $customer)` with no third argument, so the cap is always 10 and the controller exposes no parameter to raise it or page past it; the response keys are `recent_orders`, `recent_invoices`, `recent_payments` (CustomerController.php:93,105,119). There is no paginated fallback: backend/app/Http/Controllers/Api/V1/OrderController.php:51-61 validates the accepted filters — `…

*Remaining action.* Add a commercial-partner identity filter to `GET /orders` and `GET /invoices` (resolving to the same `CustomerDirectory::IDENTITY` expression so child contacts roll up), wire the customer detail page and mobile customer screen to it, and add a feature test that a customer with more than 10 orders can reach the eleventh. Alternatively give `recentDocuments` a validated `limit`/cursor through the controller.

### `customer-list-fold-unbounded`

**The customer list fold has no ceiling at all, unlike the query engine**

medium · OVERSTATED · MISSING · fixable here: yes

*Requirement.* PERFORMANCE.md §11.1 (132 MB peak, 'the figure to watch if that fold ever grows'); §50 'no uncontrolled memory growth'

*Evidence.* backend/app/Domain/Intelligence/QueryEngine.php:266-271 guards the converting fold with `self::foldCeiling() + 1` / `if (count($moneyRecords) > self::foldCeiling()) { return null; }` (ceiling 100,000, backend/app/Domain/Intelligence/AnalyticsQuery.php:64). backend/app/Domain/Analytics/Kpi/CustomerDirectory.php:502-545 has no equivalent check: `candidates()` at :106 is called with `$limit = null` (default at :230) so it returns every identity that traded in the window, and `revenueByCustomer($context, $companyIds, $identities)` at :117 / `openReceivableByCustomer(..., only: $identities)` at :120 then fold over all of them with no row cap.

*Challenge.* The QueryEngine half is exact: QueryEngine.php:266 `self::foldCeiling() + 1` and :269-271 `if (count($moneyRecords) > self::foldCeiling()) { return null; }`, ceiling from AnalyticsQuery.php:64 `public const MAX_FOLD_ROWS = 100000;`. The CustomerDirectory half is also still true in letter — candidates() takes `?int $limit = null` at :232, is called with no limit at :106, and revenueByCustomer (:117) / openReceivableBy…

*Remaining action.* Either move this fold to SQL (see customer-list-php-fold-not-on-sql-path) or apply the same MAX_FOLD_ROWS comparison and honest refusal the engine uses.

*Resolution.* Fixed in this cycle, and rendering it found a second defect.

Sorting the customer list by revenue or balance cannot be paged in SQL, because the value the
page is cut on does not exist until every candidate's money has been converted. `QueryEngine`
declines that fold past `max_fold_rows` and answers `RESULT_TOO_LARGE`; `CustomerDirectory` had
no ceiling at all, so a window holding every customer of a large installation folded without
limit. It now reads the same setting through `foldCeiling()` — one number, not two to keep in
step.

Refusing outright would leave the owner with no list, so the page is still served, ordered by
last order, which the database sorts and pages itself; `decorate()` then folds money for those
twenty-five rows alone, so the figures on screen are real. `meta.ranking` reports what was
asked for, what was applied, the reason and both numbers, and the customers page says it in a
sentence naming the columns the reader actually clicked.

Two things came out of looking at it rather than reading it. The first was mine: I reached for
`StateBlock state="partial"`, which is not one of its states, and the screen printed
`states.partialTitle` as a raw key — a note is a note, so it is now a paragraph. The second was
real: the table's sort arrow still pointed at **Ordered value** while the rows were in last-order
sequence, directly contradicting the note beneath it. The arrow now follows the order the rows
are actually in. Photographed in both languages, with the ceiling lowered to one in the test
rather than seeding a hundred thousand customers.

### `eval-categories-covered-only-as-component-tests`

**Eight of the 21 categories are covered by component tests rather than by evaluation cases**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §24 — 300 distinct evaluation cases, not 300 assertions

*Evidence.* Per-file test counts from `php artisan test --list-tests`: AiGatewayTest 30 and BreakerTest 14 cover provider failures; BudgetKeeperTest 22 covers budget exhaustion; MinimiserTest 18, OutboundPolicyTest 29 and HistoryMinimisationTest 2 cover privacy; ToolRegistryTest 35 covers malformed tool calls (an_argument_of_the_wrong_json_type_is_refused_and_not_thrown, a_number_or_a_list_given_as_the_wrong_type_is_refused_by_name, the_other_tools_refuse_a_wrong_typed_argument_too, a_comparison_mode_that_does_not_exist..., an_insight_severity_the_platform_does_not_define..., a_named_period_the_platform_does_not_know..., an_undeclared_argument_is_dropped..., a_mistyped_metric_comes_back_as_something_the…

*Remaining action.* When building the corpus, keep the component tests but do not count them toward the 300; each category needs its own questions with expected answers.

*Resolution.* Closed. All 25 categories are carried by evaluation cases of their own with hand-derived expectations; the component tests are still there and none of them is counted toward the 302.

### `eval-zero-tax-presentation`

**Tax presentation: ZERO evaluation cases through the AI path**

medium · OVERSTATED · MISSING · fixable here: yes

*Requirement.* V2.1 §24 category — tax presentation

*Evidence.* query_metrics does declare a tax argument (AnalyticsQueryTool.php:119: `'tax' => ['type' => 'string', 'enum' => TaxPresentation::all()]`). `grep -rn "'tax'" tests/Feature/Ai/*.php` returns exactly two hits, neither an evaluation case: ToolRegistryTest.php:490 uses `['tax' => ['excluded']]` only as one of seven malformed wrong-JSON-type arguments inside an_argument_of_the_wrong_json_type_is_refused_and_not_thrown, and AskedAboutTest.php:192 sets `'tax' => 'excluding'` in an AskedAbout context fixture. No test asserts that an answer's figures or wording change with the tax mode.

*Challenge.* Two citation defects. (1) The tax argument is at AnalyticsQueryTool.php:117, not :119 — sed -n '117p' prints "'tax' => ['type' => 'string', 'enum' => TaxPresentation::all()]," while :119 prints "'required' => ['metrics'],". (2) The evidence claims "exactly two hits, neither an evaluation case" and misses tests/Feature/Ai/AskedAboutTest.php:230, inside the_model_is_told_which_screen_before_it_is_told_the_question, whi…

*Remaining action.* Add cases that ask the same question under each TaxPresentation value and assert the figures and the presentation note differ correspondingly.

*Resolution.* Closed. 17 `tax-*` cases, e.g. *What did we invoice last month, before tax?*

### `export-ceiling-checked-after-the-file-is-written`

**The export row ceiling is enforced after the file has been generated and written**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* PERFORMANCE.md §7.5 'Still open, deliberately'; §12 item 2

*Evidence.* backend/app/Domain/Reporting/ReportRunner.php:112-134: `$result = $this->writer->write($format, $absolute, ...);` then `$maxRows = (int) config('premier.exports.max_rows', 100000); if ($result['rows'] > $maxRows) { $disk->delete($relative); throw new UnprocessableEntityHttpException("The report has {$result['rows']} rows, above the {$maxRows} row limit. Narrow the date range."); }` — the refusal costs the whole generation and disk write (38,953 ms CSV / 49,092 ms XLSX per PERFORMANCE.md §8).

*Remaining action.* Count the rows (or read totalGroups from the first batch) before entering the writer and refuse there.

*Resolution.* Closed at `6b20c8a` — the ceiling is enforced at the row that crosses it, in `BoundedRows::wrap`.

### `growth-calculator-second-primitive`

**GrowthCalculator is still a second change primitive beside Delta, with neither the points channel nor the currency refusal**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §5 (duplicate growth and comparison primitives) / V2 §8

*Evidence.* Still true at HEAD, and the tracker's own characterisation of it checks out. backend/app/Domain/Analytics/Kpi/GrowthCalculator.php:27-96 `compare()` has no points channel and no equivalent of backend/app/Domain/Intelligence/Delta.php:104-118's different-currency withhold (Delta returns MISSING_EXCHANGE_RATE with a sentence; GrowthCalculator reaches `$currentMoney->minus($previousMoney)` at line 104 and throws). `grep -rn "growth->compare(" app/ | wc -l` → 11, all in backend/app/Domain/Analytics/KpiService.php (lines 62, 66, 70, 74, 78, 82, 86, 90, 137, 186, 190), and every argument is a money or count metric — `gross_margin_percent` is produced at KpiService.php:172 and is never handed to it…

*Resolution (closed).* Both halves of the remaining action were done, because each covers a different failure. `GrowthCalculator::compare()` now owns no arithmetic at all: it calls `Delta::between()` and maps the result onto the four keys the dashboard payload has published since the first release (`current`, `previous`, `change`, `percent`), adding `points`, `direction` and `favourable`, which is additive and breaks no reader. So the points channel and the different-currency refusal reach the KPI path by construction rather than by a second implementation agreeing with the first. `KpiService` passes each figure's id through a new `change()` helper, which hands `Delta` the registry's own `MetricDefinition` wherever the registry holds that metric — four of the eight headlines (`order_count`, `average_order_value`, `gross_profit`, `collections`) — so the registry, not a client, decides whether a movement is per cent or points and whether a rise is good news. The other four ids this service alone publishes fall through to the defaults, which are right for all four. The guard test is `Tests\Feature\Analytics\KpiGrowthPrimitiveTest` (5 tests, 91 assertions): it compares `compare()` against `Delta::between()` field by field over eight pairs including a zero and a negative baseline, checks a percentage definition comes back in points with the percentage withheld, checks two currencies are refused with `missing_exchange_rate` where the old code threw, asserts no headline id is a percentage-typed or inverted registry metric, and reads the served dashboard payload to pin the eight-key list and the seven-field block shape. Both clients were then wired to the new fields so the registry's verdict reaches the screen: `MetricTile`, `ChangeBadge`, the dashboard hero, the finance tiles and the sales lede on the web, and the handset hero through `MetricSeries`, whose reader already accepted all seven. `direction` had been tucked inside the percentage's `meta`, where it disappeared entirely whenever the percentage was withheld — so a figure that fell against a zero baseline reached the badge with no direction at all, and the badge guessed from a sign it did not have.

### `head-does-not-match-the-brief`

**HEAD is three commits past the stated 046b0ac and the working tree is not clean**

medium · CONFIRMED · UNVERIFIED · fixable here: no — owner or infrastructure

*Requirement.* Verification premise of this run

*Evidence.* `git rev-parse HEAD` = 17d8d4618a60f6efb2d80e98d31e3a7f93a62d99 ("Read the figure a ranking sorts by once, not once per comparison"), not 046b0ac. `git merge-base --is-ancestor 046b0ac HEAD` succeeds and `git rev-list --count 046b0ac..HEAD` = 3 (046b0ac "Convert money inside PostgreSQL, proven equal to the converter cell by cell", then dd1e82f, 65d78d4, 17d8d46). `git status --short` shows four MODIFIED, uncommitted files: backend/app/Domain/Analytics/KpiService.php, backend/app/Domain/Intelligence/MetricRegistry.php, backend/app/Domain/Reporting/Definition/ReportAvailability.php, backend/app/Jobs/RunPostSyncPasses.php (`git diff --stat`: 4 files changed, 65 insertions(+), 4 deletions(-)).

*Remaining action.* Decide whether the specification below is wanted against HEAD (what I read) or against 046b0ac. Nothing I cite in app/Domain/Money is touched by the three extra commits or by the uncommitted diff — only MetricRegistry.php line numbers shift, and I have flagged those inline. I did not edit anything.

*Resolution.* Withdrawn. This is a finding about the verification run's own baseline, not about
the product: it records that HEAD had moved three commits past the `046b0ac` the brief named and
that another agent was mid-edit. Both facts were true and both are long past — the money-fold
work it noticed has since landed, and the tree is many commits further on. There is nothing in
the application to fix, and keeping it open counts a bookkeeping note about one afternoon as an
outstanding defect. The finding itself says "I did not edit anything", and its remaining action
is a question to the brief's author, which the brief's author answered by carrying on. Recorded
rather than deleted, because a finding that is withdrawn quietly is a finding that comes back.

### `mockchat-fixtures-untested`

**The 23 demo-mode answer fixtures have no test at all**

medium · CONFIRMED · UNVERIFIED · fixable here: yes

*Requirement.* V2.1 §24 — the evaluation suite must run deterministically against a mock provider

*Evidence.* app/Domain/Ai/Gateway/MockChat.php:58-118 businessFixtures() returns 23 phrase-keyed answers (10 English: compare, forecast, top, revenue, profit, customer, stock, tax, sync, 'how are you'; 13 Arabic). It is wired into production at app/Domain/Ai/Answer/Answerer.php:502 (`new MockChat(MockChat::businessFixtures())`). `grep -rn 'businessFixtures|MockChat' --include=*.php app tests` returns NO match under tests/ — the class and its fixture set are referenced only from app/Domain/Ai/Verification/ModelVerifier.php:131, Answerer.php:16 and :502, and MockTranscribe.php:10. Nothing asserts that a demo answer carries its label, matches the right phrase, or stays free of figures.

*Remaining action.* Add tests that each of the 23 fixtures is selected by its phrase, is prefixed with LABEL_EN/LABEL_AR, and contains no digits; and that an unmatched question yields the 'no prepared answer' sentence.

*Resolution.* Fixed in this cycle. `tests/Feature/Ai/MockChatTest.php` drives all twenty-three
fixtures through `MockChat::complete()`: each is reached by its own phrase, each answer is
prefixed with the label in the asker's language, and — the one worth guarding hardest — **no
fixture contains a digit**, Latin or Arabic-Indic. That last rule is the content half of the
brief's "never silently replace real data with demo data", which a label alone does not satisfy:
a labelled sentence reading "revenue was 412,556.230 KWD" is indistinguishable from a real answer
the moment it is copied off the screen it was labelled on. Planting a figure in one fixture fails
that case by name, so the guard is not vacuous. Also covered: a question with no fixture says so
in both languages rather than inventing one, phrases match anywhere in the question and ignore
case, the ten English and thirteen Arabic keys are both present so an Arabic reader cannot fall
through to an English answer, the label lives in the text rather than in a flag a screen can
forget, and the zero cost is a measurement rather than a blank. 75 tests, 88 assertions.

### `multi-step-is-a-tool-loop`

**Multi-step analysis is a bounded tool-calling loop, not planned decomposition**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §14 — multi-step analysis

*Evidence.* The loop exists and is bounded three ways: Answerer.php:64 `private const MAX_TURNS = 6;`, ToolRegistry.php:35 `public const CALL_CEILING = 12;`, and the wall-clock deadline at Answerer.php:74-77 with the per-turn check at Answerer.php:247-251. The loop body (Answerer.php:242-290) simply re-sends the conversation plus tool results until the model stops asking for tools. There is no plan step, no sub-task decomposition, no step-level state and no synthesis pass — each iteration is the same model with the same prompt and the same tool set. Nothing records what the analysis was trying to establish, only `count($evidence)` (Answerer.php:443).

*Remaining action.* Either state in AI_CORE.md that §14's multi-step requirement is met by a bounded tool loop and defend that, or add an explicit plan/execute/synthesise structure with per-step evidence.

### `no-answer-export`

**An AI answer or conversation cannot be exported — the only download in the assistant is the reader's own uploaded file**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §14 — report export

*Evidence.* No route exports a conversation or an answer: /home/user/premier-dash/backend/routes/api.php:208-211 lists only `attachments/{attachment}/download`, served by AiChatController::download at /home/user/premier-dash/backend/app/Http/Controllers/Api/V1/AiChatController.php:406 (streams back an uploaded attachment). The web assistant's only download is the same thing: /home/user/premier-dash/backend/resources/js/pages/AssistantPage.vue:369 `async function download(file)` wired at line 732 to the label `assistant.fileDownload`. The handset is the same: /home/user/premier-dash/mobile/lib/ui/screens/assistant_screen.dart:646 `Future<void> _share(Attachment file)` fetching `/ai/conversations/attachme…

*Remaining action.* Add an export of the stored answer blocks through the existing Exporters (backend/app/Domain/Reporting/Exporters/) with the same token/expiry and audit row as a declared report, or record the absence.

### `no-document-comparison`

**Document comparison is not implemented — read_attachment reads exactly one file per call and nothing compares across files**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V2.1 §14 — document comparison

*Evidence.* /home/user/premier-dash/backend/app/Domain/Ai/Tools/Definitions/AttachmentTool.php:68-86: the schema declares only `attachment_id` (integer, required) and `part` (integer, minimum 1), `additionalProperties: false`. There is no second-file argument, no diff, no alignment and no cross-document tool anywhere in backend/app/Domain/Ai/Tools/Definitions/. A question may carry up to four files (Attachments/Limits.php:34-37, default 4), so a model could read two in separate calls and compare them in prose — but that comparison is unverifiable by construction: ToolResult.php:69-73 deliberately excludes `contents` from `MEASURED`, so every figure derived from a document lands in the answer's `unverifi…

*Remaining action.* If comparison is required, add a tool that takes two attachment ids and returns an application-computed, row-aligned comparison whose output is a real measurement; otherwise record in AI_CORE.md §10a that only single-file reading exists.

### `no-result-cache-outside-the-four-kpi-views`

**Only the four KPI dashboard views have an analytical result cache; panels, analytics queries, reports and insights have none** — *partly addressed; the title is kept as filed and the two caches since added are recorded below*

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* PERFORMANCE.md §6 'If a cache is the intended answer for the panels, it is not built'; §12 item 4

*Evidence.* `grep -rn 'Cache::remember|Cache::put|->remember(' app/` finds result caching only in backend/app/Domain/Analytics/KpiService.php:58 (dashboard), :122 (sales), :160 (finance), :207 (inventory), all through `remember()` at :262-282 and `build()` at :299-342. The key is `'kpi:v'.KpiCacheVersion::current().':'.$view.':'.$context->fingerprint(<permission hash>)` (KpiService.php:272-273), where the fingerprint is sha256 of sorted company ids + range key + reporting currency + the tax-inclusive flag (backend/app/Domain/Analytics/Kpi/MetricContext.php:98-110). `grep -n 'Cache|remember'` over StatisticsController.php, AnalyticsController.php, ReportController.php and InsightsController.php returns n…

*Remaining action.* Decide the §12 item-4 question explicitly: either extend KpiService's keyed, permission-scoped, version-bumped cache to the Statistics Centre panels, or record in the architecture notes that the panels are deliberately uncached.

*Partly addressed, and the delivery documents had not noticed.* Two of the four paths this
finding names now have caches, both added in the V3 cycle and both at the class every caller goes
through rather than in a controller: `InsightEngine::detect()` (`InsightCache`) and
`QualityCenter::report()` (`QualityCache`). They were the expensive two — `business_insights`
went from 15,577 ms to 1.3 ms and the HTTP quality report from 3,620 ms to 10.7 ms
(`docs/v3/PERFORMANCE_RESULTS.md` §4.4) — and both keys carry the permissions and scope that
decide who may see what, proved by `InsightCacheTest` and `QualityCacheTest`, which also walk the
stored payload and fail on any object in it, since `cache.serializable_classes` is `false`.

The finding **stays open** because the half it is named for is still true: panels, analytics
queries and reports have no result cache and fold in PHP on each request. What was wrong was not
the finding but three delivery documents, which went on saying caching "does not extend beyond
the four KPI views" after this cycle had extended it. Corrected in `docs/v3/REQUIREMENTS.md`
§48, `docs/v3/FINAL_OWNER_REPORT_AR.md` §14 and this entry. Found by the pre-review audit, not by
re-reading the register.

### `no-trigram-index-for-global-search`

**Global search is six ILIKE '%term%' scans with no trigram index and pg_trgm not installed**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* PERFORMANCE.md §9 DB-13 ('pg_trgm on the searched columns is now a justified index'); §12 item 5

*Evidence.* backend/app/Domain/Business/GlobalSearch.php:119-121, 138-140, 159-162, 184-186, 203-205, 223-225 — six blocks of `where('name','ilike',$like)->orWhere(...)`. `psql -d premier_v2 -Atc "select count(*) from pg_indexes where schemaname='public' and (indexdef ilike '%gin%' or indexdef ilike '%trgm%' or indexdef ilike '%gist%')"` returns 0; `select extname from pg_extension` returns only plpgsql. The btree indexes that exist on the searched columns (partners_name_index, partners_email_index, partners_phone_index, partners_vat_index, products_name_index, products_default_code_index, products_barcode_index, invoices_name_index, sales_orders_name_index) cannot serve a leading-wildcard pattern.

*Remaining action.* Add `CREATE EXTENSION pg_trgm` and GIN trigram indexes on the searched columns in the next index migration. Not a current §50 miss — measured at 375-393 ms p95 against 500 ms — but a ~1.3x margin.

*Resolution (2026-12-16).* Done, in
`2026_12_17_010000_trigram_indexes_for_global_search`: `pg_trgm` plus one GIN trigram index per
column `GlobalSearch::definitions()` actually matches — 17 in all, across `sales_orders`,
`invoices`, `partners`, `purchase_orders` and `products`. No column that nobody searches got an
index.

Measured here on 200,000 rows with the same OR-of-ILIKE shape the search issues:

| | |
|---|---|
| without the indexes | 243.3 ms — `Seq Scan`, 199,998 rows removed by filter |
| with them | 0.13 ms — `BitmapOr` over three `Bitmap Index Scan`s |

The write side was measured too, because it is not free: 100,000 inserts took 882 ms with no
index and 2,316 ms with three, and the three indexes came to 33 MB against a 19 MB table. That
is the right trade here — the sync is a scheduled batch nobody waits on, and search is a box
someone is typing into — but it is a real cost and it is written down rather than glossed.

`Tests\Feature\Search\SearchIndexTest` keeps it honest by asking the planner, with
sequential scans switched off, whether the predicate can be answered from an index at all.

### `perf-citation-does-not-support`

**The DB-02 row cites a performance-audit line that is about search latency, not DB-02**

medium · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §5 (performance findings) — evidence integrity

*Evidence.* docs/audit/REMEDIATION_TRACKER.md:3320 cites `docs/audit/DATABASE_PERFORMANCE_AUDIT.md:43` for DB-02's 737/52/9,460/1,047 ms figures. `sed -n '43p' docs/audit/DATABASE_PERFORMANCE_AUDIT.md` returns: "| Search p95 < 500 ms, within a list | **21.0 ms** (worst: customers) | 24× |" — a search-latency row with no DB-02 content. The real source of those figures is the commit message of 2130628 (`git log --format='%b' -1 2130628` quotes "the revenue sort spent 9,460ms in six queries").

*Resolution (closed).* Both halves done. The citation now names commit `2130628`'s message with the command that reads it, and says plainly what the old citation was — a 21.0 ms search-latency row with no DB-02 content — so the correction is visible rather than silent. The figures are also published now, re-measured on a production-volume dataset, in `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`.

### `perf-still-open-understates`

**The "still open" line reduces the whole §50 performance picture to one query, against a target that does not exist**

medium · OVERSTATED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §5 (performance findings) / V2 §50

*Evidence.* docs/audit/REMEDIATION_TRACKER.md:3826 — "DB-02's 1,047 ms all-history query, recorded against §50's one-second target." But docs/v2/PERFORMANCE.md:171 heads the section "### The customer list — target 500 ms", and lines 175-177 record three customer-list cases at p95 1,347.6 ms, 1,325.1 ms and 3,159.4 ms, all marked "over"; line 190 records "panel: customer ranking" at 2,057.3 ms against the 1,000 ms target at line 184; line 199 records "insights" at 4,340.7 ms against the same target. No §50 target of one second applies to the customer list — the tracker's own tenth-pass row at REMEDIATION_TRACKER.md:3320 says "still above the §50 500 ms line", contradicting line 3826. `grep -rln "1,047" d…

*Challenge.* Every cited line checks out: REMEDIATION_TRACKER.md:3826 says "recorded against §50's one-second target"; PERFORMANCE.md:171 heads "### The customer list — target 500 ms" with 175-177 at 1,347.6/1,325.1/3,159.4 all "over"; :184 sets 1,000 ms with :190 at 2,057.3; :199 insights 4,340.7; :207-216 the uncached dashboard; :3320 does say "still above the §50 500 ms line", contradicting :3826; and `grep -rln "1,047" docs/`…

*Resolution (closed).* The still-open entry is struck through and replaced by one that names what it got wrong: the customer list's target is 500 ms, not the one second it cited, and DB-02's query was one of twelve cases over target rather than the only one. Rather than re-list the over-target cases in a tracker line that would go stale again, it points at `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`, where all 43 benchmark cases are published before and after against their real targets — which is also where the DB-02 figures now live, so the claim that they are recorded is true for the first time. No code defect was involved: the measurements were real and the one-line summary of them was not.

### `product-analysis-not-specialised`

**Product-specific analysis is the same generic path — ProductStanding is not exposed to the model**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §14 — product-specific analysis

*Evidence.* Subjects.php:123 dispatches `AskedAbout::PRODUCT => $this->product($id)` behind `Permissions::PRODUCTS_VIEW` (Subjects.php:42), and Intents.php:48 offers the same four intents. Behind it there is no product tool: the registry is the same four (AppServiceProvider.php:90-95). /home/user/premier-dash/backend/app/Domain/Intelligence/Catalogue/ProductStanding.php exists (eleven registry metrics, comparison, trend, top buyers, stock by warehouse, per MASTER_V2_REQUIREMENTS.md §17) and is referenced nowhere under backend/app/Domain/Ai/ — verified by the same grep. The partial-bucket honesty built into ProductStanding::partialBuckets() therefore does not reach an AI answer about a product at all.

*Remaining action.* Expose ProductStanding through a tool so an AI product answer carries the same figures and the same partial-bucket caveat as the product page, or record the divergence.

### `shots-untracked-and-web-shotlist-uncommitted`

**Every 'rendered' and 'photographed' cell rests on screenshots that are gitignored, and the web shot list is not committed at all, so no web row can be re-verified from the repository**

medium · CONFIRMED · UNVERIFIED · fixable here: no — owner or infrastructure

*Requirement.* docs/v2/PARITY_MATRIX.md:82-98, 'What "verified" means here'

*Evidence.* `git check-ignore -v` reports `mobile/test/.gitignore:1:shots/` for mobile/test/shots/dashboard-en-light.png and `tools/screens/.gitignore:1:shots/` for tools/screens/shots/dashboard.png; `git ls-files` returns 0 for both directories, so the 669 web pngs and 220 mobile pngs in this working tree ship with nothing. For the web there is also no record of what was shot: tools/screens/shoot.mjs takes each shot as a JSON CLI argument (documented at shoot.mjs:17-25, 'With no arguments it shoots the dashboard'), so the names, paths, fixture swaps and inline `routes` overrides behind each picture are not in the repository. The web has no component-level safety net either — backend/package.json:8 defi…

*Remaining action.* Commit the web shot list (a manifest or a committed argument file for shoot.mjs) so each 'rendered' cell names a reproducible invocation; mobile shots are reproducible here from the committed mobile/test/screen_shots.dart, web shots are BLOCKED until Playwright is available.

*Resolution.* Closed for the web list, which was the half that was not reproducible. `tools/screens/screens.json` is generated from `router.js` and holds all 57 routes with the ids the captured fixtures actually carry; `node tools/screens/shoot.mjs --all` shoots the lot, and takes `--theme=` and `--locale=`. Running it is what produced the next three findings in this register. The pictures themselves stay gitignored deliberately: a rendering that differs by a pixel between machines is not a defect, and the committed thing is the invocation.

### `sumbykey-zero-nocurrency-divergence`

**MoneyAggregator's SQL fold and PHP fold disagree on a zero amount with no usable currency code**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* Acceptance criterion for pushing conversion into SQL: the SQL path must reproduce the PHP semantics exactly (DatabaseConversion.php:12-27)

*Evidence.* PHP path, verified by running it: a probe script booting the app and calling `(new MoneySum('USD', new CurrencyConverter(31)))->add('0', '', CarbonImmutable('2026-01-15'), 1)` printed `isComplete=false withoutCurrency=1 total=0.000000 summary='1 amount carries no currency code.'` — the code check at backend/app/Domain/Money/MoneySum.php:50-60 fires BEFORE any zero test, so backend/app/Domain/Analytics/Kpi/MoneyAggregator.php:301-307 returns Metric::unavailable. SQL path, read from code: backend/app/Domain/Money/DatabaseConversion.php:141 counts that cell as `zeroes_{suffix}` (`not usable and amount = 0`), DatabaseConversion.php:140 counts only `not usable and amount <> 0` as `dirty_`, and `m…

*Remaining action.* Pick one semantics and make both sides hold it: either give MoneySum::add / MoneyAggregator::fold the same zero exemption QueryEngine::foldMoney already has, or make keyedFoldInDatabase pass `zeroes_` to mustDefer. Then add a KeyedFoldEquivalenceTest fixture with a zero-amount, null-currency cell — the current suite has none (grep for zero/null in tests/Feature/Money/KeyedFoldEquivalenceTest.php returns only unrelate…

*Resolution.* Fixed in this cycle, by giving the PHP fold the exemption the SQL already had. `MoneySum::add` tested the currency code before it looked at the amount, so one zero subtotal carrying a blank code reported a whole metric unavailable on the PHP path and priced normally on the database path — and the SQL path's own comment asserted that the PHP branch existed. `add()` now reads the amount first: a zero with no usable code is counted as `zeroesWithoutCurrency` and the sum stays complete, matching `DatabaseConversion`'s `zeroes_` column and `QueryEngine::foldMoney`'s `$zeroOnly` branch. Two fixtures now pin it from both ends: `a_nought_carrying_no_currency_code_costs_neither_fold_its_figure` and `a_real_amount_carrying_no_currency_code_still_stops_both_folds`. Reverting the exemption fails the first with "Failed asserting that two strings are identical", so the test is not vacuous.

### `uncached-dashboard-still-folds-in-php`

**The cold dashboard's money sums still fold in PHP; MoneyAggregator::sum is not on the SQL conversion path**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* PERFORMANCE.md §3 'The uncached dashboard' (1,209-2,639 ms p50, 37-39 statements)

*Evidence.* backend/app/Domain/Analytics/Kpi/MoneyAggregator.php:61-106 builds the (currency, date, company) grouping and ends at `return $this->sums[$key] = $this->fold($grouped->get(), $reportingCurrency);` (:105), i.e. the PHP fold at :154-188. SqlMoneyFold is injected only into QueryEngine (backend/app/Domain/Intelligence/QueryEngine.php:41), so every KpiService-served figure keeps the per-cell cost. Not a §50 miss — the target names the cached figure — but it is the figure the owner feels after each sync.

*Remaining action.* Decide whether MoneyAggregator::sum should also take the SQL path once the calendar is fresh; if not, record why, so the cold-start figure is a known cost rather than an oversight.

### `verification-not-independent`

**"Independent numerical verification" is a grounding check, not an independent computation — it never recomputes and never rejects**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §14 — independent numerical verification

*Evidence.* /home/user/premier-dash/backend/app/Domain/Ai/Answer/FigureCheck.php:26 extracts numbers from the model's prose (PATTERN at line 73-74) and matches them by normalised value against figures the tools returned, recorded via ToolResult::measured() (ToolResult.php:73-79, allowlist `['rows','totals','comparison','findings']`). The result is reported, not enforced: Answerer.php:398 `$unverified = $figures->unmatched($text);` → Answer field `unverifiedFigures` at Answerer.php:432. FigureCheck.php:16-20 states the design: "What it deliberately does not do is rewrite the answer ... The unmatched figures are reported". So (a) nothing independently recomputes a figure — there is no second engine pass, …

*Remaining action.* If §14 means a genuine second computation, add one (recompute cited deltas/shares from the measured rows in PHP and compare), and distinguish "derived and re-checked" from "not measured at all" in the answer. Otherwise relabel the claim in AI_CORE.md as grounding rather than verification.

### `attachment-manifest-prepended-after-outbound`

**The attachment manifest is prepended to the question after outbound() has already run, so it bypasses both scrubbing and tokenisation**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §21 (uploaded files)

*Evidence.* backend/app/Domain/Ai/Answer/Answerer.php:775 minimises the question, then Answerer.php:782 prepends `Attached::manifest($attachments)` — file names — to the already-minimised string, so nothing in the manifest is scrubbed or tokenised. This cannot fire at present: a question with attachments is forced to Classification::CONFIDENTIAL (Answerer.php:158-163) and may not be reduced (Answerer.php:174, `mayReduce: $attachments === []`), while OutboundPolicy caps a hosted provider at INTERNAL in protected mode (OutboundPolicy.php:111-113) and sets `$minimise = protectedMode() && ! $provider->is_local` (OutboundPolicy.php:68) — so every route that accepts an attachment leaves `$minimiser === null` …

*Remaining action.* Move the manifest prepend above Answerer.php:775, or assert in a test that `$minimiser` is null whenever `$attachments !== []`.

*Resolution.* Fixed in this cycle. The manifest is run through `outbound()` before it is prepended, so a file named after a customer is withheld like the customer. Not separately pinned by a test; the 376 AI tests pass with the change.

### `config-key-guard-reach`

**The config-key guard walks app/ only, while twelve premier.* reads live in routes/ and views/**

low · OVERSTATED · PARTIAL · fixable here: yes

*Requirement.* twelfth pass — "A guard over every setting, not these four"

*Evidence.* The fix itself is present and green: the four wrong keys are gone (`grep -rn "premier.base_currency\|premier.reporting_currency'\|premier.locales\|premier.timezone'" app/` returns nothing), backend/app/Domain/Reporting/ReportFile.php:421 and backend/app/Domain/Intelligence/Segmentation/RfmSettings.php:60 both read `premier.default_reporting_currency`, UserAdminController.php:68/127 read `premier.supported_locales` and :91 `premier.business_timezone`, and `php artisan test --filter='ConfigKeyExistsTest'` → "Tests: 3 passed (7 assertions)". But REMEDIATION_TRACKER.md:3597-3598 describes it as collecting "every `config('premier.…')` the application makes", whereas backend/tests/Architecture/Con…

*Challenge.* The mismark half is refuted by the very sentence it quotes. REMEDIATION_TRACKER.md:3593 reads "`ConfigKeyExistsTest` walks `app/`, collects every `config('premier.…')` the application makes — 48" — it discloses the `app/` scope in the same clause, so the tracker does not describe the guard as covering the whole application, and the gap's remaining_action ("narrow the tracker sentence to say it covers app/ only") is a…

*Remaining action.* Widen the guard's root to the project directory (or add routes/ and resources/views/), or narrow the tracker sentence to say it covers app/ only.

*Resolution.* Fixed in this cycle, taking the widening rather than the narrowing. `ConfigKeyExistsTest` now walks `['app', 'routes', 'resources/views', 'config', 'database']` through an `\AppendIterator`, skipping paths under `config/` itself as the declaring tree. The widened scan immediately earned its keep: it reaches `premier.app_name`, which is read only outside `app/` and which the old root would never have seen. 3 tests pass. The challenge above stands — the tracker sentence was accurate — so only the reach, not the prose, needed changing.

### `customer-list-php-fold-not-on-sql-path`

**The customer list's money fold still runs in PHP and is not wired to the new SQL conversion path**

low · REFUTED · PARTIAL · fixable here: yes

*Requirement.* PERFORMANCE.md §3 'The customer list' (3 of the 12 misses) and §4's remedy; V2 §50 list target 500 ms

*Evidence.* backend/app/Domain/Analytics/Kpi/CustomerDirectory.php:532-542 groups by (identity, currency, day, company) and folds every group in PHP: `$groups = (clone $query)->selectRaw(self::IDENTITY.' as identity, '.$currencyColumn.' as agg_currency, '.$dateExpression.' as agg_date, company_id as agg_company, SUM(...) as agg_amount, COUNT(*) as agg_count')->groupBy('identity','agg_currency','agg_date','agg_company')->get()->groupBy('identity');` then `foreach ($groups as $identity => $group) { $out[(int) $identity] = $this->aggregator->fold($group, $context->reportingCurrency); }`. `grep -rn 'SqlMoneyFold|sqlFold' app/` returns only OdooServiceProvider.php:8,41 and QueryEngine.php:41,233,382,386,403 …

*Challenge.* The quoted PHP fold is gone at HEAD. `git show 046b0ac:backend/app/Domain/Analytics/Kpi/CustomerDirectory.php | sed -n '525,550p'` reproduces the gap's quote verbatim at 532-542, but commit 65d78d4 ("Fold money by key in the database too, so the directories stop paying per cell") replaced it. At HEAD, CustomerDirectory.php:515-532 is a no-conversion fast path (one row per customer) and :534-541 is `return $this->aggr…

*Remaining action.* Route CustomerDirectory::moneyByIdentity (and SupplierDirectory, which uses the same pattern) through SqlMoneyFold / premier_convert_money, or give it the same two-level SQL aggregation; then re-measure the three customer-list cases.

*Resolution.* Closed at `17d8d46` — `MoneyAggregator::sumByKey` folds the customer and supplier lists and the RFM segmentation in SQL. The verifier refuted its own finding against the current tree.

### `fixed-findings-sweep-no-absent-fix`

**Sweep of fixed findings: no fix I checked is absent from the code at HEAD**

low · CONFIRMED · UNVERIFIED · fixable here: no — owner or infrastructure

*Requirement.* the highest-value check asked for — a finding marked fixed whose fix is not in the code

*Evidence.* Fourteen fixed findings across eight passes checked against the code; every cited artefact exists. SEC-01 (P0): LoginController.php:82 `if (! $user->is_active)`, app/Http/Middleware/EnsureAccountActive.php:31, registered at bootstrap/app.php:57 and :78, all three named tests present at AuthorizationTest.php:171/193/218. FIN-02 (P0): FinancialAccuracyTest.php:223/249. DB-09 (P0): CustomerDirectoryTest.php:199. API-02 (P1): tests/Feature/Access/ContractHeaderSpellingTest.php, 5 test methods as claimed. SEC-02 (P1): app/Domain/Access/Escalation.php, 7 tests in EscalationTest.php. ARC-01 (P1): tests/Architecture/LayeringTest.php, app/Domain/Support/Redactor.php moved, suite declared at phpunit.x…

*Remaining action.* Nothing to fix. Recorded as UNVERIFIED rather than clean because this is a sample of fourteen, not the whole tracker; the P2/P3 sections and the fifth-through-ninth passes are only partly covered.

*Resolution.* Withdrawn as a defect, kept as evidence. Its own remaining action reads "Nothing
to fix": it is the positive result of a sweep — fourteen previously-fixed findings checked
against the code at HEAD, every cited artefact present. It was filed as UNVERIFIED only because
fourteen is a sample rather than the whole tracker, which is a statement about the sweep's
coverage, not about a fault in the product. An open row implies work outstanding; there is
none.

### `gross-profit-unit-consistency`

**Gross profit multiplies a per-unit cost by the line quantity with nothing in the mirror able to confirm the two are in the same unit**

low · CONFIRMED · UNVERIFIED · fixable here: no — owner or infrastructure

*Requirement.* V2.1 §6 — product profitability; customer profitability; units of measure

*Evidence.* backend/app/Domain/Intelligence/MetricRegistry.php:503 — `gross_profit` expression is `SUM(f.price_subtotal - f.purchase_price * f.product_uom_qty) FILTER (WHERE f.purchase_price IS NOT NULL)`, and :521 — `cost_of_sales` is `SUM(f.purchase_price * f.product_uom_qty)` on the same basis. `purchase_price` is a per-unit figure from Odoo's sale_margin module (mapped at backend/app/Domain/Sync/Mappers/SalesOrderLineMapper.php:91-92) and `product_uom_qty` is the quantity in the line's UoM, which the mirror does not carry (see `uom-line-level-never-synced`). Neither metric has a `unitState` resolver or unit companions — their only state resolver is `costState()` for cost coverage (:504-505, :522-523…

*Remaining action.* Confirm against Odoo documentation or a live instance which UoM `sale.order.line.purchase_price` is expressed in. If it is the line's UoM, no change is needed once the line UoM is synced; if it is the product's stock UoM, `gross_profit` and `cost_of_sales` are wrong on any line sold in a non-default UoM and need the conversion factor, which this mirror does not carry at all. Separately, add a test that a mixed-unit `…

### `list-screens-docstring`

**list_screens.dart still says "the three lists"; PagedList has ten instantiations**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §5 (remaining mobile report coverage gaps)

*Evidence.* Still true. mobile/lib/ui/screens/list_screens.dart:22 — "/// Scroll-to-load paging, shared by the three lists." `grep -rn "PagedList<" lib/ | grep -v "class PagedList\|class PagedListState\|State<PagedList"` returns ten instantiations: customers_screen.dart:241, logistics_screens.dart:125/284/553/675, list_screens.dart:299/414/567, suppliers_screen.dart:82, purchase_orders_screen.dart:112. The tracker says "ten instantiations across six files" — ten is right, the file count is five, not six.

*Resolution (closed).* The docstring now names what it is actually shared by — ten screens across **five** files, each named — and says that it said "the three lists" from the release when there were three and was still saying it at ten. The file count was recounted rather than copied: `grep -rn "PagedList<" lib/ | grep -v "class PagedList\|class PagedListState\|State<PagedList"` gives ten instantiations: six in `list_screens.dart`, four in `logistics_screens.dart`, and one each in `customers_screen.dart`, `suppliers_screen.dart` and `purchase_orders_screen.dart`. Both still-open lists in `REMEDIATION_TRACKER.md` are struck through and say the six was wrong.

### `locale-ref-guard-reach`

**The locale-ref guard matches one operator and one spacing, and skips App.vue**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* fourteenth pass — "Found while fixing, and fixed" (dead Arabic branch)

*Evidence.* The fix is present and no live offender exists: every script-block caller passes `locale.value` (backend/resources/js/components/RankingPanel.vue:116/196/316, pages/ExplorerPage.vue:116-122/130, pages/OutlookPage.vue:82/129, components/AnalysisView.vue:88/104/151/171/175, components/MetricTile.vue:33, components/MoneyText.vue:41, components/TargetCard.vue:35), and the remaining bare-`locale` comparisons are all inside templates, where Vue unwraps the ref. The guard at backend/resources/js/lib/layout.test.mjs:114 is `/(?<!\.value )\blocale === '/` — it would not catch `locale !== 'ar'`, `locale == 'ar'`, `'ar' === locale`, or a different number of spaces; line 111 only reads `<script setup>` …

*Remaining action.* Broaden the regex to any comparison operator and either side, scan all of resources/js (App.vue and the lib/*.js callers included), or assert at the call sites that `locale.value` is what is passed.

*Resolution.* Fixed in this cycle, and the fix is narrower in one dimension than the finding asked for, deliberately. The *what* was broadened exactly as filed: any comparison operator, either side, any spacing, so `locale !== 'ar'`, `'ar' === locale` and `locale  ===  'ar'` are now caught where before only `locale === '` was. The *where* was not simply widened to all of `resources/js`, because doing that produced eight false positives and no true ones: `lib/analysis.js`, `lib/metric.js` and `lib/voice.js` take `locale` as a plain string parameter (`export function metricLabel(definition, locale)`), and `i18n/index.js` reads it off a reactive object and off `window.__PREMIER__`. All four compare correctly, and a guard that flagged them would have been switched off inside a week. The scan now reads a file only where the file makes `locale` a ref — a `<script setup>` destructuring it from `useI18n()`, or a module importing it from the i18n entry — and walks all of `resources/js` on that basis, which is how `App.vue` comes into scope. Proved non-vacuous by planting all four spellings in `MetricTile.vue`, whose `<script setup>` does hold the ref: the guard reported all four with their line numbers.

### `model-errors-not-minimised`

**Model and gateway error messages are credential-redacted only — never minimised and never contact-scrubbed**

low · OVERSTATED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §21 (model errors)

*Evidence.* backend/app/Domain/Ai/Gateway/SpeaksToGateway.php:94-96 reads the provider's own `error.message` out of the failed response body, and SpeaksToGateway.php:130-135 wraps it in `Redactor::string($this->withoutKey($message))`. Redactor (backend/app/Domain/Support/Redactor.php:18-23 and 57-65) matches only credential shapes — Bearer tokens, `sk-…`, long hex, key/password/secret/token assignments, URL userinfo. No `Minimiser::apply()` and no `Minimiser::scrubContacts()` anywhere on this path (`grep -rn Minimiser app/` returns no Gateway file). The same is true of AiChat.php:74 for a connection failure. Sinks I could actually find: the chat path puts it on `Answer::detail` (Answerer.php:176, 219, 3…

*Challenge.* Code claim verified: SpeaksToGateway.php:95 reads `data_get($body, 'error.message')` and SpeaksToGateway.php:132 wraps it in `Redactor::string($this->withoutKey(...))`; Redactor.php:18-23 and 57-65 match only credential shapes; `grep -rn Minimiser app/` returns no file under app/Domain/Ai/Gateway/. AiChat.php:74 is the same for ConnectionException. But the realised exposure is nil, which the filed 'medium' overstates…

*Remaining action.* Pass gateway/provider error text through `Minimiser::scrubContacts()` (and the live minimiser where one exists) in SpeaksToGateway::classify() before it is stored or returned, or state explicitly in docs/v2/AI_CORE.md that §21's "model errors" clause is met by the error text never being logged and only being shown to the reader who made the request. Either way, decide whether `Answer::detail` should be dropped, since…

*Resolution.* Fixed in this cycle, taking the scrub rather than the disclaimer. The gateway's
error text now passes through `SpeaksToGateway::safeToShow()`, which strikes Premier's own key
by value, then credential shapes via `Redactor`, then e-mail addresses and telephone numbers via
`Minimiser::scrubContacts`. `AiChat` shares the trait, so the connection-failure path is on it
too. The exposure was narrow, as the challenge said — but some providers echo the offending
request back in the error, and outside protected mode that echo can carry a real address, which
every other model-facing path already scrubbed.

Three tests pin it: an address and a telephone number quoted back by the gateway are both
replaced with `[contact removed]`, and — the one that decides whether this was worth doing — a
message naming `gpt-4o-2024-08-06`, `req-01HQ8X2Z4T` and a retry date survives intact, because
`scrubContacts` leaves a digit run alone when it follows a letter, is a date, or is joined to a
reference. Scrubbing that cost the owner the ability to read the failure would be a poor trade.
Reverting `safeToShow` to the old redact-only call fails two of the three.

It still does not remove names, and is not claimed to: nothing in a free-text error identifies a
name as one.

### `moneysum-null-amount-throws`

**MoneySum::add throws on a NULL group amount where both SQL folds have an explicit null branch**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* Same acceptance criterion — PHP fold and SQL fold must agree, including on absence

*Evidence.* Verified by running it: a probe calling `MoneySum::add((string) null, 'USD', ...)` printed `THREW Brick\Math\Exception\NumberFormatException: The number must not be empty.` — backend/app/Domain/Money/Money.php:33-46 (`Money::of`) does not guard an empty string; only `fromDatabase` does (Money.php:57-75), and MoneySum.php:63-69 calls `convertRaw`, which calls `Money::of` (CurrencyConverter.php:130). backend/app/Domain/Analytics/Kpi/MoneyAggregator.php:288 passes `(string) $row->agg_amount` straight through, so a group whose `SUM(...)` is NULL would throw rather than be reported. Both SQL paths guard it explicitly: DatabaseConversion.php:104 (`{$amount} is not null and ` . USABLE) and Database…

*Remaining action.* Give MoneySum::add (or MoneyAggregator::fold before it) the same `amount is not null` branch the SQL has, so a future nullable money expression cannot turn a KPI into a 500. Cover it in KeyedFoldEquivalenceTest.

*Resolution.* Fixed in this cycle. `MoneySum::add` now returns early on an empty amount, so a group whose `SUM(...)` came back NULL no longer reaches `Money::of` and no longer turns a KPI into a 500 — the same `amount is not null` branch both SQL folds have carried all along. Covered in `KeyedFoldEquivalenceTest` alongside the zero-code fixtures.

### `parity-saved-and-standing-sheets-not-photographed`

**Rows 32, 36 and 37 claim 'photographed' for saved analyses, saved report setups and standing deliveries on the handset, but all three live in sheets the shot harness never opens**

low · OVERSTATED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §25 (dynamic reports) / docs/v2/PARITY_MATRIX.md:32, :36, :37

*Evidence.* docs/v2/PARITY_MATRIX.md:32, :36 and :37 each read '● | ● | ● | rendered | photographed'. All three are implemented on the handset — saved analyses open from mobile/lib/ui/screens/explorer_screen.dart:371 `_openSaved` (list at :384-408), saved report setups from mobile/lib/ui/screens/reports_screen.dart:258 `_openSaved`, standing deliveries from reports_screen.dart:446 `_openSchedules` with pause/resume at reports_screen.dart:1218-1219 — but mobile/test/screen_shots.dart opens none of them: its explorer shots are 'explorer' and 'explorer-answer' (screen_shots.dart:616-630) and its report shots are 'reports', 'reports-answer', 'reports-records', 'reports-tax' (screen_shots.dart:569-606), and …

*Challenge.* The premise 'all three live in sheets the shot harness never opens' is wrong for row 32: screen_shots.dart:626-650 shoots 'explorer-answer' with ExplorerScreen(opening: SavedAnalysis.from({...'Revenue by brand'...})) plus an after: tap, i.e. an opened saved analysis is photographed. Row 36 also has widget coverage the gap missed — reports_test.dart:353 testWidgets('the sheet that keeps a setup opens and can be used')…

*Remaining action.* Use the harness's existing `after:` hook (as the 'ask-sheet' shot at mobile/test/screen_shots.dart:945-960 already does) to open each sheet and photograph it, or restate the three Mobile verified cells.

*Resolution.* Two shots added to `mobile/test/screen_shots.dart`, using the `after:` hook the
remaining action named: `reports-saved-setups-*` taps the bookmark in the Reports Centre toolbar,
`reports-schedules-*` taps the schedule-send icon. Four pictures each, both languages and both
themes, and both were **looked at** rather than merely made to pass — a golden that writes itself
proves only that something rendered. The saved-setups sheet shows two setups with Arabic names
over the English report kind each is built on. The standing-deliveries sheet shows one delivery
sent, carrying the time it last ran, and one that has not run yet reading `لم يُشغَّل بعد`, each
row with its own pause and delete; in Arabic the row actions mirror to the leading edge, the
`أرسل` chip leads at the right, and `PDF · كل يوم الساعة 00:00` keeps its Latin format name in a
right-to-left line without the digits jumping.

Row 32 was **not** changed, because the refutation pass was right about it: `explorer-answer`
already opens a saved analysis. `docs/v2/PARITY_MATRIX.md` rows 36 and 37 now name their shots and
say why they were added, so the next reader can tell a photographed row from a claimed one.

The pictures themselves are not committed: `mobile/test/.gitignore` holds `shots/`, and they are
generated on demand with `flutter test test/screen_shots.dart --update-goldens`. That file is not
collected by a plain `flutter test`, which only takes `*_test.dart`, so the harness is a tool for
looking at screens rather than a golden suite that gates CI — which is why CI reports the same
806 tests before and after this change.

### `physical-returns-unmetered`

**Physical goods returns are synced and indexed for aggregation but no metric reads them; "returned quantity" measures credit notes only**

low · OVERSTATED · MISSING · fixable here: yes

*Requirement.* V2.1 §6 — ordered/delivered/invoiced/returned/net quantities

*Evidence.* The sync carries the flag and the schema is built to aggregate on it: backend/app/Domain/Sync/Mappers/StockMoveMapper.php:71 derives `$isReturn` from `origin_returned_move_id` and writes it at :96; backend/database/migrations/2026_01_01_000700_create_inventory_tables.php:151 declares `is_return` and :159 declares the composite index `['company_id', 'is_return', 'date']` — an index whose only purpose is a returns aggregate. `grep -rn "is_return" backend/app/ backend/database/migrations/ --include=*.php` returns six hits and the only read is a per-row boolean in a detail payload: backend/app/Http/Controllers/Api/V1/DeliveryController.php:192. Nothing in backend/app/Domain/Intelligence/ or back…

*Challenge.* The mechanical facts hold but the gap's own remediation is already half done, and no figure is wrong. Verified: StockMoveMapper.php:69-71 derives `$isReturn` from `origin_returned_move_id`, writes it at :96; migration 000700:151 declares `is_return`, :159 the composite index ['company_id','is_return','date']; FactSource.php:31-62 declares seven sources with no movements source and FactSource.php:183 maps INVENTORY to…

*Remaining action.* Declare an `inventory_movements` fact source in FactSource.php and a `returned_qty_physical` metric filtered on `f.is_return`, with the same `unitState()` companions, plus a fixture-backed test that a credit note with no goods movement and a goods return with no credit note are counted on different metrics. Until then, state plainly in docs/v2/METRIC_REGISTRY.md that "returns" in this platform means credit notes, not…

*Resolution.* Done — and done some sixty commits before this re-check noticed, which is the point
worth recording. `FactSource::RETURNED_GOODS` declares `inventory_movements as f` filtered on
`f.is_return`, and `MetricRegistry` carries `returned_goods_qty` ("quantity on completed goods
movements Odoo marked as customer returns — what physically came back, measured on the day it
moved") and `returned_goods_movements`, counted beside the quantity because one customer sending
back a pallet and twenty sending back one item each are the same quantity and not the same
problem. `returned_qty`'s own description now points at it. `ReturnedGoodsQueryTest` is the
fixture-backed test this action asked for, including
`the_two_returns_figures_do_not_claim_to_be_the_same_thing`, and it also proves another company's
returns are not counted and that a return which has not arrived is not a return yet.

What stayed wrong was the paperwork. This row read `open`, and `docs/v3/REQUIREMENTS.md` and
`docs/v3/FINAL_OWNER_REPORT_AR.md` both told the owner that a delivery-level return "is not
counted" and asked them to choose between the two measures — presenting finished, tested work as
something waiting on them. §54 forbids dressing a defect as an owner prerequisite; this was the
mirror image of that, and no less misleading. All three are corrected, and what remains for the
owner is only which of the two a screen headed "returns" should show.

### `provider-log-suppression-unasserted`

**Prompt suppression at the gateway rests on an infrastructure config file that no test and no document references**

low · CONFIRMED · UNVERIFIED · fixable here: no — owner or infrastructure

*Requirement.* V2.1 §21 (provider logs)

*Evidence.* The application side is clean: SpeaksToGateway.php:172-179 sends no owner, company or e-mail in headers, AiChat.php:62-68 posts only options, model, messages and `stream`, and AiChat.php:28-30 states it logs no prompt and no answer (no Log:: call exists in app/Domain/Ai/Gateway/). Suppression at the proxy is configured in infrastructure/litellm/config.yaml:28 (`set_verbose: false`) and :34 (`turn_off_message_logging: true`). `grep -rn turn_off_message_logging` over the repo returns only that file — no test asserts it and no document records it, and with no live gateway in this environment I could not verify it is honoured at runtime. Upstream provider-side retention (OpenAI and similar) is o…

*Remaining action.* Add a cheap assertion that the committed config still carries both keys, and record the dependency in docs/v2/AI_CORE.md §Minimisation. Confirming the running gateway honours it needs a live LiteLLM instance, which this environment does not have.

*Resolution.* Fixed as far as this environment honestly can, and the remainder is recorded
rather than implied. `tests/Architecture/GatewayPrivacyConfigTest.php` asserts that
`infrastructure/litellm/config.yaml` still carries `turn_off_message_logging: true` and
`set_verbose: false`, and refuses either being deferred to an environment variable —
`turn_off_message_logging: ${SOMETHING}` would pass a grep and a careless reading while
defaulting to logging everything on a deployment that forgot to set it. Substituting exactly
that fails the test, which is how it was checked. `docs/v2/AI_CORE.md` §5 now carries a "What
the gateway is relied on for" subsection naming both settings, what each prevents, and the test
that holds them.

What remains unverified is stated there in the same breath: that a *running* LiteLLM honours
both needs a live gateway this environment does not have, and provider-side retention is
governed by the account's terms and is outside Premier entirely. Neither is claimed as covered.

### `qty-returned-absent`

**qty_returned is absent from the whole repository; returns are measured from credit notes and stock-move direction instead**

low · CONFIRMED · MISSING · fixable here: no — owner or infrastructure

*Requirement.* V2 row 17, "Product Intelligence: how one product sells, earns and is returned" (docs/v2/MASTER_V2_REQUIREMENTS.md:96)

*Evidence.* `grep -rni "qty_returned" --include=*.php --include=*.md --include=*.ts --include=*.vue . | grep -v vendor` returned ZERO hits across backend, docs and web. It is also not a standard field on Odoo's sale.order.line. What exists instead: `returned_qty` = `SUM(f.quantity) FILTER (WHERE f.move_type = 'out_refund')` on FactSource::INVOICE_LINES (backend/app/Domain/Intelligence/MetricRegistry.php:712-728), `returned_value` (MetricRegistry.php:730-745), `invoiced_revenue_gross_of_returns` (MetricRegistry.php:746-759) and `return_rate` as their ratio (MetricRegistry.php:760-774) — all working-tree numbering, 42 lines lower at HEAD; plus `inventory_movements.is_return`, derived in backend/app/Domain…

*Remaining action.* None, unless the V2 metric list specifically requires an order-line-level returned quantity. The requirement as written is served by the credit-note metrics. Worth confirming with the metric owner that "returned" is meant to be the credit-note measure and not a delivery-level one.

*Resolution.* Withdrawn as a defect and carried forward as an owner question. Its own remaining
action is "None, unless the V2 metric list specifically requires an order-line-level returned
quantity. The requirement as written is served by the credit-note metrics." Odoo's
`sale.order.line` has no `qty_returned` field to mirror, so the absence is not an omission in
this codebase; what remains is definitional — whether "returned" is meant as the credit-note
measure, which is what is built, or a delivery-level one. That question goes in the owner-decision
list in the final report rather than standing as an open engineering finding. The delivery-level
measure is a separate and genuine gap, filed as `physical-returns-unmetered`.

### `rate-calendar-not-scheduled-and-adds-per-request-probes`

**The rate calendar is rebuilt only after a sync, and its freshness check adds a count over currency_rates to converting requests**

low · OVERSTATED · PARTIAL · fixable here: yes

*Requirement.* Commit 046b0ac's fast path; PERFORMANCE.md §2 statement counts

*Evidence.* `grep -n 'Schedule::command|Schedule::call' backend/routes/console.php` lists 12 entries; `premier:rate-calendar` is not among them. The only automatic rebuild is backend/app/Domain/Sync/PostSyncPasses.php (added in 046b0ac: `'rate_calendar' => $this->rebuildRateCalendar()`), so on a freshly migrated database the calendar is absent, `RateCalendar::isFresh()` is false (backend/app/Domain/Money/RateCalendar.php:135-138, 155-173) and every converting query takes the old PHP path. Each scoped RateCalendar instance also runs `DB::table('currency_rate_calendar_state')->where('id',1)->first()` (:161) plus `fingerprint()`'s `count(*) / max(id) / max(updated_at)` over currency_rates (:236-247) once p…

*Challenge.* The two substantive claims hold but the headline evidence is refuted. Holds: `grep -c 'Schedule::command|Schedule::call' routes/console.php` = 12 (:31, :44, :58, :65, :79, :88, :101, :109, :116, :123, :124, :125) and premier:rate-calendar is not among them; PostSyncPasses.php:30 `'rate_calendar' => $this->rebuildRateCalendar(),` (method at :45) is the only automatic rebuild; RateCalendar.php:161 `DB::table(self::STAT…

*Remaining action.* Add a scheduled `premier:rate-calendar` entry (or a post-migrate hook) so the fast path is available without waiting for a sync, and confirm the two freshness statements are cheap at volume.

*Resolution.* Closed on both halves, one of which had already been fixed and one of which was
measured rather than argued about.

The schedule half is done and was done before this re-check: `routes/console.php:67` runs
`premier:rate-calendar` hourly, `onOneServer`, `withoutOverlapping(30)`, with a comment
explaining that a migrated-but-never-synced database would otherwise sit on the slow path with
nothing on screen to say so. The finding predates that commit.

The probe half asked whether the two freshness statements are cheap at volume. Measured on this
machine: over the 160 rows `currency_rates` currently holds, the fingerprint aggregate plans at
0.049 ms and the state read at 0.205 ms. Over a synthetic 200,000 rows the aggregate is **11.7
ms**, and neither an index on `updated_at` nor splitting it into three subqueries helps, because
`count(*)` is the linear term and nothing makes it sub-linear. So the honest answer is: cheap
now, linear later, and what matters is how many times it runs.

It runs once. `RateCalendar` is bound with `$this->app->scoped()`, so a request or a queue job
resolves one instance, and `state()` memoises on it — four questions across two resolutions cost
exactly two statements, which is what `the_freshness_check_costs_two_statements_however_often_it_is_asked`
now asserts. That test exists because the regression it guards is invisible: turning `scoped()`
into `bind()` changes no figure and breaks no test, it only makes every converting query
re-probe. Making exactly that change fails it by name.

### `reports-test-money-column`

**reports_test.dart:139-153 builds no widget, but the coverage it names exists and passes beside it**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §5 (remaining mobile report coverage gaps)

*Evidence.* Literally still true: mobile/test/reports_test.dart:139 opens `test('a record report keeps its declared columns and its rows', ...)` — a plain `test`, not `testWidgets` — and lines 147-152 assert on `ReportAnswer.from(_fixture(...))` columns only, with no widget. The substance is covered: mobile/test/reports_test.dart:321-351 `testWidgets('a record report shows the money it is about, not only its dates')` opens ReportsScreen, asserts the money column occupies one of the four handset slots (line 335-339), that its name is drawn (line 342) and that the amount 28,473.122 itself is on screen (line 343-347). `flutter test test/reports_test.dart` → "00:02 +16: All tests passed!", including that te…

*Resolution (closed).* Renamed, which was the honest half: it is now *"a record report parses its declared columns and rows out of the envelope"*, with a comment saying it tests parsing and pointing at the widget test that covers the money column reaching the handset (`reports_test.dart:321-351`, *"a record report shows the money it is about, not only its dates"*). Nothing was added, because nothing was missing — the finding was that the name overstated the test, not that the coverage was absent. `flutter test` → 501 passed, 1 skipped. Both still-open lists in `REMEDIATION_TRACKER.md` are struck through.

### `grain-two-ladders`

**Two answers to "what bucket suits this period", and they disagree for most of a year**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2 §8 (one Business Intelligence Engine, no duplicate primitives); V2.1 §5 (duplicate growth and comparison primitives)

*Evidence.* `backend/app/Domain/Analytics/Support/DateRange.php:162-170` returns hour at two days or fewer, day to 62, **week to 370**, month beyond. `backend/app/Domain/Intelligence/Grain.php` `suggest()` returns hour to 2, day to 62, **week to 180**, month to 800, quarter to 2,400, year beyond. For every range between 181 and 370 days the two disagree. `DateRange::granularity()` feeds `DateRange::toArray()` (line 211), so it is the `period.granularity` every API and AI payload carries, and it also picks the trend bucket in `backend/app/Domain/Analytics/Kpi/SalesMetrics.php:169` and the grain in `backend/app/Domain/Intelligence/Insights/Detectors/AnomalousPeriod.php:70`. `Grain::suggest()` is what `ReportDefinition.php:192`, `StatisticsPanel.php:111`, `ProductStanding.php:144`, `AnalyticsController.php:268` and `ForecastTool.php:123` use. So `last_365_days` is fifty-two weekly points to the dashboard KPI trend and the assistant's stated granularity, and twelve monthly ones to the Statistics Centre, the report definitions and the forecast — over the same days, from the same engine. Found by evaluation case `period-12`, which expected month from the documented `Grain` ladder and measured week.

*Remaining action.* Make `DateRange::granularity()` delegate to `Grain::suggest()` so there is one ladder, and widen `SalesMetrics`' `$truncation` match to name quarter and year instead of letting them fall to `default => 'day'` — a three-year range would otherwise bucket into a thousand daily points. Re-render the dashboard trend at a year range on web and handset afterwards, because the chart changes from weekly to monthly for ranges of 181 to 370 days, and update `period-12`'s expectation to month.

*Resolution.* Fixed in this cycle, both halves, and carrying out the re-render it asked for
found two more defects that nothing else had.

The ladder is now single: `Grain::forDays(int)` holds it, `Grain::suggest(DateRange)` delegates
to it and `DateRange::granularity()` calls it, so the four-rung copy is gone. `SalesMetrics`
names quarter and year in both its `date_trunc` match and its bucket walker, so the rungs the
ladder gained do not fall to `default => 'day'` and bucket three years into a thousand daily
points. `DateRangeTest` pins all three: the two ladders agree at nineteen lengths from 1 to
4,000 days, a year reads as month, and every rung `Grain::all()` can return is a bucket the
trend query names — the last fails if a rung is dropped, which was checked by dropping one.
`period-12`'s expectation moved from week to month and the corpus is green at 302 cases;
`period-13`, at four months, still asserts week, which was the rung below and never in dispute.

Then the re-render. At `last_365_days` the dashboard trend now draws thirteen monthly points,
and the axis read **"Dec 1, Jan 1, Feb 1 … Dec 1"** — two different Decembers labelled
identically, and every bucket named as the first day of a month it actually summarises.
`formatBucket` had known all six grains all along and says so in its own comment ("a monthly
bucket is a month, not the first day of one"); `TrendChart` simply never asked it, taking a
fixed `{ day: 'numeric', month: 'short' }` written when a trend was only ever daily or weekly
inside a short window. The chart now takes a `grain` and the five call sites pass it. The
handset had the same shape of omission: its `TrendChart` already took a grain and already used
`Formats.bucketShort`, but the dashboard and analytics screens never passed one. Note that the
product detail trend was *already* monthly, so it had been mislabelling its axis this way the
whole time, independent of the ladder — its own caption said "does not cover December 2025,
December 2026 in full" directly beneath an axis reading "Dec 1".

And underneath that, a timezone defect on both clients. An analytics bucket is business-local
wall clock — the engine writes `date_trunc(..., date_order AT TIME ZONE 'UTC' AT TIME ZONE
'Asia/Kuwait')` and serialises it with no zone — but both clients treated it as an instant and
converted it into the business zone a second time. On the handset `Formats._parse` shifted
anything containing a `T`, and the chart converts the space to a `T` so the parser will take
it; on the web `new Date("2026-12-18 14:00:00")` reads the form in the *browser's* zone before
`Intl` converts it again. At day grain or coarser the error was invisible — midnight plus three
hours is the same date — but `today` and `yesterday` both produce hour grain, so an hourly axis
was drawn three hours late for any reader outside Kuwait, which is the one thing naming the
timezone explicitly was meant to prevent. Both now shift only what named a zone. Four JS tests
and a Dart suite pin it, including that a 23:00 bucket does not slip into the next day;
reverting the web guard fails two of them.

Evidence: `php artisan test` 3,165 passed / 1 skipped, `npm test` 218 passed, `flutter test`
806 passed / 1 skipped, `dart analyze` clean, `node tools/screens/shoot.mjs --all` 57 screens
with no console errors, and the year-range dashboard photographed and read at `Dec 25 … Dec 26`.

### `trend-chart-not-told-its-grain`

**The trend chart labels every bucket as a date, however coarse the bucket is**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* Found while fixing `grain-two-ladders`, by doing the re-render it asked for

*Evidence.* `TrendChart.vue` took `points`, `currency`, `decimals` and `label` and no grain, and
its axis labels were a fixed `new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short' })`.
Rendered at `last_365_days` the dashboard axis read "Dec 1, Jan 1, Feb 1 … Dec 1": two different
Decembers spelled identically, and every point named as the first day of a month it summarises.
`formatBucket` in `resources/js/lib/format.js` already handled all six grains and its own comment
already argued the case — "a monthly bucket is a month, not the first day of one: '01 Dec 2026'
invites a reader to think the whole month's revenue landed on the first" — so the helper was
right and the chart never called it. The product detail trend is `grain: 'month'` in its own
captured payload, so it had been drawing a misleading axis the whole time, with its own caption
("does not cover December 2025, December 2026 in full") contradicting the axis beneath it. On the
handset the same omission: `TrendChart` there did take a `grain` and did use `Formats.bucketShort`,
but `dashboard_screen.dart` and `analytics_screens.dart` passed none.

*Resolution.* Fixed in this cycle. The web chart takes a `grain`, routes both the axis and the
tooltip through `formatBucket`, and all five call sites pass one; the two silent handset call
sites now pass `trend['granularity']`. `mobile/test/trend_grain_test.dart` reads every
`TrendChart(` call site in `lib/` and fails if one omits the grain, with a second case asserting
the scan found at least five so a rename cannot make it vacuous.

### `bucket-read-as-an-instant`

**An analytics bucket is business-local wall clock, and both clients converted it into the business zone a second time**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* Found while fixing `trend-chart-not-told-its-grain`

*Evidence.* `BusinessTime::local()` emits `(date_order AT TIME ZONE 'UTC' AT TIME ZONE
'Asia/Kuwait')` and `SalesMetrics` wraps that in `date_trunc`, so a bucket is serialised as a
zoneless local wall clock: "2026-12-18 14:00:00" means two in the afternoon in Kuwait. Both
clients then treated it as an instant. `mobile/lib/core/formats.dart:128` read
`parsed.isUtc || iso.contains('T')`, and `metrics.dart:465` converts the space to a `T` so
`DateTime.tryParse` will accept it — so every bucket took the instant branch and `toBusiness()`
added the offset again; because `toBusiness` calls `toUtc()` first, the label also depended on
the handset's own timezone. On the web, `new Date('2026-12-18 14:00:00')` reads the form in the
browser's zone and `Intl.DateTimeFormat({ timeZone: 'Asia/Kuwait' })` converts it once more:
verified in node, that bucket printed "5 PM". At day grain or coarser the error is invisible,
which is why it survived — but `today` and `yesterday` are real presets and both return hour
grain, so an hourly axis was three hours late for every reader whose machine is not in Kuwait,
which is precisely what naming the timezone explicitly was added to prevent.

*Resolution.* Fixed in this cycle, on both clients, by the same rule: shift only what named a
zone. Dart now tests `parsed.isUtc` alone, which `DateTime.tryParse` sets exactly when the string
carried a `Z` or an offset. `format.js` gained `wallClock()`, which reads a zoneless string as UTC
and formats it as UTC so the fields shown are the fields written, and keeps the business-zone
conversion for a string that did name a zone. Four cases in `format.test.mjs` pin it — including
that a genuine `…T11:00:00Z` still reads as 2 PM in Kuwait, and that a 23:00 bucket does not slip
into the next day — and reverting the guard fails two of them.

### `stale-test-counts`

**Both delivery documents state AI test counts lower than the suite actually has**

low · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §14 evidence integrity (docs/v2/AI_CORE.md §13)

*Evidence.* /home/user/premier-dash/docs/v2/AI_CORE.md §13 states "`backend/tests/Feature/Ai/` — **343 tests, 1,646 assertions**, all passing" and lists thirteen files; /home/user/premier-dash/docs/v2/MASTER_V2_REQUIREMENTS.md §23–40 states "294 tests across twelve files, 1,311 assertions". I ran `cd /home/user/premier-dash/backend && DB_DATABASE=premier_v3 php artisan test --filter='Feature\\Ai'` and got `Tests: 374 passed (1803 assertions)` in 52.04s, across the 17 files in backend/tests/Feature/Ai/ (AI_CORE.md's table omits AskedAboutTest, AttachmentAnswerTest, AttachmentApiTest, AttachmentReaderTest, BreakerTest and HistoryMinimisationTest, though some are counted in its prose). The figures understa…

*Remaining action.* Re-run the suite and update the counts and the file table in docs/v2/AI_CORE.md §13 and docs/v2/MASTER_V2_REQUIREMENTS.md §23–40.

*Resolution.* Fixed in this cycle, and the stale figures were further out than the finding
recorded. Measured on 2026-12-18: `tests/Feature/Ai/` is **514 tests, 5,237 assertions** across
26 files, not 294 across twelve or 449 across thirteen; `tests/Feature/Intelligence/` is **961
tests, 8,014 assertions**, not 29. Both documents now carry those numbers, dated, with the
whole-suite figures beside them (3,165 backend, 218 web, 806 handset) and the nine files the
per-file table omits named rather than left to be discovered. `MASTER_V2_REQUIREMENTS.md` §23–40
was corrected in the same pass.

More seriously, `AI_CORE.md` §13 still asserted "there are about 48 distinct questions across
these files and no corpus. That gap is `eval-corpus-absent` and `eval-case-count-48-of-300` …
and it is open." That had not been true for some time: the corpus holds 302 cases and both
findings are closed. A stale count is untidy; a document stating that a delivered requirement is
missing is the kind of claim §54 forbids in the other direction, so it was replaced with what the
corpus actually is and where it lives.

### `tool-arguments-echoed-unminimised`

**Tool arguments are echoed back to the gateway verbatim with no minimisation step**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V2.1 §21 (tool arguments)

*Evidence.* backend/app/Domain/Ai/Answer/Answerer.php:280-287 rebuilds the assistant turn with `'arguments' => json_encode($call['arguments'], JSON_THROW_ON_ERROR)` — no `apply()`, no `scrubContacts()` — and Answerer.php:667 and 708 store them raw in the evidence record. There is no identity leak today: every declared argument across the five tools is an id, enum, integer or ISO date (AnalyticsQueryTool.php:75-117, InsightTool.php:58-65, MetricCatalogueTool.php:43-46 whose only string `search` matches metric names, AttachmentTool.php:68-84 which takes two integers), and ToolRegistry::onlyDeclared() (ToolRegistry.php:234-239) drops anything undeclared. So this is a missing invariant rather than a live le…

*Remaining action.* Route the echoed arguments through the same `outbound()`/`apply()` path as the rest of the message list, or assert the invariant (no tool declares a free-text identity argument) in tests/Feature/Ai/ToolRegistryTest.php so a future tool cannot silently break it.

*Resolution.* Fixed in this cycle. The echoed assistant turn — its prose and its tool arguments — goes out through `outbound()`. Token substitution on a JSON argument string stays valid JSON, because a token is letters and digits inside double brackets.

### `tree-not-clean`

**The working tree is not clean, contrary to this task's stated premise**

low · CONFIRMED · UNVERIFIED · fixable here: no — owner or infrastructure

*Requirement.* Task premise (read-only verification at a clean HEAD 046b0ac)

*Evidence.* `cd /home/user/premier-dash && git status --short` at HEAD 046b0ac reports: ` M backend/app/Domain/Intelligence/SqlMoneyFold.php`, ` M backend/tests/Feature/Money/SqlConversionEquivalenceTest.php`, `?? backend/database/migrations/2026_12_16_090000_convert_money_without_a_remainder.php`. None touches backend/app/Domain/Ai/ or docs/v2/AI_CORE.md, so none affects the §14/§16 findings above — but the brief's "the tree is clean" is not true, and another agent appears to be mid-edit on the currency-conversion work (task #67).

*Remaining action.* Confirm with whoever owns the SQL money-fold work before treating this HEAD as a verification baseline; I edited nothing.

*Resolution.* Withdrawn, for the same reason as `head-does-not-match-the-brief` and as part of
the same observation: the working tree held three uncommitted files belonging to the SQL
money-fold work that was in progress while the pass ran. That work landed. Nothing it names is a
defect in the software, and its remaining action — "confirm with whoever owns the SQL money-fold
work" — was overtaken by that work being finished and committed.

### `uom-description-overclaims`

**The quantity metrics and METRIC_REGISTRY.md both say quantities are "in each line's own unit of measure", which the mirror has no column to support**

low · OVERSTATED · MISMARKED · fixable here: yes

*Requirement.* V2.1 §6 — Odoo units of measure

*Evidence.* backend/app/Domain/Intelligence/MetricRegistry.php:338 — `qty_ordered` description: 'Quantity ordered on confirmed order lines, in each line's own unit of measure.' (Arabic at :339 says the same: 'بوحدة القياس الخاصة بكل بند'). docs/v2/METRIC_REGISTRY.md:188 repeats it verbatim. No line-level UoM is fetched, mapped or stored — see the evidence under `uom-line-level-never-synced` (ModelRegistry.php:123-133; SalesOrderLineMapper.php:73-99; migration 2026_01_01_000500:61-98). The only unit the platform can name for a quantity is the product's default (`products.uom_name`), which is what the companions and the `units` meta actually report.

*Challenge.* Core claim holds but its scope is a quarter of what was filed. Verified verbatim at MetricRegistry.php:380 (current) / :338 (046b0ac): 'Quantity ordered on confirmed order lines, in each line\'s own unit of measure.', Arabic at :381/:339 'بوحدة القياس الخاصة بكل بند', and docs/v2/METRIC_REGISTRY.md:188 repeats it. But the remaining_action's claim that 'Same wording appears unchecked for qty_delivered (:356), qty_invo…

*Remaining action.* Either sync the line UoM (see the previous finding) or correct the wording in MetricRegistry.php:338-339 and docs/v2/METRIC_REGISTRY.md:188 to say the unit named is the product's default UoM and that a line recorded in a different UoM is not distinguished. Same wording appears unchecked for `qty_delivered` (:356), `qty_invoiced` (:374) and `invoiced_qty` (:655).

*Resolution.* Fixed in this cycle by correcting the wording, which was the honest half of the
choice the finding offered — syncing the line UoM is a sync change nobody has needed, recorded as
accepted at `docs/v2/MASTER_V2_REQUIREMENTS.md:57`. `qty_ordered` and `purchase_qty_ordered` now
say, in both languages, that the unit named is the product's default unit of measure and that a
line recorded in a different unit is added in as it stands and is not distinguished — which is
what the mirror can actually support. `qty_delivered` and `qty_invoiced` needed no change: they
already said "as Odoo records it" and claimed nothing about units. `docs/v2/METRIC_REGISTRY.md`
was regenerated with `php artisan premier:metrics-doc` rather than hand-edited, and the diff is
exactly those two lines.

### `uom-records-not-mirrored`

**uom.uom records (categories, ratios, rounding) are not mirrored, so no quantity is ever unit-converted**

low · CONFIRMED · PARTIAL · fixable here: no — owner or infrastructure

*Requirement.* V2 §9 (docs/v2/MASTER_V2_REQUIREMENTS.md:57)

*Evidence.* There is no UoM mapper: `ls backend/app/Domain/Sync/Mappers/` lists 29 mappers, none for uom.uom or uom.category. `grep -rn uom backend/database/migrations/*.php` returns three hits only — 2026_01_01_000400_create_partner_product_tables.php:116 (`uom_name`), 2026_01_01_000500_create_sales_tables.php:74 and 2026_01_01_000700_create_inventory_tables.php:142 (both `product_uom_qty`). No factor, category or rounding column exists anywhere. This is recorded as knowingly accepted at docs/v2/MASTER_V2_REQUIREMENTS.md:57: "Carrying `uom.uom` would let compatible units convert; that is a sync change nobody has needed yet", and the disclosure is implemented and bilingual at backend/app/Domain/Intellig…

*Remaining action.* None required — reported for completeness because the job asked. The absence is documented and disclosed. Only the per-line-unit half of this (see uom-line-unit-not-mirrored) is a genuine, undisclosed gap.
*Resolution.* Withdrawn, on its own evidence. The remaining action reads "None required —
reported for completeness because the job asked. The absence is documented and disclosed." The
`uom.uom` records are deliberately not mirrored, no metric claims to unit-convert, and
`docs/v2/MASTER_V2_REQUIREMENTS.md:57` records the decision. The genuine half of this subject is
the per-line unit, which lives in `uom-line-unit-not-mirrored` and `uom-description-overclaims`
and is handled there.

### `live-odoo-host-in-runtime-defaults`

**`config/odoo.php` defaulted both the Odoo endpoint and the SSRF allowlist to the owner's live production tenant, so one unset variable pointed a deployment at the live books**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §53 — do not connect to the owner's actual Odoo installations from the
development environment without authorisation. V3 §2 and §58 — never publish sensitive
configuration.

*Evidence.* `backend/config/odoo.php:22` read `'base_url' => env('ODOO_BASE_URL',
'https://your-company.odoo.example')` and `:39` read `explode(',', (string) env('ODOO_ALLOWED_HOSTS',
'your-company.odoo.example'))` — the owner's production endpoint as the fallback for the endpoint
itself and for the guard that is supposed to decide whether an endpoint may be reached. The host
is the owner's own, as this repository records at `docs/audit/ODOO_INTEGRATION_AUDIT.md:6`
("Target environment, as the owner stated it"). `infrastructure/.env.prod.example:55-56`
published the same host plus `ODOO_DATABASE=your-company-db`, and
`tools/screens/fixtures/admin-odoo.json` put it on a screenshot.

`ODOO_PROVIDER` defaults to `mock`, so nothing called out by default and §53 was never actually
breached. That is what made it a latent defect rather than an incident: an operator who set
`ODOO_PROVIDER=json2` and forgot `ODOO_BASE_URL` would have been aimed at the live installation
with the SSRF allowlist already agreeing, and no step in between would have objected. A guard
whose default is to permit exactly one host permits the one host nobody in a new deployment chose.

Found by the pre-review audit of this branch, before draft pull request #1 was opened for review;
CI's gitleaks job is green and says nothing about this, because a hostname is not a secret under
any entropy rule.

*Resolution.* Both defaults removed. `base_url` is now `env('ODOO_BASE_URL')` with no second
argument, and the allowlist defaults to empty, which makes `HostGuard` refuse every host with a
message naming the variable to set — fail-closed, which is the only safe direction for an SSRF
guard. `OdooConnectionSeeder` now stops and names the missing variable instead of writing an
empty string into a non-nullable column, because a connection row that looks configured and is
not is worse than no row. Both `.env` examples carry a reserved placeholder
(`your-company.odoo.example`), the production template shows the shape rather than a tenant and
now also names `ODOO_ALLOWED_HOSTS`, the migration comment is generic, and the screen fixture no
longer puts a real host in a screenshot.

`backend/tests/Architecture/NoLiveOdooHostTest.php` holds it: four tests, two of which scan the
files that run for any `*.odoo.com` or `*.odoo.sh` literal and assert `base_url` has no second
argument. Proved non-vacuous by restoring both defaults — two of the four fail and name the file
and line. The other two check the behaviour the fix relies on: an empty allowlist refuses a
plausible host with `ODOO_ALLOWED_HOSTS` in the message, and the seeder leaves no row behind.
`php artisan test --filter='Odoo'` — 287 passed, 13,085 assertions.

`docs/audit/MASTER_PROMPT_COMPLIANCE.md` row 5.2 said the host "appears only in documentation and
a test fixture URL" under a **Verified** status. That was false when written and is corrected in
place rather than deleted, because a compliance table that quietly loses a wrong row teaches the
reader nothing.

### `live-odoo-host-remains-in-history-and-prose`

**Removing the host from the files that run does not unpublish it: it stays in this repository's git history and in thirty-six documents, and only the owner can decide what to do about that**

medium · CONFIRMED · PARTIAL · fixable here: owner/infra

*Requirement.* V3 §2 and §58 — never publish sensitive configuration in a public repository.

*Evidence.* After `live-odoo-host-in-runtime-defaults` was closed, `git grep -lI
'your-company.odoo.example'` returns 36 files: 31 under `.claude/agents/`, which name the host **in
order to forbid connecting to it**; `ARCHITECTURE.md:14`, which labels it in the system diagram;
`PROJECT_STATUS.md:95`, which states that no call has ever been made to it; and three audit
documents that describe the environment they audited. None of them runs. Every occurrence that
functioned — two config defaults, two `.env` examples, a migration comment and a screen
fixture — is gone, and a test now fails if one returns.

The part that cannot be closed from inside this session is the part that matters most: the
hostname is in the git history of a repository that has been public throughout, together with the
database name, the Odoo version, the hosting mode and the company count. No edit to the tip
removes that. Scrubbing the 36 documents would leave the history untouched while creating the
impression the exposure was handled, which is why it has not been done.

*Remaining action.* **The owner's decision, and it is a disclosure decision rather than a
technical one.** Three options, in increasing cost: accept it, on the view that an Odoo Online
subdomain is guessable from a company name that is itself public and is not a credential; scrub
the 36 documents so nothing is re-published going forward, accepting that history still carries
it; or rewrite history and force-push, or make the repository private — neither of which this
session may do (§58 keeps the repository public, and rewriting history on a branch is forbidden).
Whichever is chosen, rotating the Odoo API key costs nothing and is worth doing on principle,
since the key itself has never been in the repository but the endpoint it authenticates to has.

### `gitleaks-config-misdescribes-its-own-exclusions`

**`.gitleaks.toml` claimed "nothing is excluded by pattern alone" while excluding three directory trees and both `.env.example` files by pattern**

low · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V3 §56 — never weaken security tests to make CI pass; V2.1 §29 — do not claim
completion without implementation evidence.

*Evidence.* The file's opening comment read "each exception here names the file and says why, and
nothing is excluded by pattern alone". Its `[rules.allowlist].paths` excludes
`backend/tests/.*\.php$`, `backend/database/factories/.*\.php$` and
`tools/screens/fixtures/.*\.json$` from the generic-key rule, and its global `[allowlist].paths`
exempts `\.env\.example$` and `\.env\.prod\.example$`. Three directory trees and two file
patterns, in a file whose comment says there are none.

*Resolution.* The comment now describes what the file does: it names the three directory
exclusions, says why they exist (a test that proves a credential never escapes has to contain
something credential-shaped), and states the cost plainly — a genuine key committed under those
paths would not be reported. The exclusions themselves are kept, because they are a reasonable
engineering choice that was merely described wrongly; narrowing them would make the scanner noisy
on every run, which is the failure mode the comment's first paragraph is about.

It also now says the thing the audit most needed said: these rules look for high-entropy
credential-shaped strings, so a hostname or a database name is invisible to them whether the file
is read or skipped. A green gitleaks run says no key leaked. It never said whose server is named
in the tree.

### `contact-fixture-at-a-registrable-domain`

**The one contact address in the tree that did not use a reserved domain — a given name at a live, registrable Kuwaiti commercial domain — committed to prove the contact scrubber removes it**

low · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §2 — never publish customer information.

*Evidence.* `backend/tests/Feature/Ai/AiChatTest.php:540` and the telephone-number test beside it
used it as the address a provider quotes back in an error. **The old value is deliberately not
written here**, for the reason the tracker's own exposure table gives: this file is public and in
scope, and naming a live domain in order to record that it was removed would undo the removal.
Extracting
every email-shaped string from all 1,759 tracked files and setting aside
`backend/composer.lock`'s upstream package-author metadata leaves exactly three: this one,
`no-reply@premier-dashboard.local`, and a URL's `user:secret@` component. It was the only one at
a domain anybody can register, and `DemoDatasetGenerator.php:84,97` shows the project already
knew the convention, using `ops@cedarline.invalid` for the same purpose.

*Resolution.* Changed to the same given name at a reserved `.invalid` domain in both tests. The literal value was
never load-bearing: the assertion is that the address does **not** reach the reader and that
`[contact removed]` does, so any address proves the same thing and a reserved one names nobody.


### `partner-identity-unscoped-by-connection`

**All five counterparty queries matched `company_id IS NULL` with no connection predicate, so a shared contact in one Odoo account could name, profile or widen a counterparty in another — and an empty company scope matched only that branch**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §4 — never merge records based solely on overlapping Odoo IDs. V3 §5 and §58 —
enforce structural company and connection isolation, and never rely on a frontend filter as the
boundary. V3 §9 — support multiple independent Odoo connections.

*Evidence.* `partners.company_id` is nullable by design: the migration at
`backend/database/migrations/2026_01_01_000400_create_partner_product_tables.php:18` declares it
`->nullable()` and Odoo shares a `res.partner` across the companies of one database, so a shared
contact mirrors with no company at all. The live mirror holds 124 partners, 8 of them with a null
`company_id`. Every counterparty query therefore has to read `company_id IN (…) OR company_id IS
NULL`, and all five in `app/Domain/Analytics/Kpi/PartnerIdentity.php` did — `heads()`,
`contacts()`, `matching()`, `profilesFor()` and `contactsUnder()` — while none carried a predicate
on `odoo_connection_id`.

That `OR` is right inside one account and wrong across two. The table's unique key is composite,
`unique(['odoo_connection_id', 'odoo_id'])`, precisely because two connected accounts hold
colliding Odoo ids as a matter of course; without the connection half of that key in the
predicate, the `IS NULL` branch reached every shared contact in the installation. `contactsUnder()`
was the worst of the five, because it has no company filter at all by design — its own docblock
explains that narrowing by company would drop a document placed with a branch — so the connection
predicate was the only boundary it could ever have had, and it had none. Its per-request memo was
keyed on the identity alone, so the first caller's answer was served to the next whatever scope
they asked under.

With an empty company scope the failure inverted: `whereIn('company_id', [])` matches nothing, so
the `IS NULL` branch was the only one left standing and a reader with no company in scope — a
revoked account, a queued job that lost its context, a connection with no company selected — read
the shared contacts of every account at once.

`CustomerDirectory.php:340` already pairs `p.odoo_connection_id = purchase_orders.odoo_connection_id`
on its own joins and `CompanyContext::connectionIds()` exists for exactly this derivation, so the
pattern was established in the codebase and `PartnerIdentity` was the one place that had not
adopted it. Found by the pre-review audit of this branch, and verified against the schema, the
live mirror and the call graph before it was treated as real.

*Resolution.* A private `connectionsOf(array $companyIds)` derives the Odoo accounts from the
companies — derived rather than passed in, so no caller can widen it — and returns `[]` for an
empty company list, which makes `whereIn('odoo_connection_id', [])` match nothing. All five
queries now carry it; `contactsUnder()` takes the company scope as a second argument and keys its
memo on the connection set as well as the identity. Six call sites were updated:
`CustomerDirectory.php:987`, `SupplierDirectory.php:563` and `:603` already had `$companyIds` in
hand, and `DeliveryController.php:136`, `PaymentController.php:115` and
`PurchaseOrderController.php:106` now pass `$this->companies->ids()`.

`backend/tests/Feature/Access/PartnerIdentityIsolationTest.php` holds it — eight tests over a
fixture where both accounts hold a shared contact at the same `odoo_id` with a different business
behind it. All eight fail when the connection predicates are removed. The fixture seeds the other
account's row **first** on purpose: `heads()` resolves one display row per identity with `DISTINCT
ON (…) ORDER BY is_company DESC, id`, so seeding this account's row first lets an unscoped query
still answer correctly and the test passes over the bug. Written that way round, two of the eight
did pass against the reverted fix; written the other way round, none do. A fixture that hides the
defect it was built for is worse than no fixture, so the ordering is commented in the test.

### `handset-layout-five-of-eight-combinations`

**The handset layout suite named both languages, both themes and both text sizes and ran five of the eight combinations — never English dark**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V3 §44 — themes on every screen. V3 §46 — the handset is the full business
experience. V3 §54 — evidence, not assertion.

*Evidence.* `mobile/test/handset_layout_test.dart` iterated five tuples: English light at 1.0,
Arabic light at 1.0, Arabic dark at 1.0, English light at 1.5 and Arabic dark at 1.5. Missing:
English dark at either size, and Arabic light at 1.5. `docs/v3/FEATURE_PARITY_MATRIX.md:172`
described it as "Arabic and English, light and dark, at the default text size and at 1.5×", which
reads as the cross product, and the case count it quoted — 170 — was arithmetically consistent
with the five (34 × 5) and so gave the gap away to nobody. This is the shape a coverage gap
always takes: every case that runs passes, so nothing is ever red.

*Resolution.* The cross product is written out in full, 34 × 8 = 272 cases, with a comment naming
the three that had been missing and why a partial list is invisible. All 272 pass; the three new
combinations found no defect, which is the ordinary outcome of closing a coverage gap and does not
make it unnecessary — an English dark regression would now be caught rather than shipped. The
parity matrix and `docs/IMPLEMENTATION_TRACKER.md` were corrected to 34 destinations and 272
cases; both had also carried a stale 33 and 165.

### `renewal-partner-join-unscoped-by-connection`

**A renewal named the customer whose Odoo id matched, from whichever connected account held it**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §4 and §58 — never merge records on overlapping Odoo ids. V3 §17 — the
renewal schedule.

*Evidence.* `RenewalSchedule` left-joined `partners as c` on
`c.odoo_id = coalesce(o.commercial_partner_odoo_id, o.partner_odoo_id)` and nothing else. Every
mirrored table is unique on `(odoo_connection_id, odoo_id)` precisely because two connected
accounts number from one and collide, so the join reached whichever account's partner row the
planner found first. The company filter does not help: it is on the subscription, not on the
partner the join lands on.

*Resolution.* The join carries `c.odoo_connection_id = o.odoo_connection_id` and keeps
`whereNull('c.removed_at')` inside the same closure.
`backend/tests/Feature/Access/ScopeBoundaryTest.php` holds three tests over a fixture where both
accounts hold a partner at `odoo_id` 6100 with a different business behind it, including a
control that the customer is still named when only one account holds the id, and one that a
removed partner row names nothing.

### `payment-behaviour-joins-unscoped-by-connection`

**Days-to-pay could be measured from another Odoo account's settlement date**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §4, §58 — never merge on Odoo ids, never fabricate financial results.

*Evidence.* `PaymentBehaviour::settlements()` walks invoice → receivable journal item →
reconciliations touching that item → the item on the other side. The invoices were scoped by
company; the two hops past them were scoped by nothing. `accounting_reconciliations` and
`accounting_entry_lines` are each unique on `(odoo_connection_id, odoo_id)`, so another account's
reconciliation settled this account's invoice, `MAX(r.max_date)` took the foreign date and
`COUNT(*) FILTER (WHERE cp.journal_type IN ('bank','cash'))` counted the foreign bank line. The
output is days to pay — a financial figure on the receivables screen and an input to the cash
forecast.

*Resolution.* Both joins carry `odoo_connection_id = l.odoo_connection_id`. The reconciliation
join's direction pair is nested in its own closure first:
`on(...)->orOn(...)` beside a third `on` reads as `a OR (b AND c)` under SQL precedence, which
scopes one direction and leaves the other open. The generated SQL was read back to confirm
`on ("r"."debit…" = "l"."odoo_id" or "r"."credit…" = "l"."odoo_id") and "r"."odoo_connection_id" = "l"."odoo_connection_id"`.
`CrossConnectionLinkTest::days_to_pay_is_not_measured_from_the_other_accounts_settlement` holds
it: three invoices settled two days late in this account, one foreign reconciliation eighteen
days later against a colliding item id. Two days with the predicate, eight without.

### `audit-tool-rewidens-the-request-scope`

**One of the ten AI tools re-resolved the company scope and widened it past the reader's selection**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §7, §8, §42, §58 — never bypass scope through AI.

*Evidence.* `AuditTool::run()` called `app(CompanyContext::class)->resolve($context->user)`.
`CompanyContext` is bound `scoped`, so that is not a local computation: it overwrites the shared
instance with **every** company the reader may see, for the rest of the request, past §7's
one-company default and past §8's combined check — and the widened instance is then read by
everything that runs after the tool. `AiChatController::scope()` carries a docblock describing
this exact defect as fixed on the controller; `AuditTool` was the one tool of ten still doing it.

*Resolution.* `app(CompanyContext::class)` alone — the resolved instance, read rather than
re-resolved. `ScopeBoundaryTest::an_ai_tool_does_not_widen_the_requests_company_scope` calls the
tool directly with a `ToolContext` built over one company of two and asserts the context is
unchanged afterwards.

### `scheduled-report-combines-without-permission`

**Every scheduled delivery covered every company the owner could see, whatever §7 and §8 say**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §7 — one company unless asked otherwise. §8 — combining needs
`reports.view_combined`. §58 — "never combine companies by default".

*Evidence.* `DeliverScheduledReports::deliver()` called `$companies->resolve($user)` with no ids,
which returns the whole grant and never consults `mayCombine()`. A schedule stores no company
list of its own, so that call decided the whole contents of the file. A reader holding two
companies without `reports.view_combined` therefore received, every morning, a combined report
they cannot ask for interactively.

*Resolution.* `$companies->resolve($user, $selection->resolve($user, null))` — both steps, since
the second alone is where §7 lives: the remembered choice if it is still authorised, one company
otherwise. `ScopeSelection` is injected into `handle()` and passed through to `deliver()`.
`backend/tests/Feature/Access/QueuedScopeTest.php` holds it, with a control proving a combination
the owner chose and may hold is still delivered in full.

### `queued-export-runs-with-an-empty-company-scope`

**The export worker had no scope at all, and a revoked combination was replayed from the row**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §7, §8, §31 — a withdrawn grant must not be recoverable through reports.

*Evidence.* The queue worker calls `forgetScopedInstances()` before reserving each job
(`Worker.php:270-271`), so `CompanyContext` inside `RunReportExport` is a fresh, empty instance.
`handle()` never resolved it. That direction is at least safe — `ids()` is `[]`, `CompanyScope`
applies `1 = 0` — but the file the owner waited for then comes out with every figure withheld and
nothing saying why. `BoundedExportTest` ran the job in-process, where it inherited the scope of
the request before it, which is exactly why no test saw this.

*Resolution.* `handle()` takes `CompanyContext` and `ScopeSelection`, reads the scope the request
recorded in `filters['companies']`, and resolves it through both steps rather than assigning it —
so a company revoked between queueing and running drops out, and a combination whose permission
was revoked fails the export with a named reason instead of delivering it. `QueuedScopeTest`
covers the refusal, the all-withdrawn case and the unchanged case; under the reverted fix the
first two fail and the third passes.

### `deselected-company-still-pushes-alerts`

**Three of five alert detectors dropped the company scope and never put a scope back**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §9, §11 — a deselected company is out of Premier. §38 — alerts.

*Evidence.* `LargeOrderDetector`, `LargePaymentDetector` and `OverdueInvoiceDetector` each call
`withoutGlobalScope(CompanyScope::class)` — correct, since a detector runs outside a request and
the global scope would resolve to nothing — and then added no company predicate of their own.
`LowStockDetector` and `ExpiringStockDetector` in the same directory do add one, which is what
made the omission visible.

*Resolution.* Each now carries `->whereIn('company_id', $this->activeCompanyIds())`, the same
helper its two neighbours use. `ScopeBoundaryTest` holds two tests: a deselected company raises
no alert about its own orders, and both companies raise alerts while both are selected.

### `dashboard-builder-accepts-any-connection-id`

**A dashboard could be filed under, and moved to, an Odoo account the reader holds nothing in**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §10, §35 — dashboards belong to a connection. §58 — structural isolation.

*Evidence.* `DashboardBuilderController::store()` passed `odoo_connection_id` through unchecked
while `company_id` went through a `company()` guard; `update()` looped over the validated input
and assigned whatever it found, so a `PATCH` could move a board to another account; and
`index()` listed any shared board whose company was null, whatever connection it named.

*Resolution.* A `connection(mixed $given)` guard mirroring `company()`, derived from
`grantedConnectionIds()`; `update()`'s loop narrowed to `['name', 'name_ar', 'shared']` with an
explicit guarded assignment for the connection; `index()` narrowed so a shared board is listed
only when its company and connection are null or inside the reader's grant. Five tests in
`ScopeBoundaryTest`; three fail when the guards are reverted and the other two are controls that
the guards do not over-narrow.

### `sync-checkpoint-null-company-ignores-connection`

**How fresh this account's figures are was answered by another account's sync**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §4, §13 — connection isolation. §41 — grounding.

*Evidence.* A checkpoint records one step of one connection's read, and most steps carry no
company, so both readers of `sync_checkpoints` allow `company_id IS NULL` beside the company
filter. That branch is correct and it is also the hole: a null company matched every connection's
checkpoints. `StaleData` and `SyncStatusTool` both had the company half and not the connection
half; `Freshness::hasEverSynced()` has both, which is where the predicate was copied from.

*Resolution.* Both carry
`whereIn('odoo_connection_id', Company::query()->whereIn('id', …)->select('odoo_connection_id'))`
immediately before the null-company branch. Three tests in `ScopeBoundaryTest`: the detector
reports "No data has been synchronised yet" for an account that has never synced even while the
other account syncs on the hour, the tool answers `never_synced` in the same state, and a control
proves this account's own sync still answers. Two fail when the predicates are removed.

### `handset-company-payload-keys-never-matched-the-api`

**The handset read three company fields under names the API has never sent, which left the reporting-currency control unreachable**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §46 — the handset is the full business experience. §19 — reporting currency.

*Evidence.* `mobile/lib/models/records.dart` read `display_name`, `currency` and `color`;
`CompanySummaryResource` sends `name`, `odoo_name`, `currency_code`, `accent_color` and
`is_active`. Both payload paths — `/api/v1/companies` and `/api/v1/me` — go through
`Company.from`, so `currency` was null for every company, `filter_sheet.dart:92-95` built an
empty currency set and the `if (currencies.length > 1)` guard at :182 could never be true: the
whole currency row was dead code. Nothing looked broken, because `displayName` fell back to
`name` and the accent colour is decorative. Every test in `filter_sheet_test.dart` built
`Company` through its constructor, so the parse between the API and the control was exercised by
nothing — the control passed every test it had.

*Resolution.* The factory reads the keys the resource sends, with the display override as
`displayName` and Odoo's own name as `name`. Two tests in `mobile/test/filter_sheet_test.dart`
parse `CompanySummaryResource::toArray()` verbatim; both fail against the old key names.

### `record-views-name-neither-company-nor-connection`

**The 360° record views name neither the company nor the Odoo account a record came from**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §21–§24 name "source company" and "source connection" in words
(`MASTER_V3.md:407-408, 420-422, 431-432, 445-446`); §25 asks a product for its "selling
companies" (:458-459).

*Evidence.* `OrderController::present()` emits a bare `company_id` and no connection field
anywhere; the same shape at `InvoiceController.php:212`, `PaymentController.php:214`,
`ProductController.php:140`, `CustomerController.php:115/125/138` and
`SupplierController.php:88/101/115`. Neither client renders either: `OrderDetailPage.vue:56-63`
shows date, delivery, salesperson and the money columns, and a grep for company or connection
over the six Vue detail pages returns only `company_currency` money columns on two of them;
`mobile/lib/ui/screens/record_detail_screens.dart` the same. The data is there —
`Company::connection()` and `odoo_connection_id` on 28 tables — and
`logistics_screens.dart:466-477` is the one screen that disambiguates by company. The audit's
refuter corrected one part of the filing: `manage dashboards` and §25's wording are narrower than
first claimed, and the handset has one `RecordDetailScreen` serving every kind rather than six.

*Remaining action.* Add the source company and the source connection to the six detail payloads,
scoped so a connection the reader holds nothing in is never named, and render them on both
clients in both languages. `REQUIREMENTS.md:59-62` marks §21–§24 met and must say what is served.

*Resolution.* Closed, and wider than the remaining action asked for: eight payloads carry it, not
six. `RecordSourceResource::forRecord()` is called at `OrderController.php:170`,
`InvoiceController.php:176`, `PaymentController.php:186`, `ProductController.php:116`,
`DeliveryController.php:216` and `PurchaseOrderController.php:166`, and
`RecordSourceResource::forIdentity()` at `CustomerController.php:123` and
`SupplierController.php:96` — an identity has no single company to name, so its companies are
derived from the grant rather than from a column. It is on the *detail* payload and not in
`present()`, which the list shares, with the reason written beside it: a page of fifty rows does
not need fifty company lookups. The scoping the action asked for is in the resource itself —
`CompanySummaryResource.php:43-51` records that `RecordSourceResource` names an account only when
it is inside the reader's grant, and that `companies()` intersects with `grantedIds()`.

Both clients render it. The web reads `source.companies` and `source.connection` through
`recordSource.*` keys on all eight detail pages — `OrderDetailPage.vue:51-64` is the shape, and the
connection row is drawn only when `source.connection_matches_company` is false, so the common case
of one company in one account does not repeat itself. The handset draws the same rows from
`recordSourceRows()` at `record_detail_screens.dart:1068-1098`, reached at :592.

§25's part is `sellingCompanyRow()` at `record_detail_screens.dart:1109-1131`, fed by
`ProductController.php:156`'s `selling_companies`, which `RecordSourceResource::sellingCompanies()`
intersects with the grant. It keeps three answers apart that a single empty list would collapse:
withheld (`details.soldByWithheld`), none yet (`details.soldByNone`), and the names — all three in
both dictionaries, `strings.dart:1114-1116` in English and :3166-3168 in Arabic.

The tests that fail if it comes back: `tests/Feature/Navigation/RecordSourceTest.php` on the
server, `resources/js/pages/recordSource.test.mjs` on the web, and
`mobile/test/record_source_test.dart` on the handset, whose five §25 cases are the ones that keep
withheld and "none yet" apart. `docs/v3/REQUIREMENTS.md` now says what is served rather than
only that §21–§24 are met — its §22 row names the eight surfaces, and its §25 row the derivation
and the three states kept apart.
That file is another writer's and is cited by section rather than by line, because it was still
moving while this was written.

### `no-connection-selection-in-the-global-switcher`

**The scope switcher chooses companies and never an Odoo connection**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §7 (`MASTER_V3.md:153-171`) asks the active scope to name "one Odoo
connection", then an authorised company or an explicitly combined set.

*Evidence.* `ScopeSelection` stores and resolves company ids only; the web switcher and the
handset filter sheet offer companies and no connection. In practice a company determines its
connection, so no figure is wrong — which is why this is not filed as an isolation defect — but
a reader with companies in two accounts cannot say "this account" and has to pick its companies
one by one, and nothing on either surface says which account a selection belongs to.

*Remaining action.* Either offer the connection as a first-class step in both switchers, or
record the company-implies-connection reading as a deliberate interpretation of §7 in
`REQUIREMENTS.md` and `docs/v3/SCOPE_RESOLUTION.md`. Not disclosed anywhere today.

### `handset-panel-widgets-claim-web-only-for-screens-that-exist`

**The parity matrix calls handset panels unmapped for destinations the handset now has**

low · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V3 §54 — evidence, not assertion. §55 — no conflicting documents.

*Evidence.* `dashboards_screen.dart:702-708` lists panel sources with no handset destination,
and the parity matrix repeats that list, but several of those destinations were built later in
this branch and the list was not re-read.

*Remaining action.* Re-derive the unmapped list from `shell_screen.dart`'s destinations and
correct both the Dart fallback and `docs/v3/FEATURE_PARITY_MATRIX.md`.

*Resolution.* Closed. `WidgetKind::catalogue()` declares ten panel sources — read out of the
registry rather than off the page: `insights`, `targets`, `finance`, `finance.expenses`,
`analytics.forecast`, `analytics.abc`, `analytics.reorder`, `subscriptions.movement`,
`cash-flow.statement` and `admin.data-quality` — and `_panelScreen()` at
`dashboards_screen.dart:719-730` now maps all ten, in nine arms, because `finance` and
`finance.expenses` share one. Five of the ten used to fall through to `_ => null` and print
"This panel opens on the web" while the screen was on the phone the reader was holding:
Subscriptions, Cash flow, Concentration and Reorder each landed on the handset later in this
branch, and Data quality with the change that closed the row above. The fallback arm is kept, so
an eleventh source still says it has no screen rather than offering a dead button.

`docs/v3/FEATURE_PARITY_MATRIX.md:255-264` lists the same ten against their handset destinations,
and :266-272 states what was wrong rather than quietly restating the list.

The test that fails if it comes back is
`backend/tests/Feature/Dashboards/PanelParityTest.php`, which is new this cycle and reads
`_panelScreen()` out of `mobile/lib/ui/screens/dashboards_screen.dart` **as text**, comparing it
with `WidgetKind::catalogue()` in both directions: `every_panel_source_has_a_handset_screen` for a
source with no arm, and `the_handset_maps_nothing_the_registry_does_not_send` for an arm whose
source the registry no longer sends. It also checks the matrix's table against the registry, so
the page cannot drift from the code either, and
`an_unmapped_source_still_falls_through_rather_than_throwing` keeps the `_ => null` arm. The test
lives on the server because that is where the registry is: an eleventh panel source fails there,
rather than being discovered by a reader who followed a panel to a web page already on their
phone. `mobile/test/data_quality_test.dart` holds the other half by rendering all ten panels and
asserting each offers its screen — but its list of ten is copied by hand and the fixture it
fetches carries no `source` key, so it cannot notice a source the registry gains. It took both.

### `section-27-named-permissions-with-no-counterpart`

**Six of §27's named example permissions have no key in the catalogue, and gross and net profit share one**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V3 §27 (`MASTER_V3.md:506-512`) lists thirty-one example independent permissions,
among them "view tax reports", "view subscriptions", "use AI attachments", "use AI voice", "view
forecasts", "view simulations", and "view gross profit" and "view net profit" separately.

*Evidence.* `Permissions.php` holds 38 keys with two AI keys (`ai.use`, `ai.manage`) and no
`subscriptions.*`, `forecasts.*`, `simulations.*` or tax key; gross and net profit share
`finance.view_profit`. `routes/api.php:475-479` (attachments) and `:489-491` (voice) sit inside
the `permission:ai.use` group with no further gate. `docs/v3/PERMISSION_MATRIX.md` opens "every
permission the platform has" and names no §27 example that has no counterpart.
`REQUIREMENTS.md:70` marks §27 met. The refuter corrected one sub-claim: "manage dashboards" *is*
reasoned about, at `routes/api.php:165-169`, though only in a route comment.

*Remaining action.* Add the keys §27 names, gate the routes that correspond to them, and state in
`PERMISSION_MATRIX.md` which §27 examples are deliberately merged and why. §27 says "example", so
not every one needs a key — but a requirement marked met over a catalogue that silently omits six
of its examples is the thing §54 forbids.

*Resolution.* Closed on all three counts, and verified by reading the catalogue rather than the
claim. `Permissions::catalogue()` now holds **44** keys, up from 38, and the six §27 named that
had none are there: `dashboard.view_forecasts` (`Permissions.php:58`),
`sales.view_subscriptions` (:79), `finance.view_simulations` (:145), `finance.view_tax` (:165),
`ai.use_attachments` (:258) and `ai.use_voice` (:274). All six are declared as **refinements**
rather than as free-standing authorities — `Permissions::refinements()` at :311-321 maps each to
the key it refines, and `php artisan tinker` over `catalogue()` confirms six and only six keys
return non-null from `refines()`. The reasoning is at :299-303: "may see the subscription book"
has no meaning for a reader who may not see sales at all, so holding a refinement requires
holding its parent, enforced once in `User::grantedPermissionKeys()` rather than at each gate.

The routes are gated. `routes/api.php:232` stacks `dashboard.view_forecasts` on the group's
`dashboard.view`; :271 declares `sales.view_subscriptions` on the prefix, before `group()`;
:412-462 put `finance.view` and `finance.view_simulations` together on nine what-if routes;
:768-770 put `finance.view` and `finance.view_tax` on the tax settings and consistency routes;
and :512 and :534 stack `ai.use_attachments` and `ai.use_voice` on the AI group's `ai.use`. Each
carries the §27 phrase it answers in the comment above it, so the gate and the requirement can be
read together.

`docs/v3/PERMISSION_MATRIX.md` §3 (:240-269) is the third part, and it does the arithmetic rather
than asserting completeness: twenty-three of §27's thirty-one examples have a key of their own,
two pairs share a key between them, and four capabilities have no key at all and are covered by
the key the figures behind them already sit behind — twenty-three plus four plus four is
thirty-one. The eight that do not have a key to themselves take six rows, each with the reading
written out, including the one row (`view payments`) that admits it rests on a judgement about
the same figures rather than on a structural argument and names itself as the candidate to split
first. "manage dashboards" is no longer reasoned about only in a route comment.

What this row does **not** close, and what is filed separately rather than folded in here: neither
client knows the six keys — see `neither-client-knows-the-six-narrowed-keys` — and the permission
centre offers a refinement as an ordinary row with no sign it needs its parent — see
`permission-centre-does-not-surface-refinements`. Both are open. The catalogue, the routes and the
matrix are what §27 asked for and are what this row was about; the screens are a separate claim and
are counted as separate rows, not as a footnote to a closure.

### `business-profile-terminology-is-served-and-read-by-nobody`

**Each business profile defines its own terminology, the API sends it, and no client reads it**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §15 (`MASTER_V3.md:321-325`) lists "applicable business terminology" among what
a profile defines, and says "The profile changes presentation and feature availability."

*Evidence.* `BusinessProfile::describe()` emits `terminology` and `terminology_ar`, which
`AnalyticsController.php:97` attaches to every metrics response, and the per-activity tables are
real (`ActivityRegistry.php:147-148` retail Sale/Shopper, :217-218 SaaS Subscription/Subscriber,
and three more — the two citations read :202-203 and :234-235 when this was filed, and both now
land on a different profile, which is why the rest of this entry cites `BUSINESS_PROFILES.md` by
section). A repo-wide grep for `terminology` outside `vendor` returned seven files, none of
them under `backend/resources/js` or `mobile/lib`, and none under `backend/app/Domain/Ai` — so it
did not reach the model either. `docs/v3/BUSINESS_PROFILES.md` listed what is not built and did
not list this. `REQUIREMENTS.md:48` marks §15 met.

*Remaining action.* Read the terminology on both clients for the labels it names, or move it to
the "what is not built" list and correct §15's status. A served field that nothing reads is the
cheapest kind of overclaim to make and the easiest to miss.

*Resolution.* Closed on both clients. `backend/resources/js/stores/terminology.js` and
`mobile/lib/state/terminology.dart` resolve a term key against the served tables and fall back to
the dictionary word, and the same grep now returns 29 files — eighteen under
`backend/resources/js` and five under `mobile/lib`. `docs/v3/BUSINESS_PROFILES.md` §8 derives the
coverage rather than asserting it: thirteen labels substituted, five left at the default with the
plural reason written out, twelve reached only through a key built at run time, and one held out
of the scan by name. Two of those twelve — the order and the product search-result groups — are
mapped back to a term key before they become dictionary keys; the third, `search.groups.customer`,
deliberately is not, because a heading that counts customers would take a singular registry word
("Shopper", "Subscriber") over a plural label. The mapping is written out in full at
`SearchBox.vue:32` as `{ order: 'orders', product: 'products' }`, and it has two entries rather
than three for the same reason the four plural rows above it keep the default.
`backend/resources/js/pages/terminologyCoverage.test.mjs` re-derives all three tables from the
tree and fails when a call site loses its wrapper, and `mobile/test/terminology_test.dart` holds
the handset half. The store is cleared on sign-out and on an expired session, and the profile is
fetched for the companies actually selected rather than for the whole grant — both of which were
their own defects, found by the verifier on this strand and closed with it.

Two parts of the original evidence are deliberately *not* closed, and are stated rather than
quietly dropped. The AI layer still does not see the terminology: nothing under
`backend/app/Domain/Ai` reads it, so an answer about a SaaS install's recurring book still says
"orders" where the screens say "subscriptions". It is a wording difference in prose and not a
wrong figure — every number in an answer comes from a tool, and a metric's own label comes from
the server dictionary, which §29 makes the single source of truth — but it is a surface §15's
"changes presentation" fairly covers, and it is listed as a remaining limitation in the owner
report rather than counted as met. The second is the plural: Arabic needs six forms of a noun and
the registry declares one, so counted nouns and the four plural labels keep the default until a
plural key exists. `terminologyCoverage.test.mjs` asserts the registry still has no plural
`customers`, so the day one arrives both this entry and §8 are reopened by a failing test.

*State: `open (partial)`.* This row is **partly closed**, and the state column says so rather than
rounding it to one word. The register has no `partial` state, so it is counted with the open ones,
which is the direction to round in: a row marked closed is a row nobody re-reads. What is closed is
the clients reading the served terminology, re-derived this cycle and holding — the grep returns
29 files, eighteen under `backend/resources/js` and five under `mobile/lib`, and both halves have a
test. What remains open is exactly two things, named precisely so neither is mistaken for the other:

1. **The AI layer does not apply the terminology.** `grep -rn terminology backend/app/Domain/Ai`
   returns nothing, so a retail install whose screens say "عمليات البيع" is answered in prose that
   says "orders". Every figure in an answer still comes from a tool and every metric label still
   comes from the server dictionary that §29 makes the single source of truth, so this is a wording
   difference and not a wrong number — but §15's "changes presentation" fairly covers prose the
   assistant writes, and it is a surface, not a footnote.
2. **Arabic plurals keep the default word.** `ActivityRegistry.php:147-148` declares retail's
   `customer` as "Shopper" / "المتسوّق" and declares no `customers`, so every counted noun and the
   four plural labels fall back to the dictionary. Arabic needs six forms of a noun and the registry
   declares one; inventing the plural here would put a guess in front of an owner.
   `terminologyCoverage.test.mjs:277` asserts `TERM_KEYS` still excludes `customers`, so the day a
   plural key arrives this entry and `BUSINESS_PROFILES.md` §8 are both reopened by a failing test
   rather than by somebody remembering.

Neither is a gap the closed half introduced, and neither is closed by it. The row stays standing
until both are, and the two sentences above are what has to become false for it to close.

### `data-quality-web-only-is-justified-against-a-rule-46-does-not-contain`

**Data Quality is counted among the web-only screens §46 permits, and §46 names it explicitly as one to improve**

medium · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V3 §46 (`MASTER_V3.md:897-900`) names Data Quality in its improve list, and
:907-908 limits the exception to "Sensitive administration such as credential management may
remain web-only."

*Evidence.* `FEATURE_PARITY_MATRIX.md:133` lists Data quality among fourteen web-only screens and
:140-142 asserts "Thirteen of the fourteen are administration in the sense §46 means", naming
Thresholds as the single exception — so the one web-only screen §46 names by name is counted
inside the permitted thirteen. `REQUIREMENTS.md:104` therefore lists one §46 gap where there are
two, and `FINAL_OWNER_REPORT_AR.md:99` records the Data Quality Centre as implemented and tested
with no handset caveat. The refuter narrowed the filing: the web-only status itself is stated at
:133 with a reason; what is wrong is the classification sentence at :140 and the gap count.

*Remaining action.* Give the handset a Data Quality destination, or correct the three documents
to count it as a §46 gap. Reconciliation, by contrast, is genuinely absent from §46's list and
needs no change.

*Resolution.* Closed by the first limb rather than the second: the handset has the destination, so
there was nothing left to count as a gap. `mobile/lib/ui/screens/data_quality_screen.dart` exists,
and `shell_screen.dart:386-387` reaches it from the More sheet's Tools group gated on
`admin.view_sync_health` — which is what the server gates `GET /admin/data-quality` on and what the
web router gates the page on, so the entry is offered to exactly the readers the server would
serve.

`docs/v3/FEATURE_PARITY_MATRIX.md` now counts it correctly. :123 says thirteen web-only screens
where it said fourteen, Data quality is no longer among the rows at :127-139, and the
classification sentence at :141 reads "Twelve of the thirteen" with **Thresholds** as the single
named exception — the sentence that was wrong. :172-180 states the error in its own words instead
of quietly restating the list: §46's improve list names Data quality between Dashboard Builder and
AI Chat, the reason given for its web-only status was a claim about the web's layout rather than
about the screen's nature, and reading it writes nothing, starts nothing and contacts Odoo not at
all.

The two documents the original evidence also named are now consistent with the tree, and by the
code moving rather than by the prose being edited: `docs/v3/REQUIREMENTS.md`'s §46 row now states
that Data quality is no longer a §46 gap and names the screen and its gate, leaving inventory
threshold editing as the only one — and one is now the right number; and
`FINAL_OWNER_REPORT_AR.md`'s §30 row records the Data Quality Centre as implemented and tested,
which is true on both clients. Neither is this writer's file, neither was touched, and both are
cited by section rather than by line because both were still moving while this was written.

The test that fails if it comes back is `mobile/test/data_quality_test.dart`'s
`is a destination of its own under Tools` — and, for the gate, `is absent for a reader the server
would refuse`, which is the assertion filed separately as
`handset-navigation-absences-asserted-before-the-row-was-built`: it passed with the permission
removed until this cycle, so the sentence above earns its evidence only since the scroll was added.

### `metric-unavailable-details-are-english-only`

**An unavailable metric's Arabic sentence ends in an English clause at about seventy-nine call sites**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V3 §43, §44 — Arabic is the default locale, not a translation layer.

*Evidence.* `Unavailable::describe()` appended the English `detail` to both the English and the
Arabic sentence, so an Arabic reader saw a correct Arabic reason followed by an English clause.
`Metric::unavailable()` now takes `detailAr` and `describe()` prefers it, which fixes the
sentence wherever a caller supplies one — and the subscription-source reasons do. About
seventy-nine other call sites still pass an English detail only.

*Remaining action.* Supply `detailAr` at the remaining call sites. The fallback is deliberate and
visible: losing the cause entirely is worse than one clause in the wrong language, and the
docblock says so.

### `dashboard-store-silently-ignores-shared`

**Creating a dashboard with `shared: true` creates a private one and says nothing**

low · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V3 §35 — the dashboard builder. §54 — report real limitations.

*Evidence.* `DashboardBuilderController::store()` does not read `shared`; only `update()` does.
Found while writing the sharing tests in `ScopeBoundaryTest`: two tests posted a board with
`shared: true`, and one of them passed for the wrong reason because the board it was asserting
about had been created private. Both now create and then `PATCH`, and assert the board really is
shared before proceeding.

*Remaining action.* Either accept `shared` in `store()` or reject it in validation. Silently
dropping a field a client sent is the failure mode the test tripped over.

### `allowed-hosts-declared-but-not-passed-to-the-containers`

**`ODOO_ALLOWED_HOSTS` was added to the production environment example and to no container**

high · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §12 — do not remove the SSRF defences. §56 — never fabricate a green CI result.

*Evidence.* Closing `live-odoo-host-in-runtime-defaults` removed the hard-coded host from
`backend/config/odoo.php`, so `ODOO_ALLOWED_HOSTS` became the only source of the SSRF allowlist
and was added to `infrastructure/.env.prod.example:58`. It was not added to
`infrastructure/docker-compose.prod.yml`'s shared environment block, so the three application
services — `php`, `worker`, `scheduler` — would have started with an empty allowlist and refused
every Odoo host, including their own. **CI caught this**, at `a692e24`: the deployment job checks
that every variable the example declares reaches all three services, and failed with three
errors. It is recorded here rather than quietly amended because the branch's own claim at the
time was that the host removal was complete, and it was not.

*Resolution.* `ODOO_ALLOWED_HOSTS: ${ODOO_ALLOWED_HOSTS}` in the shared `x-env` block, with a
comment saying why there is no longer a default to fall back on. Verified by running the CI
step's own commands locally — `docker compose … --profile ai config --format json` and the same
`jq` loop over all 27 non-gateway variables — which now reports nothing missing.

### `report-definition-read-the-stored-grant-past-the-refinement-rule`

**A report definition asked the grant as stored, so a refinement without its parent opened seven reports `hasPermission()` refuses**

high · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V3 §27 (`MASTER_V3.md:506-512`) — granular permissions that deny unless
authorised. §54 — evidence, not assertion: a gate that is reasoned about in a comment and not
enforced in the code is the thing the section forbids.

*Evidence.* Closing `section-27-named-permissions-with-no-counterpart` introduced six
refinements, each of which requires its parent, and put that rule in one place —
`User::grantedPermissionKeys()`. The rule is only as good as the number of gates that ask it.
`ReportDefinition::permits()` asked `permissionKeys()`, the grant **as stored**, so a reader
holding `finance.view_tax` without `finance.view` was served the four records-kind definitions
gated on it — `untaxed_sales`, `tax_documents`, `tax_reconciliation` and `tax_settings_review` —
and a reader holding `sales.view_subscriptions` without `sales.view` the three on that side, which
is the seven the heading counts and the seven the regression test's reader, holding both keys,
would have opened. The ten analysis-kind tax definitions and the one analysis-kind subscription
definition were refused even then, because `permits()` asks an analysis report for at least one
readable figure and `MetricRegistry::readableBy()` asks `hasPermission()` for each
(`app/Domain/Intelligence/MetricRegistry.php:151`) — which is why the escape was exactly the
records kind and not all eighteen of the two families. The narrow key, added to restrict, became
an escape. The combination is reachable: no system role grants a child without its parent, but a
per-person override may revoke the parent and leave the child, which is what the regression test
builds. A route could not have caught this class. A route stacks two middlewares and does; a
definition that reads one key in process cannot, which is why the fix belongs in the set and not
at the gate. The same category error reached `ReportDefinition::columnsFor()`, which decides which
columns a reader is shown inside a report they may open.

*Resolution.* Closed. Every gate reads the effective set. `User::grantedPermissionKeys()`
(`app/Models/User.php:140-155`) filters the stored grant down to keys whose parent, per
`Permissions::refines()`, is also held, memoised with `once()` and skipped entirely for the
owner, who holds everything by construction. `hasPermission()` at :158-161 reads it, and so do
`ReportDefinition::permits()` (:262-273) and `columnsFor()` (:229), `Escalation::beyond()`
(`Escalation.php:36`), `ReadScope::for()` (`Ai/Chat/ReadScope.php:72`), `UserAdminController`'s
grantable list (:84), `LoginController`'s token abilities (:156), `KpiDefinitionController` (:26)
and `UserResource` (:59). `grep -rn 'refines(' app/` returns `grantedPermissionKeys()` as its
only caller, which is the point: one filtered list, computed once, rather than the rule restated
at each gate.

Three readers of `permissionKeys()` are left deliberately, each with a comment saying why —
`QualityCache.php:109`, `KpiService.php:332` and `InsightCache.php:209`. A cache key is not a
gate: it must vary with everything the grant could change, and narrowing it would make two
readers with different grants share an entry. The distinction is written out at
`User.php:125-134`, which also records the escape this row is about, so the next person to add a
gate reads what went wrong before choosing which method to call.

*The test that fails if it comes back.*
`tests/Feature/Access/NarrowedGrantTest::a_refinement_without_its_parent_opens_no_report` (:183)
builds a reader holding `reports.view`, `finance.view_tax` and `sales.view_subscriptions` and
neither parent, then asserts the two halves that must stay apart: `finance.view_tax` **is** in
`permissionKeys()` and is reported as held, and is **not** in `grantedPermissionKeys()`, and
`hasPermission()` is false — the keys the record carries and the keys that open something are
allowed to differ, and only the second may be asked.
`tests/Architecture/RegisterGateConsistencyTest::no_report_is_gated_more_strictly_than_the_metrics_it_is_made_of`
(:123) is the structural arm added with it, and the test's other two rules were changed in the
same cycle to assert implication rather than equality, which is what a refinement makes of the
relation between a report's gate and its metrics'.

What this row does **not** cover, and what is filed separately: the administration screens
deliberately read the grant as stored, and one of them reports it as the answer to "may this
reader do X" — see `permission-centre-does-not-surface-refinements`, which is the same category
error on the preview rather than on a gate, and is **open**.

### `projection-reports-needed-a-second-key-no-refinement-could-supply`

**Two reports project figures the reader may see onto dates that have not happened, and sat on the subject's key alone**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §27's "view forecasts" and "view simulations", which `dashboard.view_forecasts`
and `finance.view_simulations` answer. §54 — a gate that the endpoint applies and the report does
not is a limitation, not a design.

*Evidence.* Almost every report definition needs one key, because the figures and the act of
reading them are the same permission. §27's forecast and simulation keys broke that: they gate a
*kind of statement* rather than a subject — `dashboard.view_forecasts` is "may be told about dates
that have not happened" — and the figures being projected still need their own key. A route can
stack two middlewares and does, at `routes/api.php:232` and :412-462. A definition carried one
`permission` and could not, so `demand_forecast` sat on `sales.view` alone and `scenario_comparison`
on `finance.view` alone: a reader refused the forecast endpoint read the same projection out of the
Reports Centre, and no refinement could close it, because the second key refines `dashboard.view`
and `finance.view` and not the report's own `sales.view`.

*Resolution.* Closed. `ReportDefinition` gained `$alsoRequires`
(`app/Domain/Reporting/Definition/ReportDefinition.php:114`), checked in `permits()` at :268 —
a second key the reader must hold as well, deliberately **one** key and not a list, with the
reason at :100-112: two is what the requirement produced, and a list invites a definition to
accumulate gates nobody can reason about. `ReportCatalogue.php:1422` gives `demand_forecast`
`dashboard.view_forecasts` and :1483 gives `scenario_comparison` `finance.view_simulations`. The
value is published on the definition as `also_requires` (:300), so a client can say which key is
missing rather than only that something is.

`cash_flow_forecast` carries none, on purpose, and the reasoning is recorded rather than left as
an omission: §35's statement walks today's balance through what is already owed, the engine
withholds each component on its own key, and `/cash-flow` is on `finance.view` with that
reasoning beside it. A second key there would gate an arithmetic over figures that are each
already gated.

*The test that fails if it comes back.*
`tests/Feature/Access/NarrowedGrantTest::a_projection_report_needs_the_key_its_endpoint_needs`
(:256) names both definitions and both keys in a table, asserts each still declares its
`alsoRequires`, and then builds a reader holding `reports.view` and the subject key alone and
asserts `permits()` is false — "'{id}' opens on '{subject}' alone, so the key its endpoint asks
for gates nothing." It names `cash_flow_forecast` in its docblock as the one that deliberately
does not, so a later reader does not add a third by symmetry.

### `customer-payments-flag-named-a-key-its-list-was-not-filled-behind`

**The customer profile's `payments_unavailable_reason` asked one key while the list it describes was filled behind another**

low · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V3 §21 — Customer 360. §27 — a withheld figure is named as withheld, not drawn as
absent.

*Evidence.* `CustomerController`'s profile payload set `payments_unavailable_reason` from
`finance.view_receivables`, while `CustomerDirectory::recentDocuments()` fills the `payments`
list itself behind `finance.view` (`app/Domain/Analytics/Kpi/CustomerDirectory.php:762`). The two disagreed in **both** directions, which is what makes
this a defect rather than a stricter gate: a reader with `finance.view` alone was handed the
receipts together with a flag saying they had been withheld, and a reader with
`finance.view_receivables` but not `finance.view` was handed an empty list with no reason at all
— which reads as "this customer has no payments" rather than "these are not shown to you", and is
the failure §27 is about. The stricter key also protected nothing: the `payments` report
publishes every one of these rows, for every customer at once, on `finance.view`, so withholding
one customer's receipts from a reader who can already list them was a flag and not a boundary.

*Resolution.* Closed. `CustomerController.php:170-172` reads `Permissions::FINANCE_VIEW`, the
same key the list is filled behind, with the two-directional failure written out at :158-169 so
the next person to tighten it reads why the stricter key was wrong. One key, read from the same
place.

*The test that fails if it comes back.*
`tests/Feature/Analytics/CustomerDirectoryTest.php` asserts the flag against the list in both
directions — :163 and :231 for the refused reader, who gets `not_permitted` and an empty list
together, and :185 for the permitted one, whose flag is null beside rows that are actually there.
A flag that disagreed with its list would fail one of the two whichever way it drifted.

### `handset-navigation-absences-asserted-before-the-row-was-built`

**Two handset tests asserted a navigation entry was absent for an unauthorised reader, and passed with the permission removed**

medium · CONFIRMED · UNVERIFIED · fixable here: yes

*Requirement.* V3 §54 — evidence, not assertion. §56 — never fabricate a green result. §27 —
hiding a menu is not authorisation, which cuts both ways: an entry offered to a reader the server
would refuse is a 403 dressed as a feature, and the test that was supposed to catch it was the
only thing standing between the two.

*Evidence.* The More sheet is a lazily built list. An absence asserted before the sheet has been
scrolled to where the row would be matches nothing whatever the gate says, because the row is not
in the widget tree yet — so `findsNothing` passed on an entry with no permission on it at all,
which is a test that cannot fail. Two tests had it. In `mobile/test/navigation_test.dart` the
Assistant assertion sat with three others from the first group, which the sheet builds without
scrolling; the hole was **measured**, not reasoned about — replacing each destination's permission
with `null` in turn made Orders and Suppliers fail as they should, while Assistant stayed green.
The handset data-quality gate test had the same hole, and it was the one that mattered: the Data
quality destination was added this cycle, so its gate assertion was new and vacuous from the day
it was written.

*Resolution.* Closed on both, by scrolling to the row's neighbours so the place the row would
occupy exists and its absence is a decision rather than a lazy list.
`mobile/test/navigation_test.dart:292-299` scrolls to `Settings`, the last row of the Tools
group, forcing every row between into the tree, then asserts `How figures work` is present — with
`reason: 'the Tools group was not built'`, so a future regression in the scroll reports itself as
that rather than as a mysterious absence — before asserting Assistant is not.
`mobile/test/data_quality_test.dart:688-716` does the same for Data quality, which sits between
`How figures work` and `Settings`: it scrolls to each neighbour in turn, asserts both are present,
and only then asserts Data quality is not. Both were re-measured with the permission removed and
both now fail.

*The test that fails if it comes back* is the pair itself, and the thing that makes them
non-vacuous is the positive assertion beside each negative one: `expect(inSheet('Settings'),
findsOneWidget, reason: 'the row after Data quality is built')`. An absence asserted next to a
presence cannot pass on an unbuilt list. The reasoning is recorded in the tests' own comments
(`navigation_test.dart:281-291`, `data_quality_test.dart:694-699`) rather than only here, because
the next person to add a More-sheet entry will read the test and not this register.

### `flutter-plural-count-unisolated-and-ungrouped-in-arabic`

**A counted label put a raw integer into an Arabic sentence, at about seventy call sites**

low · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V3 §43 and §44 — Arabic is the default locale, not a translation layer.
`docs/DESIGN_SYSTEM.md`'s house rule on bidirectional isolates, which the web client and the
handset's `isolated()` call sites already followed.

*Evidence.* `Strings.plural()` chose the Arabic shape from the integer and then interpolated the
integer itself. Two things were wrong with that and only in Arabic. The digits run left to right
inside a right-to-left line, so the character beside them — a minus, a percent, a bracket — is
resolved against the sentence and not against the number, which is how a count ends up at the
wrong end of its own label. And the count was not grouped, so a four-figure count read `1441` on
the handset where the web client had read `1,234` all along. The fix had to be central: the
alternative was seventy-odd call sites each remembering to format and isolate, which is the
arrangement that produces the one that forgot.

*Resolution.* Closed centrally, in one method.
`mobile/lib/l10n/strings.dart:67-85` groups the count once with `Formats(...).count()` and wraps
it in U+2068/U+2069 **in Arabic only** (`_isolate()`, :38), for the 73 `.plural(` call sites
`grep -rno '\.plural(' lib/ | wc -l` finds. Three decisions are recorded at :48-64 rather than
left to be rediscovered: the isolate is Arabic-only, because a left-to-right number in a
left-to-right sentence needs no pinning and two invisible code points in every English count
would reach exported text and every assertion; grouping applies to both, because four figures
read as `1,234` in either language; and the *category* is still chosen from the integer, so
wrapping changes which of the five Arabic shapes the sentence takes not at all. An explicit `n`
in `args` still wins, because it is spread last, so a caller that has already formatted its own
count keeps it.

*The test that fails if it comes back.* `mobile/test/widget_test.dart`'s `Strings.plural` group
(:23-62) pins all three properties against one key. `Arabic uses the broken plural for three to
ten, and only there` asserts the isolates are present on 7, 103, 441, 11 and 0 and that 1441
reads `\u20681,441\u2069`, so losing either the isolate or the grouping fails it; `English has one form
and a plural` asserts 1441 reads `1,441 results` with **no** isolate, so adding one to English
fails too; and `a formatted count replaces the plain one without changing the form` holds the
explicit-`n` escape. The form assertions on 7 and 11 are what keep the isolate from changing the
category: 7 still takes the broken plural and 11 still does not.

### `quality-centre-contradicted-itself-on-how-many-conditions-ran`

**The Data Quality Centre said "24 of 24 conditions evaluated" over "2 of 24 could not be evaluated"**

medium · CONFIRMED · MISMARKED · fixable here: yes

*Requirement.* V3 §30 — no quality percentage; publish every condition, its state, and how many
could not be evaluated. §55 — no conflicting documents, which a screen that contradicts itself in
two adjacent sentences is the smallest case of.

*Evidence.* `QualityCenter::howThisWasMeasured()` built its unknown-coverage sentence from the
count of unsettled **findings**, while the sentence above it counted **conditions**. They are
different numbers on purpose: one condition can report several rows it could not settle. So a run
in which all 24 conditions ran and one of them returned three unsettled rows printed "24 of 24
conditions ran" directly above "3 of the 24 conditions that ran could not reach a verdict" — two
sentences sharing a denominator and a noun and disagreeing about the figure, on the one screen in
the product whose entire point is that it publishes what it does not know. `DataQualityTool` and
the `DataQualityIssues` insight detector read the same report and repeated the same category
error, so the contradiction reached an AI answer and an insight card as well as the page.

*Resolution.* Closed. `QualityCenter::howThisWasMeasured()`
(`app/Domain/Quality/QualityCenter.php:236-267`) takes `$unknownConditions` and
`$unknownFindings` as separate parameters and publishes both — `conditions_unknown` and
`findings_unknown` — and builds the sentence from the first, with the reason stated at :232-235:
"the sentence this builds says 'of the conditions that ran', so it must be given the first, or an
owner reads '3 of 24 conditions' off a screen where 24 ran and one failed." A run in which every
condition reached a verdict says so in words rather than printing a nought.
`DataQualityTool.php:248` and `Insights/Detectors/DataQualityIssues.php:136-138` now read
`methodology.conditions_unknown`, each with a one-line comment distinguishing it from
`counts.unknowns`, which counts findings. The label is "{run} of {total} conditions ran" on both
clients — `resources/js/i18n/en.js:2543` and `ar.js:2673`, drawn at
`DataQualityPage.vue:146`, and `mobile/lib/l10n/strings.dart:1935` — so the noun is the same word
on both surfaces as well as in both sentences.

*The test that fails if it comes back.*
`tests/Feature/Quality/DataQualityCenterTest::the_sentence_about_unknowns_counts_conditions_and_not_the_rows_they_could_not_settle`
(:86) runs one condition that returns three unsettled rows and asserts the split directly:
`counts.unknowns` is 3, `findings_unknown` is 3, `conditions_unknown` is 1, `checks_run` is 1,
the English sentence contains "1 of the 1 conditions that ran" and does **not** contain "3 of",
and the Arabic sentence contains "تعذّر على 1 من 1". The `assertStringNotContainsString('3 of')` arm is the one
that fails if the figure reverts to findings. `a_run_in_which_every_condition_reached_a_verdict_says_so_rather_than_counting`
(:104) holds the zero case in both languages.

### `neither-client-knows-the-six-narrowed-keys`

**Four routes and two assistant controls are gated on the parent key on both clients, so a reader is offered a control the server then refuses**

medium · CONFIRMED · PARTIAL · fixable here: yes

*Requirement.* V3 §27 (`MASTER_V3.md:506-512`) — granular permissions that deny unless
authorised, and §27's own rule that hiding a menu is not authorisation, whose converse is that
offering a control the server will refuse is not a feature. §54 — report the real limitation.

*Evidence.* Closing `section-27-named-permissions-with-no-counterpart` added six keys and gated
the routes. Neither client learned them: `grep -rn 'use_attachments\|use_voice\|view_subscriptions\|view_forecasts\|view_simulations\|finance.view_tax'` over
`backend/resources/js` and over `mobile/lib` returns **nothing**. So `router.js:35-39` gates
`/outlook` on `dashboard.view`, :65-69 gates `/subscriptions` on `sales.view`, :88-93 gates
`/what-if` on `finance.view`, and :159 gates `/admin/tax` on `admin.manage_settings` — while the
server asks `dashboard.view_forecasts`, `sales.view_subscriptions`, `finance.view_simulations`
and `finance.view_tax` on top of or instead of those. `SideNav.vue:92` repeats the tax reading in
the rail, `mobile/lib/ui/screens/shell_screen.dart` gates the same destinations on the parent
keys, and `AssistantPage.vue:143-148` offers the microphone on the gateway's `limits.voice.input`
with no reading of `ai.use_voice` at all; the attachment control is the same shape. The boundary
holds — the server refuses, and the isolation tests say so — so no figure reaches anybody who may
not read it. What is wrong is the screen: a reader without `ai.use_voice` is shown the microphone
and then refused by the server, and a reader without `finance.view_tax` is offered a tax page that
404s. **`admin/PermissionCenterPage.vue` is the sharper case**, because it is the screen whose
subject is the keys themselves.

*Remaining action.* Teach both clients the six keys: `meta.permission` in `router.js` for the
four routes, the matching entries in `SideNav.vue` and `shell_screen.dart`, and a permission
reading beside the gateway's capability reading on the assistant's attach and microphone
controls, so the two reasons a control is absent stay distinguishable — "your gateway has no
transcription model" and "you may not use voice" are different sentences and the composer already
says the first. The route gates are not the authorisation and must not be presented as if they
were; this is about what is offered, and the test for it belongs on the client. Left **open**: the
server-side work that closed the parent row does not close this, and marking it closed because the
keys exist is exactly the mistake the parent row's own evidence described.

### `permission-centre-does-not-surface-refinements`

**The effective-permission preview reports a refinement held without its parent as effective, which is the opposite of what the application answers**

medium · CONFIRMED · MISSING · fixable here: yes

*Requirement.* V3 §28 — "preview effective permissions" and "identify conflicting or inherited
grants", which the class's own docblock quotes at `EffectivePermissions.php:14-17` along with the
sentence that says why: *"Test effective permissions."* §54 — report the real limitation.

*Evidence.* This is worse than the row's first wording, which said only that a refinement is drawn
as an ordinary row. It is drawn as an ordinary row **and given the wrong answer**.
`EffectivePermissions.php:73` computes `$effective = $user->is_owner || ($override ?? $role)` — the
stored grant, role then override, with no reading of `Permissions::refines()`. So an owner who
grants `finance.view_tax` to a reader holding no `finance.view` is shown a row whose `effective`
column reads **true**, on the one screen in the product whose purpose is to answer that question,
while `hasPermission()` returns **false** and the reader sees no tax reports. The grant is real on
the record and inert in effect, and the preview reports the record.

Nothing publishes the dependency either: `grep -rn 'refines(' app/` returns
`User::grantedPermissionKeys()` as its only caller, `grep -rn 'refinements()\|refines(' app/Http/`
returns nothing at all, so the served catalogue carries no parent for any key, and
`resources/js/pages/admin/PermissionCenterPage.vue` has no notion of one — a grep for `refine`,
`refinement` or `parent` over the page returns nothing. The class's docblock at :34-36 says
`EffectivePermissionTest` "checks every key against `hasPermission()`", and
`every_row_agrees_with_the_answer_the_application_would_give` (:94) does exactly that — but it
builds its case out of `sales.view` and `finance.view_profit`, neither of which refines anything,
so the one combination that breaks the agreement is the one combination the test never makes.
That is why this survived the cycle that introduced it: the guard exists and is sound, and the
fixture is what is narrow.

*Remaining action.* Two things, and the first is the one that matters: read the refinement rule in
`EffectivePermissions` so the `effective` column answers what the application answers — the same
correction `ReportDefinition::permits()` needed, on the screen that reports it rather than on a
gate. Then publish the parent with the catalogue and draw the dependency in the permission centre:
either indent the refinement under its parent, as `PERMISSION_MATRIX.md:55` already does in prose
with `child` ↳ `parent`, or refuse the grant with a message naming the key that has to come first.
Showing it, reporting it as effective, and letting it do nothing is the one combination that should
be ruled out. Extend `every_row_agrees_with_the_answer_the_application_would_give` to grant a
refinement and revoke its parent, which would fail today — that is the test this row should close
against. Left **open**; nothing in this cycle touched it, and the row is filed against this branch's
own change rather than against anything older.
