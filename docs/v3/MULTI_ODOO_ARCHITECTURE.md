# Multi-Odoo architecture — several Odoo accounts, read independently

*(V3 §55 names this file `MULTI_ODOO_ARCHITECTURE.md`. It was written as
`MULTI_CONNECTION.md` and renamed rather than duplicated: two documents on one subject is the
conflicting specification §55 forbids.)*


V3 §9–§14. Written while doing the work, measured against this repository.

This describes the part of M2 that is **built and proved by tests**. §11 and §12 at the end say, field
by field and clause by clause, what §9–§14 still ask for and does not exist yet. Nothing here
is a plan; the plan is in `docs/specifications/MASTER_V3.md`.

---

## 1. What the platform assumed before

One Odoo account. Not as a configuration default — as an assumption threaded through the
container, the scheduler and every console command:

```php
// OdooServiceProvider
$this->app->bind(OdooConnection::class, fn () => OdooConnection::active());
// OdooConnection
public static function active(): ?self
{
    return static::query()->where('is_active', true)->first();
}
```

Every reader of Odoo — the sync engine, the capability probe, the completeness verifier, the
connection test, five console commands — asked the container for `OdooProvider`, which was
built from that one row. With a single connection installed, the account a job had been
queued for and the account the container handed back were always the same account, so the
assumption was invisible.

Three defects follow from that assumption — §2, §3 and §9 below — and each was reproduced
here before anything was changed. A fourth, §4, does not follow from it at all: it is in the
schema, and it was latent only because nothing could yet delete a connection.

---

## 2. Defect 1 — a sync read the wrong account's server

`SyncOdooStep`, `RefreshOdooCapabilities` and `VerifySyncCompleteness` each carry the id of
the account they were queued for. Each then called `app(OdooProvider::class)` and got a
reader for `active()` instead.

A probe, run against this repository with two connections installed and a provider that
reports which connection it was built from:

```
alpha id=1 name=Test
beta  id=2 name=Second account
active() => Test

# a sync queued for connection 2:
conn=1 odoo_id=1 name=First Company         synced=no
conn=1 odoo_id=2 name=Second Company        synced=no
conn=2 odoo_id=1 name=Company read from Test  synced=yes   ← Alpha's record, stored as Beta's
conn=2 odoo_id=2 name=Beta Second Company   synced=no
```

Connection 2's own company — "Beta First Company" — was **overwritten** by a company read
from connection 1's server, stamped `synced_at`, under connection 2's id. The sync reported
success. Nothing logged a warning.

This is the failure V3 §58 names twice: "Never merge records based solely on overlapping Odoo
IDs" and "Enforce structural company and connection isolation". The two databases both number
their first company 1; the number does not say which database it came from.

The same shape in `OdooConnectionController::test()`: the connection came from the URL and
the provider from the container, so testing the second account reached the first account's
server and wrote the verdict — healthy, its version banner, its error — onto the second
account's row. The owner would read a green tick against a server that had never been
contacted.

## 3. Defect 2 — a second connected account was never synchronised at all

```php
// routes/console.php, before
$connectionId = static fn (): ?int => OdooConnection::query()->where('is_active', true)->value('id');
```

Both sync entries — the every-minute incremental pass and the nightly reconcile — read that
one id. A second account the owner connected was never read: no incremental sync, no
reconcile, no capability refresh. Its mirror stayed as empty or as stale as the day it was
added, and the dashboard served that without a word. There was no error to find, because
nothing failed.

## 4. A fourth defect — deleting a connection would have deleted far more than the connection

Every one of the **35** foreign keys referencing `odoo_connections.id` is `ON DELETE CASCADE`,
and `companies` is one of them with **33** more cascading keys of its own. Verified against
the live schema:

```
CASCADE (35): accounting_accounts, accounting_entries, accounting_entry_lines,
accounting_reconciliations, companies, currency_rates, fiscal_positions, inventory_balances,
inventory_locations, inventory_lots, inventory_movements, invoice_items, invoice_taxes,
invoices, journals, odoo_capabilities, partners, payments, product_categories,
product_company_costs, products, purchase_order_items, purchase_orders, sales_order_items,
sales_orders, shipments, sync_checkpoints, sync_completeness_checks, sync_errors, sync_jobs,
sync_runs, tax_groups, taxes, units_of_measure, warehouses
```

and, through `companies`, also: `sales_targets`, `inventory_thresholds`,
`notification_rules`, `company_tax_settings`, `tax_category_assignments`,
`user_company_access`. Those six are **not** Odoo's data. They are the owner's own work and
cannot be re-read from anywhere.

