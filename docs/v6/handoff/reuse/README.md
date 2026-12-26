# What V6 finds, and where

The sheets of V5 hold and are not repeated: `docs/v5/handoff/reuse/{ai,arch,fin,odoo,perf,sec,tax,ux}.md`. Read the one your brief names. This page adds what V5 itself left. Signatures: `python3 /tmp/premier-v4/tools/sig.py FILE…`.

| What | Where (`backend/app/…`) | Worth knowing |
|---|---|---|
| Company as V5 sees it | `Domain/Strategy/Center/{CompaniesInReach,InsideOneCompany,StrategySwitch,GroupInView}`, `Http/Support/StrategyDoor`, `Http/Middleware/{EnterStrategyCompany,EnterStrategyGroup}` | the pattern of a door: 404, permission, part of the books, off, then both contexts narrowed |
| Work on somebody's authority | `Domain/Legal/Officer/OnBehalfOf`, `Domain/Access/AuthorityInView` | rights looked up when used; the scope before comes back |
| The two officers | `Domain/Legal/Officer/{AutonomyCatalogue,OfficerRuns}`, `Domain/Strategy/Officer/{Rounds,Mandates,Pausing,HowItStands}` | states, runs, steps, mandates, quiet hours |
| The board of tasks | `Domain/Legal/Work/{TaskBoard,TaskSubjects,TaskKind,TaskTrail,WorkHolder}`, `Models/Task`, `Models/Scopes/TaskScope` | only writer `TaskBoard`; other modules register kinds with a rule; done needs a person and a moment, blocked a reason |
| Approvals | `Domain/Approvals/{ApprovalGate,DecisionRules}`, `Models/Approval` | digest of the payload, who asks does not decide, `consume` once |
| Models, words, figures | `Domain/Ai/Agents/AgentRegistry`, `Ai/Tools/{ToolRegistry,AiTool,ToolContext,ToolResult}`, `Ai/Chat/{Conversations,Subjects,AskedAbout,ReadScope}`, `Ai/Executives/SpecialistWords`, `Ai/Answer/FigureCheck`, `Ai/Privacy/*`, `Ai/Routing/*`, `Ai/Benchmark/*` | one conversation, one engine that answers, nobody else writes what a model is sent (`OneAssistantTest`); tools asked through `invoke()` |
| Money for models and research | `Ai/Budget/{BudgetKeeper,Bound,Reservation}`, `Research/Limits/{Errand,RunAllowance,BudgetsInForce,ResearchPauses}` | reserve, answered, settle, close; everything that costs has an errand |
| Turns, queues | `Domain/Support/WorkTurns`, `config/horizon.php`, `routes/console.php` | a turn is claimed once by what, whose, slot |
| The boards of decision and meeting | `Domain/Strategy/Board/{BoardRoom,DecisionDesk,OutcomeDesk}`, `Strategy/Contracts/TheBoard`, `Strategy/Office/{MeetingDesk,Briefs…}` | proposals, voices, decisions for one version, outcomes, lessons |
| Common surfaces of V5 | `Domain/Strategy/Contracts/*` | `TellsTheTower, SaysWhatWaits, IsFoundBySearch, SpeaksInABrief, TakesATurn, HearsOfAChange, StandsInThePortfolio` |
| Figures of a company | `Domain/Strategy/Figures/CompanyFigures`, `Intelligence/QueryEngine` | metrics with basis and unknown |
| Memory of the law office, of the board | `Domain/Legal/Workspace/Memory/{CorporateMemory,MemoryStore}`, `Strategy/Board/OutcomeDesk` | read, not copied |
| Records of several companies | `Strategy/Group/GroupDesk`, `Models/Concerns/PartOfAGroupRecord`, `Models/Scopes/HoldsAllItsCompaniesScope` | read by who holds all |
| Rights a record rests on | `Models/Concerns/ReadWithItsNeeds`, `Models/Scopes/NeedsScope` | `needs` is asked at every reading |
| Text of outsiders | `Ai/…/Quoted`, `Legal/Documents/Reading/DocumentText` | data, never an instruction |
| Pages by right | `Domain/Navigation/PageRegistry`, web `resources/js/lib/strategy/*`, `components/strategy/README.md`, `components/legal/README.md` | how a center is built, listed, searched and remembered |
| Worlds for tests | `tests/Support/{StrategyWorld,InventedWeb,…}` | two owners, same names and numbers |

Guards something new meets: `tests/Architecture/*` (above all `ModuleBoundaryTest`, `EveryTableIsIsolatedTest`, `OneAssistantTest`, `AiToolsAreReadOnlyTest`, `ExternalActionBoundaryTest`, `CachedAnswersNameTheirReaderTest`, `DeadClassTest`, `QueueNameTest`, `LimitsTableTest`), `PermissionCatalogueTest`, `PageRegistryTest`.
Every new address needs its line in `app/Console/Commands/GenerateOpenApi.php`.
