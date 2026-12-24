# `arch`: approvals, tasks, notices, unattended work, reports, files, the trail, what a new module falls under

The `App\Domain\` of a class name is left out.

## 1. Approvals: `Approvals\ApprovalGate`

Every act answers `[Approval|null, list<string> $problems]`, keys and not sentences.
- `request($operation, User $by, array $payload, companyId:, legalEntityId:, jurisdictionId:, subjectType:, subjectId:, subjectVersion:, recipient:, note:, idempotencyKey:, consolidationGroupId:)`, by name. One of company, entity, group at most. Two at once give one request.
- `approve($id, $by, $seenDigest, $note, $qualification)`, `reject($id, $by, $seenDigest, $note)`, `withdraw($id, $by, $note)`, `supersede($id, ?$by, $note)`, `takeBack($id, $by, $reason)` (only with `MayBeTakenBack`).
- `consume($operation, $id, $by, $payload, $reference)`: the payload worked out afresh, in the transaction of the act. `standingFor($operation, $subjectType, $subjectId)`: a yes that counts now. Both ask `stillGivenBy()`: is the approver's account open, are company or entity and permission still theirs? Else `approver_may_not_any_more`, and one asks anew.
- The digest is over the payload (`ApprovalDigest::of`): put in it version, budget and currency, assumptions, responsible person, days.

A new operation: a constant and a row in `ApprovalOperation::catalogue()` (`permission`, `second_person`, `single_use`, `ttl_minutes`, `qualified_reviewer`), its name in `lang/{en,ar}/legal.php` under `approval_operation`.
A module's rule implements `DecisionRule` (`entrusts`, `objections`, `decided`), in a provider: `$this->app->afterResolving(DecisionRules::class, fn ($r) => $r->register(ApprovalOperation::X, MyRule::class))`. Beside it: `HoldsItsRecord` (`hold($request)` takes the record first, `changedSince($request, $by, $act)` asks again under the lock; `objections()` runs before it), `NamesWhoPrepared`, `KeepsStepsApart`, `HearsWhenDropped`.
Read by who has company or entity in view; a group by who holds all of it; **global by everybody**, so never file a strategy as global. Test: `ApprovalContractTest`. A route that grants carries `reauth` and `guardrail:approval.grant,<operation>`.

## 2. Tasks: one table `tasks`, `Legal\Work\TaskBoard`

`openFor(Model $subject, string $kind, array $attributes, ?User $by, ?User $assignTo): [Task|null, problems]` (`title`, `detail`, `target_on`), `assign($task, $to, $by)`, `move($task, $state, $by, $reason, $evidence)`. A module adds its kinds in a provider; board and table need no change:

```php
$this->app->afterResolving(TaskSubjects::class, fn ($s) => $s->register(StrategyPlan::class, PlanWork::class,
    new TaskKind('strategy.review', 'Review the plan', 'مراجعة الخطة', permission: P::STRATEGY_VIEW, givenWith: P::STRATEGY_PREPARE,
        severalAtOnce: false, namesSomebody: true, closesOnEvidence: false)));