A single `$connection->delete()` would have taken all of it, with no prompt. No endpoint
called it — there was no delete endpoint at all — but a console script or a tinker session
would have.

---

## 5. How a reader is built now

`App\Domain\Odoo\ProviderFactory` builds every reader for **one named account**: its base URL,
its database name, its credentials, its page size, its circuit breaker.

```php
$provider = app(ProviderFactory::class)->for($connection);   // this account, and no other
```

- `for()` — the `OdooProvider` for that account (`Json2OdooProvider` when its provider is
  `json2`, the demo `MockOdooProvider` otherwise).
- `clientFor()` — its `OdooClient`.
- `breakerFor()` — its `CircuitBreaker`, keyed by connection id, which is what makes §9's
  "disabling one connection must not interrupt other connections" true of *failure* as well as
  of configuration: an account whose server is down trips its own breaker and stops being
  called while every other account keeps being read.

The three jobs and the test endpoint resolve the factory and name their account. The
container's `OdooProvider`, `OdooClient` and `CircuitBreaker` bindings remain, built through
the same factory so there is one construction path, and are documented as being for the two
callers that genuinely mean "the installed account": a console command's default when no
`--connection` is given, and the data-source badge.

### Why the model class is no longer bound in the container

Laravel resolves a typed route parameter through the container. While `OdooConnection::class`
was bound there to "the active connection", every `/api/v1/admin/odoo/{connection}` route
resolved that binding *before* it looked at the route key, and threw
`OdooNotConfiguredException` whenever nothing was active. The Integration Center exists to
administer accounts that are disabled or not yet live — and an account that has just been
added starts disabled — so that had to go. The ambient connection is now a private closure in
the service provider, used only by the three bindings above.

`OdooConnection::active()` orders by id, so the fallback answer is the same on every call
rather than whatever the database returned first. Its docblock says it must not be used by a
caller that already knows which account it means. `OdooConnection::activeConnections()` is the
list.

---

## 6. Scheduling

`RunOdooSyncCycle::dispatchForEveryActiveConnection($mode, $onlyDue)` queues one cycle per
connected account. A connection whose dispatch throws is logged against that connection and
the fan-out continues, so one account's failure does not stop the others (§14).

`RunOdooSyncCycle::uniqueId()` and `SyncOdooStep::uniqueId()` already carried the connection
id, so two accounts' cycles are separate queue jobs and neither suppresses the other. That
keying is now pinned by a test, because without it the uniqueness that stops a slow cycle
being overtaken would also have stopped the second account ever being read.

The weekly field-map probe runs as `odoo:discover --all`.

## 7. Addressing one account from the command line

`odoo:sync`, `odoo:discover`, `odoo:test-connection`, `odoo:verify-completeness` and
`odoo:verify-readonly` take:

| option | meaning |
|---|---|
| `--connection=<id\|name>` | that account, active or not (a disabled one says so and proceeds) |
| `--all` | every **active** account, one after another, with a heading each |
| neither, one account active | that account — a single-connection install reads exactly as before |
| neither, several active | **refused**, with the connections listed |

Refusing is the point. With two accounts connected, `odoo:verify-readonly` taking "the"
connection could clear a database it had never contacted, and `odoo:test-connection` could
report on a business the owner was not asking about. `odoo:sync` passes its own connection
into the field-map probe it calls, so a full import does not map a different database's
fields.

## 8. Removing an account

There are two answers, and they are different operations.

**Keep the data — disable the connection.** `PATCH /api/v1/admin/odoo/{connection}` with
`is_active: false`. Nothing is read from Odoo for it again; every mirrored row stays exactly
where it is and keeps reading correctly, because rows are addressed by
`(odoo_connection_id, odoo_id)` and that id still resolves. There is deliberately **no** way
to drop the connection row and keep its rows: that row *is* the provenance V3 §13 requires
those records to preserve.

**Delete the data — purge, then remove.** Two authorised steps, in that order:

| step | endpoint | safeguards |
|---|---|---|
| see what it holds | `GET /admin/odoo/{connection}/data` | read-only |
| delete that | `DELETE /admin/odoo/{connection}/data` | password + the connection's name typed back; refused while the account is live and enabled |
| remove the connection | `DELETE /admin/odoo/{connection}` | password + name; **409** while anything is still keyed to it |

The inventory reports the mirror and the owner's own configuration as two separate
categories, with counts, because losing the second is the part nobody expects.

