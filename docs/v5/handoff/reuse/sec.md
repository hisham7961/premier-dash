# `sec`: permissions, whose a request is, isolation

Paths are under `backend/`; AC is `app/Domain/Access`. "Demands" is the test that fails until the entry is made.

## 1. Permissions
- `Access/Permissions.php`: a constant and a row in `catalogue()`: `[group, en, ar, sensitive, description, description_ar]`. A parent in `refinements()`: a key whose parent is not held is dropped by itself, so never test the parent. By company: `givenByCompany()`; by legal entity: `givenByEntity()`; by an owner only: `givenByAnOwnerOnly()`; opening it to a person takes two: `thatAdminister()`.
- A role is a line in `Roles::catalogue()`; a new sensitive key goes into none. Owners hold everything. A database that runs gets the key by a migration (copy `2027_03_10_090000_who_may_consolidate_a_group_is_three_grants.php`).
- Ask: `$user->hasPermission($key)` (a key given by company: true only when held for every company of the request), `firstMissing([$keys])`, `mayReadFiguresOf($key)`, `missingForFiguresOf($key)`.
- In a job, or for one company: `CompanyAuthority::holds($user, $key, $companyId)`, `holdsForAll`, `companyIdsHolding($user, $key)`, `holdsForEntity($user, $key, $entityId)`, `holdsAt($user, $key, Book)`, `peopleHoldingAt($key, Book)`, `reaches($user, Book)`.
- Withheld is said, in both languages: `MissingPermission::of($key)` (exception, 403), `::field($key, $user)` beside an empty figure, `::leftOut($key)` inside a file.
- **Lines of the ledger are given one by one**: `Permissions::overJournals()` (tax, stock, cost of sales, owners and loans, reconciliations, details of an entry, sensitive files), by company, on no role. An amount beside Odoo's own costs what `ComparedWithOdoo::permissionsFor($measure)` says; `lacks($reader)` answers per company.
- **Less than the person holds**: `app(AuthorityCeiling::class)->within([$keys], fn () => …)`. No right outside the list is held by anybody inside it, an owner included; it gives nothing, nests by intersection, and a queued job runs without it. Put in what each key refines. What an owner alone may do without a named right is asked by `$user->actsAsOwner()`; `is_owner` is left for whose companies and records something is. Where nobody reads, ask `opens($reader, $key)`, `missingForFigures($reader, $key)` or, for a company, `Needed::holds($reader, $keys, $id)`: they answer for nobody too. Whether the word of a third person on record still stands is `ofTheirOwn(fn (): bool => …)`, and each place that asks it is counted. What `within` answers is read by then: no query, resource, view or streamed file. What is found under a ceiling is not written down for everybody unless the list holds all it rests on (`DecisionDesk::lookAgain()`).
- Giving authority: `Escalation::beyond($actor, $keys)`, `beyondFor($actor, $key, $companyIds)`, `isOwnAuthority($actor, $subject)`. **Companies are authority too**: `Escalation::companiesAfter($actor, $asked, $had)` is the list somebody has once a form is saved, `companiesBeyond(…)` what the actor may not give. Nobody but an owner opens a company they do not hold. A page about people names only what its reader holds (`CompanyContext::heldBy($reader, $ids)`) and counts the rest.
- Route: `permission:a|b` is any of; two entries are both. Then `reauth` (password), `reauth.strong` (password and code), last `guardrail:<operation>,<what>`.

Demands: `PermissionCatalogueTest` (both languages, in a migrated database, asked for somewhere), `PermissionOpensWhatItSaysTest::OPENS`, `RouteGroupPermissionTest` (`SERIOUS` keys ask `reauth`), for a key by company `AddressesSayWhoseTheyAreTest`.

## 2. `CompanyContext`: which companies is this request about?
- From `?companies=1,2|all`, else the saved choice. More than one costs `reports.view_combined`.
- `ids()`, `first()`, `isEmpty()`, `isSingle()`, `allows($id)`: in view. `isGranted($id)`, `grantedIds()`: held, in view or not. `connectionIds()`, `allowsConnection($id)`: Odoo accounts.
- In a job `runOver([$ids], fn)`; for a person `resolve($user, $asked)` first, because grants may be gone. HTTP never calls `runUnscoped`. Before `resolve` a scoped model answers nothing.
- Models: `CompanyScoped` (company_id), `ConnectionScoped`, `LegalEntityScoped`. **Not scoped, narrow by hand**: AiConversation, AiMessage, AiAttachment, AuditLog, Dashboard, Notification, NotificationRule, ReorderDecision, SalesTarget, UserCompanyAccess, ProductBrand (one list for all).

