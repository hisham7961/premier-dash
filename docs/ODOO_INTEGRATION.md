# Odoo integration

How Premier Dashboard reads Odoo 19 Enterprise, and why it is built the way it is.

The short version: the backend mirrors 31 Odoo models over the **JSON-2 External API** into
PostgreSQL, and computes every figure from that mirror. It never writes to Odoo, and the only
process that may speak to Odoo at all is the backend.

---

## 1. The environment

| | |
|---|---|
| Instance | `https://your-company.odoo.example` |
| Version | Odoo 19.0+e Enterprise |
| Hosting | Odoo Online (SaaS) |
| Database | configurable, expected `your-company-db` |
| Companies | 2 |
| API | **JSON-2 External API** |

**Nothing in this repository has ever contacted it.** Here the integration runs against the mock
provider and against replies in the shape of Odoo 19's own definitions. The owner's own installation has
read the real instance since this was written, and the fields it was refused are held by
`Odoo19SyncCompatibilityTest`. SECURITY.md §4 has what the owner does first. Which versions, protocols
and hosting were tried is in [LEGAL_CAPABILITIES.md](LEGAL_CAPABILITIES.md) §4, and what Odoo 14.0 to 20.1 each
call by another name in [v3/ODOO_COMPATIBILITY_MATRIX.md](v3/ODOO_COMPATIBILITY_MATRIX.md).

An Odoo that has no public address is refused as shipped. How one is opened, and the gateway that goes with it,
is in [PRIVATE_ODOO.md](PRIVATE_ODOO.md).

---

## 2. Why JSON-2 and not XML-RPC

Odoo has carried an XML-RPC endpoint since forever and a legacy `/jsonrpc` endpoint almost as
long. Odoo 19 introduces JSON-2, and it is the one this platform uses.

| | XML-RPC / legacy JSON-RPC | JSON-2 |
|---|---|---|
| Authentication | `uid` + password or key, per call | `Authorization: Bearer <api key>` |
| Transport | XML, or JSON-RPC envelopes | Plain JSON, `POST /json/2/{model}/{method}` |
| Status | Legacy | Current |

The request shape is:

```http
POST /json/2/account.move/search_read HTTP/1.1
Host: your-company.odoo.example
Authorization: Bearer <api key>
X-Odoo-Database: your-company-db
Content-Type: application/json

{"domain": [["state", "=", "posted"]], "fields": ["id", "name"], "limit": 200}
```

`X-Odoo-Database` is sent when the instance needs it — on Odoo Online with one database per
subdomain it is usually redundant, and sending it costs nothing.

An account can also be an Odoo before 19, which has no JSON-2. It is read over JSON-RPC or XML-RPC, with
the same models and the same refusal of everything that writes. Both ask for a database name and a login
beside the key. An account that is left to find its protocol takes the newest one its server answers, when it
is tested, and the page says what each of the three answered. Which version, hosting and edition goes with
which protocol, and which of it was ever tried, is in
[v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md) §5.2 and in
[v3/ODOO_COMPATIBILITY_MATRIX.md](v3/ODOO_COMPATIBILITY_MATRIX.md) §1.

---

## 3. The read-only guarantee

