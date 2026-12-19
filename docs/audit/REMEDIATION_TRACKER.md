# Remediation tracker

Every finding this review raised, with what was done about it. Produced by the Executive
Review Board over two cycles, 2026-12-13, against branch `claude/affectionate-cray-1vk336`.

This is the spine of the audit. The domain reports — financial, Odoo, security, UI, database,
QA, DevOps — each explain their findings in depth; this file is the single place where every
finding's **status** lives, so there is one answer to "what is still open" rather than
thirteen.

---

## How to read it

**Severity**

| | Means | Response |
|---|---|---|
| **P0** | Wrong numbers shown as right, or a way in that should not exist | Fix before anyone relies on the figure |
| **P1** | A real defect with a real consequence, but bounded | Fix in this cycle |
| **P2** | Worth fixing; nothing is wrong today because of it | Fix when the area is next touched |
| **P3** | Polish, consistency, a nicety | Optional |
| **E** | Enhancement — not a defect, a thing that is not there | Owner's call |

**Status**

| | Means |
|---|---|
| **Fixed** | Corrected, with a regression test that fails on the old code, and a commit SHA |
| **Open** | Agreed as real, not yet corrected |
| **Accepted** | Real, and deliberately not corrected — the reason is given |
| **Blocked** | Cannot be done from here; needs a credential, a device, or the owner's authority |

**Who found it.** The agent definitions under `.claude/agents/` are review *roles* this
session worked through, one perspective at a time, and the name in the "Agent" column says
which role found the finding. They are not people. No human reviewer, external auditor or
third-party specialist took part in this review, and nothing in these documents should be
read as if one had.

---

## The count

| Severity | Fixed | Open | Accepted | Blocked | Withdrawn | Total |
|---|---|---|---|---|---|---|
| **P0** | 9 | 0 | 0 | 0 | 0 | **9** |
| **P1** | 36 | 0 | 1 | 0 | 0 | **37** |
| **P2** | 11 | 1 | 0 | 1 | 3 | **16** |
| **P3** | 5 | 1 | 3 | 0 | 3 | **12** |
| | **61** | **2** | **4** | **1** | **6** | **74** |

**Second pass, 2026-12-14.** Cycle 1 closed with sixteen findings open at P2 and P3. §4 of
the V2 brief required them to be re-checked and the actionable ones fixed rather than carried
forward, and eleven were: `SEC-03`, `SEC-04`, `SEC-06`, `SEC-07`, `SEC-09`, `ODO-03`,
`ARC-04`, `ARC-05`, `ARC-06`, `UI-12`, `MOB-03`, in commits `240bef2` and `b8df342`. Three —
`DB-11`, `DB-12`, `DB-13` — were **accepted** with the condition for reopening written down,
because all three are index decisions and no real query plan exists to make them against.
`REL-02` is **blocked** on `OWN-07`. `REL-01` is the one still open: its icon and its privacy
policy were built, and its store screenshots and signing keys cannot be produced from here.

Plus **8 owner-side prerequisites** (`OWN-01`…`OWN-08`) that nothing in this repository can
close. They are at the end of this file, and they are the reason the board decision is not
"go for production".

**Third pass, 2026-12-14.** Building the three §4 surfaces — payments, deliveries, warehouse
filtering — raised three findings of its own, which are in the P2/P3 list below rather than in
a report of their own: `FIN-05` (four mirror tables carry a converted-amount column nothing
writes), `UI-14` (in Arabic the status chip ran into the record number on every record list,
including three that predate this pass) and `UI-15` (a record table on a phone-width browser
scrolls its money column off-screen). The first two are fixed; `UI-15` is open and says why.

Nothing at P0 or P1 is open. Two findings are open at the lower severities: the half of
`REL-01` that needs a device and a key, and `UI-15`. Four findings were raised **and fixed while these reports were
being written** — `SEC-10` (spreadsheet formula injection), `GAP-04` (global search, found
while refreshing the compliance matrix), `UI-13` (two defects in that search box which its own
screenshots had cropped away) and `QA-01` (a test that fails for three hours a night, found by
running a command at the wrong time of day) — which is why three P2s appear in the fixed
column. Two of the fixed entries are bundles — `MOB-01` is the eleven
defects the phone screenshots showed, `MOB-02` the six the detail screens showed — and are
counted once each here and itemised in `MOBILE_UI_UX_AUDIT.md`.

**Withdrawn** means a cycle-1 review raised it and a re-check against the current code found
it was not true. **Six were withdrawn** — three about the Odoo client and the headers, three
about the notification engine — and all six are named, in the open-findings section and in
`QA_REPORT.md` §5, rather than deleted, so the arithmetic above can be audited.

That is the uncomfortable number in this table. Six findings were carried into this cycle on
the strength of an earlier review's summary, and none survived contact with the code. It is
the reason every citation in these reports was re-run rather than recalled.

---

## P0 — fixed

### SEC-01 · A deactivated account could still sign in

| | |
|---|---|
| **Agent** | security |
| **Severity** | P0 |
| **Status** | Fixed · `ef40597` |

**Evidence.** `LoginController::__invoke()` checked the password, the account lock and the
second factor, and never checked `users.is_active`. The column existed, the admin panel wrote
to it, and the login path did not read it. Sanctum's own token guard does not read it either,
so an existing token kept working after an account was deactivated.

**Repro (before the fix).** Deactivate a user in the admin panel, then sign in as them. You
are in.

**Impact.** Deactivation is the one control an owner reaches for when someone leaves or a
laptop goes missing. It did nothing. Every figure in this product — two companies' revenue,
receivables, margins and customer list — was readable by an account the owner believed was
switched off.

**Correction.** `login()` refuses an inactive account with the same generic failure as a bad
password (so the response does not disclose which accounts exist), and a middleware checks
`is_active` on every authenticated request, so a token minted before deactivation stops
working at the next request rather than at its expiry.

**Files.** `app/Http/Controllers/Api/V1/Auth/LoginController.php`,
`app/Http/Middleware/EnsureAccountActive.php`, `bootstrap/app.php`, `lang/en/auth.php`,
`lang/ar/auth.php`.

**Regression test.** `tests/Feature/Access/AuthorizationTest.php` —
`a_deactivated_account_cannot_sign_in` and `a_token_issued_before_deactivation_stops_working`.
Both fail on the pre-fix code. A third,
`an_unknown_email_and_a_wrong_password_fail_identically`, pins the response shape so the fix
cannot become an account-enumeration oracle.

**Verification.** `php artisan test --filter=AuthorizationTest` — passes.

---

### NTF-01 · Push notifications carried amounts and customer names

| | |
|---|---|
| **Agent** | security |
| **Severity** | P0 |
| **Status** | Fixed · `510f261` |

**Evidence.** The notification builder put the formatted amount and the partner name straight
into the push title and body: *"Invoice INV/2026/0042 for Al-Manar Trading is 31 days overdue
— KWD 12,480.500"*.

**Impact.** A push notification is displayed on a locked screen, is handled in plain text by
Apple's and Google's infrastructure, and is retained by both. The brief says the owner's
financial figures do not leave the backend. This was them leaving, to two third parties and to
anyone standing near the phone.

**Correction.** The payload carries a type, an entity reference and a count — never a money
value and never a partner name. The phone fetches the detail over the authenticated API when
the notification is opened. The push text names the *kind* of event and, at most, how many.

**Files.** `app/Domain/Notifications/NotificationTypes.php`,
`app/Domain/Notifications/Push/PushMessage.php`, `SECURITY.md`, `docs/NOTIFICATIONS.md`.

**Regression test.** `tests/Feature/Notifications/PushDeliveryTest.php` —
`the_push_never_repeats_what_the_in_app_notification_says`,
`the_push_carries_an_identifier_so_the_app_can_open_the_right_screen` and
`the_push_speaks_the_devices_own_language`.

**Verification.** `php artisan test --filter=PushDeliveryTest` — passes.

---

### NTF-02 · One new sync step silenced every alert

| | |
|---|---|
| **Agent** | qa |
| **Severity** | P0 |
| **Status** | Fixed · `b9d672c` |

**Evidence.** The alert engine refused to run while any sync checkpoint was incomplete, and
checkpoints were keyed per model. Adding a model — which a later phase did — created a
checkpoint that had never completed, and the engine went quiet. Silently: no error, no alert,
nothing in the log to say that alerting had stopped.

**Impact.** The alerting engine's whole purpose is to speak up when something is wrong. A
failure mode where it goes quiet and *looks healthy* is worse than one where it crashes.

**Correction.** The freshness gate is now per detector, over the models that detector actually
reads, and an incomplete checkpoint on an unrelated model no longer blocks it. A detector that
genuinely cannot run records why, and the reason is visible in the admin panel.

**Files.** `app/Domain/Notifications/NotificationEngine.php`,
`app/Domain/Sync/SyncRunner.php`, `app/Models/OdooConnection.php`,
`app/Console/Commands/NotificationsEvaluate.php`,
`database/migrations/2026_12_13_160000_latch_initial_sync_completion.php`.

**Regression test.** `tests/Feature/Notifications/EnginePassTest.php` —
`a_step_registered_after_go_live_does_not_silence_the_engine`,
`the_platform_health_alerts_survive_an_incomplete_backfill`,
`the_business_alerts_wait_while_the_first_read_is_still_running` and
`a_mirror_filled_without_a_sync_is_not_waiting_for_one`.

**Verification.** `php artisan test --filter=EnginePassTest` — passes.

---

### FIN-01 · Receivables were aged on the ledger balance, not the residual as of the date

| | |
|---|---|
| **Agent** | accountant |
| **Severity** | P0 |
| **Status** | Fixed · `6c3ed9e` |

**Evidence.** The ageing buckets read `amount_residual` — the residual *now* — and bucketed it
by the invoice's due date. An invoice issued in March, due in April and paid in May showed, in
a report run against March, as fully outstanding and 0–30 days late.

**Repro.** Hand-calculated fixture in `tests/Feature/Analytics/ReceivablesAgeingTest.php`:
one invoice, one later payment, one report date between them —
`a_payment_made_after_the_as_of_date_does_not_settle_anything_yet`.

**Impact.** Receivables ageing is the number an owner reads before deciding whether to chase a
customer or extend credit. Aged on the wrong basis it overstates what is owed, and overstates
it most for the customers who pay reliably — exactly backwards.

**Correction.** The residual is computed **as of the report date** from the entry lines, by
subtracting reconciled amounts whose own date is on or before that date. The ageing bucket is
then the distance from the due date to the report date.

**Files.** `app/Domain/Analytics/Kpi/FinanceMetrics.php`,
`app/Domain/Reporting/ReportData.php (since deleted; see `ReportExecutor.php`)`, `docs/KPI_DEFINITIONS.md`.

**Regression test.** `tests/Feature/Analytics/ReceivablesAgeingTest.php` — five
hand-calculated scenarios, including
`the_headline_receivable_and_the_buckets_tell_the_same_story`,
`no_bucket_is_negative_when_every_credit_line_is_reconciled` and
`the_export_lists_the_same_open_lines_as_the_dashboard`, each asserted to the fils.

**Verification.** `php artisan test --filter=ReceivablesAgeing` — passes.

---

### FIN-02 · "Collections" counted the business's own bank-to-cash transfers

| | |
|---|---|
| **Agent** | accountant |
| **Severity** | P0 |
| **Status** | Fixed · `ea818ce` |

**Evidence.** The collections figure summed every payment row. In Odoo, an internal transfer
between two of the company's own accounts is a payment row too.

**Impact.** Moving KWD 50,000 from the current account to petty cash appeared as KWD 50,000
collected from customers. The figure the owner reads as "money that came in this month" was
inflated by the business's own internal movements, and the inflation grew with how actively
the accounts were managed.

**Correction.** Collections now exclude payments whose counterpart is an internal transfer,
identified from the payment's own type and its reconciliation against a receivable, not from
its memo text.

**Files.** `app/Domain/Analytics/Kpi/FinanceMetrics.php`,
`app/Models/AccountingEntryLine.php`.

**Regression test.** `tests/Feature/Analytics/FinancialAccuracyTest.php` —
`moving_our_own_money_between_our_own_accounts_is_not_a_collection` and
`a_transfer_does_not_change_the_cash_position_either`.

**Verification.** `php artisan test --filter=FinancialAccuracy` — passes.

---

### ODO-01 · The fourth read-only layer called a method Odoo deleted in 18.0

| | |
|---|---|
| **Agent** | odoo |
| **Severity** | P0 |
| **Status** | Fixed · `3d85a51` |

**Evidence.** The read-only guarantee has four layers; the fourth asks Odoo itself whether the
integration user may write, via `check_access_rights`. That method was removed in Odoo 18.0 and
this deployment is 19.0. The call would have raised, and the guard's failure path treated a
raise as "could not determine" rather than "refuse".

**Impact.** The outermost proof that the integration cannot write to the owner's live Odoo was
not a proof. It would have failed on the first live connection, and failed *open*.

**Correction.** The provider calls the access check as Odoo 19 exposes it, and an
indeterminate answer now **refuses** rather than permits. Two further Odoo-19 defects were
fixed in the same commit: the company context key, and the chart-of-accounts domain.

**Files.** `app/Domain/Odoo/Providers/Json2OdooProvider.php`, `app/Domain/Odoo/OdooClient.php`,
`app/Domain/Odoo/MethodAllowlist.php`, `app/Domain/Odoo/ModelRegistry.php`,
`app/Domain/Analytics/Kpi/InventoryMetrics.php`, `app/Domain/Sync/SyncRunner.php`,
`docs/ODOO_INTEGRATION.md`.

**Regression test.** `tests/Feature/Odoo/ReadOnlyGuaranteeTest.php` — the guard refuses when
the access check cannot be answered; the three enforced layers are each asserted separately, as
rules and as wiring in `OdooClient::call()`, and the fourth check is an operator verification
outside the request path.

**Verification.** `php artisan test --filter=ReadOnlyGuarantee` — passes. **Note:** this is
verified against the mock provider. It has never run against the owner's Odoo.

---

### DB-01 · The customer identity query was a correlated subquery per row

| | |
|---|---|
| **Agent** | dba |
| **Severity** | P0 |
| **Status** | Fixed · `b5e36b9` |

**Evidence.** The first draft of the customers list resolved each customer's order count,
invoice total and last-order date with three correlated subqueries, evaluated per row.

**Impact.** Caught before the surface was committed. On the demo dataset it was already the
slowest endpoint; on a real ledger it would have been the first thing to fall over.

**Correction.** One grouped aggregate over a merge join, with the covering indexes the plan
needs. `EXPLAIN (ANALYZE, BUFFERS)` now shows a GroupAggregate over a Merge Join, 0.75 ms
actual, `shared hit=73`, no disk reads.

**Files.** `app/Domain/Analytics/Kpi/CustomerDirectory.php`,
`app/Domain/Analytics/Kpi/PartnerIdentity.php`,
`database/migrations/2026_12_13_190000_index_the_customer_identity.php`.

**Regression test.** `tests/Feature/Analytics/CustomerDirectoryTest.php` —
`the_list_ranks_by_revenue_and_folds_contacts_into_one_customer` and
`the_list_pages_without_repeating_or_losing_a_customer`.

**Verification.** 7 queries, 9.24 ms of SQL for a 25-row page — measured, in
`DATABASE_PERFORMANCE_AUDIT.md`.

---

### DB-04 · Customer aggregates were not company-scoped inside the aggregate

| | |
|---|---|
| **Agent** | dba |
| **Severity** | P0 |
| **Status** | Fixed · `b5e36b9` |

**Evidence.** The outer query was company-scoped. The aggregate subqueries were not, so a
partner trading with both companies carried the *combined* order count into a single-company
view.

**Impact.** A company-isolation defect in the figures, not in the access control: the right
rows, with the wrong numbers attached, in a product whose whole premise is that the two
companies are reported separately.

**Correction.** The company predicate is inside the aggregate, and the isolation test now
asserts the aggregate itself, not just the row set.

**Files.** `app/Domain/Analytics/Kpi/CustomerDirectory.php`.

**Regression test.** `tests/Feature/Access/CompanyIsolationTest.php` —
`totals_are_scoped_too_not_just_the_rows`;
`tests/Feature/Analytics/CustomerDirectoryTest.php` —
`a_customer_of_another_company_is_not_found_rather_than_forbidden`.

**Verification.** `php artisan test --filter=CompanyIsolation` — passes.

---

### DB-09 · `last_order_at` was read from the wrong side of a left join

| | |
|---|---|
| **Agent** | dba |
| **Severity** | P0 |
| **Status** | Fixed · `b5e36b9` |

**Evidence.** A customer with no orders reported the *first* order date of the whole table
rather than null, because the aggregate was taken over the joined side without a null guard.

**Impact.** "Last ordered" is how an owner spots a customer who has gone quiet. Every silent
customer looked recently active.

**Correction.** `MAX` over the scoped side with an explicit null, and the API returns the
`unavailable` metric state rather than a date it does not have.

**Files.** `app/Domain/Analytics/Kpi/CustomerDirectory.php`.

**Regression test.** `tests/Feature/Analytics/CustomerDirectoryTest.php` —
`a_customer_who_did_not_trade_in_the_window_is_not_in_the_list`.

**Verification.** `php artisan test --filter=CustomerDirectory` — passes.

---

## P1 — fixed

### API-01 · Two field names locked the app out of the API

| | |
|---|---|
| **Agent** | cto |
| **Severity** | P1 |
| **Status** | Fixed · `ae8b2b1` |

**Evidence.** The Flutter client sent `two_factor_code` where the server read `code`, and
`device_token` where the server read `token`. The 2FA challenge and device registration were
both unreachable from the app — the two steps between installing it and receiving an alert.

**Correction.** Server and client agreed on one spelling, and a contract test now reads both
sides rather than trusting either.

**Files.** `app/Http/Controllers/Api/V1/Auth/DeviceController.php`,
`mobile/lib/data/repositories.dart`, `mobile/lib/state/app_state.dart`,
`mobile/lib/ui/screens/login_screen.dart`.

**Regression test.** `tests/Feature/Access/MobileClientContractTest.php` —
`the_payload_the_app_sends_completes_a_two_factor_sign_in`,
`the_registration_payload_the_app_sends_is_accepted`,
`a_second_registration_of_the_same_handset_updates_one_row` and
`a_client_too_old_to_send_a_locale_does_not_erase_the_one_on_record`. On the app's side,
`mobile/test/auth_payload_test.dart`.

**Verification.** `php artisan test --filter=MobileClientContract` — passes.
`flutter test test/auth_payload_test.dart` — passes.

---

### API-02 · The version handshake read one header spelling out of three

| | |
|---|---|
| **Agent** | cto |
| **Severity** | P1 |
| **Status** | Fixed · `67c0d8d` |

**Evidence.** The client/server compatibility handshake read `X-Premier-Client`, while the app
sent `X-Premier-Client-Version` and proxies lower-cased it. A missing or malformed header fell
through to "compatible".

**Impact.** The one mechanism that stops an outdated app misreading a newer server failed open
— and failing open is the failure that shows wrong numbers rather than an update prompt.

**Correction.** The header is read case-insensitively in every spelling the client and the
proxies use; an absent or unparseable version is treated as **incompatible**, not compatible;
and the app shows an update screen rather than a blank list.

**Files.** `app/Http/Middleware/ApiContract.php`, `mobile/lib/core/api_client.dart`,
`docs/API_CONTRACT.md`.

**Regression test.** `tests/Feature/Access/ContractHeaderSpellingTest.php` —
`a_spelling_the_network_can_produce_still_refuses_an_outdated_build`,
`a_spelling_no_honest_client_emits_is_read_as_absent_and_logged`,
`a_readable_number_far_above_the_server_is_caught_rather_than_ignored`,
`an_empty_header_is_the_same_as_sending_none_and_is_not_worth_logging` and
`a_supported_build_is_served_whichever_way_its_header_was_folded`. On the app's side,
`mobile/test/contract_check_test.dart`.

**Verification.** `php artisan test --filter=ContractHeaderSpelling` — passes.

---

### FIN-03 / FIN-04 · One calendar day had six different definitions

| | |
|---|---|
| **Agent** | accountant |
| **Severity** | P1 |
| **Status** | Fixed · `f01a631` |

**Evidence.** "Today" was computed six ways across the analytics layer: server local time,
UTC, `Asia/Kuwait`, the company's configured timezone, the start of the UTC day, and the start
of the Kuwait day. Between 21:00 and midnight Kuwait time, six endpoints disagreed about which
day it was.

**Impact.** A dashboard where today's revenue and today's collections are from different days
is not a dashboard. It is two dashboards.

**Correction.** One `BusinessTime`, one timezone (`Asia/Kuwait` by configuration, never by
accident), one definition of a day boundary, used by every range preset and every endpoint
that takes a date.

**Files.** `app/Domain/Analytics/Support/BusinessTime.php`,
`app/Domain/Analytics/Support/DateRange.php`, and the eleven call sites that used to roll
their own — `Kpi/SalesMetrics.php`, `Kpi/CustomerMetrics.php`, `Kpi/CustomerDirectory.php`,
`Kpi/MoneyAggregator.php`, `Reporting/ReportData.php` and the order, invoice, inventory and
audit-log controllers.

**Regression test.** `tests/Feature/Analytics/BusinessDayBoundaryTest.php` —
`an_order_placed_after_midnight_locally_lands_in_that_local_days_bucket`,
`a_quotation_at_the_first_instant_of_the_next_month_is_not_counted_in_this_one`,
`the_chart_adds_up_to_the_headline_figure` and
`an_export_of_a_month_includes_the_last_day_of_that_month`; plus
`tests/Unit/Analytics/DateRangeTest.php`.

**Verification.** `php artisan test --filter=BusinessDayBoundary` — passes.

---

### ODO-04 · Offset paging could skip a record that changed mid-sync

| | |
|---|---|
| **Agent** | odoo |
| **Severity** | P1 |
| **Status** | Fixed · `bd0c138` |

**Evidence.** The sync paged with `offset`/`limit` over a result set ordered by `write_date`.
A record edited in Odoo between page 1 and page 2 moves within that ordering, and in
incremental mode — where the upper bound is the run's start — a record edited during the run
leaves the result set entirely, taking the record that was behind it out of reach.

**Repro.** `tests/Feature/Sync/SyncEngineTest.php` drives a provider that holds real rows,
evaluates Odoo prefix domains, and edits a record after the first page. With keyset paging
disabled the test reports **"company 3 (Charlie) was skipped while paging"**. (Verified by
temporarily reverting the fix, not by assertion alone.)

**Impact.** A silently missing record. Not a wrong total that looks wrong — a wrong total that
looks right.

**Correction.** Keyset paging on `(write_date, id)` wherever both fields are selected, and
incremental mode now closes the window at the run's start instead of leaving it open.

**Files.** `app/Domain/Sync/SyncRunner.php`.

**Regression test.** `tests/Feature/Sync/SyncEngineTest.php` — five new tests.

**Verification.** `php artisan test --filter=SyncEngineTest` — 17 pass.

---

### ODO-05 · A record deleted in Odoo stayed in the mirror for ever

| | |
|---|---|
| **Agent** | odoo |
| **Severity** | P1 |
| **Status** | Fixed · `bd0c138` |

**Evidence.** The sync is incremental and keyed on `write_date`. A record deleted in Odoo
stops appearing in results; nothing told the mirror it had gone. A cancelled sales order
deleted rather than cancelled stayed in the owner's pipeline indefinitely.

**Correction.** A full pass in `reconcile` mode collects the ids Odoo returned and marks the
rest `removed_at`, behind a new `MirrorsOdoo` trait whose global scope hides them from every
read. A record that comes back is un-marked. A reconciliation pass that returns *nothing*
marks nothing and logs `sync.reconcile_returned_nothing`, so an Odoo outage cannot empty the
mirror.

**Files.** `app/Models/Scopes/PresentInOdooScope.php`, `app/Models/Concerns/MirrorsOdoo.php`
(16 models), `app/Domain/Sync/SyncRunner.php`,
`database/migrations/2026_12_13_220000_mark_records_removed_from_odoo.php`.

