<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Strategy\Said;

/** Every alert that is there for a reader, and how far that is all of it. */
final readonly class AlertsTold
{
    /**
     * @param  list<Alert>  $all
     * @param  list<Said>  $gaps  what was not asked, and why
     * @param  list<string>  $silent  engines that failed to answer
     * @param  int  $behind  so many more signals than were told
     */
    public function __construct(public array $all, public array $gaps, public array $silent, public int $behind) {}

    /** @return list<Alert> nobody put them off, or they are critical: those stay in sight with the day they are put off until */
    public function standing(): array
    {
        return array_values(array_filter($this->all, static fn (Alert $one): bool => $one->isCritical() || $one->state() !== Signal::PUT_OFF));
    }

    /** @return list<Alert> */
    public function putOff(): array
    {
        return array_values(array_filter($this->all, static fn (Alert $one): bool => $one->state() === Signal::PUT_OFF));
    }

    /** What is said where nothing stands. It is good news only where everybody was asked and nothing was put off. */
    public function nothing(): Said
    {
        return match (true) {
            ! $this->isWhole() => Said::of('enterprise_tower.today.nothing_told'),
            $this->all !== [] => Said::of('enterprise_tower.today.nothing_but', ['n' => count($this->putOff())]),
            default => Said::of('enterprise_tower.today.nothing'),
        };
    }

    public function isGoodNews(): bool
    {
        return $this->all === [] && $this->isWhole();
    }

    public function find(string $key): ?Alert
    {
        return array_find($this->all, static fn (Alert $alert): bool => array_any($alert->signals, static fn (Signal $one): bool => $one->key() === $key));
    }

    /** Every engine answered, and each told all it has. */
    public function isWhole(): bool
    {
        return $this->silent === [] && $this->gaps === [] && $this->behind === 0;
    }
}
