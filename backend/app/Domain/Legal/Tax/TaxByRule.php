<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * What one tax comes to over a period, by the rule that charged each part of it, and what of the record
 * no rule settled.
 *
 * Two of these are set side by side to see what a change of the law comes to, so what is open is named
 * and not only counted: a wording that settles one sale and unsettles another leaves as many open.
 */
final class TaxByRule
{
    /** @var array<int, array{rule_key: string, rate: string|null, base: Money, tax: Money}> */
    private array $parts = [];

    /** @var array<string, Metric> */
    private array $open = [];

    private Money $total;

    public function __construct(public readonly string $currency)
    {
        $this->total = Money::zero($currency);
    }

    /** @param  string|null  $rate  the percentage, or null where a relief leaves none */
    public function charged(int $versionId, string $key, ?string $rate, Money $base, Money $tax): void
    {
        $this->stated($versionId, $key, $rate, $base, $tax);
        $this->total = $this->total->plus($tax);
    }

    /** A part of a tax whose total is worked out from all its parts at once: {@see self::comesTo()}. */
    public function stated(int $versionId, string $key, ?string $rate, Money $base, Money $tax): void
    {
        $held = $this->parts[$versionId] ?? null;

        $this->parts[$versionId] = [
            'rule_key' => $key, 'rate' => $rate,
            'base' => $held === null ? $base : $held['base']->plus($base),
            'tax' => $held === null ? $tax : $held['tax']->plus($tax),
        ];
    }

    public function comesTo(Money $total): void
    {
        $this->total = $this->total->plus($total);
    }

    /** @param  string  $record  a name that is the same from one working of these records to the next */
    public function leavesOpen(string $record, Metric $why): void
    {
        $this->open[$record] ??= $why;
    }

    public function total(): Money
    {
        return $this->total;
    }

    /** @return array{rule_key: string, rate: string|null, base: Money, tax: Money}|null */
    public function under(int $versionId): ?array
    {
        return $this->parts[$versionId] ?? null;
    }

    /** @return list<int> */
    public function versions(): array
    {
        return array_keys($this->parts);
    }

    public function countOpen(): int
    {
        return count($this->open);
    }

    /** Why the first of the records that are open is open. */
    public function whyOpen(): ?Metric
    {
        return $this->open === [] ? null : reset($this->open);
    }

    /** Why the first record that is open here and was settled, or not there, in the other is open. */
    public function whyOpenBeside(self $other): ?Metric
    {
        $here = array_diff_key($this->open, $other->open);

        return $here === [] ? null : reset($here);
    }
}
