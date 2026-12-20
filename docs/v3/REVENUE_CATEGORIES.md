# Revenue categories — the income half of §26's mapping, built for §37

V3 §37 asks for budgets by revenue category. A budget is a plan beside a **measured** actual, so
that sentence could not be answered until three things existed that did not: a classification of
income accounts, a fact source over income journal lines, and a dimension to group it by.

This document records what was built, why each decision is the expense side's decision repeated
rather than a new one, and the one place the two deliberately differ.

---

## 1. Why the refusal came first

§37's revenue-category scope shipped in the first half of this milestone **declared and refused by
name**, with its reason in both languages. That was not an oversight being papered over; it was the
§36 pattern for a subject the specification names and the platform cannot yet answer honestly. An
owner who cannot find `revenue_category` in the catalogue cannot tell whether it was considered.

The reason given was exact: §26 had built a classification for expense accounts and nothing for
income accounts, and `FactSource` had no source over income lines, so the explorer could not group
ledger revenue **at all**. There was nothing for a revenue-category budget to be compared against,
and a budget with no measurable actual is a number with no meaning beside it.

What follows is the work that removed the refusal. `BudgetScope::UNSUPPORTED` is now empty.

---

## 2. What Odoo tells us, and what it does not

Odoo types income accounts two ways:

| Odoo account type | What it means | Here |
|---|---|---|
| `income` | Trading revenue | Needs classifying — nine categories |
| `income_other` | Gains outside trading | `other_income`, **discovered** |

That is the whole of what the ledger knows. Product sales, services, subscriptions, rent,
commission and delivery charges are all `income`, and only the chart's own structure says which
account is which. It is exactly the position §26 found on the expense side, where Odoo types cost
of revenue and depreciation and calls payroll, rent and marketing all `expense`.

So this is a **mapping an administrator applies to their own chart**, never a rule, and never
derived from an account's name. Matching "sales" or "مبيعات" in a free-text field would be a
confident wrong answer in a bilingual chart, and §58 forbids fabricating a classification as firmly
as it forbids fabricating a figure.

`RevenueClassification::discover()` returns one category rather than ten, and says so.

---

## 3. The ten categories, and why these ten

§37 names the subject and not the vocabulary, so the list is chosen rather than quoted. It is
chosen to be a classification of a chart rather than an opinion about a business: every entry is a
line an owner would recognise in their own profit and loss, and every entry is something a chart of
accounts actually separates.

