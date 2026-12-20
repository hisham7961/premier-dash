# The rule engine, and the versioning of the texts it rests on

Required by `docs/specifications/MASTER_V4.md` §34. It covers the grammar an approved rule is
written in, the interpreter that runs it, what a rule may say follows when it holds, and the chain
from a figure a reader sees back to the words of a law somebody accepted.

It describes what exists **now**, at M2a. The registry service and the HTTP surface over these
tables are M2b and are named here as planned, not as built.

---

## 1. The sentence this whole design answers to

§6:

> Approved rules must use a restricted, validated declarative DSL or equivalent typed structured
> rule representation; no arbitrary code, SQL, eval or model-generated executable scripts.

That rules out every design in which the rule is a string somebody later runs — an expression
evaluator, a sandboxed script, a stored SQL predicate, a template. What is left is a tree of typed
nodes, each of which a validator recognises or refuses, and an interpreter that can only do what the
node names.

The practical reason it matters is §7's other permission:

> AI may propose rules, parse texts, flag ambiguities and draft analyses.

A model may write a rule. That is only safe because a proposal is **data in a known shape** rather
than code: the worst a malformed or malicious proposal can do is fail validation, and the worst a
*valid* one can do is be wrong about the law — which is what review and the citation requirement are
for, and which no amount of sandboxing would have addressed.

---

## 2. The grammar

`App\Domain\Legal\Rules\RuleExpression`. One node is one array with exactly one operator key.

```
['all'     => [node, ...]]     every child holds
['any'     => [node, ...]]     at least one child holds
['not'     => node]            the child does not hold
['always'  => true]            holds unconditionally in this jurisdiction
['compare' => ['input' => name, 'op' => '>=', 'value' => '375000']]
['in'      => ['input' => name, 'values' => [v, ...]]]
['known'   => ['input' => name]]
```

Comparisons are `=`, `!=`, `<`, `<=`, `>`, `>=`. Nothing else. There is no `like`, no regular
expression, no arithmetic.

### What is deliberately absent, and why

**Arithmetic.** A threshold comparison is `compare`; a *computed* threshold — "revenue less exempt
supplies" — is a question about the evidence, and belongs in the typed input that supplies it, where
it can be derived from recorded figures with exact decimals and explained. Putting arithmetic in the
rule would make the rule the place where a number is invented, and §35 forbids presenting a figure
this platform cannot evidence.

**Pattern matching.** A pattern match against a legal value is a taxonomy question pretending to be
a string question. The answer belongs in a declared vocabulary that somebody reviewed, not in a
regular expression nobody can audit.

**Two operator keys in one node.** An interpreter would have to guess which one was meant, and a
rule that has to be guessed at is not a rule a figure may be computed from. `not_one_operator`.

**`['always' => false]`.** A rule that never applies is a rule nobody should have written, rather
than a rule to evaluate. Refused rather than honoured.

**An empty `all` or `any`.** Vacuously true and vacuously false respectively — both answers nobody
wrote on purpose.

### Bounds

`MAX_DEPTH = 12`, `MAX_NODES = 200`. A grammar with no limit is a denial-of-service vector the
moment a rule can be proposed by a model or imported from a file. Both are checked at validation
rather than at evaluation, so that **a rule which validates is safe to run**.

### The digest

`RuleExpression::digest()` canonicalises by sorting object keys recursively and hashes with
SHA-256. §4 makes a change invalidate an approval; the digest is what makes that mechanical. Key
order is not content — a reviewer approved a tree, not an encoding, and asking them to re-approve a
reordering would teach them to re-approve without reading. Child order **is** content: an `all` read
top to bottom is a different document when reordered.

---

## 3. The typed evidence

`App\Domain\Legal\Rules\RuleInputs`. §7 asks for three things at once — "typed evidence with exact
decimal arithmetic, explicit periods and units" — and each needs a declaration rather than a
convention.

