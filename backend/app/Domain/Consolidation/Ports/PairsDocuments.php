<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Ports;

/**
 * Which document of one company is the same dealing as a document of another's.
 *
 * The comparison itself is the one the intercompany register already makes. A second one here could
 * call two documents a pair that the register calls two.
 */
interface PairsDocuments
{
    /**
     * @param  list<array<string, mixed>>  $sold  rows of `key, id, name, reference, on, state, reverses, currency, total, untaxed`
     * @param  list<array<string, mixed>>  $bought
     * @return list<array{sold: int, bought: int, basis: string, remarks: list<string>}>
     */
    public function pairs(array $sold, array $bought, string $from, string $to): array;
}
