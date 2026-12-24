# `odoo`: the mirror of Odoo and the engines of trade

Paths are relative to `backend/`. `KPI\` is `App\Domain\Analytics\Kpi\`, `AI\` is `App\Domain\Intelligence\`. V5 reads all of it through `CompanyFigures`, never a mirrored table.

## 1. What is mirrored
- Partners, products, categories, units, sales and purchase orders with lines, invoices, payments, shipments, movements, balances, lots, warehouses, subscriptions; accounts, journals, ledger lines, taxes (`app/Domain/Sync/MapperRegistry.php`). **Not mirrored**: supplier price lists, reordering rules, CRM leads, web shop, price lists, messages. Say "not read", never "none".
- **Key: `(odoo_connection_id, odoo_id)`.** Compare both, or join on our own `id`.
- A model is narrowed by `CompanyScoped` and `MirrorsOdoo` (hides `removed_at`). Both fall away with `DB::table()`: write `whereIn('f.company_id', …)` and `whereNull('f.removed_at')` on every joined table. `company_id` may be null on partners, products and lots: "every company of that account", not "none".
- Deleted in Odoo: `removed_at`, set at night. Archived: `active = false`. No row in `inventory_balances` means zero only where stock was read.

## 2. The end of a synchronisation
- There is no event. The place is `app/Jobs/RunPostSyncPasses::handle()`, after `PostSyncPasses::runAll()` and `KpiCacheVersion::bump()`: there the mirror is joined up. Dispatch **one** unique job for the account from there, not on a sync lane, with ids and a mark of its own ("last looked at"): it runs nearly every minute.
- What changed: `sync_jobs` (by step: status, counts, window). `SyncRun.status` tells succeeded, partial or failed, for a run by hand only.

## 3. Coverage and freshness: said beside every figure
- `AI\HistoricalCoverage::for($context)`: sources with earliest, latest, records; `freshness[step]`. `importedFrom($sources, $context)`, `readBackTo($steps, $companyIds)`: the day before which nothing was read, null for no known limit.
- `(new KPI\WhatWasRead)->missing($context, WhatWasRead::STOCK): ?Metric` is the "never read" answer or null; `marked($metric, $context, $dataset)` makes a sum that lacks an account an estimate that says so. Datasets: INVOICES, LEDGER, ORDERS, ORDER_LINES, STOCK and step names.
- `Analytics\Support\Freshness::forSteps($steps, $connection, app(ProviderFactory::class)->for($connection))`: state, `data_as_of` (the **oldest** success), failing and stale models. `Quality` keeps the list of conditions (page of data quality).

## 4. Asking: context, query, answer
```php
$scope   = app(CompanyContext::class)->resolve($user, $companyIds);      // cut to what the user holds
$context = MetricContext::from($scope, DateRange::preset('last_365_days'), 'KWD');
$query   = AnalyticsQuery::fromArray(['metrics' => ['revenue'], 'dimensions' => ['product'], 'filters' => ['brand' => [3]],
           'sort' => 'revenue', 'direction' => 'desc', 'limit' => 50, 'totals' => true], $user, $context->range);
