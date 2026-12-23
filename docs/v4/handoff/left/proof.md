1. Join `71300d9e`; it goes into `f27a9868` without a conflict. Run the tests of its last six commits first: they are the lead's failing ones.
2. Apply `left/proof-file-matrix.patch` in place of `docs/v4/handoff/left/file-matrix.patch`.
3. Record `left/proof-nine-rows.json` beside `rows/proof.json`.
4. Generate `premier:openapi` and `premier:locale-manifest`; an upgrade builds a cached configuration anew, because every connection is `QuietPostgres`.
5. The walks over every address take from 20 to 80 seconds each.
6. `scripts/isolation-gate.sh` over a database that may be emptied; then renew line 14 of docs/V4_ISOLATION_MATRIX.md and delete lines 16 and 17.
7. The four document tests say what a page wants when a test about access, an operation of the officer or a shared class is new, renamed or moved. Line numbers of ARCHITECTURE_AND_REUSE.md are 301 higher than the requirement matrix says.
8. R2.19: accept that a list is no business query, or give moving 102 lists a round with tests. Loose end 39 is settled.
9. R27.24: 371 cases and 66 about the law, counted at `71300d9e`.
10. Nobody has looked at a picture of the pages changed here.
