#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Build a benchmark dataset at production scale.
 *
 * WHY THIS EXISTS, AND WHY IT IS NOT `premier:generate-demo`
 * ---------------------------------------------------------
 * `App\Domain\Odoo\Fixtures\DemoDatasetGenerator` is the authoritative fixture generator. It
 * writes records in **Odoo's own shape**, which then pass through the real sync mappers, so the
 * figures it produces tie out and the KPI tests assert against hand-computed values. That is
 * what it is for, and nothing here replaces it.
 *
 * It generates about fifty orders a month. Reaching production volume through it would mean
 * generating two centuries of history and then syncing several million JSON records through PHP
 * mappers — minutes of work per run and gigabytes on disk, to measure something the mappers are
 * not part of.
 *
 * This script fills the **mirror tables directly**, with bulk `INSERT … SELECT FROM
 * generate_series`, at whatever volume is asked for. It is a performance fixture and nothing
 * else:
 *
 *   - Nothing here is asserted against in a test. No expected value depends on it.
 *   - The figures are plausible in shape, not correct in accounting. They exist so that the
 *     aggregates have the right number of rows to add up, the right spread of dates, the right
 *     mix of currencies, and the right proportion of settled to open.
 *   - It never touches Odoo. It never reads a credential. It writes only to the database named
 *     on the command line, and refuses to run against one whose name does not say it is a
 *     benchmark database.
 *
 * WHAT IT DELIBERATELY LEAVES OUT
 * -------------------------------
 * V2 left out purchase orders, stock moves, shipments, subscriptions and saved dashboards, and
 * `docs/v2/PERFORMANCE.md` said so rather than quoting a fast number for a query that read an
 * empty table. V3 §48 names Smart Reorder, subscription analytics and the Dashboard Builder
 * among the surfaces to benchmark, so the "V3 surfaces" section below fills those five, with
 * the same caveat: plausible in shape, wrong in substance, asserted against by nothing.
 *
 * Still absent, and still unmeasured: supplier invoices, payable ledger lines, sales targets,
 * budgets, and the AI benchmark corpus. `docs/v3/PERFORMANCE_RESULTS.md` says which surfaces
 * those leave unmeasured.
 *
 * The subscription observations it writes are a *synthetic* history. The product's own history
 * only grows forward from the day a connection is added — see `docs/v3/SUBSCRIPTION_INTELLIGENCE.md`
 * — and nothing here should ever be read as evidence that history can be backfilled from Odoo.
 *
 * USAGE
 * -----
 *   php tools/bench/dataset.php --database=premier_bench                 # small, well under a minute
 *   php tools/bench/dataset.php --database=premier_bench --scale=1       # the published volumes
 *   php tools/bench/dataset.php --database=premier_bench --orders=5000 --invoices=6000
 *
 * Then, for §48's second requirement — two Odoo accounts whose ids collide:
 *
 *   php tools/bench/second-connection.php --database=premier_bench --fresh
 *
 * `--scale=1` is the volume `docs/v2/PERFORMANCE.md`, `docs/v3/PERFORMANCE_RESULTS.md` and
 * `docs/v4/PERFORMANCE_RESULTS.md` report against. Without it the documents are a twentieth of that,
 * which shows that a case works and never what it costs: no figure from a small load belongs beside a
 * published one. Customers and products are not scaled, because a list of a thousand is what several
 * cases ask for.
 */

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

use Illuminate\Support\Facades\DB;

// ── Options ──────────────────────────────────────────────────────────────────────────────────

/** What `--scale` multiplies. A number given for one of them by name stands as it was given. */
$scaled = [
    'orders' => 60000,      // per company
    'invoices' => 75000,    // per company
    'payments' => 90000,    // per company
    'balances' => 20000,    // per company
    'purchases' => 20000,   // purchase orders per company
];

$options = [
    'database' => 'premier_bench',
    'scale' => '0.05',      // of the published volumes; 1 is all of them
    ...array_fill_keys(array_keys($scaled), 0),
    'partners' => 6000,     // total, split between the companies
    'products' => 8000,     // total, split between the companies
    'subscriptions' => 8,   // percent of the order book promoted to a subscription
    'months' => 17,         // month-ends of synthetic subscription observations (plus this one)
    'from' => '2021-01-01',
    // Yesterday, not a fixed date. Three V3 surfaces — cash flow, upcoming renewals and the
    // stockout scan — look FORWARD from today, so a dataset that stops a year in the past makes
    // all three measure how fast the product reports an empty future. The volumes do not depend
    // on this, only the spread of dates, so the figures stay comparable with V2's; two runs on
    // different days differ in dates alone. Pass --to to pin it.
    'to' => null,
    'fresh' => false,
    'force' => false,
];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)(?:=(.*))?$/', $argument, $matches)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $name = $matches[1];
    $value = $matches[2] ?? null;

    if (! array_key_exists($name, $options)) {
        fwrite(STDERR, "Unknown option: --{$name}\n");
        exit(1);
    }

    if (is_bool($options[$name])) {
        $options[$name] = true;

        continue;
    }

    if ($value === null || $value === '') {
        fwrite(STDERR, "--{$name} needs a value.\n");
        exit(1);
    }

    $options[$name] = is_int($options[$name]) ? (int) $value : $value;
}

$options['to'] ??= (new DateTimeImmutable('yesterday'))->format('Y-m-d');
$scale = (float) $options['scale'];

if ($scale <= 0 || $scale > 20) {
    fwrite(STDERR, "--scale is a share of the published volumes, such as 0.05 or 1.\n");
    exit(1);
}

foreach ($scaled as $name => $published) {
    $options[$name] = $options[$name] > 0 ? $options[$name] : max(1, (int) round($published * $scale));
}

// ── Safety ───────────────────────────────────────────────────────────────────────────────────
//
// This script fills a whole database. The only thing standing between it and someone's real mirror is
// this check, so it is deliberately blunt: the database name has to say what it is.

$database = (string) $options['database'];

if (! $options['force'] && ! preg_match('/bench|perf/i', $database)) {
    fwrite(STDERR, <<<TEXT
    Refusing to write to "{$database}".

    This script bulk-loads the mirror tables. Point it at a database whose name
    contains "bench" or "perf", or pass --force if you are certain.

    TEXT);
    exit(1);
}

if (app()->environment('production') && ! $options['force']) {
    fwrite(STDERR, "Refusing to run with APP_ENV=production.\n");
    exit(1);
}

config(['database.connections.pgsql.database' => $database]);
DB::purge('pgsql');

$connection = DB::connection('pgsql');

try {
    $connection->select('select 1');
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot reach {$database}: ".$e->getMessage()."\n");
    fwrite(STDERR, "Create it first, then run the migrations:\n");
    fwrite(STDERR, "  createdb {$database} && php artisan migrate --database=pgsql --force\n");
    exit(1);
}

$pending = $connection->table('migrations')->count();

if ($pending === 0) {
    fwrite(STDERR, "{$database} has no migrations. Run `php artisan migrate` against it first.\n");
    exit(1);
}

// ── Helpers ──────────────────────────────────────────────────────────────────────────────────

$started = hrtime(true);
$totals = [];

/**
 * Run one bulk statement and report how long it took and how many rows it left behind.
 *
 * The table is analysed at once, because the next statement reads it. Without that the planner takes
 * a table of thousands for one of none, and joining two of them takes seconds where it needs none.
 */
$load = function (string $table, string $sql, array $bindings = []) use ($connection, &$totals): void {
    $t0 = hrtime(true);
    $connection->statement($sql, $bindings);
    $connection->statement("analyze {$table}");
    $elapsed = (hrtime(true) - $t0) / 1e9;
    $rows = (int) $connection->table($table)->count();
    $totals[$table] = $rows;

    printf("  %-28s %10s rows  %6.2fs\n", $table, number_format($rows), $elapsed);
};

/**
 * A deterministic integer in [0, $modulo) derived from a series index.
 *
 * Knuth's multiplicative constant, cast to bigint so it cannot overflow int4. Deterministic
 * matters: two runs of this script with the same options produce the same database, so a
 * measurement can be repeated.
 */
$spread = fn (string $expression, int|string $modulo, int $salt = 0): string => "((({$expression})::bigint * 2654435761 + {$salt}) % {$modulo})::int";

$from = (string) $options['from'];
$to = (string) $options['to'];
$span = (int) $connection->selectOne('select (?::date - ?::date) as days', [$to, $from])->days;

// Exchange rates run to today even when the documents stop earlier. A stock valuation is an
// as-at-now question, not an as-at-the-end-of-the-period one, so a dataset whose last rate is
// the last invoice date makes the inventory figure withhold itself for want of a rate — which is
// the product behaving correctly and the fixture being wrong.
$rateDays = (int) $connection->selectOne(
    'select greatest(?::date, current_date) - ?::date as days',
    [$to, $from],
)->days;

if ($span < 30) {
    fwrite(STDERR, "The date span must be at least 30 days.\n");
    exit(1);
}

$orders = (int) $options['orders'];
$invoices = (int) $options['invoices'];
$payments = (int) $options['payments'];
$partners = (int) $options['partners'];
$products = (int) $options['products'];
$balances = (int) $options['balances'];

$partnersPer = intdiv($partners, 2);
$productsPer = intdiv($products, 2);

