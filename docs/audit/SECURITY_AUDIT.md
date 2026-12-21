# Security audit

Executive Review Board · security role · 2026-12-13 · branch `claude/affectionate-cray-1vk336`
at `4550a35`.

Frameworks referenced: OWASP ASVS 4.0, OWASP API Security Top 10 (2023), OWASP MASVS 2.0.

---

## Before anything else: three limits on this audit

1. **No human security reviewer took part.** This review was carried out by this session,
   working through the `security` role under `.claude/agents/security.md`. Nothing here should
   be read as a third-party assessment, a penetration test, or a certification.
2. **The repository is public, by the owner's instruction.** `gh api
   repos/hisham7961/premier-dash` reports `visibility: public`, and on 2026-12-13 the owner
   authorised publishing the source, architecture, documentation and audit reports, asking
   that every privacy-related GitHub blocker be removed. So this file — and the findings in
   it — are readable by anyone, deliberately. Nothing in it names a real credential, a real
   host beyond the one the brief already states, or an exploitable path that is still open;
   the open findings below are described at a level that is useful to the owner and not a
   recipe. That redaction standard is now permanent rather than temporary. The earlier
   **OWN-06** action is withdrawn.
3. **Nothing was tested against a live deployment.** There is no deployed instance. Every
   result below comes from this container: the test suite, static reading, a secret scan, and
   a timing measurement through the HTTP kernel.

---

## Verdict

| Area | State |
|---|---|
| Authentication | **Sound**, with one open timing weakness (SEC-06) |
| Authorization | **Sound** — company isolation and permissions both tested |
| Odoo read-only guarantee | **Sound in code**, unproven against the real server (OWN-03) |
| Secret handling | **Sound** — encrypted at rest, redacted in logs, scan clean |
| Transport and headers | **Sound** for application responses; one gap in static assets (ARC-06) |
| Input validation | **Sound** — FormRequests throughout; no user string reaches a raw SQL expression |
| Audit trail | **Sound** — append-only, tested |
| Dependencies | **No known vulnerabilities** at the time of scanning |
| Configuration | **Two gaps**: no CORS file (SEC-04), a dead re-auth setting (SEC-03) |

**One P0 was found and fixed in this cycle (SEC-01), and one P2 was found and fixed while
this report was being written (SEC-10). Nothing at P0 or P1 is open.**

---

## 1. Authentication

### What is there

| Control | Where | Tested by |
|---|---|---|
| Password hashing (bcrypt) | Laravel `Hash`, default cost | measured at ~250 ms per check |
| Account lockout after repeated failures | `User::registerFailedLogin()` | `repeated_sign_in_attempts_are_rate_limited_per_account` |
| Rate limiting, per account **and** per address | `AppServiceProvider::58` | `the_sign_in_limit_is_keyed_on_the_account_not_only_the_address` |
| TOTP second factor | `app/Domain/Access/TwoFactor.php` | `managing_accounts_requires_a_confirmed_second_factor_even_for_the_owner` |
| Second factor required for admin actions | `EnsureTwoFactorConfirmed` middleware | same |
| Short-lived 2FA challenge handle, not a token | `app/Domain/Access/LoginChallenge.php` | `the_payload_the_app_sends_completes_a_two_factor_sign_in` |
| Identical failure for unknown address and wrong password | `LoginController` | `an_unknown_email_and_a_wrong_password_fail_identically` |
| Token abilities frozen at issue time | Sanctum | `a_token_only_carries_the_abilities_its_owner_had_when_it_was_issued` |
| Forced password change on first sign-in | `RequirePasswordChange` middleware | asserted in `AuthorizationTest` |
| Token expiry | `premier.token_ttl_minutes` | returned as `expires_at` |
| Device registration and revocation | `Auth/DeviceController.php` | `PushDeliveryTest`, `MobileClientContractTest` |

### SEC-01 (P0, fixed · `ef40597`) — a deactivated account could still sign in

The full write-up is in `REMEDIATION_TRACKER.md`. In short: `users.is_active` was written by
the admin panel and read by nothing. Deactivation — the control an owner reaches for when
someone leaves — did nothing, and an existing token kept working indefinitely. Fixed at
sign-in and on every authenticated request, with two regression tests.

This is the finding that most justifies the review. It was not visible from the outside: the
admin panel showed the account as inactive, and the account worked.

### SEC-06 (P2, fixed · `240bef2`) — sign-in timing disclosed which addresses have accounts

Measured in this container, rate limiters disabled for the measurement, twelve requests each:

| | p50 | min | max |
|---|---|---|---|
| known address, wrong password | **256.47 ms** | 249.46 | 297.99 |
| unknown address | **3.26 ms** | 2.73 | 4.81 |

A 78.7× difference. `LoginController` calls `Hash::check` only when a user was found; bcrypt
is deliberately slow and skipping it is deliberately fast. The *bodies* are identical and a
test asserts that — enumeration was closed at the body and left open at the clock.

P2 rather than P1 because the population of guessable addresses for a private product with a
handful of named users is small, and knowing an address exists still leaves the password, the
lockout, the rate limit and the second factor. Worth six lines: hash against a dummy digest
when no user is found.

*ASVS 2.2.1 · API Top 10 API2.*

### SEC-03 (P2, fixed · `240bef2`) — a configured re-authentication window that nothing read

`config/premier.php:98` defines `admin_reauth_window_minutes`. A grep across the application
finds exactly one occurrence: the definition. Admin routes do require a confirmed second
factor, but as "has ever been confirmed", never as "was confirmed recently". A setting that
looks like a control and is not one is worse than no setting.

### SEC-09 (P3, fixed · `b8df342`) — a session ended without warning

`expires_at` is returned, stored, and exposed as `tokenExpiresAt()` in
`resources/js/api/client.js` — which nothing calls. The user discovers expiry by being bounced
to sign-in mid-action.

---

## 2. Authorization

### Company isolation

The brief's central structural requirement: two companies, reported separately, with access
granted per company. Implementation:

- `App\Domain\Access\CompanyContext` resolves the companies a request may see, from the user's
  grants intersected with the requested `companies[]` parameter.
- `App\Models\Scopes\CompanyScope` is a global Eloquent scope that **fails closed**: a model
  with no resolved company context returns nothing, rather than everything.
- `App\Models\Concerns\CompanyScoped` applies it.

`tests/Feature/Access/CompanyIsolationTest.php` — 7 tests:

| Test | What it pins |
|---|---|
| `a_user_granted_one_company_sees_only_that_company` | the base case |
| `asking_for_a_company_you_were_not_granted_does_not_widen_the_scope` | the parameter cannot grant |
| `asking_for_both_companies_still_yields_only_the_granted_one` | intersection, not union |
| `fetching_another_companys_order_by_id_is_a_404_not_a_403` | no existence disclosure |
| `a_user_granted_no_companies_sees_nothing_at_all` | fails closed |
| `the_owner_sees_every_company_without_being_granted_them_individually` | owner bypass is deliberate |
| `totals_are_scoped_too_not_just_the_rows` | **the one that catches DB-04** |

That last test is the important one. A company-isolation bug that filters the rows and not the
aggregates shows the right records with the wrong numbers — and DB-04 was exactly that.

*API Top 10 API1 (BOLA) · API5 (BFLA).*

### Permissions

`App\Domain\Access\Permissions` is an explicit catalogue; routes are gated with
`EnsurePermission`. `tests/Feature/Access/AuthorizationTest.php` — 14 tests — covers a closed
route, an opened route, field-level withholding, the owner bypass, and the two-stage admin
gate (`an_admin_route_needs_both_the_section_and_the_specific_permission`).

Sensitive figures are withheld *inside* an otherwise-permitted screen rather than by hiding
the screen: `a_sensitive_figure_inside_an_open_screen_is_withheld_with_a_reason`,
`product_cost_is_hidden_and_so_is_sorting_by_it` (withholding a field is useless if you can
still sort by it), and `vendor_bills_need_permission_to_view_payables`.

### SEC-02 (P1, fixed · `bd0c138`) — privilege escalation through the admin panel

`admin.manage_users` and `admin.manage_roles` let the holder write any permission set,
including ones they did not hold, and edit their own role and account. Every permission below
owner collapsed into one. Fixed with `App\Domain\Access\Escalation`; 7 regression tests in
`tests/Feature/Access/EscalationTest.php`.

*API Top 10 API5.*

---

## 3. The Odoo read-only guarantee

The brief is unambiguous: *"Enforce read-only operation in both application code and the
dedicated Odoo integration user's actual access rights. Do not assume API keys are inherently
read-only."*

Four layers, all in code:

| Layer | Where | What it does |
|---|---|---|
| 1 | `app/Domain/Odoo/MethodAllowlist.php` | An explicit list of 17 provably side-effect-free methods. No pattern matching, no `starts_with('get_')`, no configuration override. A separate `KNOWN_MUTATING` list of 40+ names exists so an attempt produces a loud, precise error. |
| 2 | `app/Domain/Odoo/ModelRegistry.php` | Only registered models are reachable, with only their registered fields. |
| 3 | `MethodAllowlist::scanBody()` | Scans the outgoing request body, **at any depth**, for a nested mutating method name — so a read call carrying a write in its arguments is refused. |
| 4 | `Json2OdooProvider` | Asks Odoo itself whether the integration user may write, and refuses to proceed if the answer is yes — or if it cannot be determined. |

### ODO-01 (P0, fixed · `3d85a51`) — layer 4 called a method Odoo deleted

Layer 4 called `check_access_rights`, removed in Odoo 18.0 against a 19.0 deployment, and the
failure path treated a raise as "could not determine" rather than "refuse". The outermost
proof was not a proof, and it would have failed **open** on the first live connection.

Fixed: the provider now tries `has_access` (Odoo 19), falls back to `check_access`, and keeps
`check_access_rights` listed only so a pre-18 database still answers. An indeterminate answer
refuses. `tests/Feature/Odoo/ReadOnlyGuaranteeTest.php` asserts each layer separately and
asserts the refusal on an unanswerable check.

### SSRF

`app/Domain/Odoo/Support/HostGuard.php`. The Odoo base URL is owner-configurable from the
admin panel, which makes it untrusted input. Before any connection: HTTPS only; default port
only unless whitelisted; host must match the allowlist (exact or `*.suffix`); and the
**resolved IP** must not be private, loopback, link-local or reserved. The DNS check re-runs
at request time, not only at save time, so a host that later resolves into the private range —
DNS rebinding — is still refused.

*ASVS 12.6 · API Top 10 API7.*

### What is not proven

Every statement above is about the code, verified by tests against the **mock provider**. The
integration has never spoken to `your-company.odoo.example`. Three things remain the owner's:

- **OWN-02** — create a dedicated integration user whose Odoo access rights are genuinely
  read-only, so layer 4 has something true to confirm.
- **OWN-03** — generate an API key and authorise the first connection.
- Until both, the read-only guarantee is **four layers of code that have never been tested
  against the thing they guard**.

---

## 4. Secret handling

| Secret | At rest | In transit | In logs | In responses |
|---|---|---|---|---|
| Odoo API key | `Crypt::encryptString` into `api_key_encrypted` | TLS to Odoo only | redacted by `Redactor` | `$hidden` on the model; never serialised |
| User passwords | bcrypt | TLS | never logged | never |
| 2FA secrets | encrypted cast | TLS | never logged | never |
| Sanctum tokens | hashed by the framework | TLS | redacted | returned once, at issue |
| Firebase service account | file, outside the web root | TLS to FCM | redacted | never |
| Backup archives | age X25519, public-key only | — | — | — |

### Secret scanning (SEC-08, P1, fixed · `4550a35`)

`.gitleaks.toml` is committed, so the scan is a repeatable check rather than something a
reviewer runs with ad-hoc flags. Its allowlist covers test fixtures and vendored third-party
files; **nothing in application code**.

```
$ gitleaks git --redact -v .
55 commits scanned.
no leaks found

