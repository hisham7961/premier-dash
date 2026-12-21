# Odoo integration audit

Executive Review Board · odoo role · 2026-12-13 · branch `claude/affectionate-cray-1vk336`
at `4550a35`.

Target environment, as the owner stated it: `https://your-company.odoo.example`, Odoo 19.0+e
Enterprise, Odoo Online, two companies.

---

## The limit on everything below

**This integration has never connected to the owner's Odoo.** Not once. The brief forbids it
until the owner generates a key and authorises the first connection, and that has not
happened.

So every "verified" in this report means: verified against a mock provider serving a generated
fixture set that mimics Odoo's record shapes. That is a real test of the *code*. It is not a
test of the *integration*, because the thing on the other end has never been the thing this
product is for.

What that cannot catch, by construction:

- A field that exists in this codebase's model registry and not in the owner's database
- A field the owner's database has that this product should be reading and is not
- Odoo Online behaviour that differs from the documented API
- Rate limits, timeouts, or payload-size limits of the real endpoint
- Whether the owner's two companies are shaped the way the fixtures assume
- Whether the subscription plan even includes External API access (**OWN-01**)

The first live connection will find things. It should be expected to.

---

## 1. The transport: JSON-2, not XML-RPC

The brief: *"Must use the official Odoo 19 JSON-2 External API (`POST /json/2/{model}/{method}`,
`Authorization: Bearer API_KEY`, `X-Odoo-Database` when required). Do not use deprecated
XML-RPC or legacy JSON-RPC."*

`app/Domain/Odoo/Providers/Json2OdooProvider.php` speaks JSON-2. There is no XML-RPC client in
the codebase and no `xmlrpc` extension dependency in `composer.json`.

The provider interface is `app/Domain/Odoo/Contracts/OdooProvider`, and
`the_provider_interface_offers_no_write_method` asserts the interface itself has no write
method — so a future provider cannot quietly add one and satisfy the contract.

Two providers implement it:

| Provider | Used by | Network |
|---|---|---|
| `Json2OdooProvider` | production, once authorised | HTTPS to the configured host |
| `MockOdooProvider` | every test, and demo mode | none |

`the_test_environment_is_wired_to_the_mock_provider` asserts the test suite cannot reach a real
host by accident — the single most important guard in a repository whose brief says *do not
connect yet*.

---

## 2. The read-only guarantee

Four layers. The brief demands enforcement *"in both application code and the dedicated Odoo
integration user's actual access rights"*, and is explicit that *"API keys are not inherently
read-only"*.

### Layer 1 — the method allowlist

`app/Domain/Odoo/MethodAllowlist.php`. Seventeen methods, listed explicitly:

`search` · `search_read` · `search_count` · `read` · `read_group` · `fields_get` ·
`name_search` · `web_search_read` · `web_read_group` · `search_fetch` · `has_access` ·
`check_access` · `check_access_rights` · `get_views` · `has_group`

The file's own comment states the design rule and it is the right one: *"no pattern matching,
no 'starts with get_', no escape hatch and no configuration override. Adding a method to
READ_ONLY is a reviewable, auditable change."*

A separate `KNOWN_MUTATING` list names 40+ methods explicitly — `create`, `write`, `unlink`,
`action_post`, `action_register_payment`, `button_confirm`, `reconcile`, `web_save`,
`import_data` and the rest — so an attempt produces a precise, loud error instead of a generic
refusal, and so layer 3 has a vocabulary to scan for.

| Test | The claim |
|---|---|
| `a_mutating_method_is_refused_before_any_request_is_made` | refused before the socket opens |
| `an_unrecognised_method_is_refused_rather_than_assumed_harmless` | **the default is no** |
| `every_permitted_method_is_one_that_only_reads` | the list itself is audited by the suite |
| `a_read_method_passes` | it is not simply refusing everything |

### Layer 2 — the model registry

`app/Domain/Odoo/ModelRegistry.php`. Only registered models are reachable, with only their
registered fields.

