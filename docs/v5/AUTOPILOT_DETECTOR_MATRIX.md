# What the guardians ask, and what each question rests on

Eight guardians watch a company. Each is a list of questions, how often it asks them, and whom it tells.
A question is answered by a detector of `App\Domain\Intelligence\Insights`: the ones the platform had, and
those in `Insights/Watch` that were added for this. No guardian works out a figure of its own. The questions
stand in `App\Domain\Strategy\Guard\Questions`, and a limit a company set stands on its guardian.

## How to read the table

- **Cause** is what happened. Two questions with one cause about one product, customer or supplier come to one incident.
- **Limits** are the ones that hold until a company sets others. The ones in bold say how large something has to be: a
  sensitivity moves them, up by half when it is low and down to six tenths when it is high.
- **Rests on** names the kinds of record that have to be read and current. Where one never arrived, failed or is late, the
  question is held back. It is not answered from what is there, and nothing that was open counts as over.
- **Costs** is the permission a reader needs beside `strategy.view_finance`. A finding names more where its figures do.

## Revenue Guardian

| Question | Detector | Cause | Limits | Rests on | Costs |
|---|---|---|---|---|---|
| Sales against the days before (`revenue_shift`) | `RevenueShift` | `sales_fall` | **percent 10** | sales_lines | `sales.view` |
| Sales falling month after month (`slowing_sales`) | `SlowingSales` | `sales_fall` | steps 3, **percent 10**, **urgent 30** | sales_lines | `sales.view` |
| Days that stand out (`anomalous_period`) | `AnomalousPeriod` | `unusual_days` | its own | sales_lines | `sales.view` |
| Products that sell less (`falling_product`) | `LinesOfSales` | `falls_product` | **percent 25**, share 10, at_most 3 | sales_lines | `sales.view` |
| Categories that sell less (`falling_category`) | `LinesOfSales` | `falls_category` | **percent 25**, share 10, at_most 3 | sales_lines | `sales.view` |
| Markets that buy less (`falling_country`) | `LinesOfSales` | `falls_country` | **percent 25**, share 10, at_most 3 | sales_lines | `sales.view` |
| Sales teams that sell less (`falling_sales_team`) | `LinesOfSales` | `falls_sales_team` | **percent 25**, share 10, at_most 3 | sales_lines | `sales.view` |
| Subscription income (`recurring_revenue_shift`) | `RecurringRevenueShift` | `subscriptions_shrink` | **percent 2**, **urgent 10** | subscriptions | `sales.view_subscriptions` |
| Sales of the months ahead (`sales_ahead`) | `SalesAhead` | `sales_ahead_fall` | days 90, **percent 15**, **urgent 35**, worst_error 40 | sales_lines | `sales.view` |
| Targets that are behind (`behind_target`) | `BehindTarget` | `behind_target` | **points 15**, **urgent 35**, gone 30 | see below | `targets.view` |
| Income by month (`own_income_falls`) | `OwnBooksMonths` | `sales_fall` | months 3, percent 10, urgent 30 | see below | see below |

## Profit Guardian

| Question | Detector | Cause | Limits | Rests on | Costs |
|---|---|---|---|---|---|
| Margin against the days before (`margin_compression`) | `MarginCompression` | `margin_erodes` | **points 2** | sales_lines | `finance.view_profit` |
| Cost creeping up (`creeping_cost`) | `CreepingCost` | `margin_erodes` | steps 3, **points 2**, **urgent 6** | sales_lines | `finance.view_profit` |
| A mix that earns less (`unfavourable_mix`) | `UnfavourableMix` | `mix_shifts` | **points 1.5**, **urgent 5** | sales_lines | `finance.view_profit` |
| Expenses growing without income (`costs_outgrow_revenue`) | `CostsOutgrowRevenue` | `costs_outgrow_revenue` | **percent 5**, **points 10**, **urgent 30** | operating_expense_lines, income_lines | `finance.view_expenses` |
| Unusual expenses (`unusual_expense`) | `UnusualExpense` | `unusual_expense` | its own | operating_expense_lines | `finance.view_expenses` |
| Off the budget (`budget_variance`) | `BudgetVariance` | `off_budget` | its own | see below | `targets.view` |
| Costs against income by month (`own_costs_outgrow_income`) | `OwnBooksMonths` | `costs_outgrow_revenue` | months 3, points 10, urgent 30 | see below | see below |

