# How a tax is calculated and reconciled

This is for somebody who has to check a figure or change the engine, and it says what the code does now. How a rule is written, reviewed and put in force is in `RULE_ENGINE_AND_SOURCE_VERSIONING.md`; who may open which company is in `ISOLATION_AND_PERMISSIONS.md`.

A class named here is in `backend/app/Domain/Legal/Tax` unless this table places it elsewhere under `backend/app`.

| Folder | Classes |
|---|---|
| `Providers/Legal` | `RuleWorkings`, `TaxBalances`, `TaxMeasures`, `TaxMissingData`, `TaxDueInCash`, `TaxAlternatives`, `TaxWorkingRecords`, `TaxWorkpapers`, `TaxInThreePlaces` |
| `Domain/Reporting/Statements` | `RecordedTax` |
| `Domain/Tax`, `Domain/Quality/Checks` | `TaxCategory`, `TaxConsistency`; `TaxInAgreement` |
| `Domain/Legal` | `JurisdictionRegistry`, `Packs/FirstPlaces`, `Rules/RulesInForce`, `Rules/LawOfAPlace`, `Rules/RatesForEntity`, `Simulation/ChargeBasis`, `Audit/HistoricalAudit`, `Audit/RemediationRequests`, `Closing/ClosingExplanations`, `Monitoring/Restatements`, `Monitoring/Watch/TaxWatcher`, `Derived/ThresholdPosition`, `Derived/LimitCurrency`, `Exchange/RateLists`, `Exchange/PublishedRates`, `Capabilities/PlaceSupport`, `Tower/TaxInScope`, `Tower/GroupMoney` |
| `Domain/Intelligence/Audit` | `BooksAudit`, `FindingRegister`, `Checks/InvoiceTaxAgreement`, `Checks/TaxSettingsAgreement`, `Checks/TaxCollectedAndPaid` |
| `Domain/Money` | `Money`, `MoneySum`, `CurrencyConverter`, `CurrencyPrecision` |
| `Domain/Analytics/Support`, `Domain/Analytics/Kpi`, `Domain/Support` | `Metric`, `Unavailable`; `FinanceMetrics`; `CalculationArtifacts` |
| `Models` | `LegalTaxRefundStep` |

Odoo is read and never written to. Records are matched only within one Odoo connection. Amounts are exact decimals. Every figure is a `Metric`, and one that is not known has a reason in place of a number.

## 1. Five figures, and why no two are added

| Figure | What it says | Made by | Read from |
|---|---|---|---|
| Recorded | The tax Odoo posted on the documents of the period | `TaxPosition`: `tax_collected`, `tax_paid`, `tax_net`, `taxable_base`. `RecordedTax`, for one company: `charged`, `collected`, `recoverable`, `paid`, `outstanding` | `invoice_taxes.tax_amount_company` and `base_amount_company`, each times `sign`, on posted lines that were not removed, by `invoice_date`. `paid`, `outstanding` and the settled share in `collected` come from `accounting_entry_lines` |
| Estimated | What the approved rules make of the same period | `RateDecision` and `TaxWorking`, for `TaxPosition` (`tax_estimated`) and the returns in part 8 | Rules: `legal_rule_versions`. Sales: `invoice_items.price_subtotal` or `price_total`, times `sign`. Supplier documents: `invoices.amount_untaxed_signed`. Profit: the ledger, through `FinanceMetrics::netProfit` |
| Provision | What the business states it expects to owe for a period nobody has settled | `TaxProvisions` | `legal_tax_provisions.amount`, approved and not superseded |
| Payable | For one set of books, tax, place and period: what is due with assessments and penalties, less what was paid and what a decision took off, plus what was given back | `TaxBalances` and `TaxBalance` | The return that was handed in (`FiledTax`, from `legal_filings`), else the estimate. `basis` says which: `filed`, `worked_out`, `not_known` |
| Paid | What went to an authority | `TaxSettlements`. Apart from it, what the books show: `paid` in `RecordedTax` | `legal_tax_payments.amount`; `accounting_entry_lines` on the tax accounts |

They are five answers about one liability: what was posted, what the rules ask, what is expected, what is left, what has gone. A sum of any two counts the same tax twice, so each has a key or a column of its own and no class adds them. What is added is always of one kind:

- `TaxProvisions` adds the provisions an entity carries (`carried_total`), and gives no total where they are in two currencies.
- `TaxInScope`, on the control tower, adds the estimates of different taxes of one entity, after credits, in one currency. The recorded tax is a second figure beside it.
- `TaxCountedOnce` adds up what is owed over several periods. Of a year and a quarter inside it only one speaks for the days they share, and each line left out names the one that counts. Two periods that merely overlap both stand and say so.
- `TaxDueInCash` gives the cash statement each tax once: assumed while it is only worked out, confirmed once its return was handed in, and left to the books where `legal_tax_book_entries` names the entry that already carries it.

Names to read with care:

- `tax_paid` in `TaxPosition` is the tax suppliers charged. It is not money sent to an authority.
- `collected` is each invoice's tax in the share of it that had been settled by the last day, so it is always an estimate.
- `paid` in `RecordedTax` is debit less credit on the tax accounts, in entries that are not documents and also hold a bank or cash line. Once another kind of entry, such as a closing entry, has moved those accounts, there is no figure.
- `outstanding` in `RecordedTax` is what the tax accounts held on the last day, for every period up to then. In `TaxBalances` it is one period's. The tax accounts are the ones Odoo posted the documents' own tax lines to; none is guessed from its name.

Recorded figures are `ok`, except `collected`. Estimates and provisions are always `estimated`. What is still owed is `ok` only where a return that was handed in states the tax and a payment is recorded. With no payment recorded it is an estimate that says so, because silence does not mean that nothing was paid.

`TaxPosition` covers one legal entity: all its companies linked with the state `verified`, or one set of books when asked for one. Books in two Odoo accounts are never added: such an entity has no figure of its own and is read one set of books at a time (`EntityBooks::whyNothingCanBeAdded`). Across several entities `GroupMoney` gives no total in that case either. An entity that is on no Odoo has its own entries, and what they cannot say of a tax is said to be missing. Every amount costs `tax.view_exposure`, which can be held for one company and not for another. Beside it the recorded half costs `finance.view_tax`, the worked out half `legal.view_financial_exposure`, and a difference both (`TaxDisclosure`).

The addresses are under `api/v1/legal/entities/{entity}/`: `tax-position`, `tax-reconciliation`, `tax-working` (worked out now), `tax-workings` (those that were kept), `tax-withholding`, `other-taxes`, `tax-settlements`, `tax-lateness`, `tax-provisions`, `tax-credits`, `tax-period-results`, `tax-loss-schedule`, `tax-adjustments`, `tax-place-figures`, `tax-liability-events`, `tax-alternatives`.

## 2. How a rate is found

`RatesInForce` gathers the rules and `RateDecision` puts them to each kind of sale. Withholding is asked for each supplier's country and kind of payment (`WithholdingRates`). A rate on a profit, on input tax, on online services or on an adjustment is asked once for the entity, as on the last day of the period, or of each part of it where the law changed (`RatesForEntity`).

1. **Place.** `LawOfAPlace::reaching()` gives the entity's place and every place it is part of. The rules of all of them are asked together. The nearest does not win: two that disagree are a doubt. A sales tax, a tax on profit and a tax on online services are asked of one place at a time.
2. **Day.** `RulesInForce` reads approved versions only, and none from a pack marked `test_only`. A version governs between its own first and last day, until the one that supersedes it begins, or until a later pack drops the rule. A withdrawn pack governs nothing, and what it replaced does not come back. The period is cut where the law changed (`rate_changed_on`) and each sale goes by its own `invoice_date`. A day with no version has no rate, and the answer says so. Where nothing says which of two versions replaced the other, the one that began later stands, and two that began on one day settle neither (`rules_ambiguous`).
3. **Tax.** A rate counts where its unit is percent and it is about this tax (`TaxType::of`). `vat` and `gst` are two names of one tax, and the one the rules use is taken. A rate with a `RateBasis` (`input_tax`, `expense_added_back`, `income_left_out`) is a share of something else, and one on the declared value of goods (`ChargeBasis::isAtTheBorder`) is charged on an import. Neither is ever a rate on a sale.
4. **Kind of sale.** A rule can ask eight things, listed in `SaleAttribute`: `product_category`, `product_kind`, `product_reference`, `customer_country`, `supply_country`, `customer_is_a_business`, `customer_has_a_tax_number` (as recorded, not as valid) and `fiscal_position`. What Odoo does not hold is unknown, and no default stands in for it. Sales that give the same answers are one group, called a shape. More than 2,000 shapes are refused.
5. **Answer**, one of five:

