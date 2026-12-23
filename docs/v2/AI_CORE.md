# Premier AI Core

> What exists, what it refuses to do, and what the owner still has to decide.
>
> Sections 1 to 9 are the foundation built in Phase 14: the gateway, the contract, the
> registry, the privacy policy, the tool layer, the budgets and the Control Center. Phase 15
> added the product on top of it — asking, the answer as blocks, conversation memory, and
> the evidence behind every figure — on the web and on both handsets. Phase 16 added file
> attachments (§34, section 10a), questions asked out loud (§33, section 10b) and the
> contextual assistant (§33 and §42, section 10c), all three on all three clients. Voice
> input has a prerequisite only the owner can meet, recorded in section 11.
>
> *What needs you*, the Insights Centre, is often filed under the AI chapter of the brief
> and is not an AI feature at all: deterministic detectors, no model, documented separately
> in `docs/v2/INSIGHTS.md`.

## 1. The shape of it

```
Vue / Flutter          ──►  /api/v1/ai/*            (Laravel, authorised per request)
                                 │
                       ┌─────────┴─────────┐
                       │  Router           │  which model, for which question
                       │  OutboundPolicy   │  may this data reach that provider at all
                       │  Minimiser        │  names out, references in
                       │  ToolRegistry     │  what a model may ask the application for
                       │  BudgetKeeper     │  money held before the request leaves
                       └─────────┬─────────┘
                                 │  ChatClient  (AiChat, or MockChat)
                                 ▼
                       LiteLLM gateway, private network only
                                 │
                                 ▼
                       OpenAI / Anthropic / Gemini / Ollama / …
```

Nothing in the business dashboard depends on any of it. The gateway runs behind a Docker
Compose profile (`--profile ai`) with no `depends_on` from the application services, so the
whole stack starts, serves and answers with the gateway stopped. That is a requirement, not a
convenience: *"the core business dashboard must remain functional when the AI gateway is
disabled or unavailable."*

## 2. The gateway

**It is Premier's own.** Not a shared instance, not the Hub's. `infrastructure/litellm/`
carries a config with an empty `model_list` and `store_model_in_db: true`, and the compose
files pin the image by tag **and** index digest:

```
ghcr.io/berriai/litellm:v1.83.14-stable.patch.3
sha256:f12d528d4a05add56cb09e54c5126088f2edc6bdf3a2f943bcd3a32b08769da2
```

That digest was verified against ghcr.io as an OCI image index covering linux/amd64 and
linux/arm64. `v1.83.14-stable.patch.3` was the newest `-stable` tag in BerriAI/litellm at the
time of writing.

Three secrets, none of them in Git:

| Variable | What it is | If you lose it |
|---|---|---|
| `LITELLM_MASTER_KEY` | the gateway's own admin key | rotate it; see the salt-key warning |
| `LITELLM_SALT_KEY` | encrypts provider credentials at rest | **every stored provider credential becomes unrecoverable.** Back it up off-server. |
| `LITELLM_DB_PASSWORD` | the gateway's own Postgres | restore from backup |

If `LITELLM_SALT_KEY` is unset, LiteLLM encrypts with the master key, which makes master-key
rotation destructive. Set both, once, and keep the salt key.

The healthcheck uses `python3 -c` rather than `curl`, because the image has no `curl`, `wget`
or `nc` in any layer — checked, not assumed. `start_period` is 90 seconds because the first
boot applies database migrations.

### Where the gateway may be

`AiGateway::mayCall()` is the outbound guard. In order:

1. a gateway must be configured;
2. the address must parse;
3. the scheme must be `http` or `https`;
4. the destination must equal the configured gateway — scheme, host **and** port, compared
   component by component. This is the real defence: a model, a tool argument or a redirect
   cannot send a request anywhere else, and redirects are not followed at all;
5. the host must be private — loopback, an RFC1918 or unique-local literal, a single-label
   name such as a container name, or a private-use suffix (`.local`, `.internal`,
   `.localdomain`, `.home.arpa`, `.lan`, `.intranet`). Link-local is **excluded**:
   `169.254.169.254` is cloud instance metadata;
6. the port must not be one of twenty-odd infrastructure ports (22, 5432, 6379, 2375, 8200, …),
   so the gateway cannot be pointed at the database.

The same judgement runs against a proposed address when the owner saves one, so a public
address is refused while they are looking at the field.

> An earlier version of this guard demanded a literal loopback address and would have refused
> this repository's own deployment, which reaches the gateway as `http://litellm:4000`. The
> loopback rule was a deployment opinion wearing a security rule's clothes. It is gone; rule 4
> is what was doing the work.

### Four states, never one

| Fact | Means |
|---|---|
| configured | an address and a key are stored |
| enabled | the owner has switched the integration on |
| connection checked | `/health/liveliness` answered **since the configuration last changed** |
| generation verified | a model actually produced an answer |

Each check is bound to an HMAC fingerprint of the configuration it passed against
(`hash_hmac('sha256', url|key, app.key)`), so changing the address or the key withdraws both
ticks rather than carrying a tick earned against one gateway over to another. Generation also
requires a passing probe beneath it: a probe failure withdraws the generation tick.

The Control Center reports all four separately plus a derived `ready`, and never a score.

## 3. The chat contract

`AiChat` implements `ChatClient` against `POST /v1/chat/completions`. The contract was read
from LiteLLM's own source and from the Hub's `docs/ai-hub/24-litellm-chat-contract.md`, and
the parts that bite are these.

**Responses are serialised with `exclude_unset=True`**, so `usage`, `tool_calls` and
`system_fingerprint` may simply be absent. Absent is read as **unknown**, never as zero.

**`finish_reason` is a closed nine-value vocabulary** — `stop, content_filter, function_call,
tool_calls, length, guardrail_intervened, eos, finish_reason_unspecified,
malformed_function_call`. A tenth value is mapped to `stop` and recorded in
`unexpectedReason` rather than crashing or being believed.

**Two traps**, both tested:

- *A context overflow is HTTP 400*, told apart from a malformed request only by the message
  prefix `litellm.ContextWindowExceededError:`. Classifying by status alone silently reports a
  too-long conversation as a bug in the request.
- *A provider outage arrives as 429.* LiteLLM forces that code when `No healthy deployment
  available` or `No deployments available` appears, so a rate-limit reading would tell the
  owner to slow down when the right answer is to try another provider.

A test that classifies on status alone was run deliberately and fails three cases. The
discrimination is real, not incidental.

**Cost comes from the `x-litellm-response-cost` header**, not the body, and only when it is
numeric. `'0'` is a measured zero; a missing header is unknown.

## 4. Providers, models and routing

Four tables: `ai_providers`, `ai_models`, `ai_routing_profiles`, `ai_routing_steps`.

A provider arrives **approved for nothing**. Raising what it may receive stamps who approved it
and when; lowering it does not, so an old approval date cannot be refreshed by narrowing a
grant.

A model carries three separate facts — **listed**, **connection checked**, **generation
verified** — and reading the gateway's catalogue sets only the first. *"Do not claim a model is
verified simply because it appears in a provider catalog."*

Prices, context windows and capabilities are **nullable**. Null means nobody has established
the figure:

- an unpriced model is **refused** under a budget rather than treated as free;
- a capability nobody has established is **not** treated as supported — `supports_tools === null`
  fails a question that needs tools, exactly as `false` would.

