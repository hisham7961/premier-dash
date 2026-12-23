# Odoo compatibility matrix

V3 §10 asks for a version-aware architecture and, in the same paragraph, says **"do not claim
support for an untested version"**. Those pull against each other unless the platform is
explicit about what it has actually been run against. This file is that statement.

**Rule: a version appears as verified only when a test exercises it.** Everything else is
`unverified` or `unknown`, and the product says so on the connection screen rather than
guessing.

Last checked 2026-12-23 against `app/Domain/Odoo/`. Which protocol, edition and hosting were tried, and what
of the legal centre depends on each, is written from the code itself in
[LEGAL_CAPABILITIES.md](../LEGAL_CAPABILITIES.md) §4 and §5. So are the first table of section 1 and the last
of section 3: `php artisan premier:odoo-releases-doc` writes them, and a test holds them to the code.

---

## 1. Which release, over which protocol

<!-- protocols, written by premier:odoo-releases-doc -->

| Release | JSON-2 | JSON-RPC | XML-RPC |
|---|---|---|---|
| 14.0 | not in it | in parts | in parts |
| 15.0 | not in it | in parts | in parts |
| 16.0 | not in it | in parts | in parts |
| 17.0 | not in it | in parts | in parts |
| 18.0 | not in it | in parts | in parts |
| 19.0 | **end to end, and with a server** | in parts | in parts |
| 20.0 | in parts | in parts | in parts |
| 20.1 | in parts | in parts | in parts |

<!-- end -->

| Word | What it stands for |
|---|---|
| end to end | A test reads it from the first request to the last copied row, with replies in the shape of that release |
| in parts | One test puts every step of a first reading to a stand-in that has the models and fields of this release and refuses any other. Another holds the requests and replies of the protocol against invented answers. The two are not tried together |
| with a server | The owner's own installation has read one: Odoo 19.0, Enterprise, on Odoo Online |
| not in it | The release does not answer this protocol. Choosing it is refused, and an account that is left to find its own takes one of the older two |

**No server was asked from here, of any release.** What each release calls its models and fields was read on
23 December 2026 in the source Odoo publishes. `backend/tests/Fixtures/odoo_releases/fields.json` holds what
was read and names the commit of each branch. A server can differ from its release, by a module or by a
change its owner made, so it is always asked for its own fields first.

- **JSON-2** is also in 18.4, the last release before 19.0, which only Odoo Online has.
- **JSON-RPC and XML-RPC** are called deprecated in the source of 19.0, which says that they are to be removed in
  Odoo 22. An account that is left to find its own protocol takes JSON-2 wherever that answers.
- **A release between two of these**, such as 17.4, is read like the others, by what its server says it has.
  The page of the account then says that nothing is on record about that release.
- **A later release than 20.1** is accepted as its server names it, and nothing is claimed for it.

`ServerIdentity::VERIFIED` holds exactly `['json2' => ['19.0']]`, and "end to end" stands only where that list
has the release. Adding one to it without a test that exercises it is the claim §10 forbids, and the comment
above the constant says so.

**How the release is known.** A test of the account asks the server, at an address that needs no sign-in and
with nothing of the account in the question. `ServerIdentity::readSeries()` reads the shapes Odoo answers in:
`19.0`, `19.0+e`, `19.0-20260101` and `saas~20.1`, which is 20.1. An answer that cannot be read gives nulls, and
nulls stay nulls. What a person typed is kept beside it and counts only until the server has answered; where
the two differ, the page says so.

A release that is known and not in that list is `unverified`: the account goes live only once somebody has
accepted a warning that names the release, and the page goes on saying that it was not verified. One that
could not be read is `unknown`, which is **not** the same: a version this platform did not read is not a
version it may assume.

---

## 2. Hosting and edition

Recorded per connection, because they change what is installed rather than what is spoken:

| Field | Values | Who says it |
|---|---|---|
| `hosting_type` | `odoo_online`, `odoo_sh`, `self_hosted`, `other` | The owner. The server never does |
| `edition` | `enterprise`, `community` | The owner. An Enterprise server says so itself, and that is shown beside it. A server that says nothing is not taken for Community |

No figure depends on either. A server of one's own that answers on another port than 443 is allowed together
with that port, on the page of the accounts, and the port is open on that host only.

Edition matters most for subscriptions: `sale.subscription` is an Enterprise model, and a
Community database answers the probe with "this model does not exist" rather than with an
error. §3 below is how that difference is carried.

---