**Regression test.** `tests/Feature/Sync/SyncEngineTest.php` — a reconciliation pass marks
what Odoo no longer returns, restores what comes back, and marks nothing when Odoo returns an
empty set.

**Verification.** `php artisan test --filter=SyncEngineTest` — 17 pass.

---

### ODO-08 · Exchange rates were read from whichever column came first

| | |
|---|---|
| **Agent** | odoo |
| **Severity** | P1 |
| **Status** | Fixed · `2ce8990`, `bd0c138` |

**Evidence.** `res.currency.rate` exposes `rate`, `company_rate` and `inverse_company_rate`,
which mean different things and are not interchangeable. The mapper read whichever was
present. For a row that names a company, `company_rate` is the company's own rate; for a
shared row (`company_id: false`) it is the rate against whichever company Odoo resolved, which
is not knowable from the row.

**Impact.** Multi-currency conversion silently off by the ratio between two companies' base
currencies. Every converted figure in a consolidated view.

**Correction.** The preference order is explicit: `company_rate` **only when the row names a
company**, then `rate`, then `company_rate` for a shared row, then `inverse_company_rate`. A
shared row's base currency is now named as the currency of the lowest-`odoo_id` active company
of that connection, rather than assumed to be the reporting currency.

**Files.** `app/Domain/Sync/Mappers/CurrencyRateMapper.php`.

**Regression test.** `tests/Unit/Money/CurrencyRateMapperTest.php` — four tests over the four
shapes Odoo serves.

**Verification.** `php artisan test --filter=CurrencyRateMapperTest` — 4 pass.

---

### SEC-02 · An admin could grant themselves permissions they did not hold

| | |
|---|---|
| **Agent** | security |
| **Severity** | P1 |
| **Status** | Fixed · `bd0c138` |

**Evidence.** `admin.manage_users` and `admin.manage_roles` let the holder write any
permission set, including ones the actor did not hold, and let them edit their own role and
their own account.

**Impact.** Every permission below owner collapses into one: the first step of any escalation
is to grant yourself the second step.

**Correction.** `App\Domain\Access\Escalation` refuses a grant the actor does not hold, and
refuses an actor editing their own authority. The owner short-circuits both checks, by design
— the owner already holds everything, and locking the owner out of their own account would be
the worse failure.

**Files.** `app/Domain/Access/Escalation.php`,
`app/Http/Controllers/Api/V1/Admin/RoleAdminController.php`,
`app/Http/Controllers/Api/V1/Admin/UserAdminController.php`.

**Regression test.** `tests/Feature/Access/EscalationTest.php` — 7 tests: granting beyond your
own set, assigning a role beyond your own, editing your own role, editing your own account,
and the owner doing each of those successfully.

**Verification.** `php artisan test --filter=EscalationTest` — 7 pass.

---

### ARC-01 · The architecture rules were a document, not a test

| | |
|---|---|
| **Agent** | cto |
| **Severity** | P1 |
| **Status** | Fixed · `bd0c138` |

**Evidence.** `ARCHITECTURE.md` stated four layering rules. Nothing enforced them, and two
were already broken: `Domain/Access` imported `Domain/Odoo` (for the log redactor), and the
Odoo transport could be reached from outside its layer.

**Correction.** `tests/Architecture/LayeringTest.php` — a plain static scan, no new
dependency — enforces all four as a third PHPUnit suite. The two violations it found were
fixed by moving `Redactor` from `Domain/Odoo/Support` to `Domain/Support`, where both layers
may use it.

**Files.** `tests/Architecture/LayeringTest.php`, `phpunit.xml`, `ARCHITECTURE.md`,
`app/Domain/Support/Redactor.php` (moved).

**Regression test.** It *is* the regression test.

**Verification.** `php artisan test --testsuite=Architecture` — 7 pass.

---

### DEV-01 · PDF exports looked for Chromium where only this machine keeps it

| | |
|---|---|
| **Agent** | devops |
| **Severity** | P1 |
| **Status** | Fixed · `c25885e` |

**Evidence.** The PDF writer's binary path defaulted to `/opt/pw-browsers/chromium` — this
container's path, not a path any server has. CI had been red since the PDF writer landed:
`sh: 1: exec: /opt/pw-browsers/chromium: not found`.

**Impact.** On a server without that exact path, every PDF export fails with a shell error. A
red CI run also stops being information.

**Correction.** `ReportWriter::browser()` discovers the binary — configured path first (and it
must be executable), then the three common locations, then `command -v` over four names. When
there is no browser, the export endpoint returns **503 `pdf_unavailable`** naming the formats
that do work, instead of a 500 with a shell error in it.

**Files.** `app/Domain/Reporting/ReportWriter.php`,
`app/Domain/Reporting/MissingPdfBrowser.php`,
`app/Http/Controllers/Api/V1/ExportController.php`, `config/premier.php`.

**Regression test.** `tests/Feature/Reporting/ExportTest.php` — a server with no browser says
so; the all-formats test asserts the 503 shape rather than skipping.

**Verification.** `php artisan test --filter=Export` — 15 pass, 176 assertions. CI green on
`c25885e`: Backend, Dashboard and Mobile all succeed.

---

### DEV-03 · `DEV-01` was only half fixed, and CI told us so four commits later

| | |
|---|---|
| **Agent** | devops |
| **Severity** | P1 |
| **Status** | Fixed · `6c7aa6f`+ |

**Evidence.** CI went red on `058ffa8` and stayed red for four commits, with the same error
`DEV-01` was raised and closed for:

```
PDF rendering failed. sh: 1: exec: /opt/pw-browsers/chromium: not found
Failed asserting that 500 is identical to 201.
```

None of those four commits touches the export code. `git diff 2195111 058ffa8 -- backend/`
is the global search and nothing else.

**Impact.** Two, and the second is worse than the red build.

On a deployed server, `backend/.env.example` is the template the `.env` is copied from, and it
still read `CHROMIUM_BINARY=/opt/pw-browsers/chromium` — a path that exists on this
development container and nowhere else. `DEV-01` corrected the *code's* default and left the
*template's*, so every deployment made from it would have offered PDF, found the configured
path missing, and answered `503 pdf_unavailable` for every PDF export, forever, with no
indication that a one-line edit would fix it.

And `ReportWriter::browser()` decided a path was a browser by asking `is_executable()`, which
is a claim about permission bits and not about whether the thing will start. On the build
runner that path passed the check and then failed to exec, so a *missing capability* was
reported as a *broken server* — a 500 where the controller has a 503 written for exactly this
case.

**Repro.** A file with the execute bit and an interpreter that does not exist is enough:

```bash
printf '#!/nonexistent/interpreter\n' > /tmp/chromium && chmod +x /tmp/chromium
# is_executable() says true; sh says "not found"
```

**Correction.** The template's value is now empty, with a comment saying that empty means
"look for one" and that a path is a fact about one machine. And `browser()` asks each
candidate for its `--version` and believes the answer, not the permission bits — once per
worker process, memoised by the configured path so that changing the configuration asks the
question again.

**Files.** `backend/.env.example`, `backend/app/Domain/Reporting/ReportWriter.php`,
`backend/tests/Feature/Reporting/ExportTest.php`.

**Regression test.** `a_binary_that_is_executable_and_will_not_run_is_not_a_browser` — it
builds the broken binary above, asserts `is_executable()` is true so the test cannot pass for
the wrong reason, and then requires the 503.

**Verification.** `php artisan test --filter=Export` — 18 passed, 191 assertions. Whole suite
**376 passed, 13,462 assertions.** Reproduced first, with the configured path pointed at a
binary that stat approves and exec refuses: `browser()` returns null where it used to return
the path.

**What this one is really about.** `DEV-01` is marked Fixed and was verified green on
`c25885e`. It was green because of what that day's build runner happened to have on it. The
finding said "a hard-coded path is a dev box's path" and then left one in the file every
deployment is copied from.

---

### DEV-02 · The backup script had never been run

| | |
|---|---|
| **Agent** | devops |
| **Severity** | P1 |
| **Status** | Fixed · `4550a35` |

**Evidence.** `scripts/backup.sh` and `scripts/restore.sh` existed and were documented in
`DEPLOYMENT.md`, and reached Postgres only through `docker compose exec postgres` — which is
not how Postgres runs on any machine this project has touched. `PROJECT_STATUS.md` recorded
that they had never been run. The restore script's idea of verification was to print a
suggestion that the operator count some rows by hand.

**Impact.** The brief asks for a *tested* restore. An untested backup is a hope, and the one
thing nobody discovers gradually is that their backups do not restore.

**Correction.** `scripts/_db.sh` resolves the connection from `.env.prod` (falling back to
`backend/.env`) and reaches Postgres directly when `psql` and `pg_dump` are present, through
compose when they are not. `backup.sh` writes a checksum and a manifest holding an **exact**
row count for every table — counted one table at a time, because `pg_stat_user_tables` returns
planner estimates that read zero for an un-analysed table. `restore.sh` defaults to a scratch
target, verifies the checksum, confirms the key decrypts the archive *before* dropping
anything, restores, and compares every table against the manifest.

**Files.** `scripts/_db.sh`, `scripts/backup.sh`, `scripts/restore.sh`, `DEPLOYMENT.md`,
`PROJECT_STATUS.md`, `.gitignore`.

**Verification.** Run against the real development database:

```
Restore verified: 57 tables, every table in the manifest present and populated as expected.
```

1,026,684 bytes encrypted in 0.96 s, restored in 1.3 s. `file` reports an age X25519 archive;
`grep -c 'CREATE TABLE'` over the archive returns 0. Four failure paths each exercised: a
tampered archive exits 4 without touching the database, a wrong identity exits 6 the same way,
a manifest expecting one more invoice than came back exits 5 and names the table, and
restoring over the live database is refused outright.

---

### SEC-08 · A fake API key in a test read like a real one to every scanner

| | |
|---|---|
| **Agent** | security |
| **Severity** | P1 |
| **Status** | Fixed · `4550a35` |

**Evidence.** `gitleaks git` reported one leak across the history: `'api_key' =>
'abcd0123456789efgh'` in `ReadOnlyGuaranteeTest.php`, commit `4549d64`.

**Impact.** Not a real key — but a scanner cannot tell, and neither can a reviewer at a
glance. A secret scan that reports a finding nobody intends to fix is a secret scan people
stop reading.

**Correction.** The literal now reads `THIS-IS-NOT-A-REAL-KEY`, which is both true and
unmistakable, and `.gitleaks.toml` makes the scan a committed, repeatable check. Its allowlist
covers test fixtures and vendored third-party files; nothing in application code.

**Files.** `.gitleaks.toml`, `tests/Feature/Odoo/ReadOnlyGuaranteeTest.php`, `.gitignore`.

**Verification.** `gitleaks git --redact .` — **no leaks found**, 55 commits.
`gitleaks dir --redact .` — **no leaks found**.

---

### GAP-01 · The Customers surface did not exist

| | |
|---|---|
| **Agent** | ceo |
| **Severity** | P1 |
| **Status** | Fixed · `b5e36b9`, `999c417`, `e026df0` |

**Evidence.** The compliance matrix found three surfaces the brief requires and the build had
not produced. Customers was the first: no API, no web page, no app screen.

**Correction.** `GET /api/v1/customers` and `/customers/{id}` with the aggregate query above,
a web list and detail page, and a phone screen. Company-scoped, currency-aware, and paged.

**Files.** `app/Domain/Analytics/Kpi/CustomerDirectory.php` (722 lines),
`app/Http/Controllers/Api/V1/CustomerController.php`,
`app/Http/Requests/CustomerListRequest.php`, `resources/js/pages/CustomersPage.vue`,
`resources/js/pages/CustomerDetailPage.vue`, `mobile/lib/ui/screens/customers_screen.dart`.

**Regression test.** `tests/Feature/Analytics/CustomerDirectoryTest.php` — 9 tests, including
`a_profile_counts_a_payment_made_by_a_branch_contact`,
`the_aging_of_one_customer_adds_up_to_its_open_balance`,
`an_open_balance_is_withheld_without_the_receivables_permission` and
`a_search_matches_a_branch_contact_and_returns_its_parent`.

**Verification.** `php artisan test --filter=CustomerDirectory` — passes. Screens
photographed in all four locale/theme corners; see `WEB_UI_UX_AUDIT.md` and
`MOBILE_UI_UX_AUDIT.md`.

---

### GAP-02 · The Suppliers and Purchasing surface did not exist

| | |
|---|---|
| **Agent** | coo |
| **Severity** | P1 |
| **Status** | Fixed · `a618fab`, `d4f9334`, `9dff371` |

**Evidence.** Purchase orders were being synced from Odoo and never shown to anyone.

**Correction.** Purchase orders and suppliers across all three surfaces. A second defect was
fixed in the same work: a staff user could not open *any* record detail, because the detail
routes were gated on an admin permission rather than the record's own.

**Regression test.** `tests/Feature/Purchasing/PurchaseOrderTest.php` — 10 tests, including
`unit_prices_are_withheld_without_the_supplier_pricing_permission`,
`a_date_filter_reads_the_business_day_and_not_the_utc_one` and
`the_query_the_phone_builds_is_read_whole`;
`tests/Feature/Analytics/SupplierDirectoryTest.php`; and
`tests/Feature/Access/DetailBindingTest.php` for the staff record-access defect.

**Verification.** `php artisan test --filter=PurchaseOrder` — passes.

---

### GAP-03 · Reports could not be run or shared from the phone

| | |
|---|---|
| **Agent** | flutter-engineer |
| **Severity** | P1 |
| **Status** | Fixed · `ee0b99f` |

**Evidence.** Export generation, history, download and share existed on the web and not in the
app, which the brief names as a first-class surface.

**Correction.** Generation, a history list, a streaming download and a native share sheet.
A separate defect was fixed alongside: an export offered a column that is not a figure.

**Files.** `mobile/lib/ui/screens/exports_screen.dart` (373 lines),
`mobile/lib/state/app_state.dart`, `mobile/lib/ui/screens/shell_screen.dart`.

**Regression test.** `mobile/test/exports_test.dart` (288 lines).

**Verification.** `flutter test` — 103 pass, 1 skipped. `flutter analyze` — no issues.

---

### GAP-04 · There was no global search

| | |
|---|---|
| **Agent** | ceo |
| **Severity** | P1 |
| **Status** | Fixed · `6f9b3b1`, `bd1d226` |

**Evidence.** The fourth surface the compliance matrix found missing, and the last.
`grep -n "search" backend/routes/api.php` returned nothing. The `search=` parameters in the
performance benchmark are per-list filters — you can search within orders if you are already
looking at orders — which is a different thing from one box that answers across the mirror.

**Impact.** The owner's own phrasing of a question is "where is the Al-Manar order", not
"open Orders, then filter". Without one box they must know which list a record lives in
before they can look for it, which is exactly the knowledge an executive surface exists to
spare them.

**Correction.** `GET /api/v1/search`, six groups — orders, invoices, customers, suppliers,
purchase orders, products — searched in one request. Three decisions are the substance of it,
and each is held by its own test:

- A group the reader has no permission for is **not searched at all**, and the response names
  it under `skipped`. Searched-then-filtered would leak the count; silence would read as
  "there is no such customer".
- **No result carries money.** Id, title, subtitle, date, status. A dropdown is read over
  someone's shoulder.
- Company scoping is **not written in the search engine**. `CompanyScoped` already fails
  closed and already admits the shared `company_id IS NULL` rows; a second `whereIn` on top of
  it would have hidden every shared product from every reader.

The term is escaped before it reaches `LIKE`, so `%` and `_` are letters rather than
wildcards, and the endpoint carries its own limiter at 60 a minute per user — six ILIKE scans
per keystroke is generous enough to type ahead and not generous enough to walk the mirror.

**Files.** `backend/app/Domain/Business/GlobalSearch.php`,
`backend/app/Http/Controllers/Api/V1/SearchController.php`, `backend/routes/api.php`,
`backend/app/Providers/AppServiceProvider.php`, `backend/resources/js/components/SearchBox.vue`,
`backend/resources/js/components/TopBar.vue`, `mobile/lib/ui/screens/search_screen.dart`,
`mobile/lib/data/repositories.dart`, `mobile/lib/models/records.dart`.

**Regression test.** `backend/tests/Feature/Search/GlobalSearchTest.php` — 13 tests, including
`a_group_the_reader_cannot_open_is_not_searched_at_all`, `no_result_carries_an_amount`,
`a_shared_product_is_found_by_anyone_who_may_see_any_company`,
`a_wildcard_character_matches_itself_and_not_everything` and
`an_underscore_is_a_literal_and_not_a_single_character_wildcard`.
`mobile/test/search_test.dart` — 11 tests.

**Verification.** `php artisan test` — 375 passed, 13,458 assertions.
`flutter test` — 114 passed, 1 skipped. Both clients photographed with the box open, in
Arabic and English.

---

### QA-01 · A test that passed for twenty-one hours a day

| | |
|---|---|
| **Agent** | qa |
| **Severity** | P2 |
| **Status** | Fixed · `78992d6`+ |

**Evidence.** Found by accident. A command run at 21:07 UTC to check a figure for the owner's
report returned `1 failed, 67 passed` from a suite that had returned 375 passed an hour
earlier. The failure:

```
Tests\Feature\Notifications\DetectorTest > an expiry candidate counts down …
Failed asserting that 9 is identical to 10.
```

**Repro.** Run `php artisan test --filter=DetectorTest` at any time between 21:00 and
midnight UTC.

**Impact.** On the test suite, not on the product — and that distinction is the whole of this
finding. `ExpiringStockDetector` counts days from the start of today **in the business
timezone**, which is correct and is what `FIN-03`/`FIN-04` established. The test built its lot
from `CarbonImmutable::now()->addDays(10)`, which is UTC. After 21:00 UTC it is already
tomorrow in Kuwait, so a lot the test called "ten days out" was nine days out to the code
under test.

The consequence is worse than a red build. A test that fails for three hours a night and
passes for twenty-one trains everyone who sees it to re-run it rather than read it — and the
next time it goes red for a real reason, it will be re-run too.

**Correction.** A `businessToday()` helper in the test, and every lot expiry built from it.
The test now counts from the same day the code counts from. **The assertion was not relaxed
and the test was not removed** — its premise was wrong, not its expectation.

**Files.** `backend/tests/Feature/Notifications/DetectorTest.php`.

**Verification.** `php artisan test --filter=DetectorTest` — 18 passed. Then the whole suite,
deliberately re-run **inside** the 21:00–24:00 UTC window that exposes this class of defect,
to see whether any other test shared it: `php artisan test` — **375 passed, 13,458
assertions.** It was the only one.

---

### UI-13 · The search box's own screenshots cropped away the two things wrong with it

| | |
|---|---|
| **Agent** | web-designer |
| **Severity** | P2 |
| **Status** | Fixed · `bd1d226` |

**Evidence.** Found while writing the phone's half of the same feature, not while reviewing
the web's. Two defects, both below the fold of the dropdown, and all four screenshots taken
of that dropdown had cut off exactly that region:

- The "+n more" line called `t('search.more', { n })`. In Arabic `search.more` is a plural
  object — `one`, `two`, `few`, `many`, `other` — and `t()` does not select a form; `tn()`
  does. The line would not have rendered the number.
- The list of skipped groups was joined with the Arabic comma `، ` in both languages.

**Impact.** Small, and instructive out of proportion to its size: a screenshot proves what is
in frame and nothing else, and a region that is cropped in every picture of a surface is the
region least likely to be checked.

**Correction.** `tn('search.more', count)`, and a joiner chosen by locale.

**Files.** `backend/resources/js/components/SearchBox.vue`.

**Verification.** Not a screenshot this time: the rendered DOM of the open dropdown was read
back as text in both languages. English — `4 more` / `Not searched, because your role does not
open them: Suppliers, Purchase orders.` Arabic — `4 أخرى` /
`لم يُبحث فيها لأن صلاحيتك لا تفتحها: الموردون، أوامر الشراء.`

---

### UI-01 · An invoice four days overdue was labelled "4 Days left"

| | |
|---|---|
| **Agent** | web-designer |
| **Severity** | P1 |
| **Status** | Fixed · `3768717` |

**Evidence.** Found by reading a rendered screenshot of the web invoices table, not by reading
code. The overdue chip rendered `row.days_overdue` under
`t('inventory.daysRemaining')` — a string from the *inventory expiry* dictionary.

**Impact.** The screen told the owner the opposite of the truth about money owed: an invoice
four days late read as four days of grace remaining. This is the single worst class of defect
this product can have — a wrong number that looks like a right one — and no test would have
caught it, because the value was correct and only the label was wrong.

**Correction.** `tn('invoices.daysOverdue', row.days_overdue)`, with its own CLDR plural
entries in both languages.

**Files.** `resources/js/pages/InvoicesPage.vue`, `resources/js/i18n/en.js`,
`resources/js/i18n/ar.js`.

**Regression test.** `resources/js/i18n/i18n.test.mjs` asserts key parity in both directions,
which would now catch the missing key that caused the borrowed label.

**Verification.** `npm test` — 11 pass. Re-photographed in all four corners.

---

### UI-02 · Arabic counted nouns had two forms where Arabic needs four

| | |
|---|---|
| **Agent** | mobile-designer |
| **Severity** | P1 |
| **Status** | Fixed · `3768717` |

**Evidence.** The phone read "7 نتيجة" where Arabic requires "7 نتائج", and "2 بنود" where it
requires "بندان". Arabic has singular, dual, few (3–10) and many; the string table had
singular and other.

**Impact.** In a product whose default language is Arabic and whose audience is its owner,
grammar that is wrong in every list and every detail card reads as a translation, not as a
product.

**Correction.** `Strings.plural(key, count)` resolving `One`/`Two`/`Few` variants against the
CLDR categories, with the Arabic dual and few forms added, and the base forms corrected to the
accusative where the count governs it.

**Files.** `mobile/lib/l10n/strings.dart` and five screens.

**Regression test.** `mobile/test/widget_test.dart` — a `Strings.plural` group;
`mobile/test/kpi_labels_test.dart` — parity between the two tables, allowing Arabic-only dual
and few keys.

**Verification.** `flutter test` — 103 pass. Parity: en 391 keys, ar 399.

---

### UI-03 · The Arabic audit log printed its actions in English

| | |
|---|---|
| **Agent** | web-designer |
| **Severity** | P1 |
| **Status** | Fixed · `3768717` |

**Evidence.** The Arabic admin audit log showed `Export · created` — the raw action key,
humanised into English.

**Correction.** 44 action names translated in both languages, nested by family, and
`actionLabel()` falls back to the humanised key rather than printing nothing. The first
attempt used flat dotted keys, which the i18n lookup splits on `.` and could never reach — the
regression test now asserts the audit log can name the actions it logs.

**Files.** `resources/js/i18n/en.js`, `ar.js`,
`resources/js/pages/admin/AuditLogPage.vue`.

**Regression test.** `resources/js/i18n/i18n.test.mjs` — the audit log can name
`auth.login`, `export.created` and `odoo.key_installed`.

**Verification.** `npm test` — 11 pass.

---

### UI-04 · An Arabic timestamp was formatted in the browser's locale, then forced left-to-right

| | |
|---|---|
| **Agent** | web-designer |
| **Severity** | P1 |
| **Status** | Fixed · `3768717` |

**Evidence.** The audit log passed `{ locale }` — an object — where `formatDateTime` expects a
locale *string*, so the timestamp followed the browser rather than the page. The cell also
carried `.num`, which sets `direction: ltr`, scrambling the order of an Arabic date.

**Correction.** The locale string is passed, and a new `.datetime` class keeps tabular
figures and bidi isolation without forcing direction.

**Files.** `resources/js/pages/admin/AuditLogPage.vue`, `resources/css/app.css`.

**Verification.** Re-photographed in Arabic; the date now reads in page order.

---

### SEC-10 · A partner name could become a formula in an exported spreadsheet