Four layers, described in full in [SECURITY.md](../SECURITY.md#2-the-read-only-guarantee).
In this document, only what matters to someone extending the integration:

- **Adding a model** means adding it to `ModelRegistry`, writing a mapper, and adding a
  migration. It is a reviewable change.
- **Adding a method** means adding it to `MethodAllowlist::READ_ONLY`. There are 15 of them
  and each was checked against the Odoo 19 ORM surface. Do not add one without checking that
  it cannot write in *any* Odoo module, including Enterprise ones.
- **Never add a proxy.** No endpoint takes a model and a method from a client.

---

## 4. The 31 mirrored models, and the 5 that are only asked about

Grouped by tier. The tier decides sync order: core before master, master before transactions,
because a sales order line is useless without the product it points at.

| Tier | Models |
|---|---|
| core | `res.company`, `res.currency`, `res.currency.rate`, `account.account`, `account.journal`, `account.tax.group`, `account.tax`, `account.fiscal.position` |
| master | `res.partner`, `uom.uom`, `sale.subscription.plan`, `product.category`, `product.product`, `product.template` |
| transaction | `sale.order`, `sale.order.line`, `account.move`, `account.move.line`, `account.payment`, `account.partial.reconcile`, `account.bank.statement`, `account.bank.statement.line`, `ir.attachment`, `purchase.order`, `purchase.order.line` |
| inventory | `stock.warehouse`, `stock.location`, `stock.quant`, `stock.lot`, `stock.picking`, `stock.move` |

Two of those 31 models are read by more than one step, over disjoint domains — `account.move`
splits into invoices and journal entries, `account.move.line` into the ledger, invoice lines and
tax lines — and `product.template` has no step of its own, because everything read about a product
is read from `product.product`. That is why there are 33 sync steps for 31 models.

Five further models are **registered without being mirrored**, and the distinction matters.
Registering a model is what makes it reachable at all: the transport refuses any model
`ModelRegistry` does not name, so a model cannot even be *asked about* without an entry.

| Tier | Models | Why it is registered |
|---|---|---|
| probe | `ir.module.module` | the server's version, where nothing else says it. Odoo tells it to whoever asks, without a sign-in, and is asked there first. Only a server that lets nothing but its interface answer is asked for `latest_version` of the `base` module, which Odoo shows to its system group alone. Where neither says it, the version is unknown |
| discovery | `sale.subscription`, `sale.subscription.template`, `contract.contract`, `contract.line` | the subscription shapes this platform recognises and deliberately does not read — see [v3/SUBSCRIPTION_SOURCE.md](v3/SUBSCRIPTION_SOURCE.md) |

### A model that ships with an Odoo app

`sale.subscription.plan` is mirrored and is **not** part of a base Odoo install: it arrives with
the enterprise `sale_subscription` module. Its registry entry says so, with `module`, and two
things follow. `SyncRunner` reports its step **skipped**, with the model named, on any database
that does not have it — never failed, and never succeeded over nothing. And the Odoo 19
compatibility tests, which check the registry against a `fields_get` dump of a *base* Odoo 19, skip
it: a fixture of a base install cannot be evidence about a module it does not contain, and
`SubscriptionMirrorTest` covers that condition against both kinds of database instead.

### What kind of line a line is

Not every line of an invoice or an order that names a product is goods that were sold. Two fields of
Odoo say so, and both are read as optional: an Odoo without one of them synchronises as before.

| Field | On | What it is for |
|---|---|---|
| `display_type` | `account.move.line`, where Odoo 16 is the first that fills it with the kind of the line. Up to 15.0 `exclude_from_invoice_tab` marks a cost line, and is asked for there | Odoo books the cost of a sale as two further lines of the same invoice, with the same product and quantity. Only lines whose kind is a product, or is not said, are asked for |
| `is_downpayment` | `account.move.line` and `sale.order.line`. It comes with the sales application | A down payment is billed with a quantity of one and is no goods |

What Odoo has not said is kept as not said and never taken for a no. A quantity that counts such lines is
an estimate that names how many there are, and is withheld where most of them are of that kind.
[KPI_DEFINITIONS.md](KPI_DEFINITIONS.md) has the rule, and [UPGRADE.md](UPGRADE.md) §5 how lines that were
copied before these fields were asked for are read again.

### Which part of a tax a line is

Two more optional fields of `account.move.line` say how to read the amount a tax was charged on.

| Field | What it is for |
|---|---|
| `tax_repartition_line_id` | A tax that is shared out between accounts, or that the buyer owes and recovers, is posted in several parts, and each names the whole amount it was charged on. It is counted from one part |
| `tax_tag_invert` | Odoo 15 to 18 have it, and write that amount the way the document reads. From Odoo 19 on it is signed as the line is. Odoo 14 is told by `exclude_from_invoice_tab` |

[v2/TAX.md](v2/TAX.md) §2 has the rule.

### Three datasets an account may do without

`account.bank.statement`, `account.bank.statement.line` and `ir.attachment` each serve one check of
the books and no figure on any screen. Their registry entries say `may_be_left_out`, and one flag
carries the consequence everywhere:

| Dataset | Step | What is copied | What is not, on purpose |
|---|---|---|---|
| `account.bank.statement` | `bank_statements` | the journal, the day, the order key, the opening, stated and computed balances, the currency | its name, its reference and the text of a problem: an import often fills them with an account number |
| `account.bank.statement.line` | `bank_statement_lines` | the day, the amount, the currency, the journal, the statement, the entry behind it, whether it is matched and what is left of it | the payer, the account number and the words on the line |
| `ir.attachment` | `document_papers` | that a file hangs on an accounting document, on which one, and since when | its name, its type, its text and its contents |

`tests/Feature/Odoo/OptionalDatasetsTest.php` holds the right-hand column: a registry that starts to
ask for one of those fields fails it.

Odoo keeps the prints it makes itself in the same table, with `res_field` filled. They are not copied:
a print Odoo made of an invoice is no evidence for the invoice.

An Odoo database without one of these models, or an integration user who may not read it, leaves the
account as healthy as it was:

- the step ends as **skipped**, with the reason, and leaves no checkpoint behind — a row that can
  never succeed would read as a dataset that has stopped, in the alerts and in the freshness of every
  figure;
- the scheduler does not ask again until the capabilities are next read, a day later at the latest;
- a right taken away since the last probe is remembered the same way, on the first refusal;
- nothing else waits for them. The first import is finished without them, and a scheduled cycle reads
  them after the passes every figure depends on;
- Administration, Synchronisation lists them under "What this account does without", and the check that needed one says why
  it was not made. A check that was not made is never shown as clean.

A refusal that is about *companies* is not covered by this. It is wrong for every dataset and stays a
failure.

Each entry in `ModelRegistry` declares:

- `required` — fields the mapper cannot work without. If Odoo will not give one of these, the
  model is unavailable and every figure derived from it says so.
- `optional` — fields that improve a figure but do not block it. A field the instance does not
  have is simply absent; the platform does not invent it.
- `order` — the sort that makes paging stable.
- `company_field` — how a record is attributed to a company, or `null` when the model is
  shared (currencies, product categories).
- `module` — the Odoo module the model ships with, on the few that are not part of a base
  install. Absent on all but one.
- `may_be_left_out` — the account is as healthy without it. Three entries carry it, above.

### Capability detection

Odoo instances differ: modules installed, fields added by a customisation, fields removed by
an edition difference. On connection, the platform calls `fields_get` per model and records
what actually exists in `odoo_capabilities`, along with whether this user may read it *and*
write it. The admin screen shows the result per model. A model reported **writable** is a
misconfiguration of the integration user, not a feature. `ir.attachment` is the one exception: Odoo
lets every internal user keep files of their own, and no profile takes that away.

---

## 5. The sync engine

`app/Domain/Sync/SyncRunner.php`. One run, one model; one checkpoint per step, not per company.

### The cursor names a second and the records of it already read

`SyncRunner::readScope()` walks a model by **key, not by offset**, for every model whose
capability set carries `write_date` — which is every model in the registry but the few that do
not expose it. `sort()` picks `write_date asc, id asc` when the field is there and `id asc`
when it is not (in `paginate()`), and `readScope()` keys off exactly that string
(`$keyset`): a model sorted `write_date asc, id asc` resumes by key with `offset: 0`, and a model
sorted `id asc` is the only one still walked by `LIMIT … OFFSET`.

The key is not the pair `(write_date, id)` read off the wire, and it cannot be. Odoo
serialises `write_date` to the second through `DEFAULT_SERVER_DATETIME_FORMAT` while it sorts
on the microsecond behind it, and the ids inside one second stand in no order relative to
those microseconds — so no comparison against the pair can name a position *within* a second.
The checkpoint therefore stores the boundary **second** plus the ids of that second this walk
has already consumed, and `after()` (in `SyncRunner`) asks for the remainder:

```
['|', ['write_date', '>', S],
 '&', ['write_date', '>=', S], ['id', 'not in', consumed_ids]]
```

Odoo rewrites `> S` to `>= S + 1s` with the microseconds zeroed, so the first branch is every
later second and the second branch is the whole of `S` minus what has been read. The union is
the unread remainder and it cannot slide under a concurrent write the way an offset can.

`sync_checkpoints.cursor_odoo_id` was dropped in
`2026_12_13_150000_drop_dead_sync_cursor_column` and is **not** wanted back: the resume is not
a comparison against an id, so there is no id to store. The checkpoint carries
`cursor_write_date` and the consumed-id list.

> **The two bounds that remain.** Past `odoo.resume_id_limit` ids inside one second (5,000 by
> default) the list is no longer carried and the resume degrades to `write_date >= S` with a
> positional skip of that second's consumed prefix, which a record of `S` edited mid-walk can
> shift. Only a bulk write of more than that many records inside one second reaches it. And a
> model with no `write_date` is still walked by offset, so for those the displacement below is
> real — the overlapping window is their only mitigation, and `--mode=initial --reset-mirror`
> their only repair.

Why any of this matters: each JSON-2 call runs in its own transaction, so there is no
consistency across the calls that make up one paged pass. A record updated mid-run has its
`write_date` bumped to now, which under `write_date asc` moves it to the end of the window and
shifts every later record down one index — so under offset paging the record sitting exactly
on the next page boundary is skipped, and because *its* own `write_date` was not touched it
also falls outside every future incremental window. Keyset resume is what removes that for
the models that can have it.

### The window overlaps

Each incremental run starts slightly before the last checkpoint. A record written *during* the
previous run's own execution would otherwise fall into the gap between "what that run read"
and "where that run left its checkpoint". Upserts are idempotent, so re-reading a record
costs one write and nothing else.

### Failure is recorded, not swallowed

A failed model records a `sync_errors` row with the model, the window, the reason and a
redacted trace. The model is then reported as `failing` in `meta.freshness`, and every figure
derived from it carries that state to the screen. **It does not fall back to demo data.**

### The circuit breaker

`app/Domain/Odoo/CircuitBreaker.php`. Consecutive failures open the circuit and later calls
fail fast for a cool-down period. Odoo Online rate-limits, and hammering a rate-limited
instance is how a temporary problem becomes a long one.

### Post-sync passes

`PostSyncPasses.php` runs after records land: resolving Odoo references to local ids,
assigning brands by rule to products that are not locked, recomputing derived aggregates.
They are separate from the read so a mapping change does not require re-reading Odoo.

---

### Odoo 19 field compatibility

Every sync step now starts by asking Odoo for the model's field map (`fields_get`, plus a
`search_count` on an impossible id to prove the model is readable) and requests only fields
that map contains. The registry may list a field under several names — the one an older Odoo used and
the present one — and discovery decides which one is sent. Every such name, from 14.0 to 20.1, is in
[v3/ODOO_COMPATIBILITY_MATRIX.md](v3/ODOO_COMPATIBILITY_MATRIX.md) §3, with what a release does not have
at all. If discovery fails, the step fails; it never falls back to the registry's full list. A required
field missing from the map fails the model by name. Changing the server, database, key or provider
forgets the map.