## 3. Models and fields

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
one with them — see [ODOO_INTEGRATION.md §4](../ODOO_INTEGRATION.md). Their fields have the same names from
14.0 to 20.1. The order of the bank's lines, `first_line_index` and `internal_index`, is there from 16.0 on.

Each registration names **required** fields and **optional** ones.
`CapabilityDiscovery::discover()` asks the server `fields_get` for the model and records what it
actually has; `ModelRegistry::fieldsToRequest()` then asks only for fields the server confirmed.
A required field the server does not have makes the model unusable and says so. An optional
field it does not have is simply not requested — which is how one codebase reads a database with
Accounting installed and one without.

### What is called otherwise, and what a release does not have

A field that has two names stands in the registry under both, and the server's own list decides which is
asked for. What stands under no name is **unknown**. It is never stored as nought, it does not hold up the
first reading of an account, and the page of the account lists it before anybody goes live. Where the last
column is empty, only the name differs.

One difference is no name, so it is not in the table. The amount a tax was charged on is `tax_base_amount` of
`account.move.line` in every release, but up to 18.0 it is written the way the document reads, and from 19.0 on
it is signed as the posting is. `tax_tag_invert`, which 15.0 to 18.0 have, or `exclude_from_invoice_tab` in 14.0
and 15.0, tells which of the two it is. It is stored the way the document reads ([v2/TAX.md](../v2/TAX.md) §2).

<!-- names, written by premier:odoo-releases-doc -->

| What | Model | What it is called | What follows |
|---|---|---|---|
| The kind of each account | `account.account` | up to 15.0 `user_type_id`, `internal_type`, `internal_group`; from 16.0 `account_type` | It is read from the account types of these releases. An account of a type your company made itself keeps its group and is shown as not classified. |
| The companies that use an account | `account.account` | up to 17.0 `company_id`; from 18.0 `company_ids` |  |
| Whether an account is still in use | `account.account` | up to 18.0 `deprecated`; from 19.0 `active` |  |
| The company a tax group belongs to | `account.tax.group` | from 17.0 `company_id` | Up to Odoo 16 a tax group belongs to every company of the account, so it is kept once and names no company. |
| The name of a tax on an invoice | `account.tax` | up to 16.0 `description`; from 17.0 `invoice_label` |  |
| Batches and serial numbers of products | `stock.lot` | up to 15.0 `stock.production.lot`; from 16.0 `stock.lot` |  |
| The quantity a stock movement moved | `stock.move` | up to 16.0 `quantity_done`; from 17.0 `quantity` |  |
| The unit of a stock movement | `stock.move` | up to 19.0 `product_uom`; from 20.0 `uom_id` |  |
| The unit of a line on a sales order | `sale.order.line` | up to 18.0 `product_uom`; from 19.0 `product_uom_id` |  |
| The unit of a line on a purchase order | `purchase.order.line` | up to 18.0 `product_uom`; in 19.0 `product_uom_id`; from 20.0 `uom_id` |  |
| How units convert into each other | `uom.uom` | up to 18.0 `category_id`, `factor_inv`, `uom_type`; from 19.0 `relative_uom_id`, `relative_factor`, `parent_path` |  |
| The exchange rate against the company’s own currency | `res.currency.rate` | from 15.0 `company_rate` | Odoo 14 gives a rate only against its base currency. It is turned into one against the company’s own currency from the rates of that same day. |
| Whether a line is on the invoice or only records its cost | `account.move.line` | up to 15.0 `exclude_from_invoice_tab`; from 16.0 `display_type` |  |
| The kind of entry a posting belongs to | `account.move.line` | from 16.0 `move_type` | Up to Odoo 15 the posting does not say it. It is taken from the entry itself. |
| Which invoice lines are down payments | `account.move.line` | from 16.0 `is_downpayment` | Up to Odoo 15 an invoice line does not say it, so quantities that may count a down payment are marked as estimates. |
| The order in which the bank recorded its lines | `account.bank.statement.line` | from 16.0 `internal_index` | Up to Odoo 15 a line does not say it, so the balance at the bank is not compared with the books, and no statement with the one before it. Lines that nobody matched are still found. |
| Which payments only move money between the company’s own accounts | `account.payment` | up to 17.0 `is_internal_transfer`; from 18.0 `paired_internal_transfer_payment_id` |  |
| The reference of a payment | `account.payment` | up to 17.0 `ref`; from 18.0 `memo` |  |
| How far an order has been delivered | `sale.order` | from 16.0 `delivery_status` | Up to Odoo 15 the order does not say it, so it is shown as not known. The deliveries themselves are read. |
| How much of a purchase order has arrived | `purchase.order` | from 16.0 `receipt_status` | Up to Odoo 15 the order does not say it, so it is shown as not known. The receipts themselves are read. |
| The discount on a line of a purchase order | `purchase.order.line` | from 17.0 `discount` | Up to Odoo 16 a purchase order has no field for it. The price on the line is the one that was agreed. |
| The warehouse a storage place belongs to | `stock.location` | from 15.0 `warehouse_id` | Odoo 14 does not say it. It is found from the place each warehouse begins at. |
| A tax number in another country | `account.fiscal.position` | from 15.0 `foreign_vat` | Odoo 14 has no field for it. It can be recorded in the legal centre. |
| A mobile number beside the telephone number | `res.partner` | up to 18.0 `mobile` | From Odoo 19 on a contact has one telephone number only. |

