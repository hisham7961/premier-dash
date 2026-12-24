<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Provider
    |--------------------------------------------------------------------------
    | 'mock'  — serves the bundled demo fixture set. No network, no credentials.
    | 'json2' — the real Odoo 19 JSON-2 External API.
    |
    | The effective provider is read from the active odoo_connections row; this
    | value is only the bootstrap default for a fresh install.
    |
    | There is deliberately no automatic fallback from json2 to mock: if the real
    | integration fails, the application reports the failure. It never quietly
    | serves fictional numbers in place of real ones.
    */
    'provider' => env('ODOO_PROVIDER', 'mock'),

    // No default. An unset ODOO_BASE_URL must fail loudly rather than resolve to somebody's
    // live Odoo: a default here is a production endpoint one missing variable away from being
    // the one a development deployment talks to, which §53 of the specification forbids.
    'base_url' => env('ODOO_BASE_URL'),
    'database' => env('ODOO_DATABASE'),

    // Bootstrap key for scripted local setup only. In production the key lives
    // encrypted in odoo_connections.api_key_encrypted, set from the admin panel.
    'api_key' => env('ODOO_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | SSRF guard
    |--------------------------------------------------------------------------
    | The Odoo base URL is owner-editable, so it is untrusted input. Outbound
    | calls are refused unless the host matches this allowlist AND resolves to a
    | public address. Supports exact hosts and '*.suffix' patterns.
    |
    | Neither list has to be touched to connect an account: an owner authorises a
    | host on the Odoo accounts page of Administration, with its port where that is
    | not 443. The ports named here are open on every host, one from the page on
    | its own host only.
    */
    // Defaults closed, and deliberately: an empty allowlist makes HostGuard refuse every host nobody
    // authorised on the page, with a message that names the page. The alternative — a default host — means the
    // guard silently permits exactly one target that nobody in a new deployment chose.
    'allowed_hosts' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ODOO_ALLOWED_HOSTS', ''))
    ))),

    'allowed_ports' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('ODOO_ALLOWED_PORTS', '443'))
    ))),

    'resolve_dns' => env('ODOO_RESOLVE_DNS', true),

    /*
    |--------------------------------------------------------------------------
    | An Odoo inside a private network
    |--------------------------------------------------------------------------
    | Off, and only this file can turn it on: no page has a switch for it. Turning it on opens nothing by
    | itself. It lets an administrator ask for one address of one account, which somebody approves, tests
    | and opens on the Odoo accounts page of Administration. `docs/PRIVATE_ODOO.md` has the whole order.
    |
    | The ranges say where such an address may lie at all, as 10.20.30.0/28 or a single 10.20.30.15/32.
    | At most 256 addresses each: a whole network is not named here.
    */
    'private_network' => [
        'enabled' => (bool) env('ODOO_PRIVATE_NETWORK', false),
        'ranges' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ODOO_PRIVATE_RANGES', ''))
        ))),
    ],

    /*
    | How long a model's field map (from fields_get) is trusted before a sync asks Odoo
    | again. Changing the server, the database, the key or the provider forgets it at once.
    */
    'capability_ttl_hours' => (int) env('ODOO_CAPABILITY_TTL_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Transport
    |--------------------------------------------------------------------------
    */
    'timeout' => (int) env('ODOO_TIMEOUT', 30),
    'max_retries' => (int) env('ODOO_MAX_RETRIES', 3),
    'page_size' => (int) env('ODOO_PAGE_SIZE', 200),
    'max_concurrency' => (int) env('ODOO_MAX_CONCURRENCY', 4),

    'circuit' => [
        'failure_threshold' => (int) env('ODOO_CIRCUIT_FAILURE_THRESHOLD', 5),
        'cooldown_seconds' => (int) env('ODOO_CIRCUIT_COOLDOWN', 60),
        'max_cooldown_seconds' => (int) env('ODOO_CIRCUIT_MAX_COOLDOWN', 900),
    ],

    'log_channel' => env('ODOO_LOG_CHANNEL', 'odoo'),

    /*
    |--------------------------------------------------------------------------
    | API key lifecycle
    |--------------------------------------------------------------------------
    | From 18.0 on Odoo ends the key of an ordinary user after at most 90 days,
    | unless an administrator of Odoo has allowed more; a day further ahead than
    | that is confirmed by whoever enters it. Keys of 17.0 and older have no end.
    | We remind the owner before a key ends; rotation is a manual, authenticated
    | action in the admin panel. We never attempt to rotate keys automatically,
    | because that would require elevated Odoo administrator rights the
    | integration user must not have.
    */
    'key_expiry_reminder_days' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('API_KEY_EXPIRY_REMINDERS', '30,14,7,1'))
    ))),
    'key_max_lifetime_days' => 90,

    /*
    |--------------------------------------------------------------------------
    | Sync intervals (seconds)
    |--------------------------------------------------------------------------
    | Per-model defaults. A checkpoint may carry its own override, and the
    | scheduler widens an interval automatically when Odoo responds slowly.
    */
    'intervals' => [
        'sale.order' => (int) env('SYNC_INTERVAL_SALES', 60),
        'sale.order.line' => (int) env('SYNC_INTERVAL_SALES_LINES', 60),
        'account.move' => (int) env('SYNC_INTERVAL_ACCOUNTING', 180),
        'account.move.line' => (int) env('SYNC_INTERVAL_ACCOUNTING', 180),
        'account.payment' => (int) env('SYNC_INTERVAL_ACCOUNTING', 180),
        'account.partial.reconcile' => (int) env('SYNC_INTERVAL_ACCOUNTING', 180),
        'stock.quant' => (int) env('SYNC_INTERVAL_INVENTORY', 300),
        'stock.move' => (int) env('SYNC_INTERVAL_INVENTORY', 300),
        'stock.picking' => (int) env('SYNC_INTERVAL_INVENTORY', 300),
        'res.partner' => (int) env('SYNC_INTERVAL_MASTER', 600),
        'product.product' => (int) env('SYNC_INTERVAL_MASTER', 600),
        'product.template' => (int) env('SYNC_INTERVAL_MASTER', 600),
        'purchase.order' => (int) env('SYNC_INTERVAL_MASTER', 600),
        'purchase.order.line' => (int) env('SYNC_INTERVAL_MASTER', 600),
        // Behind two checks of a closed month, and behind no figure on a dashboard.
        'account.bank.statement' => (int) env('SYNC_INTERVAL_BANK', 900),
        'account.bank.statement.line' => (int) env('SYNC_INTERVAL_BANK', 900),
        'ir.attachment' => (int) env('SYNC_INTERVAL_PAPERS', 1800),
        'default' => (int) env('SYNC_INTERVAL_MASTER', 600),
    ],

    // How far back the historical backfill reaches, and how much the incremental
    // window overlaps the last checkpoint so nothing slips between runs.
    'backfill_years' => (int) env('SYNC_BACKFILL_YEARS', 3),
    'overlap_minutes' => (int) env('SYNC_OVERLAP_MINUTES', 10),

    // How many ids of the boundary second the keyset cursor will carry before it falls back to a
    // positional resume. The cursor resumes by excluding the ids of that second it has already
    // read, which cannot slide under a concurrent write the way an offset can; past this many
    // records written inside one second the exclusion list would make the request unreasonable,
    // and the positional form is accepted instead. See SyncRunner::after().
    'resume_id_limit' => (int) env('SYNC_RESUME_ID_LIMIT', 5000),

    // A model is 'stale' once its checkpoint age exceeds interval × this factor.
    'staleness_factor' => 3,

    /*
    |--------------------------------------------------------------------------
    | How much of a table one reconciliation pass may retire
    |--------------------------------------------------------------------------
    | A reconciliation pass marks every mirrored record Odoo did not return. That is the right
    | behaviour when records really were deleted, and a catastrophe when the read was narrowed
    | by something else — a changed domain, a permission removed from the integration user, a
    | company unticked, a filter left on a saved search. Both look identical from here: Odoo
    | answers fewer records and every one it leaves out is, as far as this code can tell, gone.
    |
    | So a single pass that would retire more than `max_removal_share` of what the table holds,
    | AND more than `max_removal_floor` records, retires nothing. It reports what it would have
    | done and leaves the mirror exactly as it was. The floor is there because a share alone
    | would block a table of eight records losing three of them, which is ordinary.
    |
    | A removal that large is not refused for ever: it is refused until somebody authorises that
    | particular pass, which is what `SyncRunner::allowLargeRemoval()` and the console command's
    | `--allow-large-removal` are for. The owner's own instruction is that a historical repair is
    | not executed against production without explicit authorisation, and this is where a mirror
    | repair meets it.
    */
    'max_removal_share' => (float) env('SYNC_MAX_REMOVAL_SHARE', 0.25),
    'max_removal_floor' => (int) env('SYNC_MAX_REMOVAL_FLOOR', 100),

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    | 'required' models must be present for the platform to function.
    | 'optional' models are capability-detected; when absent the matching feature
    | is disabled gracefully rather than showing fabricated values.
    */
    'models' => [
        'required' => [
            'res.company', 'res.currency', 'res.partner',
            'product.product', 'product.template', 'product.category',
            'sale.order', 'sale.order.line',
            'account.move', 'account.move.line', 'account.account', 'account.journal',
        ],
        'optional' => [
            'res.currency.rate', 'account.payment', 'account.partial.reconcile',
            'account.bank.statement', 'account.bank.statement.line', 'ir.attachment',
            'stock.quant', 'stock.warehouse', 'stock.location', 'stock.move',
            'stock.move.line', 'stock.picking', 'stock.lot', 'stock.valuation.layer',
            'purchase.order', 'purchase.order.line',
            'pos.order', 'pos.order.line',
            'crm.lead', 'hr.expense', 'crm.team', 'res.users',
        ],
    ],
];
