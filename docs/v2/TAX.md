# Tax

The authoritative description of how Premier Dashboard reads, stores, presents and reports
tax. Section 11 of the V2 brief opens with four prohibitions, and this file is organised
around them because every design decision below follows from one:

> *Do not assume a fixed VAT rate. Do not hardcode a country as permanently taxable or
> permanently tax-free. Do not calculate historical tax merely by applying a current rate.
> Use actual Odoo-recorded tax information as the accounting source of truth.*

**Nothing in this application calculates tax.** It reads the tax Odoo posted, adds it up,
cuts it by the things it was posted against, and reconciles it. There is no rate constant
anywhere in the codebase, and there is no code path that multiplies a net amount by a
percentage to produce a tax amount.

---

## 1. None of this is a tax return

Every one of the fifteen tax reports says so, in both languages, in the methodology printed
with its figures — in the API payload, in the PDF footer and in the spreadsheet footer. The
sentence is written once, at `ReportDefinition::TAX_CAVEAT`, and attached by
`ReportDefinition::methodologyFor()` to any definition in the `tax` category; the three places
that emit a methodology read it through that accessor and nothing reads the declared property
directly. Until TAX-01 was found this paragraph was false: the caveat had been typed into
`tax_summary` alone and the other thirteen reports carried none. `TaxReportsTest` now asserts
all fifteen carry it in both languages, that a report outside the category does not, and that
no fourth emission site reads around the accessor.

It is worth saying once here in full.

A return needs three things this application does not have and cannot invent:

1. **A jurisdiction's rules about recoverable input tax.** The *net position* reported here is
   collected less paid, which is arithmetic. Whether a particular input tax may actually be
   deducted is law, and it differs by jurisdiction, by expense type and sometimes by the
   counterparty's own registration.
2. **A jurisdiction's rules about scope.** Whether a supply is zero-rated, exempt or out of
   scope changes which line of a return it belongs on, and sometimes whether it belongs on one
   at all. Odoo records a tax; it does not record a legal characterisation.
3. **The filing period's own boundaries.** This application measures on the document date,
   because that is the date Odoo posted the tax on. A jurisdiction may bound a period on the
   supply date, the invoice date or a cash basis.

So: these are **the figures a return is prepared from**, and a competent preparer is still
between them and a filing. The brief's own words — *"Do not describe the resulting report as a
legally compliant tax return unless it has been independently validated for the specific
jurisdiction"* — are met by saying this on every report rather than in a footnote.

---

## 2. What is mirrored from Odoo

`2026_12_14_100000_create_tax_tables` adds four tables, all read-only mirrors, all keyed by
their Odoo id and scoped by company.

| Table | Odoo model | What it holds |
|---|---|---|
| `tax_groups` | `account.tax.group` | The grouping a return is usually filed on |
| `taxes` | `account.tax` | Each tax: its amount, its amount type, whether it is price-inclusive, its group, whether it is active |
| `fiscal_positions` | `account.fiscal.position` | The position applied to a document, and any foreign registration it carries |
| `invoice_taxes` | `account.move.line` (tax lines) | **One row per posted tax line**: the base, the tax amount, which part of the tax it is, the sign, the move type and state |

`invoice_taxes` is the accounting record itself and is the only source any tax figure is
computed from. It carries:

- **`base` and `tax_amount` in the company's own currency**, because that is the currency Odoo
  records a taxable base in. A report that converts them says so — see *Recording currency is not
  presentation currency* below.
- **`tax_part_odoo_id`** — which part of its tax a line is. A tax that is shared out between
  accounts, and one that the buyer owes and recovers, is posted in several parts, and Odoo writes the
  whole base on each. The tax adds up over them and the base does not, so `TaxBase` takes it from one
  part and every figure counts it once. A line that does not say which part it is counts for itself.
- **`sign`** — `-1` on a credit note. Every figure multiplies by it, so a period's tax is the
  net of charges and reversals rather than their gross.
- **`move_state`** — only `posted` documents are ever read. A draft is not a tax event.
- **`move_type`** — `out_invoice`/`out_refund`/`out_receipt` is tax collected; `in_invoice`/
  `in_refund`/`in_receipt` is tax paid.

