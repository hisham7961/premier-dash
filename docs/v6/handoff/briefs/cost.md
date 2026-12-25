# `cost` — one ledger, limits, forecast (migrations `2027_07_03`)

Paragraphs: §15, §14 (routing), §28.8. Sheets: `docs/v5/handoff/reuse/ai.md`, `../reuse/README.md` (row on money). Stands on the ground of `base`.

The ledger stays `ai_spend`, the limits stay `ai_budgets`, the keeper stays `BudgetKeeper`. They learn a neutral `Ai\Budget\ChargedTo{office, deployment, department, project, run}` beside `Errand` (`Ai` does not import `Workforce`); a budget may be set for any of them; every limit that applies is locked and reserved together before a call, and settled, given back or charged as it is today.
`Costs\Purse` (what a run may still spend, in money, tokens, pages, seconds, calls; opened from the version, the order and what holds above them), `Costs\Ledger` (actual and estimated apart, by run, order, employee, department, project, office, model, provider, tool, source; with currency, day, rate, receipt), `workforce_cost_shares` for the work of a group, `Costs\Outlook` (from real use only, with its basis, or none).
Research and models are read together. What an office spent is seen in that office only. No provider is switched on here and no price invented. Paid work is off until a budget and `workforce.manage_budgets` allow it.
Saving, §15: work without a model first, the same analysis in the same scope with the same input is used again while it is valid (by digest, rights asked again), a cheaper model only where the benchmark says it is good enough.

Pages (group Learning and Performance): cost center (office, department, employee, project, run; limits; what waits for a budget; outlook), and what a page of an employee or order shows of cost as a shared part.

Hold by tests: many at once against one limit; a limit of the office, the employee and the order together; repeats, a cancelled and a half call; a late bill; a restart; no way past by changing role, office or parent, or by cutting work in pieces; sums equal to `ai_spend` to the last digit; no call for an idle office.