**A profile's purpose says what the work needs, so a caller cannot forget it.** `Router::choose()`
takes the capabilities a request requires, and for a long while every chat request named none:
the assistant sent the tool definitions with each question and asked only for a model, so a model
whose tool support nobody had established could be routed to, handed the tools, ignore them and
answer about revenue out of its own training. The requirement therefore lives on the purpose —
`chat` requires `supports_tools` — and a profile with nothing in it that can call a tool is
**refused** with `no_approved_model`, naming the model and whether its support was absent or
merely unestablished. A caller that names its own capabilities stands in place of the purpose's,
not on top of them: a transcription goes through the conversation profile too and asks for
`supports_transcription`, and holding it to tool calling as well would refuse the owner's voice
questions over a capability a transcription never uses. The four other purposes are absent from
that map deliberately — classifying or summarising a sentence sends no tools, and demanding tool
support there would retire a cheap model over a capability the work never exercises.

A routing profile is an ordered list. A fallback is an ordinary step, so the classification
ceiling binds it structurally: the policy is applied to every step, and a model not approved
for the data in the question is passed over rather than used because the first choice failed.
*"Never send protected data to a fallback provider that is not approved for that
classification."*

## 5. What may leave

Three ceilings apply to every outbound request and **the lowest wins**:

1. what the provider has been approved for;
2. what the routing profile carries;
3. in protected mode, `internal` for any provider that is not local.

Protected mode is the default and is on unless the stored setting reads exactly `approved`.
A local provider is exempt from ceiling 3, because nothing leaves the building.

A request is as sensitive as its most sensitive part (`Classification::highest`), an
unrecognised classification ranks `PHP_INT_MAX`, and an unrecognised **ceiling** refuses
everything. Both fail closed.

If no model in the profile clears the policy, the operation is **refused**, with a sentence
saying so. It is never quietly downgraded. *"If no approved model can process the requested
data under the configured privacy policy, refuse that AI operation safely."*

### Minimisation

`Minimiser` replaces names with opaque tokens — `[[C1]]` for a customer, `[[P3]]` for a product
— learned from the records a tool actually returned, applied longest-name-first, and restored
exactly on the way back. A token the model invents is detectable (`invented()`) because it was
never issued. `scrubContacts()` removes e-mail addresses and telephone numbers; it was checked
against eight positives and eleven negatives, including money figures (`412,556.230 KWD`) and
ISO dates (`2026-05-01`), which an obvious phone pattern eats.

Minimisation is required in protected mode for any non-local provider. It is **not** presented
as making the data safe: *"masking personal identifiers does not make confidential business
information public or risk-free."*

**It has to survive the second turn.** A name is restored on the way in, because the reader is
entitled to read it, and the restored text is what the conversation stores — so the turn after
replays it as history. A minimiser is built fresh for each turn and learns an entity only when
a tool returns one, which meant that at the moment the history was assembled it knew nothing,
and the names it had just withheld from the provider went back out in plain text as context.
The protection lasted exactly one turn, in the ordinary path, with no permission change
needed.

`Conversations::context()` now returns each earlier turn with the identities it cited, and
`Answerer` teaches the minimiser from them before the first byte leaves. The identities come
from `ai_message_sources` and from the turn's `asked_about` — both written by the application
out of records it resolved, never from the model's prose — and only for kinds
`Minimiser::KINDS` recognises as parties, so a citation naming a metric, a period or a dataset
is left alone rather than tokenised into nonsense. The same entity keeps the same token across
the conversation, which `learn()` already guaranteed by id.

**And the subject of the turn in front of them.** Learning only from earlier turns protected
every name but the one the reader was actually looking at. The manifest the application writes
in front of the question — *The reader is asking from the customer screen for: "…"* — went
through a minimiser that had learned nothing on a first turn, so it was returned untouched and
the name reached the provider in plain text under protected mode. An order or an invoice leaked
one too: `Subjects::order()` captions it with `partner_name`, and neither kind was in
`Minimiser::KINDS`, so it was never tokenised on any turn. Both are the same fix — the subject
is taught to the minimiser before the first byte, under the identity its label actually carries,
so an order's customer gets the same token that customer has everywhere else in the
conversation. `HistoryMinimisationTest` now drives a first turn with no history at all and
requires the name to be absent from the bytes sent.

**What is still not covered, and why it is not a bug to be closed quietly.** A name the reader
*types themselves*, in a free-text question, on the opening turn of a conversation, reaches a
hosted provider as typed. "How much does Gulf Trading Co owe us?" asked cold is the whole of the
case: no tool has returned that customer yet, so the minimiser has not been taught it, and it is
not the screen's subject either, so the fix above does not reach it. Evaluation case `priv-04`
asserts this, which is to say the corpus records the gap rather than papering over it.

The obvious fix is the wrong one. Pre-loading the reader's authorised partner list into the
minimiser before every turn would close the hole by sending a dump of exactly the data being
protected to no one, and building it on every question regardless of whether a name was typed.
What is covered already: every figure, every breakdown, every name the *application* produces,
and any name the reader types on turn two onward, because by then the turn-one tool results have
taught the minimiser. What is not: the first mention, typed by the reader, before anything has
been looked up.

So protected mode means **the application never originates an identifier to a hosted provider**.
It does not mean the reader cannot send one. That is a narrower promise than "no customer name
leaves the building", and it is the one the code actually keeps — see
`prompt-names-not-minimised` in `docs/v2.1/VERIFICATION_GAP_REGISTER.md` for the measurement
behind it. A deployment that cannot accept the narrower promise should run a local provider,
where nothing leaves at all.

Three smaller channels were closed with it: the subject manifest and the attachment manifest
both go out through `outbound()` rather than bare `apply()`, so they are contact-scrubbed as
well as tokenised — a file named *Al-Noor statement.pdf* carries a customer's name as surely as
a sentence would — and the model's own echoed turn, its prose and its tool arguments, goes the
same way. Under protected mode the model was only ever handed tokens, so there should be
nothing there to withhold; "should be nothing" is not a privacy boundary.

What this does not cover, and is not claimed to: a name the reader types into their own
question. Nothing in the request identifies it as a name, and matching free text against every
customer the reader may see would mangle ordinary words. Protected mode is a rule about what
the application discloses, not about what the owner chooses to write.

### What the gateway is relied on for

Minimisation decides what leaves Premier. Two settings decide whether what leaves is written
down again a few milliseconds later, and they are not in this codebase at all — they are in
`infrastructure/litellm/config.yaml`:

| Setting | Value | Why |
|---|---|---|
| `turn_off_message_logging` | `true` | Prompts and completions stay out of the gateway's logs and spend records. It still records what a call cost and which model served it, because that is what the budget needs; the text belongs in Premier's own database under Premier's own permission rules, not in a second copy. |
| `set_verbose` | `false` | Verbose output prints request bodies, which here means business figures and whatever the owner asked about. |

Premier's own side needs no such setting: no `Log::` call exists anywhere in
`app/Domain/Ai/Gateway/`, `AiChat` posts only options, model, messages and `stream`, and
`SpeaksToGateway` sends no owner, company or address in a header.

`Tests\Architecture\GatewayPrivacyConfigTest` holds the two settings to `true` and `false`, and
also refuses either being deferred to an environment variable — `turn_off_message_logging:
${SOMETHING}` would pass a grep and a careless reading while defaulting to logging everything on
any deployment that forgot to set it. Before that test existed, `grep -rn
turn_off_message_logging` over the repository returned one hit: the line itself.