$ gitleaks dir --redact .
no leaks found
```

Before the fix the history scan reported one finding: a dummy Odoo key in
`ReadOnlyGuaranteeTest.php` at `4549d64` that read like a real one. It now reads
`THIS-IS-NOT-A-REAL-KEY`.

### SEC-07 (P2, fixed · `240bef2`) — eleven call sites, two of which bypassed the redactor

`Redactor` is applied in `AuditLogger`, `SyncRunner`, `OdooClient` and `SyncError`. Two are
not:

- `app/Domain/Reporting/ReportRunner.php:98` — raw exception text into the export record's
  failure reason, which is **shown to the user**.
- `app/Domain/Notifications/NotificationDispatcher.php:217` — raw exception text into a debug
  log.

Most exception messages carry nothing sensitive. A database connection error can carry a DSN.

### NTF-01 (P0, fixed · `510f261`) — financial figures in push payloads

The push payload carried the formatted amount and the partner name. A push notification is
displayed on a locked screen, handled in plain text by Apple's and Google's infrastructure,
and retained by both. The payload now carries a type, a reference and at most a count; the
phone fetches the detail over the authenticated API.
`the_push_never_repeats_what_the_in_app_notification_says` pins it.

*MASVS-STORAGE-2.*

### Development credentials

`PROJECT_STATUS.md` has recorded since Phase 1 that a development owner account exists with a
known password, for local work. It is not a production credential, it is not in the repository
(the scan above is the evidence), and `php artisan premier:reset-password --email=…` retires
it. **OWN-05** — the owner runs that on the deployed instance before anyone else has a URL.

---

## 5. Transport, headers and the browser

`app/Http/Middleware/SecurityHeaders.php` sets, on both page and API responses:

`Content-Security-Policy` · `Strict-Transport-Security` (not over plain HTTP) ·
`X-Content-Type-Options: nosniff` · `X-Frame-Options` · `Referrer-Policy:
strict-origin-when-cross-origin` · `Permissions-Policy` · `X-Robots-Tag`

`tests/Feature/Access/HardeningTest.php` asserts all of it, including
`hsts_is_not_set_over_plain_http` and
`an_unauthenticated_api_call_is_refused_as_json_not_as_a_redirect`.

### SEC-05 (P1, fixed · `164e809`) — the dashboard would not boot under its own CSP

The policy was correct and the application violated it: inline bootstrap data in the Blade
template. Moved to `resources/js/boot.js`, read from a `data-` attribute. The fix is the right
way round — the application changed, not the policy.

### ARC-06 (P2, fixed · `240bef2`) — nginx cancelled its own headers for `/build/`

```nginx
location /build/ {
    expires 1y;
    add_header Cache-Control "public, immutable";
    try_files $uri =404;
}
```

`add_header` in a nested block discards every inherited `add_header`. The security headers set
at server level do not reach any JavaScript or CSS the dashboard loads. `nosniff` is the one
that matters there. The application's own responses are unaffected, which is why the tests
pass.

**Note.** This is in a compose file that has never been built or run.

### SEC-04 (P2, fixed · `240bef2`) — no CORS configuration

`backend/config/` holds fourteen files; `cors.php` is not one, so the framework default
applies. The dashboard is served by the same application as the API and the Flutter app is not
a browser, so **no** cross-origin browser client needs to reach this API. "No origin" is a
much stronger position than the default and is one line away.

*ASVS 14.5 · API Top 10 API8.*

---

## 6. Input validation and injection

### SQL

Raw SQL expressions are used **widely** — 67 occurrences of `DB::raw`, `selectRaw`,
`whereRaw`, `orderByRaw` or `groupByRaw` across the analytics layer. That is not in itself a
finding: these are grouped aggregates with computed identity expressions, which the query
builder cannot express. What matters is whether a user-supplied string reaches one.

Each was read. **None does.** Two patterns carry the weight:

- Every user *value* is a bound parameter: `->whereRaw(self::IDENTITY.' = ?', [$identity])`.
- Every user *keyword* is reduced to a value the code chose, not a string the request sent.
  `CustomerDirectory.php:73` turns the `direction` parameter into a **boolean**
  (`mb_strtolower(...) !== 'asc'`), and line 217 turns that boolean back into a literal
  `'asc'` or `'desc'`. The sort key goes through a `match` with a safe default, so an
  unrecognised key orders by the identity expression rather than by anything the caller wrote.

So the sort controls are guarded twice: by `Rule::in(['asc','desc'])` in
`CustomerListRequest`, and again by never letting the string itself become SQL. That is the
right shape — validation can be relaxed by a future edit; the boolean cannot carry an
injection.

### The rest

- Every write endpoint takes a FormRequest. `app/Http/Requests/` holds the rules.
- Vue escapes by default. `v-html` is used **once**, at
  `resources/js/pages/SettingsPage.vue:204`, to insert the 2FA enrolment QR code — an SVG the
  *server* renders from the enrolment URI, not user input, and the code comments say so. It is
  the one case where markup insertion is the point. Acceptable, and worth keeping an eye on:
  if that SVG ever comes from anywhere but the server's own renderer, it stops being safe.
- The Flutter app renders text through widgets, not a web view.

### SEC-10 (P2, **found and fixed during this audit** · uncommitted at the time of writing)

Spreadsheet formula injection. `ReportWriter::stringify()` cast every cell to a string and
wrote it. Excel, Numbers and LibreOffice all read a cell beginning with `=`, `+`, `-`, `@`, a
tab or a carriage return as a **formula**.

The values in these reports come from Odoo: partner names, order references, product labels.
A partner named `=cmd|'/c calc'!A1` becomes executable content in a file the owner opens on a
different machine from the one that made it — and export files are precisely the artefacts
that travel.

The threat model is narrow, which is why it is P2: creating such a name needs Odoo write
access, and whoever has that already has the data. But the person who *opens* the export is
often not the person who owns the Odoo instance.

**Correction.** `ReportWriter::safeCell()` prefixes a leading apostrophe — the one mitigation
every spreadsheet application understands — and only where it is needed. The false positive
that would have mattered is negative money: `-1,234.500` must stay a number, so a value that
is only digits, separators and a leading sign is left alone.

**Regression test.** `tests/Feature/Reporting/ExportTest.php` —
`a_name_that_looks_like_a_formula_is_exported_as_text` (five risky shapes) and
`a_negative_amount_is_still_a_number` (six that must not be touched).

**Verification.** `php artisan test --filter=Export` — 17 pass, 187 assertions.

*ASVS 5 · API Top 10 API3 · CWE-1236.*

---

## 7. Audit trail

`app/Domain/Access/AuditLogger.php`, with `Redactor` applied. Four tests in
`HardeningTest.php` make the trail append-only in practice as well as in intent:

- `an_audit_entry_cannot_be_edited`
- `an_audit_entry_cannot_be_deleted`
- `there_is_no_endpoint_that_writes_to_the_audit_log`
- `the_logger_records_who_did_what_rather_than_only_that_it_happened`

A failed sign-in for an **unknown** address is logged without the address, so the audit trail
does not become a list of guessed email addresses — a small decision, in `LoginController`,
that is easy to get wrong.

44 action types are translated in both languages (UI-03), so the Arabic audit log reads as
Arabic rather than as keys.

---

## 8. Dependencies

| Ecosystem | Command | Result |
|---|---|---|
| PHP | `composer audit` | `No security vulnerability advisories found.` |
| JavaScript | `npm audit` | `found 0 vulnerabilities` |
| Dart | `flutter pub outdated` | no advisories; one dependency pinned behind a resolvable version (`cross_file` 0.3.5+5 against 0.4.0), one constrained (`vector_math`) |

Scanned 2026-12-13, in this container. An advisory published tomorrow is not covered by a scan
run today, which is the argument for running these in CI on a schedule rather than once —
**not currently done**, and worth doing before deployment.

---

## 9. Mobile (MASVS)

| Requirement | State |
|---|---|
| MASVS-STORAGE-1: no sensitive data in app storage | The token is held in memory and in secure storage; figures are not cached to disk |
| MASVS-STORAGE-2: no sensitive data in logs or notifications | NTF-01 fixed exactly this |
| MASVS-CRYPTO | No cryptography is implemented in the app; it delegates to TLS |
| MASVS-AUTH-1: remote authentication | Token issued by the backend, with a 2FA challenge |
| MASVS-NETWORK-1: TLS | Enforced by the client; the API refuses plain HTTP |
| MASVS-PLATFORM-2: no sensitive data in IPC | The share sheet passes a file the user chose to export |
| MASVS-CODE-4: no debug code in release | `flutter analyze` clean; `grep -rn "print(" mobile/lib` returns 0 |
| MASVS-RESILIENCE | **Not addressed.** No root/jailbreak detection, no anti-tampering. For a private internal app distributed to a handful of known devices this is a defensible omission, stated rather than hidden. |

Not verified, and cannot be from here: anything requiring a built binary. **OWN-08.**

---

## 10. What a real penetration test would still be for

This audit read the code and ran its tests. It did not attack a running system, because there
is no running system. Specifically untested:

- TLS configuration and certificate handling on a real host
- Behaviour under concurrent load, including whether the rate limiters hold
- Session fixation and token replay against a live deployment
- Anything about the deployed nginx, since the compose stack has never been built
- The Odoo integration against the real server, which is the whole point of the product

A deployment to staging (**OWN-05** onward) is the precondition for all of it.