| State | When | Tax |
|---|---|---|
| `decided` | One rate applies, or several rules state the same one (`agreed_with`) | The price at that rate |
| `relieved` | An approved relief exempts the sale or puts it outside the tax | None, and the sale leaves the taxable base |
| `no_rule_applies` | Every rule says no, or there is none | No figure |
| `several_rates_apply` | Rules, or reliefs, that apply state different rates, or one rate on different terms | No figure |
| `not_settled` | A rule or relief that would give another rate could not be answered, two versions claim the day, or the rate is on a base that a sale line does not give | No figure |

No order, place, date or size of rate ever chooses between two rules.

- **Exceptions** (`TaxRelief`). A relief that applies settles the sale whatever rate would have stood, and the answer names that rate (`instead_of`). `zero_rated` and `reduced` leave a rate, so the sale stays in the taxable base. `exempt` and `outside_scope` take it out. A relief that does not say how much it leaves gives no figure. What a relief or a treaty would change is worked out beside the figures, for review, and goes into none of them (`TaxAlternatives`, `ReliefOnSales`).
- **Tax in the price** (`RateTerms`). A rule states `exclusive`, which is the default, or `inclusive`. Exclusive: price x rate / 100. Inclusive: price x rate / (100 + rate), on `price_total`, and the base is the price less that tax. A line with no total leaves no figure.
- **Purchases and reverse charge** (`PostedTax::onPurchases`, `VatReturn`). Somebody with `tax.manage_settings` sorts Odoo's taxes into the categories of `TaxCategory` (`tax_category_assignments`). Input tax comes back only by an approved rule with the basis `input_tax`. A tax nobody sorted is taken with the recoverable ones and named on a line of its own. Tax that is not recoverable, was withheld from a supplier, or was taken off under a tax nobody sorted is shown and left out. A tax sorted as reverse charge, or one that posted both signs on one document, is two amounts, as the books recorded them: `reverse_charge_due`, which is owed and part of output tax, and `reverse_charge`, which comes back at the approved share.

- **Bands of a profit** (`ProfitBands`). A rate can be for a part of the profit, and each part is charged at its own. A part no approved rule speaks of, or one that two rules claim, leaves no total. The bands are for a year, so a shorter period is told to choose a whole one. A relief stands in place of every band, and one that holds for a part of the period leaves the tax without a figure.
- **A second country** (`RegisteredPlaces`, `PlacedDocuments`, `PositionAbroad`). Where the entity is registered for a tax abroad, that place is worked out by itself, by its rules and in its currency, from the documents that fall there: by the answer to the place of supply, by what somebody recorded, or by a fiscal position with a tax number of that country. A document nothing places is counted and is in no figure of that place. The estimate at home goes on taking in every document of the books, and the page says so.
- **A profit in two places** (`ProfitDivision`, `DivisionInForce`). An approved rule says whether a place taxes all of it, what was earned there, or a share by sales, wages, property and people. What it needs is recorded by a person for each place (`legal_tax_place_figures`) and never read off the books.
- **A profit taxed twice** (`DoubleTaxRelief`, `ReliefAbroad`, `CreditsAbroad`). An approved rule leaves the profit from abroad out, or gives a credit for the tax paid there with the limit it states. Where a treaty names the other way than the rule, there is no figure until a rule says that it stands over treaties. Tax that customers abroad held back is listed from the books and proposed as a credit (`SalesTaxedAbroad`).

In a return one line with no figure leaves its total with none (`TaxComputation::total`). `tax_estimated` is different: it covers the shapes that were settled and says how many of how many (`covers_the_whole_period`).

## 3. Rounding, currencies and the sign

`TaxWorking` does the arithmetic of every tax, in this order: bring each amount into the currency of the tax, add them, round the price, work out the tax, round the tax. A converted amount is held at six places. After that it rounds half up to the places of the currency, twice and no more. A total adds lines that are already rounded, so it is what a reader gets by adding them.

