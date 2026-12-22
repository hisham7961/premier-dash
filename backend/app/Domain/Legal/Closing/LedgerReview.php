<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Models\ClosingPeriod;

/**
 * What the ledger checks said about a closing period — V4 §12 R12.4.
 *
 * R12.4 asks for the existing `LedgerCheck` interface to be run for a closing period and its
 * outcome recorded against the period, "so a close reports which checks ran, which found something,
 * which were withheld and which were not checked". That engine is `BooksAudit` (in
 * `Domain\Intelligence\Audit`), with its seven checks, and its `run()` already returns exactly
 * `clean / checks_run / findings / not_checked / withheld`.
 *
 * ## Why this is an interface here rather than a call to it
 *
 * `ARCHITECTURE.md` §2 gives `Legal` three dependencies — `Access`, `Approvals` and `Money` — and
 * `Intelligence` is not among them. `ModuleBoundaryTest` fails in both directions, so importing
 * `BooksAudit` from this module would need the table and the test changed in the same commit, which
 * is the Lead Architect's call and not a workstream's.
 *
 * So the close declares the *shape* it needs and ships with the honest default. The adapter that
 * answers it from `BooksAudit` lives outside `app/Domain/Legal` — a container binding is enough,
 * and `app/Providers` is not governed by the boundary map — and until one is bound every check
 * reads as **not checked**.
 *
 * ## Not checked is never clean
 *
 * That is the whole reason this abstraction is allowed to exist rather than being quietly skipped.
 * `CheckResult::notChecked()` keeps an unrun check out of the clean set structurally, and
 * `BooksAudit` computes `clean` as `$ran > 0 && $found === []` — a run over nothing is not clean.
 * {@see NoLedgerReview} reproduces that exactly: `clean` is false, `checks_run` is nought, and the
 * reason says that no check source is configured. A close reading this gets "nobody has looked",
 * which is the truth, instead of an empty findings list that reads as reassurance — §35's "incomplete
 * evidence is not confirmed compliance", and R12.15's "never an empty list that reads as
 * reassurance".
 */
interface LedgerReview
{
    /**
     * The outcome of the ledger checks over this period's company and span.
     *
     * The return shape is `BooksAudit::run()`'s, deliberately, so that an adapter is a pass-through
     * rather than a translation — a translation is where a `not_checked` becomes an absent key and
     * then reads as clean.
     *
     * @return array{
     *     clean: bool,
     *     checks_run: int,
     *     findings: list<array<string, mixed>>,
     *     not_checked: list<array<string, mixed>>,
     *     withheld: list<array<string, mixed>>,
     *     reason: string|null,
     *     reason_ar: string|null,
     * }
     */
    public function for(ClosingPeriod $period): array;
}