Up to Odoo 18 a base is written the way its document reads, and from Odoo 19 on it is signed as the
line that carries it. `InvoiceTaxMapper` tells them apart by a field of a posted line that only the
older releases have, and stores both the same way round.

### Recording currency is not presentation currency

Odoo records the taxable base and the tax in the company's own currency, and that is the currency
a VAT or excise return is filed in. The ten **analysis** tax reports answer the reader's currency
filter and convert into the reporting currency selected, each document at the rate for its own
date; the four **record** reports declare `respondsToCurrency: false`, drop the currency filter
and are therefore always in the recording currency.

These are the one report family where the distinction decides whether a figure can be used, so
every converting report says both halves in its methodology: that Odoo records in the company's
currency, and that what is on screen has been converted into the currency the reader chose. For
some time `tax_summary` said only the first half — "read in the company currency" — above a
converted column, which is a correct figure under a false label; an owner reading 612.50 AED there
could take it for a filing-ready dinar figure. `TaxReportMethodologyTest` now asserts the sentence
for every report whose source is `FactSource::TAX_LINES` and whose `respondsToCurrency` is true,
so a tax report cannot be added that converts and says nothing.

Read a tax figure in the company's own currency before filing from it.

### What the mirror deliberately does not do

- It does not infer a tax from a rate. A line whose tax references the sync has not read is
  reported as **not read**, which is different from **no tax recorded**, and both appear in
  *Sales with no tax recorded* under a column that tells them apart.
- It does not treat a missing fiscal position as an export, or as anything at all: it reports
  *None recorded*, which is common and usually means the domestic default.
- It does not treat a zero tax amount as an exemption. See §4.

---

## 3. What the owner declares, and what that may not do

`2026_12_14_110000_create_company_tax_settings` adds two tables the owner writes to.
`company_tax_settings` holds, per company:

| Field | Meaning |
|---|---|
| `registration_state` | `registered` / `not_registered` / `unknown`. **The default is `unknown`**, which is the truth before the owner has said anything, and is never treated as either answer |
| `registered_from`, `registered_until` | The effective dates of that registration |
| `registration_number` | The owner's own record of it, checked against the registrations Odoo holds on its fiscal positions |
| `reports_visible` | Whether the Reports Centre offers its **tax section**. Withdrawn only when *every* company in scope has it off — see below |
| `enabled_categories` | Which return lines this company files under. Narrows the categories a tax may be assigned; an empty or absent list means all of them, not none |
| `note` | The owner's own sentence about this company, shown back to them |

### Four columns that are data, not settings

`presentation`, `prices_include_tax`, `show_tax_columns` and `reporting_currency` are on the
table and **nothing reads them**. They were collected, validated, echoed back and labelled as
behaviour, and this document is where the lie was most explicit: the row above used to read
"`show_tax_columns`, `reports_visible` — whether tax is shown at all for this company", which was
true of neither. `CompanyTaxSetting`'s own docblock asserted that it "decides presentation and
which reports are offered".

The owner decided on 2026-12-19: implement the two with a clear reading, remove the other four
from the screen and the validator. `PUT /api/v1/tax/settings/{company}` no longer validates them
and `GET /api/v1/tax/settings` no longer echoes them, so no client can set one. The **columns
stay** — the owner filled them in, and dropping a column the owner has answered is not a decision
this one covers.

Per-company tax presentation is not a gap this leaves. The tax presentation switch is a per-request
choice (§6 below), and the reporting currency comes from the reader's own preference and then
`premier.default_reporting_currency` — `MetricContext` never consulted this column.

`Tests\Architecture\TaxSettingFieldsAreReadTest::every_editable_tax_setting_has_a_consumer` is
what keeps this honest: every column `updateSettings()` validates has to be read by something
outside the model, the controller and the mappers, or the test names it. It failed on six.

### What `reports_visible` does, and the word "every"

`App\Domain\Tax\TaxReportVisibility::taxCategoryIsHidden()` withdraws the Reports Centre's tax
category when **every** company in the reader's scope has `reports_visible` off. A company nobody
has configured counts as visible, and an empty scope is not hidden. Where one of those companies has
tax on record (posted in Odoo, filed, paid, claimed or assessed) the section stays and says why:
turning tax off for a company takes nothing it already owes out of sight.