printf(
    "Loading %s at %s of the published volumes: %s days (%s … %s), %s orders, %s invoices, %s payments per company\n\n",
    $database,
    $scale === 1.0 ? 'all' : rtrim(rtrim(number_format($scale * 100, 2), '0'), '.').'%',
    number_format($span),
    $from,
    $to,
    number_format($orders),
    number_format($invoices),
    number_format($payments),
);

// ── Reset ────────────────────────────────────────────────────────────────────────────────────

// An audit trail is only added to, and every other table hangs from the same companies, so a database
// that holds something cannot be emptied from here. Each load has a database of its own.
if ((int) $connection->selectOne('select count(*) as held from companies')->held > 0) {
    fwrite(STDERR, <<<TEXT
    {$database} holds records already, and its audit trail cannot be emptied. Load a new one:

        createdb NAME
        cd backend && DB_DATABASE=NAME php artisan migrate --force

    TEXT);
    exit(1);
}

// ── Reference data ───────────────────────────────────────────────────────────────────────────

echo "Reference data\n";

$load('odoo_connections', <<<SQL
    insert into odoo_connections (id, name, base_url, database_name, provider, is_active, created_at, updated_at)
    values (1, 'Benchmark', 'https://benchmark.invalid', 'bench', 'mock', true, now(), now())
    on conflict (id) do nothing
    SQL);

$load('companies', <<<SQL
    insert into companies (id, odoo_connection_id, odoo_id, name, legal_name, country_code, currency_code, is_active, sequence, created_at, updated_at)
    values
        (1, 1, 1, 'Cedarline Kuwait', 'Cedarline Medical Supplies W.L.L.', 'KW', 'KWD', true, 1, now(), now()),
        (2, 1, 2, 'Cedarline Gulf',   'Cedarline Gulf Trading FZ-LLC',     'AE', 'AED', true, 2, now(), now())
    on conflict (id) do nothing
    SQL);

$load('currencies', <<<SQL
    insert into currencies (odoo_connection_id, code, odoo_id, name, name_ar, symbol, decimal_places, rounding, "position", is_active, created_at, updated_at)
    values
        (1, 'KWD', 1, 'Kuwaiti Dinar',   'دينار كويتي',  'د.ك', 3, 0.001, 'before', true, now(), now()),
        (1, 'AED', 2, 'UAE Dirham',      'درهم إماراتي', 'د.إ', 2, 0.01,  'before', true, now(), now()),
        (1, 'USD', 3, 'US Dollar',       'دولار أمريكي', '\$',  2, 0.01,  'before', true, now(), now()),
        (1, 'SAR', 4, 'Saudi Riyal',     'ريال سعودي',   'ر.س', 2, 0.01,  'before', true, now(), now()),
        (1, 'OMR', 5, 'Omani Rial',      'ريال عماني',   'ر.ع', 3, 0.001, 'before', true, now(), now())
    on conflict (odoo_connection_id, code) do nothing
    SQL);

// A rate for every day of the span, both directions, per company. Without a rate on the exact
// day a converted figure is withheld rather than guessed, so a gap here would show up as an
// unavailable metric and the benchmark would be measuring the short path.
$load('currency_rates', <<<SQL
    insert into currency_rates (odoo_connection_id, currency_code, company_id, base_currency_code, rate_date, rate, inverse_rate, source, created_at, updated_at)
    select 1, p.code, p.company_id, p.base, ?::date + d, p.rate, round(1 / p.rate, 12), 'bench', now(), now()
    from generate_series(0, ?) as d
    cross join (values
        -- A row says how many units of `code` buy one unit of `base`, which is the direction
        -- the converter reads: an amount goes to the base by division and out of it by
        -- multiplication. Twelve dirhams to the dinar, so (AED, base KWD) is 12.05 and not 0.083.
        ('AED', 1::bigint,    'KWD', 12.048193000000),
        ('USD', 1::bigint,    'KWD',  3.257329000000),
        ('SAR', 1::bigint,    'KWD', 12.223100000000),
        ('OMR', 1::bigint,    'KWD',  1.254600000000),
        ('KWD', 2::bigint,    'AED',  0.083000000000),
        ('USD', 2::bigint,    'AED',  0.270315000000),
        ('SAR', 2::bigint,    'AED',  1.014517000000),
        ('OMR', 2::bigint,    'AED',  0.104131000000),
        -- The same rates again with no company against them, for a conversion made in no single
        -- company's name. The mirror's unique key is (currency, company, date) and carries no
        -- base, exactly as Odoo's own rate table does, so a company-independent set can hold
        -- only ONE base: this one is against the dinar, the currency the benchmark reports in.
        ('AED', null::bigint, 'KWD', 12.048193000000),
        ('USD', null::bigint, 'KWD',  3.257329000000),
        ('SAR', null::bigint, 'KWD', 12.223100000000),
        ('OMR', null::bigint, 'KWD',  1.254600000000)
    ) as p(code, company_id, base, rate)
    SQL, [$from, $rateDays]);

// Every sync step reports a successful run. Several metrics answer "never synced" when the step
// behind them has no checkpoint, so without these rows the dashboard would return withheld
// figures very quickly and the measurement would be meaningless.
$load('sync_checkpoints', <<<SQL
    insert into sync_checkpoints (odoo_connection_id, model, step_key, company_id, cursor_write_date, last_success_at, last_attempt_at, consecutive_failures, backfill_complete, backfill_oldest_date, backfill_target_date, total_records, interval_seconds, created_at, updated_at)
    select 1, 'bench.'||s.step, s.step, null, now() - interval '20 minutes', now() - interval '20 minutes', now() - interval '20 minutes', 0, true, ?::date, ?::date, 0, 900, now(), now()
    from unnest(array[
        'companies','currencies','currency_rates','accounts','journals','tax_groups','taxes',
        'fiscal_positions','partners','product_categories','products','warehouses','locations',
        'lots','sales_orders','sales_order_lines','purchase_orders','purchase_order_lines',
        'invoices','accounting_entries','ledger_lines','invoice_items','invoice_taxes',
        'payments','reconciliations','shipments','stock_moves','quants'
    ]) as s(step)
    SQL, [$from, $from]);

// ── Master data ──────────────────────────────────────────────────────────────────────────────

echo "\nMaster data\n";

$load('product_categories', <<<SQL
    insert into product_categories (odoo_connection_id, odoo_id, name, complete_name, active, created_at, updated_at)
    select 1, n, 'Category '||n, 'All / Category '||n, true, now(), now()
    from generate_series(1, 60) as n
    SQL);

$load('product_brands', <<<SQL
    insert into product_brands (name, slug, is_active, sort_order, created_at, updated_at)
    select 'Brand '||n, 'brand-'||n, true, n, now(), now()
    from generate_series(1, 40) as n
    SQL);

$load('inventory_locations', <<<SQL
    insert into inventory_locations (odoo_connection_id, odoo_id, company_id, name, complete_name, usage, is_leaf, depth, active, created_at, updated_at)
    select 1, n, 1 + ((n - 1) % 2), 'WH'||n||'/Stock', 'WH'||n||'/Stock', 'internal', true, 2, true, now(), now()
    from generate_series(1, 20) as n
    SQL);

// Five accounts per company. `account_type` is the thing every P&L and balance-sheet figure
// filters on, so the names matter less than the types being exactly the ones the model's
// constants name.
$load('accounting_accounts', <<<SQL
    insert into accounting_accounts (odoo_connection_id, odoo_id, company_id, code, name, account_type, internal_group, reconcile, deprecated, created_at, updated_at)
    select 1, c.id * 10 + a.n, c.id, a.code, a.name, a.account_type, a.internal_group, a.reconcile, false, now(), now()
    from companies c
    cross join (values
        (1, '1000', 'Bank',                'asset_cash',          'asset',     true),
        (2, '1200', 'Trade receivables',   'asset_receivable',    'asset',     true),
        (3, '2100', 'VAT payable',         'liability_current',   'liability', false),
        (4, '4000', 'Product sales',       'income',              'income',    false),
        (5, '5000', 'Cost of goods sold',  'expense_direct_cost', 'expense',   false),
        (6, '1300', 'Inventory',           'asset_current',       'asset',     false)
    ) as a(n, code, name, account_type, internal_group, reconcile)
    SQL);

$load('journals', <<<SQL
    insert into journals (odoo_connection_id, odoo_id, company_id, name, code, type, active, created_at, updated_at)
    select 1, c.id * 10 + j.n, c.id, j.name, j.code, j.type, true, now(), now()
    from companies c
    cross join (values
        (1, 'Customer Invoices', 'INV', 'sale'),
        (2, 'Bank',              'BNK', 'bank')
    ) as j(n, name, code, type)
    SQL);