`OdooServiceProvider::boot()` registers a `deleting` listener that refuses while the account
holds anything. A model event, so the guard holds on every path — an endpoint, a console
script, a queued job, a tinker session — rather than only where a controller remembered to
check. It is registered in the provider rather than in the model's own `booted()` because a
model may not import the Odoo layer (ARCHITECTURE.md rule 1, enforced by `LayeringTest`), and
that rule caught this on the first full run.
`ConnectionRetention::SCOPED_TABLES` is compared with the live schema by a test, so a table
added later cannot quietly escape the inventory and then be deleted by the cascade without
ever having been counted.

Typing the name back is not ceremony. With several accounts connected, the mistake to design
for is the right action taken against the wrong account.

## 9. Defect 3 — the demo badge spoke for one account

`DataSource::describe()` answers every `/auth/me`, and the badge it drives is a claim about
the figures on screen — all of them. It read `OdooConnection::active()` and described that one
row, so a demo account connected beside a live one was simply not mentioned: a dashboard
combining both was labelled "live" while half of what it showed was invented. V3 §14 asks for
strict separation between demo and live data, and a badge reporting one account out of two is
not separation.

Every **active** account is now asked, and the answers folded:

| accounts | badge |
|---|---|
| all on the demo fixtures | `demo` |
| all live, none holding leftovers from before their switch | `live` |
| anything else — a demo account beside a live one, or any account with leftovers | `mixed` |

`is_demo` is true for anything but `live`, so the warning chip stays on while any figure on
screen could be invented. A disabled account is not read from and does not colour the answer.
`live_since` is the earliest moment any account went live — the window a leftover anywhere in
the mirror could predate. A new `connections` key carries each account's own state, so the
Integration Center and `odoo:data-source` can name which account made the answer what it is;
the existing four keys are unchanged, and the web and Flutter clients read only the
`demo_mode` boolean, which is now correctly true in the mixed case.

## 10. What each server is, and what this platform has actually tested

V3 §10 asks for a version-aware architecture and, in the same breath, says: **"Do not claim
support for an untested version."** Those pull in opposite directions unless the platform is
explicit about which versions it has been tested against, so that is what
`App\Domain\Odoo\ServerIdentity` is.

```php
public const VERIFIED = ['json2' => ['19.0']];
```

One series, and the reason is concrete. JSON-2 is the only transport this codebase has, and
Odoo introduced the `/json/2/<model>/<method>` endpoint in 19. On 18 or earlier it does not
exist, so pointing a connection at an Odoo 16 server and switching to live 404s on every
single read — after a connection test that looked fine, with the owner left to guess. A series
goes into `VERIFIED` when a test in this repository exercises it, not when it is believed to
work; adding one without that test is the claim §10 forbids.

`support()` has four answers, and the third is the one that matters:

| answer | meaning |
|---|---|
| `verified` | a test here exercises this transport against this series |
| `unverified` | the server answered, and nothing here has been tested against it |
| `unknown` | the probe could not read a version — **not** the same as unverified |
| `demo` | the demo fixtures, which are not a server |

`unknown` is kept apart from `unverified` deliberately. The version probe reads
`ir.module.module`, which Odoo's own ACLs restrict to the system group, so a correctly minimal
read-only integration user is *refused* — that is the expected state for a properly configured
installation, not a fault. Folding it into `unverified` would stop every correctly configured
connection from ever going live.

Switching a connection to the live provider on an `unverified` series is **stated before it
happens**: a 422 naming the series, in English and Arabic, with the acknowledgement field to
send. It is not refused. The owner may know something the registry does not, and it is their
server; what the platform must not do is go ahead silently and then claim the version works.
The acknowledgement and the series are both written to the audit trail, so "we went live on a
version nothing had been tested against" is answerable later from the record.

The support question is asked about the transport being switched **to**, not the one the
connection is on. Asked of the current transport while a connection is still on the demo
fixtures, the answer is always `demo` and the gate never fires — which is how the test caught
it.

### Declared, not detected

`hosting_type` and `edition` are **declared by the owner**, and the response labels them so:

```json
"server": { "hosting_type": "self_hosted", "edition": "community", "declared": ["hosting_type", "edition"] }
```

Odoo does not reliably tell a read-only integration user either one — the model that would
answer the edition question is the same `ir.module.module` the version probe is refused on. So
they are labels for the owner's benefit, and nothing in the platform relies on them. What it
relies on is the capability probe, which asks the server itself, model by model. That is §10's
own instruction: "Do not assume an edition or hosting choice determines actual installed
modules."

`ServerIdentity::suggestHosting()` reads `.odoo.sh` and `.odoo.com` out of a base URL as a
**prefill** for §11's step 3, never written to the column by the server: an Odoo.sh production
branch answers on `.odoo.com` like any other, and a custom domain may be Odoo Online behind a
CNAME. A hostname that says neither returns null rather than a guess.

