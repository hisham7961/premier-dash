# `bridges`: feasibility, law, own books, tasks
Migrations `2027_06_04_*`. Paragraphs §4, §16 (feasibility), §18 (figures). Sheets `fin` §6 to §14, `tax`, `arch` §2. No page of your own.

1. `Intelligence\Feasibility` as in the architecture page §4: plan, engine, cases, sensitivity. Everything by hand-worked examples in the tests: an even series, a loss that never pays back, two changes of sign, a payback inside a month, a residual value, working capital that comes back, currencies converted
   at a stated day's rate, a month without an amount (unknown, not nought), a rate to discount that nobody gave (no NPV, and why). Profit and cash are two lines. No default rate, growth or margin.
2. `ReadsTheLaw`, answered from V4 (`Legal\Expansion`, places and their support, rules in force, obligations, tax due) for one company, one country and an activity: state, blockers, conditions, known costs with currency, what has not been researched, references with version and link. It reads for a person
   and respects their rights and switched-off parts. A country without an approved pack is "not researched", never "no obstacles". `between()` answers for two companies that belong together from the agreements, limits and transfer prices V4 keeps, for who holds both.
3. `OwnBooksFigures` from `OwnStatements` and `OwnBooks::over()`, with the state of completeness that is there (`fin` §10): turnover, expenses, profit, by month. `BooksOfACompany` from `Legal\EntityBooks`.
4. The answer to `StrategyTasks` over the task board, which takes work of other modules by `TaskSubjects::register` (`arch` §2). A kind is about one class of record, so the kinds are named by record: `strategy.plan_action`, `strategy.plan_review`,
   `strategy.incident_action` and so on, for action, review and evidence; who holds one needs `strategy.view` and the company. Tasks of the center appear in the one list of tasks of a person.
5. A series over days or months of any numbers with its forecast. `Intelligence\Forecast\ForecastEngine::project(Series, …)` does it already (method, points, accuracy on held-back data, range, refusal under four points) and `Strategy` may import it: what is missing is
   only a small door that takes dated numbers and says what it left out. Rivals and guardians call it.