- **Decimals.** `CurrencyPrecision` takes `currencies.decimal_places` as the connected accounts publish it, the widest where they differ, then `premier.currency_decimals`, then 2. By that setting KWD, BHD, OMR, JOD, TND and LYD have three. `Money` keeps six (`Money::SCALE`). The most of a profit that losses may use is rounded down, so a cap is never passed.
- **Currency of the tax.** `TaxCurrency` takes the one the rules name (`tax_currency`), else that of the books, and the working says which. What the books recorded is restated in it before the two are compared. `conversion_basis` says whose day counts: `transaction_date` (the default), `period_end` or `authority_published`. Rules that name two currencies or two days settle neither. Under `authority_published` the rates are those of the place whose rule asks (`PublishedRates`): copied from the authority's own text, approved by a second person (`RateLists`), good for the days they were published for and for no other. A pair or a day nobody recorded has no figure, and the rate of the books never stands in for it. The platform ships none.
- **Exchange rate of the books.** `CurrencyConverter` reads `currency_rates` of the company's own Odoo account: the latest on or before the day, at most 31 days old (`premier.fx_rate_tolerance_days`), the company's own before one that belongs to no company. Where only the opposite pair is published, it is inverted. A missing rate is never taken as 1. `MoneySum` gives a whole sum or none, and names the currency and the day that stopped it. Sale lines are read in the currency of their document, posted tax in the currency of the books as Odoo converted it.
- **Other days.** A payment is converted at the day it was paid, a refund at the day it arrived, each country's tax on online services at the last day of the period, and a tax in the cash statement at the day the statement begins.
- **The reader's currency.** `InReadersCurrency` shows a result in it beside the real one. It is for reading and goes into no sum.
- **Sign.** The mirror keeps an amount as its own document shows it and a `sign` beside it, minus one on a credit note. Every sum is of amount times `sign`, on sales and on purchases, so a credit note takes away on the line, the rate and the day it belongs to. Withholding reads `invoices.amount_untaxed_signed` with its sign turned, to the same effect.

## 4. What has to be there before a figure moves

Recording costs `tax.prepare_calculations`. Approving, releasing and concluding cost `tax.review_calculations` and the password, and nobody approves what they prepared, whoever asked for the approval, the owner included (`TaxDecision`).

| What | Kept in | What it needs | What moves |
|---|---|---|---|
| Provision | `legal_tax_provisions` | A basis in both languages and an approval | Its own figure and no other |
| Credit | `legal_tax_credits` | An approval, `eligible`, and this tax, place and currency, wholly inside the period | The estimate after credits (`CreditsApplied`) and the total of a return (`CreditLines`). Credits never take it below nought, and what is unused is shown |
| Loss | `legal_tax_period_results` | An approved result for every earlier period with no gap, in one currency, unless the entity was formed on or after the first day of this one. An approved loss relief rule of the place, or of what it is part of, in force on the period's last day | The taxable profit, through `LossSchedule` |
| Adjustment to profit | `legal_tax_adjustments` | An approved rule with the basis `expense_added_back` or `income_left_out`. A rule with nothing recorded leaves no figure: nought has to be recorded too | The taxable profit |
| Place of a profit | `legal_tax_place_figures` | A rule that divides or relieves the profit, and one recorded answer for each thing it asks. A correction replaces it with a reason | The part of the profit a place taxes, and the credit's limit |
| Assessment, penalty | `legal_tax_liability_events` | The authority's paper. An assessment waits for a second person, a penalty stands once it is written down | What is still owed, upward |
| Reversed, cancelled, resolved | `legal_tax_liability_events` | A paper, a day, a reason and a second person. Never more than is owed at that moment (`TaxLiabilityDecision`) | What is still owed, downward |
| Payment | `legal_tax_payments` | Books, tax, period, an amount above nought, a reference, and a day that has come where the entity is. No approval, but it is taken off what is owed only once a document or the books show it, and whoever may not see what is owed records none | What is still owed |
| Refund | `legal_tax_refund_claims`, `legal_tax_refund_steps` | Each step in its turn, an amount on `agreed` and `received`, neither more than was claimed | Only `received` moves the balance. The rest is shown as awaited |
| Treaty rate | `cross_border_determinations`, `tax_treaty_versions`, `tax_treaty_rates` | A claim a qualified person concluded, or checked records where the supplier is a related party under one agreement (`TreatyClaims`) | The rate on that supplier's documents. Until then the whole rate stands |
| Online service | `supply_classifications`, `cross_border_determinations` | A person's word on what was sold, and a settled place of supply or a customer at home | `DigitalServices`. One sale still waiting leaves no figure |
| Lateness | Nowhere | A due day from a filing duty, and an approved penalty rule in force on the due day in that very place. The tax due too, for late money and wherever the rule charges a share of it | No other figure. It is what a delay could cost, an estimate or a range |

