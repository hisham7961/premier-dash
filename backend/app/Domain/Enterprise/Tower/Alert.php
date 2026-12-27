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
    /** Behind every day there is. */
    public const NO_DAY = '9999-12-31';

    public Signal $lead;

    /** @param  non-empty-list<Signal>  $signals */
    public function __construct(public array $signals)
    {
        $order = $signals;
        usort($order, static fn (Signal $one, Signal $other): int => [$one->from === Signal::NOTICES, Severity::rank($one->severity), $one->since ?? self::NO_DAY, $one->key()] <=> [$other->from === Signal::NOTICES, Severity::rank($other->severity), $other->since ?? self::NO_DAY, $other->key()]);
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
     * As the gravest of those that tell of it stands: what was taken or put off says nothing of a graver one beside it. Of
     * two that are alike the one in somebody's hands counts, and what is critical and open is never put off by the other.
     */
    public function state(): string
    {
        $worst = $this->worst();
        [$open, $taken, $off] = [$worst(Signal::OPEN), $worst(Signal::TAKEN), $worst(Signal::PUT_OFF)];

        return match (true) {
            $taken !== PHP_INT_MAX && $taken <= min($open, $off) => Signal::TAKEN,
            $off <= $open && $open > Severity::rank(Severity::CRITICAL) => Signal::PUT_OFF,
            default => Signal::OPEN,
        };
    }

    /** @return \Closure(string): int how grave the gravest is that stands so, and beyond every graveness where none does */
    private function worst(): \Closure
    {
        // Whoever only passes it on does not say how it stands, unless nobody else tells of it.
        $found = array_filter($this->signals, static fn (Signal $one): bool => $one->from !== Signal::NOTICES) ?: $this->signals;

        return static fn (string $state): int => min([PHP_INT_MAX, ...array_map(static fn (Signal $one): int => $one->state === $state ? Severity::rank($one->severity) : PHP_INT_MAX, $found)]);
    }

    /** The first day it is back on, where some of it was put off. */
    public function until(): ?string
    {
        $days = array_filter(array_map(static fn (Signal $one): ?string => $one->until, $this->signals));

        return $days === [] ? null : min($days);
    }

    public function since(): ?string
    {
        $days = array_filter(array_map(static fn (Signal $one): ?string => $one->since, $this->signals));

        return $days === [] ? null : min($days);
    }

    public function due(): ?string
    {
        $days = array_filter(array_map(static fn (Signal $one): ?string => $one->due, $this->signals));

        return $days === [] ? null : min($days);
    }

    /** Whoever has the gravest of it. Nobody has a matter because somebody took a lesser one of the same cause. */
    public function holder(): ?int
    {
        $worst = min(array_map($this->worst(), Signal::STATES));
        $its = array_filter($this->signals, static fn (Signal $one): bool => $one->holder !== null && Severity::rank($one->severity) <= $worst);

        return $this->lead->holder !== null && in_array($this->lead, $its, true) ? $this->lead->holder : (reset($its) ?: null)?->holder;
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
