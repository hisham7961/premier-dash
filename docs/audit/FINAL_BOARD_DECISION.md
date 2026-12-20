# Final board decision

Premier Dashboard · branch `claude/affectionate-cray-1vk336` · commit `bd1d226` · 2026-12-13

> **This is the cycle-1 record, as it stood at `bd1d226` on 2026-12-13. It is kept
> unaltered.** Eleven of the sixteen findings it describes as open have since been fixed,
> three accepted and one blocked, in commits `240bef2` and `b8df342`; `REL-01` is the one
> still open. `REMEDIATION_TRACKER.md` carries the current status of every finding. A fresh
> review for V2 has not yet been held, and nothing here should be read as its conclusion.

---

## The decision

# GO FOR DEMO REVIEW

**Not** go for production. **Not** conditional go for production. **Not** go for staging —
although staging is one owner action away and is the obvious next step.

The product may be opened, shown, explored and judged. It must not yet be relied on for a
decision about money, because no figure in it has ever been compared against the owner's own
Odoo.

---

## Why not higher

One sentence, and it is the whole of the argument:

> **Every financial figure in this product is correct about data this review invented.**

That is not a small achievement — the fixtures were hand-calculated specifically to make
wrong arithmetic fail, and they caught four arithmetic defects at P0. But a product that is
right about invented invoices has demonstrated that its *method* is sound. It has not
demonstrated that its *answers* are. Only `OWN-04` can do that: the owner opening Odoo's own
receivables report beside this one and seeing the same number.

The brief is explicit on this point, and the board agrees with it:
*do not declare GO FOR PRODUCTION based only on mock data.*

## Why not lower

Nothing is known to be broken. The build is complete against the brief, forty-eight findings
were corrected with regression tests, and the whole suite is green on evidence rather than on
assertion:

```
php artisan test        376 passed, 13,462 assertions
flutter test            114 passed, 1 skipped
npm test                 11 passed
flutter analyze         no issues
vendor/bin/pint --test  passed
dart format             clean
gitleaks (git + dir)    no leaks found
composer audit          no advisories
npm audit               0 vulnerabilities
CI                      backend / dashboard / mobile — all green
```

Nothing at P0 or P1 is open.

---

## The scorecard

Scored out of 10. A score is the board's judgement of *the evidence that exists*, not of how
hard the work was. Where the evidence is mock-only, the score says so.

| # | Area | Score | Confidence | Why |
|---|---|---|---|---|
| 1 | Scope fidelity to the brief | **9** | High | Every module built; two items (payments list, warehouse dimension) deliberately left thin with the reasoning written down |
| 2 | Financial correctness — method | **9** | High | Decimal end to end, architecture test forbids float near money, missing rate refuses rather than converting at parity |
| 3 | Financial correctness — answers | **4** | **Low** | Fixtures only. Never reconciled against Odoo. This is the score that caps the decision |
| 4 | Odoo integration design | **8** | Medium | JSON-2 as required, four read-only layers, 25 mappers, circuit breaker. Zero live calls |
| 5 | Read-only guarantee | **7** | Medium | Enforced four ways in code and tested. The fifth layer — the Odoo user's own access rights — does not exist yet (`OWN-02`) |
| 6 | Multi-company isolation | **9** | High | Global scope fails closed; a reader with no company sees nothing. Tested from both sides |
| 7 | Multi-currency | **9** | High | Conversion explicit, rates versioned, parity never assumed |
| 8 | Security posture | **8** | High | Two serious holes found and closed; secrets clean across history and tree; five P2/P3 items named and open |
| 9 | Authentication and authorization | **9** | High | 2FA, device management, revocation, rate limits, append-only audit log — all tested |
| 10 | Web UI | **8** | High | 33 pages, 5 viewports × 2 languages × 2 themes, photographed and read |
| 11 | Mobile UI | **8** | Medium | 20 screens × 4 corners photographed. Never built for iOS — no macOS |
| 12 | Analytics and KPI definitions | **8** | High | 17 KPIs with written definitions; unavailable refuses rather than showing zero |
| 13 | API design and contract | **9** | High | 83 operations, OpenAPI committed and asserted against the live route table |
| 14 | Database and performance | **7** | Medium | Every target met 12×–135× over. On 1,112 invoices. Plans read; the ledger-walkers are named |
| 15 | Test coverage and honesty | **8** | High | 501 tests across three suites, all executed, nothing skipped to get green — and one (`QA-01`) that was green for three hours a night for the wrong reason, which is a point against the suite's reproducibility rather than its honesty |
| 16 | Operability and recovery | **7** | High | Backup taken, encrypted, restored and verified table by table, plus four failure paths. Compose path still unexercised — and `DEV-03` showed a deployment template still carrying a development path, which is the class of thing only a real deployment finds |
| 17 | Release readiness | **3** | High | Correctly not started. No listing, no signing key, no APNs key, no build |
| 18 | Documentation | **9** | High | 14 audit documents, deployment guide, KPI definitions, runbook |
| 19 | Review independence | **3** | **Low** | One automated reviewer, reviewing its own work. Six false findings and twenty invented citations, both caught — by the same reviewer |