- **Several sets of books.** Nothing says which of an entity's books a credit or an earlier loss is for. In a return for one of several sets, credits that count leave the total with no figure, and the tax on profit never has one. The line that stops it says `rules_do_not_settle_it`.
- **Provisions, credits and period results** share one life (`TaxLedger`): `proposed`, `approved`, `rejected`, `withdrawn`, `released`. Carried means approved and not superseded. One provision, and one period result, is carried for any one day of a tax in a place; credits may overlap. An approval is for the exact content: the signature is worked out again from the row, and a row that changed is refused. Approving and releasing ask for the password again. The database refuses to delete an approved row or to change what it says. It is replaced by an approved revision, or taken off by a release with an approval of its own.
- **A liability stays until something on record ends it.** Turning a register or a part of the center off, or changing the tax settings, ends nothing: what was filed, assessed, charged or paid is still read, still owed and still on the balances and in the cash forecast (`TaxesOnRecord`, `TaxLedgerRest`). A register that is off takes only what ends a liability. One thing may stop, where whoever turned it off asked for it: the estimate for periods still to begin of a tax whose registration is on record as ended.
- **How a payment settles one.** A payment names the tax, the place, the period and the books, and comes off that balance only. Money for two periods is two payments. More than was due leaves a balance below nought for that period, which is what the authority owes, and goes to no other. Where an entry in the books already carries the tax as something to be paid, somebody names that entry (`legal_tax_book_entries`), and the cash forecast then counts the entry and not the register. It counts at once where the entry comes to exactly this tax, where somebody posted it on an account the taxes of these books go to, or where a document is named. Any other waits for a document or a second person and changes nothing until then (`TaxEntryTies`). An entry for several taxes is divided between them, never for more than it holds, and none of them counts as paid by it before all of it is paid (`TaxEntriesToday`). An open entry that may be a tax still counted from its record is offered on the ledger, and the cash statement warns; nothing is tied by itself (`TaxEntriesOffered`).
- **A return that was turned down.** What it declared stays owed, with the remark that it was refused, until another return, an assessment or a documented event takes its place. For what a delay costs it counts as not handed in.
- **What an authority owes back** has a kind of its own, owed back and not received, and is in no total of what is owed (`TaxRecordKind`). A penalty on a tax that is only estimated is a recorded liability by itself and is listed as one.
- **Losses** are used oldest first, within the ceiling and the years the rule states. The schedule stops at a period nobody recorded. A carry-back is named and never applied. No balance is stored.
- **Payments and refunds.** A payment is never edited: one recorded wrongly is taken off with a reason and stays readable. A refund goes by the steps `prepared`, `claimed`, `queried`, `agreed`, `refused`, `received` and `dropped`, in the order of `LegalTaxRefundStep::TRANSITIONS`.
- **Lateness** (`Lateness`, `LatenessCharge`). A late return and late money are two things. Payments settle the tax in turn, and each part paid late is charged for its own days. With no rule in force the page says so, and that this does not mean it costs nothing. A fine an authority did impose is a record of its own: one on a tax is put on the register of that tax as a penalty and the risk follows it, so that the two never differ (`FinesOnTaxes`).

## 5. Reconciliation

| Compared | One side | The other | By |
|---|---|---|---|
| Rules and books | The estimate, or the lines of a return | The posted tax lines | `TaxPosition` (`estimate_difference`); `TaxMeasures`, for one set of books; `TaxReconciliation`, for a close |
| The same for past periods | The estimate at the law of each period | The posted tax lines | `HistoricalAudit`, for a period that has ended. Above 0.0005 it is a finding. So are two versions that claim the period and sales with no settled rate, and then no tax is compared |
| Profit before losses | The return | The result approved on the register | `CorporateTaxComputation` (`result_on_record`). It says whether they agree; no difference is taken |
| Withholding | What the rules hold back | What the documents show withheld | `WithholdingSchedule`. Shown side by side; no difference is taken |
| A document and its lines | `invoices.amount_tax` | The sum of its `invoice_taxes` | `InvoiceTaxAgreement`, each day (`BooksAudit`) and at a close |
| Books, rules and register | What Odoo posted, what the rules come to | What the return, the payments and the entries say | `TaxInThreePlaces` for `TaxInAgreement` on the data quality page: one line for each entity and tax where they differ, with both amounts and the page that shows them. A few periods of about a year, for whoever may see both halves |
| Settings and books | Registrations, tax categories, `company_tax_settings` | The posted tax | `TaxConsistency`; through `TaxSettingsAgreement` each day and at a close |
| Tax accounts and documents | The tax on documents | Tax carried to income or cost by hand, and documents that post to a tax account without a tax | `TaxCollectedAndPaid`, each day |