| Type | Ordered? | A value is |
|---|---|---|
| `decimal` | yes | an exact decimal **string** or an integer; a unit is mandatory |
| `integer` | yes | an integer, or a string of digits |
| `date` | yes | `YYYY-MM-DD`, and a day that exists |
| `string` | no | a non-empty label, optionally from a declared vocabulary |
| `country_code` | no | ISO-3166 alpha-2 |
| `boolean` | no | a boolean |

**A PHP float is refused for every type, always.** A float cannot represent 0.1, and a VAT rate of
0.1 is not an unusual thing to legislate. Rounding one into shape would hide the loss rather than
fix it, so `float_is_not_exact` is returned instead.

Ordered comparisons are refused on the unordered types. `>` on a country code is a question with no
meaning, and an interpreter that answered it would be inventing an ordering nobody legislated.

### Where an input's evidence comes from

- `fact` — a dated row in `legal_entity_facts`, under a declared `LegalFactKey`. The key must exist;
  an input bound to a key nobody declared could never be supplied, and would read `unknown` for ever
  with nothing saying why.
- `derived` — computed from recorded figures (turnover over a rolling twelve months), with its own
  provenance.
- `supplied` — given by the caller. What a simulator does.

The source matters to the trace: "missing input" reads very differently depending on whether nobody
recorded the fact, nobody computed the figure, or nobody passed it in.

### Units

`currency:AED`, `percent`, `days`, `months`, `years`, `count`. A decimal input must declare one; the
others must not. A decimal with no unit is a number whose meaning depends on who is reading it, and
a statutory threshold is the one number that must not be.

---

## 4. The interpreter

`App\Domain\Legal\Rules\RuleEvaluator`, returning a `RuleVerdict`.

### Three-valued, because §9 says so

> explicit applicability yes/no/unknown and reasons, with no implicit conversion of unknown to not
> applicable

So the logic is Kleene's, not boolean:

| | `all` | `any` |
|---|---|---|
| any child **no** | **no** | continue |
| any child **yes** | continue | **yes** |
| otherwise, any child unknown | **unknown** | **unknown** |
| otherwise | **yes** | **no** |

`not`: yes ↔ no, and **unknown stays unknown**.

The asymmetry is the point. `all` can answer **no** with half its evidence missing, because one
failed condition settles it; `any` can answer **yes** the same way. What neither can do is answer the
determinate way round while anything it reads is unknown. A VAT registration obligation does not
become inapplicable because nobody recorded the turnover.

This is easy to agree with and easy to break: a boolean interpreter breaks it on its first line,
because `false` is what a missing value becomes the moment anything coerces it. `RuleEvaluatorTest`
asserts both truth tables cell by cell; replacing the Kleene branch with a boolean one fails six of
its tests.

### `known` is the only escape from unknown, and it is explicit

"A company with no recorded tax residency is treated as non-resident" is a statement the law does
make, and it is *about* the absence. `known` is how a rule says that in the open: it asks a question
about this platform's evidence rather than about the world, so it always answers yes or no, and a
reader of the rule can see that the absence was handled on purpose. The conversion §9 forbids is the
silent one.

### No short-circuit

Every child is evaluated even once the answer is settled. The trace is the deliverable, and a reader
asking "why am I registered for VAT" is owed the state of every condition — not the state of the ones
that happened to be visited first. `MAX_NODES` is what keeps that affordable.

### Units are checked, never converted

Evidence for a decimal input must state the same unit the input declares. A figure in another
currency is **refused**, not converted: converting it would need a rate, and a threshold test decided
by an unstated rate is a figure the engine invented. Conversion belongs to the Money module and to a
caller who can say which rate applied on which date.

This is also why the Legal module does not import Money. `ModuleBoundaryTest` records
`'Legal' => ['Access', 'Approvals']`, and a legal rule that could convert currency would be a legal
rule that could produce a figure nobody approved.

### What throws and what is merely reported

