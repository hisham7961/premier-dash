<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/**
 * One sale is one sale, however many sources tell of it. Of the orders that are the same sale exactly one stays, and what
 * is told of the others, such as a return, is told of that one.
 */
interface CountsASaleOnce
{
    /**
     * Each way an order may be the same sale as one that stands before it, as the rest of a `select 1`: it begins with
     * `from` and has its `where`. An order that was not sold never stands before one that was. None where no company is
     * heard by two sources, so that nobody looks for what cannot be there.
     *
     * @param  string  $order  the alias of `fabric_orders` in the question
     * @param  string  $twin  the alias the other order is to have
     * @return list<string>
     */
    public function before(string $order, string $twin, Heard $heard): array;
}
