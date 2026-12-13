# Odoo integration

How Premier Dashboard reads Odoo 19 Enterprise, and why it is built the way it is.

The short version: the backend reads 23 Odoo models over the **JSON-2 External API**, mirrors
them into PostgreSQL, and computes every figure from that mirror. It never writes to Odoo,
and the only process that may speak to Odoo at all is the backend.

---

## 1. The environment

| | |
|---|---|
| Instance | `https://premier-care.odoo.com` |
| Version | Odoo 19.0+e Enterprise |
| Hosting | Odoo Online (SaaS) |
| Database | configurable, expected `premier-care` |
| Companies | 2 |
| API | **JSON-2 External API** |

**Live authentication has not been attempted.** The integration is complete and runs against
the mock provider; it has never been pointed at the real instance. That is deliberate — see
SECURITY.md §4 for what the owner has to do first.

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
Host: premier-care.odoo.com
Authorization: Bearer <api key>
X-Odoo-Database: premier-care
Content-Type: application/json

{"domain": [["state", "=", "posted"]], "fields": ["id", "name"], "limit": 200}
```

`X-Odoo-Database` is sent when the instance needs it — on Odoo Online with one database per
subdomain it is usually redundant, and sending it costs nothing.

---

## 3. The read-only guarantee

Four layers, described in full in [SECURITY.md](../SECURITY.md#2-the-read-only-guarantee).
In this document, only what matters to someone extending the integration:

- **Adding a model** means adding it to `ModelRegistry`, writing a mapper, and adding a
  migration. It is a reviewable change.
- **Adding a method** means adding it to `MethodAllowlist::READ_ONLY`. There are 13 of them
  and each was checked against the Odoo 19 ORM surface. Do not add one without checking that
  it cannot write in *any* Odoo module, including Enterprise ones.
- **Never add a proxy.** No endpoint takes a model and a method from a client.

---

## 4. The 23 models

Grouped by tier. The tier decides sync order: core before master, master before transactions,
because a sales order line is useless without the product it points at.

| Tier | Models |
|---|---|
| core | `res.company`, `res.currency`, `res.currency.rate`, `account.account`, `account.journal` |
| master | `res.partner`, `product.category`, `product.product`, `product.template` |
| transaction | `sale.order`, `sale.order.line`, `account.move`, `account.move.line`, `account.payment`, `account.partial.reconcile`, `purchase.order`, `purchase.order.line` |
| inventory | `stock.warehouse`, `stock.location`, `stock.quant`, `stock.lot`, `stock.picking`, `stock.move` |

Each entry in `ModelRegistry` declares:

- `required` — fields the mapper cannot work without. If Odoo will not give one of these, the
  model is unavailable and every figure derived from it says so.
- `optional` — fields that improve a figure but do not block it. A field the instance does not
  have is simply absent; the platform does not invent it.
- `order` — the sort that makes paging stable.
- `company_field` — how a record is attributed to a company, or `null` when the model is
  shared (currencies, product categories).

### Capability detection

Odoo instances differ: modules installed, fields added by a customisation, fields removed by
an edition difference. On connection, the platform calls `fields_get` per model and records
what actually exists in `odoo_capabilities`, along with `check_access_rights` for read *and*
write. The admin screen shows the result per model. A model reported **writable** is a
misconfiguration of the integration user, not a feature.

---

## 5. The sync engine

`app/Domain/Sync/SyncRunner.php`. One run, one model, one company window.

### The cursor is composite

`(write_date, odoo_id)`, not `write_date` alone.

Odoo `write_date` values collide to the second constantly — a batch import writes a hundred
records in the same second. Paging on `write_date > last_seen` then either skips records or
repeats them at every page boundary, depending on which way you round. Ordering and cursoring
on both fields gives a stable total order.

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
threshold set, and overdue receivables across every ageing bucket.

The point is that the whole platform — sync, KPIs, exports, both clients — can be built and
reviewed before a single live credential exists, against data shaped exactly like the real
thing.

Switching between providers is one setting on the admin screen, and the response's
`freshness.demo` flag follows it so nobody can mistake one for the other.

---

## 9. Going live — the sequence

1. Create the read-only integration user in Odoo. **Not the owner's administrator account.**
2. Generate an API key on that user.
3. Install it through Admin → Odoo connection. It is encrypted with the app key on the way in.
4. Run the connection test. Read the per-model capability table. Fix anything reported
   writable, in Odoo.
5. Switch the provider from `mock` to `json2`.
6. Run a full sync and watch Admin → Sync.
7. Compare a handful of figures against Odoo's own reports before anyone relies on them.
8. Set `PREMIER_DEMO_MODE=false` and re-cache the config.

Step 7 is not optional. The KPI formulas are documented in
[KPI_DEFINITIONS.md](KPI_DEFINITIONS.md) precisely so they can be checked against Odoo rather
than taken on trust.

---

## 10. API key expiry

Odoo 19 keys last at most three months. The platform warns at 30, 14, 7 and 1 days, in the
app and through a notification. Rotation is manual: automating it would require giving the
integration user the right to manage API keys, which is a larger permission than reading
data, and a larger permission is a worse trade than a reminder.