| | Behaviour | Why |
|---|---|---|
| Malformed **expression** or declaration | throws `InvalidArgumentException` | A stored rule was validated before it was written and frozen once active. One that fails here has been corrupted or hand-edited, and degrading it to `unknown` would present a broken rule as an unanswered question. |
| Malformed **evidence** | recorded in `refused`, answer `unknown` | Evidence arrives at run time from a simulator, an import or a model-supplied figure. The honest report is that the figure could not be used. |

### The verdict

```
answer    yes | no | unknown
trace     the evaluated tree, node for node, with a reason key per node
missing   inputs the rule read that nothing supplied
refused   problem keys for evidence supplied but unusable
unused    evidence supplied for inputs the rule never read
```

`unused` is the cheap catch for a caller that supplied `turnover` where the rule reads
`turnover_12m`, which would otherwise be a silent `unknown` with no indication why.

The trace carries **reason keys and data, not sentences** — `['reason' => 'compared', 'input' =>
'turnover_12m', 'op' => '>=', 'value' => '375000', 'evidence' => '400000']`. The sentence is built at
the edge from the `legal` language files, because the same trace has to read in Arabic.

A yes or a no can still carry gaps: one branch of an `any` may be unknown while another settles the
question. `RuleVerdict::hasGaps()` exists so that is visible, and `isUnknown()` exists because the
mistake §9 forbids is easiest to make by writing `! $verdict->isYes()`.

---

## 5. What follows when a rule holds

`App\Domain\Legal\Rules\RuleOutcome`. The expression answers *whether*; the outcome says *what*.
Keeping them apart is what lets the engine be deterministic about the first and literal about the
second: a figure is always something a reviewer approved against a cited text, never something the
engine worked out.

Each of the eight rule kinds names the fields its outcome may carry, and no others. A free-form
outcome is a place to put an unvalidated figure, and §35 forbids exactly that.

| Kind | Required | Optional |
|---|---|---|
| `applicability` | — | — (nothing: the answer *is* the outcome) |
| `registration_threshold` | `amount`, `unit`, `measured_over` | `basis` |
| `rate` | `rate`, `unit` | `basis`, `applies_per` |
| `exemption` | `scope` | `full`, `rate`, `unit` |
| `due_date` | `anchor` | `offset_days`, `offset_months`, `day_of_month`, `month_of_year`, `recurs` |
| `penalty` | — (but see below) | `amount`, `rate`, `unit`, `per`, `cap`, `basis` |
| `filing_requirement` | `form`, `frequency` | `channel`, `first_period_after_registration` |
| `record_keeping` | — (but see below) | `years`, `months`, `from`, `scope` |

`applicability` carries nothing on purpose. A rate riding along on a yes/no is a rate nobody
approved as a rate — and it would still be displayed.

Rules that are about more than one field:

- Any of `amount`, `rate`, `cap` requires `unit`.
- A `penalty` must name an `amount` or a `rate`. Otherwise this platform would describe "some penalty
  applies", which §35 treats as a fabricated obligation rather than a known one.
- A `cap` requires a `per`: a cap only means something on something that accrues.
- A full `exemption` may not also carry a `rate`.
- `record_keeping` names `years` or `months`, exactly one.
- A `due_date` must name an offset or a date. `['anchor' => 'period_end']` alone says a filing is due
  at some point after the period, which is not a deadline anybody can meet.
- `day_of_month` stops at **28**, so the date exists in every month of every year. A statutory "last
  day of the month" is an anchor with an offset, not a day number; writing it as 31 is how a February
  deadline becomes a date that does not exist.

Periods and anchors come from closed vocabularies. "Annually", "yearly" and "per year" in three packs
are three strings nothing can group, and a coverage report that cannot group them reports three
regimes where there is one.

---

## 6. The tables

`2026_12_30_100000_country_packs_and_the_rules_they_carry.php`.

```
country_packs                 one topic of one jurisdiction's law
  └─ country_pack_versions    what we believed, and when       (one active per pack)
       └─ legal_rule_versions what the law said about one question in one period
            └─ legal_rule_version_sources  →  legal_source_versions   (the citation)
legal_rules                   the question, held steady while the answer changes
```