Every, not any, and the difference matters more than the feature does: under "any", adding one
company with tax reports turned off to a combination of five would take the tax section away from
a report covering the other four, so narrowing or widening the company selector would become a way
to make tax figures vanish. That is a worse property than the one this setting was asked to fix.

It hides a shelf, never a figure. A tax report that is run — saved, scheduled, or reached by its
own id — still answers, and `TaxConsistency` and the tax settings screen are unaffected: the owner
has to be able to see what they have configured.

`tax_category_assignments` maps a tax to one of eleven reporting categories: `standard`,
`reduced`, `zero_rated`, `exempt`, `out_of_scope`, `no_tax`, `recoverable`,
`non_recoverable`, `reverse_charge`, `withholding`, `unknown`.

### The rule that governs all of it

> *A local setting that identifies a company as non-tax-registered must not silently erase tax
> amounts actually recorded in Odoo. Flag inconsistencies for review.*

**A setting never overrules the books.** Declaring a company unregistered does not remove a
single figure: the tax Odoo posted is still mirrored, still added up, still reported. What the
declaration does is produce a finding. `App\Domain\Tax\TaxConsistency` emits six:

| Finding | Severity |
|---|---|
| Tax is recorded for a company marked as not registered | high |
| Tax is recorded before the registration date | high |
| No tax was recorded for a registered company | medium |
| The registration number is not one Odoo holds | medium |
| Some taxes have no reporting category yet | low |
| A zero rate has not been distinguished from an exemption | low |

Each carries both languages and the detail behind it. They are readable at
`GET /api/v1/tax/consistency` and as the *Tax settings review* report, so the disagreement is
somewhere the owner will actually see it. `TaxSettingsTest` holds the rule directly: the
figure is reported at its full value whether the declaration agrees with it or not.

Reading tax settings needs `finance.view`, `finance.view_tax` and `tax.view_registrations`; the
comparison with what was recorded needs `tax.view_exposure` as well. Changing them needs
`tax.manage_settings`, and the registration itself `tax.manage_registrations`. A change of either
waits until somebody else who holds `tax.approve_settings` agrees to it. Neither writes to Odoo.

---

## 4. Two vocabularies, kept apart on purpose

The brief asks for eleven classifications and warns: *"Do not assume all zero tax amounts are
exempt transactions."* That warning is why there are **two** vocabularies rather than one.

**`tax_classification` is evidence.** It is derived from the tax record itself, not from
anyone's judgement:

| Value | What it means |
|---|---|
| `rated` | Odoo holds a non-zero percentage |
| `zero_or_exempt` | Odoo holds a percentage of zero |
| `fixed` | A fixed amount rather than a percentage |
| `group` | A tax that is a container of other taxes |
| `unknown` | Nothing this mirror could read |

**`tax_category` is the owner's mapping** — the eleven categories above, defaulting to
`unknown`.

A zero rate recorded in Odoo is reported as a zero rate. Whether that supply is zero-rated,
exempt or out of scope is a decision, it belongs to the owner, and until the owner makes it
the figure reads `unknown` rather than being assumed to be standard and rather than being
dropped. The two reports *Tax as Odoo recorded it* and *Tax by reporting category* are the
same figures under the two vocabularies, and comparing them is how the gap is found.

---

## 5. The figures

Five metrics, declared in `MetricRegistry` against the `tax_lines` fact source and documented
in [`METRIC_REGISTRY.md`](METRIC_REGISTRY.md):

| Metric | Arabic | What it is |
|---|---|---|
| `tax_collected` | الضريبة المحصَّلة | Tax on posted customer documents, signed |
| `tax_paid` | الضريبة المدفوعة على المشتريات | Tax on posted supplier documents, signed |
| `tax_net` | صافي المركز الضريبي | `tax_collected` − `tax_paid` |
| `taxable_base_collected` | وعاء الضريبة المحصَّلة | The base output tax was charged on, customer documents only |
| `taxable_base_paid` | وعاء الضريبة المدفوعة | The base input tax was charged on, supplier documents only |
| `taxable_base` | الوعاء الخاضع للضريبة | Both of the above added together — only usable where the report has already fixed a side |
| `tax_line_count` | عدد السطور الضريبية | How many tax lines are behind the figure |

