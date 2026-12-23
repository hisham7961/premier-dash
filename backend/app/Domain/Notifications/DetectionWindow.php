<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use Carbon\CarbonImmutable;

/**
 * The slice of time an evaluation is responsible for.
 *
 * `since` is when the previous evaluation began — not when it finished, for the same reason
 * the sync checkpoint anchors on its run's start: a record that landed while the previous
 * run was walking the table must fall inside the next window, or nobody ever sees it.
 *
 * On the first ever run `since` is null, which detectors read as "look at recent history
 * rather than at everything" — the age gate in the dispatcher then does the rest.
 */
final readonly class DetectionWindow
{
    /**
     * @param  list<int>  $stillArriving  Companies whose books are being read for the first time. A
     *                                    detector that reads the mirror leaves them out.
     */
    public function __construct(
        public ?CarbonImmutable $since,
        public CarbonImmutable $now,
        public bool $isFirstRun = false,
        public array $stillArriving = [],
    ) {}

    public static function firstRun(?CarbonImmutable $now = null): self
    {
        return new self(null, $now ?? CarbonImmutable::now(), true);
    }

    /** The same moment, for companies nobody has looked at before. */
    public function asFirstRun(): self
    {
        return new self(null, $this->now, true, $this->stillArriving);
    }

    /** @param  list<int>  $companies */
    public function restsOnHalfReadBooks(array $companies): bool
    {
        return array_intersect($companies, $this->stillArriving) !== [];
    }

    /**
     * The floor for "has this appeared since we last looked".
     *
     * With no previous run, fall back to the age gate's own horizon so a fresh install does
     * not announce a year of history.
     */
    public function appearedSince(): CarbonImmutable
    {
        return $this->since ?? $this->now->subHours(
            (int) config('premier.notifications.max_event_age_hours', 48)
        );
    }

    /** The business-timezone date the run belongs to. */
    public function businessToday(): CarbonImmutable
    {
        return $this->now
            ->setTimezone(config('premier.business_timezone', 'Asia/Kuwait'))
            ->startOfDay();
    }
}
