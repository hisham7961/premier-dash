<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;

/** What the control tower asks every piece: about one company, for one reader, over these days. */
final readonly class TowerAsk
{
    /** @param  Knowledge  $who  already without what the reader may not see */
    public function __construct(public Knowledge $who, public User $reader, public DateRange $days) {}
}