### Why there are two bases and not one

A base is the base *of* something. Output tax is charged on customer documents and input tax
on supplier documents, and every return keeps the two apart, because adding them answers no
question: on the demo dataset the customer base is 1,502,835.122 and the supplier base
3,011,193.177, and the 4,514,028.299 they sum to was printed in six tax reports as *Taxable
base* beside 75,141.773 of collected tax. That reads as a rate of **1.66%**, which no document
in the dataset carried. Against each side's own base, both come back as exactly **5.00%** —
the rate Odoo actually recorded.

`tax_summary` was the sharpest case: its rows were grouped by direction and so were always
right, while its totals row added the two sides, and a committed test asserted that total with
a comment calling it correct.

So `taxable_base` is now only for a report that has already fixed which side it is about —
`tax_by_customer`, `tax_by_supplier` and `zero_rated_sales` do, through
`fixedFilters['tax_direction']` — and every report that can show both sides takes the two
directional figures instead. `Tests\Architecture\TaxBaseScopeTest` holds the catalogue to
that rule, so the next tax report added is held to it without anybody having to remember.

The undirected metric stays in the registry for the Data Explorer, where a reader asking for
total base across the ledger is asking for a volume figure and the metric's own description
says what it is.

### Why `tax_net` is a subtraction rather than a sum

`tax_net` is the registry's first **derived difference**: it declares `minuend` and
`subtrahend` instead of an SQL expression, and the engine computes it from the two figures
beside it after each has been rounded to the presented scale.

This is not a stylistic choice. Converted multi-currency figures diverge: on the demo dataset
the engine summed in SQL reads **12,240.980** against the **12,240.981** anyone gets by
subtracting the two columns printed next to it. `TaxQueryTest` pins the smallest pair that
produces the divergence — 1,000.00 and 500.00 AED at 12.25 to the dinar, which print as
81.633 and 40.816 and whose printed difference is 40.817 while the unrounded internals round
to 40.816.

A figure a return is prepared from has to agree with its own workings, so the third column is
the subtraction of the first two as shown, not a more precise number that contradicts them.

### Six dimensions

`tax`, `tax_group`, `tax_category`, `tax_classification`, `tax_direction`, `fiscal_position`,
plus `counterparty` — deliberately named *Customer or supplier* rather than *Customer*,
because on a supplier report the column would otherwise head a list of suppliers "Customer".

Three of them have values that are codes rather than names, so the engine sends the words with
the answer, under `meta.dimension_values`, and both clients print from there. Keeping a copy of
that vocabulary in Vue and a second in Dart is how the two drift apart. Where nothing in an
answer is coded the key is omitted rather than sent empty: an empty PHP array encodes as a
list, and a client reading it as a dictionary would be handed the wrong type.

### The presentation switch

The four tax presentations (`excluding`, `including`, `tax_only`, `breakdown`) move revenue
figures. They do **not** move a tax figure — a tax amount is a tax amount under any
presentation — and the brief's instruction *"Do not apply the switch inappropriately to
statutory accounting metrics such as net profit"* is enforced in the engine, with a test that
asks for a tax total under each of the four and asserts the same answer.

There is a third class, and for a while the switch was silent about it. Three figures have
a gross sibling recorded against them anywhere in Odoo — `revenue`, which becomes
`revenue_incl_tax`; `invoiced_total`, which becomes `invoiced_total_incl_tax`; and
`purchase_cost`, which becomes `purchase_cost_incl_tax`. (This page said *two* until the
pre-V4 review: `purchase_cost` declared `respondsToTaxSwitch: true` and had no entry in
`MetricRegistry::taxFamily()`, so the switch silently served the net figure under every
presentation while all three "stays net" disclosures — keyed on that same flag — said it had
been applied. `purchase_cost_incl_tax` existed the whole time and nothing pointed at it.) The
purchasing family has no *tax alone* member: tax is read from `invoice_taxes`, a different
fact source answering a different question — tax on a bill, not tax on an order commitment —
so asking for purchasing cost as tax alone answers with the net figure and says so. Every
other money figure is computed from a net column and cannot follow the switch: an average order
value, an average selling price, a gross margin, a gross profit, a cost of sales, a discount,
a returned value. Under *including tax* a table would hold a gross revenue beside a net
average, both correct, and nothing said which was which. That is not a rounding complaint —
it is the one way a correct figure still misleads.

