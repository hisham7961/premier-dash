<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/**
 * Who is believed for a kind of fact. What the others say of it is kept and shown beside the figure, and never in it.
 *
 * Where nobody approved anything the usual ones speak, and are told as that.
 */
interface SaysWhoSpeaks
{
    /**
     * @param  non-empty-list<int>  $companies
     * @param  string  $fact  one of the facts of the authorities: `order_amount`, `capture`, `bank_movement` and so on
     * @param  string  $dataset  where it stands
     * @return list<Voice> several for one company where they are sources of different things, as two stores are
     */
    public function of(array $companies, string $fact, string $dataset): array;
}