- `a_model_the_registry_does_not_name_is_refused_by_the_transport`
- `the_registry_check_runs_before_the_network_does`

### Layer 3 — the body scan

`MethodAllowlist::scanBody()`. Layer 1 checks the method on the envelope; this checks what the
body would make Odoo *do*, at any depth.

| Test | The claim |
|---|---|
| `a_mutating_method_smuggled_into_the_request_body_is_caught` | the attack it exists for |
| `a_nested_method_is_caught_however_deep_it_is` | depth is not an escape |
| `a_filter_on_a_value_that_happens_to_match_a_method_name_is_not_a_false_positive` | **the test that keeps it usable** — a customer named "Write" must not break the integration |
| `an_ordinary_request_body_passes_the_scan` | |

### Layer 4 — ask Odoo itself

The provider asks Odoo whether the integration user may write, and refuses to proceed if the
answer is yes.

### ODO-01 (P0, fixed · `3d85a51`) — layer 4 called a method Odoo deleted in 18.0

It called `check_access_rights`. Odoo 18.0 replaced `check_access_rights` and
`check_access_rule` with `has_access`, `check_access` and `_filtered_access`. Against a 19.0
database the call would have raised — and the failure path treated a raise as "could not
determine" rather than "refuse".

The outermost proof that this integration cannot write to the owner's live Odoo was not a
proof, and it would have failed **open** on the first live connection. That is the exact shape
the brief warned about.

Now: `has_access` first (what 19 exposes, returns a boolean), `check_access` as a fallback
(returns nothing and raises instead, so the absence of a raise is the answer), and
`check_access_rights` kept listed only so a pre-18 database still answers. **An indeterminate
answer refuses.**

`php artisan odoo:verify-readonly` runs all four layers against a connection as an operator
command, so the owner can re-prove it after any change.

### SSRF — the fifth guard

`app/Domain/Odoo/Support/HostGuard.php`. The base URL is owner-configurable from the admin
panel, which makes it untrusted input. Before any connection: HTTPS only, default port only
unless whitelisted, host on the allowlist, and the **resolved IP** not private, loopback,
link-local or reserved. The DNS check re-runs at request time, not only at save time, so DNS
rebinding is refused too.

- `the_cloud_metadata_address_is_refused` — 169.254.169.254, the classic
- `plain_http_is_refused`
- `a_url_with_embedded_credentials_is_refused`
- `a_host_outside_the_allowlist_is_refused`
- `the_configured_odoo_host_is_allowed`

### Credentials

`the_redactor_removes_credentials_from_anything_logged`. The key is stored
`Crypt::encryptString`, hidden from serialisation, and redacted from logs. It is never sent to
the browser, the app, a fixture or an API response.

---

## 3. The sync engine

`app/Domain/Sync/SyncRunner.php`. Four modes: `initial`, `incremental`, `backfill`,
`reconcile`.

`tests/Feature/Sync/SyncEngineTest.php` — 17 tests. The five added in this cycle are the ones
worth reading.

### ODO-04 (P1, fixed · `bd0c138`) — offset paging could skip a record

The sync paged with `offset`/`limit` over a result set ordered by `write_date`. A record edited
in Odoo between page 1 and page 2 moves within that ordering. In **incremental** mode — where
the upper bound is the run's start — a record edited during the run leaves the result set
entirely, and takes the record behind it out of reach.

The repro is the part that matters. `SyncEngineTest` drives a `LiveTableProvider` that holds
real rows, evaluates Odoo prefix domains (`|`, `&`, leaves), sorts by `(write_date, id)`,
applies offset and limit, and exposes a hook to edit a record after the first page. **With
keyset paging disabled, the test reports: "company 3 (Charlie) was skipped while paging."**
That was verified by temporarily reverting the fix, not by assertion alone — the first version
of the test passed either way, because a record moving *forward* in the sort loses nothing.

A silently missing record is the worst failure a mirror can have. Not a wrong total that looks
wrong — a wrong total that looks right.

