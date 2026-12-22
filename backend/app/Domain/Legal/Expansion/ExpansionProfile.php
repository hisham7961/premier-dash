<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * The eight things a study declares about the business it is asking for — V4 §19 R19.1.
 *
 * *"The user-defined business profile (intended activities, target markets, owner nationalities and
 * intended ownership percentage, residence need, headcount, premises/warehousing, expected turnover
 * band, reporting currency)."*
 *
 * Every one of the eight is read by something. That is the test of whether a profile field belongs
 * in the question rather than in a note: the intended activities decide the permitted-activities
 * cell, the target markets decide the import/export and sales cells, the nationalities and the
 * intended share decide the foreign-ownership cell, the turnover band and the headcount decide the
 * audit-threshold cell, and the residence need decides whether the residence cell is asked at all.
 * A field nothing reads would be a field this platform collected and ignored.
 *
 * ## Why the shapes are checked here rather than in the controller
 *
 * A study is replayed, and a profile that was valid when it was stored must still be readable when
 * it is replayed: the catalogue it names may have changed. So the reading and the validating are
 * one operation, in one place, and the controller's own rules are the first of two walls rather
 * than the only one.
 */
final readonly class ExpansionProfile
{
    /**
     * @param  list<string>  $activities  activity keys from the business activity registry
     * @param  list<string>  $targetMarkets  ISO country codes the business intends to sell into
     * @param  list<string>  $ownerNationalities  ISO country codes
     * @param  string  $intendedOwnershipPercent  a decimal string, 0–100
     * @param  array<string, mixed>  $extra  anything the owner added that this version does not read
     */
    private function __construct(
        public array $activities,
        public array $targetMarkets,
        public array $ownerNationalities,
        public string $intendedOwnershipPercent,
        public bool $residenceNeeded,
        public ?int $headcount,
        public bool $premisesNeeded,
        public bool $warehousingNeeded,
        public ?string $turnoverBandLow,
        public ?string $turnoverBandHigh,
        public array $extra,
        /** @var list<string> */
        public array $problems,
    ) {}

    /**
     * Read a stored or submitted profile, naming everything wrong with it.
     *
     * Never throws and never guesses: a profile with problems comes back WITH its problems and with
     * whatever was readable, because a study whose headcount is unreadable still has activities and
     * markets, and refusing the whole question over one field would lose the rest of it.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $problems = [];

        $activities = self::codes($raw['activities'] ?? [], 'activities', $problems, upper: false);
        $markets = self::codes($raw['target_markets'] ?? [], 'target_markets', $problems);
        $nationalities = self::codes($raw['owner_nationalities'] ?? [], 'owner_nationalities', $problems);

        if ($activities === []) {
            // The one field a comparison cannot be made without: every eligibility dimension is
            // answered against the activities, and "any activity" is not a question anybody asked.
            $problems[] = 'missing:activities';
        }

        if ($nationalities === []) {
            // Foreign ownership is a question about WHOSE ownership. Without it the cell would have
            // to assume a nationality, which is the one thing it must not do.
            $problems[] = 'missing:owner_nationalities';
        }

        $share = $raw['intended_ownership_percent'] ?? null;

        $percent = self::decimal($share);

        if ($percent === null || ! $percent->isPositive() || $percent->isGreaterThan(100)) {
            $problems[] = 'malformed:intended_ownership_percent';
            $share = '0';
        }

        $headcount = $raw['headcount'] ?? null;

        if ($headcount !== null && (! is_numeric($headcount) || (int) $headcount < 0)) {
            $problems[] = 'malformed:headcount';
            $headcount = null;
        }

        [$low, $high] = self::band($raw['turnover_band'] ?? null, $problems);

        return new self(
            activities: $activities,
            targetMarkets: $markets,
            ownerNationalities: $nationalities,
            intendedOwnershipPercent: (string) $share,
            residenceNeeded: (bool) ($raw['residence_needed'] ?? false),
            headcount: $headcount === null ? null : (int) $headcount,
            premisesNeeded: (bool) ($raw['premises_needed'] ?? false),
            warehousingNeeded: (bool) ($raw['warehousing_needed'] ?? false),
            turnoverBandLow: $low,
            turnoverBandHigh: $high,

            /*
             * Whatever else the owner wrote, kept and not read. A profile field this version does
             * not understand is not an error — the owner may be recording something for themselves,
             * and a later version may read it — but it is never used in a figure, because a figure
             * computed from a field nothing declares is a figure nobody can check.
             */
            extra: array_diff_key($raw, array_flip(self::DECLARED)),
            problems: array_values(array_unique($problems)),
        );
    }

    /** The keys this version reads. Everything else is kept in `extra` and used in nothing. */
    private const DECLARED = [
        'activities', 'target_markets', 'owner_nationalities', 'intended_ownership_percent',
        'residence_needed', 'headcount', 'premises_needed', 'warehousing_needed', 'turnover_band',
    ];

    /** Whether this profile can be used to compute a comparison at all. */
    public function isUsable(): bool
    {
        return $this->problems === [];
    }

    /**
     * Back to the shape the column stores.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'activities' => $this->activities,
            'target_markets' => $this->targetMarkets,
            'owner_nationalities' => $this->ownerNationalities,
            'intended_ownership_percent' => $this->intendedOwnershipPercent,
            'residence_needed' => $this->residenceNeeded,
            'headcount' => $this->headcount,
            'premises_needed' => $this->premisesNeeded,
            'warehousing_needed' => $this->warehousingNeeded,
            'turnover_band' => $this->turnoverBandLow === null ? null : [
                'low' => $this->turnoverBandLow,
                'high' => $this->turnoverBandHigh,
            ],
            ...$this->extra,
        ];
    }

    /**
     * @param  list<string>  $problems
     * @return list<string>
     */
    private static function codes(mixed $raw, string $field, array &$problems, bool $upper = true): array
    {
        if (! is_array($raw)) {
            $problems[] = 'malformed:'.$field;

            return [];
        }

        $out = [];

        foreach ($raw as $value) {
            if (! is_string($value) || trim($value) === '') {
                $problems[] = 'malformed:'.$field;

                continue;
            }

            $out[] = $upper ? mb_strtoupper(trim($value)) : trim($value);
        }

        return array_values(array_unique($out));
    }

    /**
     * The expected turnover, as a band rather than a figure.
     *
     * A band because nobody knows the turnover of a company that does not exist, and a point
     * estimate of it would be read as one. The audit-threshold cell compares the band against the
     * statutory limit and answers `capped` — rather than permitted or not — when the limit falls
     * INSIDE the band, which is the honest answer when the question is "will we cross it".
     *
     * @param  list<string>  $problems
     * @return array{0: string|null, 1: string|null}
     */
    private static function band(mixed $raw, array &$problems): array
    {
        if ($raw === null) {
            return [null, null];
        }

        $low = self::decimal(is_array($raw) ? $raw['low'] ?? null : null);
        $high = self::decimal(is_array($raw) ? $raw['high'] ?? null : null);

        if ($low === null || $high === null) {
            $problems[] = 'malformed:turnover_band';

            return [null, null];
        }

        if ($low->isGreaterThan($high)) {
            $problems[] = 'turnover_band_runs_low_to_high';

            return [null, null];
        }

        return [(string) $raw['low'], (string) $raw['high']];
    }

    /** An amount as somebody typed it, exactly, or null where it is not one. */
    private static function decimal(mixed $typed): ?BigDecimal
    {
        if (! is_numeric($typed)) {
            return null;
        }

        try {
            return BigDecimal::of(trim((string) $typed));
        } catch (MathException) {
            return null;
        }
    }
}