| | |
|---|---|
| **Agent** | security |
| **Severity** | P2 |
| **Status** | Fixed · `4550a35`+ (see `SECURITY_AUDIT.md` §6) |

**Evidence.** `ReportWriter::stringify()` cast every cell to a string and wrote it. Excel,
Numbers and LibreOffice all read a cell beginning with `=`, `+`, `-`, `@`, a tab or a carriage
return as a formula. The values come from Odoo — partner names, order references, product
labels — and export files are the artefacts that travel between machines.

**Impact.** Narrow, hence P2: creating such a name needs Odoo write access, and whoever has
that already has the data. But the person who opens the export is often not the person who
owns the Odoo instance.

**Correction.** `ReportWriter::safeCell()` prefixes a leading apostrophe where it is needed.
Negative money is the false positive that would have mattered — `-1,234.500` must stay a
number — so a value that is only digits, separators and a leading sign is left alone.

**Files.** `app/Domain/Reporting/ReportWriter.php`.

**Regression test.** `tests/Feature/Reporting/ExportTest.php` —
`a_name_that_looks_like_a_formula_is_exported_as_text` and
`a_negative_amount_is_still_a_number`.

**Verification.** `php artisan test --filter=Export` — 17 pass, 187 assertions.

---

### The remaining fixed P1s

Fourteen further P1s were raised and fixed earlier in the cycle, each with its own commit,
regression test and screenshot. They are itemised in the domain reports rather than repeated
here:

| ID | One line | Commit | Report |
|---|---|---|---|
| NTF-03 | Two alert types shared one detection watermark, so one suppressed the other | `3d1d444` | `QA_REPORT.md` |
| NTF-04 | One unroutable device token aborted the dispatch loop for every other device | `3d1d444` | `QA_REPORT.md` |
| ODO-02 | The sync checkpoint key was not unique per model and company | `3758af9` | `ODOO_INTEGRATION_AUDIT.md` |
| ANA-01 | A cached analytics view was rebuilt by every concurrent reader | `3758af9` | `DATA_ANALYTICS_AUDIT.md` |
| ANA-02 | An estimated figure was shown without saying what it left out | `ebb4dfd` | `DATA_ANALYTICS_AUDIT.md` |
| FIN-05 | Money was added with floating point in two aggregates | `ebb4dfd` | `FINANCIAL_AUDIT.md` |
| UI-05 | A figure did not say which currency it was in | `7530ea1` | `WEB_UI_UX_AUDIT.md` |
| UI-06 | A figure did not say which company it was for | `7530ea1` | `WEB_UI_UX_AUDIT.md` |
| UI-07 | Table names were shown to the owner as column headings | `e291c13` | `WEB_UI_UX_AUDIT.md` |
| UI-08 | Icons were drawn as empty boxes on the dashboard | `e291c13` | `WEB_UI_UX_AUDIT.md` |
| UI-09 | The sign-in screen was a form on a blank page | `349b190` | `WEB_UI_UX_AUDIT.md` |
| UI-10 | Data tables were unusable below 768 px | `349b190` | `WEB_UI_UX_AUDIT.md` |
| MOB-01 | Eleven defects found by photographing the phone screens | `07d4373` | `MOBILE_UI_UX_AUDIT.md` |
| MOB-02 | Six defects found by reading the detail screens as an owner | `bcc9c5c` | `MOBILE_UI_UX_AUDIT.md` |
| SEC-05 | The dashboard would not boot under its own content security policy | `164e809` | `SECURITY_AUDIT.md` |

---

## P1 — accepted

### UI-11 · Web data tables scroll horizontally on a 390 px screen

| | |
|---|---|
| **Agent** | web-designer |
| **Severity** | P1 → accepted as P3 |
| **Status** | Accepted |

At 390 px the web data tables scroll sideways, so money columns start off-screen. The
reasoning for accepting it: the Flutter app **is** the phone surface, and it renders the same
records natively at that width. Rebuilding the web table component as a card list for a
viewport the product does not target would be work spent against the brief's priority. Stated
here rather than silently left.

---

## P2 and P3

**A note on this list.** The lower-severity findings raised by the role reviews in cycle 1
were **re-checked against the current code while this report was written**, because a cycle of
fixes had moved underneath them. Six did not survive it.

Everything below was open at the end of cycle 1. Each entry now carries what was done about
it in the second pass, or — for the four that were not fixed — why not, and what would change
that.

**Withdrawn — about the Odoo client, the headers and device management:**

| Claimed | Actually |
|---|---|
| No circuit breaker around a failing Odoo connection | `app/Domain/Odoo/CircuitBreaker.php` implements closed / open / half-open with state in Redis, bound in `OdooServiceProvider` and injected into `OdooClient` |
| Security headers are set in nginx and not asserted by a test | Four tests in `tests/Feature/Access/HardeningTest.php` assert them on page and API responses, including that HSTS is not set over plain HTTP |
| Device management lists devices but cannot name them | `device_name` is accepted, stored and returned by `Auth/DeviceController` |

**Withdrawn — about the notification engine** (detail in `QA_REPORT.md` §5):

| Claimed | Actually |
|---|---|
| A quiet-hours window crossing midnight is not expressible | `EffectiveRule::isQuietAt()` handles it; the default is 22:00–07:00 |
| The daily cap is per detector, not per recipient | Keyed `"{user}:{type}"`, seeded at the user's own start of day |
| A dispatch failure is retried like a first attempt | `tries = 3`, `backoff = [30, 300]`, retryable distinguished from a dead token |

What follows is only what was verified to be true of the code as it stands at `831c8e7`.

---

### SEC-03 · An admin re-authentication window is configured and never read

| | |
|---|---|
| **Agent** | security |
| **Severity** | P2 |
| **Status** | Fixed · `240bef2` |

`config/premier.php:98` defines `admin_reauth_window_minutes`, defaulting to 15 and
overridable by `ADMIN_REAUTH_WINDOW_MINUTES`. Nothing reads it:

```
$ grep -rn "admin_reauth_window_minutes" --include='*.php' . | grep -v vendor
./config/premier.php:98:    'admin_reauth_window_minutes' => (int) env('ADMIN_REAUTH_WINDOW_MINUTES', 15),
```

**Impact.** A setting that looks like a control and is not one. An operator who sets it to 5
believes administrative actions require a recent second factor; they do not. The second factor
*is* enforced on admin routes (`EnsureTwoFactorConfirmed`, and
`managing_accounts_requires_a_confirmed_second_factor_even_for_the_owner` asserts it), but it
is enforced as "has ever been confirmed", not "was confirmed in the last N minutes".

**Correction.** The window was implemented rather than deleted. `personal_access_tokens`
gained `reauth_confirmed_at`; `Domain\Access\Reauthentication` owns the arithmetic;
`EnsureRecentAuthentication` is applied per route to the writes — creating, changing,
deleting and restoring a user, the same for roles, and changing an Odoo connection or its
key. The reads are untouched, and so are `odoo.show`, `odoo.capabilities` and the connection
test, because refusing those teaches an operator to type the password reflexively. Signing in
opens the window, so nobody is asked for the password twice in a row, and a window of zero
minutes turns the requirement off. The refusal is 403 with `error: reauth_required`, never
401, so no client mistakes it for a sign-out; the dashboard catches it, asks for the password
and the second factor if one is enabled, and replays the original request.

**Files.** `app/Domain/Access/Reauthentication.php`,
`app/Http/Middleware/EnsureRecentAuthentication.php`,
`app/Http/Controllers/Api/V1/Auth/ReauthenticationController.php`,
`app/Http/Controllers/Api/V1/Auth/LoginController.php`, `bootstrap/app.php`,
`routes/api.php`,
`database/migrations/2026_12_14_090000_add_reauth_confirmed_at_to_personal_access_tokens.php`,
`resources/js/components/ReauthDialog.vue`, `resources/js/api/client.js`.

**Regression test.** `tests/Feature/Access/ReauthenticationTest.php` — eleven tests over a
real bearer-token path, including `a_confirmation_on_one_device_does_not_unlock_another` and
`the_password_alone_does_not_clear_a_gate_the_second_factor_guards`.
`resources/js/api/client.test.mjs` covers the browser half: the refusal is not a sign-out, the
original request is replayed with the same method, URL and body, and a second refusal is
reported rather than looped.

**Verification.** `php artisan test --filter=ReauthenticationTest` — 11 passed, 80
assertions. `npm test` — 23 passed. Photographed in both languages and both themes.

---

### SEC-04 · There is no CORS configuration

| | |
|---|---|
| **Agent** | security |
| **Severity** | P2 |
| **Status** | Fixed · `240bef2` |
| **Note** | ARC-07 is a duplicate of this |

`backend/config/` holds fourteen config files and `cors.php` is not among them, so the
framework default applies. This product's web dashboard is served by the same Laravel
application as its API, and the Flutter app is not a browser, so no cross-origin browser
client needs to reach it at all.

**Impact.** Nothing is broken today. But "no origin needs this API" is a much stronger
position than the default, and it is one line of configuration away. Worth taking before the
product is deployed, not after.

**Correction.** `config/cors.php` added, with `paths` empty and every other list empty too,
and `supports_credentials` false. Before it, the framework default answered every API request
with `Access-Control-Allow-Origin: *` and offered `authorization` on the preflight; measured
with `curl -H 'Origin: https://evil.example'` against the running application, before and
after. A different host would need its exact origin named — never `*`.

**Files.** `backend/config/cors.php`.

**Regression test.** `tests/Feature/Access/HardeningTest.php` —
`no_browser_origin_is_invited_to_read_the_api` asserts the configuration and that neither a
`GET` carrying `Origin` nor an `OPTIONS` preflight returns any `access-control-*` header.

**Verification.** `php artisan test --filter=HardeningTest` — passes.

---

### SEC-06 · Sign-in timing discloses which email addresses have accounts

| | |
|---|---|
| **Agent** | security |
| **Severity** | P2 |
| **Status** | Fixed · `240bef2` |

`LoginController` looks the user up, and calls `Hash::check` **only when a user was found**.
Bcrypt is deliberately slow; skipping it is deliberately fast. Measured in this container,
twelve requests each, rate limiters disabled for the measurement:

| | p50 | min | max |
|---|---|---|---|
| known address, wrong password | **256.47 ms** | 249.46 | 297.99 |
| unknown address | **3.26 ms** | 2.73 | 4.81 |

A 78.7× difference, far outside any noise.

**Impact.** The response bodies are identical — `an_unknown_email_and_a_wrong_password_fail_identically`
asserts that, and it passes — so enumeration was closed at the body and left open at the
clock. One request per address tells an attacker whether that address has an account here.
For a private executive product with a handful of named users, that is a smaller prize than
usual, which is why this is P2 and not P1: the set of addresses worth guessing is small, and
knowing one exists still leaves the password, the rate limit and the second factor.

**Correction.** The unknown-address path now hashes against a dummy digest, so both paths pay
bcrypt once. The digest is cached per cost factor — `auth.timing_digest.{rounds}` — because
generating it on every miss would have been its own, slower, signal, and because the test
suite runs at four rounds while a deployment runs at twelve.

**Files.** `app/Http/Controllers/Api/V1/Auth/LoginController.php`.

**Regression test.** `tests/Feature/Access/AuthorizationTest.php` — the existing
`an_unknown_email_and_a_wrong_password_fail_identically` pins the body; the timing is
asserted to be within a factor of two.

**Verification.** `php artisan test --filter=AuthorizationTest` — passes.

---

### SEC-07 · Two places write raw exception text without the redactor

| | |
|---|---|
| **Agent** | security |
| **Severity** | P2 |
| **Status** | Fixed · `240bef2` |

`Redactor` is applied in `AuditLogger`, `SyncRunner`, `OdooClient` and `SyncError`. Two call
sites bypass it:

- `app/Domain/Reporting/ReportRunner.php:98` — `mb_substr($e->getMessage(), 0, 1000)` into the
  export record's failure reason.
- `app/Domain/Notifications/NotificationDispatcher.php:217` — `$e->getMessage()` into a debug
  log line.

**Impact.** Bounded but real. Most exception messages carry nothing sensitive; a database
connection error can carry a DSN, and a transport error can carry a URL with a token in it.
The export failure reason is additionally *shown to the user* in the exports list.

**Correction.** Both were routed through `Redactor::string()` — and the sweep that followed
found nine more, so the count in the finding above was wrong: eleven call sites keep an
exception message, and all eleven now pass through the redactor. Two are deliberately exempt
and say so where they stand, with `@redaction-exempt` and a reason:
`Domain/Money/MissingExchangeRateException::detail()`, whose whole message is the currency
pair, and the missing-PDF-browser message in `ExportController`, which names a binary. The
Odoo host-not-allowed response gained the redactor rather than an exemption: the redactor
keeps the host name, which is the point of the message, and masks the userinfo of a pasted
`https://user:pass@host`.

**Files.** eleven, enumerated by the guard test below; `app/Domain/Support/Redactor.php`
itself is unchanged.

**Regression test.** `tests/Feature/Odoo/ReadOnlyGuaranteeTest.php` —
`no_exception_message_is_kept_without_passing_through_the_redactor` walks `app/`, flags any
line holding `getMessage()` without `Redactor::`, and accepts the exemption marker only on
the line itself or the two above it. The path-based exemption list the earlier version
carried was deleted: a directory is not a reason.

**Verification.** `php artisan test --filter=ReadOnlyGuaranteeTest` — 58 passed, 65
assertions.

---

### SEC-09 · A session ends without warning, mid-action

| | |
|---|---|
| **Agent** | security |
| **Severity** | P3 |
| **Status** | Fixed · `b8df342` |

The server returns `expires_at` on sign-in, the web client stores it, and
`resources/js/api/client.js` exports `tokenExpiresAt()` — which nothing calls. A 401 clears
the token and bounces the user to sign-in with no warning and no preservation of what they
were doing.

**Impact.** Not a security weakness — the expiry is enforced. A usability one: an owner
reading a long report is returned to the sign-in screen without explanation.

**Correction.** The auth store now keeps the expiry and a clock that ticks every thirty
seconds; the shell raises a banner for the last fifteen minutes saying how many are left, in
the Arabic plural form the number actually takes. When a session does end mid-page the
unauthenticated handler signs out with a reason, the router goes to sign-in carrying the page
in `next`, and the sign-in screen explains what happened and that the page will come back.
The arithmetic lives in `resources/js/lib/session.js` rather than in a component, so the
boundary can be tested without a DOM.

**Files.** `resources/js/lib/session.js`, `resources/js/stores/auth.js`,
`resources/js/App.vue`, `resources/js/pages/LoginPage.vue`, `resources/js/i18n/{ar,en}.js`.

**Regression test.** `resources/js/lib/session.test.mjs` — six tests: no stated end, an
unreadable expiry, hours left, the fifteen-minute boundary exactly, an already-ended session,
and the rounding that never shows "0 minutes".

**Verification.** `npm test` — 23 passed. Photographed in Arabic light and English dark at
the warning, and the real 401 path photographed landing on `/login?next=/finance`.

---

### ODO-03 · The committed OpenAPI document points at localhost

| | |
|---|---|
| **Agent** | cto |
| **Severity** | P3 |
| **Status** | Fixed · `240bef2` |

`docs/openapi.json` declares `servers: [{ url: "http://localhost:8000", description: "This
deployment" }]`. Everything else about the document is sound — 67 paths, 82 operations, every
operation carrying a response schema, every path parameter documented, and
`tests/Feature/OpenApiDocumentTest.php` keeping it in step with the route table — but the one
field that says *where the API is* says the generator's machine.

**Correction.** `servers` is generated from `config('app.url')`, with the relative `/` listed
alongside it. When the configured URL is a localhost one — or empty — the relative server is
listed **first** and the localhost entry is described as a development server, so a document
generated on a developer's machine cannot claim to say where the deployment is. Two unrelated
corrections went in with it: `x-rate-limit` now lists every bucket a route carries rather
than the first, and a route behind the re-authentication window is marked
`x-requires-recent-authentication`.

**Files.** `app/Console/Commands/GenerateOpenApi.php`, `docs/openapi.json`.

**Regression test.** `tests/Feature/OpenApiDocumentTest.php`.

**Verification.** `php artisan premier:openapi` — 79 paths, 101 operations; `servers` reads
`[{"url":"/"},{"url":"http://localhost:8000","description":"A local development server."}]`
in this container.

---

### ARC-04 · Eighty-two operations share three component schemas

| | |
|---|---|
| **Agent** | cto |
| **Severity** | P2 |
| **Status** | Fixed · `b8df342` |

`components.schemas` holds `Envelope`, `Metric` and `Error`. The other response shapes — a
customer, an order, a paged list — are written inline, per operation, 82 times. Examples are
present on 38 operations and absent on 44.

**Impact.** No consumer is broken; the document is accurate today. But a shape described in 82
places drifts in 82 places, and the test that keeps the document honest checks route parity
and descriptions, not shape consistency.

**Correction, in part.** The shapes every operation shares were lifted first, because those
are the ones a consumer reads on every response and the ones that had never been described at
all: `Meta` (paging, sorting, company scope, range, reporting currency, freshness), `Range`,
`Freshness` and `Money`. `Envelope.meta` now `$ref`s `Meta`, and `Metric` declares `basis`,
`basis_ar` and `meta`, which it had been emitting undeclared. The per-record shapes — a
customer, an order, a product — are still written inline; lifting those is a larger job and
is not what was costing anything.

**Files.** `app/Console/Commands/GenerateOpenApi.php`, `docs/openapi.json`.

**Regression test.** `tests/Feature/OpenApiDocumentTest.php` — two new tests that read the
live API rather than the document. `the_meta_every_list_shares_is_described_in_the_document`
intersects the meta keys of `/orders`, `/invoices` and `/products` and fails if a shared key
is undeclared; `a_real_metric_carries_only_the_fields_the_document_declares` walks
`/dashboard` for anything shaped like a metric and fails if it carries a field the schema
does not. The second was probed for vacuity — it sees `state, value, reason, detail,
detail_ar`.

**Verification.** `php artisan test --filter=OpenApiDocumentTest` — 5 passed, 20
assertions.

---

### ARC-05 · The range presets are implemented three times

| | |
|---|---|
| **Agent** | bi-architect |
| **Severity** | P2 |
| **Status** | Fixed · `b8df342` |

The list of date-range presets exists in three places, and two of them compute the ranges
independently:

| Where | What it does |
|---|---|
| `app/Domain/Analytics/Support/DateRange.php:70,86,115` | the authoritative definition |
| `resources/js/stores/filters.js:19` | the list, for the picker; ranges come from the API |
| `mobile/lib/state/app_state.dart:341,441` | the list **and** its own `'this_month' => (DateTime(t.year, t.month, 1), t)` |

**Impact.** The phone computes `this_month` from the device clock. FIN-03/FIN-04 fixed one
calendar day having six definitions on the server; the phone still has a seventh, and a device
in a different timezone from `Asia/Kuwait` will disagree with the server about which day a
range starts.

This is P2 rather than P1 because the phone sends the *preset name* to the server for every
figure it displays, and the server resolves it — the local computation is used only for the
label and the local filtering of an already-fetched list. But it is a definition of "this
month" living on a device the business does not control.

**Correction.** The phone sends the preset by name. `recordQuery` emits `range`, and dates
only for a custom range; `window()` survives for labels alone and says so. On the server,
`Http\Support\RequestedRange` turns a preset into the two dates `DateRange` defines, and the
four endpoints that accepted `range` — orders, invoices, purchase orders and exports — all
resolve it through that one place instead of each validating its own list. An unknown preset
is now a 422 rather than something quietly ignored.

**Files.** `app/Http/Support/RequestedRange.php`,
`app/Http/Controllers/Api/V1/{Order,Invoice,PurchaseOrder,Export}Controller.php`,
`mobile/lib/state/app_state.dart`, `mobile/lib/data/repositories.dart`,
`mobile/lib/ui/screens/exports_screen.dart`.

**Regression test.** `tests/Feature/Analytics/BusinessDayBoundaryTest.php` —
`a_preset_names_the_same_days_to_a_list_as_it_does_to_a_figure` travels to 2026-07-03 Kuwait
and asserts `?range=last_month` and `?from=2026-06-01&to=2026-06-30` return the same records;
plus the unknown preset and the precedence of a preset over explicit dates.
`mobile/test/purchasing_test.dart` asserts the phone sends the name, not dates it worked out.

**Verification.** `php artisan test --filter=BusinessDayBoundaryTest` — 9 passed, 32
assertions. `flutter test` — 136 passed.

---

### ARC-06 · nginx cancels its own security headers for `/build/`

| | |
|---|---|
| **Agent** | devops |
| **Severity** | P2 |
| **Status** | Fixed · `240bef2` |

`infrastructure/nginx/*.conf`:

```nginx
location /build/ {
    expires 1y;
    add_header Cache-Control "public, immutable";
    try_files $uri =404;
}
```

In nginx, `add_header` in a nested block **discards every inherited `add_header` from the
parent**. The security headers set at server level therefore do not apply to anything under
`/build/` — which is every JavaScript and CSS file the dashboard loads.

**Impact.** The application's own responses carry the headers —
`the_dashboard_page_carries_its_security_headers` and `api_responses_carry_the_headers_too`
pass, because those come from PHP via `SecurityHeaders` middleware. The static assets do not.
`X-Content-Type-Options: nosniff` is the one that matters for a `/build/` asset.

**Correction.** The five headers are repeated verbatim inside `location /build/`, with a
comment at both sites saying why the repetition is not an accident.

**Files.** `infrastructure/nginx/premier.conf`.

**Regression test.** `tests/Feature/Access/HardeningTest.php` —
`every_nginx_block_that_sets_a_header_sets_the_security_ones_too` parses the file by brace
depth and fails for any block that sets a header without setting all five. Checked against
the old configuration before the fix: it failed, naming `/build/` and the five missing
headers.

**Verification.** `php artisan test --filter=HardeningTest` — passes. nginx itself is not
installed in this container, so this is a check of the file, not of a served response.

**Note.** This is in a compose file that has never been built or run. It is a real defect in a
file nobody has executed.

---

### DB-11, DB-12, DB-13 · Index work sized for data nobody has measured

| | |
|---|---|
| **Agent** | dba |
| **Severity** | P3 |
| **Status** | Accepted · measured at volume 2026-12-15 · DB-13's margin is now 1.3× |
| **Report** | `DATABASE_PERFORMANCE_AUDIT.md` §4 · `docs/v2/PERFORMANCE.md` §9 |

- **DB-11** — four indexes exist that no current query plan uses.
- **DB-12** — `removed_at` is indexed per table and never composite with `company_id`, so the
  two predicates that always appear together are served by two index scans.
- **DB-13** — global search is six `ILIKE '%term%'` scans; a leading wildcard cannot use a
  B-tree index, and `pg_trgm` is the answer when it stops being fast enough.

**Why these are accepted rather than fixed.** Every mirror in this repository holds demo
data. Global search is 27 ms at p95 on it, and `DATABASE_PERFORMANCE_AUDIT.md` §4 makes the
argument against acting anyway: *"a trigram index sized for data nobody has measured is a
guess, and DB-11 above is already a list of four indexes built on exactly that kind of
guess."* Adding a guessed index while one of the three findings is *about* guessed indexes
would be incoherent, and dropping the four is a migration that would have to be reasoned
about again the first time a real query plan is available. §50 of the V2 brief asks for
measured performance against a stated dataset; there is no such dataset until OWN-03 and
OWN-04 are done.

**The condition for reopening.** Once the mirror holds the owner's real volumes: re-run the
benchmark in `DATABASE_PERFORMANCE_AUDIT.md` §2, read the plans, and then decide all three
together — a trigram index on the searched columns, a composite `(company_id, removed_at)`
where the plans show two scans, and the removal of whichever of the four indexes is still
unused.

**Half of that condition is now met (2026-12-15).** `docs/v2/PERFORMANCE.md` measures the
product against a 1,209 MB mirror of three million rows — production *volume*, though not the
owner's data — and the plans were read. What it changes:

- **DB-13 is now a justified index rather than a guessed one.** Global search measured 27.7 ms
  at p95 on the demo dataset, a margin of 18× against the 500 ms target. At production volume
  it is **363–393 ms at p95, a margin of about 1.3×**. It still passes, and it is one dataset
  growth away from not passing. `pg_trgm` on the searched columns should be added with the next
  index migration; it was not added in that pass because the pass was a measurement and adding
  it is a migration.
- **DB-11 and DB-12 are unchanged.** Whether four specific indexes are unused, and whether
  `(company_id, removed_at)` deserves to be composite, are questions about the owner's access
  patterns rather than about volume. The plans read at volume were read against generated
  statistics. Both stay accepted on the original reasoning.

The larger finding of that measurement is not an index at all: eleven of the twelve
over-target cases are the per-cell currency fold in PHP, and `docs/v2/PERFORMANCE.md` §4 and
§12 carry it.

---

### UI-12 · The sidebar ended mid-page

| | |
|---|---|
| **Agent** | web-designer |
| **Severity** | P3 |
| **Status** | Fixed · `b8df342` |
| **Report** | `WEB_UI_UX_AUDIT.md` |

**Evidence.** `.nav` was `height: 100vh` and `position: sticky`. `100vh` measures the
viewport, not the document, so on any page taller than the window the sidebar's surface and
its border stopped partway down and the rest of the column was page background. Reproduced in
a full-page screenshot of a long table.

**Correction.** The brand and the scroll area moved into a `.nav__inner`, which carries the
sticky positioning and the viewport height; `.nav` itself is `align-self: stretch`, so its
surface and border run the full height of the document. Inside the narrow-screen drawer the
inner element is `position: static; height: 100%`, so the drawer behaves as it did.

**Files.** `resources/js/components/SideNav.vue`.

**Verification.** Photographed before and after at the bottom of a long page, in English
light and Arabic dark; and at 420×880 with the drawer open, to confirm the drawer still
scrolls inside itself over its scrim. This is a rendering defect with no server behaviour to
assert, so it has a picture rather than a regression test.

---

### MOB-03 · The screenshot harness drew Material icons as empty boxes

| | |
|---|---|
| **Agent** | mobile-designer |
| **Severity** | P3 |
| **Status** | Fixed · `240bef2` |
| **Report** | `MOBILE_UI_UX_AUDIT.md` |

**Evidence.** Flutter's widget tests ship with a font that has no glyphs, so every icon in
all 92 golden shots rendered as a box. The app was fine; the pictures used to check it were
not — which is the worse of the two, because it is the pictures that are read.

**Correction.** `test/screen_shots.dart` loads `MaterialIcons-Regular.otf` from the SDK's own
`bin/cache/artifacts/material_fonts/` before shooting.

**Files.** `mobile/test/screen_shots.dart`.

**Verification.** `flutter test --update-goldens test/screen_shots.dart` — the icons render.
The shots are not committed; they are regenerated on demand.

---

### REL-01 · Store assets

| | |
|---|---|
| **Agent** | release |
| **Severity** | P2 |
| **Status** | Partly fixed · `b8df342` — the rest is blocked, see below |
| **Report** | `RELEASE_READINESS.md` |

**Evidence.** The listing text was written. The app icon was still Flutter's own, there was
no privacy-policy page, no store screenshots and no signing keys.

**Fixed: the icon.** `tools/icons/make_icons.py` draws the mark — the same white P on the
dashboard's `--hero` gradient that the web sidebar shows — from geometry rather than from a
typeface, so the letterform does not depend on which fonts a machine has. It writes all
fifteen iOS slots as opaque RGB (iOS rejects an alpha channel and applies its own corner
mask), the five legacy Android launcher sizes, the five adaptive foreground layers at 108dp
with the mark inside the 72dp the system guarantees is visible, and the two store PNGs under
`docs/brand/`. `mipmap-anydpi-v26/ic_launcher.xml` adds the adaptive icon with a gradient
background drawable and a `monochrome` layer for Android 13's themed icons. Inspected at
actual size from 20px up, and at 8× magnification to confirm the counter does not close.

**Fixed: the privacy policy.** Both stores require one at a URL their reviewer can open, and
a reviewer has no account here. `GET /legal/privacy` serves it — a page of its own, not a
route in the single-page application, so it needs no bundle and makes no API call. The text
lives in `docs/legal/privacy.{ar,en}.md` and is rendered from there, so there is one copy to
keep current rather than one in the repository and another pasted into a store console. The
web Settings page and the phone's About card both link to it. It describes what this product
actually does: read-only against the operator's own Odoo, no analytics, no advertising
identifier, no third party, push notifications that carry no figures, and the two places data
leaves the operator's systems — the notification services, and whichever app the user picks
when sharing an export.

**Files.** `tools/icons/make_icons.py`, `docs/brand/`, `docs/legal/`,
`mobile/ios/Runner/Assets.xcassets/AppIcon.appiconset/`,
`mobile/android/app/src/main/res/{mipmap-*,mipmap-anydpi-v26,drawable}/`,
`backend/app/Http/Controllers/LegalController.php`, `backend/resources/views/legal.blade.php`,
`backend/routes/web.php`, `backend/resources/js/pages/SettingsPage.vue`,
`mobile/lib/ui/screens/settings_screen.dart`.

**Regression test.** `tests/Feature/Access/HardeningTest.php` — three tests: the page is
served without a token in both languages with the right `dir`; the language picks a filename
off a list, so `?lang=../../.env` is not a file read; and the page carries no boot payload and
no script, signed in or not.

**Verification.** `php artisan test --filter=HardeningTest` — 15 passed, 86 assertions.
Rendered and read at 900px and at 390px, Arabic light and English dark; no console errors.
The phone's About card photographed in all four combinations.

**Still blocked.** Store screenshots have to come off the application running on a device or
a simulator — the 96 shots in this repository are widget-test renders, which is the right
tool for checking a layout and the wrong one for a store listing, and saying otherwise would
be the kind of claim §56 forbids. That needs OWN-08. Signing keys are secrets: a release key
generated into a repository is a release key that has to be thrown away, so both the Android
keystore and the Apple certificates stay with the owner.

---

### REL-02 · The Flutter app has no Firebase SDK, so push cannot be received

| | |
|---|---|
| **Agent** | release |
| **Severity** | P2 |
| **Status** | Blocked · OWN-07 |
| **Report** | `RELEASE_READINESS.md` |

The server side is built and tested: rules, detectors, quiet hours, the daily cap, the
dispatch job with its retries, and a payload that deliberately carries no figures (NTF-01).
The device side stops at registration — the app asks for a token it has no way to obtain.

**Why it is blocked rather than open.** Adding `firebase_messaging` means adding a
`google-services.json` and an `APNs` key, both of which come from a Firebase project tied to
an Apple Developer account. Neither exists, neither can be created from here, and an SDK
wired to configuration that does not exist cannot be run, tested or photographed — it would
be code added to make a checklist look finished. The brief's own rule applies: never mark an
unverified build as successful.

**What unblocks it.** OWN-07: a Firebase project with an APNs key uploaded. Then the
dependency, the token registration against the endpoint that already exists, a foreground and
a background handler, and a test on a real device — none of which is large.

---

### FIN-05 · Four mirror tables carry a converted-amount column nothing ever writes

| | |
|---|---|
| **Agent** | accountant |
| **Severity** | P2 |
| **Status** | Fixed · the API no longer publishes the column; the schema decision is deferred |

**Evidence.** Building the payments list, the first captured fixture came back with
`"amount_company": ""`. `payments.amount_company` and `payments.rate_to_company` are declared
in the schema and are **null on all 746 rows** in the development database; neither
`PaymentMapper` nor `DemoDatasetGenerator` writes either one. `rate_to_company` is the same
never-written column on three more mirror tables: `sales_orders`, `invoices`,
`purchase_orders`.

**Impact.** Two ways to show the owner a wrong number. Sorting the payments list by
`amount_company` would have ordered 746 rows by null — a list that looks sorted and is not.
Publishing the field would have put an empty string where a converted amount belongs, which a
reader takes for zero.

**Correction.** `PaymentController::present()` emits neither field, and the `amount` sort
targets `payments.amount` — the figure that is actually written. The list's `meta` carries, in
both languages, the reason there is no total: *"Each amount is in the currency it was paid in,
so amounts here cannot be added together. The converted collections total is on the finance
summary."* The converted figure the owner wants is computed by the analytics engine from the
rates table, and the finance screen is where it already lives.

**The schema is left alone.** Dropping four columns across four tables is a migration against
a wider question — whether conversion should ever be denormalised onto the mirror — and that
question belongs with the Business Intelligence Engine, not with a payments list.

**Files.** `app/Http/Controllers/Api/V1/PaymentController.php`.

**Regression test.** `tests/Feature/Finance/PaymentTest.php` —
`no_converted_amount_is_published_because_nothing_writes_one` asserts the two keys are absent
from the response *and* that no row has a non-null `amount_company`, so if something ever
starts writing one the test fails and says to publish it.

**Verification.** `php artisan test --filter=PaymentTest` — 14 pass, 61 assertions.

---

### UI-14 · In Arabic, the status chip ran into the record number on every record list

| | |
|---|---|
| **Agent** | mobile-designer |
| **Severity** | P3 |
| **Status** | Fixed |

**Evidence.** `mobile/test/shots/orders-ar-light.png`, rendered before the fix, reads
`مؤكدS0200348` — the chip and the number with no space between them. The row's title is a
`Row` of `Expanded(Text)` then `StatusChip` and nothing between. In English the number is
short, so the `Expanded` leaves a gap by accident; in Arabic the text is laid out from the
other edge and ends flush against the chip. Five lists shared the defect: orders, invoices,
purchase orders, and the two added in this pass.

**Impact.** Cosmetic, hence P3 — but it is the sort of defect that only ever appears in the
default locale, which is why it survived a cycle.

**Correction.** `const SizedBox(width: 10)` between the two, in all five.

**Files.** `mobile/lib/ui/screens/list_screens.dart`,
`mobile/lib/ui/screens/logistics_screens.dart`,
`mobile/lib/ui/screens/purchase_orders_screen.dart`.

**Verification.** Re-rendered and looked at: `orders-ar-light.png`, `payments-ar-light.png`,
`payments-ar-dark.png`, `deliveries-ar-light.png`.

---

### UI-15 · A record table on a phone-width browser scrolls its money column off-screen

| | |
|---|---|
| **Agent** | web-designer |
| **Severity** | P3 |
| **Status** | Open · deliberately, and app-wide |

**Evidence.** The payments list photographed at a 414 px viewport shows number, partner and
date; the amount is off the right edge and reached by scrolling the table sideways. Every
record list on the web behaves this way.

**Impact.** On a phone browser the figure the page exists to show is the one not visible.
Low, because the phone application shows these same records as cards with the amount on the
face of each — the web at 414 px is the fallback, not the intended reading.

**Why it is open.** `DataTable` already carries `overflow-x: auto`, edge-shadow gradients and
a comment recording that horizontal scroll was chosen over truncation. Converting the record
lists to stacked cards below a breakpoint overturns an app-wide decision taken deliberately,
and it would be wrong to overturn it inside a pass about payments and deliveries.

**What would close it.** A single responsive treatment applied to `DataTable` itself —
priority columns that survive the breakpoint and the rest folded into an expandable row — so
every list changes together and none of them diverges.

---

## Second cycle, third pass — 2026-12-15

Three findings were left out of scope when the bidirectional-text pass was run, and are
recorded here with what was done about each.

### BIDI-01 · A figure in Arabic prose was isolated on the clients and not on the server

| | |
|---|---|
| **Agent** | web-designer, mobile-designer |
| **Severity** | P2 |
| **Status** | **Fixed** |

The clients were taught to isolate every figure they put into prose. The insight detectors
build their own sentences on the server and send both languages to both clients, and four of
the six were interpolating a per-cent sign, an ISO date or a threshold straight into Arabic
text. In right-to-left prose the bidirectional algorithm reorders those: a per-cent sign
migrates to the other end of the number, and `2025-12-29` paints as `29-12-2025`, which is a
readable date and the wrong one.

`Figures::inline()` already existed for exactly this and was simply not being called.
`Concentration`, `MarginCompression`, `Receivables` and `RevenueShift` now call it — the fourth
was not on the original list and is the same defect. `AnomalousPeriod` and `StaleData` were
already correct.

English prose is deliberately left plain. A left-to-right figure inside left-to-right prose is
never reordered, and an insight title travels into a push notification, where invisible
characters would be weight for nothing. `ReceivablesInsightTest` pins both halves of that
choice.

**Verified.** `InsightEngineTest::no_percentage_or_date_lands_outside_an_isolate_in_arabic_prose`
asserts the property by subtraction — strip everything between an opening isolate and its close,
and neither a per-cent sign nor an ISO date may remain — so it holds for call sites that do not
exist yet. Reverting one of the four fixes fails it; the file was restored byte-identical
afterwards.

### BIDI-02 · A missing month was named as a timestamp, unisolated

| | |
|---|---|
| **Agent** | forecasting-expert |
| **Severity** | P3 |
| **Status** | **Fixed** |

`ForecastEngine` names the buckets it could not measure, so a reader can see which months a
refusal or a trimmed fit is about. The names came out as the engine grouped them —
`2025-04-01 00:00:00` — and went into Arabic prose without an isolate. Two defects in one
string: a time of day that says nothing about a missing month, and three runs of digits that
bidi reorders.

Midnight is now dropped and the list isolated. A bucket that really is an hour keeps its hour,
because then the hour is the information.

**Verified.** `ForecastIntervalTest::a_missing_month_is_named_as_a_month_and_isolated_in_the_arabic_sentence`.
Reverting the trim fails it; the file was restored byte-identical.

### MET-01 · `settled_amount` is declared additive, and that is correct

| | |
|---|---|
| **Agent** | accountant, bi-director |
| **Severity** | P2 raised, **not upheld** |
| **Status** | **Closed — declaration kept, disclosure added** |

The finding was that `settled_amount` is declared `ADDITIVE` while its expression is
`SUM(f.amount_total_signed - f.amount_residual_signed)`, half of which is a balance — so it
should be semi-additive, and marking it so would make `invoiced_over_time` fail the grain guard.

**It was examined and the declaration is right.** The class is not about which columns a figure
is built from; it is about what the figure is attributed to. `outstanding_balance`, built from
the same residual column, is semi-additive because a balance belongs to a *date*, and adding it
across dates counts the same money once per date. `settled_amount` belongs to the *invoice*, and
an invoice falls in exactly one bucket however the period is cut, so the parts add to the whole.
The grain guard's own message — *"the same stock would be counted again on every date"* — does
not describe this figure.

Marking it semi-additive would have forbidden the time grain outright, taking away the
collection-trend panel and `invoiced_over_time`, to prevent an error that does not occur.

**What was real.** The figure is summable but *not stable*: the residual is read as of now, so
this month's answer for last March is not last month's answer for last March. Nothing said so.
The description and its Arabic now name it a cohort figure and say the answer moves, on both
`settled_amount` and `collection_rate`, and `docs/v2/METRIC_REGISTRY.md` is regenerated from the
registry.

**Verified.** `MetricAdditivityTest` measures the claim rather than asserting it: three invoices
in three months, cut two ways, and the monthly parts sum to the period total; each invoice lands
in exactly one month; and the balance beside it is still refused a time grain.

### A note on the evidence in that pass

Four of the pass's own verdicts came back `holds=false`, and every one was a defect in the
*record* rather than in the code: a compiler error quoted at a line that is blank, a golden
image reported unchanged whose checksum had changed, an Arabic string quoted at ninety
characters where the measure prints eighty, and a rendering claim naming no command. The code
changes were right in all four cases and were not re-made.

That is the second time in this project that a reported citation has not survived being
checked. §6 of the V2 brief asks that it not happen again, and the control that caught it is
the one to keep: every verdict was re-derived from the files rather than read back from the
report that claimed it.

One figure of my own belongs in the same list. I reported that a request-scoped memo took the
insights endpoint from 44 statements to 12 and that 41% of its SQL time was repeated work. It
does not reproduce: measured by turning the memo off, it is 26 statements against 24.
`docs/v2/PERFORMANCE.md` §7.4 carries the correction, and the docblock that repeated the claim
was rewritten.

---

## Second cycle, fourth pass — 2026-12-15

The audit's C3 — "two financial engines, one label" — and what looking into it turned up. Two of
the six findings here were on nobody's list, and one of those is a P0.

### MET-02 · Two different metrics published one label, in both languages

| | |
|---|---|
| **Agent** | cfo, bi-director, auditor, accountant, data-analyst |
| **Severity** | P1 |
| **Status** | **Fixed** |

Five reviewers read §8 and §59's "never introduce duplicate financial calculation engines"
and recommended merging `FinanceMetrics::grossProfit()` into the BI engine's `gross_profit`.
Measured, that recommendation was wrong and the finding underneath it was right.

The two are not duplicate arithmetic. One reads posted journal entries, the other confirmed
sales order lines; they attribute a trade to different dates, read different currency columns,
and only the second can be grouped by product, brand, category, customer or salesperson — which
§9's rankings require. The first cannot be grouped below the company at all, because `FactSource`
declares seven fact sources and `accounting_entry_lines` is not one of them. Merging them would
have deleted a required capability.

What was real is that **both published `Gross profit` and `إجمالي الربح`, byte for byte**, while the
dashboard drew one and the Sales screen drew the other. Each label now names its basis —
*(books)* / *(حسب الدفاتر)* against the ledger figure, *(orders)* /
*(حسب أوامر البيع)* against the sales-line figure — in `KpiDefinitions`, in `MetricRegistry`,
in both web locale files and in the Flutter strings, which is every place either reaches a screen.

The sales-line label first went out as *(items sold)*, which an adversarial check on the fact
source showed was still wrong: the expression multiplies `purchase_price` by `product_uom_qty`,
the quantity **ordered**. `qty_delivered` and `qty_invoiced` are separate columns that the sync
carries and the registry publishes as separate metrics, and neither enters this one. An order
confirmed in June and shipped in July is wholly in June here and wholly in July in the books,
which is the largest of the divergences and was not on the original finding. The label and both
descriptions now say ordered.

`docs/v2/PROFIT.md` is the single authoritative source §8 asks for, and states plainly that the
two **cannot be reconciled from this mirror**: a cost-of-goods journal entry keeps no link back
to the document it came from, and the two engines book the same trade in different months.

**Verified.** `tests/Feature/Analytics/ProfitBasisTest.php` — 8 tests, 52 assertions. One trade
entered both ways agrees at 7,500.000 on both engines, and all five metric ids the two registries
share agree on it. Four tests then add one ordinary business event each and show which figure
moves: an uncosted line, a cost posted a month late (12,800.000 against 8,300.000), a write-off to
cost of goods (7,000.000 against 7,500.000), and a period whose only cost entry slipped out of it,
which the books **refuse** rather than overstate.
`the_two_figures_do_not_publish_under_one_label` failed against the code as it stood and passes now.

### FIN-06 · A foreign-currency invoice was read as if its amount were in the customer's currency

| | |
|---|---|
| **Agent** | auditor (while checking an unrelated claim), currency-specialist |
| **Severity** | **P0** |
| **Status** | **Fixed** |

The accounting mirror's `*_signed` columns are in the **company's** currency — the migration says
so in as many words. Six aggregations in the customer and supplier directories summed them while
naming `currency_code`, the **document's** currency, as the currency to convert from. Where the two
differ, every receivable, payable, invoiced total and ageing bucket on those pages was wrong by the
exchange rate, in whichever direction the rate ran.

Measured, before the fix, on one invoice a company that books in dirhams raised on a customer
in dinars: asked in dinars the customer page said **1,225.000** where the truth is **100.000**;
asked in dirhams it said **15,006.25** where the truth is **1,225.00**. The figure was not off by
rounding. It was the rate applied a second time.

All six sites now name `company_currency_code`, each with the migration cited beside it.
`moneyByIdentity()` takes the column as a parameter rather than assuming it.

**Verified.** `tests/Feature/Analytics/SignedAmountCurrencyTest.php` — 4 tests, 28 assertions, over
the customer detail page, the customer list, the dashboard's own revenue figure and the supplier
list. All four **failed against the code as it stood**, with the wrong figures above in the failure
output, and pass now. The full backend suite — 1,284 tests — passes with them.

This one was found by pulling on an audit claim that was overstated in a different direction, and
it is the strongest argument in this tracker for checking a finding rather than filing it.

### UI-16 · On the web, moving the tax basis left the engine's tax presentation behind

| | |
|---|---|
| **Agent** | web-designer, tax-specialist |
| **Severity** | P2 |
| **Status** | **Fixed** |

The filter store keeps two related fields: `tax`, which the BI engine reads, and `taxBasis`, which
the KPI endpoints read. `setTax()` always kept `taxBasis` in step. `setTaxBasis()` did not keep
`tax` in step — and the global filter sheet, which is the control a person actually uses, calls
`setTaxBasis()`. So changing the basis moved the cards and left every table and chart drawn by the
BI engine on the previous presentation, with nothing on screen to say they disagreed. Flutter always
set both and was never affected, which is how the asymmetry survived.

One line, plus the reason it is there.

**Verified.** Two tests in `resources/js/stores/filters.test.mjs`, one per direction, the second
looping all four presentations. Reverting the line fails the pair; the file was restored
byte-identical afterwards (md5 `d554f995024ac6c74dda4d009be808b3`). 114 web tests pass.

### MOB-04 · A basis sentence printed as a dictionary key on the handset

| | |
|---|---|
| **Agent** | mobile-designer |
| **Severity** | P2 |
| **Status** | **Fixed** |

A metric's basis arrives as one of two shapes: a short code such as `current_standard_cost`, which
the client is meant to translate, or a whole sentence already written in the reader's language,
such as *"Computed over the 112 of 141 lines that carry a cost (79%)."* `MoneyText.vue` has always
handled both and says so in a comment — a code has no spaces in it, which is the whole distinction.

Flutter handled one shape per widget, and picked a different one in each. The KPI tile looked every
basis up as a key, so a sentence rendered as `metric.basis.Computed over the 112 of 141…` — in
English, in both locales, because the lookup fell through to returning its own key. The analysis
table printed every basis raw, so a code rendered as `current_standard_cost`. Both were wrong, in
opposite directions, on the same data.

The rule now lives once, in `Metric.basisText()`, and both widgets call it.

**Verified.** `test/statistics_test.dart` — a sentence passes through unchanged in both languages
with no `metric.basis.` prefix, a code resolves through the dictionary, an unknown code degrades to
the generic note, and an absent basis renders nothing. Removing the space rule fails it with
`Expected: 'Computed over the 112 of 141 lines (79%)…' Actual: 'Estimate'`; the file was restored
byte-identical (md5 `21523e932cf58601828f8c96c94ba892`). 417 Flutter tests pass.

### MET-03 · A three-tier cost basis was documented for two cycles and never built

| | |
|---|---|
| **Agent** | cfo, inventory-accountant, qa |
| **Severity** | P2 |
| **Status** | **Fixed by withdrawing the promise** |

`docs/KPI_DEFINITIONS.md` promised that the cost behind gross profit resolved through three tiers
— posted COGS, then stock valuation layers, then the product's current standard cost — with "the
method actually used returned with the value", a `verified`/`estimated` flag, and an **Estimated**
badge with a tooltip on the third. One tier is built. No endpoint returns a method, no card renders
that badge, and none ever will.

The promise has been deleted rather than implemented, and the reasoning written down:

* **Tier 2 is not built, and is not unbuildable.** `stock.valuation.layer` is named in
  `config/odoo.php`'s optional-model list, which the capability probe reads — an earlier draft of
  this finding said the model was unavailable, which was wrong. Nothing maps it, syncs it or stores
  it. Building it is a sync change nobody has needed.
* **Tier 3 is refused on purpose.** `product_company_costs` holds one row per product per company
  and the sync upserts `standard_price` over it every run. It has no history at all, so tier 3
  would be today's cost wearing a historical label — the one substitution §16 names outright.
  `FinanceMetrics` says so in the code and returns `no_cost_basis` instead.