---

## 11. §9's per-connection fields: what exists

V3 §9 lists twenty things each connection must have independently. Against the schema as it
stands:

| § 9 field | state | where |
|---|---|---|
| connection name | ✅ | `odoo_connections.name`, unique on add |
| base URL | ✅ | `base_url`, re-checked by `HostGuard` on add and on change |
| optional database name | ✅ | `database_name`, sent as `X-Odoo-Database` only when set |
| encrypted credentials | ✅ | `api_key_encrypted`, never serialised; `api_key_last_four` only |
| credential expiry information | ✅ | `api_key_created_at`, `api_key_expires_at`, `api_key_reminder_sent_at`, `odoo:key-reminders` |
| capabilities | ✅ | `odoo_capabilities`, unique per `(connection, model)` |
| health status | ✅ | `health_state`, `last_health_check_at`, `consecutive_failures`, `circuit_state`, `circuit_opened_at`, `last_error` |
| error history | ✅ | `sync_errors`, per connection, with an acknowledge endpoint |
| rate limits | ◐ | `timeout_seconds`, `max_retries`, `page_size` per connection, and `max_concurrency` now limits how many sync jobs may work on one account at once (§13 below) — it limited nothing before. Still no requests-per-interval budget. |
| synchronization schedules | ✅ | per-step checkpoints per connection; `min_sync_interval_seconds` on the account as a floor; `sync_checkpoints.interval_seconds` per step, which finally has a writer (§13 below) |
| historical coverage | ◐ | `initial_sync_completed_at` and per-step checkpoints; no per-company coverage window |
| data quality status | ◐ | `sync_completeness_checks` per connection and company; not summarised per connection |
| detected version | ✅ | `server_series`, `server_major`, `server_detected_at`, recorded by the connection test; `ServerIdentity::support()` says whether anything here has been tested against it |
| API transport | ◐ | `provider` is `mock` or `json2` only, and `ServerIdentity::VERIFIED` is keyed by it. No XML-RPC or JSON-RPC adapter (§10). |
| selected companies | ◐ | `companies.is_selected` — the owner chooses which companies Premier shows, and nothing in the sync path writes that column (§12 below). What is *read from Odoo* is still every company the account has; the choice applies after the read, not to it. |
| source identity | ✅ | `source_identity`, a name for the source itself, so two connections pointing at one database can record that they are the same source |
| hosting type | ◐ | `hosting_type`, **declared** by the owner and labelled as declared; `suggestHosting()` prefills from the hostname where it can |
| edition | ◐ | `edition`, **declared**; Odoo will not tell a minimal read-only user, and §10 says not to rely on it anyway |
| authentication configuration | ❌ | API key only; no choice of scheme |
| company mappings | ❌ | no mapping layer between two accounts' companies |

Operations §9 asks for: **adding** ✅, **editing** ✅, **testing** ✅, **disabling** ✅,
**rotating credentials** ✅ (`PUT /key`, which invalidates the previous verification and
re-probes capabilities), **deleting without silently deleting data** ✅, **a separate explicit
retention or deletion workflow with safeguards** ✅.

## 12. Which companies Premier shows

§9 lists "selected companies" among the things a connection carries, and §11's step 8 is
"select the companies to import". An owner with twelve companies in Odoo and three that matter
had no way to say so: every company the sync found was mirrored, scoped, offered in every
picker and folded into every combined total.

The obvious column for it was already taken. `companies.is_active` is **Odoo's** answer, not
the owner's: `CompanyMapper` writes it from `res.company.active` on every run. Anything the
owner set there would survive until the next sync and then be overwritten, at whatever hour
the scheduler happened to run, with nothing to say it had happened. So the choice is a column
of its own, `is_selected`, that no mapper and no sync step writes. The first test in
`CompanySelectionTest` is precisely that: sync, deselect, sync again, and assert the company
is still deselected while `is_active` still reads whatever Odoo last said.

**Where it takes effect.** One place — `CompanyContext::allowedIdsFor()`, and the same filter
in `ScopeSelection`. Everything downstream reads the resolved scope and nothing else: every
scoped query, every export, every AI tool, every cache fingerprint. Filtering in the UI
instead would be the frontend filter §58 forbids as a boundary, and would leave the AI and the
exports still answering about a company the owner had removed. A deselected company is gone
from the owner's scope and from a staff member's, *including* a staff member who holds an
explicit grant to it — a grant does not outrank the owner's choice — and asking for it by id
intersects with nothing, which fails closed rather than falling back.

