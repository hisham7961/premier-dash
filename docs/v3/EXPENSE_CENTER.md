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
| `expenses` | `internal_group = 'expense'`, excluding accounts classified as payroll | `finance.view_expenses` |
| `payroll` | `internal_group = 'expense'`, accounts classified as payroll | `finance.view_payroll_expenses` |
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

## 4. Classification — done

§26's category list needs a configurable per-company mapping from the actual chart of accounts,
because §26 forbids hardcoded account numbers and every chart differs. The account dimension, which
groups by individual account, is the honest primitive underneath such a mapping but is not the
mapping.

**Why it has to be a mapping and cannot be derived.** Odoo gives an account type of its own to
exactly two of §26's categories: `expense_direct_cost` and `expense_depreciation`. Everything else
in the expense group — payroll, rent, marketing, utilities, hosting — is `expense`, with no further
field to tell them apart. Name matching was considered and rejected: a chart that calls an account
"Staff costs" and another that calls it "رواتب" are the same category, an account called "Salary
advances" is a receivable, and a bilingual chart answering confidently from a keyword is worse than
one that says it does not know. So:

| Piece | What it is |
|---|---|
| `ExpenseCategory` | The thirteen categories, bilingual label and description each, and which carries a permission |
| `expense_account_categories` | One row per (company, account): the category, whether it was discovered or assigned, by whom, and an optional note |
| `ExpenseClassification::discover()` | Classifies only what Odoo identifies for itself — cost of revenue and depreciation. Idempotent, and never overwrites a manual row |
| `ExpenseClassification::assign()` | An administrator's own decision, against an account of their own company |
| `ExpenseClassification::constrain()` | Narrows a journal-line query to, or away from, a set of categories — in either engine |
| `GET/PATCH/POST /api/v1/admin/expense-categories` | The screen, behind `admin.manage_settings` |
| `expense_category` dimension | Groups `OPERATING_EXPENSE_LINES` by the mapping, in the BI engine |

**Payroll is a disclosure boundary, not just a label.** §27 asks for a permission over
payroll-related expenses, and the catalogue had none, so `finance.view_payroll_expenses` was added
and granted to Owner and Accountant. A reader without it is not shown journal lines on accounts
classified as payroll — in the ledger list, under `segment=payroll`, through search, through a sort
order that reaches towards them, **and** in a report grouped by category, including the total
published beside the rows. The two engines enforce it with the same `constrain()` call for the
reason `FactSource`'s own docblock gives: "the rows a group is built from are the source's, not the
metric's". `PayrollDisclosureTest` asserts both paths describe the same postings for the same
reader, because the difference between them would be the withheld figure.

**An unclassified account stays visible.** This is deliberately the opposite of failing closed, and
the one place in this layer where that is right. An account nobody has classified is not a payroll
account; it is an account about which nobody has said anything. Withholding every unclassified
expense would hide most of a new company's book behind a permission nobody granted, and would teach
administrators that classifying things makes them visible — the wrong lesson for a boundary. It is
also the opposite of the §18 figure decision, where `whereNotIn` deliberately matches the
dashboard's three-valued behaviour: there it defines a number, here it decides what a reader may
see.

**The consequence, stated plainly: the protection is only as good as the mapping.** A company that
has classified nothing withholds nothing, because there is nothing on file that says which of its
accounts is payroll. That is a data-quality limitation, not a design one, and it is asserted as a
test (`a_reader_of_a_company_that_classified_nothing_is_withheld_nothing`) rather than left as a
caveat nobody reads. The admin screen reports an `unclassified` count for exactly this reason.

**A chart Odoo shares between companies.** `AccountMapper` resolves Odoo 19's multi-company
`company_ids` down to "the first entry we can resolve", so a shared chart is mirrored as one account
row owned by whichever company the sync resolved first, with the siblings' journal lines pointing at
that same row. The classification therefore matches on the account alone and not also on the
company: a local account id already names one account on one connection, `assign()` allows at most
one classification row per account, and matching the company as well would withhold the owner's
salaries while disclosing the sibling's identical ones, by an accident of sync order. The limitation
that remains is presentational — only the owning company's admin screen lists a shared account, so
only the owner can classify it.

Also not built, and each for a stated reason rather than for lack of time:

- **Analytic accounts and distributions.** `account.analytic.account` and analytic distributions are
  not in the mirror at all — no model, no sync step. §26 asks to "verify version-specific schemas
  before importing", and analytic distribution changed shape between Odoo 16 and 17 (from a
  many2one to a JSON field), so this needs capability discovery per connection before any mapping
  can read it.
- **`hr.expense`.** Employee expense claims are a separate module that may not be installed. §26
  says "where installed", which means discovery, not assumption.