Fields Odoo 19.0 removed, verified against the odoo/odoo 19.0 source, and what is read instead:

| Model | Removed in 19 | Read instead |
|---|---|---|
| `res.partner` | `mobile` | — (`phone` only) |
| `account.account` | `company_id`, `deprecated` | `company_ids`, `active` |
| `account.fiscal.position` | `country_code` | `country_id` |
| `account.payment` | `ref`, `is_internal_transfer` | `memo`, `paired_internal_transfer_payment_id` |
| `sale.order.line` | `product_uom` | `product_uom_id` |
| `purchase.order.line` | `product_uom` | `product_uom_id` |
| `stock.move` | (`product_uom_id` never existed) | `product_uom` |
| `uom.uom` | `category_id`, `factor_inv`, `uom_type` | `relative_uom_id`, `relative_factor`, `parent_path`, and `factor` with a new meaning |

`uom.uom.factor` in 19.0 is a unit's size in the root unit of its tree (a dozen is 12) — the
inverse of the pre-19 `factor`. It is stored in `factor_inv`, which the analytics engine already
multiplies by; units convert only inside one root (`unit_group = reference:<root id>`).

`account.account.code` is computed in the context of the first company in
`allowed_company_ids`, so the chart of accounts is read one company at a time.

A JSON-2 error is stored as a structured, sanitised diagnosis (model, method, HTTP status, Odoo
exception type, message with values masked, field, sync stage, and whether retrying can help).
An ORM error such as an invalid field is deterministic: it is not retried in a loop, does not trip
the circuit breaker, and the scheduler waits for the field map to be refreshed before sending it
again. Odoo's traceback is never stored.

