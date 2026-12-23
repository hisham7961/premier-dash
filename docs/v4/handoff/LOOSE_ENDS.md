# Loose ends

What an engineer saw in somebody else's part, and nobody has yet. The lead takes a line out when it is settled. `mend` has a list of its own (`reports/mend-list.md` once it is handed in); nothing stands in both.

| # | What | Seen by | State |
|---|---|---|---|
| 2 | Whoever may approve a change of tax settings and has no `legal.view` gets no notice that one waits: the type `legal_approval_pending` asks for `legal.view` and leads to `/legal/approvals`. The same for a cash plan and a purchase. | d3 | piece `work` was told by its brief; see at its hand-in |
| 4 | Web, steps of forming and closing (`useLifecycleActs.js`, `CaseSection.vue`): a correction opens empty with today as its day, so the earlier day and an extra document are lost unless given again; none is offered once the work is finished; a tax registration that is over is offered. The phone does each of them right and can be copied. | acts | given to `company` |
| 5 | Web, decisions (`useDecisionActs.js`, `ProofSection.vue`): what needs `legal.approve_actions` is offered to every writer and then refused; the day of filing is not marked as needed; a title in Arabic alone is sent and refused; the notice about the last proof of existence is not shown. | acts | given to `company` |
| 9 | Phone: `account_roles_screen.dart` draws a `LinearProgressIndicator` of its own, which `legal_shared_parts_test` does not allow: `UnderWay` in `act_sheet.dart` is what says that something takes longer. | the lead | open |
| 10 | Phone: `_Change` in `change_screen.dart` and `_Source` in `source_screen.dart` are longer than the 520 lines `legal_shared_parts_test` allows a class. | add, run | open |
| 11 | Web: a refusal by the malware scan is said twice under the form of the books: `ScanUploads.php` puts it into `details` and into `errors`, and `refusedFields` in `lib/refusals.js` joins the two. | add | open |
| 12 | Web: `OnboardingList.vue` says "Started by , last touched on" where nobody is recorded. | add | open |
| 13 | `Quality/Checks/StaleRecords.php` puts the technical name of a step into its sentence. | v1 | open |
| 14 | Both clients: the cash page says "Reached on" with the first day of a week or a month, which can lie before today. | v1 | open |
| 15 | Phone: on eleven pages the main button does nothing until their list has arrived. | v1 | for `pages` |
| 16 | `WordsOfCodesTest`: `legal.books.months.why`, `legal.crossBorder.dealing.customer`, `legal.letter.deadline.missing` (web) and `legal.duty.period.fiscalHalf*` (phone) are not on its lists. | run | open |
| 17 | R30.14, the review of the assistant on a schedule, has no test. | v1 | open |
| 18 | `FiledTax::firstHandedInOn()` opens the books of `company_id`, which a return without a company on Odoo does not have. | the lead | `own` has the file open; see at its hand-in |
