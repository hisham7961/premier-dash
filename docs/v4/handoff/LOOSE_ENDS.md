# Loose ends

What an engineer saw in somebody else's part, and nobody has yet. The lead takes a line out when it is settled. `mend` has a list of its own (`reports/mend-list.md` once it is handed in); nothing stands in both.

| # | What | Seen by | State |
|---|---|---|---|
| 1 | An entity with one open request cannot be put back from a backup: `EntityRestore` leaves the request out, and a notice, an override or any record whose key refuses then stops the whole restore. Tried with a notice: waiting, refused; decided, put back. | d4 | open |
| 2 | Whoever may approve a change of tax settings and has no `legal.view` gets no notice that one waits: the type `legal_approval_pending` asks for `legal.view` and leads to `/legal/approvals`. The same for a cash plan and a purchase. | d3 | piece `work` was told by its brief; see at its hand-in |
| 3 | Overrides of a person are saved as a whole, so an administrator who does not hold a permission an owner gave that person is refused on any save about them. | d3 | open |
| 4 | Web, steps of forming and closing (`useLifecycleActs.js`, `CaseSection.vue`): a correction opens empty with today as its day, so the earlier day and an extra document are lost unless given again; none is offered once the work is finished; a tax registration that is over is offered. The phone does each of them right and can be copied. | acts | open |
| 5 | Web, decisions (`useDecisionActs.js`, `ProofSection.vue`): what needs `legal.approve_actions` is offered to every writer and then refused; the day of filing is not marked as needed; a title in Arabic alone is sent and refused; the notice about the last proof of existence is not shown. | acts | open |
| 6 | Server: a request to a bank takes `legal.manage_entities` alone, while both clients ask for `legal.view_sensitive_parties` as well. For shares the server asks for both. | acts | open |
| 7 | Server: the notice "This was the last proof" is said also while the withdrawal is only asked for (`legal_governance.php`). | acts | open |
| 8 | Phone: two spinners that `legal_shared_parts_test` forbids, `answer_offer.dart:128` and `workspace_screen.dart:574`. | acts | with `v1`'s files; see at its hand-in |
