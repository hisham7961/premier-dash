# The owner's decisions on the pre-V4 review

Eight questions were left open at the end of the review because answering them changes a figure
or a screen rather than fixes a defect. Each had a shipped test asserting the behaviour as it
stood, so that a decision would show up as a diff rather than as a silent change of mind.

**The owner took all eight on 2026-12-19, choosing the board's recommended option in each case.**
This file records what was asked, what was chosen, and what the answer used to be — so that a
reader who meets one of these figures next year can tell a decision from an accident.

| # | Question | Chosen | Finding |
|---|---|---|---|
| 1 | Should a transfer between two of the owner's own companies be eliminated from a combined reading? | **Yes, scope-aware** | `cfo-intercompany-transfer-counted-as-a-collection-and-grossed-up-in-working-capital` |
| 2 | Should the four subscription retention rates be withheld while renewals cannot all be matched? | **Only above a material residue** | `renewal-into-a-successor-is-reported-as-total-churn` |
| 3 | Should `counterparty` keep disclosing customer names to a tax-only reader? | **No — gated** | D4 in `evidence/PHASE_D_FINDINGS.md` |
| 4 | Should an ordinary read that names a company rewrite the reader's stored selection? | **No** | `a-read-request-rewrites-the-readers-default-company-scope` |
| 5 | What becomes of the six write-only tax settings? | **Two implemented, four removed** | `six-company-tax-settings-are-write-only` |
| 6 | Should the ARPA ratio change, or be explained beside itself? | **Explained — the ratio stands** | `arpa-numerator-and-denominator-span-different-populations` |
| 7 | Should a reorder quantity respect the packaging multiple over the minimum? | **Composed, not sequenced** | `INV-suggested-quantity-is-not-a-multiple-of-the-packaging` |
| 8 | Should the handset explain a figure beside it rather than one tap away? | **Yes** | `cfo-handset-has-no-per-card-method-disclosure` |

---

## 1 — Intercompany elimination, aware of the scope

**What it was.** A reading that combines several of the owner's companies is management
aggregation, not consolidation: a transfer between two of their own companies, booked as two
journal moves through a control account, was counted on both sides. Two shapes were reachable
and both were measured. With the control account typed as a receivable on one side and a payable
on the other, receivables read 1,000 and payables 1,000 where the truth is nought. With it typed
as a **receivable on both sides** — the sister company carried as a debtor, an ordinary way to
carry one — **combined collections read 1,000.000 where the truth is nought**, under a caution
that promises it is not a collection. The second is the worse of the two: a wrong figure about
collection performance.

**What was chosen.** Eliminate the pair from the combined reading, and only from the combined
reading. A blanket suppression would also have emptied the single-company reading, and on its own
books the receiving company really did receive 1,000 against a balance somebody owed it. That is
why `FinancialAccuracyTest` asserts both halves, and why its combined expectation is now nought
while the company's own stays 1,000.000.

## 2 — The four retention rates, withheld only when the residue is material

**What it was.** A renewal into a successor contract now books only the difference and nothing as
churn, on the parent link mirrored from Odoo as an optional field. What cannot be matched is
counted as `counts.renewed_unlinked` and disclosed in words. The question was whether
`gross_revenue_retention`, `net_revenue_retention`, `revenue_churn` and `customer_churn` should be
withheld whenever any residue exists.

**What was chosen.** Publish them with the disclosure, and withhold them only when the residue is
material. Withholding on any residue would empty four cards on accounts that do not use Odoo's
renewal flow at all, where nothing is wrong with them.

## 3 — `counterparty` gated on customer visibility

**What it was.** `DimensionPermissions` classified `counterparty` as deliberately open, with the
reasoning written beside it: it is carried by the tax sources only, and gating it would remove a
column the tax reports are documented to carry. The consequence was that a holder of
`finance.view_tax` without `sales.view_customers` could learn customer and supplier names from a
tax breakdown.

**What was chosen.** Gate it. The documented column is not lost: the platform already withholds a
dimension a reader may not see, with a stated reason, and the report still runs. A reader holding
both permissions — which the owner does — sees exactly what they saw before.

## 4 — A selection is stored by a request that means to store one

**What it was.** The middleware treated the presence of a `companies` parameter as an explicit
choice, and both clients attach it to every scoped read once the reader has any selection. So a
second tab, a deep link or a background poll relocated the reader's other surfaces mid-session,
and a record list they were reading became a 404 with no act of theirs.

One half of the original finding was wrong and the test says so: `updateOrCreate` saves a model
with no dirty attributes, so repeated reads naming the same company cost SELECTs and **no**
writes. A comparison guard would have replaced one SELECT with another and bought nothing. The
problem was never the write; it was that choosing a company had become a side effect of reading.

**What was chosen.** Only a request that intends to store a selection stores one. A silent request
still lands on the reader's last chosen company, which is §7's rule and the only reason the row
exists.

## 5 — Two tax settings implemented, four removed

**What it was.** Six controls were saved, echoed back, and read by nothing: `presentation`,
`prices_include_tax`, `show_tax_columns`, `reports_visible`, `enabled_categories` and the tax
setting's own `reporting_currency`. The platform's own documentation agreed with the lie —
`docs/v2/TAX.md` said two of them decided "whether tax is shown at all for this company", and the
class docblock asserted it "decides presentation and which reports are offered".

**What was chosen.** Implement the two with a clear reading — `reports_visible` gating the tax
category in the Reports Centre, and `enabled_categories` narrowing the categories offered — and
remove the other four from the screen, the validator and the documentation. `reports_visible`
gates only when **every** company in scope has it false, because otherwise choosing a narrower
scope would become a way to make figures disappear. The columns stay in the database: dropping a
column the owner has filled in is not part of this decision.

## 6 — ARPA explained rather than changed

**What it was.** The ratio pairs a billing-state numerator with a live-state denominator. That
convention is deliberate and stated in the metric's own description, but a reader of the label
alone could conclude a paused customer contributes revenue.

**What was chosen.** The ratio stands. A `billing_customers` companion is published beside
`subscribed_customers` so the paused-only share is visible next to the figure rather than only in
a description nobody opens.

## 7 — The reorder quantity composes the minimum with the packaging

**What it was.** The packaging multiple and the minimum order quantity were applied in sequence
rather than composed, so a minimum of 25 against a multiple of 10 answered 25 — a quantity a
supplier shipping in tens cannot ship. It needed the owner to have configured both, which they
authored, and the figure is advisory: the engine creates no purchase order.

**What was chosen.** Compose them. The answer is the smallest multiple of the packaging that is at
least the minimum, so 25 against 10 is 30.

## 8 — The handset explains a figure beside it

**What it was.** The web attaches a hint to every finance section; the handset published the same
catalogue as one index screen under More. No figure was unexplained — a caveat the server sends
is rendered in place, and every unavailable figure states its reason — but the explanation was one
tap away rather than beside the figure, which §29's parity wording does not sanction.

**What was chosen.** Port the affordance to the handset's tiles and cards, resolving the same
dictionary the web reads, and keep the index screen as an index rather than the only route.

---

## What was NOT decided here

Nothing in this file touches the three readiness conditions that are not decisions:

1. One real deployment verifying the new image — `/up`, the six container healthchecks, and one
   PDF export. All green in CI; CI is not a deployment.
2. Re-measuring `docs/v3/PERFORMANCE_RESULTS.md` on the machine it was published from.
3. The PDF export's older forwarding fault, which predates this review and is open as D3.

And `main` is still untouched, nothing is deployed, and V4 has not begun.
