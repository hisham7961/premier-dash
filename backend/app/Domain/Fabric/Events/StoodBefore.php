<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Fabric\Contracts\FactChange;
use App\Domain\Fabric\Contracts\SaysSinceWhenItIsRead;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\FabricRecord;
use Carbon\CarbonImmutable;

/**
 * How things stood before they changed, out of what was told of them. For something new here that is what the same
 * source told while its account was connected before: a number that began at another moment there is another thing.
 */
final readonly class StoodBefore
{
    public function __construct(private SaysSinceWhenItIsRead $since) {}

    /**
     * @param  non-empty-list<FactChange>  $changes  of one source and dataset
     * @return array<int, Stood> by the record that holds now
     */
    public function before(array $changes): array
    {
        [$source, $dataset] = [$changes[0]->source, $changes[0]->dataset];
        $earlier = array_any($changes, static fn (FactChange $one): bool => $one->isNew()) ? $this->since->follows($source) : [];
        $asked = array_filter($changes, static fn (FactChange $one): bool => $earlier !== [] || ! $one->isNew());

        if ($asked === []) {
            return [];
        }

        $begins = Datasets::get($dataset)->moment;
        $told = FabricRecord::query()->whereIn('connect_source_id', [$source, ...$earlier])->where('dataset', $dataset)->whereIn('key', array_values(array_unique(array_map(static fn (FactChange $one): string => $one->key, $asked))))
            ->where('is_gone', false)->orderBy('seen_at')->orderBy('revision')->toBase()
            ->selectRaw("connect_source_id as source, key, revision, seen_at, body->>'state' as state, body->>'said_state' as said, body->>? as begun", [$begins])->get()->groupBy('key');
        $before = [];

        foreach ($asked as $change) {
            $begun = $change->now[$begins] ?? null;
            $last = ($told[$change->key] ?? collect())->last(static fn (object $one): bool => $change->isNew()
                ? $one->source !== $source && ($begun === null || $one->begun === null || CarbonImmutable::parse($one->begun)->equalTo(CarbonImmutable::parse($begun)))
                : $one->source === $source && $one->revision < $change->revision && $change->seenAt->greaterThanOrEqualTo(CarbonImmutable::parse($one->seen_at)));

            if ($last !== null) {
                $before[$change->record] = new Stood($last->state, $last->said, CarbonImmutable::parse($last->seen_at));
            }
        }

        return $before;
    }
}