**What it does not do.** It deletes nothing. A deselected company's mirrored rows stay where
they are, keeping the `(odoo_connection_id, odoo_id)` provenance §13 requires, which is also
why reselecting it needs no re-import. Deleting is the Integration Center's retention
workflow (§8 above) and only that.

**What it refuses.** Deselecting the last selected company, with a 422 and
`last_selected_company`. An empty scope fails closed everywhere, so the alternative is a blank
dashboard with nothing on screen to explain it.

A selection change bumps `KpiCacheVersion`, because a combined total computed over the old set
of companies must not keep being served, and writes `admin.company_selected` or
`admin.company_deselected` to the audit log.

Step 8 of §11 asks for this choice to be made *during setup*, before the first import, so that
the reads themselves are narrowed. That is not built: the sync still reads every company the
account has. The choice is offered after the first sync, in Administration → Companies, and it
governs what Premier shows rather than what Premier fetches.

## 13. Three controls that governed nothing

V3 §14 asks for "per-connection scheduling, queue isolation, and rate controls", and for one
failed connection not to stop the others. The failure case was fixed when the scheduler learned
to fan out (§3 above). The other three were each present on the administration screen and
absent underneath.

### One worker for every account

Every sync job went to the literal queue `sync`. `config/horizon.php` ran that queue with
`maxProcesses: 1`, and the comment there said exactly why: synchronisation is a chain whose
steps depend on one another, and a single Odoo account should not be hit by several workers at
once. Both halves of that are true. The conclusion stopped being true the moment a second
account was connected.

The numbers, read from the code rather than estimated: `MapperRegistry::keys()` returns **29**
steps; a cycle dispatches them as one `Bus::chain`; `SyncOdooStep::$timeout` is **1800**
seconds. One worker therefore means the second account's cycle waits behind up to fourteen
hours of the first account's chain, while its own `sale.order` checkpoint asks to be read every
**60** seconds. Nothing reported the wait. The cycle had been queued, so the Integration Center
said queued; the account's figures went stale on the dashboard, and the only explanation
available anywhere was the staleness badge.

`App\Domain\Sync\SyncLane` gives each account a lane — `sync`, `sync-2`, `sync-3`, `sync-4` —
and `supervisor-sync` reads all four with `balance: auto`, so an idle lane lends its process to
a busy one. What kept one account's steps in order was never the single process; it was
`Bus::chain`, which still does it, inside each lane.

The invariant this rests on is that **a lane must be a queue a worker reads**. A job on a queue
no supervisor is listening to neither runs nor fails — it waits, reported as queued, forever.
`Tests\Architecture\SyncLaneTest` ties the two lists together, and `SyncLane::for()` refuses to
return a lane that is not in Horizon's list, so a hand-edited column cannot strand a job either.

Lanes are assigned, not typed: the owner should not have to know what a queue is, and a
free-text queue name is the one mistake that makes work disappear silently. An account added
through the Integration Center is given the emptiest lane. An owner with more accounts than
lanes has two on one, and `shares_lane` in the connection payload says so rather than leaving
them to wonder why one account is always behind.

### A schedule column nothing could write

`sync_checkpoints.interval_seconds` has existed since the first migration, labelled "adaptive
override". `SyncCheckpoint::intervalSeconds()` reads it, `odoo:sync-status` prints it, and
**nothing in the codebase has ever written it**. Per-connection scheduling, in the sense §14
asks for, did not exist; the only way to have any was to edit the database by hand.

There are now two ways to say it, and they are different kinds of statement:

- `PUT /api/v1/admin/sync/cadence` sets or clears one step's interval on one account — the most
  specific statement there is, so it wins outright.
- `min_sync_interval_seconds` on the account is a **floor**: never read this account more often
  than this. A floor rather than a replacement, because the per-model intervals run from 60
  seconds for `sale.order` to 600 for product data, and collapsing them into one number would
  either slow the hot models to the speed of the slow ones or poll all 29 at the speed of the
  fastest. A floor leaves the relative cadence alone and only says how often the account may be
  read at all.

Both are reported back. The sync status page now carries `interval_override_seconds` and
`interval_source` — `override`, `connection_floor` or `model` — beside the effective number,
because an owner asking why a model is still only read every ten minutes deserves an answer
rather than a figure. The lower bound on both is 60 seconds, the tightest per-model interval
there is: below it the platform would spend the owner's API budget asking Odoo for the same
window and being told the same rows.

### A rate control that rated nothing

