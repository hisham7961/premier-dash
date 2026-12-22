# Odoo compatibility matrix

V3 §10 asks for a version-aware architecture and, in the same paragraph, says **"do not claim
support for an untested version"**. Those pull against each other unless the platform is
explicit about what it has actually been run against. This file is that statement.

**Rule: a version appears as verified only when a test exercises it.** Everything else is
`unverified` or `unknown`, and the product says so on the connection screen rather than
guessing.

Last checked 2026-12-18 against `app/Domain/Odoo/`. Since then two older protocols were written and
more kinds of record are read. Which protocol, series, edition and hosting were tried, and what of the
legal centre depends on each, is now written from the code itself:
[LEGAL_CAPABILITIES.md](../LEGAL_CAPABILITIES.md) §4 and §5. Where the two differ, that one is right.

---

## 1. Transports

| Transport | Status | Verified against |
|---|---|---|
| JSON-2 (`/json/2/<model>/<method>`, bearer API key) | **in use** | Odoo **19.0** |
| XML-RPC (`/xmlrpc/2/`) | written later; tried with invented answers only | no series |
| JSON-RPC (`/jsonrpc`) | written later; tried with invented answers only | no series |

`ServerIdentity::VERIFIED` holds exactly `['json2' => ['19.0']]`. Adding a series to that list
without a test that exercises it is the claim §10 forbids, and the comment above the constant
says so.

A connection whose series the probe could read and which is **not** in that list is recorded as
`unverified` — the platform will still talk to it, and the connection screen says plainly that
this version has not been verified. A connection whose series could not be read at all is
`unknown`, which is **not** the same as unverified: a version this platform did not read is not
a version it may assume.

`ServerIdentity::readSeries()` copes with the several shapes Odoo reports a version in —
`19.0`, `19.0+e`, `19.0-20260101`, and `ir.module.module`'s `latest_version` for the one module
that was probed. Where the answer cannot be parsed it returns nulls, and nulls stay nulls.

---

## 2. Hosting and edition

Recorded per connection, because they change what is installed rather than what is spoken:

| Field | Values |
|---|---|
| `hosting_type` | `odoo_online`, `odoo_sh`, `self_hosted`, `other` |
| `edition` | `enterprise`, `community` |

Edition matters most for subscriptions: `sale.subscription` is an Enterprise model, and a
Community database answers the probe with "this model does not exist" rather than with an
error. §3 below is how that difference is carried.

---

## 3. Models

36 models are registered in `app/Domain/Odoo/ModelRegistry.php`. A model that is not registered
cannot be read at all: `ModelRegistry::assertRegistered()` throws before a request is built, so
an injected model name reaches no network call.

| Tier | Count | Models |
|---|---|---|
| `probe` | 1 | `ir.module.module` |
| `core` | 8 | `res.company`, `res.currency`, `res.currency.rate`, `account.account`, `account.journal`, `account.tax.group`, `account.tax`, `account.fiscal.position` |
| `master` | 6 | `res.partner`, `uom.uom`, `product.template`, `product.product`, `product.category`, `sale.subscription.plan` |
| `transaction` | 11 | `sale.order`, `sale.order.line`, `account.move`, `account.move.line`, `account.payment`, `account.partial.reconcile`, `account.bank.statement`, `account.bank.statement.line`, `ir.attachment`, `purchase.order`, `purchase.order.line` |
| `inventory` | 6 | `stock.warehouse`, `stock.location`, `stock.quant`, `stock.lot`, `stock.picking`, `stock.move` |
| `discovery` | 4 | `sale.subscription`, `sale.subscription.template`, `contract.contract`, `contract.line` |

The tier decides sync order, and `discovery` means *probe for it, do not assume it*: those four
models exist only on some databases.

Three entries carry `may_be_left_out`: `account.bank.statement`, `account.bank.statement.line` and
`ir.attachment`. An account without them, or whose integration user may not read them, is as healthy as
one with them — see [ODOO_INTEGRATION.md §4](../ODOO_INTEGRATION.md). Their field names were read in the
public sources of 17.0, 18.0 and 19.0 and are the same in all three, with one difference that discovery
settles: `account.bank.statement.currency_id` is stored only in 19.0. The figures copied from it are the
same either way.

Each registration names **required** fields and **optional** ones.
`CapabilityDiscovery::discover()` asks the server `fields_get` for the model and records what it
actually has; `ModelRegistry::fieldsToRequest()` then asks only for fields the server confirmed.
A required field the server does not have makes the model unusable and says so. An optional
field it does not have is simply not requested — which is how one codebase reads a database with
Accounting installed and one without.

---

## 4. Methods

`MethodAllowlist` is an allowlist, not a denylist. Only these may be called:

**Read:** `search`, `search_read`, `search_count`, `read`, `read_group`, `fields_get`,
`name_search`, `web_search_read`, `web_read_group`, `search_fetch`.

**Introspection:** `has_access`, `check_access`, `check_access_rights`, `get_views`, `has_group`.

Everything that writes is refused by name as well as by absence — `create`, `write`, `unlink`,
`copy`, `copy_data`, the `action_*` family, the `button_*` family and the outstanding-line
helpers are listed explicitly so that a reviewer can see the intent rather than infer it. V3
§58: **never write to Odoo.** The allowlist is where that is enforced, and
`tests/Feature/Odoo/ReadOnlyGuaranteeTest.php` proves a write attempt never reaches the transport.

