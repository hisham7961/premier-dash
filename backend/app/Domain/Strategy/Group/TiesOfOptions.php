<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Models\StrategyCapitalOption;
use App\Models\StrategyCapitalTie;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What people wrote that some options have to do with one another, and what follows from it for a sum.
 *
 * One investment may have been written down in three places and tied in two steps, so its ties are followed to
 * their end, also over options nobody chose. What stands against one of them stands against the investment.
 *
 * It reads for the companies of the moment and for no other. Whoever asks says for which: those of a record for
 * what is kept in it, the one company for a figure of it, and all that somebody may know for an order shown to them.
 */
final readonly class TiesOfOptions
{
    private const AGAINST = [StrategyCapitalTie::CONFLICTS, StrategyCapitalTie::INSTEAD];

    /**
     * @param  Collection<int, StrategyCapitalTie>  $ties
     * @param  Collection<int, StrategyCapitalOption>  $ends  what stands at them, by its number
     */
    private function __construct(public Collection $ties, public Collection $ends) {}

    /** @param  list<int>  $ids */
    public static function around(array $ids): self
    {
        if ($ids === []) {
            return new self(collect(), collect());
        }

        $same = self::followed($ids);
        $mine = self::endsOf($same)->merge($ids)->unique();
        $all = $same->union(self::touching($mine)->where(static fn ($any) => $any->whereIn('option_id', $ids)->orWhereIn('other_option_id', $ids)->orWhereIn('kind', self::AGAINST))->get()->keyBy('id'));
        // What waits for one of the others, or stands against it, may find it written down elsewhere as well.
        $all = $all->union(self::followed(self::endsOf($all)->diff($mine)->values()->all()))->sortKeys();

        return new self($all->values(), StrategyCapitalOption::query()->whereKey(self::endsOf($all))->get()->keyBy('id'));
    }

    /** @return list<int> the same investment under its other numbers */
    public function twins(int $id): array
    {
        $found = [];
        $ahead = [$id];

        while ($ahead !== []) {
            $at = array_pop($ahead);

            foreach ($this->others($at, [StrategyCapitalTie::SAME]) as $other) {
                if ($other !== $id && ! in_array($other, $found, true)) {
                    $found[] = $ahead[] = $other;
                }
            }
        }

        sort($found);

        return $found;
    }

    /** @return list<int> what the investment cannot stand beside, under every number it has */
    public function against(int $id): array
    {
        $found = [];

        foreach ([$id, ...$this->twins($id)] as $one) {
            foreach ($this->others($one, self::AGAINST) as $other) {
                $found = [...$found, $other, ...$this->twins($other)];
            }
        }

        return array_values(array_unique(array_diff($found, [$id, ...$this->twins($id)])));
    }

    /** @return list<int> what has to be there before it, or what went ahead in its place under another number */
    public function before(int $id): array
    {
        return $this->ties->filter(static fn (StrategyCapitalTie $one): bool => $one->kind === StrategyCapitalTie::DEPENDS_ON && (int) $one->option_id === $id)
            ->map(fn (StrategyCapitalTie $one): int => array_values(array_intersect($this->twins((int) $one->other_option_id), array_diff($this->thatWentAhead(), [$id])))[0] ?? (int) $one->other_option_id)
            ->unique()->values()->all();
    }

    /** @return list<int> what is there already: nothing waits for it, and nothing more is taken for it */
    public function thatWentAhead(): array
    {
        return $this->ends->where('state', StrategyCapitalOption::WENT_AHEAD)->keys()->map(intval(...))->values()->all();
    }

    /**
     * Which of these are counted where each investment is counted once, and not at all where it went ahead.
     *
     * @param  list<int>  $ids  the first of one investment is the one that is counted
     * @return array{0: list<int>, 1: array<int, int>} what is counted, and for each that is not the one it is the same as
     */
    public function once(array $ids): array
    {
        $counted = $instead = [];

        foreach ($ids as $id) {
            $twin = array_values(array_intersect($this->twins($id), [...$this->thatWentAhead(), ...$counted]))[0] ?? null;
            $twin === null ? $counted[] = $id : $instead[$id] = $twin;
        }

        return [$counted, $instead];
    }

    /**
     * Two of these that do not go together, so that no sum of them means anything.
     *
     * @param  list<int>  $ids
     * @return array{0: int, 1: int}|null
     */
    public function pairAgainst(array $ids): ?array
    {
        foreach ($ids as $id) {
            $other = array_values(array_intersect($ids, $this->against($id)))[0] ?? null;

            if ($other !== null) {
                return [$id, $other];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $kinds
     * @return list<int>
     */
    private function others(int $id, array $kinds): array
    {
        return $this->ties->filter(static fn (StrategyCapitalTie $one): bool => in_array($one->kind, $kinds, true) && in_array($id, [(int) $one->option_id, (int) $one->other_option_id], true))
            ->map(static fn (StrategyCapitalTie $one): int => (int) $one->option_id === $id ? (int) $one->other_option_id : (int) $one->option_id)->values()->all();
    }

    /**
     * Every tie that says of these, or of what is the same as these, that they are one investment.
     *
     * @param  list<int>  $ids
     * @return Collection<int, StrategyCapitalTie> by its number
     */
    private static function followed(array $ids): Collection
    {
        $found = collect();
        $seen = collect($ids);

        for ($ahead = $seen; $ahead->isNotEmpty(); $seen = $seen->merge($ahead)) {
            $new = self::touching($ahead)->where('kind', StrategyCapitalTie::SAME)->whereKeyNot($found->keys())->get()->keyBy('id');
            $found = $found->union($new);
            $ahead = self::endsOf($new)->diff($seen)->values();
        }

        return $found;
    }

    /** @param  Collection<int, int>  $ids @return Builder<StrategyCapitalTie> */
    private static function touching(Collection $ids): Builder
    {
        return StrategyCapitalTie::query()->whereNull('ended_at')->where(static fn ($any) => $any->whereIn('option_id', $ids)->orWhereIn('other_option_id', $ids));
    }

    /**
     * @param  Collection<int, StrategyCapitalTie>  $ties
     * @return Collection<int, int>
     */
    private static function endsOf(Collection $ties): Collection
    {
        return $ties->pluck('option_id')->merge($ties->pluck('other_option_id'))->map(intval(...))->unique()->values();
    }
}