## Customer Guardian

| Question | Detector | Cause | Limits | Rests on | Costs |
|---|---|---|---|---|---|
| Important customers buying less (`important_customers_buy_less`) | `ImportantCustomersBuyLess` | `customer_buys_less` | share 5, **percent 30**, **urgent 60**, at_most 5 | sales_lines | `sales.view_customers` |
| Customers who stopped ordering (`customer_inactivity`) | `CustomerInactivity` | `customer_buys_less` | **gaps 3**, days 14 | sales_lines | `sales.view_customers` |
| Customers coming back (`fewer_customers_return`) | `FewerCustomersReturn` | `fewer_return` | **points 10**, **urgent 25**, customers 10 | sales_lines | `sales.view_customers` |
| Sales resting on one customer (`customer_concentration`) | `Concentration` | `hangs_on_one_customer` | **share 25** | sales_lines | `sales.view_customers` |
| Subscribers leaving (`churn_rising`) | `ChurnRising` | `subscribers_leave` | **points 1**, **urgent 5** | subscriptions | `sales.view_subscriptions` |
| Renewals ahead (`upcoming_renewals`) | `UpcomingRenewals` | `renewal_due` | days 30, **share 10** | subscriptions | `sales.view_subscriptions` |

## Inventory Guardian

| Question | Detector | Cause | Limits | Rests on | Costs |
|---|---|---|---|---|---|
| Products about to run out (`stock_runs_out`) | `ShelvesAhead` | `stock_runs_out` | days 30, urgent_days 7, at_most 5, **growth 30** | inventory, sales_lines | `inventory.view` |
| Products to order (`inventory_shortage`) | `InventoryShortage` | `stock_runs_out` | its own | inventory, sales_lines | `inventory.view` |
| Growth held back by stock (`growth_without_stock`) | `ShelvesAhead` | `stock_runs_out` | days 30, urgent_days 7, at_most 5, **growth 30** | inventory, sales_lines | `inventory.view` |
| Too much on the shelf (`excess_inventory`) | `ExcessInventory` | `too_much_stock` | its own | inventory, sales_lines | `inventory.view` |

## Supplier Guardian

| Question | Detector | Cause | Limits | Rests on | Costs |
|---|---|---|---|---|---|
| Suppliers who raised a price (`supplier_price_increase`) | `SupplierPriceIncrease` | `supplier_dearer` | **percent 10**, **urgent 25** | purchase_lines | `purchases.view_supplier_pricing` |
| Supplier prices creeping up (`creeping_supplier_prices`) | `CreepingSupplierPrices` | `supplier_dearer` | steps 3, **percent 5**, **urgent 20**, at_most 5 | purchase_lines | `purchases.view_supplier_pricing` |
| Late supply (`late_supply`) | `SupplyInTrouble` | `supplier_late` | **percent 30**, **urgent 60**, least 3, at_most 3 | receipts | `purchases.view` |
| Incomplete supply (`incomplete_supply`) | `SupplyInTrouble` | `supplier_late` | **percent 15**, **urgent 40**, least 3, at_most 3 | purchase_lines | `purchases.view` |
| Buying resting on one supplier (`one_supplier`) | `SupplyInTrouble` | `hangs_on_one_supplier` | **percent 50**, **urgent 80**, least 2, at_most 1 | purchase_lines | `purchases.view` |

## Cash flow Guardian

| Question | Detector | Cause | Limits | Rests on | Costs |
|---|---|---|---|---|---|
| Cash running short (`forecast_cash_shortage`) | `CashShortage` | `cash_runs_short` | days 90 | invoices | `finance.view` |
| Payments that fall due (`commitments_ahead`) | `CommitmentsAhead` | `cash_runs_short` | days 60, **share 75**, urgent 95 | invoices | `finance.view` |
| Open invoices growing (`receivables_growth`) | `Receivables` | `customers_pay_late` | **percent 10**, **urgent 25** | invoices | `finance.view_receivables` |

## Market Guardian

