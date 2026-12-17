# Expense Center

V3 §26. What is built, what the figures mean, and what is deliberately not here yet.

## 1. The audit §26 asked for first

> The existing application contains operating-expense metrics and expense permissions. Do not
> assume the expense module is complete. Audit the current accounting implementation.

Done, and it corrected a claim this repository had already committed. An earlier pass of this work
recorded operating expenses as "the largest buildable gap left in §18". That was wrong: the figure
ships, and has since V2. `KpiDefinitions::all()` declares `operating_expenses` behind
`finance.view_expenses`, `KpiService` serves it at `finance.profitability.operating_expenses`, and
`FinanceMetrics::operatingExpenses()` computes it as debits less credits on posted journal lines
over expense accounts, excluding cost of revenue. Commit `9bf63ee` carries the correction and the
reasoning; it is kept on the record rather than quietly deleted, because a tracker naming a shipped
feature as the largest gap sends the next session to build it twice.

What was actually missing was never the number. It was three things around it: grouping, records,
and classification.

## 2. Grouping — done

The ledger engine groups by nothing. `FinanceMetrics` answers what operating expenses were; it
cannot answer what they were spent on. `FactSource::OPERATING_EXPENSE_LINES` is that answer: a
clause-for-clause copy of the dashboard's own query exposed to the BI engine, with an `account`
dimension, so a report can group the same figure by account. The two engines are pinned to each
other by `ExpenseBreakdownQueryTest::both_engines_answer_the_same_total_for_the_same_lines` rather
than by care.

The source is narrowed to expense accounts, and that narrowing is a disclosure boundary rather than
tidiness: a group's rows come from the source, so a ledger-wide source would let a
`finance.view_expenses` holder list bank and receivable accounts by grouping a report by account.
Cost of revenue is excluded in the source so no cost-of-goods row reading nought appears in a
grouped report.

Supplier bills were considered as the source and rejected. `InvoiceLineMapper` returns null for
lines with no product — rent, utilities, professional fees — bills and journal lines are dated
differently, and a bank charge has a line and no bill. The accounting-recognised expense is the
journal line, and there is exactly one per expense, which is also what keeps §26's
"avoid double counting an expense represented by several related records" true by construction
rather than by reconciliation.

## 3. Records — done

`GET /api/v1/ledger/entry-lines`. Until this, the ledger was served only as totals: the expense
breakdown could show that rent was 1,200 and had nowhere to send a reader who wanted the four
postings. It is now the registered drilldown target `ledger-lines`, which `operating_expenses` and
`expense_entry_count` both declare.

It is the widest read in the application, so three things bound it.

**Permission narrows the rows, not merely the door.** `LedgerDisclosure` maps each finance
permission to the account segment it opens:

| Segment | Account scope | Grant |
|---|---|---|
| `expenses` | `internal_group = 'expense'` | `finance.view_expenses` |
| `income` | `internal_group = 'income'` | `finance.view_profit` |
| `receivables` | `account_type = 'asset_receivable'` | `finance.view_receivables` |
| `payables` | `account_type = 'liability_payable'` | `finance.view_payables` |
| `bank` | `account_type in ('asset_cash')` | `finance.view_bank_balances` |

A reader sees the union of their own segments. A single `finance.view` gate on a list of every
journal line would hand a reader entitled to expenses the whole chart of accounts by paging through
it, which is the exposure §27 names under "search; sorting; aggregates" — and both of those are
tested, because narrowing that a sort order can defeat is not narrowing.

Income sits behind `finance.view_profit`, which is the one judgement call. A reader holding expenses
and income at journal-line level can subtract one from the other, and that difference is what the
profit permission exists to gate; granting it implicitly through a ledger list would make the
narrower permission decorative.

**Equity, fixed and other assets, non-payable liabilities and off-balance accounts are listed by no
permission at all**, because none names them and §27's default is deny. That means a reader is
seeing part of the book, so `meta.segments` says which part, in both languages. A bounded list that
looks unbounded invites a total that is wrong by everything it omits.

**Posted entries only, by default.** A drilldown has to reconcile with the figure it was opened
from. The dashboard's expense figure excludes drafts, so this list does too — otherwise the four
postings behind 1,200 come to 2,100 and the reader concludes the figure is wrong rather than the
list.

The route is gated `permission:finance.view` for consistency with invoices and payments. The
consequence, worth knowing before an administrator builds a custom role: a role granting
`finance.view_expenses` and not `finance.view` is refused here even though the catalogue says it may
view expenses. Every system role grants both.

Account scopes are written against `internal_group` and `account_type` — Odoo's own portable
classification — and never against account codes. §26 says not to hardcode account numbers across
companies, and a code means a different thing in every chart; these two columns mean the same thing
in every company and every Odoo version this adapter supports.

## 4. Classification — not built

§26's category list (administrative, selling and marketing, payroll, hosting and software, rent,
logistics, utilities, financial, other) needs a configurable per-company mapping from the actual
chart of accounts, because §26 forbids hardcoded account numbers and every chart differs. The
account dimension groups by individual account today, which is the honest primitive underneath such
a mapping but is not the mapping.

Also not built, and each for a stated reason rather than for lack of time:

- **Analytic accounts and distributions.** `account.analytic.account` and analytic distributions are
  not in the mirror at all — no model, no sync step. §26 asks to "verify version-specific schemas
  before importing", and analytic distribution changed shape between Odoo 16 and 17 (from a
  many2one to a JSON field), so this needs capability discovery per connection before any mapping
  can read it.
- **`hr.expense`.** Employee expense claims are a separate module that may not be installed. §26
  says "where installed", which means discovery, not assumption.
- **Capital expenditure and depreciation**, which §26 asks to distinguish from operating expense.
  `expense_depreciation` is a distinct `account_type` the ledger already carries, so the data is
  there; what is missing is the presentation that separates it rather than letting it sit inside the
  expense group.
- **Expense-to-revenue ratios, comparisons and trends.** The BI engine can already express a ratio
  across two sources, so this is composition rather than new machinery.

## 5. Where the figures come from

| Figure | Engine | Source | Basis |
|---|---|---|---|
| `operating_expenses` (dashboard) | Ledger | `accounting_entry_lines`, posted, expense group, excluding cost of revenue | Accounting date, company currency |
| `operating_expenses` (reports) | BI | `FactSource::OPERATING_EXPENSE_LINES` | The same, clause for clause |
| `expense_entry_count` | BI | The same source | How many postings make up the figure |
| Journal lines | — | `GET /api/v1/ledger/entry-lines` | Accounting date, company currency, posted unless asked |

Both spellings of `operating_expenses` are deliberately one id and one label across the two engines.
`MetricBasisLabelTest` normally forbids that, and its own docblock says why the exemption is the
right answer here: "the answer to a duplicate is not a longer label: it is a test that the two
agree."