**What is not verified here.** That a *running* LiteLLM honours both settings needs a live
gateway, which the development environment does not have; no test in this repository has ever
called a real one. And retention on the provider's own side — OpenAI's or another's — is outside
Premier entirely and is governed by the account's terms, not by anything here. Both are recorded
as limitations rather than left to be assumed covered.

## 6. What a model may ask for

`ToolRegistry` holds typed tools and nothing else. There is no SQL, no shell, no filesystem, no
Odoo credential, and no generic query. Eight tools are registered for every conversation, and a
ninth exists only for a question that carries files:

| Tool | Permission | Answers |
|---|---|---|
| `list_metrics` | `dashboard.view` | the metrics this user may ask for, and the dimensions each supports |
| `query_metrics` | `dashboard.view` | figures, through the same `QueryEngine` the dashboard uses |
| `data_freshness` | `dashboard.view` | when the data was last synchronised, and whether it is stale |
| `business_insights` | `dashboard.view` | what the detectors found in a period, and which checks could not run |
| `list_reports` | `reports.view` | the reports this user may run, and what each measures (§6b) |
| `run_report` | `reports.view` | one of those reports, run through the Reports Centre's own executor (§6b) |
| `financial_audit` | `dashboard.view` | seven deterministic checks over the books, and which of them could not run (§6c) |
| `forecast` | `dashboard.view` | one metric projected forward by the application's own forecasting service, with the method and its measured error (§6d) |
| `read_attachment` | — (ownership) | one part of one file this question attached, as quoted material (§10a) |

Eight rather than four because §16 asks for the assistant to reach what the dashboard reaches,
because §18 asks a request for a report to produce one, because §19 asks for an audit that is
arithmetic rather than a second opinion, and because §15 forbids the model doing the forecasting
arithmetic itself. It is deliberately not sixteen:
*"Do not artificially create dozens of redundant wrappers merely to increase the tool count."*
Rankings, comparisons, quantities, margins, tax presentation and time grains are all `query_metrics`
with different arguments, because that is what they are in the engine too.

Five properties, each tested:

- **No tool declares a company, a user, a table or a query.** The company scope comes from
  `ToolContext`, built server-side from the session. A model-supplied `company_id` is dropped
  before the tool runs, not refused — it never reaches the tool at all.
- **Permission is re-read from the user on every invocation**, not once per conversation.
- **Undeclared arguments are dropped**; every schema is `additionalProperties: false`.
- **A refusal names the permission, never the record**, so a refusal cannot be used to probe.
- **Twelve tool calls per answer**, after which the registry refuses. Bounded by construction,
  not by asking the model to stop.

Arithmetic is the application's. `query_metrics` says so in its own description: *"all
arithmetic is done by the application — read the figures it returns and do not recompute
them."* *"Do not rely on LLM arithmetic for authoritative financial results."*

### Two engines, two row shapes, and where the contract lives

`query_metrics` reads from two engines, and they do not hand back the same thing. `QueryEngine`
yields `ResultRow` objects whose `metrics` are `Metric` values. `ComparisonEngine::pair()` yields
a plain array per group, because a paired row holds something a `ResultRow` cannot: each metric
slot is a whole `Delta` — current, comparison, absolute, percent, direction and share of change —
rather than one figure. Reading only the object form is what made every grouped comparison the
assistant was asked for die inside the tool on `Attempt to read property "metrics" on array`,
caught by the registry's backstop and reported to the reader as "that lookup could not be
completed".

**The adapting is the tool's job, not the engine's.** `AnalyticsQueryTool::result()` accepts
either shape and flattens both, and `ComparisonEngine` keeps returning arrays. Two reasons, in
order of weight. A paired row is genuinely a different value from a measured one, so giving it
the `ResultRow` type would mean a type whose `metrics` are sometimes figures and sometimes
deltas — the ambiguity moved one level down, where four more callers would meet it. And those
four callers already read the array shape: the analytics, saved-analysis and statistics endpoints
and `AdHocView` all serialise it straight to a client, so changing the engine's return type to
fix one reader would rewrite four that were never broken. The tool is the one place the two
shapes meet, so the tool is where they are reconciled.

What that costs is a contract nothing enforces at the type level, which is why the pairing is
asserted down to the figures — both periods, and `present_in` for a group that traded in only one
of them — in `a_comparison_grouped_by_customer_is_read_as_the_engine_returns_it`. An ungrouped
comparison returns no rows at all (the figure lives in `totals`), so only the grouped case walks
a paired row, and only the grouped case would have caught this.

## 6a. Who answers, and how that is decided

Until V2.1 every question was answered by one analyst with one system prompt, one tool set and
one deadline. §14 and §15 ask for specialists, and for the server to decide which one — not for a
list of fallback models, and not for the development review roles under `.claude/agents/`, which
are a different thing entirely and are never read at runtime.

### The fourteen

`AgentRegistry` holds fourteen `AgentProfile` records, in §15's own order: Executive, CFO,
Accounting, Sales, Product, Customer, Inventory, Purchasing, Tax, Statistics, Forecasting, Data
Quality, Audit, Report. They are data, not classes — a profile declares and does not execute.
Each one states its purpose, the tasks it claims, the permissions a reader must hold to reach it,
the tools it may call, the model capabilities it needs, its data sensitivity ceiling, its turn and
time limits, its budget kind, the shape of its output, the evidence it must cite, the routing
purpose it answers under, and the instructions appended to the system prompt.

Four things actually vary per specialist, and each is enforced in `Answerer::answer()` rather than
asked of the model:

- **The tools.** `ToolRegistry::restrictedTo()` returns a clone holding only the profile's own
  subset, so the Inventory specialist cannot read receivables and only the Executive generalist is
  offered `read_attachment` — and the shared container binding is left untouched.
- **The ceiling.** `AgentProfile::ceilingWith()` takes the stricter of the reader's privacy
  ceiling and the profile's. It narrows and never widens: a profile capped at `internal` stays
  there for an owner who may see everything.
- **The model.** The profile's capability requirements are passed to `Router::choose()` as needs,
  and the routing profile is resolved from the specialist's purpose. A `profile` key the client
  sent is honoured only when that profile is enabled *and* its purpose matches the specialist
  answering; otherwise it is resolved by purpose.
- **The limits.** The turn loop and the answer deadline are capped at the profile's own, floored
  at the gateway read timeout plus ten seconds so a short-deadline specialist cannot be left
  unable to start a second turn.

The specialist's label and instructions are appended **after** `Answerer::SYSTEM`, never in place
of it. The grounding rules — cite the tool, never invent a figure, say when something is
unavailable — apply to all fourteen.

These are fourteen *profiles*, not fourteen calls. One question is answered by one specialist, in
the same single tool loop as before. §15 says so itself: *"They do not require fourteen separate
external model calls."*

### How the task is read

`TaskClassifier` is deterministic PHP. It never calls a model, and it runs before the model sees
anything.

| Signal | Example | Result |
|---|---|---|
| An explicit task word | "give me a **tax report**" | `report` — Report specialist |
| An explicit task word | "**audit** the books" | `audit` — Audit specialist, which calls `financial_audit` (§6c) |
| An explicit task word | "what will revenue be **next quarter**?" | `forecast` — Forecasting specialist, which calls `forecast` (§6d) |
| A topic vocabulary | "how much **VAT** did we charge?" | `tax` — Tax specialist |
| The screen the reader is on | "how is **this** doing?" from a product page | `product` — Product specialist |
| Nothing, or two topics tied | "how are we doing?" | `unclassified` — Executive generalist |