The difference between the rules and the books is the estimate less the record. It is one of these:

- a figure, always `estimated`, because it is no surer than its less sure side;
- `nothing_to_compare`: one side is missing;
- `rate_not_settled`: a shape of sale has no settled rate, so the estimate covers less than the record;
- `missing_exchange_rate`: some sales have no value in one currency;
- `not_permitted`: the reader may see one half only.

`TaxMeasures` takes a difference for `charged`, `recoverable` and `net`. It takes none for `collected`, since a rule says when tax is owed and not when a customer pays, nor for `outstanding`, since the two sides cover different periods.

Who may settle one:

- **Rules and books: nobody, by any act here.** There is no field for it and no state of being settled. It is worked out on each read and goes when a side moves: a document corrected in Odoo and read again, a tax sorted (`tax.manage_settings`), an exchange rate, or a rule version put in force (`legal.approve_rules`). `TaxWatcher` gives notice of one for the quarter that ended, and a notice has nothing to settle.
- **A finding on a past period** (`legal_audit_findings`) states both figures and not which is right. Somebody with `legal.manage_obligations` may ask for it to be put right (`RemediationRequests`). That opens a task, and the request stands where the task stands: `requested`, `in_progress`, `done` or `declined`. `done` is a person's word, and the next run is what checks it. Nothing is sent to Odoo.
- **A finding of the daily checks** (`books_audit_findings`) is `open`, `explained` or `gone`. Somebody with `legal.manage_obligations` may explain it in words (`FindingRegister::explain`), or ask as above. An explanation holds for the amount it was given on: when the amount changes, the finding is open again. Only a run that looked and did not find it makes it `gone`.
- **At a close**, an explanation (`ClosingExplanations`) holds for exactly the finding the person was looking at. A check that could not run cannot be explained.
- **A rule corrected backwards** moves the estimate of the old period at the next read. What was handed in, a working that was kept and a past period that was examined stay as they were. `Restatements` raises a question beside each filed duty and each examined period that rests on the earlier version, and somebody with `legal.approve_actions` answers it with a reason: `left_as_it_was` or `to_be_corrected`.

## 6. When there is no figure

A `Metric` is `ok`, `estimated`, `range` or `unavailable`. An unavailable one has no value, a `reason` from `Unavailable`, and a sentence in English and Arabic that names the cause. The pages print the sentence where the amount would be. No state means nought: nought is shown only where it was read or worked out.

| Reason | When | What settles it |
|---|---|---|
| `no_rate_rule_in_force` | No approved rule states a rate for this tax, place and day, or the entity names no place | An approved rule |
| `rate_not_settled` | There are rates and none could be settled for these sales. In `TaxPosition` also a period with no sales, where a return says nought | What the sentence names: a record in Odoo, or the rules |
| `rules_do_not_settle_it` | The rules name two currencies or two days, or published rates of two places; a rate asked for the entity is stated two ways or turns on a fact nobody recorded; a profit tax rate, a relief from that tax that reaches the entity or the share of an adjustment changed inside the period; or a profit, a loss or a credit would have to be divided | The rules, or the fact the sentence names |
| `missing_exchange_rate` | No rate within 31 days for an amount that has to be converted | The rate in Odoo |
| `never_synced`, `before_coverage` | The records were never read, or not back to the first day. A return that stops because its documents were not read that far carries the code `no_rate_rule_in_force`, with the right sentence | Reading them |
| `tax_lines_not_mirrored` | A document has tax in `invoices.amount_tax` and no tax line | Reading the invoice taxes again |
| `base_not_mirrored` | What the tax is charged on is not kept here | A source |
| `data_not_available` | Something else is missing, and the sentence says what | What it names |
| `nobody_recorded_it` | A person has to record it, nought included | Recording it |
| `taxable_result_not_recorded`, `no_loss_relief_rule_in_force`, `loss_relief_not_settled` | The loss schedule stops there | That period's result, or the rule |
| `worked_out_from_an_unknown` | A part of the sum has no figure | The part, which has a reason of its own |
| `nothing_to_compare` | A side is missing, or the two cover different days | The missing side |
| `no_credit_on_register` | No approved credit for this tax and period | A credit that is recorded and approved. The answer does not say that nothing could be claimed |
| `not_permitted`, `no_company_in_scope` | The reader lacks the permission that is named, or no company is linked | The grant, or the link |

