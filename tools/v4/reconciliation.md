## The third pass: reconciling the matrix against what actually landed

The matrix was written early and then maintained for M1 and M6 only. Everything M2, M3, M4 and
M5 delivered stayed at the state it was given before the work started — so the file said M2 and
M3 had delivered **nothing**, while `IMPLEMENTATION_TRACKER.md` recorded both as done and named
the tables, classes, routes and tests. Both could not be right.

The concrete case that forced this pass: `R1.18` — *draft and AI-proposed rules must be
structurally incapable of activation, and activation must record the approving authority* — sat
at `planned` under M2. M1 had built it as two database CHECK constraints and M5a had built the
approval half. The requirement was not merely done; it was done twice over and the file said
nothing had started.

**What was done.** 398 stale rows were re-read against the repository and each returned a
proposed state with its evidence. Every claim was then checked mechanically rather than trusted:

- **556 cited file paths** — all 556 resolve. Four were written with an ellipsis
  (`2027_01_02_090000_...php`) and were resolved by hand to the real migrations.
- **139 cited test names** — all 139 exist, 138 in PHP and one (`R35.1`'s) in
  `resources/js/lib/layout.test.mjs`.
- **The 36 test files containing them were executed**, not read: 741 passed, 1 failed.

**The failure was real and is fixed in this same change.** `ReadOnlyGuaranteeTest` flagged
`ErrorCapture.php:67` for keeping an exception message raw. It had been failing since OPS2
landed, and targeted testing had not run that file. The message was in fact scrubbed — one call
later, inside `record()` — so the guard was pointing at a call site whose safety a reader cannot
see. Rather than silence it, the invariant it protects is now proven by a test that throws a
message carrying a host, an invoice reference, an amount and an address and fails if any reaches
the stored row (negative check 229 confirms it bites), and the exemption on the call site points
at that test.

**What moved.** 189 rows of 398. The 209 that did not move were left exactly where they were.

| | before | after |
|---|---:|---:|
| `planned` | 634 | 424 |
| `partial` | 199 | 272 |
| `implemented` | 10 | 71 |
| `tested` | 29 | 61 |
| `done` | 38 | 44 |

**What this does not mean.** 424 rows are still `planned`, and M7, M8 and M9 are genuinely
untouched — 180 planned rows between them. The reconciliation moved rows that had been built
and never recorded; it did not build anything. A `partial` still counts as nothing delivered,
exactly as the strictness note above says.