## 6. Multi-company

Odoo resolves company-dependent fields — product cost above all, and account configuration —
from the *request context*. Reading `standard_price` with the wrong `allowed_company_ids` gives
the wrong company's cost, silently.

So every read sends both:

- `allowed_company_ids` in the context, which decides what company-dependent fields resolve to;
- an explicit company domain, which decides which records come back.

Neither alone is sufficient. The context alone is not a boundary — it steers field resolution,
not record access. The domain alone still reads company-dependent fields in whatever context
Odoo defaults to.

### A company-dependent field is read once per company

Sending `allowed_company_ids = [A, B]` does not read the field "for both companies": Odoo
resolves it from `allowed_company_ids[0]`, so every record comes back with **A's** value. For
a long time company B's products were mirrored with company A's cost, and cost is the input to
gross margin, so one of the two companies' margins was wrong with nothing on the screen to say
so.

A model's registry entry now declares which of its fields are company-dependent
(`product.product` → `standard_price`). After the main pass, the runner reads those fields
again, once per company, with `allowed_company_ids = [thatCompany]`, and writes them to
`product_company_costs` — a separate table, because one mirror row cannot hold two costs.
`InventoryMetrics::estimatedStockValue` prefers that per-company cost and falls back to
`products.standard_price`, which is the right answer for a single-company deployment.

