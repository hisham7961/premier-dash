<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce;

/** Two articles that stood in one order, and how much more often than chance would have it. */
final readonly class BasketPair
{
    /**
     * @param  int  $both  orders that held both
     * @param  string  $support  out of a hundred orders, those that held both
     * @param  string  $confidence  out of a hundred orders with the rarer of the two, those that held the other as well
     * @param  string  $lift  how many times as often as if the two had nothing to do with each other
     * @param  bool  $isEnough  whether there are enough orders behind it to say anything of it
     * @param  bool  $isMore  whether they stand together clearly more often than by chance
     */
    public function __construct(
        public int $one, public string $oneName, public int $other, public string $otherName, public int $ofOne, public int $ofOther, public int $both,
        public string $support, public string $confidence, public string $lift, public bool $isEnough, public bool $isMore,
    ) {}
}