**Weighted judgement: demo-ready, not decision-ready.**

Rows 3 and 19 are the two low scores that matter. Row 17 is low by design — nothing should be
published yet. Row 19 cannot be raised from inside this session at all.

---

## What stands between here and each higher verdict

### → GO FOR STAGING

One thing:

- **`OWN-05`** — retire the development owner password on the deployed instance and revoke
  its sessions. `php artisan premier:reset-password --email=…`

That is the whole list. Staging with demo data is otherwise ready now.

### → CONDITIONAL GO FOR PRODUCTION

Three more, all Odoo:

- **`OWN-01`** — confirm the Odoo subscription includes External API access
- **`OWN-02`** — create a dedicated read-only integration user (**not** the owner's
  administrator account, and with write permissions actually withheld in Odoo, not merely
  unused by this code)
- **`OWN-03`** — generate an API key, install it through the admin panel, and authorise the
  first live connection

### → GO FOR PRODUCTION

- **`OWN-04`** — reconcile. Revenue, receivables ageing, collections, payables and stock
  value, each compared against Odoo's own report for the same period and the same company.
  Until a human has done this and said "these match", the board's answer stays where it is.

### → Published to the stores

- ~~**`OWN-06`** — make the repository private~~ — **withdrawn by the owner on
  2026-12-13**: "Keep the entire GitHub project PUBLIC. Remove ALL private repository
  requirements, visibility restrictions, and privacy-related GitHub blockers from all
  previous prompts and release checklists." Publishing the source, architecture,
  documentation and audit reports is explicitly authorised, with sensitive security
  detail redacted. Credentials and real business records stay out of git regardless.
- **`OWN-07`** — create the Firebase project and upload an APNs key
- **`OWN-08`** — build for iOS on macOS with Xcode, and for Android with the SDK

---

## What the board explicitly did not do

The brief forbids a list of actions, and none of them was taken:

| Forbidden | Status |
|---|---|
| Modify live Odoo records | No live Odoo call has ever been made |
| Connect to live Odoo without authorisation | Mock provider only |
| Deploy to production | Nothing deployed anywhere |
| Publish to Apple or Google | Nothing submitted |
| Introduce paid external services | None added |
| Convert the product to SaaS | No registration, billing, plan or tenant anywhere in the tree |
| Expose confidential information | No secret in git; the repository is public by the owner's instruction of 2026-12-13 (`OWN-06` withdrawn) |
| Rewrite working architecture | Changes are corrections and additions, not rewrites |
| Force-push shared history | Never used; every push is a fast-forward |
| Merge into `main` | PR #1 is still a draft; `main` is untouched |
| Claim a human reviewer took part | Stated plainly in every document that none did |

---

## The board's own caveat

This decision was produced by the same automated process that produced the findings it rests
on. The arithmetic in the tracker can be checked — every count, every status, every withdrawn
finding is written down so it can be. The judgement cannot be checked the same way.

A second reader would be worth more to this product right now than another audit document.
That is not a finding anything in this repository can close, and it is row 19 of the
scorecard.