The `context['company_id']` key the provider also sets is inert: `Environment.company` reads
only `allowed_company_ids`. It is kept for older servers and should not be relied on.

### The company domain follows the field the server actually has

Odoo 18 made the chart of accounts shareable: `account.account.company_id` became a required
many2many `company_ids`. A domain leaf naming a field the model no longer exposes raises a
ValueError for the whole call, so the `accounts` step failed on first contact — and with it
every profit-and-loss figure, which reads `internal_group` from the mirrored chart. The
company field is now resolved from capability detection at request time, and a to-many field
gets `['company_ids','in',[…]]` with no "shared is null" branch, because the field is
required.

Company ids are never hardcoded. They are read from `res.company` and stored, and everything
downstream refers to the local `companies` row.

---

## 7. Currency

Rates come from `res.currency.rate`, as Odoo recorded them, per date.

- A figure is converted with the rate in force on the **document's own date**, not today's.
- When there is no rate for a currency on a date, the platform **refuses to produce the
  figure**. The metric comes back `unavailable` with that reason. It does not use the nearest
  rate, today's rate, or 1.0.
- Amounts in different currencies are never added without conversion. `Money::plus` throws on
  a currency mismatch rather than producing a number.

This is the single most common way a dashboard lies, so it is the thing most firmly closed off.

---

## 8. The mock provider

`app/Domain/Odoo/Providers/MockOdooProvider.php` serves fixtures in Odoo record shape —
the same field names, the same `[id, name]` many-to-one tuples, the same `write_date`
behaviour. `php artisan premier:generate-demo` produces a realistic dataset: two companies,
six currencies, 90 products, 1,300 sales orders, 1,110 invoices, 66 products with no stock
threshold set, and overdue receivables across every ageing bucket. The bank has a line for every
posting to an operating account and a statement for every month that has ended. It agrees with the
ledger but for a few invented faults, so that the check of the bank has something to find.

The point is that the whole platform — sync, KPIs, exports, both clients — can be built and
reviewed before a single live credential exists, against data shaped exactly like the real
thing.

Switching between providers is one setting on the admin screen, and the response's
`freshness.demo` flag follows it so nobody can mistake one for the other.

