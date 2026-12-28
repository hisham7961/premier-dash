<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use App\Domain\Analytics\Support\Metric;

/** Something that seems to cost more than it is used, and what it costs a month to leave it so. */
final readonly class Idle
{
    public const string BARELY_USED = 'barely_used';

    public const string EMPTY_SEATS = 'empty_seats';

    public const string OFF_AND_PAID = 'off_and_paid';

    public const string TWICE = 'twice';

    /**
     * @param  array<string, int|string>  $evidence  numbers and names a sentence is made of
     * @param  bool  $mayBeOne  it is idle only if it is another one than what a second source tells of under its name
     */
    public function __construct(public string $why, public Rented $what, public Metric $aMonth, public array $evidence, public bool $mayBeOne = false) {}
}