`odoo_connections.max_concurrency` was validated at 1–8, stored, and displayed under
`transport` beside `timeout_seconds` and `page_size`, which is how it reads: an HTTP setting.
The reader has no parallelism of any kind. `SyncRunner::paginate()` walks offsets in a serial
`while` loop, one request at a time. There is no `Http::pool`, no async, nothing. For as long as
that field has existed it has governed nothing, while reading on the administration screen as a
promise about how hard Premier leans on the owner's server.

Building parallel page fetching to justify the field would be the wrong way round, and §14 asks
for rate *controls*, not for more requests per second against a server the owner pays for. So
the field now limits what can be limited and what §14 actually asks for: how many sync jobs may
work on one account at once. It is reported as `sync.max_parallel_jobs`, under its own name,
with `parallel_jobs_running` beside it.

In the ordinary course that limit is already met: a chain is serial and each account has a lane.
The gate covers the case the chain does not — an administrator running a targeted sync while
the scheduled cycle is mid-flight — and the case of two accounts sharing a lane.

**A job that cannot get a slot is skipped, not failed and not re-queued.** Every sync job sets
`tries = 1`, because `SyncRunner` records its own failure state and a blind queue retry would
re-read the same window. Releasing the job back would bring it round as attempt two and be
dropped as max-attempts-exceeded — "the account is busy" reported to the owner as "the step
failed". The scheduler comes round again on the step's own interval, which is the right retry
and already existed.

Only `SyncOdooStep` takes a slot. A capability refresh (`fields_get` over about fifteen models)
and a completeness check (`search_count` per step) are short and bounded, and gating them would
risk leaving a `SyncRun` recorded as in progress that never finishes, for a guard that would
essentially never fire. The job that pages through tens of thousands of records is the one the
slots are for.

## 14. Which host each account may reach

§12 asks for "explicit approval of custom hosts" among the protections a custom Odoo domain has
to come with. Every other clause on that list was already enforced by `HostGuard`, before any
connection and again on every request: HTTPS only, the port, the allowlist, the resolved
address, with the DNS lookup repeated at request time so a host repointed into the private range
after it was saved is still refused, plus the cloud-metadata and private-range blocks. The
approval was the clause with nothing behind it.

What was missing is a record that **a person approved this host for this account**. The
allowlist is shared by every connection on the platform: `ODOO_ALLOWED_HOSTS` on the server, and
the hosts an owner authorises on the Odoo accounts page, each with the ports it may be reached on
besides those of `ODOO_ALLOWED_PORTS`. A host added for a second account is reachable by every
connection from that moment, including one whose API key belongs to a different company. Nothing
recorded for which account it was meant.

`odoo_host_approvals` is that record: one row per host per account, with who approved it, when,
and why in the owner's own words. `HostApprovals::assertApproved()` runs in `OdooClient`
immediately after `HostGuard::assertSafe()`, on every request.

**It can only narrow.** The guard runs first and is unchanged. An approval adds nothing to any
allowlist, so approving a host the deployment does not permit leaves it exactly as unreachable
as it was — two keys, two locks. Approving a host for one account does not approve it for
another, even when both point at the same server. The test for this approves a host the
allowlist does not contain and then watches the request still be refused.

Three further properties worth stating, because each is a way the record could have been useless:

- **The check is per request, not per save.** A revocation stops a synchronisation that is
  already running, at its next request. One that only took effect the next time something was
  saved would not be a revocation.
- **Only the host the connection currently names can be approved.** An endpoint that approved
  whatever host it was handed would be a way to authorise a destination in advance and point a
  connection at it afterwards, which is the shape of the attack the approval exists to stop. To
  approve a different host, change the base URL first — which runs the guard — and approve what
  it then points at. Repointing a connection does not carry its approval along.
- **Nothing leaves the process before the check.** An unapproved destination never receives the
  API key, not once; the test asserts on `Http::assertNothingSent()` rather than on the response.

### Grandfathered, not approved

Enforcing this on a mirror that is already synchronising would stop the owner's live connection
at the next cycle, which is the one thing this work may not do. So the migration wrote a row for
every connection that already existed, naming the host it was already using, marked
`grandfathered`. The guard honours it, so nothing stopped; the Integration Center reports it as
what it is — "recorded when approval records were introduced, from the host the connection was
already using. Nobody has approved it" — in English and Arabic, with `approved_by_a_person`
false beside it.

Writing it as an approval with a null approver would have been simpler and would have read
correctly on every screen. It would also have been a false entry in a security record, which is
a worse thing to carry than an awkward label.

### Where it sits in the retention inventory

