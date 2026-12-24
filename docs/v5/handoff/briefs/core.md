# `core`: the ground every other piece stands on
Migrations `2027_06_01_*`. Paragraphs §4, §5 (first half), §28, §29. Sheets `arch`, `sec`, `fin`.

Build §3, §4, §7, §8 and §9 of the architecture page: both modules' folders and boundaries, the switch, the two middleware groups with their loader of `routes/strategy/*.php`, permissions, the tables of `core`, `ReadWithItsNeeds`,
`Knowledge` with its value classes, `CompanyKnowledge`, `EvidenceDesk`, `CompanyFigures`, `ScoreDesk`, `PartyBook`, `StrategyTasks` (the port; `bridges` answers it), the entries of `ApprovalOperation` with one shared `DecisionRule`, `Said`, the interfaces of §4 with their tags and
values, `premier:strategy-turns` with its queue lanes, the audit names, and `tests/Support/StrategyWorld.php`.

**First commit within the first hour of your work: the interfaces, value classes, tables and the middleware, even where a service still answers its honest empty state.** Seven others start from it.

- `CompanyKnowledge::of()` for a company without a profile answers a `Knowledge` of version 0 whose gaps say what is missing: never null, never invented. Until piece `know` fills it, a version can be written with `StrategyProfileVersion::make()`.
- `CompanyFigures` runs for a person (their permissions decide) and for nobody (unattended, `CompanyContext::runOver`): then `needs` of the figure says what a reader will have to hold.
- A figure of a company on two Odoo accounts is one per account with its name; one total only where the engines allow it, otherwise unavailable with that reason.
- `Strategy` may not import `Legal`. The day of a company is `Access\EntityClock`; which books speak for it and why they cannot be added comes through the port `BooksOfACompany` (behind it `Legal\EntityBooks`), tasks through `StrategyTasks`. You write the ports of §4 with an empty answer that says so; `bridges` puts the real ones in.
- `strategy.company` answers 404 for a company the person may not know, 403 with the reason where they hold only a part of its books, 403 `strategy_is_off`, in this order.
- `ScoreDesk` is tried with figures worked out by hand: a part missing, coverage under the least, a blocker beside a high value, new weights, two models side by side.
- `PartyBook` never joins two parties on a name alone, and never takes one of our own brands, assets or companies of the same owner for a stranger.
- The gate asks by itself whether who said yes may still say it, and one turn once is `Support\WorkTurns`: both are built (`arch` §1, §5).
- In the first commit too: `PageRegistry::all()` reads `StrategyPages.php`, to which each piece adds its rows, and `Page::capability()`, which knows `off` for `/legal` only (`ux` §1), knows the switch of the center. New queues need supervisors in `config/horizon.php`.
- Architecture tests: no Odoo client, no writing outside, no `Http::` in `Strategy`, no table read of the mirror in `Strategy`, every public entry of a piece takes `Knowledge`, every `strategy_*` table is of one company.
