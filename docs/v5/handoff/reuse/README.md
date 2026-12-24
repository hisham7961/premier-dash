# What there is, for the engineers of V5

One sheet for each field, at most 9 KB. Read those your brief names, once; look into the code where you call it. `Class::method` names a method, static or not. The lead keeps them true.

| Sheet | Holds |
|---|---|
| `arch` | approvals, tasks, notices, unattended work and turns, reports, documents, trail, switches, what a new module falls under, two at once |
| `sec` | permissions, company and entity of a request, advisers, kept answers, the entry every new table, route, field and test must make |
| `ai` | asking, specialists, tools, what may leave, budgets, reading the web, findings, voice |
| `fin` | a figure and its reasons, money, periods, queries, forecast, cash, what-if, budgets, statements, books kept by hand, groups, subscriptions |
| `tax` | places, law in force, entities, expansion, tax, deadlines, risk, product rules |
| `odoo` | the mirror, the end of a reading, coverage, units, products, customers, suppliers, stock |
| `ux` | the pattern of a centre, a new page, loading, figures and charts, forms, the tests of a page |
| `perf` | how to measure, what is kept, rules for a page, a guardian and a history |

What was most often got wrong:
1. **A figure without its unknown.** It ends with `asSureAs()` of all it came from, and a missing part is named, not nought (`fin` §1).
2. **A sum over accounts or currencies**, or a quantity over units. Only a finished consolidation adds across accounts (`sec` §4, `odoo` §4).
3. **A right that was asked earlier.** Tool, job, export, notice, kept answer and approval ask when they are read or used; who gave a yes must still be allowed to (`sec` §7, §8, `arch` §1).
4. **A stranger's number** looked up without its company, or judged after the input. 404 first, in the same words as for none (`sec` §10).
5. **What was read before the transaction**, and a turn taken twice or lost. `HeldRow::now()`, `WorkTurns`; the day is the company's own, not the server's (`arch` §5, §12).