Demands: `HttpCompanyScopeTest::ALLOWED` for a scope taken off in `app/Http`; `EloquentScopeUnwrapTest` (never `getQuery()`, `toBase()` keeps the scopes); `DetailBindingTest` (a stranger's record is 404).

## 3. `LegalEntityContext`: which legal persons?
- From `?entities=…`, after the companies. `ids()`, `allows($id)`, `isGranted($id)`, `grantedIds()`, **`givenWhole()`**: entities of which the reader holds every company. One entity may stand on two Odoo accounts and its reader hold one of them; what is concluded over the books needs `givenWhole()`.
- In a job `runOnly($entityId, fn)`, for a person `runOverGranted($user, fn)`. `runUnscoped` and dropping the scope have to be listed in `LegalEntityScopeOptOutTest`.
- `LegalEntityScoped` holds two scopes: the entity, and `AdviserScope` (§6). The column is NOT NULL (`LegalSchemaScopeTest`).

## 4. Two Odoo accounts
A number from Odoo means nothing without its account: join and key on `odoo_id` **and** `odoo_connection_id`; on the wire `<account>:<number>` (`CounterpartyKey`). Money of two accounts is added only by a finished consolidation; engines say why not (`whyKeptApart`, `whyNothingCanBeAdded`). Demands: `OdooNumbersNameTheirAccountTest`, `BooksOfTwoAccountsAreKeptApartTest`, `ReadingsNameTheirAccountTest`.

## 5. Sessions and limits
Every request reads the rights from the database; `tokenCan` is not used. `Navigation\PageAccess` says which pages a person has (`/auth/me`, `user.pages`), and each signed-in answer carries `X-Authority`, which changes with role, permission, company or engagement. Named limiters are in `AppServiceProvider` (api, analytics, search, ai, exports, sync, outside); what costs money gets its own (`LimitsTableTest`: the table in `docs/LIMITS.md`). Inside a limiter the input is not judged yet: read text only.

## 6. Advisers from outside
- A new route is closed to them unless named in `app/Http/Support/AdviserDoors.php`; V5 names none. `WhatEachDoorGivesAnAdviserTest` fails for an open page that is on no list.
- They reach what `adviser_assignments` names. `AdviserScope` narrows the tables that `AdviserAssignments` knows; a V5 table it does not know is held only by its closed address. So where something is reached without a route (job, notice, tool, search) ask `$user->isFromOutside()` and give nothing.
- `EngagementInForce` answers what an engagement opens; `WhatAnAdviserIsToldTest` wants each new notice type in one of its lists (`NEVER_TOLD` for V5).
- Showing something outside goes through data rooms (`Legal\DataRooms\RoomGuests`), never a second way.

## 7. Kept answers
The key holds what changed (`KpiCacheVersion::of($connectionIds)`, or `::current()`), the shape (`MetricRegistry::version()`), the person's rights (a hash of `User::authorityOnRecord()`) and the scope (`CompanyContext::cacheFingerprint()`, `LegalEntityContext::cacheFingerprint()`). Copy `KpiService::cacheKey`. Never by address or company alone, never `rememberForever`. A public page is shared, what was concluded from it is not. Demands: `CachedAnswersNameTheirReaderTest`, `DEPENDS_ON_THE_READER` or `THE_SAME_FOR_EVERYBODY`.

## 8. Files, jobs, notices, conversations
- Files leave through `ReportRunner` (`arch` §6) or, for legal papers, `LegalDocumentDelivery`. `PapersAskedForByNumberTest`: a paper named by number asks whether the sender could open it.
- Jobs carry ids, look the person up again and end with a reason when nothing is left (`QueuedScopeTest`).
- `NoticeAccess::readableBy($user, $companies)` at listing, `::isFor($user, $meta)` before push and mail: put company, entity and the permission of the page into the notice.
- A question's `ReadScope` asks again at each turn. Demands: `AiToolsAreReadOnlyTest`, `OneAssistantTest`, `NothingKeptOutlivesAccessTest`.
- A name or a note on a shared view is read by everybody it is shared with; a conclusion kept in words is a row of one company.

## 9. The trail
`arch` §9. Never an amount, a key or text of a paper in `context`.

## 10. Every new thing, and the entry it must make
| New | Entry |
|---|---|
| Table | scope trait, or `EveryTableIsIsolatedTest`: `SHARED` (no column could say whose), `ONE_PERSONS`, `THROUGH`, `HELD_BY_ITS_READERS` with the test that holds it |
| Table with `legal_entity_id` | `LegalEntityIsolationTest`: `scopedModels()`, `strangersRecords()`, `oneOfEachFor()`; `ConnectionRetention` if it points at a row of the mirror |
| Route with `{record}` | 404 in the same words for a stranger's as for none, before 422; parent and child checked |
| Filter with a number | `NARROWED_BY` or `HOW_MUCH` in `LegalEntityIsolationTest` |
| Field withheld from some | `WITHHELD`: count, order and total give nothing away; sorting by it needs the right |
| A right read from the account itself | `EveryRightIsAskedUnderTheCeilingTest::PASSES_IT_BY`, with what for |
| Permission, notice, export, cache, queue | §1, `arch` §4, `arch` §6, §7, `arch` §5 |
| Page, key of a dictionary | `ux` §1, §3 |
| Tool of the assistant | `ai` §4 |
| Outward act | `ExternalActionBoundaryTest::OUTWARD`; V5 has none |
| Security test | stands in `docs/v4/SECURITY_TEST_MATRIX.md` (`SecurityTestMatrixTest`) |

Helpers in `tests/TestCase.php`: `seedPermissions()`, `seedCompanies()` gives [account, first, second], `seedTwoConnections()` gives [alpha, a1, a2, beta, b1, b2], `userWith([$keys], [$companyIds], $isOwner)`. Prove each door with a stranger of the **other** account whose rows have the same Odoo numbers.