`TaxMissingData` lists in one place all that a period was worked out without, whether or not it emptied a figure: books, tax lines, exchange rates, approved rules, sales, taxes nobody sorted (`taxes_not_sorted`) and registrations (`no_registration_on_record`).

## 7. Replay

A figure on a page is stored nowhere. It is worked out on each read. What can be kept is its working.

- **The steps.** The figure of a `TaxWorking` is computed from its steps and from nothing else: the records read, by kind and how many, and by number in one that is kept; each amount with its currency, its day and its exchange rates with the day each was published; what the rate is charged on and whether the price holds the tax; the rule by key, version and pack version; each relief; the rate; the places and mode of rounding; then price, base and tax. Nobody is named in it.
- **Keeping.** `TaxWorkingRecords::keep` stores a whole return in `calculation_artifacts`, through `CalculationArtifacts`: its text and a sha256 digest of it, the rule versions by pack, when the books were last read, what was asked, the numbers of the records and the engine version. The kinds are those of `RuleWorkings::KINDS`: `vat_return`, `sales_tax`, `corporate_tax` and `withholding_tax`. Asked again over the same reading of the books and the same rule versions, the same answer is the same row. A trigger refuses to change one. It costs `tax.prepare_calculations`.
- **Doing it again.** `TaxComputation::again` does the sums from the steps and asks neither the books nor the rules. Each line has `kept`, `again` and `agrees`, and a total is added from the lines as they came out again. A line that does not agree is marked. A figure that was read and not worked out, the profit in the books for one, is carried and not checked.
- **Changing the engine.** A working in another `SHAPE` is refused and not guessed at, so a change to what a step means needs a new number.
- **As a file.** `TaxWorkpapers` exports the figures, steps, rule versions and record numbers, for a reader who also holds `reports.export` and `tax.export`. The file says it is a draft working paper and that nothing was sent.

## 8. Coverage as it is

**No rate, rule or treaty comes with the software.** The seeders create roles and the Odoo connection. A place is in the list because somebody entered it (`JurisdictionRegistry`) or added the first list (`FirstPlaces`: names, what lies in what, time zones and empty packs). Either way that says nothing about its law, and a country in the list is not a country that is supported: with no approved rule there, no tax is worked out in it and the answer is `no_rate_rule_in_force`. The rules in the tests are invented.

`PlaceSupport` gives each place one word, worked out each time: `nothing_held`; `software_tested`, a pack on record that is invented or holds no rule in force; `texts_held`, an accepted text and no rule in force; `rules_approved`; and `certified`, which takes an approved rule in force, a qualified signature that still covers the file, and a filing the authority accepted with its own paper on record.

| Tax or matter | How far | What the software does |
|---|---|---|
| `vat`, `gst` | Computed | `VatReturn`, total `net_tax`: output tax, less input tax that may be recovered, less credits. For each registration abroad as well |
| `sales_tax` | Computed | `SalesTaxByPlace`, total `sales_tax_due`: each place with an approved rate by itself. A customer is placed by the name in `partners.state_name` or `partners.city`. One in the country who cannot be placed, or whose place has no approved rule, leaves the total with no figure |
| `corporate_income` | Computed | `CorporateTaxComputation`, total `corporate_tax_due`: the profit in the books, adjustments, losses, the division between places, the rate or its bands, relief for tax abroad, credits. A country and a state in it are two taxes and are not added |
| `withholding` | Computed | `WithholdingReturn`, total `withholding_due`: each supplier document at the rate of its own day. The supplier's country stands in for tax residence, and a supplier with none recorded is shown and left out |
| `digital_services` | Computed | `DigitalServices`: each country's rate on the sales placed there |
| Credits, provisions, period results, adjustments, payments, refunds, assessments | Recorded only | Keeps what a person states. It works out no right to any of them |
| Residence, economic nexus, permanent establishment, treaty claims | Asked | An approved rule may indicate one, and a qualified person concludes it (`TaxStanding`) |
| Registration thresholds | Compared | `ThresholdPosition` sets the books against each approved limit. A limit in another currency is compared at the rate of the day the rule names, else not at all (`LimitCurrency`). Days the books cannot speak for leave it open (`WindowOfBooks`). Near starts at 80%, the platform's own mark |
| `payroll`, `customs` | No source | No payroll records and no import declarations are read. The answer is `base_not_mirrored`, never nought. The rules are still listed, and payments can be recorded. The simulator (`Domain/Legal/Simulation`) puts approved duty and wage rates to values somebody typed for a scenario, and none of that is in a figure here |

