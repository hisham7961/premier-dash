# QA report

Executive Review Board · qa role · 2026-12-13 · branch `claude/affectionate-cray-1vk336`.
Figures re-run at `78992d6`; the first pass of this report was written at `831c8e7` and its
counts are superseded below.

---

## 1. What is actually run, and what it reports

Every figure below is from a command run in this container while this report was being
written. Nothing is recalled.

| Suite | Command | Result |
|---|---|---|
| Backend, all | `php artisan test` | **376 passed, 13,462 assertions**, 0 failures |
| — Unit | `php artisan test --testsuite=Unit` | 32 passed, 86 assertions |
| — Feature | `php artisan test --testsuite=Feature` | 336 passed, 13,365 assertions |
| — Architecture | `php artisan test --testsuite=Architecture` | 7 passed |
| Backend style | `vendor/bin/pint --test` | passes — the whole project, which is what CI runs. Checking `app/ tests/` instead, as this report's first pass did, skips `routes/`, and that is where it next went wrong |
| Web, logic | `npm test` (node:test over `resources/js/**/*.test.mjs`) | **11 passed**, 0 failed |
| Web, build | `npm run build` | ✓ built |
| Mobile, static | `flutter analyze` | **No issues found!** |
| Mobile, tests | `flutter test` | **114 passed, 1 skipped** |
| Mobile, style | `dart format --output=none --set-exit-if-changed .` | 49 files, 0 changed |
| Mobile, goldens | `flutter test --update-goldens test/screen_shots.dart` | **80 passed** |
| Secrets | `gitleaks git --redact .` | no leaks found, 55 commits |
| Secrets | `gitleaks dir --redact .` | no leaks found |
| PHP dependencies | `composer audit` | no advisories |
| JS dependencies | `npm audit` | 0 vulnerabilities |

The one skipped mobile test is a platform-channel test that needs a device.

**No test was removed, skipped or weakened to reach a green result.** The brief forbids it, and
the two places where it would have been tempting are recorded instead:

- `ExportTest > every report can be produced in every format` was failing in CI because the
  PDF writer looked for Chromium at this container's path. It was **fixed** (DEV-01, `c25885e`)
  — the writer discovers the browser, and a server without one returns a 503 naming the
  formats that work — not marked skipped.
- The first ODO-04 regression test **passed on the broken code**. Rather than ship a test that
  proved nothing, it was rewritten until it failed on the old code, verified by temporarily
  reverting the fix. §4 below.

---

## 2. Continuous integration

`.github/workflows/ci.yml` — three jobs, all required:

| Job | Steps |
|---|---|
| **Backend — PHP 8.3** | `composer install` → `pint --test` → `php artisan test` → `php artisan premier:openapi --check` |
| **Dashboard — Vue 3** | `npm ci` → `npm test` → `npm run build` |
| **Mobile — Flutter** | `flutter pub get` → `dart format --set-exit-if-changed` → `flutter analyze` → `flutter test` |

CI state on the current branch:

| Commit | Backend | Dashboard | Mobile |
|---|---|---|---|
| `bcc9c5c` | ❌ (Chromium path) | ✅ | ✅ |
| `3768717` | ❌ (Chromium path) | ✅ | ✅ |
| `c25885e` | ✅ | ✅ | ✅ |

The two red runs were the Chromium defect, and `c25885e` is the fix. **CI is green on
`c25885e`**, verified by `gh api repos/hisham7961/premier-dash/commits/c25885e.../check-runs`.

The OpenAPI check is the step worth noting: the committed document must match the live route
table, so a route added without documentation fails the build.

### What CI does not do

- No dependency-advisory scan on a schedule. `composer audit` and `npm audit` are run by hand.
  An advisory published tomorrow is not caught by a scan run today, and nothing here will
  notice. Worth adding before deployment.
- No gitleaks step, although `.gitleaks.toml` is now committed and makes one a one-liner.
- No coverage measurement. There is no coverage gate and no coverage figure in this report,
  because none was produced — stating a number nobody measured would be the kind of claim this
  review exists to prevent.

---

## 3. The architecture suite

`tests/Architecture/LayeringTest.php` — a plain static scan, no new dependency, registered as
a third PHPUnit suite.

Four rules, from `ARCHITECTURE.md`:

1. `Domain/Business`, `Domain/Access`, `Domain/Settings` and `Models` must not import
   `App\Domain\Odoo\*` or `App\Domain\Sync\*`.
2. Only `Domain/Odoo/` may make an outbound request that looks like Odoo (matched on
   `base_url|json/2/|OdooConnection|X-Odoo-Database`).
3. `Http` must not import `App\Domain\Odoo\*`, with three named exceptions —
   `OdooConnectionController`, `SyncController`, `OdooRequestGuard` — which exist to
   administer the connection and are listed rather than tolerated.
4. No `float` type hint or cast under `Domain/Money` or `Domain/Analytics`, with comments
   stripped via `token_get_all` so a comment mentioning "float" is not a false positive.

