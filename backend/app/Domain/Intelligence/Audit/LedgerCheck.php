<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * One question asked of the books, answered by arithmetic.
 *
 * The rule this interface exists to enforce is the brief's: *"A second LLM agreeing with an
 * answer is not financial verification."* Every check here is a query with a stated rule and a
 * reproducible answer. A model may read the result and write it as a sentence; it does not
 * decide whether the books balance, and it cannot add a finding of its own — there is no path
 * from a model into this list.
 *
 * `method()` is not documentation. It is returned with the result, so the reader is told the
 * rule that produced the finding in the same breath as the finding, and can disagree with the
 * rule rather than only with the number. `remediation()` travels the same way, and it is always
 * something a person does in Odoo: nothing in this platform can do it for them.
 */
interface LedgerCheck
{
    /** Stable identifier, and the finding's type. It appears in every payload and in the documentation. */
    public function key(): string;

    /** @return array{en: string, ar: string} */
    public function title(): array;

    /** @return array{en: string, ar: string} The rule, in one sentence. */
    public function method(): array;

    /**
     * How much it matters when it finds something.
     *
     * Fixed by the check, not by the size of what it found: a ledger that does not balance is
     * urgent at one entry, and a draft invoice is context at a hundred.
     */
    public function severity(): string;

    /**
     * What a finding of this check rests on: `Finding::CONFIRMED` where two recorded figures that
     * should agree do not, `Finding::WARNING` where the record is only worth a look.
     *
     * The quality module's own two words, so a reader meets one vocabulary for both. Never a
     * percentage: nothing here can measure how likely a finding is to matter.
     */
    public function confidence(): string;

    /** @return array{en: string, ar: string} What a person can do about it in the source system. */
    public function remediation(): array;

    /** The permission a reader needs before this check runs at all. */
    public function permission(): ?string;

    public function examine(AuditScope $scope): CheckResult;
}