```
- `PlanWork implements TaskSubject`: `scope($record)` gives `company_id` or `legal_entity_id` (neither: not opened), `title($record)` gives `en`, `ar`. As in `tests/Support/WorkOnAProduct.php`.
- `permission`: what a holder needs beside the company; `legal.view` is not needed. `givenWith`: what giving it takes. **A kind is about one class of record.** One live task for each subject and kind unless `severalAtOnce`.
- The legal inbox and its notices need `legal.view`: a module shows its holders their work itself (`Task::query()->assignedTo($id)`).
- The board writes no trail: `TaskTrail::opened($task, $by)`, `changed($task, $before, $by)`.

## 3. Whose a record can be

Approvals and tasks: one company or one legal entity, never a whole group. Over several companies the model is `SCOPE_CONSOLIDATION`: a table of members, read by who holds **all** (`ConsolidationScope`). One such thing for all of V5.

## 4. Notices: `Notifications`

- A detector: `type()`, `detect(DetectionWindow): iterable<Candidate>`, registered in `NotificationServiceProvider`. `NotificationDispatcher::dispatch(Candidate, DetectionWindow)` keeps one row for each person and `dedupeKey`.
- `new Candidate(type:, companyId:, dedupeKey:, severity:, title:, titleAr:, body:, bodyAr:, data:, deepLink:, …)`. Who may read: permission of the type, `alsoRequires`, `needsCompanies` (all), `legalEntityId`, `onlyForUserId`, `notForUserIds`.
- Older than 48 hours is dropped unless `ageExempt`, a first run is silent unless `announceOnFirstRun`. `$window->restsOnHalfReadBooks($companies)`: a reading is under way, say nothing yet.
- A type: a row of `NotificationTypes::catalogue()` with push text (no name, no figure) in both languages; a line in `WhatAnAdviserIsToldTest`; something in `routes/console.php` that runs it (`NotificationScheduleTest`).

## 5. Unattended work

- A new queue needs a supervisor in `config/horizon.php`, in `defaults` and each environment. `HORIZON_WORKS`: unset all, `odoo` only `supervisor-sync`, `everything-but-odoo` the rest, new ones included.
- A job takes numbers and never a model; `$tries`, `$backoff`, `$timeout` (under 2000), `failed()`, `uniqueFor()`. Tests: `QueueNameTest`, `QueueTimeoutTest`, `UniqueJobExpiryTest`.
- Whose data: `sec` §2, §3.
- **One turn once**, `Support\WorkTurns` over `work_turns`:

```php
$turn = $turns->claim('strategy.watch', Book::ofEntity($entity), $slot, about: "item:$id");
if ($turn === null) { return; }              // somebody has it or had it
$turns->finish($turn, ['found' => 3]);       // or fail($turn, 'reason_key'), refuse($turn, 'reason_key')
```
  Failed: again after 10 minutes, 3 times in all. Unfinished for 30 minutes counts as cut off (`cutOffAfterMinutes:` for longer). `finish` answers false to a late worker: write nothing then. `once(…, Closure)` in one; `wasCutOff(…)` in `failed()`.
- **When**: `Analytics\Support\Recurrence::turn($cadence, $at, $since, $hour, $weekday, $day, $month): ?Turn`; a missed turn is made up for once, within a bound. `$since`: when it was switched on.
- Clock: `app(Access\EntityClock::class)->today($entity)`; the business: `Analytics\Support\BusinessTime`.

## 6. Reports and exports: `Reporting`

`ReportRunner::run($user, $key, $format, $filters, $meta, $export)` for a report of `Definition\ReportCatalogue` (`permits`, `permitsFile`), `runView($user, $format, $filters, $meta, Closure $build)` for a view, `runPackage($user, $key, $format, $filters, $meta, Closure $build)` for one named in `Definition\ReportPackages`. `$meta`: `ReportMeta::build($filters, $locale, $about)`. Rights are asked again at the download. A file route ends its middleware with `guardrail:export.produce,<what>` (`GuardedDoorsTest`), `FilesLeaveByOneDoorTest`. Proof for later: `Support\CalculationArtifacts::keep(…)`.

## 7. Dashboards: `Dashboards`

Kinds in `WidgetKind::catalogue()`, `DashboardLayout::validate($widgets)` before saving, drawn by `DashboardRenderer`. A figure is a metric of the registry.

## 8. Documents: `Ai\Attachments\Attachments`

The one way in: `storeForLegalEntity($entityId, $user, $companyIds, UploadedFile)`, `storeMadeForLegalEntity($entityId, $user, $companyIds, $name, $bytes)`. A file has one owner by a CHECK (`ai_attachments_has_exactly_one_owner`) (`OneDocumentPipelineTest`).

## 9. The trail: `Access\AuditLogger`

`log($action, ?Model $subject, $changes, $context, ?User $actor, ?int $companyId)`, `logChange($action, $subject, $before, $actor, $unsaid)`. Never what somebody typed. Filed under the company or entity of its record. `TrailReaders` decides who reads: several companies by who holds all, **an entry that names none by everybody who may read the trail**. Names: `admin.audit.actions` in both dictionaries (`ActsOnTheTrailAreNamedTest`).

## 10. Switches

Operator: `config('premier.…')`. Owner: `AppSetting::get/set`. Legal center: `Legal\Capabilities\CapabilitySwitches`. `Legal\Guardrails\GuardrailGate` holds or refuses exports, approvals, drafts, tool calls.

## 11. A new module, in the order in which the guards ask

1. Folder, `ModuleBoundaryTest::BOUNDARIES` **and** `ARCHITECTURE.md` §2. `Support` and `Analytics\Support` are for everybody; modules are joined in a controller, a job or `app/Providers`.
2. Permissions: `sec` §1. Tables: `sec` §10.
3. Routes: `permission:`, the record looked up before the input is judged (404 before 422).
4. `GenerateOpenApi`: a sentence for each route in `DESCRIPTIONS`, a 201 in `SUCCESS_RESPONSES`, a 409 in `CONFLICTS`.
5. Words: `lang/{en,ar}`, `en.js`, `ar.js`, `strings.dart`. Refusals: `Http\Support\Refusal::because($problems, $catalogue, $status)`, `::notFound($catalogue)`.
6. A page: `ux` §1. `SharedServicesAreNotCopiedTest` and `DeadClassTest` refuse a second engine and a class nobody calls. No Odoo client: copy `ConsolidationNeverReachesOdooTest`.

## 12. Two at the same moment

Order everywhere: the record, the request about it, the work on it. In the transaction `HeldRow::now($plan)` (`Support`: locked, filled with what stands now), ask again, then write. Test: the trait `tests/Support/AtTheSameMoment.php`, `$this->meanwhile(fn () => …second act…)` where the first opens its transaction, `asItIsWritten(Model::class, fn)` just before the row. A reservation and a claim need one from the start.
