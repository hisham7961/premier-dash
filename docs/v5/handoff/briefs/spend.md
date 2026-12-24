# `spend`: what research and models may cost
Migrations `2027_06_03_*`. Paragraphs §23, §30 (budgets). Directive §7. Sheet `ai` §5, §6. Document: S32.9 (its first half; the evaluation is written by `cso`).

- One ledger of money stays `ai_spend` through `BudgetKeeper`: it gains company, module and units; budgets gain the scopes company, module, company and module. The reservation is taken before the call under the lock that exists, for every budget that applies, and settled after it (`reserve`, `hold`, `answered`, `close`, and `closeAfter` for a failure are there: `ai` §6; widen them). A paid search service writes the
  same ledger. **No enabled budget, no paid call**, for every research caller.
- Limits in kind (pages, bytes, seconds, renders, searches) are `research_budgets` and `research_usage`: by run, day and month, by company, watchlist and module, reserved the same way. The class behind `Research\Allowance` is yours. Free reading has sensible defaults that an administrator changes.
- Currency of a budget is said; provider money is USD and is shown as such and, beside it, in the company's currency at the rate of the day where one is on record.
- A budget is asked for by whoever holds `strategy.manage_research` and approved through the gate (`research.budget.approve`); an owner alone may do both in one step with the password.
- Used up: pause, go down to the free way, queue for the next day, or ask: as set. Never to another paid provider by itself.
- Which model: `Router` keeps its order; add the proposal of a better model for a purpose from the benchmark (quality, cost, speed, languages, privacy), which a person accepts. With fewer than the needed results it says that it cannot propose.
- Page "Research budget and use" (`/strategy/budget`): limits, what is left, reported and estimated cost apart, cache hits, retries, by company, module, provider and day, expected use to the end of the month with its method, pauses (all, one company, reading only), outages.
- Tests: two reservations at the same moment on the last cent; a failure after payment; a month that ends during a run; one company never sees or uses another's; no budget means free only.