// Partners. Every tenth partner of the Gulf company carries the Kuwait company's commercial
// identity, so a combined view has to fold two rows into one customer rather than counting the
// same buyer twice — the case §18 names, and the one that makes the customer list expensive.
$load('partners', <<<SQL
    insert into partners (
        id, odoo_connection_id, odoo_id, company_id, commercial_partner_odoo_id, name, display_name,
        is_company, is_customer, is_supplier, customer_rank, supplier_rank,
        email, phone, vat, street, city, country_code, country_name, lang, active,
        odoo_create_date, created_at, updated_at
    )
    select
        n, 1, n,
        case when n <= ? then 1 else 2 end,
        case when n > ? and n % 10 = 0 then n - ? else n end,
        w.first||' '||w.second||' '||n,
        w.first||' '||w.second||' '||n,
        true, true, n % 7 = 0, 1, case when n % 7 = 0 then 1 else 0 end,
        'partner'||n||'@example.invalid',
        case when n <= ? then '+965 2'||lpad((n % 9999999)::text, 7, '0') else '+971 4'||lpad((n % 9999999)::text, 7, '0') end,
        case when n <= ? then 'KW'||lpad(n::text, 9, '0') else 'AE'||lpad(n::text, 9, '0') end,
        'Block '||(1 + n % 12)||', Street '||(1 + n % 80),
        c.city,
        case when n <= ? then 'KW' else 'AE' end,
        case when n <= ? then 'Kuwait' else 'United Arab Emirates' end,
        case when n % 3 = 0 then 'ar_001' else 'en_US' end,
        n % 50 <> 0,
        ?::date + {$spread('n', $span)}, now(), now()
    from generate_series(1, ?) as n
    cross join lateral (select
        (array['Crescent','Gulf','Marina','Capital','Pearl','Horizon','Sierra','Vantage','Noor','Zenith','Falcon','Harbour'])[1 + (n % 12)] as first,
        (array['Medical Centre','Pharmacy','Hospital','Clinic Group','Health Trading','Care Supplies','Polyclinic','Laboratories','Dental Centre','Wellness Group'])[1 + ((n / 12) % 10)] as second
    ) as w
    cross join lateral (select
        (case when n <= ? then (array['Kuwait City','Hawalli','Salmiya','Fahaheel','Jahra','Farwaniya'])[1 + (n % 6)]
              else (array['Dubai','Abu Dhabi','Sharjah','Ajman','Al Ain','Ras Al Khaimah'])[1 + (n % 6)] end) as city
    ) as c
    SQL, [$partnersPer, $partnersPer, $partnersPer, $partnersPer, $partnersPer, $partnersPer, $partnersPer, $from, $partners, $partnersPer]);

$connection->statement('select setval(pg_get_serial_sequence(?, ?), ?)', ['partners', 'id', max(1, $partners)]);

// Units of measure. Three categories, each with a reference unit of factor 1, which is what a
// real uom.uom holds. Products are spread across the three so a ranking that crosses them has
// to refuse a combined piece count rather than add kilograms to cartons, and lines are spread
// across the units *within* a category so the conversion path carries production volume too.
$load('units_of_measure', <<<SQL
    insert into units_of_measure (
        id, odoo_connection_id, odoo_id, name, category_odoo_id, category_name,
        factor, factor_inv, rounding, uom_type, reference_name, active, synced_at,
        created_at, updated_at
    )
    values
        (1,  1, 1,  'Units',      1, 'Unit',         1,                1,     0.01,  'reference', 'Units',     true, now(), now(), now()),
        (2,  1, 2,  'Dozens',     1, 'Unit',         0.083333333333,   12,    0.01,  'bigger',    'Units',     true, now(), now(), now()),
        (3,  1, 3,  'Box of 24',  1, 'Unit',         0.041666666667,   24,    1,     'bigger',    'Units',     true, now(), now(), now()),
        (11, 1, 11, 'Kilograms',  3, 'Weight',       1,                1,     0.001, 'reference', 'Kilograms', true, now(), now(), now()),
        (12, 1, 12, 'Grams',      3, 'Weight',       1000,             0.001, 0.01,  'smaller',   'Kilograms', true, now(), now(), now()),
        (21, 1, 21, 'Hours',      4, 'Working Time', 1,                1,     0.01,  'reference', 'Hours',     true, now(), now(), now())
    SQL, []);

$connection->statement('select setval(pg_get_serial_sequence(?, ?), ?)', ['units_of_measure', 'id', 21]);

// Products. One in ten carries no standard cost, which is the case that makes a margin figure
// withhold itself rather than report a profit it cannot support.
$load('products', <<<SQL
    insert into products (
        id, odoo_connection_id, odoo_id, template_odoo_id, company_id, name, default_code, barcode,
        category_odoo_id, product_brand_id, brand_locked, product_type, is_storable, uom_name,
        uom_id, uom_odoo_id,
        list_price, standard_price, currency_code, active, created_at, updated_at
    )
    select
        n, 1, n, n,
        case when n <= ? then 1 else 2 end,
        w.first||' '||w.second||' '||n,
        'SKU-'||lpad(n::text, 7, '0'),
        '628'||lpad(n::text, 10, '0'),
        1 + (n % 60), 1 + (n % 40), false, 'consu', true,
        (case when n % 17 = 0 then 'Kilograms' when n % 53 = 0 then 'Hours' else 'Units' end),
        (case when n % 17 = 0 then 11 when n % 53 = 0 then 21 else 1 end),
        (case when n % 17 = 0 then 11 when n % 53 = 0 then 21 else 1 end),
        round((5 + {$spread('n', '4000')} / 10.0)::numeric, 3),
        case when n % 10 = 0 then null else round((3 + {$spread('n', '2600', 7)} / 10.0)::numeric, 3) end,
        case when n <= ? then 'KWD' else 'AED' end,
        n % 40 <> 0, now(), now()
    from generate_series(1, ?) as n
    cross join lateral (select
        (array['Sterile','Nitrile','Surgical','Digital','Portable','Disposable','Reinforced','Compact','Advanced','Clinical'])[1 + (n % 10)] as first,
        (array['Dressing Pack','Examination Gloves','Suture Set','Thermometer','Oxygen Concentrator','Syringe Box','Wound Gauze','Nebuliser','Infusion Set','Blood Pressure Monitor','Pulse Oximeter','Catheter Kit'])[1 + ((n / 10) % 12)] as second
    ) as w
    SQL, [$productsPer, $productsPer, $products]);

$connection->statement('select setval(pg_get_serial_sequence(?, ?), ?)', ['products', 'id', max(1, $products)]);

$load('inventory_balances', <<<SQL
    insert into inventory_balances (
        odoo_connection_id, odoo_id, company_id, product_id, product_odoo_id,
        inventory_location_id, location_odoo_id, location_usage,
        quantity, reserved_quantity, available_quantity, value, currency_code,
        inventory_date, created_at, updated_at
    )
    select
        1, (c.id - 1) * ? + n, c.id,
        p.pid, p.pid,
        l.lid, l.lid, 'internal',
        q.qty, round(q.qty / 4, 3), round(q.qty * 3 / 4, 3),
        -- Valued at the product's own cost, so the authoritative valuation and the
        -- quantity-times-cost estimate beside it agree the way a real mirror's do.
        round(q.qty * coalesce(pr.standard_price, round(pr.list_price * 0.62, 3)), 3),
        case when c.id = 1 then 'KWD' else 'AED' end,
        ?::timestamp, now(), now()
    from companies c
    cross join generate_series(1, ?) as n
    cross join lateral (select (case when c.id = 1 then 1 else ? end) + {$spread('n', $productsPer === 0 ? '1' : (string) $productsPer, 3)} as pid) as p
    join products pr on pr.id = p.pid
    cross join lateral (select 1 + ((n * 2 + c.id) % 20) as lid) as l
    cross join lateral (select round((1 + {$spread('n', '4000', 5)} / 10.0)::numeric, 3) as qty) as q
    SQL, [$balances, $to.' 23:00:00', $balances, $productsPer + 1]);

// ── Transactions ─────────────────────────────────────────────────────────────────────────────
//
// Four fifths of each company's documents are in its own currency and one fifth in the other,
// which is the mix that matters: the aggregator takes a single grouped SQL sum when a slice
// needs no conversion and folds the pieces in PHP when it does, and a benchmark that saw only
// one of those two paths would be reporting half the product.

echo "\nTransactions\n";

/** The rate from a document currency into a company's own currency, as a SQL expression. */
$rate = <<<SQL
    case
        when doc.code = (case when c.id = 1 then 'KWD' else 'AED' end) then 1.0
        when c.id = 1 then 0.083000000000
        else 12.048192771084
    end
    SQL;

$docCurrency = <<<SQL
    case
        when {$spread('n', '5', 31)} = 0 then (case when c.id = 1 then 'AED' else 'KWD' end)
        else (case when c.id = 1 then 'KWD' else 'AED' end)
    end
    SQL;

$partnerOf = <<<SQL
    (case when c.id = 1 then 0 else ? end) + 1 + {$spread('n', (string) max(1, $partnersPer), 37)}
    SQL;

