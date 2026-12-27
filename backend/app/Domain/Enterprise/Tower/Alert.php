<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;

/**
 * One thing somebody has to look at, with everybody who tells of it. It is as grave as the gravest of them and has
 * waited as long as the first. What hangs on it is the largest amount one of them names and never their sum, since
 * they speak of the same money.
 */
final readonly class Alert
{
    public Signal $lead;

    /** @param  non-empty-list<Signal>  $signals */
    public function __construct(public array $signals)
    {
        $order = $signals;
        usort($order, static fn (Signal $one, Signal $other): int => [$one->from === Signal::NOTICES, Severity::rank($one->severity), $one->since, $one->key()] <=> [$other->from === Signal::NOTICES, Severity::rank($other->severity), $other->since, $other->key()]);
        $this->lead = $order[0];
    }

    public function key(): string
    {
        return $this->lead->key();
    }

    public function company(): int
    {
        return $this->lead->company;
    }

    public function severity(): string
    {
        return array_reduce($this->signals, static fn (string $worst, Signal $one): string => Severity::rank($one->severity) < Severity::rank($worst) ? $one->severity : $worst, $this->lead->severity);
    }

    public function isCritical(): bool
    {
        return $this->severity() === Severity::CRITICAL;
    }

    /**
     * Put off as a whole where the gravest of those that tell of it was, and nothing critical is open beside it: a
     * critical finding is never closed by what was said of another.
     */
    public function state(): string
    {
        $found = array_filter($this->signals, static fn (Signal $one): bool => $one->from !== Signal::NOTICES) ?: $this->signals;
        $in = static fn (string $state): array => array_filter($found, static fn (Signal $one): bool => $one->state === $state);
        $worst = static fn (array $some): int => $some === [] ? PHP_INT_MAX : min(array_map(static fn (Signal $one): int => Severity::rank($one->severity), $some));
        [$open, $taken, $off] = [$in(Signal::OPEN), $in(Signal::TAKEN), $in(Signal::PUT_OFF)];

        return match (true) {
            $taken !== [] => Signal::TAKEN,
            $open === [], $off !== [] && $worst($off) <= $worst($open) && $worst($open) > Severity::rank(Severity::CRITICAL) => Signal::PUT_OFF,
            default => Signal::OPEN,
        };
    }

    public function since(): string
    {
        return min(array_map(static fn (Signal $one): string => $one->since, $this->signals));
    }

    public function due(): ?string
    {
        $days = array_filter(array_map(static fn (Signal $one): ?string => $one->due, $this->signals));

        return $days === [] ? null : min($days);
    }

    public function holder(): ?int
    {
        return $this->lead->holder ?? array_find(array_map(static fn (Signal $one): ?int => $one->holder, $this->signals), static fn (?int $one): bool => $one !== null);
    }

    public function isLaw(): bool
    {
        return array_any($this->signals, static fn (Signal $one): bool => $one->isLaw);
    }

    public function sure(): ?string
    {
        return $this->lead->sure ?? array_find(array_map(static fn (Signal $one): ?string => $one->sure, $this->signals), static fn (?string $one): bool => $one !== null);
    }

    public function effort(): ?string
    {
        return array_find(array_map(static fn (Signal $one): ?string => $one->effort, $this->signals), static fn (?string $one): bool => $one !== null);
    }

    /** Amounts of two currencies are not held against each other: then it is the one of whoever tells it first. */
    public function worth(): ?Metric
    {
        $all = array_values(array_filter(array_map(static fn (Signal $one): ?Metric => $one->worth, [$this->lead, ...$this->signals]), static fn (?Metric $one): bool => $one?->money() !== null));
        $size = static fn (Metric $one): BigDecimal => $one->money()->amount->abs();

        return array_reduce($all, static fn (?Metric $most, Metric $one): Metric => $most === null || ($one->money()->currency === $most->money()->currency && $size($one)->isGreaterThan($size($most))) ? $one : $most);
    }

    /** @return list<string> */
    public function areas(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (Signal $one): array => $one->areas, $this->signals))));
    }

    /** @return list<string> who tells of it, each once */
    public function from(): array
    {
        return array_values(array_unique(array_map(static fn (Signal $one): string => $one->from, $this->signals)));
    }

    public function title(): Said
    {
        return ($this->lead->words)()['title'];
    }

    public function says(): ?Said
    {
        return ($this->lead->words)()['says'];
    }
}