Read in that order. An explicit task word beats a topic beside it, so a tax *report* is a report;
a topic beats the screen, so a VAT question asked from a product page is still a tax question. The
vocabularies are bilingual and matched as substrings, because Arabic attaches its articles and
conjunctions to the following word — `الأرباح` has to match inside `والأرباح`, which a whole-word
match would miss.

Two things it deliberately does not do. It does not break a tie: two topics with equal evidence
produce `unclassified` rather than an answer that depends on the order of a constant. And it does
not refuse — a specialist whose permissions the reader does not hold hands the question back to
the generalist under the reader's own ceiling, which is exactly what used to happen to every
question.

Alongside the task it records the complexity (question length, history turns, attachments), the
language (Arabic script in the question wins over the interface locale) and the reason it chose.
All of it travels on `Answer::$task`, which is what the execution history is drawn from.

### Which profile the client may ask for

`POST /ai/conversations/ask` still accepts a `profile`, because the reader may legitimately want a
report profile for a report. It is now validated: the value must be one of the five purposes the
server resolves itself, or the key of a routing profile the owner actually configured. Anything
else is refused with 422 before a conversation row is written. `Answerer::routingKeyFor()`
independently ignores a key whose purpose does not match the specialist answering, so neither
layer depends on the other being correct.

## 6b. A report, when a report is what was asked for

§18 is blunt about the failure it is preventing: *"Do not return only a text explanation when
the user requests an actual report. Do not let the language model independently fabricate report
data or files."* Those are two different failures and they are prevented in two different places.

### The report is the Reports Centre's

`run_report` names a report from `ReportCatalogue` and a period. Everything else — which metrics,
which columns, which permissions, what the methodology note says — comes from the
`ReportDefinition`, and the rows come from `ReportExecutor`, the same class `/reports/{id}` calls.
A report the assistant produced and the same report opened on the screen are one execution, not
two implementations that agree for now. There is no path for the model to define a report of its
own.

A report this reader may not run is refused in the same words as one that does not exist, because
which reports exist is itself information — the same reason the HTTP endpoint answers 404 rather
than 403. The refusal lists the reader's own permitted reports, so it is useful to the model
without widening what it can learn.

### Two kinds of report, handled differently on purpose

An **analysis** report is grouped — by customer, product, brand, month. Its rows carry the
grouping's own identifiers, so names in them are tokenised by identity before anything leaves and
restored afterwards, exactly as `query_metrics` does.

A **records** report is a register: one row per order, invoice or payment, with the customer's
name as free text and no identifier beside it. Nothing can tokenise a name it cannot tie to a
record, so **those rows are not sent to the model at all**. What comes back is the register's
shape — columns, row count, totals — and the link that opens it. §21 asks whether protecting tool
output protects the whole request; for a register the honest answer is that it cannot, so the
register stays in the application and the answer says so.

### The file is the reader's

No tool here writes a file. What the answer carries is a `report` block: the report's name, the
application's own route to it, the export formats **this** reader may ask for, and the parameters
it ran under. Both clients render it as a card with an *Open in Reports* link and one button per
format.

Pressing a button is the reader's own request through the existing `/exports` endpoint, which
holds `reports.export`, the throttle and the audit row. An assistant that could write files would
be a second, ungated export path — and §19's rule that the application creates every artefact
would hold only by convention. A reader without `reports.export` is offered no formats at all,
because a button that answers 403 is worse than no button.

The parameters travel with the block so the export covers the period the answer describes rather
than whatever the reader's filters say at the moment they press it.

### What a claim is worth

A model that writes *"I have generated your report and saved it as report-2026.pdf"* without
calling the tool produces no card, no link and no file. The block is built from the tool's payload
in `Answerer::measured()`, so the offer exists only where an execution does. There is a test for
exactly that sentence.

## 6c. An audit, when the question is whether the books are sound

§19 draws the line this section exists to hold: *"A second LLM agreeing with an answer is not
financial verification."* So the assistant does not audit anything. `BooksAudit` does, in SQL,
and the model reports what it found.

### Seven checks, each a rule

`App\Domain\Intelligence\Audit` holds one class per check. Each declares a key, a bilingual
title, the permission it needs, how much it matters, and — returned with every result — the rule
in one sentence, so a reader who disbelieves a finding can disagree with the rule rather than
only with the number.

| Check | Severity | What it tests |
|---|---|---|
| `entries_balance` | urgent | every posted move's debits equal its credits, in company currency, grouped by connection as well as company |
| `reconciliation_consistency` | notable | no receivable or payable line is marked settled with a residual still on it, or matched in Odoo without being marked |
| `invoice_tax_agreement` | urgent | each posted invoice's stored tax total equals the sum of its own tax lines, with each line's sign applied |
| `tax_settings_agreement` | notable | the owner's tax settings and what Odoo recorded agree — delegated whole to `TaxConsistency` |
| `exchange_rates_present` | urgent | a rate governs every company, currency and day on which a foreign-currency document was posted |
| `posting_dates` | notable | which posted documents are dated after today, and for how much |
| `unposted_documents` | informational | how much is in draft and therefore absent from every figure the application reports |

Nothing here is a second engine. The tax check calls the Tax Centre's own `TaxConsistency`, so
the audit and the Tax screen cannot disagree about what *registered* means. The rate check asks
`CurrencyConverter::canConvert()` rather than reimplementing the rate rule in SQL, because a
second rate policy sharing a name with the first is the worst failure this code could have.

### A check that could not run is not a clean check

`CheckResult` has three states, and the third is the point. A dataset that was never
synchronised, or a period in which nothing needed converting, produces `not_checked` with a
sentence saying why — reported beside the verdict, never counted towards it. A reader takes an
audit's silence as assurance, so an audit whose silence could mean either *nothing is wrong* or
*nothing was looked at* is worse than no audit at all. `clean` is true only when at least one
check ran and none of those that ran found anything, and `checks_run` is published next to it.

Permission is per check. A reader without `finance.view` gets the checks they may have and the
keys of the ones withheld, by name. An audit over no companies at all is never reported clean.

### What the reader sees, and what the model may add

The tool returns the findings as `columns` and `rows` shaped the way `QueryEngine` shapes a
grouped result — a dimension column and measured ones — so the existing table block draws the
verdict on web and on the handset with nothing new to build, and so the counts travel as
measurements rather than as prose. The model writes sentences beside that table and can change
nothing in it: there is no argument that adds a finding, and a figure it invents is caught by
§5's figure check like any other.

Evidence is a document reference, a date and an amount. No counterparty is named by any check,
which is why this tool's ceiling is `internal` rather than `confidential`, and the test asserts
the absence by encoding the whole payload and looking for the customer's name. Each finding
names an exact `affected` count and at most five examples, with `more_exist` set — so "four
hundred and twelve entries, three shown" is something the model can say truthfully.

Nothing is cached. An audit is read as a statement about the books right now, and a cached
verdict would be a statement about the books at some unnamed earlier moment.

### What it costs

Measured against the production-volume dataset (`premier_bench`: 790,848 ledger lines, 149,349
posted moves, 135,000 posted invoices, five years, two companies), on this container:

| Query | One month | Five years |
|---|---:|---:|
| posted moves examined | 21 ms | — |
| the balance test | 13 ms | 479 ms |
| the settlement test | 72 ms | — |
| invoice tax against its lines | — | 310 ms |

A whole-period audit over five years stays under a second on the two heaviest checks, so nothing
here is deferred or cached. The rate check is bounded separately, at 4,000 distinct company,
currency and day combinations; past that it reports what it examined rather than running longer.

## 6d. A projection, when the question is about what comes next

§15 is a single sentence and it decides the whole design: *"Do not delegate mathematical
forecasting entirely to an LLM."* So the model does none of the arithmetic and makes none of the
choices. It names a metric and a horizon; everything else is the application's.

`ForecastTool` (`forecast`) runs `Intelligence\Forecast\Outlook`, which is the same class
`GET /api/v1/analytics/forecast` calls. That class was the controller's own body until this tool
needed it, and extracting it was the point: a forecast computed a second way for the chat would be
a second forecast, answering the same question with a different method, a different trim and a
different count of buckets it could not measure, with nothing to say which one the reader had.
*"Do not introduce duplicate financial calculation engines"* covers a projection as much as it
covers revenue.

### No method argument, on purpose

The schema offers `metric`, `range`, `grain` and `horizon`. It does not offer `method`, and that
absence is asserted by a test. A model that could name a method could pick the one whose line it
preferred, and backtesting only means something when the choice is not a preference. `ForecastEngine`
backtests the five candidates — naive, seasonal naive, moving average, linear trend, seasonal trend
— and returns the one with the smallest measured error, together with that error, the interval
basis, and the candidates it rejected.

`horizon` is capped at 12 buckets; the HTTP endpoint allows 24, which a sentence in a chat does not
need. A reader asking for 500 gets 12.

### What the fit could not see, said rather than implied

Four numbers come back that a model would otherwise have to guess at, and the specialist's
instructions require each in the answer:

| Field | What it means |
|---|---|
| `observations` | measured buckets the method was actually fitted on |
| `buckets_not_measured` | buckets the mirror could not answer for — before the imported history, or otherwise unavailable |
| `buckets_incomplete` | trailing buckets still filling up, dropped from the fit |
| `buckets_dropped` | the oldest part of a window longer than one page of results |

Two traps are handled before the fit, not after it:

- **The unfinished bucket at the end.** A month half elapsed reads as a collapse, and a method
  fitted on it carries the collapse forward. `Outlook` trims trailing incomplete buckets and counts
  them.
- **The part bucket at the start.** `last_365_days` at a monthly grain begins mid-month, and the
  engine answers honestly for the fortnight inside the window — a fortnight presented as a month,
  which tilts the whole line. The tool snaps its history window forward to the next whole bucket of
  the chosen grain. It only ever narrows. This is done in the tool rather than in `Outlook` because
  the Outlook screen's ranges are the owner's own and may deliberately begin mid-period.

A bucket before the imported history is not zero. `QueryEngine` already marks a synthesised bucket
that precedes `HistoricalCoverage::importedFrom` as unavailable rather than `0.000`, and `Outlook`
drops an unavailable bucket from the series instead of reading it as a month the business did not
trade. Fixing the forecast path turned up a three-hour error in that boundary: `importedFrom`
parsed `backfill_oldest_date` in the application timezone (UTC) while the bucket cursor it is
compared against runs in business time, so the first month the backfill had actually reached was
reported as a month nobody had read. It now reads the date in business time, as `DateRange` does,
and `CoverageHorizonTest` asserts the instant rather than only the date.

### One table, two bases

History and projection come back as one table, each row saying which it is:

| Period | Basis | Revenue (orders) |
|---|---|---:|
| 2026-10 | measured | 1,000.000 KWD |
| 2026-11 | measured | 1,100.000 KWD |
| 2026-12 | projected | 1,200.000 KWD *(estimated)* |

The `basis` column is in the table, and the cell's own state is `estimated` rather than `ok`, so
both clients write "(estimated)" beside a projected figure without any new rendering code. The
marking is on the cell as well as in the row because a model copying a figure out of this table
must not be able to turn a projection into last month's measurement by relabelling the row.

When nothing can be projected, the engine's own sentence — what it would have needed, and what it
has — is carried through as the answer's note rather than replaced with a bare refusal, and no row
in the table is an estimate.

## 7. Money

`BudgetKeeper` holds money **before** the request leaves, inside a transaction, with the budget
row locked. A reservation counts against the limit exactly as settled spend does, so two
concurrent requests cannot both fit into the same last dollar. Stale holds are swept after
fifteen minutes.

Settlement uses the gateway's own cost header when it is numeric. When the gateway priced
nothing, the call settles **at the estimate** with `cost_known` false, and the Control Center
reports that figure separately as "of which unpriced". *"Do not treat missing cost metadata as a
known zero-cost request."*

Estimates round **up** at six decimals. The house never wins by rounding.

The mock provider holds nothing and charges nothing, so development and the test suite never
need a budget configured and never spend anything.

## 8. Verifying a model costs money, and says so

`POST /api/v1/ai/models/{id}/verify` is the only call in this application that deliberately
spends the owner's money at a provider. It requires `authorised: true` **and** the model's own
gateway name typed back, so verifying the wrong model is an act rather than a slip. It goes
through the budget keeper like any other call, asks for sixteen tokens, and stores that a model
answered, when, and on whose authority — never the answer.

A mock provider is verified without the ceremony, charges nothing, and the reply says so.

## 9. The Control Center

`/admin/ai`, behind `ai.manage`, web only.

Reading the status needs `ai.use` **or** `ai.manage`. A reader who may use the assistant but
not configure it receives four keys — whether it is enabled, why it is not ready, whether
protected mode is on, and what that means — and nothing about providers, approvals, models or
spend. No address. No key, not even masked.

The key is write-only everywhere. It is posted once, stored encrypted, and comes back only as
`••••••••1234`; the mask is a fixed eight dots regardless of the key's length, so the mask does
not publish it.

## 10. Rendered and looked at

`tools/screens/shots/` (not committed) was produced by the real application under its real
CSP, with the API answered from captured fixtures:

| Shot | What it shows |
|---|---|
| `ai-fresh-ar`, `ai-fresh-en` | nothing configured: not ready, four chips in the "no" state, four blockers named, four empty states each saying what would fill it |
| `ai-ar` | a working stack in Arabic |
| `ai-en-dark` | the same in English, dark |
| `ai-verify-en` | the paid-generation dialog, naming the model and the provider, confirm disabled until the name matches |
| `ai-editor-ar` | the provider editor |
| `ai-phone-ar` | 414 px |
| `insights-ar`, `insights-en`, `insights-dark`, `insights-phone` | what needs the owner, in both languages and both themes |
| `insights-limited-en` | the same period read by a narrower role: fewer checks, and the withheld ones named |
| `insights-partial-en`, `insights-partial-ar` | nothing found *and* two checks that could not run — the two sentences that must never be drawn as one |
| `insights-allclear` | a quiet period, with the number of checks that finished |
| `assistant-thread-dark`, `assistant-phone` | a conversation: blocks, a shortened table, sources, a refusal |
| `assistant-notready` | the assistant switched off: the blockers named and the box disabled, measured in the DOM rather than judged by eye |