$load('sales_orders', <<<SQL
    insert into sales_orders (
        id, odoo_connection_id, odoo_id, company_id, name,
        partner_id, partner_odoo_id, commercial_partner_odoo_id, partner_name,
        date_order, state, invoice_status, currency_code,
        amount_untaxed, amount_tax, amount_total,
        company_currency_code, rate_to_company, amount_untaxed_company, amount_total_company,
        salesperson_odoo_id, team_odoo_id, odoo_create_date, created_at, updated_at
    )
    select
        (c.id - 1) * ? + n, 1, (c.id - 1) * ? + n, c.id,
        'SO/'||c.id||'/'||lpad(n::text, 7, '0'),
        pt.id, pt.odoo_id, pt.commercial_partner_odoo_id, pt.name,
        (?::date + {$spread('n', $span, 41)})::timestamp + make_interval(hours => 8 + (n % 10)),
        s.state,
        case when s.state = 'cancel' then 'no' when n % 3 = 0 then 'invoiced' else 'to invoice' end,
        doc.code,
        m.untaxed, m.tax, m.untaxed + m.tax,
        case when c.id = 1 then 'KWD' else 'AED' end,
        {$rate},
        round(m.untaxed * ({$rate})::numeric, 6),
        round((m.untaxed + m.tax) * ({$rate})::numeric, 6),
        1 + (n % 8), 1 + (n % 3), now(), now(), now()
    from companies c
    cross join generate_series(1, ?) as n
    cross join lateral (select {$docCurrency} as code) as doc
    cross join lateral (select case
        when {$spread('n', '100', 43)} < 5 then 'cancel'
        when {$spread('n', '100', 43)} < 15 then 'done'
        else 'sale' end as state) as s
    cross join lateral (select
        u.untaxed,
        round(u.untaxed * 0.05, 3) as tax
      from (select round((40 + {$spread('n', '400000', 47)} / 100.0)::numeric, 3) as untaxed) as u
    ) as m
    join partners pt on pt.id = {$partnerOf}
    SQL, [$orders, $orders, $from, $orders, $partnersPer]);

$connection->statement('select setval(pg_get_serial_sequence(?, ?), ?)', ['sales_orders', 'id', max(1, $orders * 2)]);

$load('sales_order_items', <<<SQL
    insert into sales_order_items (
        odoo_connection_id, odoo_id, sales_order_id, order_odoo_id, company_id,
        product_id, product_odoo_id, product_brand_id, name,
        uom_id, uom_odoo_id,
        product_uom_qty, qty_delivered, qty_invoiced,
        price_unit, discount, price_subtotal, price_total, price_tax, purchase_price,
        currency_code, sequence, order_date, created_at, updated_at
    )
    select
        1, o.id * 8 + k, o.id, o.odoo_id, o.company_id,
        pr.id, pr.odoo_id, pr.product_brand_id, pr.name,
        u.uom, u.uom,
        v.qty,
        case when o.state = 'cancel' then 0 else v.qty end,
        case when o.invoice_status = 'invoiced' then v.qty else 0 end,
        v.price, v.discount,
        v.subtotal, round(v.subtotal * 1.05, 6), round(v.subtotal * 0.05, 6),
        pr.standard_price,
        o.currency_code, k, o.date_order, now(), now()
    from sales_orders o
    cross join generate_series(1, 5) as k
    cross join lateral (select (case when o.company_id = 1 then 0 else ? end) + 1 + ((o.id * 7 + k * 13) % ?) as pid) as s
    join products pr on pr.id = s.pid
    -- A piece product is occasionally sold by the dozen or the box, exactly as Odoo allows;
    -- a product sold by weight or by the hour only ever uses its own unit.
    cross join lateral (select case
        when pr.uom_odoo_id <> 1 then pr.uom_odoo_id
        when (o.id + k) % 9 = 0 then 2
        when (o.id + k) % 29 = 0 then 3
        else 1 end as uom) as u
    cross join lateral (select
        q.qty, q.price, q.discount,
        round(q.qty * q.price * (1 - q.discount / 100), 6) as subtotal
      from (select
        round((1 + ((o.id + k) % 40))::numeric, 3) as qty,
        round((o.amount_untaxed / 5 / (1 + ((o.id + k) % 40)))::numeric, 6) as price,
        (case when (o.id + k) % 11 = 0 then 5 else 0 end)::numeric as discount
      ) as q
    ) as v
    SQL, [$productsPer, max(1, $productsPer)]);

$load('invoices', <<<SQL
    insert into invoices (
        id, odoo_connection_id, odoo_id, company_id, name, move_type, state, payment_state,
        partner_id, partner_odoo_id, commercial_partner_odoo_id, partner_name,
        invoice_date, date, invoice_date_due, currency_code,
        amount_untaxed, amount_tax, amount_total, amount_residual,
        amount_untaxed_signed, amount_total_signed, amount_residual_signed,
        company_currency_code, rate_to_company, journal_odoo_id, salesperson_odoo_id,
        odoo_create_date, created_at, updated_at
    )
    select
        (c.id - 1) * ? + n, 1, (c.id - 1) * ? + n, c.id,
        case when t.move_type = 'out_refund' then 'RINV/' else 'INV/' end||c.id||'/'||lpad(n::text, 7, '0'),
        t.move_type, t.state, t.payment_state,
        pt.id, pt.odoo_id, pt.commercial_partner_odoo_id, pt.name,
        d.day, d.day, d.day + 30, doc.code,
        m.untaxed, m.tax, m.untaxed + m.tax, r.residual,
        round(t.sign * m.untaxed * ({$rate})::numeric, 6),
        round(t.sign * (m.untaxed + m.tax) * ({$rate})::numeric, 6),
        round(t.sign * r.residual * ({$rate})::numeric, 6),
        case when c.id = 1 then 'KWD' else 'AED' end,
        {$rate},
        c.id * 10 + 1, 1 + (n % 8), now(), now(), now()
    from companies c
    cross join generate_series(1, ?) as n
    cross join lateral (select {$docCurrency} as code) as doc
    cross join lateral (select (?::date + {$spread('n', $span, 53)}) as day) as d
    cross join lateral (select
        case when {$spread('n', '100', 59)} < 15 then 'out_refund' else 'out_invoice' end as move_type,
        case when {$spread('n', '100', 59)} < 15 then -1 else 1 end as sign,
        case when {$spread('n', '100', 61)} < 10 then 'draft' else 'posted' end as state,
        case
            when (?::date - d.day) > 180 then (case when {$spread('n', '100', 67)} < 95 then 'paid' else 'partial' end)
            when (?::date - d.day) > 90  then (case when {$spread('n', '100', 67)} < 70 then 'paid' when {$spread('n', '100', 67)} < 90 then 'partial' else 'not_paid' end)
            when (?::date - d.day) > 30  then (case when {$spread('n', '100', 67)} < 40 then 'paid' when {$spread('n', '100', 67)} < 75 then 'partial' else 'not_paid' end)
            else (case when {$spread('n', '100', 67)} < 10 then 'paid' when {$spread('n', '100', 67)} < 40 then 'partial' else 'not_paid' end)
        end as payment_state
    ) as t
    cross join lateral (select round((40 + {$spread('n', '400000', 71)} / 100.0)::numeric, 3) as untaxed) as u
    cross join lateral (select u.untaxed, round(u.untaxed * 0.05, 3) as tax) as m
    cross join lateral (select case
        when t.payment_state = 'not_paid' then m.untaxed + m.tax
        when t.payment_state = 'partial' then round((m.untaxed + m.tax) * 0.4, 3)
        else 0 end as residual) as r
    join partners pt on pt.id = {$partnerOf}
    SQL, [$invoices, $invoices, $invoices, $from, $to, $to, $to, $partnersPer]);

$connection->statement('select setval(pg_get_serial_sequence(?, ?), ?)', ['invoices', 'id', max(1, $invoices * 2)]);

$load('invoice_items', <<<SQL
    insert into invoice_items (
        odoo_connection_id, odoo_id, invoice_id, move_odoo_id, company_id,
        product_id, product_odoo_id, product_brand_id, name,
        uom_id, uom_odoo_id,
        quantity, price_unit, discount, price_subtotal, price_total,
        currency_code, account_odoo_id, move_type, move_state, invoice_date, sign,
        created_at, updated_at
    )
    select
        1, i.id * 8 + k, i.id, i.odoo_id, i.company_id,
        pr.id, pr.odoo_id, pr.product_brand_id, pr.name,
        u.uom, u.uom,
        v.qty, v.price, v.discount, v.subtotal, round(v.subtotal * 1.05, 6),
        i.currency_code, i.company_id * 10 + 4, i.move_type, i.state, i.invoice_date,
        case when i.move_type = 'out_refund' then -1 else 1 end,
        now(), now()
    from invoices i
    cross join generate_series(1, 5) as k
    cross join lateral (select (case when i.company_id = 1 then 0 else ? end) + 1 + ((i.id * 11 + k * 17) % ?) as pid) as s
    join products pr on pr.id = s.pid
    cross join lateral (select case
        when pr.uom_odoo_id <> 1 then pr.uom_odoo_id
        when (i.id + k) % 9 = 0 then 2
        when (i.id + k) % 29 = 0 then 3
        else 1 end as uom) as u
    cross join lateral (select
        q.qty, q.price, q.discount,
        round(q.qty * q.price * (1 - q.discount / 100), 6) as subtotal
      from (select
        round((1 + ((i.id + k) % 40))::numeric, 3) as qty,
        round((i.amount_untaxed / 5 / (1 + ((i.id + k) % 40)))::numeric, 6) as price,
        (case when (i.id + k) % 11 = 0 then 5 else 0 end)::numeric as discount
      ) as q
    ) as v
    SQL, [$productsPer, max(1, $productsPer)]);

