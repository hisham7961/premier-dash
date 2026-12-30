# df0: finance, the group and cash (22 pages) — notes of whoever holds the tree

## 29 December

**What stands.** All 22 pages were looked at in Arabic light at 1440 and 390, and most of them in English and dark as well.
Finance and the cash plan were also seen at 834 and 1180, for a reader without the cash forecast and for one without rights.
Their lines are in `docs/design/coverage/done/finance.df0.json` and `treasury.df0.json`; what moved is in
`docs/design/pages/finance.md` under "What moved where".

**Looked at and left in their order**, because it answers the question already: `payments`, `account-kinds`,
`consolidation.reports`, `consolidation.entries`, `consolidation.structures`. The statement of `consolidation.report` has no
column of amounts for each company, because the server sends none.

**What was settled.**
- What is owed by age is said once on a page: figure, posts, exact amounts (`marks/Ages` with `:named="false"`, the page names the bands).
- A course that is withheld keeps its room and stands with the server's reason in it.
- The usual state has no word in a list (not yet paid, matched, approved, amounts agree); only the exception speaks.
- What waits is lime with a count of dots, one piece a window.
- A paper in force leads with the day it counts from, a draft with the act that waits.
- Every word on hatching has a plate, also the names of the steps of a course.
- A place the server does not tell leaves the name of a tax without it.

**How to look.** `bash /tmp/premier-v4/tools/dev.sh df0 8507`. Good addresses: `/invoices/1100`, `/payments/702`,
`/finance/consolidation/1` and under it `reports/2` (combined), `reports/3` (formal), `reports/2/lines/16`,
`reports/3/lines/31` (draws the waterfall), `reports/2/parts/47`, `entries/1` (approved), `entries/2` (draft),
`structures/1`, `policies/1`, `charts/1`. Pictures with motion off: the last bar of a waterfall is still growing after three seconds.

**The database of this tree has changed by hand**: one planned receipt waits for approval, one pair was verified and
structure 2 is a draft. Approving a plan asks for the password again; it was not given, so the dialog that takes a plan out
was seen with the plan read as approved in the browser alone.

**What is left.**
- The proofs handed over last have to be read (`told.sh`, then `left.py`), and what they name put back or given a reason.
- `consolidation.structures`: an earlier proof says that starting a new version was not asked of the server in one window. Pressed by hand it is asked, with the members and the day.
- On a phone the sheet of "Ask about this" lies over the buttons to the record before and after; the proof names it, and closing the sheet gives them back.
- `AskButton` on the azure of a payment stands at 4.49 to 1 at its lightest place; its ground is a shared token.
- `frame` in the earlier proofs belongs to the shell and not to these pages.

## 30 December: judged `finance`, `invoices`, `invoice`, `payments`, `cash-flow`

- `treasury` has no page called `cash`; the page is `cash-flow`.
- Where the horizon ends at its lowest, the lowest and the closing balance are one figure under both names. On a phone the basis and the case stand over the lead and not past the edge of the bar.
- The due day of an invoice is open while the server counts no day over and something is owed.
- A picture taken within a second of opening can show a drawing half laid out while the machine is busy; `document.getAnimations` and a second look tell.
- Proofs 52637813586 and 52625026097 are read for these pages; 52645410697 holds them as they are now.
- Left: to a reader without balances the table of `cash-flow` says "not available" in two whole columns.

## 30 December: judged `consolidation` and every page under it

- An amount that goes into the report as the books have it has a line under it and no second block (`parts/47`); one that was turned has both (`parts/49`).
- The reason of an entry is read once on `consolidation.entries`, beside its proof. Nought is `0` in every row of a statement, totals too.
- A new structure was pressed while no draft stood: the server is asked with the members and the day, and the reason is in `known/`.
- In `ReportLead` a class of the page must not be called like the root of a part in it: `whole` took the margins of `Ring`.
- Ways of a paper that this world does not hold (waiting for me, waiting for others, a draft of the accounts, a reversal in draft) were seen with the answer changed in the browser.
- Left: with no entry at all `consolidation.entries` says "No entries yet." and no word of what would be one; the act stands over it.
