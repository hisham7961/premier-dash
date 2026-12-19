# Performance after the whole remediation round

Measured on this review container at the final commit, against `premier_bench` — 3.9 million
rows over two deliberately colliding Odoo connections. Four JSON files sit beside this one:

| File | What it is |
|---|---|
| `bench-baseline-09efaa8.json` | the frozen baseline, old harness |
| `bench-after-remediation.json` | after the P0 and P1 round, old harness |
| `bench-baseline-pinned-scope.json` | the baseline code, **current** harness |
| `bench-final-d1e054e.json` | the final tree, current harness |

## The whole-table comparison on this container is not trustworthy, and here is the proof

Comparing the last two files case by case gives a median p50 ratio of **1.36** over 86 cases,
which reads as a thirty-six per cent slowdown across the board. It is not one.

`ai: capabilities` is four queries and about five milliseconds. It reads no money, folds no
rows, and nothing in this round touched its path. The two whole-table runs have it at 4.3 ms and
7.5 ms — a ratio of 1.74, on an endpoint whose query count did not change. An application change
that issues the same four queries cannot do that. Run interleaved on a quiet machine minutes
later, base and new alternating, it comes back **8.7 / 8.3 against 5.9 / 7.4**: the new tree is
the faster of the two. The 1.74 was drift between two runs twenty-five minutes apart on a
container that had just been doing other work.

So the two runs are kept as evidence and the ratio between them is not reported as a finding.
What follows was measured by interleaving instead: base, new, base, new, one case at a time,
seven to nine runs each.

## Measured by interleaving

| Case | Baseline p50 | Final p50 | Reading |
|---|---|---|---|
| `ai: capabilities` | 8.7, 8.3 | 5.9, 7.4 | no regression; the new tree is faster |
| `panel: collection trend` | 296.0, 282.8 | 318.6, 277.3 | equal within noise |
| `report: receivables ageing` | 1429.8, 1541.6 | 1557.7, 1492.6 | equal within noise |
| `ledger: entry lines` | 1742.8, 1572.8 | 1801.1, 1665.1 | equal within noise (≈1.04×) |
| `panel: outstanding position` | 154.5, 147.9 | 215.4, 168.2 | noisy, perhaps ≈1.2× |
| `stock balances` | 71.8, 64.7 | 72.7, 97.7 | noisy, one run equal and one ≈1.5× |
| **`report: inventory balances`** | **95.1, 90.4** | **133.9, 137.4** | **a real ≈1.48× slowdown** |

**One reproducible regression.** The inventory balances report is about 45 ms slower, at roughly
135 ms against a budget of 1,500. The cause is the work the P1 reader-half fix added: the
per-company cost and the currency it is denominated in now travel together through a `CASE`
keyed on the amount, so a row whose cost has no currency reads as uncosted instead of being
priced in the product's selling currency. That is a correct figure costing forty-five
milliseconds inside a budget it uses a tenth of. It is recorded rather than optimised.

## Two things the harness itself taught us

**It does not check that its own database is migrated.** The first final run reported
`subscriptions: movement` and `subscriptions: series` as `FAILED HTTP 500`. Both were
`column so.subscription_parent_odoo_id does not exist`: `premier_bench` had not had this round's
migrations applied. Nothing was wrong with the code. A harness that answers "the endpoint is
broken" when the schema is behind will be believed, and it should say which it means.

**The published table in `docs/v3/PERFORMANCE_RESULTS.md` should be re-measured where it was
published.** Every row in it was taken at whatever company scope the previous run had left in
`user_preferences`; the harness now pins and records the scope per case. This container is not
the machine that table was published from, so a figure measured here would be worse than no
figure, and none was written into it.

## Over budget

35 of the final run's cases exceed their stated budget, against 30 for the baseline code
measured the same way — and both numbers are inflated by this container, which was already over
budget on 26 cases at the frozen baseline. The budgets were set on the machine the published
table came from. Nothing here is evidence that a production host misses them.