What is computed needs an approved rule, and a return is for one set of books. Not worked out, and said to be:

- transitional rules for losses, and a loss carried back;
- an exemption that raises the rate on the rest, and an exemption beside a division of the same profit, because no rule has a field for either;
- what the other side of a payment gets back, because its profit is not known here;
- tax a customer held back only when paying: it is on no document, so somebody types it on the register.

`TaxDomain` lists every matter of the tax centre, and `DomainCoverage` says for one entity and day which are `rule_in_force`, `not_covered`, `no_source`, `on_record` or `nothing_recorded`.

## 9. The tests

Under `backend/tests`, in `Feature/Legal` unless a folder is given.

| Part | Tests |
|---|---|
| 1 | `TaxPositionTest`, `RecordedTaxTest`, `TaxBalancesTest`, `TaxLiabilityStaysTest`, `BooksInTwoAccountsTest`, `TaxProvisionTest`, `TaxInCashFlowTest`; `Architecture/LegalTaxMirrorBoundaryTest`, that nothing legal writes to what Odoo recorded |
| 2 | `RateDecisionTest`, `RateContractTest`, `TaxPositionTest`, `TaxReliefTest`, `LawOfAPlaceTest`, `TaxInPartOfACountryTest`, `VatReturnLinesTest`, `RuleReportsTest`, `TaxAlternativesTest`, `ProfitTaxInBandsTest`, `TaxInASecondCountryTest`, `ProfitDividedBetweenPlacesTest`, `ProfitTaxedInTwoCountriesTest`, `ReliefOnAPaymentReceivedTest`; `Unit/Legal/ProfitBandsByHandTest` |
| 3 | `TaxWorkingTest`, `OwnExchangeRatesTest`, `PublishedExchangeRatesTest`, `LimitInAnotherCurrencyTest`, `VatReturnLinesTest`; `Unit/Money/MoneyTest`, `Unit/Money/CurrencyConverterTest` |
| 4 | `TaxLedgerLifecycleTest`, `TaxLiabilityStaysTest`, `TaxHeldBackAbroadTest`, `TaxLedgerReleaseTest`, `TaxCreditTest`, `LossScheduleTest`, `TaxSettlementTest`, `TaxLatenessTest`, `ProfitTaxByPlaceTest`, `WithholdingScheduleTest`, `TaxTreatyTest`, `DigitalServicesTaxTest`, `TheDayWhereTheEntityIsTest` |
| 5 | `TaxReconciliationTest`, `HistoricalAuditTest`, `TaxRegistrationsTest`, `BooksAuditApiTest`, `ClosingLedgerReviewTest`, `ReEvaluationTest`; `Feature/Quality/TaxAgreementTest`, `Feature/Quality/TaxOnTheRegisterAgreesTest`; `Feature/Intelligence/Audit/BooksAuditEngineTest`, `Feature/Intelligence/Audit/TaxAndCurrencyChecksTest`, `Feature/Ai/FinancialAuditTest` |
| 6 | `TaxMissingDataTest`, `TaxBeforeCoverageTest`; `Architecture/UnavailableReasonCoverageTest` |
| 7 | `TaxWorkingTest`, `TaxWorkingRecordsTest`, `TaxWorkpaperTest` |
| 8 | `TaxDomainTest`, `TaxWithNoSourceTest`, `OtherTaxPositionTest`, `OtherTaxesApiTest`, `ThresholdPositionTest`, `TaxStandingTest`; `UsTaxFormsTest`, that no form of any country is written into the program; `Architecture/CapabilityRegisterTest`, for the word a place is given |

The recorded results of a full run stand in `docs/IMPLEMENTATION_TRACKER.md` §10, not here.
