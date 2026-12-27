<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Response;

use App\Domain\Intelligence\WhatIf\Models\Number;

/** One place money goes to for advertising, by week: what it gets now, how sales followed it, and what a person allows. */
final readonly class Channel
{
    /** @param  ?Curve  $curve  null where the past does not show it */
    public function __construct(public string $key, public string $name, public Number $now, public ?Curve $curve = null, public ?Number $seenMost = null, public ?Number $least = null, public ?Number $most = null, public ?Number $seenLeast = null) {}
}