<!-- end -->

---

## 4. Methods

`MethodAllowlist` is an allowlist, not a denylist. Only these may be called:

**Read:** `search`, `search_read`, `search_count`, `read`, `read_group`, `formatted_read_group`, `fields_get`,
`name_search`, `web_search_read`, `web_read_group`, `search_fetch`.

**Introspection:** `has_access`, `check_access_rights`, `get_views`, `has_group`. `check_access` is not among
them: Odoo keeps it to itself and refuses it to every caller from outside, which would read like a "no".

Three questions are put differently from one release to the next. Where one way is refused the other is tried,
so nobody has to say which release it is:

| What is asked | Up to 17.0 | 18.0 and 19.0 | From 20.0 on |
|---|---|---|---|
| What this user may do with a model | `check_access_rights` | `has_access` | `has_access` |
| Sums by group | `read_group` | `read_group` | `formatted_read_group`, because `read_group` asks something else there |
| Which release the server runs | `/web/webclient/version_info`, or `version` where only the interface is open | the same, and `/web/version` from 19.0 on | the same |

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
| Host allowlist + SSRF checks | `HostGuard`, `HostApprovals` | A connection URL pointed at an internal address, at a host nobody authorised, or at a port that was not authorised with its host. §12: the defences are not removed to support a local server. |
| Method allowlist | `MethodAllowlist` | Any write, by name and by absence. |
| Model registry | `ModelRegistry::assertRegistered()` | A model name that was never reviewed. |
| Circuit breaker | `CircuitBreaker` | A failing server being hammered; it opens and the product says the connection is down rather than timing out per request. |
| Capability cache | `odoo_capabilities`, with `isStale()` | Re-probing `fields_get` on every call. |
| Retention | `ConnectionRetention` | A deleted connection leaving records behind; `ConnectionRetentionTest` holds every table that carries an `odoo_connection_id`. |

---

## 7. What has not been verified

Stated plainly, because §10 forbids the opposite:

- **Only 19.0 over JSON-2 has been run against a server**, and by the owner's own installation. Every other
  release and both older protocols were tried with invented answers. That such a server can be read is what
  its published source says, and no more than that.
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

## 8. `account.payment.state`, release by release

Odoo changed the states of a payment twice. What each release has was read in its published source, where up
to 17.0 the state is that of the entry behind the payment:

| Value | Label | In |
|---|---|---|
| `draft` | Draft / مسودة | all |
| `posted` | Posted / مرحّلة | up to 17.0 |
| `in_process` | In process / قيد المعالجة | 18.0 and 19.0 |
| `paid` | Paid / مدفوعة | from 18.0 |
| `reconciled` | Matched / مطابَقة | from 20.0 |
| `cancel` | Cancelled / ملغاة | all. From 18.0 on Odoo writes it `canceled`, and it is stored as `cancel` |
| `rejected` | Rejected / مرفوضة | from 18.0 |

`StatusLabels::PAYMENT_STATUS` is the whole of this vocabulary, with a label in both languages. A value a later
release adds arrives without one, and the status column then shows the raw code.

**What counts as money that moved.** `Payment::SETTLED_STATES` is `posted`, `in_process`, `paid` and
`reconciled`, and every reader takes the list from there. `reconciled` follows `paid` in 20.0: a payment that
was matched with the bank would otherwise leave the collections on the day it is matched. That a payment was
matched is a field of its own on this mirror, `is_reconciled`, whatever the release.

`tests/Feature/Sync/OlderReleasesTest` holds which state counts in each release, and
`tests/Feature/Intelligence/CollectionsDefinitionTest` that every value in `SETTLED_STATES` has a label.
