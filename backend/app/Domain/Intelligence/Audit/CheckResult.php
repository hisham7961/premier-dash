<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use JsonSerializable;

/**
 * What one check found, or why it could not look.
 *
 * Three outcomes, and the third is the reason this class is not a boolean. *Clean* and *not
 * checked* are the two states an audit must never blur, because a reader takes an audit's
 * silence as assurance. A check that could not run — the dataset was never synchronised, the
 * period has no documents of the kind it examines — says so, and the audit reports it beside
 * the checks that did run rather than counting it towards a clean verdict.
 *
 * `affected` is exact. `evidence` is capped, and `evidence_capped` says when more exist. A
 * model reading this can therefore say "four hundred and twelve entries, three shown" and be
 * right, which it could not do from a truncated list alone.
 *
 * `unjudged` is the space between the two: records the check met and could not decide about,
 * counted and explained, so "clean" is never read as covering them.
 */
final class CheckResult implements JsonSerializable
{
    /** The check ran and found nothing. */
    public const CLEAN = 'clean';

    /** The check ran and found something. */
    public const FOUND = 'found';

    /** The check did not run. Not the same as clean. */
    public const NOT_CHECKED = 'not_checked';

    // ─── Why a check did not run ───

    /** The period holds no record of the kind this check reads. */
    public const NOTHING_TO_EXAMINE = 'nothing_to_examine';

    /** Odoo has the dataset and this platform has never read it. */
    public const NEVER_SYNCHRONISED = 'never_synchronised';

    /** The record the check reads is not here: Odoo does not offer it, or nobody keeps it there. */
    public const SOURCE_NOT_HELD = 'source_not_held';

    /** Nobody has said which accounts the check is about, which somebody who may name them can do. */
    public const ACCOUNTS_NOT_NAMED = 'accounts_not_named';

    /** Nobody has said which parties, relationships or registrations the check is about, or what decides a rule. */
    public const NOT_CLASSIFIED = 'not_classified';

    /** No approved rule covers the question for this company and period. */
    public const NO_RULE_IN_FORCE = 'no_rule_in_force';

    /** The period lies before what this platform has read. */
    public const OUTSIDE_COVERAGE = 'outside_coverage';

    /** No company this reader may see is in scope. */
    public const NO_COMPANY = 'no_company_in_scope';

    /** The check needs two companies' books and one is in scope. */
    public const NEEDS_ANOTHER_COMPANY = 'needs_another_company';

    /** The check stopped before it finished. */
    public const FAILED = 'could_not_finish';

    /** @var list<string> */
    public const REASONS = [
        self::NOTHING_TO_EXAMINE,
        self::NEVER_SYNCHRONISED,
        self::SOURCE_NOT_HELD,
        self::ACCOUNTS_NOT_NAMED,
        self::NOT_CLASSIFIED,
        self::NO_RULE_IN_FORCE,
        self::OUTSIDE_COVERAGE,
        self::NO_COMPANY,
        self::NEEDS_ANOTHER_COMPANY,
        self::FAILED,
    ];

    /**
     * @param  array{en: string, ar: string}|null  $said  Why it was not checked.
     * @param  list<array<string, mixed>>  $evidence
     * @param  array<string, mixed>  $figures  Measured numbers the finding is built from.
     * @param  list<string>  $affectedPeriods  The months (`2026-03`) the finding is about, which is
     *                                         not the same thing as the period that was examined.
     * @param  list<array{count: ?int, en: string, ar: string}>  $unjudged
     * @param  list<array{company_id: int, code: string, said: array{en: string, ar: string}}>  $skipped
     *                                                                                                    companies this check could not look at, in a scope where it could look at another
     */
    private function __construct(
        public readonly string $status,
        public readonly int $examined,
        public readonly int $affected,
        public readonly ?string $amount,
        public readonly ?string $currency,
        public readonly array $evidence,
        public readonly bool $evidenceCapped,
        public readonly array $figures,
        public readonly ?array $said,
        public readonly ?string $code = null,
        public readonly array $affectedPeriods = [],
        public readonly array $unjudged = [],
        public readonly array $skipped = [],
    ) {}

    /**
     * @param  array<string, mixed>  $figures
     * @param  list<array{count: ?int, en: string, ar: string}>  $unjudged
     */
    public static function clean(int $examined, array $figures = [], array $unjudged = []): self
    {
        return new self(self::CLEAN, $examined, 0, null, null, [], false, $figures, null, unjudged: $unjudged);
    }

    /**
     * @param  list<array<string, mixed>>  $evidence
     * @param  array<string, mixed>  $figures
     * @param  list<string>  $affectedPeriods
     * @param  list<array{count: ?int, en: string, ar: string}>  $unjudged
     */
    public static function found(
        int $examined,
        int $affected,
        array $evidence,
        bool $evidenceCapped = false,
        ?string $amount = null,
        ?string $currency = null,
        array $figures = [],
        array $affectedPeriods = [],
        array $unjudged = [],
    ): self {
        return new self(
            self::FOUND,
            $examined,
            $affected,
            $amount,
            $currency,
            array_values($evidence),
            $evidenceCapped,
            $figures,
            null,
            affectedPeriods: $affectedPeriods,
            unjudged: $unjudged,
        );
    }