The mobile half is `mobile/test/shots/`: `insights-*`, `assistant-*` and `assistant-thread-*`,
each in Arabic and English, light and dark, against the same recorded answers.

Defects found by looking rather than by testing, and fixed. From Phase 14: the privacy
sentence rendered as a raw `{en, ar}` object; the masked key read backwards under RTL; a
sentence spliced into another mid-clause with its full stop intact; and the gateway reporting
that no model had answered while showing verified models. From Phase 15: a figure printed
without its thousands; a currency code landing at the wrong end of an Arabic sentence
(measured in the browser, and again with a `TextPainter` on the handset, rather than judged
from a screenshot); a ledger reading "2 urgent" over an empty list because the counts
described the period while the list had been filtered; a composer that was disabled but
looked enabled; an answer table behind a sideways scroll on a phone, where a figure can be
read against the wrong heading; and an English answer poured into an Arabic paragraph, which
moves every full stop to the head of the line. The fixtures were re-captured each time rather
than edited.

## 10a. Files the reader sends in

Supplementary material, never a correction to the ledger. Nothing in this path writes to
Odoo, and `AttachmentApiTest` counts the rows in `partners`, `products`, `sales_orders`,
`sales_order_items`, `invoices` and `payments` before and after an upload to keep it that way.

**What is accepted.** `csv`, `tsv`, `txt`, `md`, `json`, `xlsx`, `ods`, `docx`, `pdf`, at
10 MiB a file, 20 a conversation and 4 a question. Where text recognition answers, also
pictures: `png`, `jpg`, `gif`, `webp`, `tif` and `bmp`. `GET /ai/capabilities` reports the list,
both clients read it from there, and neither hard-codes it.

**What is refused, and why in words.** Macro-enabled formats (`xlsm`, `docm`, …) because
Premier never runs the code inside one. Legacy binary formats (`xls`, `doc`, …). Archives.
Images where there is no text recognition, because a photographed invoice would otherwise be
accepted and silently contribute nothing. Every refusal carries a sentence in both languages
saying which and what to do instead. The extension is checked, and then the first bytes are
sniffed: a `.pdf` that is really a zip is refused for what it is.

**Parsing, defensively.** Each reader is a small, dedicated parser — no shell, no external
converter, no new dependency. The pages nobody found words on are the exception: Tesseract reads
them, and `pdftoppm` draws them for it, each as a process of its own with a limit on time and
memory (`Recognition/BoundedProgram.php`). The workbook reader checks the compression ratio from the zip
central directory before inflating anything. The `.docx` reader parses with `LIBXML_NONET`
and without entity substitution, so an XXE entity resolves to nothing; there is a test that
feeds it one. The PDF reader inflates `FlateDecode` streams and reads only text-showing
operators; `/JavaScript`, `/OpenAction`, `/Launch`, `/EmbeddedFile` and `/RichMedia` are
**detected and reported, never followed**. An encrypted PDF is refused rather than attacked.

**Honest about what it could not read.** A formula cell with no stored value is rendered as
`(formula, no stored value)` and never as `0` — openspout cannot tell the two apart through
its public API, so the sheet XML is pre-scanned for `<f>` without `<v>`. A scan with no text
layer comes back `no_text_layer` with the reason `scanned_pages` where nothing can recognise it,
and that is what both clients print. Where it was recognised, the file says so with how sure the
engine was of each page, `[?]` stands for every figure it was not sure of, and the model is told
all of it with the text.

**Document text is quoted material.** Contents reach the model only through the
`read_attachment` tool, inside a fenced envelope whose framing says so in the application's
own words. Before that, the text is scanned for attempts to instruct the assistant — override
phrases, role markers, secret and scope requests, tool requests, exfiltration — in Arabic and
English, and anything found is recorded and shown to the reader. Marker-shaped text in the
file is defused so a document cannot forge the fence or a source reference. The first request
of a turn carries only a manifest of names and shapes: not one character of a file leaves
until the model asks for it by id.

**It cannot widen anything.** A file is classified `CONFIDENTIAL` outright — the minimiser
cannot pseudonymise a document, because nothing knows which strings in it are names — so a
question with a file attached is refused with `no_approved_model` where the policy has no
model approved for that, while the same question without one is answered. A company id a
document asks for does not change the answer's company scope; a document cannot unlock a tool
the reader lacks the permission for. Ownership and company scope are re-checked on every
read, and a file whose company the reader has since lost is listed as withheld with its
contents blanked.

**And the title, which is the reader's own question.** Every turn is re-authorised on each
read and replaced with a notice when its companies are no longer in scope — but the title sat
above those notices and in the conversation list, returned raw. "Why did Al-Faisal's margin
drop in November?" names a customer of a company; a response that refuses to show the turns
and then prints their subject at the top has refused nothing. The scope is stamped where the
title is written — `ai_conversations.title_company_ids`, set by the question that named the
conversation and re-stamped on a rename, because the conversation's own `company_ids` is the
scope at `start()` and a reader who gained a company and titled a later question there would
otherwise be judged against a scope that question was never asked under. `title` comes back
null with `title_withheld` true, and both clients say so rather than drawing "Untitled": a
conversation that has a name the reader may no longer be told is not a conversation that was
never named.

**On the clients.** The web shows a tray above the composer: one line a file, a tick for the
files this question is about, the state of anything that could not be read, and the warning
for anything that tried to instruct the assistant. The handset shows a chip a file with a
count, and a sheet with the same detail — a phone pattern for the same decision. Both show,
under a past question, the files it carried. Photographed in both languages and both themes:
`tools/screens/shots/assistant-files-*` and `mobile/test/shots/assistant-files-*`.

50 tests across `AttachmentReaderTest`, `AttachmentApiTest` and `AttachmentAnswerTest`, and
17 on the handset in `mobile/test/assistant_files_test.dart`.

## 10b. Questions asked out loud

§33 asks for voice input and output in Arabic and English, a visible recording indicator, and
minimal retention. The two halves are answered differently on purpose.

**Hearing goes to the owner's own gateway.** Every handset and browser ships a speech
recogniser, and every one of them is somebody else's service: Android's `SpeechRecognizer`
and Chrome's `webkitSpeechRecognition` both send the audio to Google. A spoken question here
is *"how much does Gulf Trading owe us"* — a customer's name and a figure — so using the
built-in recogniser would put business speech in front of a provider the owner never approved,
past the outbound policy, with nothing in Premier able to see it happen. The recording is
posted to `POST /ai/conversations/voice/transcribe` instead, which routes it through the same
gateway, the same approvals and the same budget as every other model call. A test on each
client reads its own source and fails if a device recogniser ever reappears
(`voice.test.mjs`, `assistant_voice_test.dart`).

**A recording is confidential, and there is no reduction path.** Audio cannot be minimised:
a name spoken aloud is still a name, and `Minimiser` works on text it can tokenise. So
`Recordings::hear()` classifies every recording `CONFIDENTIAL` outright and asks the router
for a model that will take it. Under **protected privacy mode — the default — a hosted
provider is capped at `internal`, so no hosted provider can hear a recording at all.** This
is the policy working, not a defect, and it has a consequence the owner has to act on: voice
input needs a transcription model running on their own hardware. `VoiceTest` pins both halves
— the hosted refusal names protected mode, and a local provider is accepted.

