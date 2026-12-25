<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/** How a kept item stands beside what it rests on. */
final readonly class Bearings
{
    /**
     * @param  bool  $isGone  what it rests on is not there any more, or not for this reader: then neither are its words
     * @param  bool  $tellsAFigure  it was read off a figure, by itself or by what it was made from
     */
    public function __construct(public bool $isGone = false, public ?string $outOfDate = null, public ?AtSource $source = null, public bool $tellsAFigure = false) {}
}
