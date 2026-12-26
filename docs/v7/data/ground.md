# What a page of the center is made of

No table of its own. A page is worked out from the facts, the sources and Odoo each time it is asked, and its answer is kept outside the database until something it rests on moves.

| What is written elsewhere | Where |
|---|---|
| A file of a page, with the question, the companies and the rights it rests on | `report_exports`, `report_key` is `enterprise_view` |
| A planned file: the page, its companies and its question, never its answer | `report_schedules.definition`, `report` is `enterprise_view` |
| Which part of which page a widget shows | `dashboards.widgets`, `kind` is `enterprise_view` |

| What is held | Test |
|---|---|
| Every view of every piece keeps to the contract, whatever its company has, within its questions to the database and its time | `Enterprise\Views\EveryViewKeepsTheContractTest` |
| A brand, a source or a project of another company is not there; two companies ask for the right to see them together | `Enterprise\Views\AViewIsAskedTest` |
| An answer is worked out again after a new fact, a decision and a change of rights, and not otherwise | `Enterprise\Views\AViewIsAskedTest` |
| A block that throws harms itself, a view that throws its page | `Enterprise\Views\AViewIsAskedTest` |
| A right taken away closes a file that is made already, and a planned one is judged each time | `Enterprise\Views\AFileOfAViewTest` |
| What the web and the phone are drawn from is what the server sends | `Enterprise\Views\EveryBlockIsWrittenDownTest` |
| A dashboard keeps the name of a part and nothing of its answer | `Enterprise\Views\APartOfAViewOnADashboardTest` |