### A pack is per topic, not per country

The identity is `(jurisdiction_id, topic, test_only)`. §6 demands per-topic independence: the UAE's
corporate tax moves on its own schedule and its own evidence, and a pack keyed only by country would
make every VAT correction a new version of everything anybody had reviewed.

Thirteen topics, closed, because a topic is what a reviewer is *qualified for* — §29 gives rule
approval to a qualified reviewer, and "qualified" is meaningless against free text.

### `test_only` is part of the identity

§33's M2 acceptance distinguishes "synthetic rules tested" from "real rules have official evidence
and approval status". Those two stay distinguishable because a synthetic pack **cannot become** a
real one: there is no flag to flip, only a different row. The citation trigger exempts synthetic
packs precisely because a fixture has no official text behind it to cite — which keeps the engine
testable without teaching anybody to attach a fake citation.

`CountryPack::scopeReal()` is the default for every reader-facing query.

### A rule and its versions

`legal_rules` holds the question — "is this company required to register for VAT" — and
`legal_rule_versions` holds what the law said about it in a given period. The split is what makes
§8's change monitoring answerable: a threshold moving from 375,000 to 400,000 is one rule with two
versions, so "what changed and who is affected" is a query rather than a diff somebody has to read.

`key` is stable, machine-readable and unique within its pack. Obligations, filings and explanations
cite it, so renaming one breaks the citation.

`kind` lives on the rule rather than on the version, because the kind decides what the outcome may
say. A rule whose kind changed would be a different question wearing the same key.

---

## 7. M2's acceptance, as database facts

> synthetic rules tested; real rules have official evidence and approval status; draft rules cannot
> activate

Each clause is a constraint or a trigger, not an intention. A service is bypassed by a console
command, a seeder, a backfill or a future endpoint nobody thought to route through it — and the thing
being bypassed would be "a figure a reader acts on was approved by somebody".

| Guard | What it refuses |
|---|---|
| `legal_rule_versions_cites_its_source` (trigger) | Activating a rule version with no citation, or whose cited source versions are none of them `accepted` or `superseded`. Synthetic packs exempt. |
| `legal_rule_versions_active_is_approved` | An active version with no `approval_id`. |
| `legal_rule_versions_ai_cannot_activate` | `status = 'active'` with `provenance = 'ai_proposed'`. |
| `legal_rule_versions_active_is_frozen` (trigger) | Any change to the expression, inputs, outcome, dates, digest, provenance or review of an already-active version. |
| `legal_rule_versions_confidence_is_a_proposal` | A confidence score on a human-authored version. |
| `legal_rule_versions_one_active` (partial unique) | A second active version of one rule. |
| `country_pack_versions_one_active` (partial unique) | Two live versions of one topic — two answers to one question, with nothing to say which was right. |
| `country_pack_versions_active_is_approved` | An active pack version with no approval, activator or activation time. |
| `country_packs_one_per_topic` | A second pack for the same jurisdiction, topic and test flag. |
| `legal_rules_key_unique` | A duplicate rule key within one pack. |
| `*_digest_is_hex` | A digest that is not a digest, which would make §4 unverifiable. |
| `*_period_ordered` | A period that ends before it starts. |
| `*_not_own_predecessor` | A version that supersedes itself. |
| `country_packs.jurisdiction_id` **RESTRICT** | Deleting a jurisdiction that holds a pack. |
| `legal_rule_version_sources.legal_source_version_id` **RESTRICT** | Deleting a text a rule relies on. |

### The two refusals a model meets

§7 lets a model propose a rule; §29 requires a human to be the one who makes it law. An
`ai_proposed` version may be written, reviewed, cited and discussed — and cannot be activated. The
provenance has to be rewritten to `human` by whoever takes responsibility for it, which is a
deliberate act and an audited one.