**Speaking is done by the device.** Reading an answer back is the opposite case: the words
have already been composed by Premier and shown on the screen, and sending them out again to
have them read would be a second disclosure for no gain. The browser's `speechSynthesis` and
the handset's `flutter_tts` do it locally. Prose, notes, lists and figures are read; a table
is not, because a table read aloud is noise. Both clients compute the spoken text with the
same rules, and a test on each asserts the same sentence comes out.

**Nothing is kept.** The upload is streamed from the request's temporary file, the transcript
carries no field that could hold audio, and the handset deletes the recording whether the
upload succeeded, was refused, or was abandoned before it started. Three tests check the file
is gone on disk afterwards. A recording never becomes an attachment, never becomes a message,
and the one row it leaves behind is the `ai_spend` entry with `purpose = 'voice'` — which a
test reads to confirm it holds no filename.

**The words are handed over, never asked.** The transcript lands in the composer, unsent,
under a sentence that says to read it first — on both clients, in both languages. A recogniser
that hears one customer's name as another must not produce a confident answer about the wrong
company with nobody in a position to notice. `confirm_before_asking` is reported by
`GET /ai/capabilities`; it is the server's decision, not a client's manner. If the model
reports a language other than the one the reader chose, that is said plainly — *"Heard as
⁨Arabic⁩, which is not the language you chose"* — capitalised and bidi-isolated identically on
both clients.

**Limits and refusals.** 25 MiB and 120 seconds, both reported by `GET /ai/capabilities` and
read from there by both clients. Ten container formats are accepted, the extension is checked
and then the first bytes are sniffed, so a `.webm` that is really an executable is refused for
what it is — before anything is sent anywhere. A recording under 256 bytes, or one the model
returns nothing for, is refused as silence rather than passed on as an empty question.

**One recording, one way to end it.** The strip says the word *Recording*, carries a clock
that stays left-to-right in Arabic, a level that moves with the reader's voice, **Discard**
and **Stop**. The control that started the recording does not also end it: two stop buttons in
two places is how a reader ends up pressing neither. Photographed in both languages and both
themes: `tools/screens/shots/assistant-recording-*` and `assistant-transcribed-*`, and
`mobile/test/shots/assistant-recording-*` and `assistant-transcribed-*`.

**A permissions header had to change.** The browser refuses `getUserMedia` outright when the
document's permissions policy forbids it, and Premier was sending `microphone=()`. It now
sends `microphone=(self)` — this origin only, never `*` — and `HardeningTest` pins that
alongside `camera=()`, `geolocation=()`, `payment=()` and `usb=()`. The screenshot harness
found this, not a reading of the code.

24 tests on the backend in `VoiceTest`, 18 on the web in `voice.test.mjs`, and 26 on the
handset in `mobile/test/assistant_voice_test.dart`.

## 10c. Asking about what is on the screen

§33 asks for "Analyze this product", "Explain this sales decline", "Analyze this customer" to
exist inside the modules; §42 asks for the assistant to open as a contextual side panel as
well as a full page. **Ask about this** sits on product, customer, supplier, order and invoice
detail, on the Statistics Centre, on a report and on the dashboard hero.

**The client sends a context, not a question.**

```
POST /ai/conversations/ask
{ "context": { "kind": "product", "id": "412",
               "range": { "preset": "last_30_days" },
               "currency": "KWD", "tax": "excluding" },
  "intent": "analyse" }
```

What it does not send is the point: no label, no reference, no question text and no company
list. `Subjects::resolve()` reads the record itself under the reader's own `CompanyContext`,
`Intents::question()` composes the sentence in the reader's language, and
`AskedAbout::manifest()` puts a server-authored description of the subject in front of the
model. A client that sent its own label could name a record the reader cannot open; a client
that sent its own question could ask for something the intent catalogue does not offer.
`askAbout.js` and `ask_about.dart` are mirrors, and a test on each side fails if either
starts sending any of the three.

**Every refusal says the same thing.** A kind that does not exist, a record in another
company, a record that does not exist, a module the role cannot open, and a metric behind a
permission the reader lacks all return one sentence on `errors.context`. Distinguishing them
would make the panel an existence oracle: *"no such record"* and *"not yours"* are different
answers, and the difference is information.

**The subject is stored, not reconstructed.** `ai_messages.asked_about` is written on the
question turn, and both clients draw the line above the question — record, reference, period,
currency — from the server's own reply rather than from what they happened to have on screen.
`POST /ai/conversations/ask` returns `data.question` as well as `data.message` for exactly
this reason.

**Bounded like any other question.** The range is capped at 1,830 days, the id must be
digits, the intent must be one the catalogue offers for that kind, and the whole thing goes
through the same budget reservation, the same outbound policy and the same tool registry as a
typed question. Nothing new reaches the model: the manifest is prose about a record the
reader may already read.

18 tests in `backend/tests/Feature/Ai/AskedAboutTest.php` (175 assertions), 11 on the web in
`askAbout.test.mjs`, and 22 on the handset across `ask_about_test.dart` and
`ask_sheet_test.dart`. Rendered on both: `tools/screens/shots/panel-*` and
`mobile/test/shots/ask-sheet-*`.

## 11. What is not here

- **No hosted transcription under protected privacy mode.** A recording is confidential
  and cannot be minimised, so the default policy keeps it away from every hosted
  provider. Voice input therefore needs a transcription model on the owner's own
  hardware, or protected mode deliberately turned off with a provider approved for
  confidential data. Until one of those exists, `GET /ai/capabilities` reports
  `voice.input: false` and neither client draws a microphone.
- **No voice other than the device's own for speaking.** Reading an answer aloud uses
  the browser or handset voice, so the range of accents and the Arabic pronunciation
  are whatever that device ships. Premier neither improves nor measures them.
- **No recognition of handwriting, of a third language or of HEIC photographs.** Printed Arabic
  and English are read from photographs and scans; figures written ٠ to ٩ are not: `[?]`
  stands for them, or no mark at all, and the file says so. `docs/RUNBOOK.md` §11 has what was measured.
- **A register's rows are never sent to a model.** A report of individual documents returns its
  shape and its totals; the rows are read in the Reports Centre. See §6b.
- **No real model has ever answered.** Every test runs against `MockChat` or a faked HTTP
  client. The pipeline is proven; no provider has been paid.
- **No provider credential exists.** The owner holds those.
- **`ai_models.supports_vision` is recorded but nothing reads it yet** beyond the router's
  capability check — no caller names it, because no request sends an image. The other two
  beside it are read on every request: `supports_transcription` is how the router finds a model
  that can hear, and `supports_tools` is required of any model a `chat` profile would route to,
  whether or not the caller asked (§4).
- **The administrative screens stay on the web**, which is the one exception §41 grants. The
  product surfaces — asking, reading an answer, the conversation list, and what needs you —
  are on all three clients, and `docs/v2/PARITY_MATRIX.md` records which picture proves each.

## 12. What the owner has to do

