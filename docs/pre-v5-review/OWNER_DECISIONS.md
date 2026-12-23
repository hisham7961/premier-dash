# The nine decisions the owner approved before V5

Approved on 23 December 2026 in `docs/v5/OWNER_DIRECTIVE.md` §6 to §14. They are settled: nobody asks again. This page says how each is built, what had to be settled on the way because the
words left it open, and where the proof is. Rows N1.1 to N9.5 of `docs/v5/REQUIREMENT_COMPLETION_MATRIX.md` carry the evidence one by one.

| # | Decision | Built in |
|---|---|---|
| 1 | A sale under a tax registration abroad is treated by approved rules in force | tax position, returns, comparison of three places |
| 2 | Legal research by itself, on one research service with the strategy officer | V5 pieces `fetch`, `spend`, `lawfind` |
| 3 | An adviser from outside reaches what was assigned, and nothing else | engagements, assignments, portal |
| 4 | An expense the source does not classify stays unclassified | kinds of accounts, statements, planning, Data Quality Center |
| 5 | Sensitive accounting journals have permissions of their own | `LedgerDisclosure` and everything that reads it |
| 6 | Odoo on a private network, off until it is authorized address by address | host guard, account setup, operator's guide |
| 7 | Writing books by hand is one thing, reading statements another | own books |
| 8 | Whether books kept by hand are complete rests on evidence | own books, closing, Data Quality Center |
| 9 | Menus, links and pages follow the rights of whoever looks | page registry, both clients |

## What was settled where the words left room

1. **Tax across borders.** The question is put to the approved rules of the home country, in the kind of rule that exists for crossings; no country stands in the code. Without a rule the sale stays in the estimate, the figure stays an estimate, and the unsettled amount stands beside it. The word "double" is
   used for a possibility, never for a mistake. Input tax on purchases abroad is not touched: the decision speaks of sales.
2. **Legal research.** A source found by itself is *observed*: it may be read and watched, and it cannot carry a rule until a person has accepted it. Free, official and published first. The list of permitted hosts of the operator goes on narrowing where it is set.
3. **Advisers.** The areas of an engagement say which kinds of record may be assigned; the assignment names the record. On the day of the upgrade open reviews and papers handed over become assignments and nothing else does, so advisers see less than before; whoever manages an engagement gets one task to say what the
   adviser is to see. Totals, scores and forecasts of a whole company are closed to an adviser unless assigned by name.
4. **Unclassified expenses.** The status is called "kind not known", to keep it apart from a category somebody forgot. Known amounts stay in net profit and in all expenses, and stand beside operating expenses, not in them. Two people classify: one proposes, another approves. A period that is closed keeps its figures.
5. **Sensitive journals.** Trial balance, general ledger, balance sheet and cash flow statement are refused as a whole to whoever lacks a permission for what is in them, with the permission named: a statement with a hole in it can be solved. No role holds the new permissions; the owner does as owner.
6. **Private Odoo.** The switch of the installation stands in the server's own file and no page can turn it. An approval names one account, one name, one port and exact addresses; a changed address is refused until approved again. The gateway is described and not started.
7. **Own books.** Preparer, reviewer and approver are three people; reviewer and approver may be one where an owner said so for that company, on record; the preparer never approves. Whoever read or wrote before the change keeps that right. Nothing in the code gives a permission because a record was made.
8. **Completeness.** Five states, worked out each time and never stored as a flag. The business says what it expects to have; the platform proposes from earlier months. Entries from before the rule are unverified, not wrong. Approving the closing of a period approves the completeness of its months.
9. **Navigation.** A closed page is absent; a direct link says which permission it needs and whom to ask; a page that is open in part says which part is closed. One table on the server decides for both clients, and it is not the lock: every address, file and tool goes on asking for itself.

## How to change one later

Each is a rule in the system, not a text here: an approved rule of a country (1), a budget (2), an assignment (3), a classification with its approval (4), a grant (5, 7), an approval of a destination (6), a statement of what is expected (8), a role or a grant (9). A change of the policy itself is the owner's.
