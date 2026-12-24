<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Analytics\Support\Metric;

/** Where one need for capital came to stand. */
final readonly class LaidCapital
{
    public const FITS = 'fits';

    public const TOO_MUCH = 'too_much';

    public const NOT_KNOWN = 'need_not_known';

    public const WAITS = 'waits_for';

    public const IN_A_CIRCLE = 'waits_in_a_circle';

    public const NOT_BESIDE = 'not_beside';

    public const COUNTED = 'counted_with';

    public const BLOCKED = 'blocked';

    public const STATES = [self::FITS, self::TOO_MUCH, self::NOT_KNOWN, self::WAITS, self::IN_A_CIRCLE, self::NOT_BESIDE, self::COUNTED, self::BLOCKED];

    /**
     * @param  int  $place  in the order, from 1
     * @param  list<int>  $because  the needs it stands so because of
     * @param  Metric  $need  in the currency of the comparison
     * @param  Metric|null  $left  what of the capital named is left after it; null where nobody named any, or it takes none
     * @param  Metric|null  $leftAtWorst  the same if this one and all before it go worse
     */
    public function __construct(
        public int $key,
        public int $place,
        public string $state,
        public array $because,
        public Metric $need,
        public ?Metric $left = null,
        public ?Metric $leftAtWorst = null,
    ) {}
}
