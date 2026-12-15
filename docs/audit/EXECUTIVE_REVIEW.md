# Executive review

Premier Dashboard · branch `claude/affectionate-cray-1vk336` · commit `bd1d226` · 2026-12-13

> **This is the cycle-1 record, as it stood at `bd1d226` on 2026-12-13. It is kept
> unaltered.** Eleven of the sixteen findings it describes as open have since been fixed,
> three accepted and one blocked, in commits `240bef2` and `b8df342`; `REL-01` is the one
> still open. `REMEDIATION_TRACKER.md` carries the current status of every finding. A fresh
> review for V2 has not yet been held, and nothing here should be read as its conclusion.

This is the synthesis. Thirteen other documents in this folder hold the detail; this one holds
the argument. Read it on its own if you read nothing else, and go to the others when you
disbelieve something.

---

## What this review is, and what it is not

**It is:** two full passes over a finished build by an automated reviewer working through
seventeen named review roles, one perspective at a time. Seventy-one findings. Forty-eight
corrected with a regression test and a commit. Every number in these documents is the output
of a command that was run in this repository, and every file path was checked against the
filesystem before it was written down.

**It is not:** an independent review. No human reviewer, no external auditor and no
third-party specialist took part. The "agents" under `.claude/agents/` are review *roles* this
session worked through; the name in each finding's Agent column says which role found it, and
nothing more. One automated reviewer checking its own work is worth less than a second pair of
eyes, and the right way to read this document is as a thorough self-audit that says where it
is uncertain.

**It is also not a verdict on the figures.** Every financial number in this product has been
checked against hand-calculated fixtures and against nothing else. The owner's real Odoo has
never been contacted. That is the single largest open question in this review and it is not
one more testing can close.

---

## The headline

The product is **complete against the brief and correct against its own data**. It is not
ready for production, and the reasons are not defects — they are eight things only the owner
can do, of which the first three are the Odoo connection.

In one line: **build finished, correctness demonstrated on mock data, production blocked on
the owner.**

---

## The five things this review changed

### 1. Nine P0 findings, and most of them were wrong numbers shown as right numbers

This is the class of defect this product exists to avoid. Nine findings reached P0; four of
them are arithmetic (`FIN-01`, `FIN-02`, `DB-04`, `DB-09`), two are a way in that should not
have existed (`SEC-01`, `NTF-01`), and three are failures that would have been silent
(`NTF-02`, `ODO-01`, `DB-01`). The three worth naming here:

- **`FIN-01`** — receivables ageing bucketed the *current* ledger balance by the invoice's
  original due date. An invoice issued in March and paid in June appeared in the 90-day
  bucket at its full original value, forever. The ageing report was not a report of what is
  owed; it was a report of what was once invoiced, arranged by date.
- **`FIN-02`** — collections counted the demo generator's own internal transfers as customer
  payments. Cash in looked better than it was.
- **`NTF-01`** — the push payload carried the amount and the customer's name into the
  notification body, which is rendered on a locked phone screen.

And the one that would have been silent: **`NTF-02`** — adding a new sync step left its
checkpoint incomplete, and the alert engine, reading "not every source is current", stopped
sending *every* alert rather than the ones that source feeds. The owner would have seen no
notifications and no error.

All nine are fixed, each with a test that fails against the old code.

### 2. One surface in four did not exist

The compliance matrix — the exercise of reading the brief line by line and looking for each
item in the tree — found **four required surfaces the build had not produced**: customers,
suppliers and purchasing, reports on the phone, and global search.

This is the finding that matters most for how the rest of the review should be read, because
none of it was visible from inside the product. The data was mirrored. The permissions
existed, and the owner's role was granted them. Nothing anywhere said "you have permission to
view customers and there is no screen behind it". A test suite cannot find a missing feature;
only reading the requirement against the tree can.

All four are now built, tested and photographed. The fourth — global search — was found
while this very document's sibling, `MASTER_PROMPT_COMPLIANCE.md`, was being updated to say
the other three were done.

### 3. Six findings from the first pass were not true

Six lower-severity findings carried into the second cycle on the strength of the first
cycle's summary. A re-check against the code found that all six described things the code
already did correctly — a circuit breaker that exists, security headers that are asserted,
quiet hours that do cross midnight, a notification cap that is per-recipient, a retry backoff
that is configured.

They are **withdrawn and named**, not deleted, in `REMEDIATION_TRACKER.md` and `QA_REPORT.md`
§5, so the arithmetic of this review can be audited rather than taken on faith.

The lesson was applied: every citation in every one of these documents was re-run against the
filesystem rather than recalled. That exercise caught twenty invented file paths in the first
draft of the tracker — test files and source files that did not exist. They were replaced
with the real ones before anything was committed.

### 4. A screenshot proves what is in frame and nothing else

Two of the most instructive findings came from looking rather than from testing:

- **`UI-01`** — an invoice four days overdue was labelled "4 days left". The number was
  right; the label was borrowed from the inventory-expiry dictionary. No test could have
  caught it, because nothing was wrong with the value. It was found by reading a picture.
- **`UI-13`** — the new search box had two defects, both in the region that all four
  screenshots of it had cropped away. They were found while writing the same feature for the
  phone, and verified afterwards by reading the rendered DOM back as text rather than by
  taking a fifth picture.