| Question | Detector | Cause | Limits | Rests on | Costs |
|---|---|---|---|---|---|
| Small products that grow (`growing_product`) | `LinesOfSales` | `grows_product` | **percent 25**, share 10, at_most 3 | sales_lines | `sales.view` |
| Small categories that grow (`growing_category`) | `LinesOfSales` | `grows_category` | **percent 25**, share 10, at_most 3 | sales_lines | `sales.view` |
| Small markets that grow (`growing_country`) | `LinesOfSales` | `grows_country` | **percent 25**, share 10, at_most 3 | sales_lines | `sales.view` |
| Competitors, offers and reputation (`told_by_another_part`) | none | `told_from_outside` | its own | see below | see below |

## Operational Guardian

| Question | Detector | Cause | Limits | Rests on | Costs |
|---|---|---|---|---|---|
| Late deliveries (`late_deliveries`) | `WorkInTrouble` | `deliveries_late` | **percent 25**, **points 10**, **urgent 50**, least 5 | deliveries | `sales.view` |
| Work piling up (`work_piles_up`) | `WorkInTrouble` | `deliveries_late` | **percent 25**, **points 10**, **urgent 50**, least 5 | deliveries | `sales.view` |
| Gaps in the data (`data_quality_issues`) | `DataQualityIssues` | `data_doubtful` | its own | see below | `admin.view_sync_health` |
| Readings that are late (`sources_behind`) | none | `data_late` | its own | see below | see below |

## The ones without a detector or a source of their own

| Question | How it is answered |
|---|---|
| `own_income_falls`, `own_costs_outgrow_income` | Asked of a company whose books are kept in the platform and of no other. They read its booked months and cost what the figures of its ledger cost. |
| `budget_variance`, `behind_target` | Rest on budgets and targets that were set. Without a target the second says that none is set, and without a budget the first finds nothing. What has to be read for them follows from what was set: a figure whose own books are late is left out, and the answer names it. |
| `costs_outgrow_revenue` | Compares whole months that are over, as many as the days it looks back come to, since wages and rent are posted by the month. |
| Members of a list | One whose amount is not known is no fall and no recovery: it is counted in the answer, and an incident about it stays open. |
| `told_by_another_part` | What competitors, markets, watchlists and the digital presence tell of these days through `SpeaksInABrief`, and what stands in them until somebody takes it off through `TellsWhatStands`: a new competitor somebody confirmed, a price or an offer that moved, reputation, growth that was confirmed and is not used. Only what is worth telling counts, with the permissions each fact names. One matter is one line, however many parts tell of it. Where one of them has not read enough to say, the guardian says which, and what it told before stays open. |
| `data_quality_issues` | The confirmed findings of the data quality center about these books. |
| `sources_behind` | The gate before every other question. It reads when each kind of record was last read whole, and is one incident however many questions it holds back. |

## What a question can come to

| State | What it means |
|---|---|
| found, nothing | It was asked over the days that are named |
| held | A source it rests on never arrived, is still arriving, failed or is late |
| unavailable | It was asked and cannot be answered, with the reason: too few months, no recorded cost, a forecast that was too far off before |
| does not apply | The company does no such business: it holds no stock, has no subscriptions, buys nothing |
| failed | It broke. The others go on, and after three times it is left aside for seven days |
| set aside | It broke three times and is tried again later |

## What tells a decline from something that only looks like one

| It could be | What is done |
|---|---|
| Records that did not arrive | The gate above, and a run of months ends at the first month that was not read from its first day |
| Books that cannot be added | Two currencies are never added. Each set of books is watched by itself, and the incident names it |
| The season | The same days a year before are laid beside it where they were read, as another explanation |
| One large order or refund | One day that carries most of the change is named, and returned goods stand beside the sales |
| A price, a mix or a discount | Orders, value of an order, discount and returned value each speak for it, against it or are not known |
| A cost that was never recorded | A margin is not worked out over it. The question says what is missing |
| Stock of today | It is never taken for the stock of an earlier day |
| Two units of measure | Prices and quantities are compared within one unit, and a mix of units is said and not added |

None of this proves a cause, and every diagnosis says so.

## Where it is tested

`WhatTheDetectorsFindTest` asks the detectors that were added over invented books. `GuardiansLookTest` follows a look
from the turn that is due to the incident. `WhatIsDoneAboutItTest` covers approval, work, measuring, forecasts and what is
learned, and `GuardAddressesTest` who is answered what.