| # | Step | Why only you can |
|---|---|---|
| 1 | Generate `LITELLM_MASTER_KEY` and `LITELLM_SALT_KEY`, back the salt key up off-server | they are secrets and must not enter Git |
| 2 | Start the gateway: `docker compose --profile ai up -d` | |
| 3 | Add provider credentials **in LiteLLM**, not in Premier | Premier never holds a provider key; the gateway does |
| 4 | Save the gateway address and key in `/admin/ai`, switch it on, check the connection | |
| 5 | Add each provider and say what it may receive | an approval is a decision, and the record keeps your name against it |
| 6 | Read the gateway's catalogue, then price and enable the models you want | an unpriced model cannot be budgeted |
| 7 | Verify one model by generating — this is charged | nothing else proves a model answers |
| 8 | Build at least one routing profile and switch it on, and on a `chat` profile record `supports_tools` against every model in it | the assistant reads figures through tools, so a model whose tool support is unrecorded is refused rather than left to answer from its own training (§4) |
| 9 | Set a budget before any paid model is used | |
| 10 | **For voice input only:** run a transcription model on your own hardware and approve it for confidential data | a recording cannot be masked, so protected privacy mode keeps it away from every hosted provider. Without this, `voice.input` stays false and neither client draws a microphone — which is the policy working, not a fault to fix |

Until step 9, a paid model will run with no ceiling. The system refuses to use an **unpriced**
model under a budget, but it cannot invent a budget nobody set.

## 13. The tests

`backend/tests/Feature/Ai/` — **514 tests, 5,237 assertions** across 26 files, measured on
2026-12-18, all passing, all against `MockChat`, `MockTranscribe` or a faked HTTP client.
`backend/tests/Feature/Intelligence/` adds **961 tests, 8,014 assertions**. The whole backend
suite is **3,165 passing and 1 skipped**. The two clients carry their own: **218** on the web
(`node:test`) and **806 passing, 1 skipped** on the handset (`flutter test`).

These counts move with every commit, so they are dated rather than asserted as permanent. The
per-file table below was written at V2 and is a floor, not a census: it omits `AskedAboutTest`,
`AttachmentAnswerTest`, `AttachmentApiTest`, `AttachmentReaderTest`, `BreakerTest`,
`EvaluationCorpusTest`, `HistoryMinimisationTest`, `SpecialistToolsTest` and
`AiMemoryIsolationTest`. The figures above are what the suite reports.

**Most of these are component tests, and the evaluation suite is now separate and real.** §24
asks for at least 300 distinct evaluation cases with independently derived expected answers.
`backend/tests/Support/AiEvaluationCorpus.php` holds **302**, each with its own question, the
tool and arguments it should reach for, the figures expected and a `why` deriving them by hand
from the fixtures: 302 distinct `ask` strings, 302 distinct ids, 25 categories, 198 English and
104 Arabic. `tests/Feature/Ai/EvaluationCorpusTest.php` drives them against the scripted
provider and `resources/ai/evaluation-corpus.json` is the exported copy. The findings that
recorded the absence — `eval-corpus-absent` and `eval-case-count-48-of-300` — are closed in
`docs/v2.1/VERIFICATION_GAP_REGISTER.md`.

| File | Tests | Covers |
|---|---|---|
| `AiGatewayTest` | 30 | the key at rest and masked, the four states and their fingerprints, and the `mayCall` matrix: another port on the same host, `127.0.0.1.attacker.test`, `127.0.0.1@attacker.test`, `attacker.test/127.0.0.1:4000`, a container name, the private ranges, a public address, the metadata address, non-http schemes, infrastructure ports |
| `AiChatTest` | 27 | the request shape, nothing sent while disabled or refused, absent usage and absent cost read as unknown, the context-overflow and out-of-deployments traps, the rest of the status map, tool-argument parsing, and the key never reaching a message |
| `OutboundPolicyTest` | 29 | ceilings, protected mode, a local provider's exemption, a `chat` profile refusing every model that cannot call a tool while a `classify` profile is not held to it, and the case that matters most: a fallback not approved for the data is refused while the same profile still answers a lower-classified question |
| `MinimiserTest` | 16 | tokenisation, restoration, invented tokens, and `scrubContacts` against money figures and ISO dates |
| `ToolRegistryTest` | 35 | no company argument reaching a tool, permission read from the user, the call ceiling, closed schemas, figures from the engine, a grouped comparison walked as the comparison engine returns it, every wrong argument type refused by name rather than clamped or matched against nothing, never-synced and stale |
| `BudgetKeeperTest` | 22 | holds under lock, a hold counting like spend, an unpriced call settling at the estimate, rounding up, the tighter of two budgets, stale sweeping |
| `ReportAnswerTest` | 9 | a request for a report producing one: the catalogue listing only what this reader may run, an unknown and a forbidden report refused in the same sentence, a register withholding its rows, formats matching `reports.export`, the card carrying the period it ran under, and a model that merely claims to have made a report producing no card and no file |
| `ForecastAnswerTest` | 17 | the projection being the application's and not the model's: a chosen method and its measured error, a projected bucket marked `estimated` where a measured one is `ok`, the unfinished month kept out of the fit, a bucket before the imported history unavailable rather than zero, a history too short refusing with the engine's own sentence, a count metric carrying no currency, the absence of a `method` argument, a bounded horizon, a metric this reader may not see refused, another company's history absent, and a model that extends the series in prose grounding nothing |
| `FinancialAuditTest` | 23 | the seven checks, each against a ledger with exactly one defect planted in it: a move that does not balance, a line settled with a residual left on it, an invoice disagreeing with its own tax lines, a credit note compared the way Odoo records it, a foreign-currency day with no rate, what is in draft, what is dated ahead of today — plus a never-synchronised dataset reported as not checked rather than clean, a defect in another company absent from this reader's audit, and a model declaring the books clean without calling the tool grounding nothing |
| `AiControlStatusTest` | 17 | off by default, each blocker named, a narrow reader's four keys and the absence of the rest, the masked key, and `capabilities` filtered by permission |
| `AiAdministrationTest` | 25 | a public gateway refused before storage, a tick withdrawn when the address changes, discovery recording only "listed", an approval stamped, and a paid test refused twice over |
| `AnswererTest` | 36 | the twelve steps between a question and an answer: the figures come from the engine, a table says how many groups there were, a refusal is a state rather than a sentence, and no arithmetic is left to the model |
| `AiConversationTest` | 19 | memory in Premier's own database, re-checked against today's permissions on every read: a company taken away hides the turns that named it, and says how many; and a `profile` key this installation does not route refused before a conversation row is written |
| `AgentRegistryTest` | 11 | the fourteen specialists: §15's own order, all ten declarations present, no tool or permission or capability that does not exist, no two claiming one task, every routing purpose real, no profile asking for more turns than the orchestrator allows, `ceilingWith` narrowing and never widening, and a sales-only reader offered three of the fourteen |
| `TaskClassifierTest` | 11 | every classification rule, in sentences a person would type in both languages: an explicit task word beating the topic beside it, a topic beating the screen, the screen placing what the words cannot, a tie left unplaced, a specialist the reader cannot reach handing the question back, and Arabic script deciding the answer's language |
| `Intelligence/InsightEngineTest` | 19 | each detector's threshold and its arithmetic, the figures as clean strings, and the prose isolated so a currency code cannot move inside an Arabic sentence |
| `VoiceTest` | 24 | the parts the gateway is actually sent and nothing more, a recording refused to every hosted provider under protected mode, a released reservation when the gateway fails, non-audio bytes refused before anything leaves, silence refused rather than asked, and one spend row that holds no filename |
| `Intelligence/InsightApiTest` | 10 | an unknown period refused rather than failing, counts that describe what came back, a period total that keeps its own number, and a reader with no company given an explained answer rather than an empty one |

A deliberate falsification run: `AiChat::classify()` rewritten to read the status code alone
fails three tests — context overflow, the router out of deployments, and a spent budget. The
distinctions are load-bearing.
