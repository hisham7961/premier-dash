# `ai`: asking, specialists, tools, what may leave, what it costs, reading the web

Paths are below `backend/`; the `App\Domain\` of a class name is left out. AI money is USD, exact decimal strings.

## 1. One answerer, one door
- `Ai\Chat\Conversations::ask(User $user, CompanyContext $companies, AiConversation $c, string $question, $locale, string $profileKey = 'chat', array $attachments = [], ?AskedAbout $about = null, ?ReadScope $earlier = null): AskedTurn` (`->question`, `->reply`). `start($user, $companies, $locale, $title): AiConversation`. **Call this, not `Answerer`.**
- HTTP: `POST ai/conversations/ask` (`ai.use`), for both clients. At most 6 turns, 90 seconds.
- `OneAssistantTest` lists who may hold `Conversations` and who writes a system message; it refuses a class `*Agent` or `*Orchestrator` outside `Ai\Agents` and a second table called conversation, chat, transcript or memory.

## 2. A specialist and a role
- One `new AgentProfile(...)` in `Ai\Agents\AgentRegistry::build()` with a constant: `key, label, labelAr, purpose, tasks, permissions, tools, capabilities, sensitivityCeiling, maxTurns (6 at most), deadlineSeconds, budgetKind, outputSchema, evidence, routingPurpose, instructions`. A task belongs to one profile. There are 22; purchasing, decisions, concentration, scenario and forecasting are among them.
- `TaskClassifier::classify(…)` goes by weighted words in both languages, without a model: words and a case in `TaskClassifierTest` for a new task. `AskedAbout::forTask($task)` forces one.
- A role is a row of `ExecutiveRoles::all()`. Demands: `AgentRegistryTest`, `AiBenchmarkCoverageTest`, `ToolTextCountTest`.

## 3. The review by the executives
- `Ai\Executives\ExecutiveReview::ask(LegalEntity, User $by, array $given): LegalExecutiveRun`, in the queue by `carryOut`; read by `ReviewRead::of($run, $reader)`.
- Its steps are classes: `ExecutiveStep {key, role, task, needs, opens, take(StepAt): StepTold}`; `StepTold` gathers `figure($key, Metric, $basis, …)`, `found($code, …)`, `doubt($code)`, `restsOn($ruleVersionIds)`. Figures stand without a model; `SpecialistWords` adds words afterwards.
- Limits: one legal entity, seven fixed steps, no options, no dissent. No register of decisions exists. Copy the step, not the tables.

## 4. Tools
- `Ai\Tools\AiTool`: `key(), purpose()` (English), `schema(), permission(), ceiling(), run(array $arguments, ToolContext $context): ToolResult`.
- `new ToolResult(data:, classification:, entities:, sources:, note: ['en', 'ar'], doubted:, offers:)`. Only `rows, totals, comparison, findings` in `data` count as measured; a figure elsewhere is told as not found. `offers` is the only way to an act: a link the person follows.
- **Whoever is called by name in `data` stands in `entities`** as `['kind' => 'supplier', 'id' => 7, 'name' => '…']`, kind from `Minimiser::KINDS`, and in `sources`; else the name leaves in clear. A new kind is a row there. An `Insight` says it in `named:`, a `Quality\Finding` by `->naming([...])`.
- Registered in `AppServiceProvider` (`new ToolRegistry([...])`) and in a profile's `tools`. `invoke()` asks the permission at each call, 12 calls at most. **Where no company is in view (a planned one, own books) only `legal.` tools are open.**
- Refusal: `throw ToolRefused::notPermitted(…)`; unavailable is a state with a reason, never an empty list.
- Demands: `AiToolsAreReadOnlyTest`, `ToolRegistryTest`, `EvaluationCorpusTest` (every registered tool is heard on the seeded company, and each name it says is declared), `FindingsCallNobodyByNameTest` for detectors.

## 5. What leaves, and how a model is called
- `Privacy\OutboundPolicy::decide($classification, AiModel, ?$profileCeiling)`: the lowest of provider's approval, profile's ceiling and protected mode (on: a hosted model gets at most `internal`, names as references). Order: public, internal, confidential, restricted.
- `Privacy\Minimiser`: `learn($kind, $id, $name)`, `apply($text)`, `restore($text)`, `surviving($text)`. A name a person types leaves as typed, unless a tool returned it.
- Every caller without a conversation (whole example: `Ai\Research\RuleDrafter::from`):

```php
$choice = $this->router->choose($profileKey, Classification::PUBLIC);      // tokensIn:, tokensOut: pass over what is too dear
$held = $this->budgets->reserve($choice->model, $payer, $in, $out, $purpose);
try { $answer = $this->chat->complete($choice->model->gateway_name, $messages, ['max_tokens' => $out]); }
catch (Throwable $failure) { $this->budgets->closeAfter($held, $failure); throw $failure; }
$this->budgets->settle($held, $answer->cost, $answer->promptTokens, $answer->completionTokens, $answer->callId);
```
- Ask `isMock()` first; always `max_tokens`. The router keeps the owner's order.
- Foreign words go in through `Attachments\Quoted::scan/defuse/envelope($name, $description, $text)`, as data.

## 6. Usage, cost, limits: `Ai\Budget\BudgetKeeper`
- `reserve(AiModel, User, int $in, int $out, ?string $purpose, int $webSearches = 0, ?string $ceiling = null): Reservation`; further turns `hold($reservation, $model, $user, $in, $out, $ceiling)`, after each `answered($reservation, Charged)`, at the end `close($reservation)`. One call: `settle(…)`.
- **After a failure only `closeAfter($reservation, $failure)`**: what had left is settled at its price or estimate, the rest given back (`WhatAQuestionMaySpendTest` reads the code for it).
- `standing(AiBudget)`: limit, committed, remaining. Two at once queue.
- Ledger `ai_spend` (model, user, state, estimated and actual cost, `cost_known`, tokens, purpose): no company, module or pages. `ai_budgets`: scope global or user, daily or monthly.
- **Without a budget a chat is allowed and unlimited**; legal research refuses (`ExplainsChanges::canBePaidForBy`). V5 takes the second way. Unknown price under a budget: refused.

## 7. Memory
- A conversation belongs to one person. `Chat\ReadScope::permits(AiMessage)` judges each old turn again: companies, entities, permissions, papers. A lost right withholds the turn and keeps it from the model.
- `Legal\Workspace\Memory\CorporateMemory::of(LegalEntity, User, array $kinds, $from, $to, $page, $perPage)` over `MemoryStore {kind, events, read}`; it keeps nothing itself. Decisions are one more store there.
- Unattended work as a person: `Legal\Officer\OnBehalfOf::run($userId, $entityId, $permissions, callable)`.

## 8. Reading the web
- **The way out, for everybody** (`Support`): `PublicAddress::is($ip)`, `whyNot($ip)`; `PublicRequest::optionsFor($url)` looks the name up once, judges every address and pins the connection to what was judged; it throws `AddressRefused`. `CappedBody` ends the connection at a ceiling, also for a body that unpacks into a large one:

```php
$page = new CappedBody(2_000_000);
$response = Http::withOptions($out->optionsFor($url) + $page->options() + ['allow_redirects' => false])->get($url);
$body = $page->of($response);     // null, and $page->overflowed(), when it was too long
```
  Each redirect is a request of its own, judged anew. Never `'stream' => true`: that drops the pin. The options empty `proxy`; an operator's own is put over it on purpose and then looks the name up itself. In tests every name has a public address. `OnlyOdooReachesInsideTest` tries each way out against an address inside.
- Law: `Legal\Fetch\SourceFetcher::fetch(LegalSource): FetchOutcome {ok, reason, status, body, contentType, finalUrl, hops}`; `Legal\SourceRegistry` (`register, review, allowFetch, recordFetch, recordVersion, requestAcceptance, accept`).
- Search: `Legal\Fetch\Search\SourceSearches::ask(Jurisdiction, $subject, $language, User)`; its port `FindsOfficialPages {whyNot, find}` is answered by a model with web search.
- Drafts of rules: `Legal\Packs\Research\PlaceResearch::ask(Jurisdiction, $subject, User, …)`.
- Reading any text, for every module: `Support\Reading\HtmlText::of($html)` (hidden parts left out, but not what a style sheet hides), `TextComparison::between($before, $after)`, `DatesInText::names($original, $day)` (is this day named in the passage in full?), `AmountsInText` (figures with their currency), `Folded` (one spelling to match against, the original to quote from), `SourceDigest` (what was stored, and what it says without its typography).

## 9. Briefings and findings
- `Intelligence\Insights\InsightEngine::detect(MetricContext, User)`: insights, unavailable, withheld. 17 detectors, all without a model. `Insight {kind, severity, direction, title, body, figures, method, companyIds, weight, named}`; a new field changes `InsightCache::SHAPE`.
- Notices `daily_summary` and the executive brief (a pointer, made for each reader) exist; no stored briefing, no archive, nothing weekly. PDF of own HTML only: `ReportWriter::printed($html)`.

## 10. Benchmark and voice
- `Ai\Benchmark\BenchmarkRunner::plan($user, $models, $categories, $companyIds, …, authorisedBy:, budgetMicros:)`, `advance($run)`, `stop($run)`. A paid run needs a person who allowed it and a cap.
- `Ai\Voice\Recordings::hear(UploadedFile, User, ?$language): Transcript`, `available()`. Speech to text only.

## 11. Without a provider
`GET ai/status` gives `ready`, `blockers`. All engines, insights, source checks and the evaluation of law work without a model.
