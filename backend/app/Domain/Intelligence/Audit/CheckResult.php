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
 */
final class CheckResult implements JsonSerializable
{
    /** The check ran and found nothing. */
    public const CLEAN = 'clean';

    /** The check ran and found something. */
    public const FOUND = 'found';

    /** The check did not run. Not the same as clean. */
    public const NOT_CHECKED = 'not_checked';

    /**
     * @param  array{en: string, ar: string}|null  $said  Why it was not checked.
     * @param  list<array<string, mixed>>  $evidence
     * @param  array<string, mixed>  $figures  Measured numbers the finding is built from.
     * @param  bool  $nothingToCheck  It looked, and the period holds nothing of the kind it examines.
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
        public readonly bool $nothingToCheck = false,
    ) {}

    public static function clean(int $examined): self
    {
        return new self(self::CLEAN, $examined, 0, null, null, [], false, [], null);
    }

    /**
     * @param  list<array<string, mixed>>  $evidence
     * @param  array<string, mixed>  $figures
     */
    public static function found(
        int $examined,
        int $affected,
        array $evidence,
        bool $evidenceCapped = false,
        ?string $amount = null,
        ?string $currency = null,
        array $figures = [],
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
        );
    }

    /** @param  array{en: string, ar: string}  $said */
    public static function notChecked(array $said): self
    {
        return new self(self::NOT_CHECKED, 0, 0, null, null, [], false, [], $said);
    }

    /**
     * The check looked and there was nothing of its kind to examine.
     *
     * Still not a clean result: nothing was verified, so it is never counted towards a verdict.
     * But it is not the same as a check that could not look, and a caller deciding whether
     * something is missing has to be able to tell the two apart.
     *
     * @param  array{en: string, ar: string}  $said
     */
    public static function nothingToCheck(array $said): self
    {
        return new self(self::NOT_CHECKED, 0, 0, null, null, [], false, [], $said, true);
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
            'nothing_to_check' => $this->nothingToCheck,
        ];
    }
}
