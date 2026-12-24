<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Memory;

use App\Domain\Access\EntityClock;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A legal entity's history, in the order it happened, read out of the stores that already hold it.
 *
 * Nothing is kept for this view, so there is nothing here to go stale and nothing to clear when
 * somebody's access ends. The order is worked out from ids and days alone, and only then is each
 * record on the page asked for, under what the reader holds at that moment. One they may no longer
 * see keeps its place, because a history with a silent hole in it reads as a history without one.
 */
final readonly class CorporateMemory
{
    /** @param  list<MemoryStore>  $stores */
    public function __construct(private array $stores, private EntityClock $clock) {}

    /** @return list<string> */
    public function kinds(): array
    {
        return array_values(array_unique(array_map(static fn (MemoryStore $store): string => $store->kind(), $this->stores)));
    }

    /**
     * @param  list<string>  $kinds  none means all of them
     * @return array{entries: list<array<string, mixed>>, total: int, counts: array<string, int>}
     */
    public function of(LegalEntity $entity, User $reader, array $kinds = [], ?string $from = null, ?string $to = null, int $page = 1, int $perPage = 50): array
    {
        [$line, $owners] = $this->line($entity, $reader, $from, $to);
        $counts = (clone $line)->selectRaw('kind, count(*) as many')->groupBy('kind')->pluck('many', 'kind')->map(static fn (mixed $many): int => (int) $many)->all();
        $asked = $kinds === [] ? $line : $line->whereIn('kind', $kinds);
        $rows = (clone $asked)->orderByDesc('day')->orderByDesc('moment')->orderBy('event')->orderByDesc('id')->forPage($page, $perPage)->get()->all();

        return [
            'entries' => $this->shown($rows, $owners, $entity, $reader),
            'total' => $kinds === [] ? array_sum($counts) : array_sum(array_intersect_key($counts, array_flip($kinds))),
            'counts' => array_replace(array_fill_keys($this->kinds(), 0), $counts),
        ];
    }

    /** @return array{0: Builder, 1: array<string, MemoryStore>} the line, and which store each event is read from */
    private function line(LegalEntity $entity, User $reader, ?string $from, ?string $to): array
    {
        $zone = $this->clock->zoneOf($entity)['zone'];
        $all = null;
        $owners = [];

        foreach ($this->stores as $store) {
            foreach ($store->events($entity, $reader, $zone) as $event => $query) {
                $one = $query->toBase()->selectRaw('?::text as kind, ?::text as event', [$store->kind(), $event]);
                $all = $all === null ? $one : $all->unionAll($one);
                $owners[$event] = $store;
            }
        }

        return [DB::query()->fromSub($all, 'line')
            ->when($from !== null, static fn (Builder $query) => $query->where('day', '>=', $from))
            ->when($to !== null, static fn (Builder $query) => $query->where('day', '<=', $to)), $owners];
    }

    /**
     * @param  list<object>  $rows
     * @param  array<string, MemoryStore>  $owners
     * @return list<array<string, mixed>>
     */
    private function shown(array $rows, array $owners, LegalEntity $entity, User $reader): array
    {
        $ids = [];

        foreach ($rows as $row) {
            $ids[$row->event][] = (int) $row->id;
        }

        $read = [];

        foreach ($ids as $event => $wanted) {
            $read[$event] = $owners[$event]->read($event, $wanted, $entity, $reader);
        }

        return array_map(static function (object $row, int $place) use ($read): array {
            $entry = $read[$row->event][(int) $row->id] ?? null;
            $at = [
                'kind' => (string) $row->kind,
                'on' => CarbonImmutable::parse((string) $row->day)->toDateString(),
                // The record's own day, or only the day it was put here because it states none.
                'day_is' => $row->stated ? 'stated' : 'recorded',
            ];

            // Its kind and its day, which is its place. Not which record it was, or what became of it.
            return $entry === null
                ? ['key' => 'withheld-'.$place, ...$at, 'what' => MemoryEntry::words('kind.'.$row->kind), 'withheld' => true,
                    'note' => MemoryEntry::words('withheld'), 'title' => null, 'detail' => null, 'state' => null, 'by' => null, 'href' => null, 'masked' => false]
                : ['key' => $row->event.'-'.$row->id, ...$at, 'what' => MemoryEntry::words('event.'.$row->event), 'withheld' => false, 'note' => null, ...$entry];
        }, $rows, array_keys($rows));
    }
}
