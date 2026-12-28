<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Trust;

use Carbon\CarbonImmutable;

/** How far one dataset of a company can be trusted: one word for it, the five measures behind it, and what limits it. */
final readonly class TrustRead
{
    /** Whole against what was agreed, on time, from who was approved, and its other side says the same. */
    public const VERIFIED = 'verified';

    /** It was read, and nobody confirmed it: no decision about who speaks, no agreed whole, or no other side. */
    public const ESTIMATED = 'estimated';

    /** Told by somebody who only passes it on, or claimed and not seen. */
    public const INFERRED = 'inferred';

    public const INCOMPLETE = 'incomplete';

    public const CONFLICTING = 'conflicting';

    public const STALE = 'stale';

    public const UNAVAILABLE = 'unavailable';

    /** The worst first: the first that holds is the word for it. */
    public const STATES = [self::UNAVAILABLE, self::CONFLICTING, self::STALE, self::INCOMPLETE, self::INFERRED, self::ESTIMATED, self::VERIFIED];

    /**
     * @param  int  $facts  that stand
     * @param  array<string, int>  $limits  what keeps it from being surer: a code of `enterprise_trust.limits` and how many
     * @param  ?CarbonImmutable  $askedAt  the last attempt of any of its sources
     * @param  ?CarbonImmutable  $wholeAt  since when all of them have come to an end
     * @param  ?CarbonImmutable  $toldAt  the newest moment a source itself gave
     * @param  ?int  $lag  seconds since the one that is furthest behind was read whole
     * @param  list<int>  $sources
     */
    public function __construct(
        public int $company,
        public string $dataset,
        public string $state,
        public int $facts,
        public Measure $completeness,
        public Measure $validity,
        public Measure $freshness,
        public Measure $uniqueness,
        public Measure $consistency,
        public array $limits,
        public array $sources = [],
        public ?CarbonImmutable $askedAt = null,
        public ?CarbonImmutable $wholeAt = null,
        public ?CarbonImmutable $toldAt = null,
        public ?int $lag = null,
        public ?int $target = null,
    ) {}

    /** @return array<string, Measure> */
    public function measures(): array
    {
        return ['completeness' => $this->completeness, 'validity' => $this->validity, 'freshness' => $this->freshness, 'uniqueness' => $this->uniqueness, 'consistency' => $this->consistency];
    }
}
