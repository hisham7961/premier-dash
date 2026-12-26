<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/** One source that is believed for one kind of fact of one company, from a day to a day, both in it. */
final readonly class Voice
{
    /** @param  ?int  $version  of the approval; none where nobody decided and the usual one speaks */
    public function __construct(public int $company, public int $source, public ?string $from = null, public ?string $to = null, public bool $isApproved = false, public ?int $version = null) {}
}
