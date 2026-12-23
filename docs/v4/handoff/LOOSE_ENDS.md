# Loose ends

What an engineer saw in somebody else's part, and nobody has yet. The lead takes a line out when it is settled. `mend` has a list of its own (`reports/mend-list.md` once it is handed in); nothing stands in both.

| # | What | Seen by | State |
|---|---|---|---|
| 1 | An entity with one open request cannot be put back from a backup: `EntityRestore` leaves the request out, and a notice, an override or any record whose key refuses then stops the whole restore. Tried with a notice: waiting, refused; decided, put back. | d4 | open |
| 2 | Whoever may approve a change of tax settings and has no `legal.view` gets no notice that one waits: the type `legal_approval_pending` asks for `legal.view` and leads to `/legal/approvals`. The same for a cash plan and a purchase. | d3 | piece `work` was told by its brief; see at its hand-in |
| 3 | Overrides of a person are saved as a whole, so an administrator who does not hold a permission an owner gave that person is refused on any save about them. | d3 | open |