`product_sales`, `service_revenue`, `subscription_revenue` (§17's recurring revenue),
`rental_income`, `commission`, `shipping_and_handling`, `other_operating_income`,
`financial_income`, `other_income` (Odoo's own, discovered), and `other`.

`other` is the honest default and is **not** a judgement: the catalogue describes it as "a statement
that nobody has said where it came from". It is distinct from `other_income`, which is a real
accounting category Odoo itself assigns, and the two carry different labels in both languages —
`RevenueCategoryLabelTest` asserts they are never called the same thing, because a reader who meets
"Other income" twice has no way to tell the default from the decision.

---

## 4. No revenue category is a disclosure boundary

§27 names *"View payroll-related expenses"* as a permission of its own, which is why
`ExpenseCategory::PAYROLL` carries one and a reader without the grant cannot read payroll lines in
a figure, a grouped report, a drilldown or an export. Nothing in §26, §27 or §37 asks for the same
on the income side, and inventing one would withhold a figure from a reader entitled to it.

So every category here declares `permission => null`, and three things follow:

- `RevenueCategory::withheldFrom()` returns nothing, and `FactSource::withoutWithheldRevenue()`
  therefore removes nothing.
- `BudgetSubject::extraPermission()` asks the catalogue for a revenue-category subject and gets
  `null`.
- `RevenueCategoryLabelTest::no_revenue_category_is_behind_a_permission_of_its_own` asserts the
  present fact.

The withholding call is written anyway, and that is deliberate. The day a section does name a
sensitive revenue category, the figure, the grouped report and §37's budgets all withhold it
**because the catalogue says so**, rather than because somebody remembered three call sites. The
test is what makes that day begin with a failure instead of a leak.

---

## 5. The fact source, clause for clause

`FactSource::INCOME_LINES` is the same query `FinanceMetrics::ledgerRevenue()` has run since V2:

```
accounting_entry_lines as f
  where removed_at is null
    and move_state = 'posted'
    and internal_group = 'income'
    and date between :start and :end
```

in the company's own currency (`company_currency_code`, because `credit` and `debit` are Odoo's
company-currency figures and `currency_code` names the foreign currency `amount_currency` is in),
measured on the accounting date, under the resolved company scope.

Two decisions in that are worth naming.

**Narrowed to `internal_group = 'income'` in the source, not in the metric.** A group's rows come
from the source, so a source over the whole ledger would let a reader group an income report by
account and read the bank and receivable accounts out of it. What the permission names is revenue;
what the source holds is revenue.

**Other income is not excluded**, and that is a deliberate asymmetry with the expense source, which
does exclude cost of revenue. The two cases are not alike: cost of revenue is taken off elsewhere in
the dashboard's own profit arithmetic, so leaving it in the expense figure would subtract it twice,
whereas nothing subtracts other income anywhere. Excluding it here would put this source below the
figure it is meant to equal, for no reason an owner could discover. `income_other` is a category
instead — available as a row rather than imposed as an absence.

---

## 6. One figure, one label, one test

`ledger_revenue` is declared by both engines under **the same id and the same label**. That is
normally a defect: an owner reading two numbers under one word has nothing to go on, which is what
`MetricBasisLabelTest::the_two_engines_never_label_a_shared_money_figure_the_same_way` exists to
catch. The exemption granted here is the one `operating_expenses` already has, on the same terms
and for the same reason:

> The BI entry reads the same posted income lines, on the same accounting date, with the same
> credits-less-debits arithmetic. There is no difference of basis to name, so a second wording would
> invent one. A report headed "Revenue by account" that did not add up to "Revenue in the ledger"
> beside it is the confusion this test exists to prevent — and giving the two different names would
> cause it rather than cure it.

What makes the shared label safe is not the wording. It is
`LedgerRevenueBreakdownQueryTest::both_engines_answer_the_same_total_for_the_same_lines`, which
asserts on real posted lines that the dashboard and the explorer agree to the last fils, and a
second test that they stay together when a posting is added under them. If the exemption is ever
removed, those tests have to say why.

The arithmetic in the registry is a plain `SUM(f.credit - f.debit)`, because every decision is in
the source.

---

## 7. The dimensions

`revenue_category` joins `revenue_account_categories` on the account alone, and
`coalesce(category, 'other')` is what keeps a grouped report adding up: an income account nobody has
classified is not absent from the report, it is unclassified in it.

Joining on the account and **not** also on the company is the same decision
`ExpenseClassification::constrain` sets out at length. A local `accounting_account_id` names exactly
one account on exactly one connection, so the §4 boundary is already in the join column; there is at
most one classification row per account; and `AccountMapper` resolves a chart Odoo shares between
companies to a single row whose `company_id` is an artifact of sync order. Matching the company as
well would give that shared account two different categories depending on which company's line was
being grouped.

`account` was extended to this source too — the same expression over the same column, keyed on the
mirror's own row id so that two companies both coding product sales 4000 stay two rows rather than
one.

Both are asserted to be offered on this source and no other.

---

## 8. What is not built

- **No `income_entry_count`.** The expense source has one; this does not. Nothing in §37 needs it,
  and the figure a budget is measured against is the money.
- **No screen.** The three endpoints exist behind `admin.manage_settings`; the Vue and Flutter
  surfaces sit in M8 with the expense-classification screen, which has none either.
- **No classification of invoice lines.** Revenue category is a property of a journal line's
  account, so it cuts `ledger_revenue` and not `invoiced_total`. An invoice carries no account in
  this mirror.
- **Nothing is inferred from an account's name**, and nothing will be. See §2.
- **No automatic discovery after a sync.** `discover()` is idempotent and safe to run after every
  sync, and today it is run when an administrator asks. Wiring it into `PostSyncPasses` is a
  one-line change nobody has needed yet.

---

## 9. Verification

Every line below is a command run in this repository with its output read.

| Check | Result |
|---|---|
| `php artisan migrate --force` | `2026_12_18_070000_let_each_company_classify_its_own_income_accounts` migrated |
| `php artisan route:list --path=revenue-categories` | 3 routes registered |
| `php artisan premier:openapi` | 163 paths, 213 operations |
| `php artisan premier:openapi --check` | up to date |
| `php artisan test --filter=LedgerRevenueBreakdownQueryTest` | 19 passed, 72 assertions |
| `php artisan test --filter=RevenueCategoryAdminTest` | 14 passed, 127 assertions |
| `php artisan test --filter=RevenueCategoryLabelTest` | 6 passed, 66 assertions |
| `php artisan test --filter=Budget` | 102 passed, 611 assertions |
| `php artisan test --filter="Architecture\|ExpenseBreakdown\|Intelligence"` | 950 passed, 8,464 assertions |
| `php artisan test` | **2726 passed, 1 skipped, 32,250 assertions** (405.44 s) |
| `vendor/bin/pint` | clean |

**42 new tests** — 39 in the three new files above and three more in `BudgetApiTest`, which now
sets a revenue-category budget instead of being refused one. What they cover beyond the happy path:

- both engines answer the same total for the same lines, and stay together when a posting is added;
- an unclassified income account is reported as unclassified rather than dropped, and classifying
  it moves the money without changing the total;
- other income is discovered from Odoo's own account type, and discovery leaves an administrator's
  own choice alone;
- a credit note against revenue reduces it; a draft entry is not revenue; a removed line is not
  revenue; 30 May is not in June;
- one company's classification does not reach another's identically coded account, and classifying
  another company's account is refused by the service and 404s at the endpoint;
- an administrator granted two companies can classify the one they are not currently looking at —
  twice, because the second write is the update whose lookup an ambient scope would have missed;
- an account on another Odoo connection sharing a code is not reachable;
- an expense account is refused a revenue category with a reason in both languages;
- `revenue_category` is offered on this source and no other, and `account` on the ledger's two.

### What this work changed in shipped code

- `ExpenseBreakdownQueryTest::the_account_dimension_is_offered_on_this_source_and_no_other` became
  `…_on_the_two_ledger_sources_and_no_other`. The dimension was written when there was one ledger
  source; there are now two, and the test says which and why.
- `MetricBasisLabelTest` gained a third exemption and its count rose from six shared ids to seven.
- `BuildsABudgetLedger` now posts the ledger's own revenue beside the invoices it already posted —
  the same figures, because that is what a customer invoice does to a ledger — and leaves the income
  account unclassified, so a test of the default has nothing to undo first.