A host approval is keyed by `odoo_connection_id` like everything else, and
`ConnectionRetentionTest` compares that list against the live schema, so the new table could not
quietly escape it. It is deliberately **not** part of the mirror, though: it is a security record
about where an account may connect, not a row of the owner's business. Counting it there would
make an account that had been added and approved and had synchronised nothing report that it
held data and refuse to be removed until the owner "purged" a single approval row — and the
inventory exists precisely so that the keep-or-delete decision is made with accurate numbers. It
is reported under `connection_records`, and it is still purged with the account, so no row is
left behind saying that a connection which no longer exists may reach a host.

## 15. §10–§14: what is not built

Stated plainly so the tracker does not have to claim otherwise.

Against Milestone 2 as §51 defines it — "connection manager, version-aware adapters,
authentication compatibility, company selection, capability discovery, multi-connection
synchronization, custom domain security" — the connection manager, company selection,
capability discovery, multi-connection synchronisation and custom domain security are built and
tested here. Version *awareness* is built and the adapters are not, for the reason below.
Authentication compatibility is API key only because that is what the transport accepts.

- **§10 version-aware adapters** — the *awareness* is built (§10 above): the series is
  detected, recorded, and compared against a registry of what has actually been tested, and
  going live on anything else is stated in both languages first. The **adapters** are not:
  one transport exists, JSON-2 for Odoo 19. There is no XML-RPC or JSON-RPC transport for 14
  to 18, and writing one here would mean shipping a transport no test in this repository can
  exercise — which is itself the claim §10 forbids. `ProviderFactory::for()` is the seam where
  that choice belongs, and it is why the factory is a class rather than a closure.
- **§11 setup wizard** — not built as a *flow*. Twelve of its thirteen steps now exist as
  endpoints, and step 8 (choosing which companies Premier shows) exists as of §12 above, though
  after the first sync rather than before it, so the reads themselves are not narrowed. Step 10,
  each company's business profile, has nothing behind it and belongs to M3 rather than here.
  What is missing is the guided sequence itself: the owner does the steps in the right order
  because the Integration Center's `next_steps` tells them to, not because a wizard holds them
  to it.
- **§9's two remaining fields.** *Authentication configuration* is API key only, which is what
  JSON-2 accepts; there is no choice of scheme to offer and none is offered. *Company mappings* —
  a declared "these two companies in two Odoo databases are one real business" — does not exist.
  Its absence is the safe state rather than a gap to work around: §13 and §58 both forbid
  merging records on overlapping Odoo ids, and with no mapping layer nothing merges. Combining
  two companies across two accounts in a report is already possible and already gated, by
  `reports.view_combined` and an explicit selection, exactly as combining two companies within
  one account is. A mapping would add the claim of identity, not the ability.
- **§12 custom domains** — now built; see §14 below. `HostGuard` enforces HTTPS, the port, the
  allowlist, DNS re-resolution at request time and the cloud-metadata and private-range blocks,
  it runs on add as well as on change, and each account now carries an explicit record of the
  host it was approved for. What remains of §12 is a controlled internal connector for a
  privately hosted instance, which is a deployment question rather than a code one.
- **§13 canonical model** — largely already true: 27 mirror tables carry
  `(odoo_connection_id, odoo_id)`, every metric declares the models and fields it needs, and a
  missing field produces a named unavailable reason rather than a figure. No change was needed
  for M2.
- **§14 per-connection queue isolation** — now built; see §13 below. What remains of §14 is a
  requests-per-interval budget per account, and driving historical backfill and
  company-specific synchronisation from the Integration Center rather than the command line.

## 16. What was tested, and against what

