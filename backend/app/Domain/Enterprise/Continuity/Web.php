<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

/**
 * What needs what, as numbers and nothing else: who hangs on a thing over any number of steps, what could do its work, how
 * long the chains are, and where they close to a circle. It decides nothing about what is worth a worry.
 */
final readonly class Web
{
    /** @var array<int, list<int>> what each needs */
    private array $needs;

    /** @var array<int, list<int>> who needs each */
    private array $neededBy;

    /** @var array<int, list<int>> what could do the work of each */
    private array $instead;

    /**
     * @param  list<int>  $things
     * @param  list<array{0: int, 1: int}>  $needs  the first needs the second
     * @param  list<array{0: int, 1: int}>  $instead  the second could do the work of the first
     */
    public function __construct(private array $things, array $needs, array $instead = [])
    {
        $known = array_flip($things);
        $by = static function (array $pairs, int $from, int $to) use ($known): array {
            $its = [];

            foreach ($pairs as $pair) {
                if (isset($known[$pair[0]], $known[$pair[1]])) {
                    $its[$pair[$from]][$pair[$to]] = $pair[$to];
                }
            }

            return array_map(array_values(...), $its);
        };
        $this->needs = $by($needs, 0, 1);
        $this->neededBy = $by($needs, 1, 0);
        $this->instead = $by($instead, 0, 1);
    }

    /** @return array<int, int> everything that cannot go on without it, with the number of steps to it */
    public function hangsOn(int $thing): array
    {
        return self::reached($thing, $this->neededBy);
    }

    /** @return array<int, int> everything it needs, with the number of steps to it */
    public function needs(int $thing): array
    {
        return self::reached($thing, $this->needs);
    }

    /** @return list<int> what could do its work and does not need the thing itself */
    public function instead(int $thing): array
    {
        return array_values(array_filter($this->instead[$thing] ?? [], fn (int $other): bool => ! isset($this->needs($other)[$thing])));
    }

    /**
     * What both a thing and everything that could do its work need: with it gone, none of them helps.
     *
     * @return list<int>
     */
    public function shared(int $thing): array
    {
        $others = $this->instead($thing);
        $common = $this->needs($thing);

        foreach ($others as $other) {
            $common = array_intersect_key($common, $this->needs($other));
        }

        return $others === [] ? [] : array_keys($common);
    }

    /** @return list<int> what somebody needs and nothing else could do */
    public function single(): array
    {
        return array_values(array_filter($this->things, fn (int $one): bool => isset($this->neededBy[$one]) && $this->instead($one) === []));
    }

    /**
     * Each circle once, its things in the order in which one needs the next as far as they stand in one row.
     *
     * @return list<list<int>>
     */
    public function circles(): array
    {
        return array_values(array_filter($this->groups(), static fn (array $its): bool => count($its) > 1));
    }

    /**
     * The longest chain that begins with each thing nobody needs, where it goes over two steps or more. A circle inside is
     * gone through once.
     *
     * @return list<list<int>>
     */
    public function chains(): array
    {
        $groups = $this->groups();
        $of = [];

        foreach ($groups as $at => $its) {
            foreach ($its as $one) {
                $of[$one] = $at;
            }
        }

        // The groups come with what is needed first, so every longer way is built from ways that are known already.
        $longest = [];

        foreach ($groups as $at => $its) {
            $best = [];

            foreach ($its as $one) {
                foreach ($this->needs[$one] ?? [] as $next) {
                    if ($of[$next] !== $at && count($longest[$of[$next]]) > count($best)) {
                        $best = $longest[$of[$next]];
                    }
                }
            }

            $longest[$at] = [...$its, ...$best];
        }

        $chains = [];

        foreach ($groups as $at => $its) {
            $isNeeded = array_any($its, fn (int $one): bool => array_any($this->neededBy[$one] ?? [], static fn (int $by): bool => $of[$by] !== $at));

            if (! $isNeeded && count($longest[$at]) > 2) {
                $chains[] = $longest[$at];
            }
        }

        usort($chains, static fn (array $a, array $b): int => [count($b), $a[0]] <=> [count($a), $b[0]]);

        return $chains;
    }

    /**
     * Things that need each other in a circle stand in one group, every other alone; what is needed comes first.
     *
     * @return list<list<int>>
     */
    private function groups(): array
    {
        $order = [];
        $seen = [];

        foreach ($this->things as $start) {
            // Without calling itself, so that a long chain is only long.
            $way = isset($seen[$start]) ? [] : [[$start, $this->needs[$start] ?? []]];
            $seen[$start] = true;

            while ($way !== []) {
                $last = count($way) - 1;
                $next = array_shift($way[$last][1]);

                if ($next === null) {
                    $order[] = array_pop($way)[0];
                } elseif (! isset($seen[$next])) {
                    $seen[$next] = true;
                    $way[] = [$next, $this->needs[$next] ?? []];
                }
            }
        }

        $taken = [];
        $groups = [];

        foreach (array_reverse($order) as $start) {
            if (isset($taken[$start])) {
                continue;
            }

            $taken[$start] = true;
            $group = [];
            $open = [$start];

            while ($open !== []) {
                $group[] = $one = array_pop($open);

                foreach ($this->neededBy[$one] ?? [] as $by) {
                    if (! isset($taken[$by])) {
                        $taken[$by] = true;
                        $open[] = $by;
                    }
                }
            }

            $groups[] = $this->inOneRow($group);
        }

        return array_reverse($groups);
    }

    /**
     * @param  list<int>  $group
     * @return list<int>
     */
    private function inOneRow(array $group): array
    {
        sort($group);
        $row = [array_shift($group)];

        while ($group !== []) {
            $next = array_find($this->needs[array_last($row)] ?? [], static fn (int $one): bool => in_array($one, $group, true)) ?? $group[0];
            $row[] = $next;
            $group = array_values(array_diff($group, [$next]));
        }

        return $row;
    }

    /**
     * @param  array<int, list<int>>  $ways
     * @return array<int, int>
     */
    private static function reached(int $from, array $ways): array
    {
        $steps = [];
        $edge = [$from];

        for ($step = 1; $edge !== []; $step++) {
            $next = [];

            foreach ($edge as $one) {
                foreach ($ways[$one] ?? [] as $other) {
                    if ($other !== $from && ! isset($steps[$other])) {
                        $steps[$other] = $step;
                        $next[] = $other;
                    }
                }
            }

            $edge = $next;
        }

        return $steps;
    }
}
