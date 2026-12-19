# Defects found during remediation that no discovery finding names

Phase D was not a second discovery round, and none of these was looked for. Each was found by
fixing something else, running something, or rebuilding the container, and each is recorded here
rather than in `FINDINGS_REGISTER.md` because that register is the adjudicated outcome of Phase B
and must keep saying what the board was asked to judge.

Where one of these was fixed, it is named in the commit that fixed it. Where it was not, this file
is the whole of the record and the final report carries it as a residual risk.

---

## D1 — `composer.json` declares no `ext-bcmath` and the application calls it directly

**Fixed.** Full evidence in `RESUMED_ENVIRONMENT.md`: the suite opened with 46 failures on a
container without the extension, across ten files, while `composer.json` named no `ext-` entry at
all and CI's own comment said the application does not need it. `OdooReconciliationDiscrepancies`
calls `bccomp`, `bcmul` and `bcdiv` itself at five lines. `infrastructure/Dockerfile:44` installs
it, so the shipped image was never at risk; a host built any other way fatals inside the Data
Quality Center.

---

## D2 — the captured KPI dictionary had drifted from the dictionary it mirrors

**Fixed.** `tools/screens/fixtures/definitions.json` is the recorded response of
`/kpis/definitions`, and nothing kept it in step with `KpiDefinitions`. Four entries had been
renamed in the source — `Cost of sales` to `Cost of sales (books)` and three like it — and the
fixture still carried the old names, so every photographed card showed a title the application had
stopped using. Its sibling `analytics-metrics.json` was guarded by `ScreenFixtureDriftTest`; this
one was not, and now is. Found while applying a web-cluster handoff that needed two entries added
to the dictionary.

---

## D3 — two export workers on one host can answer 500 on a PDF export

**Not fixed. Pre-existing, reproduces at the review baseline, and recorded as a residual risk.**

`ReportWriter::render()` asks headless chromium for a PDF. Chromium exits 0 having printed
nothing, `pdf()` throws at `ReportWriter.php:202`, and `POST /api/v1/exports` answers **500**.

Observed on `sales_over_time.pdf`, `tax_by_category.pdf` and `tax_by_supplier.pdf` on different
runs. It passes when the export is run alone and fails inside longer runs, and it reproduces
against the **committed** `ReportWriter` — so it is not anything Phase D introduced. It is also not
the sandbox fallback: `/opt/pw-browsers/chromium` exits 1 under root and the fallback fires
correctly.

The mechanism: no `--user-data-dir` is passed, so every render shares chromium's default profile.
Chromium's singleton lock makes a second instance forward its command line to the first and exit 0
— successfully, having written nothing. In this container the two instances are two tests; in
production they are **two export workers on one host, which is the ordinary state of the `exports`
supervisor**.

The obvious fix was tried and reverted: a throwaway profile per render did not reliably clear it
and took the PDF loop from about 1 second to about 17. `ReportWriter.php` is at `HEAD` byte for
byte.

The shape of a fix, for whoever takes it: `render()` already retries, and the retry loop treats
only a thrown exception as a failed attempt. "The process succeeded and the file is absent" is also
a failed attempt, and should re-enter the loop rather than escape it; only an attempt-exhausted
render should throw. That is a change to a loop that already exists, needs no new profile per
render, and does not touch the hot path.

Until then: a PDF export can intermittently answer 500 under concurrency. No figure is wrong and
nothing is disclosed — the request fails and the owner retries — but a 500 on a surface the owner
uses is a release-relevant fault and it is not corrected in this branch.

---

## D4 — `counterparty` discloses customer names to a tax reader

**Open by decision, not by omission.** The new `DimensionPermissions` table classifies
`counterparty` as deliberately open, with the reasoning written into the file: it is carried by the
tax sources only, and gating it on `sales.view_customers` would remove a column the tax reports are
documented to carry. The consequence is that a holder of `finance.view_tax` without
`sales.view_customers` sees customer and supplier names in a tax breakdown.

Whether that is the right trade is the owner's call, not the board's. It is named here so the
decision is a decision rather than an accident, and the classification test means a dimension added
later cannot inherit the same silence.

---

## D5 — the host-install procedure names an nginx too old for the configuration it ships

**Not fixed.** `DEPLOYMENT.md:22` says nginx 1.24 or newer. `infrastructure/nginx/premier.conf:24`
uses `http2 on;`, which is nginx 1.25.1 syntax — 1.24 rejects it as an unknown directive and will
not start. Found by running `nginx -t` while fixing the healthcheck, not by reading.

The shipped image is `nginx:1.27-alpine`, so no release is affected. A host install that follows
§3 on 1.24 does not come up.

**Fixed after this file first recorded it as open.** `DEPLOYMENT.md:23` now says 1.25.1 and names
the directive that sets the floor. The CI step validates the configuration against 1.27 and still
would not catch a wrong floor in the document, so the number and the directive are stated together
where a reader provisioning a host will meet them.

---

## D6 — the Integration Center lists every connected account's companies

**Open by justification, not by omission.** `OdooConnectionController::index` bounds its company
list by `odoo_connection_id` rather than by the reader's company grant, so a holder of the
administrative permission sees the companies of every connected Odoo account.

That is plausibly what the Integration Center is for — it exists to administer accounts, including
ones whose companies nobody has been granted yet. It was not changed. What changed is that it is no
longer invisible: it is now an entry in `HttpCompanyScopeTest`'s allowlist with that justification
written beside it, so the next reader of that test meets the decision rather than the silence.

---

## D7 — one test is not perfectly isolated

**Not a defect in the application.** `DrilldownFilterTest::a_document_carrying_a_product_twice_is_
listed_once` failed once inside a `--filter=Product` run and passes in its own file and in the full
suite. It looks like cross-test state rather than a product fault, and it is recorded so that a
future flake in that file is read as a known shape rather than investigated from scratch.
