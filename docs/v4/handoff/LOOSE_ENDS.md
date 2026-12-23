# Loose ends

What an engineer saw in somebody else's part, and nobody has yet. The lead takes a line out when it is settled. `mend` has a list of its own (`reports/mend-list.md` once it is handed in); nothing stands in both.

| # | What | Seen by | State |
|---|---|---|---|
| 2 | Whoever may approve a change of tax settings and has no `legal.view` gets no notice that one waits: the type `legal_approval_pending` asks for `legal.view` and leads to `/legal/approvals`. The same for a cash plan and a purchase. | d3 | open. What is decided on a page of its own (a cash plan, a purchase, a change of tax settings) needs a notice that asks for that page's right and leads there |
| 10 | Phone: `_Change` in `change_screen.dart` and `_Source` in `source_screen.dart` are longer than the 520 lines `legal_shared_parts_test` allows a class. | add, run | open |
| 15 | Phone: on eleven pages the main button does nothing until their list has arrived. | v1 | for `pages` |
| 19 | Both forms for a new record offer a duty recorded by hand without its name (`choices.js`, `compliance_form.dart`). | several | `mend` has mended it (`8913bb2a`); look on the phone |
| 20 | `RiskPapers::numbered()` repeats `DocumentLinks::numbered()`: call that one. | risk | open |
| 21 | `FinesOnTaxes` and `RiskFineView::offer` name books by `company_id` and have to take the books of a company outside Odoo too. | risk | open, after `own` |
| 22 | Over two Odoo accounts a figure counts as measured as soon as one of them was read (`FinanceMetrics::neverSynced`). | p1 | `mend` changed it (`8913bb2a`); look whether that settles it |
| 23 | The phone's findings of data quality open only pages about accounts. | accounts | open |
| 24 | No test of the server holds the legal form or the choices of a register in the lists over all companies. | wide | open |
| 25 | The evaluation corpus has no case for a figure that is an estimate. | p1 | open |
| 26 | `report_exports.format` and `legal_filing_artifacts.format` have no list of allowed words in the database, as other such columns have. | file | open |
| 27 | Phone: a refusal to ask what became of a filing can stand twice on the page of the filing. | file | open |
| 28 | Phone: the search by name does not know the pages under Settings, files set aside among them; the web's does. | engines | open |
| 29 | Phone: a form, a layout or a taxonomy that the search finds opens the page of filings, because setting them up stays on the web. | center | stays, unless `pages` finds better |
| 30 | Both clients set goals for three figures of sales and the budget for legal costs; the other budgets the server takes have no form. | center | open |
| 31 | The stand-ins of `LegalEntityIsolationTest` for an executive review, a tax registration, a presence, a kept working of a tax and a filing are thinner than what the engines write, so five addresses answer 500 there and two equal errors are compared. | work | open |
| 32 | A tax that is split between two accounts, or owed by the buyer, posts two lines that name one base, and the registered figures for the base of a tax add both. | lead | for the second half of the review, then to be mended |
