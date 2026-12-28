<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/** One reason why a figure is less sure, as a sentence. Where it leaves nothing to tell, the figure is not known. */
final readonly class Doubt
{
    /** @param  array<string, mixed>  $meta */
    public function __construct(public string $en, public string $ar, public array $meta = [], public bool $isNothingLeft = false) {}
}