## 5. Capital versus operating, and the ratio

§26 asks that capital expenditure be distinguished from operating expense, and the honest answer is
not a third expense figure: **capital expenditure is not in the expense figure at all.** Odoo books
the purchase of an asset to a fixed-asset account, which is `internal_group = 'asset'` and so
outside `FactSource::OPERATING_EXPENSE_LINES` entirely. What reaches the expense figure is the
*depreciation* of it, spread over the asset's life, and Odoo gives that an account type of its own.

So the distinction worth drawing is the one an owner asks for when they ask what running the
business cost. `depreciation_expense` is the periodic charge against assets already bought;
`cash_operating_expenses` is operating expenses with that charge taken out. Both are read off
`expense_depreciation`, which Odoo types itself, so neither needs the classification layer.

Two things about them are deliberate.

**They add back to the whole.** A third opinion about expenses is worse than no third figure, so
`DepreciationSplitTest` asserts `depreciation_expense + cash_operating_expenses = operating_expenses`
rather than trusting the two filters to be complements.

**`cash_operating_expenses` is not a cash-flow figure, and its name does not claim to be** — an
expense posted this month may be paid next month, and nothing here says when it was settled. It is
the expense less the non-cash charge, which is what the label says.

One finding from writing them is worth keeping. The ex-depreciation filter is spelled
`IS DISTINCT FROM` rather than `<>`, and the first draft of its comment claimed that was what made
the sum add up. It is not. A journal line whose `account_type` is null — denormalised from the chart
and backfilled by `PostSyncPasses`, so null between a sync and its next pass — never reaches any
metric on this source at all, because the source's own cost-of-revenue exclusion is
`whereNotIn('f.account_type', COGS_TYPES)` and `NOT IN` over a null is unknown. That is the §18
decision, matching the dashboard's own query clause for clause, so all three figures are short of
the book by exactly the same rows and stay consistent with each other and with the dashboard. A
mutation confirms it: downgrading the spelling to `<>` breaks nothing. The spelling is kept as a
guard against the day that filter is made null-safe, and the comment now says so. The behaviour
itself is pinned by a test, so making the filter null-safe is a deliberate act with a failing test
in front of it rather than an accidental edit to the dashboard's headline figure.

**The ratio.** `expense_to_revenue` is operating expenses over invoiced revenue as a percentage.
Numerator and denominator come from the same book through different tables and on different dates —
the expense on its accounting date, the revenue on its invoice date — so a document straddling a
month end can sit on one side and not the other. The description says that rather than leaving a
reader to discover it from a ratio that jumps at a month boundary; `inventory_turnover` is the
precedent, both for spanning two sources and for being explicit about the cost. It needs both
permissions, which `MetricRegistry::readableBy()` enforces by checking a derived figure's
components, and it reports unavailable rather than nought when nothing was invoiced — a zero there
would read as "expenses were nothing next to revenue" when what happened is that there was no
revenue to compare them to.

That two-table basis is also why it is the one figure in the registry that opens into no record
list: the ledger list is half of it and the invoice list the other half, so there is no single list
whose rows are the figure. It carries the §20 derivation sentence instead — "Operating expenses
divided by Invoiced revenue, as a percentage" — and `DerivationCoverageTest` asserts it is the only
figure in that position, so a second silent one is a failing test. See
`docs/v3/DRILLDOWN_ARCHITECTURE.md` §8.

## 6. Where the figures come from

| Figure | Engine | Source | Basis |
|---|---|---|---|
| `operating_expenses` (dashboard) | Ledger | `accounting_entry_lines`, posted, expense group, excluding cost of revenue | Accounting date, company currency |
| `operating_expenses` (reports) | BI | `FactSource::OPERATING_EXPENSE_LINES` | The same, clause for clause |
| `expense_entry_count` | BI | The same source | How many postings make up the figure |
| `depreciation_expense` | BI | The same source, `account_type = 'expense_depreciation'` | The non-cash charge, typed by Odoo itself |
| `cash_operating_expenses` | BI | The same source, everything else | Operating expenses less depreciation |
| `expense_to_revenue` | BI | Both of the above over `invoiced_revenue` | Two tables of one book, on two date bases |
| Journal lines | — | `GET /api/v1/ledger/entry-lines` | Accounting date, company currency, posted unless asked |
| Expenses by category | BI | The same source, joined to `expense_account_categories` | This company's own classification; `other` where nobody has classified |

Both spellings of `operating_expenses` are deliberately one id and one label across the two engines.
`MetricBasisLabelTest` normally forbids that, and its own docblock says why the exemption is the
right answer here: "the answer to a duplicate is not a longer label: it is a test that the two
agree."