$result  = app(QueryEngine::class)->run($query, $context);   // rows: keys, labels, metrics[id => Metric], bucket; totals; meta
```
- `InvalidAnalyticsQuery` for an unknown or **not permitted** metric: filter with `MetricRegistry::readableBy($user, $ids)` first. Limits: `fin` §5.
- Dimensions (`AI\DimensionRegistry`): company, connection, product, brand, category, customer, country, city, salesperson, sales_channel, supplier, currency, warehouse, … Grains: hour to year. A snapshot (stock, subscriptions) has no period, no grain and no comparison.
- **Money** is converted by row at the document's day. Orders are `revenue`, what was invoiced `invoiced_revenue`, the books `ledger_revenue`: name the one you show.
- **Units** (`Analytics\Support\UnitBasis`): one unit is told in itself, several of one category in its reference unit, several categories are `units_do_not_convert`. Within one answer all quantities of a category stand in one unit (`AnswerUnits`), those of a product in the unit it is kept in (`ProductUnit::of($productIds)`, `fromReference($quantity)`). Rows in units that do not convert are ordered by the bare number: `meta['order_note']` says so; show it. Read `meta.units`.
- Two periods: `app(ComparisonEngine::class)->run($query, $context, ComparisonMode::PREVIOUS|LAST_YEAR|CUSTOM, $from, $to)`: current, comparison, rows, totals.

## 5. Products, brands, identity across accounts
- A row of `products` is one **variant** of one account; siblings share `(odoo_connection_id, template_odoo_id)`. `default_code` is the SKU; `barcode`, `list_price`; cost by company in `product_company_costs`.
- **The same goods in two accounts are two products**, and nothing matches them. A match of V5 is a table of proposals a person confirms; never write to `products`.
- A category is of one account. A brand (`product_brands`, by rule or by hand) is one list for the installation: the only grouping over accounts, its name seen by whoever sees products of any company.
- One product: `app(AI\Catalogue\ProductStanding::class)->for($productId, $context)`: metrics, previous, trend, customers, warehouses. Best ones: `KPI\ProductMetrics::topProducts($context, 'value'|'quantity', $limit)`, `topBrands`.

## 6. Customers and their rhythm
- **Identity is account and commercial partner**: `KPI\CounterpartyKey::of($connectionId, $odooId)`, `tryParse('<account>:<number>')`. The same customer in two accounts is two.
- `KPI\CustomerDirectory::gaps($context, $multiple, $minimumDays, $limit)`: who is silent longer than usual, from 3 orders on; a seasonal buyer reads as silent. `list`, `profile($context, $key)`; `CustomerMetrics::newVersusReturning`, `topCustomers`; `CustomerProducts::forCustomer` (invoices).
- `AI\Segmentation\RfmSegmentation::run($context)`: **its own window and currency**; say whom `coverage` leaves out.
- `sales.view_customers`, else unavailable or an empty list: ask `can()` first, or an empty list reads as "no customers". Names of customers are personal: `DimensionIdentityTest`.

## 7. Suppliers and the price paid
- `KPI\SupplierDirectory::list|profile` (`purchases.view`; what is owed needs `finance.view_payables`).
- Price over time: metric `average_purchase_price` by `['supplier', 'product']` and month (`purchases.view_supplier_pricing`): after discount, without tax, **in the reporting currency, so a move of the rate reads as a move of the price**. For the supplier's own price add the dimension `currency`. Never read `price_unit`: it is before the discount, in the unit of the line.
- Lead time: `app(AI\Reorder\LeadTimeReader::class)->read($productIds, $context)`: from 3 orders of the pair, else the supplier's whole history, said. "Supplier" is the last one, not the preferred one.

## 8. Stock
- `KPI\InventoryMetrics`: `quantityOnHand`, `productsInStock`, `stockValue` (books), `estimatedStockValue` (always an estimate), `lowStock($context, $limit)` (only where a person set a threshold; sold out is in it), `expiringLots($context, $days, $limit)`. **`lowStockForCompanies` and `expiringLotsForCompanies` ask no permission**: notices only.
- `app(AI\Reorder\PositionReader::class)->read($productIds, $context)`: on hand, free, incoming, next arrival. `StockByItemQuery::items($companyIds, …)` takes ids: check the permission yourself.
- Stock is **now** only; backwards by movements: `AI\Forecast\StockoutScanner::scan([$productId], $grain, $context)`.

## 9. ABC, forecast, reorder
- `app(AI\Abc\AbcEngine::class)->run($query, $context, AbcThresholds::default())`: one additive metric, one dimension; 80, 15, 5 per cent. Use money.
- Forecast: `fin` §6. It repeats the past: never call it the demand of a market.
- `app(AI\Reorder\ReorderEngine::class)->recommend($productIds, $context)`: `[company][product]` with risk, cover, reorder point, suggested quantity, estimated cost, lead time, warnings. **At most 100 products, the rest is cut without a word**: page it. `inventory.view` else `[]`; demand needs `sales.view`. No cost where the purchase unit does not convert. Nothing is ever ordered.
- To use such an engine from a module that may not import it: an interface in the module, its answer in `app/Providers` (example `app/Providers/Legal/DemandOfProducts.php`), *withheld* and not empty where a right is missing.

## 10. Receivables
- `KPI\FinanceMetrics::receivablesAsOf`, `payablesAsOf`, `receivablesAgeing` (`current, overdue_1_30 … overdue_90_plus, total`), by day, in the reporting currency.
- How a customer pays: `AI\Receivables\PaymentBehaviour::forCustomer|ranking|delayByCompany`: all history, from 3 settled invoices on. Show its `caveat`. **It is no credit score and must not become one.**

## 11. What the guards ask
- A new metric or dimension: `MetricVocabularyCoverageTest`, `DimensionIdentityTest`, `DrilldownRegistryTest`, `PhysicalQuantityFilterTest`, words in both clients. A new reason: `fin` §1. A kept answer: `sec` §7.
- A new field from Odoo: `ModelRegistry` **and** the mapper (`MapperFieldContractTest`); old rows have it after a full reconcile.
- Odoo is reached only by `OdooClient`, reading only (`WireBoundaryTest`).
