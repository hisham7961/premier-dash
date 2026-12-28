<?php

declare(strict_types=1);

namespace World;

use Generator;
use LogicException;

foreach (['Chance', 'Calendar', 'Money', 'Plan', 'Catalogue', 'Stories', 'Selling', 'BeingPaid', 'Supplying', 'BeingFound', 'Subscribing', 'Systems'] as $part) {
    require_once __DIR__.'/'.$part.'.php';
}

/**
 * A company that never was, lived through day by day: its orders, and from the orders everything that follows.
 *
 * It asks no database, no clock and no network, and the same plan is the same business to the last fils. Each thing is
 * told once, as it stands on the evening of the last day; what a source tells twice (a budget that was changed, a day
 * an advertising platform corrected) is told twice, with the moment of each. What lies after the last evening is not
 * known to anybody: a parcel is on its way, a payout is not made yet.
 *
 * A row is `[source, dataset, key, moment it was last changed, fields, rows below it]`, with the fields of
 * `docs/v7/data/DATASETS.md`. A person is `person:12`, never anything somebody could be reached by.
 */
final class Business
{
    use BeingFound;
    use BeingPaid;
    use Selling;
    use Subscribing;
    use Supplying;
    use Systems;

    /** @var list<array{0: string, 1: string, 2: string, 3: int, 4: array<string, mixed>, 5: array<string, list<array<string, mixed>>>}> */
    private array $out = [];

    private readonly int $end;

    private readonly array $sources;

    public readonly Stories $stories;

    public function __construct(public readonly Plan $plan)
    {
        $this->end = $plan->end();
        $this->sources = $plan->sources();
        $this->stories = new Stories($plan);
    }

    /** @return Generator<int, array{0: string, 1: string, 2: string, 3: int, 4: array<string, mixed>, 5: array<string, list<array<string, mixed>>>}> */
    public function told(): Generator
    {
        $this->openTheShop();
        $this->openTheAccounts();
        $this->beginToAdvertise();
        $this->buildTheSystems();

        for ($day = $this->plan->from; $day <= $this->plan->until; $day++) {
            $this->receive($day);
            $this->sell($day);
            $this->payOut($day);
            $this->orderMore($day);
            $this->advertise($day);
            $this->subscribe($day);
            $this->runTheSystems($day);
            $this->book($day);
            yield from $this->out;
            $this->out = [];
        }

        $this->closeTheYear();
        $this->endOfAdvertising();
        $this->stories->areAllThere();
        yield from $this->out;
        $this->out = [];
    }

    /** @param  array<string, mixed>  $fields  @param  array<string, list<array<string, mixed>>>  $below */
    private function tell(string $source, string $dataset, string $key, int $at, array $fields, array $below = []): void
    {
        if (! in_array($dataset, $this->sources[$source]['tells'] ?? [], true)) {
            throw new LogicException("{$source} does not tell {$dataset}.");
        }

        $this->out[] = [$source, $dataset, $key, min($at, $this->until($source)), $fields, $below];
    }

    private function has(string $source): bool
    {
        return isset($this->sources[$source]);
    }

    /** The last moment a source told anything: the last evening, or the noon it fell silent. */
    private function until(string $source): int
    {
        return $source === 'market' && $this->plan->trades ? $this->moment($this->plan->until - Stories::SILENT_FOR, 12) : $this->end;
    }

    /** A moment on the clock of the company. */
    private function moment(int $day, int $hour, int $second = 0): int
    {
        return $day * 86400 - $this->plan->offset + $hour * 3600 + $second;
    }

    /** The day of a moment on the clock of the company. */
    private function dayOf(int $at): int
    {
        return intdiv($at + $this->plan->offset, 86400);
    }

    /** As a source writes a moment; null where it lies after what anybody knows. */
    private static function at(?int $moment, int $end): ?string
    {
        return $moment === null || $moment > $end ? null : gmdate('Y-m-d\TH:i:s\Z', $moment);
    }

    /** A day somebody knows of already. */
    private function known(?int $day): ?string
    {
        return $day === null || $day > $this->plan->until ? null : Calendar::told($day);
    }

    private function own(?int $amount): ?string
    {
        return Money::told($amount, $this->plan->currency);
    }

    private function ago(int $days): int
    {
        return $this->plan->until - $days;
    }

    /** What is told of days before this one is as good as gone, so that a long life needs no more room than a short one. */
    private static function forget(array &$byDay, int $before): void
    {
        unset($byDay[$before]);
    }
}