The same section also wrote the formula over `net_invoiced_sales`, a revenue base **neither** engine
uses: the ledger figure is credits less debits on income-classified accounts. That is corrected too.

A document promising a badge that will never render is the same defect as two figures sharing a
label, and deleting a promise you have decided not to keep is a legitimate answer to it. What is
**not** closed is whether `sale.order.line.purchase_price` is still the cost as at the sale; that is
a property of the Odoo instance, now stated as open in `docs/v2/PROFIT.md` §6 and listed under the
owner's side below. Three other documents repeating the stronger claim were corrected with it.

### MET-04 · The most-used metric in the product was an order figure wearing an accounting word

| | |
|---|---|
| **Agent** | bi-director, cfo, accountant |
| **Severity** | P1 |
| **Status** | **Fixed** |

Found while fixing MET-02, by asking whether anything else was labelled the way gross profit had
been. The BI engine's `revenue` — behind every chart, ranking, export column and AI answer in the
product that mentions money — is `SUM(price_subtotal)` over **confirmed order lines**, and it was
labelled `Revenue` / الإيراد. Beside it, `invoiced_total`, which reads posted invoices, was
labelled `Invoiced total`. The order figure wore the accounting word; the accounting figure did
not.

`docs/KPI_DEFINITIONS.md` has said since the first cycle that confirmed order value is "an
operational measure, not revenue" and that the two must never be added. **The registry's own
description said so too** — "the value of confirmed order lines" — and the label contradicted it.
A description that has been right for two cycles and changed nothing is worth recording as its
own lesson: a reader of an exported column header never sees a description.

Fixed in three places. Six registry labels name the basis — `revenue`, `revenue_incl_tax`,
`sales_tax`, `gross_sales`, `revenue_with_cost`, `revenue_per_customer` — in both languages. On
the Customers page, where an order figure sat directly beside an invoiced one, the clients' own
labels changed with them, and so did the RFM monetary dimension, which reads the same orders.
And `collections`, published by both engines from two genuinely different sources — the bank and
cash accounts on one side, the payments register on the other — now says *(books)* on the ledger
side, matching the profit convention.

Two shared ids were examined and deliberately **not** relabelled. `order_count` is counted by both
engines over the same orders, so one label over it is honest. `average_order_value` is computed by
both from the same orders on the same dates, at different grains, which makes it the one place in
this product where §8's charge of a *duplicated* calculation is arguably right rather than a
misreading — and the answer to a duplicate is a test that the two agree, not a longer label.

**Verified.** `tests/Unit/Intelligence/MetricBasisLabelTest.php` — 3 tests, 23 assertions, written
as properties rather than lists so a metric added next year is held to them: every money or
per-cent figure read from order lines names its basis; the Arabic label names it whenever the
English one does; and no money figure is published by both engines under one label, with the one
exemption named in the code and tied to the test that covers it. Each rule was reverted in turn and
each failed as it should; both files were restored byte-identical afterwards. Nine export, AI and
report assertions moved with the labels, which is itself the evidence that those labels reach a
spreadsheet column and an AI answer.

## Second cycle, fifth pass — 2026-12-15

The audit's C5 — "the tax switch does not reach everything it claims" — and, again, what looking
into it turned up. Four of the seven were on the audit's list. Three were not, and one of those
three had been quietly making two mobile assertions pass against a snapshot of the application as
it used to be.

### AUD-13 (remainder) · The invoiced and billed tiles never followed the tax switch at all

| | |
|---|---|
| **Agent** | tax-specialist, accountant, cfo |
| **Severity** | P1 |
| **Status** | **Fixed** |

A customer card shows what was ordered beside what was invoiced. The ordered figure followed the
tax switch; the invoiced figure was always read from `amount_total_signed`, the gross column. On a
single trade of 100.000 net and 5.000 tax the card read **100.000 ordered against 105.000
invoiced** — which looks like overbilling and was a difference of basis. The supplier card did the
same with what was billed.

Odoo signs both bases into the company's books, so there was nothing to compute: only a column to
choose. Both tiles now read `$context->includeTax ? '…total_signed' : '…untaxed_signed'`, which is
the pattern `FinanceMetrics::netInvoicedSales()` has used since it was written — the fix aligns the
directory tiles with the engine that was already right rather than inventing a second way.

**Verified.** `tests/Feature/Analytics/InvoicedTaxBasisTest.php`, four tests and 22 assertions: the
customer card on both settings, the supplier card on both, and — for §11's *"do not apply the switch
inappropriately"* — that cash collected and the open balance do **not** move with it. Before the
fix three of the four failed, measuring 105.000 where the ordered figure beside it said 100.000.
Reverting the customer column fails the pair again; the file was restored byte-identical (md5
`0c70618673af0132b6ddfb7b8e5beb21`).

A second defect surfaced while verifying this one. `SupplierDirectoryTest::bill()` wrote
`amount_total_signed` and left `amount_untaxed_signed` at its default of zero, so once the tile read
the net column the billed figure measured **0.000** against an expected 8000.000. The fixture, not
the fix, was wrong: a bill carrying no tax must read the same on either basis. `CustomerDirectoryTest`
had the same gap and did not fail only because it never asserted the invoiced tile at all. Both
fixtures now write both bases. A fixture that describes half a record is a test that passes for the
wrong reason, and this one would have hidden the next change to either column.

### ANA-03 · A Top-N ranking under "including tax" was an alphabetical list

| | |
|---|---|
| **Agent** | data-analyst, bi-director, tax-specialist |
| **Severity** | P1 |
| **Status** | **Fixed** |

The tax switch renames the column being sorted on: a request to rank by `revenue` while the switch
reads *including tax* is answered with `revenue_incl_tax`. `QueryEngine::sortRows()` has always
resolved that. `ComparisonEngine::sortPairs()` did not — so ranking a comparison by revenue found
nothing in any row, every pair tied, and the tie-break by label turned the ranking into an
alphabetical list.

Not an error, not an empty answer, not a refusal: a plausible table in the wrong order, which is the
worst of the available failures, because nothing on screen says the ranking is not a ranking. The
same question answered correctly with the switch off, which is how it went unnoticed.

**Verified.** `tests/Feature/Intelligence/ComparisonTaxRankingTest.php`, four tests and 15
assertions, over a fixture that deliberately inverts the two orders: by June revenue Zahra 90 >
Marsa 50 > Aseel 20, alphabetically Aseel, Marsa, Zahra. Before the fix the engine returned
`['Aseel Pharmacies', 'Marsa Hospital', 'Zahra Medical Group']`. The tests cover the control
(excluding tax), the gross reading, a single-row page under both presentations — a Top-1 that is not
the top is the version a reader would never catch — and ranking by movement, both absolute and
percentage.

### TAX-07 · A gross revenue sat beside a net average, and nothing said so

| | |
|---|---|
| **Agent** | tax-specialist, bi-director, data-analyst, cfo |
| **Severity** | P2 |
| **Status** | **Fixed** |

Only two figures have a gross sibling recorded against them anywhere in Odoo: `revenue` and
`invoiced_total`. Every other money figure is computed from a net column and cannot follow the
switch — average order value, average selling price, gross margin, gross profit, cost of sales,
discounts, returned value. The report `sales_by_customer` carries five metrics and is the plain
case: under *including tax* its revenue turns gross while its average order value, profit and margin
stay net, all five correct, the basis unstated.

`MetricDefinition` has carried a `$taxBasis` field since the registry was written, serialised to the
API as `tax_basis`, with no docblock saying what its values mean. Eighteen of the thirty-one money
and percentage figures left it at its default of `none`, and **nothing anywhere read it**. The
vocabulary to say which side of tax a figure was on existed and was never spoken.

So: the field is documented; the eighteen now declare `net` or `gross` honestly, derived from the
column each actually reads; `delivery_rate` (a ratio of quantities) and `inventory_value` (stock at
cost) stay `none` deliberately. It is read in three places, which are the three places a reader
meets a figure — the Data Explorer on the web, the Data Explorer on the handset, and the footer of
an exported file. `docs/v2/METRIC_REGISTRY.md` also gained a **Tax** column: the brief asks every
metric to declare its tax behaviour, and the one document that calls itself authoritative omitted it.

**Verified.** Four places, because the rule has four readers:

* `QueryEngineTest::a_money_figure_with_no_gross_basis_stays_net_and_declares_that_it_did` — 16
  assertions, by figure as well as by declaration: revenue moves 167.000 → 175.350, the average
  order value and the margin do not.
* `tests/Feature/Reporting/TaxPresentationNoteTest.php` — the export footer names them, in both
  languages (7 tests, 25 assertions).
* `resources/js/lib/analysis.test.mjs` — `figuresThatStayNet()`, 7 tests covering the net reading
  (silent), the three gross readings, a figure tax never enters, Arabic labels, and a catalogue miss.
  The rule lives in `lib/analysis.js` rather than inside the page because the web has no
  component-rendering harness, and a rule in a page is a rule with no test.
* `mobile/test/statistics_test.dart` — three widget tests on the real Explorer screen, English and
  Arabic, plus the net-reading control.

Each was reverted and failed: the web pair by 4 tests, the mobile pair by 2 with the control still
passing. Files restored byte-identical (`analysis.js` md5 `590fd602062a4ed16111bebad6eb2ccd`,
`analysis.dart` md5 `e379a35dbd9e53d91b5d16b8aa3f65e5`).

### TAX-08 · An Arabic export footer printed an English machine code

| | |
|---|---|
| **Agent** | tax-specialist, web-designer |
| **Severity** | P2 |
| **Status** | **Fixed** |

`ReportFile::notes()` appended the presentation's internal value, so the footer of every Arabic
export read `عرض الضريبة: tax_only` — an English identifier inside an Arabic sentence, in the one
artefact that outlives the screen it was generated from. `TaxPresentation::labels()` has carried
*Tax only* and *الضريبة فقط* since the switch was built.

**Verified.** Two of the seven tests in `TaxPresentationNoteTest`, one per language, each asserting
both that the label is present and that the raw code is absent. Restoring the raw code fails three
tests; `ReportFile.php` was restored byte-identical (md5 `0ecda275f72d0d2af30c3ce466feb737`).

### TAX-09 · A report that ignores the switch said nothing at all

| | |
|---|---|
| **Agent** | tax-specialist, cfo |
| **Severity** | P2 |
| **Status** | **Fixed** |

The audit reported this as "the matrix says refused, the code silently ignores". Half right, and the
half that was wrong matters. There are two paths, and they behave differently on purpose:

* `SavedReport::options()` **does** throw `InvalidAnalyticsQuery` when a stored definition names a
  presentation for a report that does not respond. A definition is written once and read many times,
  and a stored option that silently does nothing is a lie that outlives its author.
* `ReportDefinition::definition()` **coerces** to net on a live request, which is right: that request
  carries the owner's *global* switch, set once for the whole dashboard, and refusing a report
  because of a setting they made elsewhere would be hostile.

The defect was neither of those. It was that the coercion was silent: a reader holding a net invoice
register while the global switch read *including tax* had nothing to tell them which of the two they
were holding. The footer now says so — *Tax presentation: Excluding tax — the tax setting does not
change this report* — and says nothing extra on the default setting, where the two agree and a
caveat under every ordinary export would stop being read.

`invoices` was checked rather than assumed: it is a records report of document totals, which the
switch genuinely cannot restate, so `respondsToTaxSwitch: false` is correct and the declaration was
not the problem.

**Verified.** Two tests in `TaxPresentationNoteTest`, one for the disclosure and one for its absence
on the net reading. Removing the branch fails exactly the first.

### QA-11 · The screenshot fixtures drifted from the code, and two mobile tests drifted with them

| | |
|---|---|
| **Agent** | qa — raised while verifying TAX-07, on nobody's list |
| **Severity** | P2 |
| **Status** | **Fixed** |

`tools/screens/fixtures/` answers the API while the real interfaces are photographed for the visual
record, and the mobile widget tests read the same files. They were captured with curl against a
running server and nothing regenerated or checked them. `analytics-metrics.json` sat at **43 metrics
while the registry held 48**; `cost_of_sales` was still labelled *Cost of goods sold*, which the
registry stopped saying more than one cycle ago; and after the fourth pass relabelled the two
financial engines, `revenue` still read *Revenue*.

Two assertions in `mobile/test/ranking_test.dart` pinned that stale label and were green in CI while
the application itself rendered *Revenue (orders)*. A screenshot of a label the product does not
produce is worse than no screenshot, because the visual record is what §49 asks to be believed.

Three things, so it cannot recur silently: `php artisan premier:metrics-fixture` derives the file
from the registry rather than from a server, a token and a demo dataset;
`Tests\Architecture\ScreenFixtureDriftTest` fails if the committed copy and the registry disagree by
so much as one label; and `tools/screens/README.md` no longer claims the backend tests guard these
payloads, because for this one they did not.

**Verified.** The regenerated file is byte-identical to the command's output. Reverting one label in
the committed copy fails the drift test. Refreshing the fixture broke the two stale mobile
assertions, which is the evidence that they were stale; both now assert the label the registry
actually serves, and the mobile suite is back to 418 passing.

## Second cycle, sixth pass — 2026-12-15

The audit's C9 — security. Its three findings arrived numbered SEC-01, SEC-02 and SEC-03, which
are three different findings from the first cycle already recorded above; they are SEC-10, SEC-11
and SEC-12 here, with the audit's own numbering named in each so the two documents can be read
together. One of the three was already fixed and had no test; one was real and is fixed now; one
was never a defect on its own.

### SEC-10 · The two person-written strings in a PDF, and nothing holding their escaping in place

*(cycle-2 audit: SEC-01, P1, live-proven)*

| | |
|---|---|
| **Agent** | security, qa |
| **Severity** | P1 |
| **Status** | **Fixed earlier; tested now** |

A report's title can be one a reader typed for an ad-hoc view, and the companies line under it is
built from `Company::displayName()`, which returns `display_name_override` — a column an
administrator sets through a settings form, validated only as a string of at most 120 characters.
Those two are the only strings in the document that come from a person. Both were once
interpolated into the HTML raw while the notes beside them, the column headers and every cell went
through `e()`. Chromium parsed them from a `file://` document, which can reach sibling `file://`
resources, and the reviewer recovered a marker from a local file out of an exported PDF.

**The escaping was already in place.** `ReportWriter.php:457` and `:459` both call `e()`, the
renderer tries the sandbox first and keeps `--no-sandbox` only as the fallback for a machine that
cannot launch sandboxed, and the flag list now carries `--host-resolver-rules=MAP * ~NOTFOUND`,
`--block-new-web-contents` and `--disable-background-networking`. The code says so in a comment
written when it was fixed. Verified by reading the lines, not by trusting the comment.

What was missing was a test. Two `e()` calls, one word each, sitting in a heredoc beside a dozen
interpolations that need no escaping because the application wrote them — which is precisely the
shape of edit that gets undone by accident, and nothing in the suite would have failed.

**Verified.** `tests/Feature/Reporting/ExportMarkupEscapingTest.php`, four tests and 17
assertions, asserting on the markup rather than on a rendered file so that it runs on a CI runner
with no browser — a security test that silently skips is worth nothing. It covers a company name
carrying an `<iframe src="file:///etc/passwd">`, a title carrying an `onerror` handler in **both**
places the title is printed (an escape applied to one of the two would read as fixed), quotes and
ampersands, and the renderer's flags. Three counterfactuals: removing the title escape fails one
test, removing the companies-line escape fails three, making `--no-sandbox` unconditional again
fails the fourth. `ReportWriter.php` restored byte-identical (md5
`2f3fc37e649a811326802b41cca05270`).

One assertion in the first draft was wrong and worth recording: it required `onerror=` to be
absent from the document. `e()` escapes angle brackets and quotes, not the equals sign, so the
word survives as inert prose inside a `<title>`. The test now asserts what actually matters — that
the quote which would close an attribute is `&quot;` — rather than that a string nobody can act on
is missing.

### SEC-11 · Stock valuation was recoverable by sorting on it

*(cycle-2 audit: SEC-02, P2)*

| | |
|---|---|
| **Agent** | security |
| **Severity** | P2 |
| **Status** | **Fixed** |

Stock valuation is a separate permission from stock visibility. A reader holding
`inventory.view` without `inventory.view_valuation` gets the value column dropped from the stock
report entirely — from the header as well as from every row. They could still pass
`sort=value&direction=desc` and read the ranking off the rows. Three products in value order is
three products' valuations, each bounded above and below by its neighbours, recovered by ordering
rather than by reading. The order of a set is information about the values in it.

`meta.sortable` was always built from `columnsFor($user)` and always named the right keys.
`recordSort()` validated the asked key against `$shape['sorts']`, the source's unfiltered map — so
the API named the permitted keys correctly and then accepted the others anyway. Both now come from
the same place, and a report whose own default sort is a column this reader cannot see falls back
to its key rather than to that column.

**Verified.** `tests/Feature/Reporting/SortOrderPermissionTest.php`, five tests and 32 assertions.
Reverting the gate reproduces the leak and fails exactly three of the five, with the control — a
reader who *may* see the valuation, who must still be able to sort by it — still passing, because
a permission check that refuses everybody is not a permission check. `ReportExecutor.php` restored
byte-identical (md5 `28bec285b35ffffca4dffea48230dfa9`).

Two fixture faults were found and fixed while writing that test, both of the kind that makes a
test pass for the wrong reason. `InventoryBalance::physical()` admits a position only where its
location row exists and is a leaf, and without one the report is correct, empty, and silently
agrees with every assertion. And the first arrangement of the three products had quantity and
value as mirror images of each other, so sorting by value ascending and by quantity descending
returned the same three rows: the test could not have told a refusal from a coincidence. The three
figures are now chosen so that no two of the orderings coincide in either direction, and the
arithmetic is written out in the fixture.

### SEC-12 · Chromium runs with `--no-sandbox`

*(cycle-2 audit: SEC-03, environmental)*

| | |
|---|---|
| **Agent** | security |
| **Severity** | E (environmental) |
| **Status** | **Not a defect on its own; held by SEC-10's test** |

The reviewer filed this as the amplifier of the injection rather than a finding in itself, and
that reading is right: escaping is what stops markup reaching the parser, and the sandbox is what
would have stopped markup that got through from reaching the filesystem. It is no longer
unconditional — the sandbox is attempted first and the answer remembered for the life of the
worker, so only a machine that genuinely cannot open a user namespace renders unsandboxed, and
only that machine pays the extra launch. The fourth test in `ExportMarkupEscapingTest` reads the
flag list from the source and fails if `--no-sandbox` becomes unconditional again.

---

### CI-01 · The Android release bundle went red on a rate limit

*(not an audit finding — §52, "do not leave avoidable CI failures unresolved")*

| | |
|---|---|
| **Agent** | devops, release |
| **Severity** | P2 |
| **Status** | **Fixed** |

The Android job failed at `a58273e` with

```
Could not GET '.../kotlin-gradle-plugins-bom-2.2.20.pom'.
Received status code 429 from server: Too Many Requests
```

from `repo.maven.apache.org`. `git show --stat --name-only a58273e | grep -iE "android|gradle|pubspec"`
returned nothing: no Gradle file, no Android file and no `pubspec.lock` changed in that commit, so
this was a shared runner meeting Maven Central's rate limit, not a regression. The other six checks
were green at the same SHA.

It is still a defect in the pipeline rather than bad luck to be waited out. The job resolved its
whole plugin classpath over the network on every single run — nothing was cached between runs —
and it had no retry, so any transient answer from a public registry showed up as a red release
build. A red that means nothing is how people learn to ignore a red that means something.

Two changes. `~/.gradle/caches` and `~/.gradle/wrapper` are now cached, keyed on the Gradle files,
the wrapper properties and `pubspec.lock`, with a `gradle-` prefix fallback, so an ordinary run
resolves from disk and touches the registry only when those inputs change. And the build runs at
most twice, thirty seconds apart, with both attempts in the log and `exit 1` if both fail — a
registry answering 429 clears on a second attempt, a broken build is broken twice. The retry hides
nothing: `tee -a` appends both attempts to `../gradle.log`, which the next step still greps for the
`left UNSIGNED` warning, and the signature check on the `.aab` itself is unchanged.

The control flow was exercised locally against a stub before it was committed — succeed-first,
succeed-second and fail-both each exit as intended. The first draft ended the loop body with
`[ "$attempt" = 1 ] && sleep 30`, which under `set -e` exits the script on the second pass, before
the "Both attempts failed" line; it is an `if` now.

**Green at `2e4356f`**, with all seven checks passing — the Android job included. One honest
qualification was recorded at the time: the cache key was new at that commit, so that run
populated the cache rather than reading it. The green there said the 429 did not recur; it did
not yet say the cache prevented it.

**Green again at `fd9ad43`**, and this run is the one that answers it. `C7` touched PHP, Dart,
Vue and documentation — no Gradle file, no wrapper properties, no `pubspec.lock` — so the key
was unchanged and the run read what the previous one wrote. From its log:

```
Cache hit for: gradle-7b0b66e230c261d35caa65a560b0562e845483cdbba7529ecc5dfb59314133bc
Cache restored from key: gradle-7b0b66e230c261d35caa65a560b0562e845483cdbba7529ecc5dfb59314133bc
```

and the bundle built on **attempt 1** — the log shows one `Build attempt 1` group and no second
one, so the retry was not what carried it. A warm run now resolves its plugin classpath from
disk. That is the claim the first green could not support, and it is supported now.

## Second cycle, seventh pass — 2026-12-15

Cluster C7, *data that outlives the permission to see it*. Four findings across three
subsystems, every one verified against the live code before anything was changed, and one of
them materially worse than it was filed.

The rule they all break is one sentence of §31:

> *"If company access is revoked, prevent the user from recovering restricted data through old
> conversations, summaries, attachments, embeddings, cached responses, or reports."*

The conversation path had always honoured it — `AiMessage::stillReadableBy()` is asked on every
read, under a comment quoting that sentence. These are the places that kept something and never
asked again.

---

### AIP-10 · The minimiser protected exactly one turn

*(cycle-2 audit: AIP-04, P1 — filed as a classification-ceiling problem, which understates it)*

| | |
|---|---|
| **Agent** | ai-privacy, security |
| **Severity** | **P0** |
| **Status** | **Fixed** |

Filed as: a turn's classification ignores what earlier turns put in the transcript, so history
is replayed to whatever model clears the lower ceiling of the current turn. That is true, and it
needs a permission change to bite. Reading the code showed the same hole open in the ordinary
path, with no permission change at all.

Protected mode replaces a customer's name with `[[C1]]` before the request leaves, and
`Answerer` restores the real name on the way in — correctly, because the reader is entitled to
read it, and the restored text is what `Conversations::ask()` stores. The next turn replays
that stored text as history. `opening()` does pass history through the minimiser, so the
intent was right; but the minimiser is built fresh per turn (`new Minimiser`) and learns an
entity only when a tool returns one, so at the moment the history is assembled it has learned
nothing and `apply()` replaces nothing.

So: turn one withholds the name from the provider. Turn two sends it, in plain text, as
context. Every conversation after its first turn. §59: *"never send protected data to an
unapproved model."*

**Reproduced before it was fixed.** `HistoryMinimisationTest` asserts against the bytes the
faked gateway was asked to send; the failing run printed
`{"role":"assistant","content":"The largest customer is Gulf Trading Co."}` inside the outbound
body.

`Conversations::context()` now returns each earlier turn with the identities it cited, and
`Answerer` teaches the minimiser from them before the first byte leaves. The identities come
from `ai_message_sources` and the turn's `asked_about` — both written by the application out of
records it resolved, never from the model's prose — filtered to the kinds `Minimiser::KINDS`
recognises as parties, so a citation naming a metric or a period is left alone rather than
tokenised into nonsense. `learn()` already keyed tokens by entity id, so the same customer
keeps the same token across the conversation.

Two tests, and they fail for different reasons: removing the learning in `Answerer` fails both;
leaving that and returning no identities from `Conversations` fails only the end-to-end one.
An engine that can tokenise history is no use if nothing tells it what the history was about.