// Two tax lines per invoice: a standard-rated one and a zero-rated one, so the tax reports have
// more than one classification to group by. A credit note's are positive with a sign of -1, as
// InvoiceTaxMapper writes them: negative amounts beside that sign would add a refund to the total.
$load('invoice_taxes', <<<SQL
    insert into invoice_taxes (
        odoo_connection_id, odoo_id, invoice_id, move_odoo_id, company_id,
        tax_odoo_id, tax_group_odoo_id, name,
        base_amount_company, tax_amount_company, tax_amount,
        currency_code, company_currency_code, move_type, move_state, invoice_date, sign,
        created_at, updated_at
    )
    select
        1, i.id * 4 + k, i.id, i.odoo_id, i.company_id,
        i.company_id * 10 + k, i.company_id * 10 + k,
        case when k = 1 then 'VAT 5%' else 'Zero-rated' end,
        round(case when k = 1 then abs(i.amount_untaxed_signed) else 0 end, 6),
        round(case when k = 1 then abs(i.amount_total_signed - i.amount_untaxed_signed) else 0 end, 6),
        round(case when k = 1 then i.amount_tax else 0 end, 6),
        i.currency_code,
        case when i.company_id = 1 then 'KWD' else 'AED' end,
        i.move_type, i.state, i.invoice_date,
        case when i.move_type = 'out_refund' then -1 else 1 end,
        now(), now()
    from invoices i
    cross join generate_series(1, 2) as k
    SQL);

// Which receipt settles which document: by customer, in the order of their dates.
$pairs = <<<'SQL'
    with settled as (
        select
            i.id, i.company_id, i.partner_id, i.odoo_id, i.invoice_date, i.move_type,
            abs(i.amount_total_signed - i.amount_residual_signed) as applied,
            row_number() over (partition by i.company_id, i.partner_id order by i.invoice_date, i.id) as rn
        from invoices i
        where i.state = 'posted'
          and i.move_type in ('out_invoice', 'out_refund')
          and i.payment_state in ('paid', 'partial')
          and i.amount_total_signed <> i.amount_residual_signed
    ),
    received as (
        select
            p.id, p.company_id, p.partner_id, p.odoo_id, p.date, p.amount_company,
            row_number() over (partition by p.company_id, p.partner_id order by p.date, p.id) as rn
        from payments p
        where p.state = 'paid'
          and p.payment_type = 'inbound'
          and p.partner_type = 'customer'
          and not p.is_internal_transfer
    )
    SQL;

$load('payments', <<<SQL
    insert into payments (
        id, odoo_connection_id, odoo_id, company_id, name,
        payment_type, partner_type, partner_id, partner_odoo_id, partner_name,
        state, date, amount, currency_code, amount_company, company_currency_code,
        rate_to_company, journal_odoo_id, journal_type, move_odoo_id,
        is_internal_transfer, is_reconciled, created_at, updated_at
    )
    select
        (c.id - 1) * ? + n, 1, (c.id - 1) * ? + n, c.id,
        'PAY/'||c.id||'/'||lpad(n::text, 7, '0'),
        t.payment_type, t.partner_type, pt.id, pt.odoo_id, pt.name,
        t.state, ?::date + {$spread('n', $span, 73)},
        v.amount, doc.code, round(v.amount * ({$rate})::numeric, 6),
        case when c.id = 1 then 'KWD' else 'AED' end,
        {$rate},
        c.id * 10 + 2, 'bank', (c.id - 1) * ? + n,
        t.internal, t.state = 'paid', now(), now()
    from companies c
    cross join generate_series(1, ?) as n
    cross join lateral (select {$docCurrency} as code) as doc
    cross join lateral (select
        case when {$spread('n', '100', 79)} < 75 then 'inbound' else 'outbound' end as payment_type,
        case when {$spread('n', '100', 79)} < 75 then 'customer' else 'supplier' end as partner_type,
        case
            when {$spread('n', '100', 83)} < 20 then 'draft'
            when {$spread('n', '100', 83)} < 40 then 'posted'
            else 'paid' end as state,
        {$spread('n', '100', 89)} < 4 as internal
    ) as t
    cross join lateral (select round((20 + {$spread('n', '200000', 97)} / 100.0)::numeric, 3) as amount) as v
    join partners pt on pt.id = {$partnerOf}
    SQL, [$payments, $payments, $from, $payments, $payments, $partnersPer]);

$connection->statement('select setval(pg_get_serial_sequence(?, ?), ?)', ['payments', 'id', max(1, $payments * 2)]);

if ($scale < 1) {
    // Few receipts are exactly what an invoice asks for. Of a small load that leaves no customer with the
    // three settled invoices that how customers pay is told from, so here each receipt pays what it settles.
    $connection->statement(<<<SQL
        {$pairs}
        update payments p
        set amount = round(s.applied / nullif(p.rate_to_company, 0), 3), amount_company = s.applied
        from settled s
        join received r on r.company_id = s.company_id and r.partner_id = s.partner_id and r.rn = s.rn
        where p.id = r.id
        SQL);
}

// ── The ledger ───────────────────────────────────────────────────────────────────────────────
//
// Every balance-sheet and P&L figure in the product reads `accounting_entry_lines`, and several
// of them answer "this mirror has never been read" when it is empty. A benchmark run against a
// database without a ledger measures the withheld path: fast, and about nothing.
//
// Five lines per posted customer document, so each entry balances to zero:
//
//     receivable  +total      income  −untaxed      VAT  −tax
//     cost of sales  +cost     inventory  −cost
//
// and two per settled customer payment: bank +amount, receivable −amount.
//
// `odoo_id` is derived from the document's own, in a range of its own, so the identifiers are
// stable across runs and cannot collide with the documents they belong to.

echo "\nLedger\n";

// Partial reconciliations pair each settled invoice with one of its customer's payments, in date
// order. They are what makes "how much of this invoice was still open on that date" answerable:
// the ageing buckets subtract the reconciled amount as at the as-of date from each line's own
// balance, with a correlated subquery per receivable line. On this dataset that is the most
// expensive query in the product, which is the point of measuring it.
$load('accounting_reconciliations', <<<SQL
    {$pairs}
    insert into accounting_reconciliations (
        odoo_connection_id, odoo_id, company_id,
        debit_move_line_odoo_id, credit_move_line_odoo_id,
        amount, max_date, created_at, updated_at
    )
    select
        1, row_number() over (order by s.company_id, s.id), s.company_id,
        case when s.move_type = 'out_refund' then 500000000 + r.odoo_id * 2 + 1 else 100000000 + s.odoo_id * 8 + 0 end,
        case when s.move_type = 'out_refund' then 100000000 + s.odoo_id * 8 + 0 else 500000000 + r.odoo_id * 2 + 1 end,
        round(least(s.applied, abs(r.amount_company)), 6),
        greatest(r.date, s.invoice_date),
        now(), now()
    from settled s
    join received r
      on r.company_id = s.company_id
     and r.partner_id = s.partner_id
     and r.rn = s.rn
    SQL);

// A settled invoice is settled by a receipt that exists. Pairing is by customer and date order,
// and a customer with more open invoices than receipts has some left open — so the provisional
// payment state the documents were generated with is now corrected to what the reconciliations
// actually applied. Without this the ledger would say an invoice was paid while nothing in the
// data had paid it, and the ageing figures would disagree with the invoice list.
$t0 = hrtime(true);
$connection->statement(<<<SQL
    update invoices i
    set amount_residual_signed = v.residual_signed,
        amount_residual = round(abs(v.residual_signed) / nullif(i.rate_to_company, 0), 3),
        payment_state = case
            when abs(v.residual_signed) < 0.0005 then 'paid'
            when v.applied > 0 then 'partial'
            else 'not_paid'
        end
    from (
        select
            i2.id,
            coalesce(a.applied, 0) as applied,
            round(i2.amount_total_signed - sign(i2.amount_total_signed) * coalesce(a.applied, 0), 6) as residual_signed
        from invoices i2
        left join (
            select company_id, invoice_odoo_id, sum(amount) as applied
            from (
                select company_id, (debit_move_line_odoo_id - 100000000) / 8 as invoice_odoo_id, amount
                from accounting_reconciliations
                where debit_move_line_odoo_id < 500000000
                union all
                select company_id, (credit_move_line_odoo_id - 100000000) / 8, amount
                from accounting_reconciliations
                where credit_move_line_odoo_id < 500000000
            ) as sides
            group by company_id, invoice_odoo_id
        ) as a on a.invoice_odoo_id = i2.odoo_id and a.company_id = i2.company_id
        where i2.state = 'posted'
          and i2.move_type in ('out_invoice', 'out_refund')
    ) as v
    where v.id = i.id
    SQL);
printf("  %-28s %10s        %6.2fs\n", 'invoices (settled)', '', (hrtime(true) - $t0) / 1e9);