So every money and percentage figure now declares which side of tax it is already on, in
`MetricDefinition::$taxBasis`: `net`, `gross`, `tax`, or `none` where tax does not enter it at
all. Two figures are `none` deliberately — `delivery_rate`, a ratio of quantities, and
`inventory_value`, stock valued at cost. The field was always on the definition and always
serialised as `tax_basis`; what was missing is that eighteen of the figures left it at its
default and nothing read it.

It is read in three places now, which are the three places a reader meets a figure:

| Where | What it says |
|---|---|
| Data Explorer, web and handset | Under the figures, when the switch is off net: *Stays net of tax, having no gross basis: …* |
| Exported file, a report that follows the switch | *These figures stay net of tax, having no gross basis: …*, after the presentation line |
| Exported file, a report that does not | *Tax presentation: Excluding tax — the tax setting does not change this report.* |

That last line answers a separate silence. A records report such as the invoice register shows
document totals, which the switch genuinely cannot restate, and `ReportDefinition::definition()`
coerces the presentation to net for it. Correct, but a reader holding a net file while the
global switch read *including tax* had nothing to tell them which of the two they had. The
footer also prints the presentation's **name** rather than its internal code: it used to read
`عرض الضريبة: tax_only`, an English machine code inside an Arabic sentence, although
`TaxPresentation::labels()` has carried both languages since the switch was built.

One of the two paths that take a tax presentation does refuse rather than coerce.
`SavedReport` throws `InvalidAnalyticsQuery` when a stored definition names a presentation for
a report that does not respond, because a definition is written once and read many times, and
a stored option that silently does nothing is a lie that outlives its author. A live request
carries the owner's **global** switch, which they set for the whole dashboard, so refusing the
report there would be hostile; it is coerced and disclosed instead.

---

## 6. The fifteen reports

Ten are questions for the analytics engine; five are lists of records. All are in the `tax`
category, all behind `finance.view`, and all described in [`REPORTS.md`](REPORTS.md).

| Report | Arabic | What it answers |
|---|---|---|
| `tax_summary` | ملخص الضريبة | Collected, paid, the position between them, and the base each was charged on |
| `tax_over_time` | الضريبة عبر الزمن | The same three figures bucketed by period |
| `tax_by_rate` | الضريبة حسب النسبة | Each tax Odoo charged, by the tax on the journal item — not by the rate written on the tax today |
| `tax_by_group` | الضريبة حسب المجموعة | Odoo's own tax groups, usually the lines a return is filed on |
| `tax_by_category` | الضريبة حسب الفئة التقريرية | By the owner's mapping |
| `tax_as_recorded` | الضريبة كما سجَّلها أودو | By the evidence: rated, zero, fixed, group, unreadable |
| `tax_by_customer` | الضريبة المحصَّلة حسب العميل | Output tax by commercial entity, net of credit notes |
| `tax_by_supplier` | الضريبة المدفوعة حسب المورّد | Input tax by supplier, net of credit notes |
| `tax_by_fiscal_position` | الضريبة حسب الوضع الضريبي | By the position Odoo applied |
| `zero_rated_sales` | المبيعات بنسبة صفر والمعفاة | Customer supplies carrying a tax recorded at zero |
| `untaxed_sales` | المبيعات بلا ضريبة مسجَّلة | Lines with **no** tax, and lines whose tax was **not read**, told apart by a column |
| `tax_documents` | سجل السطور الضريبية | The register: one row per tax per document, signed |
| `tax_reconciliation` | مطابقة ضريبة المستندات | Each document's header tax against the tax lines posted under it, largest difference first |
| `tax_working_paper` | ورقة العمل الضريبية | The working behind a period: every posted tax line with its entry, the rate recorded, its currency and the exchange rate held for its day, and totals asked for on their own |
| `tax_settings_review` | مراجعة إعدادات الضريبة | Where the owner's declarations disagree with the books |

