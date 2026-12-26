<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use Carbon\CarbonImmutable;

/**
 * How far one source goes in one dataset: what was read whole, and nothing else. Between `from` and `to` it is whole
 * but for the holes. Whoever tells a figure over these days tells what is missing from them.
 */
final readonly class Covered
{
    /** Nobody chose this dataset of the source, or the manifest does not have it. */
    public const NOT_READ = 'not_read';

    /** It is on, and nothing was read whole yet. Where a reading was tried and did not come to its end, `why` says so. */
    public const NEVER = 'never';

    public const WHOLE = 'whole';

    /** Something is missing between the first and the last day. */
    public const HOLES = 'holes';

    /** What is there is whole, and too much time went by since. */
    public const LATE = 'late';

    /** The last reading broke off, so what is new since `to` is not here. */
    public const PARTIAL = 'partial';

    /** It is not read any more, or nobody lets it be read now. What was read stays. */
    public const HALTED = 'halted';

    public const STATES = [self::NOT_READ, self::NEVER, self::WHOLE, self::HOLES, self::LATE, self::PARTIAL, self::HALTED];

    /**
     * @param  ?CarbonImmutable  $from  empty with `$to` told: from the beginning of what the source hands out
     * @param  list<array{from: CarbonImmutable, to: CarbonImmutable}>  $holes
     * @param  ?CarbonImmutable  $askedAt  the last attempt, whatever came of it
     * @param  ?CarbonImmutable  $wholeAt  the last one that came to its end
     * @param  ?CarbonImmutable  $toldAt  the newest moment the source itself gave to anything
     * @param  ?int  $lag  seconds since `$to`; empty where nothing was read whole
     * @param  int  $keptAside  rows that were turned down and wait for somebody
     * @param  ?string  $why  a code of `enterprise_runs.why`
     */
    public function __construct(
        public int $source,
        public string $dataset,
        public string $state,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public array $holes = [],
        public ?CarbonImmutable $askedAt = null,
        public ?CarbonImmutable $wholeAt = null,
        public ?CarbonImmutable $toldAt = null,
        public ?int $lag = null,
        public int $keptAside = 0,
        public ?int $everyMinutes = null,
        public ?string $why = null,
    ) {}

    /** Whether everything of these days was read, told in the zone they are meant in. */
    public function has(CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return $this->to !== null && $this->to->greaterThanOrEqualTo($to) && ($this->from === null || $this->from->lessThanOrEqualTo($from))
            && array_all($this->holes, static fn (array $hole): bool => $hole['to']->lessThan($from) || $hole['from']->greaterThan($to));
    }
}