Fixed with keyset paging on `(write_date, id)` wherever both fields are selected:

```
['|', ['write_date', '>', W], '&', ['write_date', '=', W], ['id', '>', I]]
```

| Test | The claim |
|---|---|
| `a_record_edited_while_the_run_is_paging_is_not_skipped` | the defect |
| `records_are_ordered_by_write_date_and_id_together` | the ordering the cursor depends on |
| `an_incremental_window_closes_at_the_moment_the_run_began` | the closed upper bound |
| `the_checkpoint_lands_on_the_runs_start_not_its_end` | the checkpoint cannot skip the run's own duration |
| `the_next_window_reaches_back_before_the_previous_run_began` | a deliberate overlap, so nothing falls between two runs |

### ODO-05 (P1, fixed · `bd0c138`) — a record deleted in Odoo stayed for ever

An incremental sync keyed on `write_date` never hears about a deletion: the record simply stops
appearing. A cancelled sales order *deleted* rather than cancelled stayed in the owner's
pipeline indefinitely.

A full pass in `reconcile` mode now collects the ids Odoo returned and marks the rest
`removed_at`, behind `App\Models\Concerns\MirrorsOdoo` — a trait whose global scope hides them
from every read, applied to 16 models. A record that comes back is un-marked.

The safety property is the important one. **A reconciliation pass that returns nothing marks
nothing**, and logs `sync.reconcile_returned_nothing`. Without that, one Odoo outage during a
reconcile pass would empty the entire mirror and the dashboard would read zero everywhere.

| Test | The claim |
|---|---|
| `reconciliation_marks_what_odoo_no_longer_has` | the feature |
| `a_reconciliation_that_reads_nothing_marks_nothing` | **the safety property** |
| `an_incremental_run_never_marks_anything_removed` | only a full pass may conclude absence |

`sync_jobs` now records `records_removed` and `records_restored`, so the admin panel shows
what a reconcile pass concluded.

### ODO-02 (P1, fixed · `3758af9`) — the checkpoint key was not unique

The sync checkpoint was not unique per model **and** company, so two steps could overwrite each
other's watermark. `a_step_cannot_end_up_with_two_watermarks` and
`one_schedule_does_not_move_another_schedules_watermark`.

### Company-dependent fields

`a_company_dependent_field_is_read_in_one_company_at_a_time`. Odoo's company-dependent fields
(product cost is the one that matters here) return the value for whichever company is in
context. Reading them company by company is the only way to get both. The fix at `3d85a51`
added `product_company_costs` for exactly this.

### Failure behaviour

| Test | The claim |
|---|---|
| `a_permission_failure_leaves_the_checkpoint_where_it_was` | a failed run does not advance the watermark past data it never read |
| `a_failure_is_recorded_with_its_reason_rather_than_swallowed` | |
| `an_unavailable_model_is_skipped_rather_than_failed` | a model the subscription does not include does not stop the whole sync |
| `a_record_the_mapper_cannot_use_is_skipped_not_written_half_empty` | **a half-written row is worse than a missing one** |
| `reading_the_same_record_twice_updates_it_rather_than_duplicating_it` | idempotence |

### The circuit breaker

`app/Domain/Odoo/CircuitBreaker.php` — closed, open, half-open, with state in Redis so every
worker and web process shares one view. Bound in `OdooServiceProvider` and injected into
`OdooClient`. A cycle-1 review recorded this as missing; it is not, and that finding is
withdrawn in `REMEDIATION_TRACKER.md`.

---

## 4. Currency rates

### ODO-08 (P1, fixed · `2ce8990`, `bd0c138`)

`res.currency.rate` exposes three fields that are not interchangeable:

| Field | Means |
|---|---|
| `rate` | the rate against the *base* currency of the rate's own company context |
| `company_rate` | the rate against the company's currency |
| `inverse_company_rate` | its reciprocal |