---

## 9. Going live — the sequence

0. **Confirm the Odoo Online subscription is on a Custom plan.** Odoo's own documentation is
   explicit: *"Access to data via the external API is only available on Custom Odoo pricing
   plans. Access to the external API is not available on One App Free or Standard plans."* On
   a Standard plan no amount of code will work — every call is refused — and the symptom is
   a 403 that looks exactly like a missing access right. This is the cheapest thing on the
   list to check and the most expensive to debug blind.
1. Create the read-only integration user in Odoo. **Not the owner's administrator account.** Every
   company that user sees is copied, unless it is archived there, so let it see no other.
2. Generate an API key on that user, in that very database.
3. In Administration, Odoo connection, authorise the server address, approve it for this account, and install
   the key. It is encrypted with the app key on the way in. The box on that page names each step and
   carries its button. An Odoo that answers on another port than 443 is authorised together with that
   port, typed beside the host or standing in the pasted address. No setting of the server is touched
   for it, and the port is then open on that host only. An address inside a private network stays
   refused on every port.
4. Run the connection test. When Odoo answers, the platform goes on by itself: which models there are,
   which companies, and what this user may do with each model. `php artisan odoo:verify-readonly`
   asks and prints the same. Fix anything reported writable, in Odoo. The question goes to Odoo
   itself — `has_access`, and `check_access_rights` where a server before 18.0 does not know
   that one — rather than to this application's own allowlists. The right to
   write on `ir.attachment` is printed and does not count against the account, because no Odoo user is
   without it. A dataset the account may do without and cannot read is printed as not needed, and
   so is one that comes with an Odoo module this database does not have. A user who may not read
   what the platform needs does not pass, although they cannot change anything either.
5. Go live, on the same page, before the first synchronisation. A company that is copied and that nobody
   is to see here is taken out in Administration, Companies. That hides it everywhere and deletes nothing.
6. Run a full import and watch Administration, Synchronisation. From the page and by the clock no step
   begins before 1 to 5 are done, and the page says which one is open. `php artisan odoo:sync` does not ask
   about them all: what is not authorised or not approved is refused there too. `php artisan odoo:status --all` says it for every account.
7. Compare a handful of figures against Odoo's own reports before anyone relies on them.
8. Set `PREMIER_DEMO_MODE=false` and re-cache the config.

Step 7 is not optional. The KPI formulas are documented in
[KPI_DEFINITIONS.md](KPI_DEFINITIONS.md) precisely so they can be checked against Odoo rather
than taken on trust.

---

## 10. API key expiry

How long a key lives is decided by the Odoo that issues it, as its published source has it:

| Odoo | End of a key | Where its user makes it |
|---|---|---|
| 14.0 to 17.0 | None | Preferences, Account Security, "New API Key" |
| 18.0 | A day, at most 90 days ahead unless an administrator of Odoo allows the group more. An administrator may give a later one or none | The same |
| 19.0 | As in 18.0 | Preferences, Security, "Add API Key" |
| 20.0 | As in 18.0 | Preferences, Security, "Create Read-only API Key", which can only read |
| 20.1 | As in 18.0 | Preferences, Security, "Create API Key", with "Readonly" ticked |

So the day is asked for from 18.0 on and is typed as Odoo shows it. That a key has none is said by
whoever installs it and never concluded from an empty field; a key made before an upgrade to 18.0
goes on having none. Where neither was said, the page shows that no end is recorded and no reminder
can be sent. The end can be put right later without the key, which Odoo shows only once.

The platform warns at 30, 14, 7 and 1 days, in the app and through a notification. Rotation is
manual: automating it would require giving the integration user the right to manage API keys, which
is a larger permission than reading data, and a larger permission is a worse trade than a reminder.

### Completeness: what "succeeded" does and does not mean

- **Incremental** reads `write_date >= cursor − overlap` up to the run's start. It is never
  recorded as a full import.
- **Initial / backfill / reconcile** read the whole model. A run that walked every page records
  `full_import_completed_at` and the provider on the step's checkpoint. A page-limited run
  (`--pages`) is marked `partial` + `truncated`, keeps its previous cursor and claims nothing.