$load('accounting_entry_lines', <<<SQL
    insert into accounting_entry_lines (
        odoo_connection_id, odoo_id, company_id, move_odoo_id, invoice_id,
        move_name, move_type, move_state,
        accounting_account_id, account_odoo_id, account_code, account_type, internal_group,
        partner_id, partner_odoo_id, journal_odoo_id, journal_type,
        date, date_maturity, name,
        debit, credit, balance, amount_currency, currency_code, company_currency_code,
        amount_residual, reconciled, created_at, updated_at
    )
    select
        1, 100000000 + i.odoo_id * 8 + k.k, i.company_id, i.odoo_id, i.id,
        i.name, i.move_type, i.state,
        a.id, a.odoo_id, a.code, a.account_type, a.internal_group,
        i.partner_id, i.partner_odoo_id, i.journal_odoo_id, 'sale',
        i.date,
        case when k.k = 0 then i.invoice_date_due end,
        k.label||' — '||i.name,
        greatest(v.bal, 0), greatest(-v.bal, 0), v.bal,
        case when k.k = 0 and i.currency_code <> i.company_currency_code
             then round(i.amount_total * (case when i.move_type = 'out_refund' then -1 else 1 end), 6) end,
        case when k.k = 0 and i.currency_code <> i.company_currency_code then i.currency_code end,
        i.company_currency_code,
        case when k.k = 0 then i.amount_residual_signed else 0 end,
        k.k = 0 and i.payment_state = 'paid',
        now(), now()
    from invoices i
    cross join (values
        (0, 'asset_receivable',    'Receivable'),
        (1, 'income',              'Sales'),
        (2, 'liability_current',   'VAT'),
        (3, 'expense_direct_cost', 'Cost of sales'),
        (4, 'asset_current',       'Inventory')
    ) as k(k, acct, label)
    join accounting_accounts a on a.company_id = i.company_id and a.account_type = k.acct
    cross join lateral (select round(case
        when k.k = 0 then i.amount_total_signed
        when k.k = 1 then -i.amount_untaxed_signed
        when k.k = 2 then -(i.amount_total_signed - i.amount_untaxed_signed)
        when k.k = 3 then i.amount_untaxed_signed * 0.62
        else -i.amount_untaxed_signed * 0.62
      end, 6) as bal) as v
    where i.state = 'posted'
      and i.move_type in ('out_invoice', 'out_refund')
      and not (k.k = 2 and i.amount_tax = 0)
    SQL);

$connection->statement(<<<SQL
    insert into accounting_entry_lines (
        odoo_connection_id, odoo_id, company_id, move_odoo_id, invoice_id,
        move_name, move_type, move_state,
        accounting_account_id, account_odoo_id, account_code, account_type, internal_group,
        partner_id, partner_odoo_id, journal_odoo_id, journal_type,
        date, name,
        debit, credit, balance, amount_currency, currency_code, company_currency_code,
        amount_residual, reconciled, created_at, updated_at
    )
    select
        1, 500000000 + p.odoo_id * 2 + k.k, p.company_id, p.move_odoo_id, null,
        p.name, 'entry', 'posted',
        a.id, a.odoo_id, a.code, a.account_type, a.internal_group,
        p.partner_id, p.partner_odoo_id, p.journal_odoo_id, 'bank',
        p.date, k.label||' — '||p.name,
        greatest(v.bal, 0), greatest(-v.bal, 0), v.bal,
        case when p.currency_code <> p.company_currency_code then round(p.amount * k.sign, 6) end,
        case when p.currency_code <> p.company_currency_code then p.currency_code end,
        p.company_currency_code,
        0, true, now(), now()
    from payments p
    cross join (values
        (0, 'asset_cash',       'Bank',       1),
        (1, 'asset_receivable', 'Receivable', -1)
    ) as k(k, acct, label, sign)
    join accounting_accounts a on a.company_id = p.company_id and a.account_type = k.acct
    cross join lateral (select round(p.amount_company * k.sign, 6) as bal) as v
    where p.state = 'paid'
      and p.payment_type = 'inbound'
      and p.partner_type = 'customer'
      and not p.is_internal_transfer
      and exists (
        select 1 from accounting_reconciliations r
        where r.credit_move_line_odoo_id = 500000000 + p.odoo_id * 2 + 1
           or r.debit_move_line_odoo_id = 500000000 + p.odoo_id * 2 + 1
      )
    SQL);

$totals['accounting_entry_lines'] = (int) $connection->table('accounting_entry_lines')->count();
printf("  %-28s %10s rows  (invoice and payment lines)\n", 'accounting_entry_lines', number_format($totals['accounting_entry_lines']));

// ── The reader ───────────────────────────────────────────────────────────────────────────────
//
// One owner, with access to both companies. The password is a fixed development value and this
// database holds nothing but generated rows, but the account still has to exist for the
// benchmark to authenticate as somebody.

$exists = $connection->table('users')->where('id', 1)->exists();

