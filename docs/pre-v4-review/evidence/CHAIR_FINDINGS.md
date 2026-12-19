# Chair's own evidence, established before the refutation round

These two root causes were verified by the chair directly against the tree at the review
baseline. Refuters should NOT re-derive them from scratch; they should instead establish the
full blast radius (every call site) and whether any compensating control exists downstream.

## R1 — identity across Odoo connections is keyed on the bare Odoo id

`app/Domain/Analytics/Kpi/PartnerIdentity.php:35`

    public const PARTNER = 'COALESCE(commercial_partner_odoo_id, odoo_id)';

The *row filter* is connection-scoped and correct (`connectionsOf()`, and
`whereIn('odoo_connection_id', ...)` in `heads()`, `contacts()`, `matching()`, `profilesFor()`).
That was the fix made earlier in this session. It is not the defect reported.

The defect is the *grouping key*. `heads()` does `DISTINCT ON (COALESCE(...))`, `contacts()`
joins `head.identity` to the bare expression, `profilesFor()` does `groupBy('identity')` and
returns `$out[(int) $identity]`. None of those carries the connection. So when one scope spans
two connections, Alpha's partner `odoo_id = 42` and Beta's partner `odoo_id = 42` collapse into
one counterparty: one name wins (`is_company desc, id`), and both businesses' trade sits behind
it.

Reachability is the default path, not an edge case. `CompanyContext::resolve()` with
`$requestedIds === null` sets the scope to *every* company the user may see
(`CompanyContext.php:66-70`), and `connectionIds()` derives whatever connections those span. An
owner with companies in two Odoo accounts gets a two-connection scope by default.

The class's own docblock at `contacts()` shows the hazard was half-seen: `DISTINCT ON (odoo_id)`
is justified there with "Two Odoo connections can both hold a partner with the same `odoo_id`,
and without it the join would multiply every matching document row". That deduplicates the
*multiplication* and leaves the *merge*.

Shape of the fix: wherever the Odoo id is used as an **identity** rather than as a **filter**,
the key must be the pair `(odoo_connection_id, odoo_id)`.

## R2 — mapper preloads resolve parent documents by `odoo_id` alone (write-side)

`ReferenceResolver` is clean: both `preload()` and `resolve()` filter
`where('odoo_connection_id', $this->connectionId)`, and one resolver serves one connection
(`SyncRunner.php:204`). Findings that name the resolver are misaimed.

The defect is in the mappers that bypass the resolver and run their own lookup. Eleven sites
read a mirrored parent by `odoo_id` with **no** `odoo_connection_id` predicate:

    SyncRunner.php:647
    Mappers/AccountingEntryLineMapper.php:59, 73, 81, 85
    Mappers/InvoiceLineMapper.php:50
    Mappers/QuantMapper.php:49
    Mappers/PaymentMapper.php:39
    Mappers/InvoiceTaxMapper.php:70
    Mappers/SalesOrderLineMapper.php:45
    Mappers/PurchaseOrderLineMapper.php:42
    Mappers/StockMoveMapper.php:53

Worked example, `InvoiceLineMapper::preload()`:

    foreach (DB::table('invoices')->whereIn('odoo_id', $moveIds)
        ->get([... 'move_type', 'state', 'invoice_date', 'currency_code', 'company_id']) as $row) {
        $this->invoices[(int) $row->odoo_id] = [...];
    }

Syncing Beta, a line whose `move_id` is 7 resolves to whichever `invoices` row holds
`odoo_id = 7`. If Alpha synced first and has invoice 7, the line is **written** with Alpha's
`invoice_id`, Alpha's `company_id`, Alpha's currency and Alpha's `move_type` — so a credit
note's sign inversion can be applied to a line belonging to a customer invoice. There is no
`orderBy`, so which row wins is whatever Postgres returns and later rows overwrite earlier ones.

This is worse than the presentation defects in R1: it corrupts the mirror, it persists, and the
sync run reports success.

Precedent for the regression test: `tests/Architecture/ResidualJoinTest.php` and
`tests/Architecture/TaxBaseScopeTest.php` already enforce join correctness by scanning source.
A new architecture test in that shape — *every mirror lookup by `odoo_id` carries an
`odoo_connection_id` predicate* — is the right guard, alongside a behavioural two-connection
sync test.
