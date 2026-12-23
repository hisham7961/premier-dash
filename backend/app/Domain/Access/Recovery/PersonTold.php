<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use Carbon\CarbonImmutable;

/**
 * What became of telling the person whose account it is by a way that still reaches them.
 *
 * What is written on the platform they cannot read until the recovery is over, and they can only stop
 * what they hear of.
 */
final readonly class PersonTold
{
    public const SENT = 'sent';

    /** There is a way, and it has not said yet whether it took it. */
    public const ON_ITS_WAY = 'on_its_way';

    public const NOT_TAKEN = 'not_taken';

    /** No service that is connected has an address or a device of theirs. */
    public const NO_WAY = 'no_way';

    /** @param  list<string>  $by  the ways that took it */
    public function __construct(
        public string $state,
        public array $by = [],
        public ?CarbonImmutable $at = null,
    ) {}

    /** Whether somebody has to call them, because nothing here did it. */
    public function isLeftToSomebody(): bool
    {
        return in_array($this->state, [self::NOT_TAKEN, self::NO_WAY], true);
    }
}
