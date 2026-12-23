# Loose ends

What an engineer saw in somebody else's part, and nobody has yet. The lead takes a line out when it is settled. `mend` has a list of its own (`reports/mend-list.md` once it is handed in); nothing stands in both.

| # | What | Seen by | State |
|---|---|---|---|
| 2 | Whoever may approve a change of tax settings and has no `legal.view` gets no notice that one waits: the type `legal_approval_pending` asks for `legal.view` and leads to `/legal/approvals`. The same for a cash plan and a purchase. | d3 | piece `work` was told by its brief; see at its hand-in |
| 10 | Phone: `_Change` in `change_screen.dart` and `_Source` in `source_screen.dart` are longer than the 520 lines `legal_shared_parts_test` allows a class. | add, run | open |
| 15 | Phone: on eleven pages the main button does nothing until their list has arrived. | v1 | for `pages` |
| 19 | Both forms for a new record offer a duty recorded by hand without its name (`choices.js`, `compliance_form.dart`). | several | `mend` has mended it (`8913bb2a`); look on the phone |
| 20 | `RiskPapers::numbered()` repeats `DocumentLinks::numbered()`: call that one. | risk | open |
| 21 | `FinesOnTaxes` and `RiskFineView::offer` name books by `company_id` and have to take the books of a company outside Odoo too. | risk | open, after `own` |
| 22 | Over two Odoo accounts a figure counts as measured as soon as one of them was read (`FinanceMetrics::neverSynced`). | p1 | `mend` changed it (`8913bb2a`); look whether that settles it |
| 23 | The phone's findings of data quality open only pages about accounts. | accounts | open |
| 24 | No test of the server holds the legal form or the choices of a register in the lists over all companies. | wide | open |
| 25 | The evaluation corpus has no case for a figure that is an estimate. | p1 | open |
| 26 | `CrossBorder/Arrangements.php` refuses a repayment after the last day of a loan, so one that is paid back late cannot be recorded. | company | open |
| 27 | Web: a field in two languages that is marked as needed lets one language through (`stillNeeded` in `lib/formFields.js`, 31 fields); some addresses take one, others refuse it after it was sent. | company | open |
| 28 | A second certificate of one authority for one decision is refused until the first is taken back; the server takes `supersedes_registration_id`, and neither client can give it. | company | open |
