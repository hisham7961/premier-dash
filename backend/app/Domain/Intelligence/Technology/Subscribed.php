<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use Carbon\CarbonImmutable;

/**
 * One subscription over its life: who holds it, since when, and every state a source told of it.
 *
 * Before the first state that was read only its dates are known. It is then taken to have been as it was first seen, and
 * said to be inferred. An end that was told late counts from the day it happened.
 */
final readonly class Subscribed
{
    /**
     * @param  ?string  $customer  equal for one person of one company; null where the source names nobody
     * @param  non-empty-list<Terms>  $states  the earliest first
     * @param  ?CarbonImmutable  $renews  when the period that is running is over
     */
    public function __construct(public string $key, public ?string $customer, public CarbonImmutable $startedAt, public array $states, public ?CarbonImmutable $trialEnds = null, public ?CarbonImmutable $renews = null) {}

    /** How it stood just before a moment, or null where it had not begun. */
    public function at(CarbonImmutable $moment): ?Terms
    {
        if ($this->startedAt >= $moment) {
            return null;
        }

        $held = null;

        foreach ($this->states as $one) {
            if ($one->from < $moment) {
                $held = $one;
            } elseif ($one->state === 'ended' && $one->endedAt !== null && $one->endedAt < $moment) {
                return $one;
            }
        }

        return $held ?? $this->before($moment);
    }

    /** Whether how it stood then follows from its dates only. */
    public function isInferred(CarbonImmutable $moment): bool
    {
        return $this->startedAt < $moment && $this->states[0]->from >= $moment;
    }

    /** Since when it was paid for, or null where nobody ever paid for it: a trial that led to nothing. */
    public function paidSince(): ?CarbonImmutable
    {
        $first = $this->states[0];
        $wasTried = $this->trialEnds !== null && $this->trialEnds > $this->startedAt;

        foreach ($this->states as $nth => $one) {
            if ($one->isPaying()) {
                return $nth > 0 && $first->state === 'trial' ? $one->from : ($wasTried ? $this->trialEnds->min($one->from) : $this->startedAt);
            }
        }

        // Only its end was ever read: it was paid for, unless it ended while it was being tried.
        $end = $first->state === 'ended' ? $first->endedAt : null;

        return match (true) {
            $first->state === 'paused' => $wasTried ? $this->trialEnds : $this->startedAt,
            $end === null || ($wasTried && $end <= $this->trialEnds) => null,
            default => $wasTried ? $this->trialEnds : $this->startedAt,
        };
    }

    /** Whether it was paid for at any time before this moment. */
    public function hadPaidBefore(CarbonImmutable $moment): bool
    {
        return $this->paidSince()?->lessThan($moment) ?? false;
    }

    private function before(CarbonImmutable $moment): Terms
    {
        $first = $this->states[0];

        return $first->during($this->startedAt, match (true) {
            $first->state === 'ended' && $first->endedAt !== null && $first->endedAt < $moment => 'ended',
            $first->state === 'trial' || $this->trialEnds >= $moment => 'trial',
            $first->state === 'unknown' || $this->paidSince() === null => 'unknown',
            default => 'active',
        });
    }
}
