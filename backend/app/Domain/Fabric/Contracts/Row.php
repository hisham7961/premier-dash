<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use Carbon\CarbonImmutable;

/** One thing as a source told it, already in the fields of its dataset. A field the source does not tell is not in it. */
final readonly class Row
{
    /**
     * @param  string  $key  the source's own number for it
     * @param  ?CarbonImmutable  $seenAt  the moment the source gives for this state, where it gives one
     * @param  array<string, mixed>  $values  by field
     * @param  array<string, list<array<string, mixed>>>  $children  by child dataset, each row with its `key`
     */
    public function __construct(public string $key, public ?CarbonImmutable $seenAt, public array $values, public array $children = [], public bool $isGone = false) {}
}