if (! $exists) {
    $connection->table('users')->insert([
        'id' => 1,
        'name' => 'Benchmark Owner',
        'email' => 'bench@example.invalid',
        'password' => password_hash('benchmark-only', PASSWORD_BCRYPT),
        'locale' => 'en',
        'timezone' => 'Asia/Kuwait',
        'theme' => 'light',
        'reporting_currency' => 'KWD',
        'is_owner' => true,
        'is_active' => true,
        'email_verified_at' => now(),
        'password_changed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $connection->statement('select setval(pg_get_serial_sequence(?, ?), ?)', ['users', 'id', 1]);
}

$connection->table('user_company_access')->insertOrIgnore([
    ['user_id' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now()],
    ['user_id' => 1, 'company_id' => 2, 'created_at' => now(), 'updated_at' => now()],
]);

printf("  %-28s %10s\n", 'users', 'owner id 1 (bench@example.invalid)');

// ── V3 surfaces ──────────────────────────────────────────────────────────────────────────────
//
// Everything above is the V2 dataset, and the comment at the top of this file used to say that
// purchase orders, stock moves and shipments were deliberately left out. V3 §48 names the
// surfaces it wants benchmarked, and five of them read tables that section does not fill:
//
//   Smart Reorder          purchase_orders, purchase_order_items, shipments
//                          (`LeadTimeReader` measures a supplier's wait as the gap from
//                           `date_order` to the LAST incoming receipt, so an order with no
//                           completed shipment contributes nothing and the whole lead-time
//                           path reads as "no observations" against an empty table)
//   Stockout scanning      inventory_movements
//   Subscription analytics sales_orders' subscription columns, subscription_plans,
//                          subscription_observations, subscription_observation_runs
//   Dashboard Builder      dashboards
//   Supplier analytics     purchase_orders
//
// Measuring those against empty tables would produce fast numbers that mean nothing, which is
// the one thing `docs/v3/PERFORMANCE_RESULTS.md` must not contain.
//
// The same caveat as the rest of the file applies with full force: these rows are plausible in
// shape and wrong in substance. A subscription here did not churn for a reason, and the monthly
// observations below are a synthetic history written in one pass — NOT the product's own
// collected history, which by design only grows a day at a time from the moment a connection is
// added. Nothing asserts against any of it.

echo "\nV3 surfaces\n";

$purchases = (int) $options['purchases'];
$subscriptionShare = (int) $options['subscriptions'];   // percent of orders promoted
$observationMonths = (int) $options['months'];

// Warehouses — two per company. Small, but `inventory_balances.warehouse_id` has been null up to
// now, so every warehouse filter in the product and stock screens has had nothing to filter on.

$load('warehouses', <<<SQL
    insert into warehouses (
        odoo_connection_id, odoo_id, company_id, name, code,
        view_location_odoo_id, lot_stock_odoo_id, active, created_at, updated_at
    )
    select
        1, 700000000 + (c.id - 1) * 10 + k, c.id,
        case when k = 1 then 'Main store' else 'Cold store' end,
        case when k = 1 then 'WH'||c.id else 'CS'||c.id end,
        700000000 + (c.id - 1) * 100 + k * 2,
        700000000 + (c.id - 1) * 100 + k * 2 + 1,
        true, now(), now()
    from companies c
    cross join generate_series(1, 2) as k
    SQL);

// Spread the existing balances over them, so a warehouse-scoped query has work to do.
$connection->statement(<<<SQL
    update inventory_balances b
    set warehouse_id = w.id
    from warehouses w
    where w.company_id = b.company_id
      and w.odoo_connection_id = b.odoo_connection_id
      and w.odoo_id = 700000000 + (b.company_id - 1) * 10 + 1 + (b.product_id % 2)
    SQL);

printf("  %-28s %10s\n", 'inventory_balances', 'warehouse_id filled');

// Purchase orders. Lead time is the point: `date_order` to the last incoming receipt, which is
// why each of these gets a shipment below and why the wait varies by supplier rather than by
// order — a reorder recommendation that cannot tell suppliers apart is not worth measuring.

$supplierOf = <<<SQL
    (case when c.id = 1 then 0 else ? end) + 1 + {$spread('n', (string) max(1, min(400, $partnersPer)), 53)}
    SQL;

$load('purchase_orders', <<<SQL
    insert into purchase_orders (
        id, odoo_connection_id, odoo_id, company_id, name,
        partner_id, partner_odoo_id, partner_name,
        date_order, date_approve, date_planned, state, invoice_status, receipt_status,
        currency_code, amount_untaxed, amount_tax, amount_total,
        company_currency_code, rate_to_company, amount_untaxed_company, amount_total_company,
        odoo_create_date, created_at, updated_at
    )
    select
        (c.id - 1) * ? + n, 1, 800000000 + (c.id - 1) * ? + n, c.id,
        'PO/'||c.id||'/'||lpad(n::text, 7, '0'),
        pt.id, pt.odoo_id, pt.name,
        d.ordered,
        case when s.state in ('purchase', 'done') then d.ordered + interval '1 day' end,
        d.ordered + make_interval(days => 3 + w.wait),
        s.state,
        case when s.state = 'done' then 'invoiced' else 'to invoice' end,
        case when s.state = 'done' then 'full' when s.state = 'purchase' then 'partial' else 'pending' end,
        doc.code, m.untaxed, m.tax, m.untaxed + m.tax,
        case when c.id = 1 then 'KWD' else 'AED' end,
        {$rate},
        round(m.untaxed * ({$rate})::numeric, 6),
        round((m.untaxed + m.tax) * ({$rate})::numeric, 6),
        now(), now(), now()
    from companies c
    cross join generate_series(1, ?) as n
    cross join lateral (select ((?::date + {$spread('n', $span, 59)})::timestamp
        + make_interval(hours => 9 + (n % 6))) as ordered) as d
    cross join lateral (select {$docCurrency} as code) as doc
    cross join lateral (select case
        when {$spread('n', '100', 61)} < 6 then 'cancel'
        when {$spread('n', '100', 61)} < 14 then 'draft'
        when {$spread('n', '100', 61)} < 70 then 'done'
        else 'purchase' end as state) as s
    join partners pt on pt.id = {$supplierOf}
    -- The wait is a property of the supplier, not of the order: a reorder calculator that cannot
    -- separate a two-day supplier from a thirty-day one has nothing to recommend.
    cross join lateral (select (2 + (pt.id % 29))::int as wait) as w
    cross join lateral (select
        u.untaxed, round(u.untaxed * 0.05, 3) as tax
      from (select round((120 + {$spread('n', '600000', 67)} / 100.0)::numeric, 3) as untaxed) as u
    ) as m
    SQL, [$purchases, $purchases, $purchases, $from, $partnersPer]);

$connection->statement('select setval(pg_get_serial_sequence(?, ?), ?)', ['purchase_orders', 'id', max(1, $purchases * 2)]);

$load('purchase_order_items', <<<SQL
    insert into purchase_order_items (
        odoo_connection_id, odoo_id, purchase_order_id, order_odoo_id, company_id,
        product_id, product_odoo_id, product_brand_id, name,
        uom_id, uom_odoo_id,
        product_qty, qty_received, qty_invoiced, price_unit, discount,
        price_subtotal, price_total, price_tax,
        currency_code, date_planned, order_date, created_at, updated_at
    )
    select
        1, 810000000 + o.id * 4 + k, o.id, o.odoo_id, o.company_id,
        pr.id, pr.odoo_id, pr.product_brand_id, pr.name,
        u.uom, u.uom,
        v.qty,
        case when o.state = 'done' then v.qty
             when o.state = 'purchase' then round(v.qty / 2, 3)
             else 0 end,
        case when o.state = 'done' then v.qty else 0 end,
        v.price, 0,
        v.subtotal, round(v.subtotal * 1.05, 6), round(v.subtotal * 0.05, 6),
        o.currency_code, o.date_planned, o.date_order, now(), now()
    from purchase_orders o
    cross join generate_series(1, 3) as k
    join products pr on pr.id = (case when o.company_id = 1 then 0 else ? end)
        + 1 + {$spread('o.id * 4 + k', (string) max(1, $productsPer), 71)}
    cross join lateral (select coalesce(pr.uom_odoo_id, 1) as uom) as u
    cross join lateral (select
        q.qty, q.price, round(q.qty * q.price, 6) as subtotal
      from (select
          (10 + {$spread('o.id * 4 + k', '200', 73)})::numeric as qty,
          round((2 + {$spread('o.id * 4 + k', '40000', 79)} / 100.0)::numeric, 3) as price
      ) as q
    ) as v
    SQL, [$productsPer]);

// One incoming receipt per eligible order, so the wait can actually be measured. A `purchase`
// order's receipt is still open — `date_done` null — which is what makes the "no completed
// receipt contributes nothing" branch of `LeadTimeReader` run against real rows rather than
// against an empty table.

$load('shipments', <<<SQL
    insert into shipments (
        odoo_connection_id, odoo_id, company_id, name,
        partner_id, partner_odoo_id, partner_name,
        picking_type_code, state, scheduled_date, date_done,
        origin, purchase_order_odoo_id, created_at, updated_at
    )
    select
        1, 820000000 + o.id, o.company_id,
        'WH/IN/'||lpad(o.id::text, 7, '0'),
        o.partner_id, o.partner_odoo_id, o.partner_name,
        'incoming',
        case when o.state = 'done' then 'done' else 'assigned' end,
        o.date_planned,
        case when o.state = 'done' then o.date_planned + make_interval(days => ((o.id % 5) - 1)::int) end,
        o.name, o.odoo_id, now(), now()
    from purchase_orders o
    where o.state in ('purchase', 'done')
    SQL);

// Stock moves, one per sold line. Derived from the order book rather than generated afresh so
// that what left the shelf matches what was sold — a stockout scan reading a demand history that
// disagrees with the sales figures would be measuring an inconsistency, not a query.

$load('inventory_movements', <<<SQL
    insert into inventory_movements (
        odoo_connection_id, odoo_id, company_id, reference,
        product_id, product_odoo_id, date, state,
        quantity, product_uom_qty,
        location_odoo_id, location_usage, location_dest_odoo_id, location_dest_usage,
        is_return, partner_odoo_id, uom_id, uom_odoo_id, created_at, updated_at
    )
    select
        1, 900000000 + i.id, i.company_id, o.name,
        i.product_id, i.product_odoo_id, o.date_order,
        case when o.state = 'done' then 'done'
             when {$spread('i.id', '100', 83)} < 80 then 'done'
             else 'assigned' end,
        i.product_uom_qty, i.product_uom_qty,
        700000000 + (i.company_id - 1) * 100 + 2, 'internal',
        5, 'customer',
        r.returned, o.partner_odoo_id, i.uom_id, i.uom_odoo_id, now(), now()
    from sales_order_items i
    join sales_orders o on o.id = i.sales_order_id
    cross join lateral (select ({$spread('i.id', '100', 89)} < 2) as returned) as r
    where o.state <> 'cancel'
      and i.odoo_connection_id = 1
    SQL);

// ── Subscriptions ────────────────────────────────────────────────────────────────────────────
//
// Odoo 19 keeps a subscription ON the sale order: `is_subscription`, `subscription_state`,
// `plan_id`, `recurring_monthly`, `next_invoice_date`. The mirror follows that shape, so a
// subscription here is a promoted order rather than a row of its own.

$load('subscription_plans', <<<SQL
    insert into subscription_plans (
        odoo_connection_id, odoo_id, name,
        billing_period_value, billing_period_unit, billing_cycle_key,
        auto_close_limit, user_closable, active, created_at, updated_at
    )
    values
        (1, 950000001, 'Monthly',   1, 'month', 'month:1',  3, true,  true, now(), now()),
        (1, 950000002, 'Quarterly', 3, 'month', 'month:3',  2, false, true, now(), now()),
        (1, 950000003, 'Yearly',    1, 'year',  'year:1',   1, false, true, now(), now()),
        (1, 950000004, 'Weekly',    1, 'week',  'week:1',   6, true,  true, now(), now())
    SQL);

// Promote a deterministic slice of the order book. `6_churn` and `4_paused` have to exist for
// the movement bridge to have anything to put in its churn and contraction columns.
//
// The split keys off `row_number()` rather than off a hash of `id`, which is not a nicety: the
// rows were SELECTED by a hash of `id` modulo 100, so every selected id sits in one of a handful
// of residue classes, and any second linear hash modulo 100 of the same id can only return that
// same handful of values. The first attempt at this did exactly that and produced four states in
// the wrong proportions and no churn at all. A contiguous rank has no such correlation.
$connection->statement(<<<SQL
    update sales_orders o
    set is_subscription = true,
        subscription_state = s.state,
        subscription_plan_odoo_id = s.plan,
        subscription_plan_name = s.plan_name,
        recurring_monthly = round(o.amount_untaxed_company / 12, 3),
        subscription_start_date = o.date_order::date,
        first_contract_date = o.date_order::date,
        next_invoice_date = case
            when s.state in ('3_progress', '5_renewed')
                then greatest(current_date, o.date_order::date) + (1 + (s.r % 60))::int
        end,
        -- A churn that happened in 2021 is invisible to an 18-month observation window, so the
        -- endings are spread across the window instead of across the order book's whole span.
        subscription_end_date = case when s.state = '6_churn'
            then greatest(
                o.date_order::date + 90,
                current_date - (1 + (s.r % 520))::int
            ) end
    from (
        select
            id,
            r,
            case
                when r % 100 < 62 then '3_progress'
                when r % 100 < 78 then '5_renewed'
                when r % 100 < 92 then '6_churn'
                else '4_paused'
            end as state,
            950000001 + (r % 4)::int as plan,
            (array['Monthly', 'Quarterly', 'Yearly', 'Weekly'])[1 + (r % 4)::int] as plan_name
        from (
            select id, (row_number() over (order by id) - 1) as r
            from sales_orders
            where odoo_connection_id = 1
              and state <> 'cancel'
              and ((id::bigint * 2654435761 + 103) % 100)::int < ?
        ) as ranked
    ) as s
    where o.id = s.id
    SQL, [$subscriptionShare]);

$subscriptions = (int) $connection->table('sales_orders')
    ->where('odoo_connection_id', 1)->where('is_subscription', true)->count();

printf("  %-28s %10s rows  (promoted orders)\n", 'subscriptions', number_format($subscriptions));

// The observation history. One row per live subscription per month-end, which is what the
// movement bridge folds into opening/new/expansion/contraction/churn/closing. The value drifts
// with the month so expansion and contraction both appear; a churned subscription stops being
// observed after its end date, which is how churn is detected rather than asserted.

$load('subscription_observation_runs', <<<SQL
    insert into subscription_observation_runs (
        odoo_connection_id, observed_on, subscriptions_seen, observations_written, ran_at
    )
    select 1, d.observed_on, 0, 0, d.observed_on + time '02:00'
    from (
        select (date_trunc('month', current_date) - make_interval(months => m))::date - 1 as observed_on
        from generate_series(0, ?) as m
    ) as d
    SQL, [$observationMonths]);

$load('subscription_observations', <<<SQL
    insert into subscription_observations (
        odoo_connection_id, company_id, sales_order_id, order_odoo_id, observed_on,
        subscription_state, recurring_monthly, currency_code,
        subscription_plan_odoo_id, billing_cycle_key, commercial_partner_odoo_id,
        first_sighting, created_at
    )
    select
        1, o.company_id, o.id, o.odoo_id, d.observed_on,
        case
            when o.subscription_end_date is not null and o.subscription_end_date <= d.observed_on
                then '6_churn'
            -- A subscription that ends next March was running last June. Carrying today's state
            -- backwards would make churn DECREASE towards the present, which is the shape the
            -- first run of this produced and the opposite of what the bridge should measure.
            when o.subscription_state = '6_churn' then '3_progress'
            else o.subscription_state
        end,
        -- Drift, so the bridge has expansion and contraction to find rather than a flat book.
        round(o.recurring_monthly * (1 + (((o.id + extract(month from d.observed_on)::int) % 7) - 3) / 100.0), 3),
        o.company_currency_code,
        o.subscription_plan_odoo_id,
        (array['month:1', 'month:3', 'year:1', 'week:1'])[1 + ((o.subscription_plan_odoo_id - 950000000)::int - 1) % 4],
        o.commercial_partner_odoo_id,
        -- First sighting is per subscription, not per window: one that started last March was
        -- first seen last March, and marking the window's opening date instead would make the
        -- bridge read fifteen months of arrivals as a single opening balance.
        (d.observed_on = min(d.observed_on) over (partition by o.id)),
        now()
    from sales_orders o
    cross join (
        select (date_trunc('month', current_date) - make_interval(months => m))::date - 1 as observed_on
        from generate_series(0, ?) as m
    ) as d
    where o.odoo_connection_id = 1
      and o.is_subscription = true
      and o.subscription_start_date <= d.observed_on
      -- A churned subscription is observed through the month it ended and then not again: the
      -- absence IS the churn signal, so writing it forever would hide what is being measured.
      and (o.subscription_end_date is null
           or o.subscription_end_date >= d.observed_on - interval '31 days')
    SQL, [$observationMonths]);

$connection->statement(<<<SQL
    update subscription_observation_runs r
    set subscriptions_seen = c.n, observations_written = c.n
    from (
        select observed_on, count(*) as n
        from subscription_observations
        where odoo_connection_id = 1
        group by observed_on
    ) as c
    where c.observed_on = r.observed_on and r.odoo_connection_id = 1
    SQL);

// ── Reorder settings ─────────────────────────────────────────────────────────────────────────
//
// `inventory_thresholds` is a LOCAL settings table, not a mirror of anything, so it carries no
// `odoo_connection_id` and `second-connection.php` copies it as a special case.
//
// Smart Reorder starts from the low-stock list when a request names no products, and that list
// is `on hand <= threshold`. With no thresholds the list is empty, the engine is handed nothing,
// and `/analytics/reorder` returns in 20 ms having done no work — which is how the first run of
// this benchmark reported it. The company-level figure is read from the data as the fifth
// percentile of per-product stock, so roughly one product in twenty is low however the balances
// come out, rather than from a constant that would catch all of them or none.

$load('inventory_thresholds', <<<SQL
    insert into inventory_thresholds (
        company_id, low_stock_qty, expiry_warning_days, priority, is_active,
        service_level, safety_stock_method, safety_stock_days,
        min_coverage_days, max_coverage_days, review_days, created_at, updated_at
    )
    select
        p.company_id,
        greatest(1, round(p.cut)),
        60, 0, true,
        0.95, 'days_of_cover', 7,
        14, 60, 7, now(), now()
    from (
        select company_id, percentile_cont(0.05) within group (order by qty) as cut
        from (
            select company_id, product_id, sum(quantity) as qty
            from inventory_balances
            where odoo_connection_id = 1
            group by company_id, product_id
        ) as per_product
        group by company_id
    ) as p
    SQL);

// A slice of product-level overrides, so the COALESCE chain in the low-stock query and in
// `PolicyReader` resolves against three levels and not one.
$load('inventory_thresholds', <<<SQL
    insert into inventory_thresholds (
        company_id, product_id, low_stock_qty, expiry_warning_days, priority, is_active,
        service_level, safety_stock_method, safety_stock_days,
        min_coverage_days, max_coverage_days, review_days,
        lead_time_days, minimum_order_qty, order_multiple, created_at, updated_at
    )
    select
        b.company_id, b.product_id,
        greatest(1, round(b.qty * 1.2)),
        90, 10, true,
        0.98, 'days_of_cover', 14,
        21, 90, 7,
        -- An owner-entered wait on a minority of products, so the §33 rule that a MEASURED
        -- supplier wait outranks an entered one is exercised rather than assumed.
        14, 24, 12, now(), now()
    from (
        select company_id, product_id, sum(quantity) as qty
        from inventory_balances
        where odoo_connection_id = 1
        group by company_id, product_id
    ) as b
    where ((b.product_id::bigint * 2654435761 + 109) % 100)::int < 3
    SQL);

// A saved dashboard, built through the real template so the stored widgets are exactly what the
// validator accepts — V3 §38. Hand-written widget JSON here would drift from the catalogue the
// first time a widget kind is added.

$connection->table('dashboards')->insert([
    'user_id' => 1,
    'name' => 'Benchmark',
    'name_ar' => 'قياس الأداء',
    'company_id' => null,
    'odoo_connection_id' => null,
    'widgets' => json_encode(
        App\Domain\Dashboards\DashboardTemplates::widgets(App\Domain\Dashboards\DashboardTemplates::EXECUTIVE),
        JSON_UNESCAPED_UNICODE,
    ),
    'layout_version' => 1,
    'is_default' => true,
    'shared' => false,
    'template' => App\Domain\Dashboards\DashboardTemplates::EXECUTIVE,
    'created_at' => now(),
    'updated_at' => now(),
]);

$totals['dashboards'] = (int) $connection->table('dashboards')->count();
printf("  %-28s %10s rows  (executive template)\n", 'dashboards', number_format($totals['dashboards']));

// ── The rate calendar ────────────────────────────────────────────────────────────────────────
//
// Without this the benchmark measures the wrong code path, and measures it as the product's.
//
// Every money figure can be folded in one of two ways. `SqlMoneyFold` converts in the database,
// one row per answer group. The PHP fold is what runs when it cannot: the database returns one
// row per group PER DAY PER CURRENCY — because a conversion needs the rate on the document's own
// date — and PHP adds them up in exact decimal. `SqlMoneyFold::available()` is false whenever the
// rate calendar has not been built, so an unbuilt calendar silently moves every money query onto
// the second path.
//
// Measured here, on `sales_by_product` over a year: 95,570 rows folded in PHP, 4.2 seconds, of
// which only 1.4 was SQL. With the calendar built the same answer is one grouped query.
//
// Production always has it: `PostSyncPasses::rebuildRateCalendar()` rebuilds it at the end of
// every sync, and `routes/console.php` schedules a rebuild for a database that has not synced
// recently. A fixture that skips it is not reproducing production, it is reproducing a database
// between its first rate and its first sync.

echo "\nRate calendar\n";

$t0 = hrtime(true);
$calendar = App\Domain\Money\RateCalendar::make()->rebuild();
printf(
    "  %-28s %10s rows  %6.2fs  (%s … %s)\n",
    'rate_calendar',
    number_format((int) ($calendar['rows'] ?? 0)),
    (hrtime(true) - $t0) / 1e9,
    (string) ($calendar['from'] ?? '?'),
    (string) ($calendar['to'] ?? '?'),
);

// ── Statistics ───────────────────────────────────────────────────────────────────────────────
//
// A bulk-loaded table has no planner statistics until something analyses it, and Postgres will
// pick sequential scans over perfectly good indexes while they are missing. Skipping this makes
// every figure below pessimistic in a way that has nothing to do with the application.

// Which accounts carry a tax is said by the passes after a reading, and nothing here was read. Before the
// statistics, because the ledger asks it of every account.
foreach ($connection->table('odoo_connections')->pluck('id') as $id) {
    App\Domain\Business\AccountsThatCarryTax::mark((int) $id);
}

echo "\nAnalysing\n";
$t0 = hrtime(true);
$connection->statement('vacuum analyze');
printf("  vacuum analyze                             %6.2fs\n", (hrtime(true) - $t0) / 1e9);

printf("\nLoaded %s rows in %.1fs\n", number_format(array_sum($totals)), (hrtime(true) - $started) / 1e9);