    /**
     * @param  array{en: string, ar: string}  $said
     * @param  array<string, mixed>  $figures  what is known about the gap itself, such as how many
     *                                         documents could not be assessed
     */
    public static function notChecked(array $said, string $code, array $figures = []): self
    {
        return new self(self::NOT_CHECKED, 0, 0, null, null, [], false, $figures, $said, $code);
    }

    /** @param  array{en: string, ar: string}  $said */
    public static function nothingToExamine(array $said): self
    {
        return self::notChecked($said, self::NOTHING_TO_EXAMINE);
    }

    /**
     * One answer over several companies, without adding one company's money to another's.
     *
     * Counts add up; amounts do not. Two companies keep two sets of books, possibly in two
     * currencies and two Odoo accounts, so a total is stated only when a single company produced
     * it and is listed per company otherwise. A company that could not be examined is carried in
     * `skipped`: the check ran for one and not for the other, and both halves are reported.
     *
     * @param  array<int, self>  $byCompany  company id → its own result
     */
    public static function together(array $byCompany, int $evidenceLimit): self
    {
        $ran = array_filter($byCompany, static fn (self $result): bool => $result->ran());
        $skipped = [];

        foreach ($byCompany as $companyId => $result) {
            if (! $result->ran()) {
                $skipped[] = ['company_id' => $companyId, 'code' => (string) $result->code, 'said' => (array) $result->said];
            }
        }

        if ($ran === []) {
            $first = reset($byCompany);

            return $first === false
                ? self::notChecked([
                    'en' => 'No company is in scope for this reader, so nothing was examined.',
                    'ar' => 'لا توجد شركة ضمن نطاق هذا القارئ، فلم يُفحَص شيء.',
                ], self::NO_COMPANY)
                : new self(
                    self::NOT_CHECKED, 0, 0, null, null, [], false,
                    count($byCompany) === 1 ? $first->figures : [],
                    $first->said, $first->code, skipped: $skipped,
                );
        }

        $found = array_filter($ran, static fn (self $result): bool => ! $result->isClean());
        $examined = array_sum(array_map(static fn (self $result): int => $result->examined, $ran));
        $unjudged = array_merge(...array_values(array_map(static fn (self $result): array => $result->unjudged, $ran)));
        $alone = count($ran) === 1 ? reset($ran) : null;
        $figures = $alone instanceof self ? $alone->figures : [
            'by_company' => array_map(static fn (int $companyId, self $result): array => [
                'company_id' => $companyId,
                'affected' => $result->affected,
                'examined' => $result->examined,
                'amount' => $result->amount,
                'currency' => $result->currency,
                'figures' => $result->figures,
            ], array_keys($ran), array_values($ran)),
        ];

        if ($found === []) {
            return new self(
                self::CLEAN, $examined, 0, null, null, [], false, $figures, null,
                unjudged: $unjudged, skipped: $skipped,
            );
        }

        $evidence = array_merge(...array_values(array_map(static fn (self $result): array => $result->evidence, $found)));
        $periods = array_values(array_unique(array_merge(
            ...array_values(array_map(static fn (self $result): array => $result->affectedPeriods, $found)),
        )));
        sort($periods);

        $only = count($found) === 1 ? reset($found) : null;

        return new self(
            self::FOUND,
            $examined,
            array_sum(array_map(static fn (self $result): int => $result->affected, $found)),
            $only instanceof self ? $only->amount : null,
            $only instanceof self ? $only->currency : null,
            array_slice($evidence, 0, $evidenceLimit),
            count($evidence) > $evidenceLimit
                || array_filter($found, static fn (self $result): bool => $result->evidenceCapped) !== [],
            $figures,
            null,
            affectedPeriods: $periods,
            unjudged: $unjudged,
            skipped: $skipped,
        );
    }

    /**
     * The same answer, saying which further companies it does not cover.
     *
     * @param  array<int, self>  $notRead  company id → why it was not examined
     */
    public function withSkipped(array $notRead): self
    {
        $skipped = $this->skipped;

        foreach ($notRead as $companyId => $result) {
            $skipped[] = ['company_id' => $companyId, 'code' => (string) $result->code, 'said' => (array) $result->said];
        }

        return new self(
            $this->status, $this->examined, $this->affected, $this->amount, $this->currency, $this->evidence,
            $this->evidenceCapped, $this->figures, $this->said, $this->code, $this->affectedPeriods,
            $this->unjudged, $skipped,
        );
    }

    public function isClean(): bool
    {
        return $this->status === self::CLEAN;
    }

    public function ran(): bool
    {
        return $this->status !== self::NOT_CHECKED;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'status' => $this->status,
            'examined' => $this->examined,
            'affected' => $this->affected,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'evidence' => $this->evidence,
            'evidence_capped' => $this->evidenceCapped,
            'figures' => $this->figures,
            'said' => $this->said,
            'code' => $this->code,
            'affected_periods' => $this->affectedPeriods,
            'unjudged' => $this->unjudged,
            'skipped' => $this->skipped,
        ];
    }
}