The mapper read whichever was present. The subtlety: for a row that names a company,
`company_rate` is that company's own rate and is right. For a **shared** row
(`company_id: false`) — and Odoo really does serve those — `company_rate` is the rate against
whichever company Odoo resolved while answering, which is not knowable from the row.

The first fix refused shared rows outright, which broke
`a_shared_exchange_rate_is_stored_once_however_often_it_is_synced` — and on reflection that
test was right and the fix was wrong: refusing shared rows loses every rate. The final
behaviour reads the shared row and **names** its base currency: the `currency_code` of the
lowest-`odoo_id` active company of that connection, recorded on the row rather than assumed to
be the reporting currency.

`tests/Unit/Money/CurrencyRateMapperTest.php` — 4 tests over the four shapes Odoo serves.

Also fixed in `2ce8990`: the upsert key, so a rate synced twice is stored once
(`a_shared_exchange_rate_is_stored_once_however_often_it_is_synced`).

---

## 5. API key lifecycle

Odoo 19 caps API key lifetime at three months. The brief asks for expiry reminders at 30, 14,
7 and 1 days, and says *"do not require elevated Odoo administrator permissions solely to
automate key rotation"* — so rotation is a reminder, not an automation.

| Piece | Where |
|---|---|
| Reminder schedule | `app/Console/Commands/OdooKeyReminders.php` |
| Key installation | `php artisan odoo:install-key` — entered at a **hidden prompt**, never as an argument, so it never reaches shell history or a process list. Takes `--expires=YYYY-MM-DD` and `--activate-json2`. |
| Connection test | `php artisan odoo:test-connection` |
| Read-only proof | `php artisan odoo:verify-readonly`, with `--mark` to record the passing result on the connection |
| Field discovery | `php artisan odoo:discover` — `fields_get` against the real database, to compare the registry with reality |
| Tests | `tests/Feature/Notifications/OdooKeyReminderTest.php` |

`odoo:discover` is the command to run first after the owner installs a key. It is the cheapest
way to find out which of this audit's assumptions about the owner's database are wrong.

---

## 6. ODO-03 (P3, fixed · `240bef2`) — the committed OpenAPI document pointed at localhost

`docs/openapi.json` declares `servers: [{ url: "http://localhost:8000" }]`. Everything else
about the document is sound — 67 paths, 82 operations, every operation with a response schema,
every path parameter documented, and `tests/Feature/OpenApiDocumentTest.php` keeping it in step
with the route table. The one field that says *where the API is* says the generator's machine.

---

## 7. The first live connection: what to do, in order

Every step is the owner's. Nothing here can be done from this container.

1. **OWN-01** — confirm the Odoo subscription includes External API access. If it does not,
   nothing below matters.
2. **OWN-02** — create a dedicated integration user. Not the owner's administrator account —
   the brief forbids that explicitly. Grant it read access to the models in
   `ModelRegistry`, and **no write access to anything**. This is what makes layer 4 a real
   check rather than a formality.
3. **OWN-03** — generate an API key for that user and install it with
   `php artisan odoo:install-key --expires=<the date Odoo gives> --activate-json2`. The key is
   typed at a hidden prompt. `--activate-json2` is what switches the connection off the mock
   provider; without it the product keeps serving demo data, which is the safe default.
4. `php artisan odoo:test-connection` — confirms reachability, the database name and the
   server version.
5. `php artisan odoo:verify-readonly` — proves all four layers against the real server. **If
   this does not pass, stop.**
6. `php artisan odoo:discover` — compare the field registry against the real database. Expect
   differences.
7. `php artisan odoo:sync --mode=initial --pages=2` — a smoke test, two pages per step.
8. `php artisan odoo:sync --mode=initial` — the first full read.
9. **OWN-04** — reconcile the headline figures against Odoo's own reports before anyone uses
   a number to decide anything.

Steps 5 and 9 are the two that must not be skipped. Step 5 is the only moment the read-only
guarantee becomes true rather than intended. Step 9 is the only moment the figures become
trustworthy rather than arithmetically correct.
