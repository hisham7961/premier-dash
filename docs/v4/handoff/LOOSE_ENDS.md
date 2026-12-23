# Loose ends

What an engineer saw in somebody else's part, and nobody has yet. The lead takes a line out when it is settled. `mend` has a list of its own (`reports/mend-list.md` once it is handed in); nothing stands in both.

| # | What | Seen by | State |
|---|---|---|---|
| 1 | An entity with one open request cannot be put back from a backup: `EntityRestore` leaves the request out, and a notice, an override or any record whose key refuses then stops the whole restore. Tried with a notice: waiting, refused; decided, put back. | d4 | open |
| 2 | `backend/resources/js/pages/admin/TaxPage.vue` has no route: `pages/legal/TaxPage.vue` took its place. See that nothing of it is missing there, then take it out. | d4 | open |