- **Switching provider** (demo ↔ live) clears every checkpoint's cursor and completeness flags,
  so the next run of each step reads its model whole. Mirrored rows are not touched.
- **Unique counts** on the status endpoint (`unique_records`) count distinct non-removed rows;
  `total_records` / `records_written_total` is a cumulative write counter and double counts
  re-reads.
- **Verification** (`odoo:verify-completeness`, `POST /admin/sync/verify`) asks Odoo to count
  each step's records with the step's own domain and company scope (invoices count invoice
  move types only; invoice lines count product lines of invoices) and compares with the mirror,
  overall and per company. Where the two numbers differ, and Odoo has no more than 50,000 records, it also
  compares ids and names the missing and unexpected ones. Equal numbers are not looked into. Read-only on both sides. States: `complete`, `incomplete`,
  `incremental_only`, `diverged`, `in_progress`, `failed`, `access_restricted`, `unavailable`,
  `unverifiable` — a count that could not be obtained is never reported as zero.
- **Comparison of sums** (the page "Source reconciliation" on the web and the phone,
  `odoo:compare-figures`, `POST /admin/reconciliation/run`) asks Odoo to add up sales, invoices,
  payments, tax and stock and puts each sum beside the one kept here. It is of one account at a
  time, named with `--connection` or chosen on the page, and an account whose setup is not done
  is refused with the reason. `--status` tells how the last one stands. Read-only on both sides.

---

## 11. When an account is refused, and what was tried

### What the page says, and what puts it right

"Test the connection" on the page and `php artisan odoo:test-connection --connection=<id>` ask the server and
say what answered. Nothing is read in any of these cases, what was copied before stays, and no other account
is touched. The five that come up when an account is set up:

| What it says | What it is | What to do |
|---|---|---|
| The server address is not authorised on this installation | Nobody has put the address, or its port, on the list. Nothing was sent | Authorised hosts, Authorise. Then "Approve this host" for the account: without that it says *The address is not approved for this account* |
| Odoo redirected to its login page | HTTP 303 to `/web/login`. The key does not open this database | Make a key in this very database, as the user of this platform, and "Install a key". Address and database name are right |
| Odoo asked which database to use | HTTP 303 to `/web/database/selector`. The server holds several databases and the request named none | "Enter the database name". A new key changes nothing |
| Odoo did not accept the API key | HTTP 401 over JSON-2. Over JSON-RPC and XML-RPC a refused sign-in, which checks the name of the database, the login and the key together | JSON-2: a new key. The older two: the login first, then the key |
| The integration user may not read what was asked for | The key is right, and its user lacks a right in Odoo. Where it is a company and not a kind of record, it says *The integration user may not read that company* | Give that user the right to read in Odoo, or let it see the company. No right to write is ever needed |

A wrong name of the database is told apart over the older two protocols: *Odoo does not know the database
name sent with the request*. Every other answer is in
[v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md) §5.3, and the steps of an account from the
address to its first synchronisation in §5.2 there.

To see where every account stands without asking any server: `php artisan odoo:status --all`. An account of
which it says `Synchronises: NO` names the step that is open.

### What was proved, and on what

| What | On what |
|---|---|
| Odoo 19.0 Enterprise on Odoo Online, over JSON-2 | The owner's own installation has read it. Beside that, invented answers in the shape of the fields Odoo 19.0 publishes |
| 19.0 over JSON-2, 17.0 over JSON-RPC and 15.0 over XML-RPC, all three at once with the same numbers in each | Invented answers only, from the first request to the figures: `ThreeReleasesAtOnceTest` |
| 14.0 to 20.1, the names of models and fields | The published source of each release, and invented answers: `OlderReleasesTest` |
| Each refusal above | Invented answers over each protocol it can come from |
| A real server of any release but 19.0 | **Never.** That an account of such a release can be set up does not say that one was read |
| A second account of the owner's | **Not shown.** No successful synchronisation of one is on record here. It counts as working once its own page says "Synchronisation successful" and `php artisan odoo:verify-completeness --connection=<id>` answers `complete` |
