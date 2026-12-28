<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Which company had a source when. A source that is given to another company ends in the one and begins in the other,
 * and at the provider it is the same all along: one account and one key are one source, however many rows it has here.
 *
 * What was sold on a day belongs to the company that held the source on that day; what lies before anybody held it, to
 * the first that did. Whoever held it for no whole day held it by mistake, and nothing of the past is theirs.
 */
final readonly class Lives
{
    /** @param  array<int, object{id: int, company: int, name: string, same: string, held: non-empty-list<array{0: ?string, 1: ?string}>}>  $rows  by their number; held from the first day on and up to the last, which is not in it */
    private function __construct(private array $rows) {}

    /** @param  list<int>  $sources */
    public static function of(array $sources): self
    {
        sort($sources);

        return ReadOnce::of('lives of the sources '.implode(',', $sources), static function () use ($sources): self {
            $day = static fn (?string $moment): ?string => $moment === null ? null : CarbonImmutable::parse($moment)->setTimezone(BusinessTime::zone())->toDateString();

            return new self(DB::table('connect_sources as s')
                ->join('connect_sources as asked', static fn ($join) => $join->on('asked.connect_account_id', '=', 's.connect_account_id')->on('asked.key', '=', 's.key'))
                ->whereIn('asked.id', $sources)->where(static fn ($one) => $one->where('s.state', '<>', 'found')->orWhereIn('s.id', $sources))
                ->distinct()->orderBy('s.id')->get(['s.id', 's.legal_entity_id', 's.connect_account_id', 's.key', 's.name', 's.given_at', 's.ended_at', 's.held_before'])
                ->mapWithKeys(static fn (object $one): array => [(int) $one->id => (object) [
                    'id' => (int) $one->id, 'company' => (int) $one->legal_entity_id, 'name' => (string) $one->name, 'same' => $one->connect_account_id.':'.$one->key,
                    'held' => array_map(static fn (array $its): array => array_map($day, $its), [...json_decode((string) $one->held_before, true), [$one->given_at, $one->ended_at]]),
                ]])->all());
        });
    }

    public function name(int $source): string
    {
        return $this->rows[$source]->name ?? '';
    }

    public function company(int $source): int
    {
        return $this->rows[$source]->company ?? 0;
    }

    public function isOver(int $source): bool
    {
        return $this->until($source) !== null;
    }

    /** The day it ended here. That day is the first it owes nothing of. */
    public function until(int $source): ?string
    {
        return isset($this->rows[$source]) ? array_last($this->rows[$source]->held)[1] : null;
    }

    /** The day it began here first, only where somebody else had it before: of a source that was nobody's, its past is asked for too. */
    public function since(int $source): ?string
    {
        $held = isset($this->rows[$source]) ? $this->held($source) : [];
        $its = array_find_key($held, static fn (array $one): bool => $one['id'] === $source);

        return match (true) {
            $its === 0 || $held === [] => null,
            $its === null => array_last($this->rows[$source]->held)[0],
            default => $held[$its]['since'],
        };
    }

    /** @return list<int> the other rows of the same source at the provider, in every company */
    public function others(int $source): array
    {
        $its = $this->rows[$source] ?? null;

        return $its === null ? [] : array_values(array_map(static fn (object $one): int => $one->id, array_filter($this->rows, static fn (object $one): bool => $one->same === $its->same && $one->id !== $its->id)));
    }

    /**
     * The days a company had this source, from the first on and up to the last, which is not in it.
     *
     * @return list<array{0: ?string, 1: ?string}>
     */
    public function heldBy(int $company, int $source): array
    {
        $held = $this->held($source) ?: array_slice($this->everyTime($source), -1);
        $days = [];
        $from = null;

        foreach ($held as $at => $one) {
            $until = $at === array_key_last($held) ? null : $one['until'];
            $one['company'] === $company && $days[] = [$from, $until];
            $from = $until;
        }

        return $days;
    }

    /**
     * Whether a company that is none of these had it on any day from the first on and before the last.
     *
     * @param  list<int>  $companies
     */
    public function wasElsewhere(int $source, array $companies, string $from, string $until): bool
    {
        $others = array_diff(array_unique(array_map(static fn (array $one): int => $one['company'], isset($this->rows[$source]) ? $this->held($source) : [])), $companies);

        return array_any($others, fn (int $company): bool => array_any($this->heldBy($company, $source), static fn (array $its): bool => ($its[0] === null || $its[0] < $until) && ($its[1] === null || $its[1] > $from)));
    }

    /** @return list<array{id: int, company: int, since: ?string, until: ?string}> one after the other, each for a whole day at least */
    private function held(int $source): array
    {
        return array_values(array_filter($this->everyTime($source), static fn (array $one): bool => $one['since'] !== $one['until']));
    }

    /** @return list<array{id: int, company: int, since: ?string, until: ?string}> */
    private function everyTime(int $source): array
    {
        $found = [];

        foreach ($this->rows as $one) {
            foreach ($one->same === $this->rows[$source]->same ? $one->held : [] as [$since, $until]) {
                $found[] = ['id' => $one->id, 'company' => $one->company, 'since' => $since, 'until' => $until];
            }
        }

        usort($found, static fn (array $one, array $other): int => [$one['since'] ?? '', $one['until'] ?? '9999', $one['id']] <=> [$other['since'] ?? '', $other['until'] ?? '9999', $other['id']]);

        return $found;
    }
}