**Not covered, and not claimed to be:** a name the reader types into their own question. Nothing
in the request identifies it as a name, and matching free text against every customer they may
see would mangle ordinary words. Protected mode is a rule about what the application discloses.

---

### MCC-10 · A generated export outlived the access that produced it

*(cycle-2 audit: MCC-02, P1)*

| | |
|---|---|
| **Agent** | currency-specialist, security |
| **Severity** | P1 |
| **Status** | **Fixed** |

`ExportController::download()` checked the token's owner, the status, the expiry and whether
the bytes were still on disk. None of those notices that a company grant was withdrawn an hour
ago, so the 48-hour retention window doubled as a window in which revoked access still paid
out. The row already recorded `filters['companies']` — *"so the audit row says which companies
the file actually covered"*, as the comment at the write site puts it — and nothing read it.

Both questions are asked now, in `noLongerPermitted()`: every company the file covered must
still be in scope, all-or-nothing because a file cannot be partly handed over, and the report
must still be one the role permits. A report key the catalogue has since dropped counts as
withdrawn, not permitted, because nothing left can say who may read it. 403 with
`company_revoked` or `not_permitted`.

Two kinds of row go through that path, and the first version of the gate only understood one.
A view the reader assembled themselves is filed under `analytics.view`, a key the catalogue has
never held, so the catalogue rule refused every ad-hoc download outright. Those are judged
instead on the metrics recorded on their own audit row, re-checked through
`MetricRegistry::readableBy()` so a ratio drags its components with it, plus `reports.export`
itself. The recorded order is deliberately not re-checked as a metric: `change:revenue` and
`label` are legitimate orders and not registry ids, and `AnalyticsQuery` already refuses an
order that is not among the metrics asked for.

The list stops offering what the download would refuse: `download_url` null, `revoked` naming
the reason, the record itself kept — the owner ran it, and that is history. Both clients show
the reason rather than an empty cell.

`ExportRevocationTest`, five tests: one company withdrawn, every company withdrawn, the role
narrowed, the list, and a control that re-syncs the same grants. Disabling the download gate
fails three and leaves the list test and the control passing; disabling only the list's
`revoked` fails that one alone.

---

### MCC-11 · Notifications kept a figure and a name for ever

*(cycle-2 audit: MCC-03, P2)*

| | |
|---|---|
| **Agent** | currency-specialist |
| **Severity** | P2 |
| **Status** | **Fixed** |

`NotificationDispatcher.php` asks `canAccessCompany()` once, when it decides who to deliver to.
`NotificationController::index()` filtered by `user_id` alone, as did the unread count and
*mark all read*. A notification carries an amount, a counterparty and a deep link to the record
behind them.

`Notification::scopeVisibleTo()` is the one gate now, used by all three. A row for a withdrawn
company goes from the list **and** the count — a badge reading three over a list of one is both
a disclosure and a lie. A row with no company is about the installation rather than a business
and stays. `destroy` keeps ownership as its only test, deliberately: deleting discloses nothing
that reading would, and a reader whose access narrowed should still be able to clear their own
feed.

The audit also noted that no prune command existed, which was true, so retention is here as
well: `premier:prune-notifications`, nightly at 02:45 Kuwait, 90 days by default, four times
that for an unread one, `0` to keep everything, deleting in batches of a thousand. The audit
log is untouched — that is the record of what was done; a notification is a copy of it in a
feed, and the detectors re-raise anything still true.

---

### AIP-11 · A conversation's title named the turns it had just refused to show

*(cycle-2 audit: AIP-07 and MCC-09, P3, raised twice independently)*

| | |
|---|---|
| **Agent** | ai-privacy, currency-specialist |
| **Severity** | P2 (raised from P3) |
| **Status** | **Fixed** |

A title is the reader's first question cut to eighty characters, so it names whatever they asked
about. `show()`'s own docblock says each turn is *"re-authorised against today's access"* — and
they are, and then the title was printed above them raw. In the list it was never checked at
all. Filed twice as P3; it is the subject line of withheld content, which is most of what
withholding is meant to protect, so it is recorded as P2.

The conversation's own `company_ids` is not a sound gate — it is the scope at `start()`, and a
reader who gained a company and then titled a conversation with a question about it would have
that title judged against a scope the question was never asked under. So the scope is stamped
where the title is written: `ai_conversations.title_company_ids`, set by the titling question
and re-stamped on a rename, backfilled from `company_ids` for existing rows, which for any
conversation titled by its first question is the same list.

`title` comes back null with `title_withheld` true. Both clients say so rather than drawing
"Untitled": a conversation that has a name the reader may no longer be told is not one that was
never named. Three tests, including a control where the reader still holds both companies and a
rename judged on the access held when it was typed.

---

### A note on checking the check

The first counterfactual written for the export gate was `if (false !== null && …)`, which in
PHP is `true`: the gate stayed on and all five tests passed, which read for a moment as the
tests being worthless. The gate was fine and the counterfactual was wrong. This is the second
time in two passes that a negative check has been the broken thing rather than the code under
it — the earlier one a `grep -P` lookbehind that silently matched nothing. A counterfactual
that fails to reproduce a defect is not evidence of anything until the counterfactual itself has
been shown to bite.

And the gate itself was wrong in a way no counterfactual would have found, because the case was
not in the tests at all. Re-checking an export against the report catalogue is right for a
declared report and meaningless for a view the reader assembled themselves: those are filed
under `analytics.view`, which the catalogue has never heard of, so every ad-hoc download
answered 403. Seven targeted tests passed; the whole suite caught it, in
`AdHocExportTest::the_file_comes_down_through_the_same_single_use_token_as_any_report`, which
is the test that exists precisely because an ad-hoc file goes through the ordinary download
path. A self-assembled view is now judged on the metrics recorded on its own audit row —
including the components of a ratio — and its order is deliberately not re-checked, because
`change:revenue` is a legitimate order and not a metric id, which the first version of the
check would have refused. Both cases are now tests of their own.

The lesson is narrower than "run the suite": a gate added to a shared path has to be read
against *every* kind of row that path carries, and the question "what else is filed here" is one
the code answers, not the finding. The finding named reports; the path carries two kinds.

## Second cycle, eighth pass — 2026-12-15

Cluster C8, *reports and metrics that cannot run or are mis-declared*. Eight findings were
filed under it. **Five were already closed** by earlier passes and are recorded here as
re-verified rather than re-fixed, because a register that carries a fixed defect as open costs
the next reader the same hour it cost this one:

| Filed as | Re-verified | Evidence |
|---|---|---|
| AUD-04 / ACC-02 / BID-03 — `invoiced_over_time` 422s for the owner | Closed in `e099a38` | `ReportCentreTest::setUp` now seeds a posted invoice, under a comment naming this defect; `every_declared_report_can_be_run_without_error` runs all of them as the owner and `invoiced_over_time?grain=month` is asserted 200 |
| ANA-05 / AIE-02 — every AI comparison question throws | Closed | `AnalyticsQueryTool.php:253` handles both row shapes, with the comment naming the `$row->metrics` crash |
| ANA-11 / FOR-02 — the most extreme anomaly chosen by signed score | Closed | `AnomalousPeriod.php:164` sorts on `score->abs()`, with the comment explaining why |
| ANA-09 — seasonal methods offered but unscoreable | Not a defect | The engine skips a method it cannot score (`ForecastEngine.php:380-386`) and the answer lists every method with the history it would need, which both clients render as *Not scored on this history* |
| TAX-13 — "Tax by rate" shows no rate | Closed in `e099a38` | The rate column went onto the per-document register, read from `account.tax`, with three named absences rather than a 0% |

Three were open. Each was reproduced before anything was changed, and each fix has a
counterfactual showing it is load-bearing.

### AUD-05 · A taxable base that was the base of nothing

*(cycle-2 audit: AUD-05, P1)*

| | |
|---|---|
| **Agent** | tax-specialist, accountant |
| **Severity** | P1 |
| **Status** | **Fixed** |

`tax_collected` and `tax_paid` each carry a `CASE WHEN f.move_type IN (…)` so that output tax
reads customer documents and input tax reads supplier documents. `taxable_base` was a bare
`SUM(f.base_amount_company * f.sign)` with no such filter, and `sign` is +1 for an invoice on
either side, so the figure was the customer base **plus** the supplier base. Six reports printed
it beside both taxes at once; `tax_summary` grouped its rows by direction and so was right per
row, while its totals row added the two sides — and `TaxReportsTest` asserted that total at
`1900.000` with a comment calling 1,000 + 600 − 200 on the sales side and 500 on the purchase
side a single figure.

Measured on the demo dataset through the live API: the customer base is 1,502,835.122 and the
supplier base 3,011,193.177. The 4,514,028.299 printed as *Taxable base* implied a rate of
**1.66%** against 75,141.773 of collected tax — a rate no document in the dataset carried.
Against each side's own base both come back as exactly **5.00%**, which is what Odoo recorded.

Two directional metrics now exist — `taxable_base_collected` and `taxable_base_paid`, each
filtering the same documents as its own tax — and every report that can show both sides takes
them instead. `taxable_base` survives for the three reports that fix `tax_direction`
(`tax_by_customer`, `tax_by_supplier`, `zero_rated_sales`) and for the Data Explorer, where a
reader asking for total base across the ledger is asking for a volume figure and the metric's
description now says so.

`Tests\Architecture\TaxBaseScopeTest` is the part that lasts: three tests over the catalogue
that fail if any report carries the undirected base without fixing a direction, if a report
shows one side's tax beside a base that is not that side's, or if a directional base ever stops
reading the same documents as its own tax. Counterfactuals: putting `tax_over_time` back on the
mixed base fails two of the three; pointing the collected base at supplier documents fails the
third and only the third.

The registry is at 50 metrics; `METRIC_REGISTRY.md` and `analytics-metrics.json` regenerated,
and `report-tax-summary.json`, `report-tax-by-rate.json` and `reports.json` **re-captured from
the running application** against a freshly generated 26-month demo dataset, rather than
hand-edited — which is what `tools/screens/README.md` asks for and what the 1.66%/5.00%
measurement above came from.

### ANA-07 · A share of the movement, computed for figures whose parts do not add

*(cycle-2 audit: ANA-07, P2 — raised to P1 on the size of the number it printed)*

| | |
|---|---|
| **Agent** | data-analyst |
| **Severity** | P1 |
| **Status** | **Fixed** |

`ComparisonEngine::shareOfChange()` says in its own docblock that the figure is *"only
meaningful for an additive measure: the parts of a margin do not add up to the change in the
margin, so the share is withheld rather than invented"*. The code did no such thing. It computed
the share for every metric whose delta happened to be available, with the aggregation class
sitting unused in a variable two lines above the call — and `share_of_change` goes to both
clients and to the AI's comparison tool.

Reproduced before the fix, on the three-customer fixture `ComparisonRankingTest` already
carries: one customer's average order value came back as **`'300.0'`** — 300% of the movement
in the company's average order value, three averages divided by each other. No test covered the
field at all.

The fix is one question, asked where the claim was already written: `Aggregation::totalsBySum()`
— the registry's own words for whether the displayed rows add to the total. A metric the
registry has never heard of is withheld too, because nothing left can say whether it
decomposes. The new test asserts the share is **present** for revenue in the same breath, since
a fix that withheld everything would pass a one-sided test.

### ANA-04 · A forecast fitted on the wrong end of the history

*(cycle-2 audit: ANA-04, P2 — raised to P1: the filed finding understated it)*

| | |
|---|---|
| **Agent** | forecasting-expert |
| **Severity** | P1 |
| **Status** | **Fixed** |

Filed as *"forecast history silently cut to 500 buckets"*. It was worse than that. The history
query asked for `AnalyticsQuery::MAX_LIMIT` buckets **ascending**, and the engine slices the
page after sorting, so a window longer than one page kept the **oldest** 500 and discarded the
most recent — the part a projection is about.

Measured: 600 trading days seeded over a window ending 2026-08-23, asked at a daily grain. The
history came back ending **2026-05-15**. The fit read a series stopping three months before the
question, the projection was drawn forward from there, and nothing in the answer said so — the
chart simply stopped early, which is indistinguishable from a business that was not trading.

The query asks descending now and the controller reverses the rows before a figure is read, so
the page comes from the recent end. `meta.buckets_dropped` reports how many of the earliest fell
off, counted from `QueryResult::$totalGroups`, which the engine computes before it slices, so it
is the real shortfall and not an estimate. Both clients print it as a third sentence under the
chart, beside the two disclosures already there, in both languages and with the Arabic dual —
asserted in `outlook_test.dart`, because a server that sends a count to a client that prints
nothing is the same defect in a different file.

Counterfactuals: restoring the ascending page fails the history assertion; stubbing
`buckets_dropped` to 0 fails the disclosure assertion. 500 is still a ceiling and §9 of
`FORECASTING.md` says so.

## Second cycle, ninth pass — 2026-12-15

Cluster C13, which the cycle-2 audit called *"the largest single breach of a non-negotiable
rule this cycle found"* — **never mark unavailable data as zero**. Six findings were filed under
it. The register carried all six as open; three had been closed a day earlier, in `ff3d575`,
and are recorded here as re-verified:

| Filed as | Re-verified | Evidence |
|---|---|---|
| CFO-01 — seven ledger metrics report 0.000 over an unread mirror | Closed in `ff3d575` | `NeverSyncedTest` names all seven and asserts each is `never_synced` with a null value, and separately that a *synchronised* ledger with nothing posted is a real zero |
| INV-02 — `inventory_value` reports a verified 0.000 where Odoo exposes no valuation | Closed | The metric now carries `companions`, `stateResolver: valuationState()` and `nullableMeasure: true`; `InventoryValuationQueryTest` holds the unvalued, part-valued and genuinely-empty cases apart |
| CFO-02 — `never_synced` raises no banner on either client | Closed | `FreshnessBanners.vue` renders it as a danger banner with a count and an all-datasets variant, driven by `lib/freshness.js` (9 tests); `metrics.dart` and `models/freshness.dart` do the same on the handset |

Three were open, and verifying them turned up a fourth that nobody had filed. Each was
reproduced before anything was changed.

### FOR-05 · A year nobody had read, fitted as a year of no trade

*(cycle-2 audit: FOR-05, P2 — raised to P1 on what reproducing it showed)*

| | |
|---|---|
| **Agent** | forecasting-expert, data-analyst |
| **Severity** | P1 |
| **Status** | **Fixed** |

Filed against a documentation claim: `AnalyticsController::forecast()`'s own docblock says *"an
estimated or unavailable bucket is dropped from the series rather than read as zero — a month
the mirror could not measure is not a month the business did not trade"*, and
`FORECASTING.md` repeated it. The gap count rises on `! $value->isAvailable()`, and
`QueryEngine::fillTimeAxis()` answered an absent bucket with `Metric::ok(0)` for every money and
count metric. Only a ratio could ever produce an unavailable bucket, so only a ratio was ever
counted — and the one test touching the field asserted the inert `0`.

Reproduced on a checkpoint that says the backfill reached only 2025-01-01 and has not finished,
over a window opening 2024-01-01. Twelve months of 2024 came back as measured `0.000 KWD`,
counted among `observations` (26 rather than 14), with `buckets_not_measured` at **0**. The
Outlook screen fits its projection on exactly that series: a year nobody had read was fitted as
a year of no trade, and the return to normal trading drawn as growth. Nothing on the chart said
otherwise — it simply started low, which is indistinguishable from a business that was small.

The fix is a coverage horizon, asked once per query and answered from the backfill checkpoint
alone: a step reporting `backfill_complete` constrains nothing, a step still walking records how
far it has got, and the strictest limit across the steps and companies feeding a bucket is the
one that binds. A synthesised bucket containing unread time comes back `before_coverage` — a new
`Unavailable` reason with text in both languages — rather than zero.

Two decisions in it are deliberate and each has a test that fails without it:

- **An absent checkpoint is not evidence of a limit.** Rows in the mirror prove a
  synchronisation whether or not a checkpoint survived to describe it — the rule
  `NeverSyncedTest` already holds the engine to — and a mirror nobody has read is reported
  through `freshness.state`, which every response carries. Inventing a horizon from an absence
  would be the same error as inventing a zero, and would have broken every fixture in the suite
  that seeds rows without a checkpoint.
- **A quiet period inside the imported history is still a zero.** A week the business did not
  trade is a measurement and the owner is entitled to see it. Refusing it would be this same
  fabrication pointing the other way, and `CoverageHorizonTest` asserts the zero as firmly as it
  asserts the refusal.

Measured after: 14 buckets, 14 observations, `buckets_not_measured` 12, history opening at
2025-01 with the real 1,000.000. Four counterfactuals — removing the guard, ignoring
`backfill_complete`, letting the guard swallow buckets that have rows, and taking the deepest
step instead of the shallowest — each fail exactly their own tests and nothing else. Because the
fix is in the shared engine, the Statistics Centre, the Reports Centre, the Data Explorer and
the AI's analytics tool inherit it; 596 tests across those suites pass unchanged.

### CFO-06 · A target you are meeting, drawn as a flat failure

*(cycle-2 audit: CFO-06, P2)*

| | |
|---|---|
| **Agent** | cfo, web-designer, mobile-designer |
| **Severity** | P2 |
| **Status** | **Fixed** |

A target can be set and its achievement still be unmeasurable — a missing exchange rate across
companies, a dataset never read. The server is honest about it: `target` available, `achieved`
unavailable. Both clients then coerced the percentage with `?? 0` / `?? 0`, drawing an empty
progress bar and a chip reading **0.00%**. An owner who is in fact meeting a target saw a flat
failure, and nothing on the card said the figure was absent rather than nil.

The server had a quieter defect in the same branch: the payload spread its blank over everything
derived from the achievement, so `percent`, `remaining` and `pace` all reported
**`no_target_set`** — about a target that is plainly set. Not a softer answer but a wrong one,
and one that points the reader at the wrong fix: they would go and set a target that already
exists, when what is missing is a synchronisation. Those three now carry the achievement's own
reason. Both cards show the target, draw no bar, and say why.

### OPS-08 · One column, two meanings, in two places

*(cycle-2 audit: OPS-08, P3 — the business-committee one; the ai-engineering report filed an
unrelated finding under the same id)*

| | |
|---|---|
| **Agent** | coo |
| **Severity** | P3 |
| **Status** | **Fixed** |

`DeliveryController` returns `days_late` as null for a finished movement, under a comment
saying *"zero would read as 'on time' rather than 'not applicable'"*. `RecordSource::deliveries()`
returned `0` for the same movement. So one completed delivery was "not applicable" on the
deliveries screen and "delivered exactly on schedule" in the report of it — and in the PDF and
the spreadsheet made from that report. The report says null now, as the row's own `completed`
cell already did in the same circumstances, and a test runs the API and the report over one
fixture and compares them. All three client readers are guarded by `is_late`, so nothing on
screen changed.

### MOB-05 · The handset printed the machine code

*(not an audit finding — found while verifying CFO-02, filed and fixed in the same pass)*

| | |
|---|---|
| **Agent** | — (found in remediation) |
| **Severity** | P1 |
| **Status** | **Fixed** |

Every refusal carries `reason`, a machine code, and `detail` / `detail_ar`, the same refusal
written out. The web has resolved the code through a translated dictionary since cycle 1.
`metrics.dart` printed `metric.reason!` — the code itself — under the blank tile, and the
handset had **no** `metric.reason.*` entries at all. A business owner saw `never_synced` on
their phone, in Arabic as well as English.

This is the same defect as MOB-04, which was fixed for `basis` and left unfixed for `reason` ten
lines away, so the fix follows the shape that worked: one rule, one place, in `Metric.reasonText`
beside `basisText`. Dictionary first, because the dictionary is translated and the server's
sentence is written in two fixed languages; the server's own sentence as the fallback for a code
this build has no entry for; nothing when there is neither, so the caller shows its generic line
rather than a word the reader cannot act on. Two counterfactuals — inverting that precedence, and
dropping the fallback — each fail exactly one test.

All sixteen `Unavailable` constants now have a sentence in four places: `en.js`, `ar.js`, and
both handset tables. Five of them had none on the web either, including `insufficient_history`,
which a forecast on a short window shows. The guard is a test on each client that lists the
codes from the server's own constants, so a reason added server-side without a sentence fails a
test rather than reaching a reader.

### Pushed, and the CI read at the commit itself

§52 asks for the remote SHA and the CI result of that SHA, not of an earlier one. Every pass was
pushed and every one was read:

| Pass | Local SHA | Remote SHA | CI at that SHA |
|---|---|---|---|
| Eighth — C8 | `35c916b06d2ce6416524190a34dc07de3fd1f221` | identical | 7 of 7 checks `completed success` |
| Ninth — C13 | `844411d17bd8e5f3fa6dfeb0cbddab365c04824f` | identical | 7 of 7 checks `completed success` |
| Tenth — the sweep | `c08c7885f6bed3257a3257ba5d51089679786c7f` | identical | 7 of 7 checks `completed success` |
| Eleventh — the change primitive | `71a1e55b3ba67506bcd73aa2018f084148450364` | identical | 7 of 7 checks `completed success` |

The conclusions were read from the check-run API at each SHA, not from the branch — a branch read
answers for whatever is newest, which is the mistake §52 names. Pushing was also held until each
run finished, because `ci.yml` sets `concurrency: cancel-in-progress: true` on the branch and the
next push would have cancelled the run being read.

The seven are: Backend — PHP 8.3, Dashboard — Vue 3, Mobile — Flutter, Mobile — Android release
bundle, Deployment — image and compose, Dependencies — published advisories, Secrets — gitleaks.

---

## Second cycle, tenth pass — 2026-12-15

### The sweep that should have happened eight passes ago

Three findings in the eighth pass and three in the ninth turned out to have been fixed days
earlier, each discovered only after someone had started writing the fix. Rather than carry on
cluster by cluster, every remaining cycle-2 finding was re-verified against the code as it stands
before any of it was touched: eight verifiers, one per cluster, each with its own Postgres database
so their test runs could not tear the schema out from under each other, each given the reviewers'
verbatim text rather than a paraphrase, then one refuter per cluster over whatever it called open.

**Of 51 findings the register still carried as open, 19 were not.**

| | Count |
|---|---|
| Already fixed | 17 |
| Never a defect | 2 |
| Refuted on the evidence | 2 |
| **Still open** | **30** |

Closed, with the commit that closed each: AUD-01 and MCC-01 (`8e17151`, `5353871`), AUD-09,
AUD-11, ANA-06, ANA-02's method sentence, CRM-01, FLU-03 and FLU-04 (`e1e5acf`), DB-01, DB-02,
DB-04, FOR-03, BID-04, QA-02, QA-10, OPS-02. Never defects: MCC-11 — the hard-coded `'KWD'` in
`InvoiceTaxMapper` is real but writes a column no tax figure is measured in, and is unreachable
besides; CRM-09 — the dashboard reads the identity expression after all. Refuted: AUD-03, because
the ledger figure is published as **Collections (books)** on both clients and the report prints its
own methodology beside the figures; CRM-12, because grouping on Odoo's own commercial-partner graph
is faithful to the source of truth and two unlinked partner rows are two customers in Odoo's reports
too.

**49 of the 51 citations were exact** when each was checked against the file. The two exceptions
were benign — one agent used the snippet field for a side-by-side of two definitions, another cited
the last line of a four-line snippet. Nothing was fabricated. The three highest-stakes closures
(CRM-01, FLU-03, FLU-04) and both closures in C1 were then re-read by hand before being accepted.

### Why these kept coming back: the tracker could not be searched by them

Every cluster independently reported the same thing, and it is the actual root cause of the waste.
**This document renumbers cycle-2 findings**, so grepping it for the id a finding carries returns
either nothing or the wrong record:

| Looking for | Filed here as | What a search finds instead |
|---|---|---|
| AUD-01, MCC-01 | inside `### FIN-06` | nothing under either id |
| AUD-09 | `### MET-03` | nothing |
| AUD-11 | inside `### MET-02`'s narrative | nothing |
| ANA-06 | `### FOR-05` | nothing |
| ANA-02 | not recorded | a *cycle-1* ANA-02 about an estimated figure |
| MCC-10, MCC-11 | — | `### MCC-10` / `### MCC-11`, which are cycle-2's **MCC-02 / MCC-03** and about exports and notifications |
| MOB-01 | — | a cycle-1 MOB-01, closed in `07d4373`, about something else |
| DB-01, DB-04 | — | cycle-1 DB-01/DB-04, closed in `b5e36b9`, about something else |
| OPS-02 | `### DEP-01` | nothing; one defect was carried under two ids |
| every FLU-* | not recorded at all | nothing — `grep -c 'FLU-'` returned 0 |

So anyone verifying a cluster from this document alone got the wrong answer, and two closed P1s
(FLU-03, FLU-04) had no paper trail at all. The index below exists so that stops being true.

### Finding-id cross-reference

Cycle-2 id → where its remediation is recorded. A blank means it is still open and listed under
"Still open after the eleventh pass".

Kept in id order and extended by each pass, so that `grep 'AUD-10'` on this file reaches the work
rather than nothing. That it did not is the reason four findings were re-filed across three cycles:
the tracker renumbered them on the way in.

| Cycle-2 id | Recorded as | Commit |
|---|---|---|
| AUD-01 | `### FIN-06` (partially) and the tenth pass | `8e17151` |
| AUD-03 | refuted, tenth pass | — |
| AUD-05 | `### AUD-05`, eighth pass | `35c916b` |
| AUD-06 | `### AUD-06`, tenth pass | `c08c788` |
| AUD-09 | `### MET-03` | — |
| AUD-10 | `### AUD-10`, eleventh pass | `71a1e55` |
| AUD-11 | `### MET-02` | `909ea79` |
| ANA-02 | `### FOR-05`-adjacent; behaviour fixed, sentence fixed | — |
| ANA-04 | `### ANA-04`, eighth pass | `35c916b` |
| ANA-05 | re-verified closed, eighth pass | `e099a38` |
| ANA-06 | `### FOR-05`, ninth pass | `844411d` |
| ANA-07 | `### ANA-07`, eighth pass | `35c916b` |
| ANA-09 | re-verified not a defect, eighth pass | — |
| ANA-10 | `### ANA-10`, eleventh pass | `71a1e55` |
| ANA-11 | re-verified closed, eighth pass | `e099a38` |
| ANA-13 | `### ANA-13`, eleventh pass | `71a1e55` |
| CFO-01, CFO-02, INV-02 | re-verified closed, ninth pass | `ff3d575` |
| CFO-06 | `### CFO-06`, ninth pass | `844411d` |
| CRM-01 | closed before the tenth pass | `e1e5acf`-era sync work |
| CRM-02, CRM-05 | `### CRM-02`, tenth pass | `c08c788` |
| CRM-09, CRM-12 | not a defect / refuted, tenth pass | — |
| DB-01, DB-02, DB-04 | closed before the tenth pass | `e5f5aad`, `2130628`, `fb8aec5` |
| FLU-03, FLU-04 | closed before the tenth pass, recorded there for the first time | `e1e5acf` |
| FOR-02 | re-verified closed, eighth pass | `e099a38` |
| FOR-03 | closed before the tenth pass | `ForecastEngine` rework |
| FOR-05 | `### FOR-05`, ninth pass | `844411d` |
| INV-03 | `### INV-03`, tenth pass | `c08c788` |
| MCC-01 | tenth pass | `8e17151`, `5353871` |
| MCC-11 | not a defect, tenth pass | — |
| MCC-13 | `### MCC-13`, eleventh pass | `71a1e55` |
| MOB-05 | `### MOB-05`, ninth pass | `844411d` |
| OPS-02 | `### DEP-01` | `019fe00` |
| OPS-08 | `### OPS-08`, ninth pass | `844411d` |
| QA-02, QA-10 | closed before the tenth pass | `fd9ad43`, `e099a38` + `9dc59cd` |
| TAX-13 | re-verified closed, eighth pass | `e099a38` |

### AUD-06 · Four of the five conditions that make a collection

*(cycle-2 audit: AUD-06 P2, raised with AUD-03; ARC-02 P1 and CRM-02 P2 are the same figure)*

| | |
|---|---|
| **Agent** | auditor, currency-specialist, crm-specialist, ai-architect |
| **Severity** | P1 |
| **Status** | **Fixed** |

`Payment::scopeCollections` has been the house rule since cycle 1: settled, external, inbound, and
**from a customer**. `FactSource::PAYMENTS` restated four of those and dropped the fifth. So an
overpaid supplier refunding the difference — a real inbound payment, and a purchase being partly
unwound rather than a customer paying — was money collected in the Statistics Centre, the Explorer,
the Reports Centre and to the AI, and was not money collected on the finance screen that reads the
scope. Rows Odoo leaves unclassified came in with it.

Reproduced before anything changed: over six payments, the engine returned **117.500** where the
model's own scope returned **82.500**, and `payment_count` returned **3** where one payment
qualified. The figure is a denominator as well as a headline — the collection rate an owner reads
to decide whether to chase anyone is computed from it.

The codebase already knew. `CustomerDirectory.php:640` calls the scope deliberately, under
*"The model's own scope, not a filter rewritten here … Restating that filter is how two places end
up disagreeing about what a collection is."* Three files away, `FactSource` restated it.

The fix is the missing condition plus a test that fails if the two ever diverge again:
`CollectionsDefinitionTest::the_engine_and_the_model_scope_agree_over_the_same_payments` runs both
over one body of payments and compares. Removing the condition again fails four of its eight tests.

The engine composes raw SQL aggregates and cannot call an Eloquent scope, so one restatement
remains by necessity. What has changed is that it is now guarded by a test rather than by a comment
asking people to remember, and `docs/KPI_DEFINITIONS.md` names the single implementation of each
register.

### ARC-02 · One question, two registers, now said out loud

| | |
|---|---|
| **Agent** | ai-architect |
| **Severity** | P3 after refutation |
| **Status** | **Fixed as a disclosure, not as a merge** |

The dashboard reads collections from the general ledger — posted journal lines on bank and cash
accounts — and the BI engine reads the `account.payment` register. Both are defensible and they
answer slightly different questions: a receipt a bookkeeper posts straight into a bank journal is in
the first and not the second. The ledger side already disclosed this, published as **Cash collected
(books)** with a caution naming the difference. The engine side named no register at all.

Merging them would have thrown away a real signal — a gap between the two means money reached the
bank with no payment record behind it, which is worth knowing. So the split is ratified and
documented instead: the engine's metric description now names its register and points at the other
figure in both languages, and `docs/KPI_DEFINITIONS.md` gained *"Two registers, deliberately, and
which screen reads which"* — a table of what each counts, where each is defined, and the rule that a
third definition is not permitted.

### CRM-02 · A customer split across its own branches

*(cycle-2 audit: CRM-02 P2, with CRM-05 P3)*

| | |
|---|---|
| **Agent** | crm-specialist |
| **Severity** | P1 |
| **Status** | **Fixed** |

Every fact source but one keys the customer dimension on
`coalesce(commercial_partner_odoo_id, partner_odoo_id)` — the invoicing parent, so a company
ordering through three site contacts is one customer. Payments keyed on the bare contact. A company
paying through two branches appeared twice in a collections breakdown with its money divided
between the rows, and ranked below single-contact customers that had paid less.

`payments` carries no commercial-partner column — Odoo does not write one on `account.payment` — so
the parent is taken from the partner row the label was already joined for, falling back to the
contact where the mirror has not reached that partner or the partner is itself the parent. No
migration, no re-sync.

The same pass closed **CRM-05**: that join matched on `odoo_id` alone, and an Odoo id is unique
within one database and nowhere else. `PartnerIdentity` guards the case explicitly where the
dashboard joins partners; this join — which serves the customer, country and city dimensions alike —
did not. Nothing in the product creates a second connection today, so no figure was wrong; the
guard is here so that adding one is a configuration change rather than a silent merge of two
companies' customers. It is tested with a second connection holding a colliding id, so the guard is
load-bearing rather than decorative.

### INV-03 · The top of the warehouse was not stock

*(cycle-2 audit: INV-03, P1)*

| | |
|---|---|
| **Agent** | inventory-accountant |
| **Severity** | P1 |
| **Status** | **Fixed** |

Two definitions of stock on hand. The BI engine summed every quant in a location of `internal`
usage. `InventoryBalance::scopePhysical`, which answers the dashboard, the Inventory page, the
inventory report and the product detail page, required the location to be a **leaf** as well.

The justification written on the model was that otherwise *"a parent view location would double
count everything beneath it"*. It would — but a view location is excluded already, by name, in
`NON_PHYSICAL_USAGES`. What the leaf condition actually removed was stock held directly in an
internal location that happens to have a child. That is the ordinary shape of an Odoo warehouse:
receipts go into WH/Stock, and the first shelf added beneath it makes WH/Stock a non-leaf while it
goes on holding every quant it already had. `stock.quant` rows are storage records per product,
location and lot, and Odoo does not roll them up — `qty_available` is computed by summing downwards —
so adding every internal location counts nothing twice.

It had a second limb. The scope reached `inventory_locations` through an `EXISTS`, so a quant
pointing at a location row the mirror had not read yet vanished from the dashboard rather than
being reported. The quant carries the usage it was recorded under, which is all either engine needs.

Reproduced on a constructed fixture — 30 at WH/Stock and 70 on a shelf beneath it — where the engine
said **100** and the scope said **70**; with the shelf removed, **30** and **0**. It could not be
reproduced on demo data, and that is the point: the generator never nests an internal location, so
`premier_bench` holds 40,000 quants on leaves and none on a non-leaf. No screen disagreed and no
test caught it. `StockOnHandDefinitionTest` now constructs the nesting deliberately and holds both
engines to one figure.

**For the owner's reconciliation list (OWN-04):** inventory quantity and value may read higher than
before on any warehouse with nested locations. That is the correction, not a regression — but it is
exactly the kind of figure to check against Odoo's own Inventory report on the first live sync.

### Recorded, not decided: one figure behind two different rights

`ReportCatalogue.php:365` gates `collections_over_time` on `FINANCE_VIEW_RECEIVABLES`, while the
`collections` metric it reads is gated on the weaker `FINANCE_VIEW`, which is also what the
Statistics panel publishes it through. The report is the stricter of the two, so nothing leaks —
but the same figure needs different rights depending on which surface asks for it.

Aligning them means either widening access for anyone holding `FINANCE_VIEW` without the
receivables right, or narrowing a Statistics panel that works today. Both are permission-model
decisions rather than defects, and widening access is not something to do quietly on the strength of
a tidiness argument. It is recorded here for the owner rather than settled.

### Still open after the tenth pass

Thirty findings survived both verification and refutation. In severity order, with the surviving
severity rather than the filed one:

**P1 (13)** — AUD-06, CRM-02, INV-03 and ARC-02 are closed above. The remainder: AUD-10
(a percentage metric's change reported as a percentage of a percentage, `Delta.php`), AIP-02
(`scrubContacts()` documented as a live defence with no callers), TAX-01 (1 of 14 tax reports
carries the "not a return" caveat the docs assert for all), BIA-02 (the tax presentation never
reaches the ranking panel or the heatmap), FOR-01 (non-trading days enter the anomaly baseline as
measured zeros), FLU-01 (three handset screens show the filter pill and never reload), FLU-11 (an
expired session says nothing; an offline start says the details were not accepted), MOB-01 (record
reports drop every money column on the phone), GW-03 (no circuit breaker on the AI gateway: a hung
read occupies every worker), LAR-01 (the voice capability has no write path in the product).

**P2 (8)** — MCC-10, ANA-10, TAX-02, FLU-02, FLU-10, MOB-10, DOC-01, AIA-01.

**P3 (8)** — MCC-13, ANA-13, TAX-06, TAX-11, TAX-12, FLU-08, and CRM-05 and ARC-02 closed above.

**E (1)** — FLU-09.

### Found while verifying, filed here because nobody had filed them

| What | Where |
|---|---|
| `ReportFile::baseCurrency()` reads `config('premier.base_currency')`, a key that does not exist, so every generated report file is built and labelled in KWD whatever the company's currency. `RfmSettings` reads a second non-existent key the same way. Confirmed by execution: both resolve to `NULL`. | `ReportFile.php:421`, `Segmentation/RfmSettings.php:60` |
| The mobile ranking panel hard-codes two metric ids as "lower is better" while the registry declares seven, and `discount_amount` is in the mobile rankable list — so a rise in discounts is coloured as good news. The web reads it from the payload correctly. | `mobile/lib/ui/widgets/ranking.dart:764` |
| The only widget test for a record report asserts the lead column alone, so it passes while every money column is invisible — the test that should have caught MOB-01 certifies the breakage. | `mobile/test/reports_test.dart:311` |
| A button labelled "Back to sign in" / «العودة لتسجيل الدخول» only toggles the recovery-code field. An actively false label in both languages. | `mobile/lib/ui/screens/login_screen.dart:288` |
| `InvoiceLineMapper`'s docblock makes the same false narrowing claim as TAX-12's, over a larger table — any fix for one must touch both registry steps. | `InvoiceLineMapper.php:154` |
| `MASTER_V2_REQUIREMENTS.md` row 11 still reads `Verified` while asserting the caveat only one report carries; row 8 was honestly downgraded in the same commit that fixed the architecture test, and row 11 was not revisited. | `docs/v2/MASTER_V2_REQUIREMENTS.md:69` |
| `FORECASTING.md` claims the anomaly detector "now survives" the zero-filled series, but every closure test reasons only about closures that repeat weekly. The irregular, off-cycle closure FOR-01 reproduces on — a public holiday — is neither documented nor tested. | `docs/v2/FORECASTING.md:493` |
| `AI_CORE.md` presents `supports_transcription` as read on every request and "how the router finds a model that can hear", while the flag cannot be set from the product at all. The document conceals LAR-01. | `docs/v2/AI_CORE.md:577` |
| GW-03 is worse than filed: `www.conf` sets no `request_terminate_timeout`, and PHP's `max_execution_time` does not count time blocked in socket I/O, so neither the 120-second ceiling nor nginx closing the client actually interrupts a hung gateway read. | `infrastructure/php/www.conf` |
| The pending wording question about `unusually_high observed=1000.000 expected=0.0000` should not be closed as phrasing: the same signature is produced by a genuine false positive, an ordinary 3,465 KWD Thursday scored at 16.94 against a zero baseline. | `AnomalousPeriod.php` |
| DB-02's fix measured 737 ms → 52 ms for one year but 9,460 ms → 1,047 ms for all history in two currencies, still above the §50 500 ms line. The bench figures appear in a commit message and in no document. | commit `2130628`'s message (`git log --format='%b' -1 2130628`). **Citation corrected in V2.1**: this row pointed at `docs/audit/DATABASE_PERFORMANCE_AUDIT.md:43`, which is a search-latency row — 21.0 ms p95 — with no DB-02 content. The figures are now published, re-measured, in `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`. |

---

## Second cycle, eleventh pass — 2026-12-15

### One change primitive, three reviewers, three different things wrong with it

`Delta` is the single primitive every comparison in the product goes through: the dashboard's
change badges, the ranking panels, the product and customer detail pages, the Statistics Centre's
period-over-period columns, the Reports Centre and the AI's comparison answers. Three verifiers who
never spoke to each other each found something different in it, and only one of the three had
reached a reader.

Each was reproduced before anything was changed, each fix is held by a test, and each test was
counterfactualled with a patch that **asserts its own edit applied** — the discipline the tenth pass
adopted after a `python3 -c` quoting bug made a counterfactual run against unmodified code and
report a load-bearing guard as dead.

| Counterfactual | Tests that fail | Out of |
|---|---|---|
| The points split removed (`$inPoints = false`) | 3 | 16, `ChangeSemanticsTest` |
| The currency guard removed | 1 | 16, `ChangeSemanticsTest` |
| `Reading`'s negative-baseline refusal removed | 1 | 16, `ChangeSemanticsTest` |
| The web channel rule reverted to `percent` only | 1 | 12, `change.test.mjs` |
| The web tone ignoring the server's verdict | 3 | 12, `change.test.mjs` |
| The handset's hard-coded pair restored | 1 | 26, `ranking_test.dart` |
| The handset badge reading `percent` alone | 4 | 15, `change_semantics_test.dart` |

Every one was re-run against the exact code in this commit, after the last two corrections to it,
and all five patched files restored byte-identical by `md5sum -c` afterwards.

### AUD-10 · A percentage of a percentage, printed behind a per-cent sign

*(cycle-2 audit: AUD-10 P1; ANA-10 P2, MCC-13 P3 and ANA-13 P3 are the same two files)*

| | |
|---|---|
| **Agent** | auditor, data-analyst, bi-director |
| **Severity** | P1 |
| **Status** | **Fixed** |

A gross margin going from 40% to 50% has risen **ten points**. It has also, arithmetically, risen by
twenty-five per cent — of itself. `Delta::between()` computed the second and published it in a field
called `percent`, which both clients print behind a bare `%`.

Reproduced: `Delta::between(Metric::ok('50'), Metric::ok('40'))` returned
`{"absolute":{"value":"10"},"percent":{"value":"25.00"},"direction":"up"}`. On the same screen, over
the same movement, `MarginCompression.php:104` wrote *"10.0 points"* in prose. One movement, two
numbers, both labelled as though they were the same kind of thing.

The arithmetic consulted nothing about the metric. `between()` took a `bool $higherIsBetter` it
**never stored and never used**, so the one thing the registry could have told it was asked for and
discarded; the method had no way to know the unit even in principle.

Fixed by passing the `MetricDefinition` instead of a flag off it. A definition typed
`ValueType::PERCENT` now gets `points` and no `percent`; everything else gets `percent` and no
`points`. **Exactly one of the two is available on any delta.** A client renders whichever arrived
and appends the matching unit, and cannot get the choice wrong because it is not making the choice —
which matters, because a client-side list of which metrics are percentages is exactly what had
already drifted.

Both `ComparisonEngine` call sites were handed the definition. The totals row at line 60 passed
nothing at all, so a margin's total movement was already being reported differently from the rows
beneath it.

Because subtraction needs no non-zero denominator, the points channel also survives the three cases
that defeat a percentage. A margin that was 0% and is now 40% has risen forty points; the old code
called that `new_activity` and withheld the figure, which withheld a real measurement.

`ChangeBadge` on both clients gained the second channel, and two call-site gates had to move with
it: `RankingPanel.moved()` and `ProductDetailPage.change()` on the web, and `Performance.movement()`
on the handset, all asked `isAvailable(percent)`. Left alone they would have turned the fix into a
new defect — a ranking by margin or return rate showing **no badge at all** where it had shown a
wrong one.

### MCC-13 · Two currencies subtracted, and the answer took the left-hand label

| | |
|---|---|
| **Agent** | currency-specialist |
| **Severity** | P3 |
| **Status** | **Fixed** |

`Delta::decimal()` stripped `Money` to its `BigDecimal`, so `$now->minus($before)` ran on bare
decimals and never reached `Money::assertSameCurrency()`. `like()` then relabelled the result with
whichever currency was on the *current* side.

Reproduced: `Delta::between(Metric::ok(Money::of('100','SAR')), Metric::ok(Money::of('40','USD')))`
returned `{"absolute":{"value":"60.00","currency":"SAR"},"percent":{"value":"150.00"}}`.
`GrowthCalculator::compare()`, asked about the identical pair, throws
`MixedCurrencyException: "Refusing to combine SAR with USD"`.

Not reachable through either call site today — both resolve one reporting currency first — so this
was latent rather than a wrong figure on a screen, and it is recorded as such rather than inflated.
It is guarded because the next caller will not know that, and because a silent wrong answer is a
worse failure mode than a stated refusal.

### ANA-10 · Three primitives, two answers about a negative baseline

| | |
|---|---|
| **Agent** | data-analyst, forecasting-expert |
| **Severity** | P2 |
| **Status** | **Fixed** |

`Delta` withholds the percentage over a negative baseline and says why. `GrowthCalculator` does the
same. `Reading::change()` divided by `$before->abs()` and returned a number.

Reproduced: `change(50, -100)` returned **150** — a month that went from a loss of 100 to a profit of
50, reported as 150% growth. From there it goes into an insight *sentence*, which is harder for a
reader to catch than a wrong badge, because prose does not look like arithmetic.

Two callers were affected, `Receivables` and `RevenueShift`. Both now get nothing where there is
nothing honest to say, which is what the detectors above them already handle.

`docs/KPI_DEFINITIONS.md` was worse than the code: it documented
`growth = (current − previous) / |previous| × 100` and stated *"`|previous|` is used so that an
improvement from a negative base reads as positive growth"* — a division no engine in the product
performs, and a behaviour an owner reading a loss-making period might have relied on. Corrected,
with the refusal table extended.

### ANA-13 · A flag asked for twice and published nowhere, and a phone that guessed

*(cycle-2 audit: ANA-13 P3, plus the `ranking.dart` defect filed in the tenth pass under "found while verifying")*

| | |
|---|---|
| **Agent** | data-analyst, mobile-designer |
| **Severity** | P3 filed, P2 as it reached a reader |
| **Status** | **Fixed** |

`mobile/lib/ui/widgets/ranking.dart:764` read
`inverted: info?.id == 'return_rate' || info?.id == 'returned_value'`. The registry declares
**seven** metrics `higherIsBetter: false`, and `discount_amount` is in the handset's own rankable
list, so a ranking by discounts given, cost of sales, discount rate, returned quantity or
outstanding balance coloured a rise as a gain — on the phone, while a browser showed the same
movement in red. The web had read `higher_is_better` off the payload correctly since it was added.

Neither client decides now. `MetricDefinition` already serialised `higher_is_better`, so the gap was
only that nothing read it into the delta: `Delta::isFavourable()` took the flag as an argument and
**had no callers at all**, while `between()` accepted it and dropped it. The verdict is now computed
once, server-side, and published as `favourable`.

`ranking_test.dart` gained a fixture override and a test that the panel passes the verdict on; what
the badge does with it is `change_semantics_test.dart`'s business. The two responsibilities are
tested separately because they failed separately.

### Removed: a note nothing read, and a flag nothing used

`Delta` carried `note: 'baseline_negative'` into the payload. The string occurs **nowhere else in
the repository** — not in the clients, not in the tests, not in the documentation. Everything it
conveyed is already in `percent.reason` plus `percent.detail`/`detail_ar`, which both clients have
rendered since the ninth pass. One channel, not two.

`isFavourable(bool $higherIsBetter)` had no callers; it now reads the definition captured at
construction and has one.

### A guard over the five copies of the refusal list

Every figure the platform cannot produce names one of `Unavailable`'s reasons, and each client turns
that code into a sentence from its own dictionary. There are five copies of the list: the constants,
`en.js`, `ar.js`, and the handset's two tables. Each client had a test that its dictionary answers a
list of codes — and **every one of those lists was written out by hand**, so adding a constant and
forgetting a list left all four tests green while the owner read "Not available" where a specific
explanation existed.

Adding `measured_in_points` in this pass would have been exactly that change. `UnavailableReasonCoverageTest`
now reflects the constants and demands each one appear in all four dictionaries, in the hand-written
list the web test iterates, and in `Unavailable::describe()` — 105 assertions over 17 reasons. It
reads the client files as text, so it needs neither Node nor the Dart SDK to run.

This is the tenth pass's root cause one layer down: a register that could not be searched by the
thing it registers.

### Recorded, not fixed: the second change primitive

`GrowthCalculator` is a second implementation of period-over-period change, serving the dashboard and
finance screens while `Delta` serves everything else. §8 of the brief says *"Do not implement separate
financial calculations per screen"*, and two change primitives is that, even though the sweep did not
file it.

It is **not** fixed in this pass, and the reason is evidence rather than preference: it is handed
eleven metrics across three screens — `confirmed_orders`, `order_count`, `average_order_value`,
`net_invoiced_sales`, `gross_profit`, `net_profit`, `collections`, `active_customers` and three
repeats — and **every one of them is money or a count**. No percentage metric reaches it, so the
points defect does not exist there today, and its `absoluteChange()` already goes through
`Money::minus()`, so the currency defect does not either. Merging the two is a larger change than
this cluster carries and would touch every dashboard tile. Filed so that the next person adding a
percentage metric to a KPI block knows what they are walking into.

The web's `MetricTile`, `DashboardPage` and `FinancePage` were therefore left untouched, and
`SalesPage`'s badge was deliberately reverted to its original single binding after the new props were
added to it: its figure comes from `GrowthCalculator`, so `points` and `favourable` would have been
dead attributes suggesting a payload shape that screen never receives.

### The gates this pass was held to

Run against the working tree as committed, after the last two corrections to it, not against an
earlier state of it.

| Gate | Result |
|---|---|
| `php artisan test` | 1386 passed, 20,884 assertions, exit 0 |
| `pint --test` | passed |
| `npm test` | 136 passed, 0 failed |
| `npm run build` | built |
| `flutter analyze` | no issues |
| `dart format lib test` | 102 files, 0 changed |
| `flutter test` | 448 passed, 1 skipped |

The backend count is twenty-one above the 1365 at `c08c788`, which is exactly the sixteen tests of
`ChangeSemanticsTest` plus the five of `UnavailableReasonCoverageTest`. Nothing was removed or
weakened to reach it.

### Still open after the eleventh pass

Four more closed — AUD-10, ANA-10, MCC-13, ANA-13 — leaving **twenty-one** of the thirty the sweep
left standing:

| Severity | Count | Findings |
|---|---|---|
| P1 | 9 | AIP-02, TAX-01, BIA-02, FOR-01, FLU-01, FLU-11, MOB-01, GW-03, LAR-01 |
| P2 | 7 | MCC-10, TAX-02, FLU-02, FLU-10, MOB-10, DOC-01, AIA-01 |
| P3 | 4 | TAX-06, TAX-11, TAX-12, FLU-08 |
| E | 1 | FLU-09 |

The tenth pass's own closing paragraph said thirty less four leaves twenty-six. It closed five, not
four: `CRM-05` was starred in the P3 list and left out of the sentence. Twenty-five was the correct
figure there, and twenty-one is the correct one here.

Of the eleven filed in the tenth pass under "found while verifying", one is closed here
(`ranking.dart:764`). Ten remain.

---

## Second cycle, twelfth pass — 2026-12-15

### Four settings the owner can change that four pieces of code never read

Filed in the tenth pass under "found while verifying" as two call sites. Re-checking before fixing
turned up **four**, and corrected the filing in two ways.

`config('premier.base_currency', 'KWD')` does not fail when `premier.base_currency` is undefined.
It returns `'KWD'`. Forever, silently, and — because `'KWD'` is also what the real key resolves to
out of the box — indistinguishably from working. Nothing on any screen is wrong today. What is
wrong is that the owner's own configuration is discarded at these four places, and the day they set
the environment variable, most of the product follows it and these do not.

| Read as | Should be | Where |
|---|---|---|
| `premier.base_currency` | `premier.default_reporting_currency` | `ReportFile.php:421` |
| `premier.reporting_currency` | `premier.default_reporting_currency` | `Segmentation/RfmSettings.php:60` |
| `premier.locales` | `premier.supported_locales` | `UserAdminController.php:67`, `:126` |
| `premier.timezone` | `premier.business_timezone` | `UserAdminController.php:90` |

Ten other call sites already read `premier.default_reporting_currency` correctly, which is what made
the two currency references invisible: every other surface agreed, so nothing ever disagreed.

**The tenth pass's filing was wrong twice.** It said "every generated report file is built and
labelled in KWD whatever the company's currency". `baseCurrency()` is only consulted when the caller
passes no `currency` filter (`ReportFile.php:102`, `:159`), so a report run with an explicit
currency was never affected; and since the dead fallback equals the configured default, a report run
without one was not mislabelled either. The defect is latent, not live. It was also two findings
short.

**Proven by execution, not by reading.** With `PREMIER_DEFAULT_REPORTING_CURRENCY=AED` set,
`ReportFile::baseCurrency()` and `RfmSettings::defaults()->currency` both returned `AED` after the
fix. Putting the single character of the old key name back returned `KWD` under the same
configuration — the owner's setting discarded — and turned the guard red. Restored byte-identical.

### A guard over every setting, not these four

`ConfigKeyExistsTest` walks `app/`, collects every `config('premier.…')` the application makes — 48
distinct keys — and asserts each one is defined. A fallback is exactly what hides this class of
defect, so the test reads the source rather than the behaviour: it checks the *name*, which is the
one thing a fallback cannot cover for.

It carries its own control, because a guard that only ever sees green proves nothing: one test
asserts `config()->has()` answers true for a key that exists and false for one that does not.

Same shape as `UnavailableReasonCoverageTest` in the eleventh pass and as the R1 sweep's root cause,
one layer further down — a register that could not be searched by the thing it registers.

**Verification.** `ConfigKeyExistsTest` — 3 passed, 7 assertions, after failing on all four.
`--filter='Report|Rfm|Segment|UserAdmin|Export|Config'` — 245 passed, 2,032 assertions. Full backend
suite — 1389 passed, 20,891 assertions, exit 0, which is three above `71a1e55` and exactly the three
tests added. Pint clean.

Of the ten still open from the tenth pass's "found while verifying" list, this closes one — the
`ReportFile`/`RfmSettings` row, whose scope grew from two call sites to four on re-checking. Nine
remain.

---

## Second cycle, thirteenth pass — 2026-12-15

### R3 — the handset: what it shows, and what it says when it cannot

Eight findings, all eight re-verified before a line was changed (ten agents: eight verifiers and
two adversarial challengers; the verdicts were written to `scratchpad/verify/R3-VERDICTS.md`, a working file that was never committed and so **cannot be read by anyone reviewing this** — what survives of it is the per-finding corrections recorded below). All eight
came back **still true**, and the verifiers corrected six of the eight filings — three of them
*upward*. Those corrections are recorded against each finding below, because a filing that
overstates is as much a defect in the audit as one that misses.

| Finding | What it was | What was done |
|---|---|---|
| MOB-01 (P1) | A record report on a phone showed its first four columns by position, so 13 of 14 reports showed no money and 11 showed no number at all | Columns are chosen by kind: numbers first, then text, and a column that exists only to name another's currency is never one of the four |
| FLU-11 (P1) | Three sign-in screens told the owner their details were wrong when the phone had no connection, when the request timed out, and when the server returned 500 | One sentence table, six states, both languages, one function; all three render sites read it |
| FLU-01 (P1) | Three screens read the period and the companies out of the shared filter controller and never listened to it | All three subscribe; the purchase-orders list is keyed on a new `FiltersController.signature`; the Explorer also stops saving a question against an answer computed under a different one |
| FLU-10 (P2) | A two-factor prompt with no app bar, no back gesture and no exit — and on a `disabled` or `locked` verdict, no way to authenticate either | `cancelTwoFactor()` and a "Back to sign in" button; the mislabelled recovery toggle renamed to what it does |
| FLU-02 (P2) | A failed next page rendered the same spinner as a page still arriving, for ever, while every scroll event asked for it again | The tail says what happened and offers the retry; the scroll guard stops at the first failure |
| MOB-10 (P2) | 17 of 19 loading screens showed a spinner in the middle of a blank page | `AsyncView` defaults to `PanelSkeleton`, the shape of the content; five more sites converted by hand; two spinners kept and argued for |
| FLU-08 (P3) | Exports streamed into the documents directory | They stream into the cache directory, which iOS excludes from backups |
| FLU-09 (E) | The app switcher and Recents thumbnail captured the figures on screen | Android drops the Recents thumbnail on API 33+; iOS covers the window before the snapshot |

### What the verifiers corrected

**MOB-01 — the filing called a function dead; it is live, and worse than dead.**
`answerShowsCurrencyColumn` has a caller at `reports_screen.dart:1091`. Because it always returned
`false`, `shows` was unconditionally `true`, so the currency column printed twice in every row of
`financial_summary` — the money column `value` (index 2) and its `currencyFrom` target `currency`
(index 3) both fell inside the 1..4 window. The dead code was the first two clauses, not the
function.

**MOB-01 — the filing said a test certified the breakage. It did not.**
`reports_test.dart:311` asserts only the lead column; it passes unchanged before and after the fix.
Nothing needed modifying; something needed adding. A worse one sits at `reports_test.dart:139-153`,
which reads like money-column coverage and never builds a widget.

**FLU-11 — understated.** Not one render site but three: `login_screen.dart:142`, a byte-identical
switch at `:258`, and `password_screen.dart:80`, which rendered `lastError` raw. A 25-second
timeout (`api_client.dart:289`) produces the same false sentence, and a 500 during `refreshSession`
mapped to `auth.failed` — a third way the screen blamed the owner.

**FLU-10 — understated.** `app_state.dart:243` never cleared `_twoFactorChallenge` on failure, so a
`disabled` or `locked` verdict left a prompt that could not be satisfied and could not be left.
Confirmed by reading: no `appBar` at `:224`, `home:` as the sole route, zero `PopScope` anywhere
under `mobile/lib`, exactly one non-submit control among the seven children.

**FLU-02 — understated in blast radius, overstated in severity.** `PagedList` has ten
instantiations across six files, not three; the widget's own docstring still says "the three
lists" and is now stale. But the retry is bounded — `_load` sets `loading` before awaiting, so the
guard holds while a request is in flight. It is one retry per scroll event, needing continued user
input. The endless spinner is the part that was unqualified.

**FLU-01 — the Explorer half was overstated.** `_definition` reads `widget.filters.analyticsQuery`
at call time and `_run()` fires from the Run button, so the next Run does use the new period. What
went stale is the metric and dimension vocabulary, loaded once, and the previously computed result
sitting under a pill that now reads differently. The verifier found a bug the filing missed:
`_save` at `:325` stored the *new* definition against an answer computed under the *old* one.

**MOB-10 — loose, and slightly overstated.** "17 screens" is 16 screen bodies and one inline
section. Several screens skeleton their inner panels after the outer spinner
(`statistics_screen.dart:287`, `ranking.dart:567`, `calendar.dart:232`), so the blank page was not
always blank for long. The filing understated the total: 19 `CircularProgressIndicator` sites.

**FLU-08 — scope understated, mitigation overstated, and one claim of mine was wrong.**
`assistant_screen.dart:651` streams AI-conversation attachments into the same folder. `clear()`
runs only from `signOut()`; `lock()` does not clear it. But iOS is not blanket-neglected:
`secure_store.dart:19` already pins the token to `first_unlock_this_device`.

And the exposure was not what the filing said. `UIFileSharingEnabled` and
`LSSupportsOpeningDocumentsInPlace` are both **absent** from `ios/Runner/Info.plist`, so the
documents directory was never visible in the Files app. What is real is the backup: iOS copies
everything outside `Library/Caches` and `tmp` into iCloud and iTunes, so a workbook of a year's
invoices left the handset by a route nobody asked for. Android already sets `allowBackup="false"`.
The cache directory closes the backup path on iOS and is neutral on Android.

Clearing on `lock()` was considered and **rejected**: `AppLifecycleState.paused` fires when the
share sheet takes over the screen, so clearing there would delete the file the owner is in the
middle of sharing.

**FLU-09 — accurate, and the verifier refused to go further than the source allowed.** Asked
whether the iOS task-switcher thumbnail shows live figures, it answered that this is "a
device-level race I cannot settle from source and did not test on hardware." That refusal is why
the fix is written as a native cover on both platforms rather than argued about from Dart.

### What was measured, not asserted

MOB-01's five numbers were re-derived by exporting every record definition from
`ReportCatalogue::all()` and applying both column rules in Python:

| | before (by position) | after (by kind) |
|---|---|---|
| record definitions | 14 | 14 |
| declare at least one money column | 11 | 11 |
| show **no** money column | 13 | **3** |
| show **no** numeric column at all | 11 | **1** |
| declare money and drop every one of them | 10 | **0** |

The one report still showing no number is `tax_settings_review`, which declares no numeric column
at all. Worked examples: `receivables_ageing` went from `customer, date, due_date, days_overdue`
to `customer, date, days_overdue, balance`; `financial_summary` from `state, value, currency,
reason` to `state, value, reason`, the double-printed currency gone with it.

### Counterfactuals

Each one puts the old behaviour back, byte for byte, in one file, runs the new tests, and restores.
Every patch asserts its target text occurs exactly once before writing, so a silent no-op cannot be
mistaken for a passing counterfactual. The patcher is `scratchpad/verify/cf-r3-flu.py` (a working file, never committed).

| Counterfactual | Tests that go red |
|---|---|
| MOB-01: column choice back to positional | 2 of 10 in `handset_columns_test.dart`, 1 of 16 in `reports_test.dart` |
| FLU-01: the outlook stops listening | 1 of 11 in `filters_reload_test.dart` |
| FLU-01: the explorer stops listening | 1 of 11 |
| FLU-01: the purchases key drops the filters | 1 of 11 |
| FLU-01: `_save` stores the controls again | 1 of 11 |
| FLU-02: the scroll guard ignores the error | 1 of 11 |
| FLU-02: a failed page renders a spinner | 4 of 11 |
| MOB-10: `AsyncView` defaults to a spinner | 2 of 5 in `loading_states_test.dart` |

FLU-08 and FLU-09 are locked by source assertions rather than counterfactuals, and the test file
says so in its own header: no macOS, no simulator and no emulator exist in this container, so a
snapshot cannot be taken here and the honest check is that the code preventing it is present.

### The gates this pass was held to

| Gate | Result |
|---|---|
| `flutter analyze` | No issues found |
| `dart format lib test` | 107 files, 0 changed |
| `flutter test` | **490 passed, 1 skipped** (448 + 42 new) |
| Eight counterfactuals | each turned exactly the expected tests red; every file restored by `md5sum` |
| `flutter build appbundle --release`, locally | **not run** — `repo.maven.apache.org` answered 429 to this container four times running. The Kotlin is compiled by the Android release-bundle job in CI |
| iOS compilation | **not possible here** — no macOS. Recorded as a limitation, not claimed as a build |

### Still open after this pass

The nine "found while verifying" items drop to seven: `login_screen.dart:288`'s false label is
fixed, and `reports_test.dart:311` is superseded — it was never a lock, so a test was added beside
it rather than changed. Newly recorded, from the verifiers:

* ~~`list_screens.dart`'s own docstring still says "the three lists".~~ **Closed in V2.1**: the
  docstring now names all ten instantiations, across **five** files — the count of six recorded
  here was itself wrong.
* ~~`reports_test.dart:139-153` reads like money-column coverage and never builds a widget.~~
  **Closed in V2.1**: renamed to say what it does assert. The widget coverage it was taken for
  already existed at `reports_test.dart:321-351`.

## Second cycle, fourteenth pass — 2026-12-15

### R4 — the rest: security, bounded execution, analytics, currency and tax

Thirteen findings, every one of them re-verified against the files before a line was changed.
This is the last remediation pass of the cycle: the owner's instruction was to *"complete the
remaining verified financial, security, analytics, and mandatory functionality fixes"* and to
launch no further review cycles, so nothing new was hunted here — these are the findings that
had already been confirmed and were still open.

| Finding | What it was | What was done |
|---|---|---|
| LAR-01 (P2) | The AI administration screen dropped a model's two names on every edit, and had no control for `supports_transcription` | `AiStatus` returns `name_en`/`name_ar` and the flag; the three edit paths read them; a select and a column added, with three tests |
| AIP-02 (P2) | The outbound scrubber struck out order and invoice references as if they were phone numbers, and ran on the question but not on the history | References are left alone (a preceding letter, a `#` anywhere, a `-`/`/`/`_` after a letter or digit); `Answerer::outbound()` applies the minimiser to the history as well |
| DOC-01 (P2) | A PDF attachment could inflate without a ceiling, and one literal-heavy page could hold the regex engine | `Limits::inflatedStreamBytes()` (32 MiB, configurable) is passed to `gzuncompress`/`gzinflate`; the text-operator alternative is possessive |
| AIA-01 (P2) | An answer could run six turns past nginx's 120-second read timeout, so the reader saw a gateway error rather than an answer | `premier.ai.answer_deadline_seconds` (90); the turn loop stops when the next read could not finish inside it and returns `AiFailure::TIMEOUT` |
| GW-03 (P2) | A gateway that was down was asked again on every request, at three seconds a connection | `Domain\Ai\Gateway\Breaker`: four counted failures opens it for sixty seconds, then a single half-open trial. `CIRCUIT_OPEN` says, in both languages, that nothing was sent. The health probe is never guarded and resets it |
| GW-03b | No php-fpm worker timeout, so a worker could outlive the request nginx had abandoned | `request_terminate_timeout = 125s`, and a test that reads all three files and asserts the ordering holds |
| FOR-01 (P2) | A period that mostly did not trade has a zero seasonal baseline, and every non-zero bucket in it was reported as an anomaly | `AnomalyDetector::hasBaseline()`; the detector skips a bucket whose expected value is zero; `Unavailable::noBaseline` says why, and reaches `meta.anomalies_unavailable`, the Outlook page and the phone |
| BIA-02 (P2) | Two components sent the KPI filter object to the BI engine, so a ranking panel and the calendar heatmap ignored the metric, the grouping and the tax basis the reader had chosen | Both send `filters.analyticsQuery`; a test walks every `.vue` and fails on any BI caller that reads `filters.query` |
| MCC-10 (P2) | Eight endpoints accepted any three letters as a currency code | `Currency::codeRules()` folds case against the synchronised currency table; applied at all eight; a structural test fails on a new `size:3` rule that does not use it |
| TAX-06 (P3) | *Tax over time* said a filing period could be read off it directly | The description says the buckets are on Odoo's posting date, and that a filing period bounded on another date must be read with that in mind |
| TAX-11 (P3) | A docblock credited a `TaxPresence` class that does not exist | Replaced with the real mechanism — the *Sales with no tax recorded* report's `tax_state` column |
| TAX-12 (P2) | The sync registry asked Odoo for invoice lines and tax lines without the move-type clause its own mappers declare | Both steps read `Mapper::domain()`; a test asserts every step with a `domain()` asks with it |
| TAX-01 (P1) | One of fourteen tax reports carried the "not a tax return" caveat; two documents said all fourteen did | `ReportDefinition::TAX_CAVEAT`, attached by `methodologyFor()` to any definition in the `tax` category, read by the payload, the PDF footer and the spreadsheet footer |
| TAX-02 (P2) | Four `tax.*` routes had no caller on either client, so `tax_category_assignments` could not be written and *Tax by return line* could only answer `unknown` | `/admin/tax` — `TaxPage.vue`, `admin.manage_settings`, calling all four routes; rendered in both languages, both themes and at 414px |

### Found while fixing, and fixed

**The Arabic branch was dead on four pages.** `useI18n()` returns `locale` as a `computed`
ref. A template unwraps it, so `locale === 'ar'` reads correctly there — and inside a
`<script setup>` block the same expression compares a ref object to a string and is never
true. Four pages were doing it: the stock thresholds page served its precedence sentence and
its brand names in English under an Arabic interface, the users page its role names, the
exports page its fallback report names, and the new tax page its return-line labels. That last
one is how it was found: the first Arabic screenshot of `/admin/tax` showed an English chip
reading *Standard rate* beside Arabic column headings. Five expressions fixed; a test in
`layout.test.mjs` walks every `.vue` and fails on the pattern.

### The counterfactuals

Each of these was run by reverting one change and watching exactly the expected tests fail;
every file was restored and checked with `md5sum`.

| Reverted | Result |
|---|---|
| `Breaker::guard()` removed from `SpeaksToGateway::destination()` | 5 of 14 `BreakerTest` tests red |
| `CalendarHeatmap.vue` back to `filters.query` | the BI-caller guard red, 136 of 137 web tests passing |
| `methodologyFor()` returning the declared text | 2 of the 4 TAX-01 tests red |
| `locale.value` back to `locale` in `UsersPage.vue` | the locale-ref guard red |

### The gates this pass was held to

| Gate | Result |
|---|---|
| `vendor/bin/pint --test`, whole project | passed |
| `npm test` | **139 passed, 0 failed** |
| `npm run build` | built |
| `flutter analyze` | No issues found |
| `dart format lib test` | 107 files, 0 changed |
| `flutter test` | **494 passed, 1 skipped** |
| Rendered and inspected | `/admin/tax` in Arabic and English, light and dark, and at 414 px; no console errors |

### Still open after this pass

* ~~`list_screens.dart`'s own docstring still says "the three lists".~~ **Closed in V2.1**; the
  file count of six recorded here was wrong, it is five.
* ~~`reports_test.dart:139-153` reads like money-column coverage and never builds a widget.~~
  **Closed in V2.1**: renamed. The widget coverage exists at `reports_test.dart:321-351`.
* ~~DB-02's 1,047 ms all-history query, recorded against §50's one-second target.~~ **Superseded
  in V2.1.** This line understated the picture twice over: the customer list's target is 500 ms,
  not one second (`docs/v2/PERFORMANCE.md:171`), and DB-02's query was one of twelve cases over
  target, not the only one. All 43 benchmark cases were re-measured and published before and
  after in `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`, which is now the one place the performance
  picture is stated; read that rather than this line.
* ~~`GrowthCalculator` remains a second change primitive beside the BI engine's own.~~ **Closed in
  V2.1**: it now calls `Delta::between()` and maps the result onto the keys the dashboard payload
  publishes, so it holds no arithmetic of its own. See the gap register's
  `growth-calculator-second-primitive` entry.
* ~~`collections_over_time` is gated on `FINANCE_VIEW_RECEIVABLES` while the `collections` metric
  is gated on `FINANCE_VIEW`.~~ **Decided and closed in V2.1**: receipts are `finance.view`
  everywhere, receivables keeps balances and ageing. A third door was found in the process — one
  customer's collected total was behind no finance permission at all. See the gap register's
  `collections-permission-gate-ineffective` entry.

## Blocked — the owner's side

Nothing in this repository can close these. They are listed so the board decision can be read
honestly: every "verified" in these documents is verified against a demo dataset and a mock
Odoo provider.

| ID | What | Why it is blocked |
|---|---|---|
| OWN-01 | Confirm the Odoo subscription plan includes External API access | Only the owner can see the subscription |
| OWN-02 | Create a dedicated read-only Odoo integration user | Needs Odoo administrator rights |
| OWN-03 | Generate and install an API key, and authorise the first live connection | The brief forbids connecting without it |
| OWN-04 | Reconcile every figure against Odoo's own reports | Needs the live data |
| OWN-05 | Retire the development owner password and revoke its sessions | `php artisan premier:reset-password --email=…`, on the deployed instance |
| ~~OWN-06~~ | ~~Make the repository private~~ | **Withdrawn 2026-12-13.** The owner instructed that the project stay public and that every privacy-related GitHub blocker be removed. Not a blocker. |
| OWN-07 | Create the Firebase project and upload an APNs key | Needs an Apple Developer account |
| OWN-08 | Build for iOS and Android | Needs macOS with Xcode, and an Android SDK |
| OWN-09 | Confirm on a real instance whether `sale.order.line.purchase_price` is still the cost as at the sale | Odoo writes it at line creation but allows editing and recomputes on change; a mirrored row cannot tell the two apart. Open an order from several months ago and compare — see `docs/v2/PROFIT.md` §6 |

---

## What this tracker does not claim

- No finding here was found by a human reviewer, an external auditor or a third-party
  specialist. The review was carried out by this session, working through the agent roles
  under `.claude/agents/`.
- Every "verified" is a command that was run in this container, with its output quoted. Where
  something was read but not executed, it says **Implemented**, not **Verified**.
- No figure in this product has been compared against the owner's real Odoo. Until OWN-03 and
  OWN-04 are done, the financial correctness evidence is hand-calculated fixtures — which
  prove the arithmetic, and prove nothing about the mapping.