**ARC-01 (P1, fixed · `bd0c138`)** — these rules had been a document since Phase 0 and nothing
enforced them. Two were already broken: `Domain/Access` imported `Domain/Odoo` for the log
redactor, and the Odoo transport was reachable from outside its layer. Fixed by moving
`Redactor` from `Domain/Odoo/Support` to `Domain/Support`, where both layers may use it.

A rule that is written down and not enforced is a rule that is already broken. This suite is
the smallest thing that changes that.

---

## 4. The test that had to be rewritten

Worth recording in full, because it is the clearest example in this cycle of a test that looked
like evidence and was not.

ODO-04 is the sync's offset paging skipping a record edited mid-run. The first regression test
built a provider, edited a record between pages, and asserted the record set. **It passed with
keyset paging disabled** — because the scenario it built (a record moving *forward* in the
`write_date` sort) does not actually lose anything.

Rewritten for **incremental** mode, where the window's upper bound is the run's start, so an
edited record leaves the result set entirely and takes the record behind it out of reach. With
`$keyset = false` the test then reported:

```
company 3 (Charlie) was skipped while paging
```

Verified by temporarily reverting the fix in `SyncRunner.php`, running the test, seeing it
fail, and restoring. That is the only way to know a regression test regresses.

The provider it needed — `LiveTableProvider`, in `SyncEngineTest` — holds real rows, evaluates
Odoo prefix domains (`|`, `&`, leaves), sorts by `(write_date, id)`, applies offset and limit,
and exposes `touch(int $id, string $writeDate)` plus an `afterFirstPage` hook. It is more
machinery than a test usually deserves, and it is what the defect required.

---

## 5. The notification engine, re-audited

A cycle-1 review recorded a list of P2 and P3 findings against the alert engine. **All of them
were re-checked against the current code while this report was written, and three were
withdrawn** because they are not true:

| Claimed | Actually |
|---|---|
| A quiet-hours window that crosses midnight is not expressible | `EffectiveRule::isQuietAt()` handles it: `$start < $end ? ($now >= $start && $now < $end) : ($now >= $start \|\| $now < $end)`. The **default** is 22:00–07:00, which crosses midnight. |
| The daily cap is per detector, not per recipient | `NotificationDispatcher::isCapped()` keys on `"{$user->id}:{$candidate->type}"`, seeded from the database at the **user's own** start of day, memoised within the pass. Per person, per type, per day. |
| A dispatch failure is retried on the same schedule as a first attempt | `SendPushNotification` sets `tries = 3`, `backoff = [30, 300]`, and `FcmPushTransport` distinguishes retryable (server error, 429, credential problem) from a dead token. |

**The notification engine currently has no open findings this review can substantiate.** That
is a statement about this review as much as about the engine: three findings were carried
forward from a previous cycle on the strength of a summary, and none survived contact with the
code. They are named here rather than deleted so the tracker's arithmetic can be audited.

### What is there

Twelve alert types across ten detectors: `DailySummary`, `LargeOrder`, `LargePayment`,
`OverdueInvoice`, `LowStock`, `ExpiringStock`, `Target`, `SyncFailing`, `SecurityEvent`, plus
the Odoo key reminders.

`tests/Feature/Notifications/` — five suites. The tests that pin the hard parts:

**Deduplication and thresholds** (`NotificationEngineTest`, 20 tests)

- `the_same_event_seen_twice_produces_one_notification`
- `an_amount_is_compared_in_the_rules_currency_at_the_events_own_date` — a threshold in KWD
  against an order in USD is converted at the **order's** date, not today's
- `a_missing_rate_raises_the_alert_and_says_the_filter_did_not_run` — the alert is raised rather
  than silently dropped, and it says the threshold could not be applied
- `a_more_specific_rule_wins_over_a_general_one`
- `a_rule_for_one_company_does_not_govern_another`

**Permissions and isolation**

- `a_person_without_the_permission_is_never_told`
- `a_person_without_access_to_the_company_is_never_told`
- `the_owner_hears_about_every_company`
- `a_notification_only_goes_to_the_person_a_per_recipient_alert_names`

**The first run** — `the_first_run_announces_positions_and_holds_back_the_backlog` and
`an_event_older_than_the_age_limit_is_not_announced`. An alert engine that goes live against 26
months of history and sends 4,000 notifications is an alert engine the owner switches off.

**Detector correctness** (`DetectorTest`, 18 tests) — the ones that read like real business
rules:

- `a_paid_invoice_is_not_overdue_however_late_it_was`
- `a_credit_note_is_never_called_overdue`
- `an_invoice_is_announced_once_per_milestone_it_crosses` (not once per pass)
- `a_product_with_no_threshold_is_never_an_alert` — the owner's explicit instruction
- `a_step_that_has_merely_blipped_is_not_an_alert`
- `a_step_that_has_never_run_is_not_reported_as_failing`
- `many_failing_sync_steps_make_one_alert_not_many`
- `a_security_notification_quotes_no_audit_context` — the audit context can hold an address
- `a_detector_that_could_not_read_everything_says_so` — `detector_row_limit` is 200, and a pass
  that hits it **reports truncation** rather than pretending it read the window