---

## 5. Subscriptions: three shapes, four states

§17's figures depend on a model that may or may not exist. The platform **asks** rather than
assumes, and `SubscriptionSource` keeps three shapes, probed in this order:

| Shape | Model | Where it comes from |
|---|---|---|
| `order_flag` | `sale.order` with its subscription fields | Odoo 17+ Enterprise, where a subscription is a sale order with a plan |
| `subscription_model` | `sale.subscription` | older Enterprise |
| `contract_model` | `contract.contract` (+ `contract.line`) | the OCA `contract` module |

Only `order_flag` is **mirrored**; the other two are discovered and reported, so that an owner
on an older database is told what their server has rather than shown an empty screen. A fourth
source, `external`, is registered empty: a billing system outside Odoo, with no connector
written.

Each shape resolves to one of four states, and the difference between the last three is the
point:

| State | Means |
|---|---|
| `discovered` | the model is there and readable |
| `absent` | the server answered, and does not have this model |
| `not_readable` | the model is there and this API key may not read it |
| `not_probed` | nobody has asked yet |

`not_probed` must never read as `absent`. A screen that prints "you have no subscriptions"
because nothing has been probed is stating a fact about the business that it does not know.

---

## 6. What protects the connection

| Guard | Where | What it stops |
|---|---|---|
| Host allowlist + SSRF checks | `HostGuard`, `HostApprovals` | A connection URL pointed at an internal address. §12: the defences are not removed to support a local server. |
| Method allowlist | `MethodAllowlist` | Any write, by name and by absence. |
| Model registry | `ModelRegistry::assertRegistered()` | A model name that was never reviewed. |
| Circuit breaker | `CircuitBreaker` | A failing server being hammered; it opens and the product says the connection is down rather than timing out per request. |
| Capability cache | `odoo_capabilities`, with `isStale()` | Re-probing `fields_get` on every call. |
| Retention | `ConnectionRetention` | A deleted connection leaving records behind; `ConnectionRetentionTest` holds every table that carries an `odoo_connection_id`. |

---

## 7. What has not been verified

Stated plainly, because §10 forbids the opposite:

- **Only 19.0 has been run against.** 17.0 and 18.0 are not verified. The JSON-2 transport does
  not exist before 19.0, so an older server is read over JSON-RPC or XML-RPC. Both are written now, and
  neither has been tried with a server.
- **Community edition has not been run against.** The code paths that handle a missing
  `sale.subscription` are exercised by the mock provider and by tests, not by a real Community
  database.
- **`contract.contract` (OCA) has not been run against a real installation.** It is registered,
  probed and reported; its figures are not mirrored.
- **Bank statements and attachments have not been read from a real database.** What is known of them
  comes from Odoo's public sources and from the demonstration data. Until a real account has been read,
  what the two checks say about it should be compared with the bank reconciliation screen in Odoo.
- The owner's live connection is Odoo **19.0+e**, which is the one configuration with real
  evidence behind it.

---

## 8. `account.payment.state`, and what this platform does with it

Added during the pre-V4 review, because `Payment::SETTLED_STATES` carried a value nothing in
this platform recognised and no document said which series any of them belonged to.

**What this platform recognises.** `StatusLabels::PAYMENT_STATUS` is the whole of the payment
vocabulary — the values that have a label in both languages, and therefore the values any
screen or file can render:

| Value | Label |
|---|---|
| `draft` | Draft / مسودة |
| `in_process` | In process / قيد المعالجة |
| `paid` | Paid / مدفوعة |
| `posted` | Posted / مرحّلة |
| `cancel` | Cancelled / ملغاة |
| `rejected` | Rejected / مرفوضة |

**What counts as settled.** `Payment::SETTLED_STATES` is `posted`, `in_process`, `paid` — the
three of the six that mean money moved. `scopeSettled()` is a `whereIn` over them, and six
consumers share it: `ReportAvailability`, `RecordSource`, `FactSource`, `PaymentController`,
`LargePaymentDetector` and the scope itself.

`reconciled` was a fourth value and has been removed. It belongs to a pre-14 `account.payment`
series, it has no label in the table above, and a payment arriving in it would have been
counted as settled and then rendered as nothing. Reconciliation on this mirror is the boolean
`is_reconciled`, not a state.

**What is not established here.** This table is the platform's own vocabulary, not a
transcription of Odoo's selection field per series. The board has no live Odoo to read
`fields_get('account.payment')['state']['selection']` from on 17.0, 18.0 or 19.0, and §7 says
only 19.0 has been run against at all. So:

- A value Odoo 19.0 sends that is **not** in the table above arrives with no label. Nothing
  refuses it; the status column renders the raw code.
- The division of the three settled values between series above (`posted` on every series,
  `in_process` from 18.0, `paid` as 19.0's settled state and as `account.move.payment_state`
  on every series) is read from this repository's own mappers and comments. It is not a
  verified reading of an Odoo installation, and it is recorded here as the platform's working
  assumption rather than as a fact about Odoo.
- `tests/Feature/Intelligence/CollectionsDefinitionTest` holds the one part that is decidable
  from the tree: every value in `SETTLED_STATES` has a label in `PAYMENT_STATUS`.