| Claim | How it was checked |
|---|---|
| a sync reads the account it was queued for | `ConnectionRoutingTest`, two Odoo databases, asking for the second |
| two accounts' records of the same Odoo id stay two records | same file; fails without the fix, with Alpha's name in both rows |
| a capability probe records the account it asked | same file; one account refuses `purchase.order`, the other does not |
| a completeness check counts the account it asked | same file; five customers against two |
| a connection test tests the connection named in the URL | same file, through the HTTP endpoint |
| one account's open circuit does not stop another | same file — **passed before the fix too**, and says so |
| every connected account is queued | `MultiConnectionScheduleTest`, with `Bus::fake()` |
| a disabled account is skipped and the rest still run | same file |
| two accounts' cycles are separate jobs | same file, comparing `uniqueId()` |
| the default account is stable across calls | same file |
| a command refuses to guess, and a single-connection install is not asked | same file, five cases |
| the retention table list matches the live schema | `ConnectionRetentionTest`, against `information_schema` |
| a connection holding data refuses to be deleted | same file, instance and collection paths |
| the inventory separates the mirror from the owner's own work | same file |
| purging one account leaves the other untouched | same file |
| the API key is never listed | same file, asserting on the raw response body |
| an added account starts disabled, on demo data, with no key | same file |
| an added account passes the SSRF host guard | same file, with `169.254.169.254` |
| a wrong name or password stops a destructive step | same file |
| a live account must be disabled before its data is purged | same file |
| an account can be administered while none is active | same file — the route-binding regression |
| a demo account beside a live one reads as mixed | `DataSourceBadgeTest`; fails without the fold, in both orders |
| a disabled account does not colour the badge | same file |
| each account is described in its own right | same file |
| the report names each account and the folded answer | same file, through `odoo:data-source` |
| the series is read from every shape Odoo reports it in | `ServerIdentityTest`, nine cases including two that must stay null |
| a refused version probe reads as unknown, not unverified | same file |
| a probe that answered nothing overwrites nothing | same file, with a 403 on `ir.module.module` |
| going live on an unverified series is stated first, in both languages | same file |
| the owner may go ahead once they have said so | same file |
| a verified or unknown series needs no second acknowledgement | same file, two cases |
| hosting and edition come back labelled as declared | same file |
| a sync does not undo the owner's company choice | `CompanySelectionTest`; fails when the mapper is made to write `is_selected`, which is how `is_active` already behaves |
| a deselected company leaves the owner's scope | same file |
| a deselected company leaves a granted staff member's scope too | same file |
| asking for a deselected company by id yields an empty scope | same file |
| the last selected company cannot be removed | same file, asserting the 422 |
| a selection change is audited and drops the cached totals | same file |
| deselecting deletes nothing | same file, counting rows unscoped |
| two accounts are not given the same lane | `SyncIsolationTest` |
| every job of a cycle runs on its account's lane, chained steps included | same file, with `Bus::fake()` |
| a lane no worker reads falls back to one that is read | same file, with a hand-edited column |
| every lane `SyncLane` can assign is a queue Horizon reads | `SyncLaneTest`; adding a fifth lane fails three of its four cases |
| an account added through the Integration Center gets its own lane | `SyncIsolationTest`, through the endpoint |
| two accounts on one lane is reported, not hidden | same file |
| an account's floor slows every model and speeds none up | same file, hot model and slow model together |
| one account's cadence is not another's | same file |
| the per-step override outranks the floor | same file |
| the cadence override can be written, cleared, and is audited | same file, through the endpoint |
| the status page says which of the three set each interval | same file |
| a cadence below the tightest per-model interval is refused | same file |
| a second job on a busy account is skipped, not failed | same file, holding the only slot |
| a slot is given back when the step finishes | same file |
| one account's slots are not another's | same file |
| the slot count is clamped to the range the endpoint validates | same file, five values |
| an unapproved host is refused although the allowlist permits it | `HostApprovalTest` |
| nothing is sent to an unapproved host, not even once | same file, on `Http::assertNothingSent()` |
| approving a host adds it to no allowlist | same file: approved, still refused |
| one account's approval is not another's on the same host | same file |
| repointing a connection leaves the new host unapproved | same file |
| a revocation stops the next request, not the next save | same file, with the provider already built |
| a grandfathered row keeps a live account running and says nobody approved it | same file, both languages |
| re-approving a revoked host revives one record rather than writing a second | same file |
| only the host the connection names can be approved | same file, through the endpoint |
| a host the deployment refuses cannot be approved either | same file, with `169.254.169.254` |
| revoking leaves the connection enabled and its data alone | same file |
| an added account is told to approve its host first | same file |
| the approval is not counted as business data, and is still purged | same file, against the inventory |

**Not tested, and why:**

- Against a real Odoo server of any version, 19 included. §53 forbids connecting to the
  owner's installations from here without authorisation, and no sanitised fixture of a second
  account exists. `ServerIdentity::VERIFIED` names 19.0 on the strength of
  `Odoo19SyncCompatibilityTest`, which exercises the JSON-2 protocol against a faked HTTP
  transport shaped from Odoo's published API — not against Odoo itself. Every test above uses in-process doubles — `TableOdooProvider` holds tables and
  evaluates the domains the engine sends; it is the shape of the protocol, not anyone's data.
- Two accounts synchronising at the same time under a real queue worker. The tests run jobs
  synchronously. What is proved is that their unique keys differ and their state is separate,
  not that Horizon schedules them well.
- The cascade itself. No test deletes a connection that holds data and then checks what
  survived, because the guard makes that unreachable — which is the property being asserted.