Two of these are deliberately not combinable. `tax_by_customer` and `tax_by_supplier` carry a
**fixed filter** — a narrowing the report *is*, rather than one the reader asked for — because
a "tax collected by customer" report that could be widened to both directions would be a
different report with a misleading name. `zero_rated_sales` carries two.

`untaxed_sales` and `zero_rated_sales` are kept apart for the same reason the two vocabularies
are: a supply with a zero-rated tax on it is a decision Odoo recorded; a supply with no tax on
it is the absence of one.

### Availability

Two requirements gate the section, resolved against what has actually been imported:

- **`tax_lines`** — at least one posted tax line exists. Without it, every tax report is listed
  with its reason in both languages, its columns, and no rows. It is not hidden, and it does
  not answer zero.
- **`supplier_tax`** — at least one posted supplier tax line exists. Only `tax_by_supplier`
  needs this, because a business that has never recorded input tax cannot usefully be shown a
  supplier breakdown.

---

## 7. What is verified, and how

| Claim | Evidence |
|---|---|
| The figures are the tax Odoo posted, added up | `TaxQueryTest` — 15 tests, 127 assertions, over a six-line hand-written ledger whose expected totals were computed by hand: collected 60.000, paid 20.000, net 40.000, base 2,200.000 |
| A credit note reverses | Same file: a `-1` sign line reduces the period's tax |
| A draft is not a tax event | Same file: a draft document of 999.000 is excluded |
| The presentation switch does not move a tax figure | Same file |
| The net reconciles across currencies | Same file, the 81.633 / 40.816 / 40.817 case |
| A reader without `finance.view` cannot ask for tax | Same file: a 403 naming `tax_collected` |
| A setting never erases a recorded figure | `TaxSettingsTest` |
| Every editable setting is read by something | `Tests\Architecture\TaxSettingFieldsAreReadTest` — it failed on six |
| `reports_visible` and `enabled_categories` do what their labels say | `Tests\Feature\Tax\TaxSettingConsumersTest` — 12 cases, including the "every, not any" scope rule |
| The fifteen reports run, and say what they are | `TaxReportsTest` — 11 tests, 93 assertions |
| An unavailable section states its limitation | `TaxReportsTest`: `meta.available === false`, `missing_requirements === ['tax_lines']`, a reason in both languages, columns but no rows |
| Both clients print words, not codes | `analysis.test.mjs` (web), `reports_test.dart` (phone), and the rendered pictures below |

**Looked at**, not merely tested: the Reports Centre tax section was rendered in a real browser
in Arabic/light and English/dark (`tools/screens/shots/tax-summary-*.png`) and built on a phone
surface in all four language/theme combinations (`mobile/test/shots/reports-tax-*.png`). On
screen, in both languages and on both clients, the grouping reads *محصَّلة أم مدفوعة* /
*Collected or paid*, the rows read *محصَّلة من العملاء* / *Collected from customers* and
*مدفوعة للموردين* / *Paid to suppliers*, and 71,984.232 − 59,743.251 = 12,240.981.

## 8. What is not done

- **Nothing has been reconciled against Odoo's own tax reports.** That is OWN-04, and it needs
  a live connection the owner has not yet authorised. Until then every figure in this file is
  derived from the demo dataset and from hand-written test ledgers.
- **No jurisdiction's return has been implemented**, and none will be without the independent
  validation §11 requires.
- **The company tax settings have not been photographed on the phone.** They were web-only until
  V4, which put them on the phone too: `mobile/lib/ui/screens/legal/tax_settings_screen.dart`.
  The web's screen is `backend/resources/js/pages/legal/TaxPage.vue` at `/legal/tax`, where
  `/admin/tax` still leads, under the permissions named in §3. Until TAX-02 it did not exist:
  the routes had been written and no client called any of them, so the only writer of
  `tax_category_assignments` was the controller and nothing could reach it — which left *Tax by
  return line* able to answer `unknown` and nothing else. Rendered in both languages, both
  themes and at 414px (`tools/screens/shots/tax-settings-*`); the payloads behind those shots
  are captured from the controller by `Tests\Feature\Tax\TaxScreenFixtureTest`, because
  `premier:generate-demo` produces no `account.tax` records to photograph.
