<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

/** What a term comes to in some days, stretch by stretch, with the lines that fall into none of its days. */
final readonly class Reckoned
{
    /**
     * @param  list<Period>  $periods  none where the term says nothing of these days
     * @param  list<array{line: Traded, why: string}>  $outside  on days it does not speak for
     */
    public function __construct(public Bargain $bargain, public array $periods, public array $outside) {}
}