**Delivery** (`PushDeliveryTest`, `FcmErrorHandlingTest`)

- `with_no_transport_the_record_says_so_rather_than_claiming_a_send` — the default
  `push_driver` is `null`, and the record says "not sent" rather than "delivered"
- `a_device_the_service_calls_dead_is_revoked_not_retried`
- `a_working_device_is_not_revoked_by_a_transient_failure`
- `a_payload_the_service_rejects_does_not_revoke_the_device`
- `an_already_delivered_notification_is_not_delivered_again`
- `the_push_speaks_the_devices_own_language`

### NTF-01, NTF-02, NTF-03, NTF-04 (fixed)

The four defects found and fixed in this cycle are in `REMEDIATION_TRACKER.md`. The two worst:
**NTF-01** put formatted amounts and customer names into push payloads, which are shown on a
locked screen and retained by Apple and Google; **NTF-02** let one incomplete sync checkpoint
silence the entire engine, **silently** — no error, no log line to say alerting had stopped.
An alert engine whose failure mode is going quiet while looking healthy is worse than one that
crashes.

### What cannot be tested from here

Push notifications end to end. There is no Firebase project and no APNs key (**OWN-07**), and
the Flutter app has no Firebase SDK yet (**REL-02**). The transport is implemented, its error
handling is tested against recorded FCM responses, and **no notification has ever reached a
phone.**

---

## 6. Exports and reports

`tests/Feature/Reporting/ExportTest.php` — 17 tests, 187 assertions.

| Covered | |
|---|---|
| CSV, XLSX and PDF for every report | `every report can be produced in every format` |
| A server with no browser | returns **503 `pdf_unavailable`** naming the working formats, not a 500 with a shell error (DEV-01) |
| Permission-scoped columns | sensitive columns withheld per permission |
| The ageing export matching the dashboard | `the_export_lists_the_same_open_lines_as_the_dashboard` |
| Download tokens | the URL carries the export's own token, not its id |
| Retention | `PruneExports` command; `retention_hours` in the response meta |
| Formula injection | `a_name_that_looks_like_a_formula_is_exported_as_text` and `a_negative_amount_is_still_a_number` (SEC-10, fixed during this audit) |

On the phone: `mobile/test/exports_test.dart` (288 lines) covers generation, history, streaming
download and the native share sheet. **The share sheet has never run on a device.**

---

## 7. The honest shape of this test suite

**What it proves well.** Arithmetic, authorization, company isolation, the read-only layers,
the sync engine's windowing and failure behaviour, the alert engine's rules, and — through the
screenshot harness — what each screen actually says in each language and theme.

**What it does not prove.**

| | |
|---|---|
| That the Odoo mapping is right | Every Odoo test runs against a mock (`ODOO_INTEGRATION_AUDIT.md`) |
| That the figures match the owner's books | **OWN-04** |
| That anything works on a phone | No device, no simulator, no iOS or Android build |
| That the deployment works | `infrastructure/docker-compose.prod.yml` has never been built |
| Behaviour under load | Single-request measurement only |
| Coverage | Not measured |

**The one structural weakness.** 336 of the 375 backend tests are Feature tests driving the
HTTP kernel against a real PostgreSQL. That is the right trade for this product — it tests what
a caller actually receives — and it means the suite takes 43 seconds and that a change to a
query's shape is caught by the response rather than by the query. The Unit suite is small (32
tests) and concentrated where unit tests earn their place: `Money`, `CurrencyConverter`,
`DateRange`, `CurrencyRateMapper`. That is a deliberate shape, not an accident, and it is
stated so a reader can disagree with it.

---

## 8. One more thing this suite did not prove: that it is reproducible

`QA-01` was found at 21:07 UTC, by running `--filter=Notification` to check a count for the
owner's report. One test failed that had passed an hour earlier and passed again the next
morning in CI.

`ExpiringStockDetector` counts days from the start of today **in Asia/Kuwait**. The test built
its lot from `CarbonImmutable::now()`, which is UTC. After 21:00 UTC it is already tomorrow in
Kuwait, so "ten days out" was nine days out to the code under test, and the test failed for
three hours out of every twenty-four.

Two things are worth taking from it, and neither is about expiry dates:

**A green suite is a claim about the moment it was run.** This report's §1 table is a list of
commands and their output. It was true. It was also, for one row, true only because of when
the command happened to be issued — and nothing in the table said so.

**The fix was to the test's premise, not to its expectation.** The assertion still says `10`.
Relaxing it to "9 or 10", or deleting the test, would both have produced a green suite and
destroyed the only thing the test was for. The brief forbids removing a failing test to get a
green result; this is what that rule looks like when it actually comes up.

The whole suite was then re-run **inside** the 21:00–24:00 UTC window, deliberately, to see
whether any other test counted days from a different day than the code it tests. None did:
375 passed.