### 5. One test was passing because of what time it was

Found at 21:07 UTC, by running a filtered suite to check a count for the owner's report. One
test failed that had passed an hour before. `ExpiringStockDetector` counts days from the start
of today in Asia/Kuwait; the test built its fixture from UTC `now()`. After 21:00 UTC it is
already tomorrow in Kuwait, so the test disagreed with the code by a day for three hours out
of every twenty-four.

The assertion was right and the fixture was wrong, so the fixture was fixed and the assertion
left alone — then the whole suite was re-run *inside* that window to see whether any other
test shared the defect. None did.

It is `QA-01`, it is P2, and it is in this summary because of what it says about the rest of
these documents: **a green suite is a claim about the moment it was run.** Every table of
results in this folder is a command and its output at a point in time, and at least one row
of one of them was, for three hours a night, not true.

---

## Where the product stands, by area

| Area | Verdict | The one thing to know |
|---|---|---|
| **Financial correctness** | Sound, on mock data | Decimal throughout, no float touches money, an architecture test enforces it. Three P0s found and fixed. Nothing reconciled against real Odoo |
| **Odoo integration** | Correct by construction, unproven in practice | JSON-2 as the brief requires, four independent read-only layers, 25 mappers. Zero live calls ever made |
| **Security** | Strong, with named residue | Four security findings fixed: one P0 — a deactivated account could still sign in — and `SEC-02`, an admin who could grant themselves permissions they did not hold. gitleaks clean over 55 commits and over the working tree; `composer audit` and `npm audit` clean. Five remain open at P2/P3, the sharpest being a login timing oracle (`SEC-06`) |
| **Multi-company and currency** | Fails closed, which is the right direction | A reader with no company sees nothing, not everything. A missing exchange rate refuses rather than converting at parity |
| **Web UI** | Complete and photographed | 33 pages, every one rendered at five viewports × two languages × two themes |
| **Mobile UI** | Complete and photographed, never built for iOS | 20 screens × four corners = 80 photographs. `flutter analyze` clean. **No iOS binary exists** — this is a Linux container |
| **Analytics** | Defensible | 17 KPIs with written definitions; an unavailable figure refuses rather than showing zero |
| **Performance** | Comfortable, on demo volumes | Every target met with 12×–135× margin. The margin is the only reason to be comfortable: 1,112 invoices is not a production dataset. **Superseded at volume on 2026-12-15 — `docs/v2/PERFORMANCE.md` measures 150,000 invoices and twelve of 43 cases miss their target** |
| **QA** | Real | 376 backend tests / 13,462 assertions, 114 mobile tests, 11 web tests. All executed, none skipped to get green. One was passing for the wrong reason (`QA-01`) and its premise was fixed rather than its assertion relaxed |
| **DevOps** | Backup now proven; CI caught a half-fix | The backup was a script nobody had run — now taken, encrypted, restored and verified table by table, plus four failure paths. And `DEV-03`: a finding marked fixed had been fixed in the code and not in the template every deployment is copied from |
| **Release** | Not started, correctly | No store listing, no signing key, no APNs key, no build. Nothing has been published |

---

## The three honest weaknesses

**One.** *Everything financial is proven against fixtures.* The hand-calculated test data is
good — it was written to make specific arithmetic fail — but it is data this review chose. A
figure that is right about invented invoices can still be wrong about real ones, and the only
thing that settles it is `OWN-04`: the owner comparing this product's numbers against Odoo's
own reports, once the connection exists.

**Two.** *The reviewer reviewed itself.* Six withdrawn findings and twenty invented citations
in one draft are the measurable evidence of what that costs. Both were caught, which is
something; neither would have been caught by the process that produced them, which is the
point.

**Three.** *Performance is measured on a dataset two orders of magnitude too small.* Every
query plan in `DATABASE_PERFORMANCE_AUDIT.md` was read, and the ones that walk the ledger are
named. They are fine at 8,667 lines. Nobody has seen them at 800,000.

---

## What the board is being asked to decide

Not whether the product works — it does, on the data it has.

The decision is whether a product whose numbers have never been compared against the system of
record may be called production-ready. The board's answer is in `FINAL_BOARD_DECISION.md`, and
it is no — not because anything is known to be wrong, but because "nothing is known to be
wrong" and "it has been checked" are different statements, and only the owner can turn the
first into the second.

---

## Where to go next

| Question | Document |
|---|---|
| What is still open? | `REMEDIATION_TRACKER.md` — every finding, every status, one place |
| Does the build match the brief? | `MASTER_PROMPT_COMPLIANCE.md` |
| Are the numbers right? | `FINANCIAL_AUDIT.md`, `DATA_ANALYTICS_AUDIT.md` |
| Is it safe? | `SECURITY_AUDIT.md` |
| Will it hold up? | `DATABASE_PERFORMANCE_AUDIT.md`, `QA_REPORT.md` |
| Is the Odoo side right? | `ODOO_INTEGRATION_AUDIT.md` |
| Does it look right? | `WEB_UI_UX_AUDIT.md`, `MOBILE_UI_UX_AUDIT.md` |
| Can it be run and recovered? | `DEVOPS_AUDIT.md` |
| Can it be shipped? | `RELEASE_READINESS.md` |
| So what? | `FINAL_BOARD_DECISION.md` |
