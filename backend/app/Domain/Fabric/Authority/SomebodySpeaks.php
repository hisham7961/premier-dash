<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Authority;

/** Somebody else is believed for a fact of a company from now on, or something else is expected of its sources. */
final readonly class SomebodySpeaks
{
    /** @param  ?string  $fact  none where it is about what is expected */
    public function __construct(public int $company, public ?string $fact) {}
}