The confidence score is refused on anything else. A number attached to a reviewed rule reads as a
measurement of how true the law is, which is not a thing this platform can measure.

### Why the foreign keys differ from the rest of the legal graph

Most legal references null on delete. These two restrict:

- A **pack** whose jurisdiction had been nulled would be a body of law belonging to no country —
  still readable, still cited, answering for nowhere.
- A **citation** whose text had been deleted is worse than no citation: it reads as evidence and
  resolves to nothing. The way to retire a source version is to supersede it, which leaves the
  citation pointing at what was actually relied on.

M1b's `premier_legal_source_version_is_undeletable` gets there first for an accepted text, which
cannot be deleted at all. The foreign key is the layer underneath, for the statuses that trigger
permits.

---

## 8. Two clocks, as §8 requires

| The law's clock | This platform's clock |
|---|---|
| `published_on`, `effective_from`, `effective_to` | `recorded_at`, `reviewed_at`, `activated_at`, `withdrawn_at` |

An obligation filed last year was filed under what the law said then, and §30 forbids "silent
retroactive rewriting of prior filings or decisions". Answering that needs both clocks kept apart.

`spokeOn()` answers **false** for an open `effective_from`, on every one of these models. An
unresearched start date is not the beginning of time, and §1 forbids inventing the dates an
obligation turns on — a rule treated as having applied for ever is how a penalty comes to be
calculated from one.

`READABLE = ['active', 'superseded']`. A superseded version is readable on purpose: a filing made in
2026 cites the law of 2026, and §9 requires obligations already filed under historical versions to be
preserved.

---

## 9. What is verified, and how

| Suite | Tests | What it holds |
|---|---|---|
| `tests/Feature/Legal/RuleInputsTest.php` | 43 | The typed catalogue; floats refused for every type; a date that does not exist |
| `tests/Feature/Legal/RuleExpressionTest.php` | 28 | The closed grammar, mostly refusals; depth and size caps; the digest |
| `tests/Feature/Legal/RuleEvaluatorTest.php` | 34 | Both Kleene truth tables cell by cell; exact decimals; units refused not converted; the trace |
| `tests/Feature/Legal/RuleOutcomeTest.php` | 28 | Every kind's field table and the cross-field rules |
| `tests/Feature/Legal/CountryPackSchemaTest.php` | 19 | Every constraint and both triggers in §7's table, attempted against Postgres |

A negative check was run against the evaluator: replacing the Kleene branch with boolean logic
(unknown → not-holding) fails six tests across both truth tables, the missing-evidence case and the
end-to-end rule. The file was restored and re-verified.

`LegalBoundaryTest::the_public_knowledge_tables_hold_nothing_private` was extended from two tables to
nine, so the §29 scoping exemption now covers the source registry and the pack tables rather than
only the jurisdiction ones.

---

## 10. What M2a leaves for M2b

1. **`CountryPackRegistry`** — the service that creates packs and versions, validates a rule through
   `RuleExpression`, `RuleInputs` and `RuleOutcome` before storing it, recomputes the digest on every
   write, and routes activation through `ApprovalGate` under `ApprovalOperation::RULE_ACTIVATE` and
   `COUNTRY_PACK_PUBLISH`. Both operations are already in the catalogue at `legal.approve_rules` with
   a 14-day TTL and a qualified reviewer.
2. **The HTTP surface** — `api/v1/legal/packs`, its versions, its rules, and a simulation endpoint
   that runs a rule against supplied evidence and returns the trace.
3. **Coverage** — the pack registry is to be the only thing that may move
   `jurisdictions.coverage_status`, so that a country's stated coverage is derived from what its packs
   actually hold rather than typed by hand.
4. **The read-only fetcher** behind `legal_sources.fetch_allowed`, and change monitoring through
   `SourceRegistry::recordCheck()`, which M1b wrote and nothing yet calls.

Nothing in M2a is reachable over HTTP yet. The tables exist, the engine runs, and the guards hold;
no reader can see any of it until M2b.
