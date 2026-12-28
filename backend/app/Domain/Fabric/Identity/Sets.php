<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

/**
 * Puts keys into sets of what is one, pair by pair. Two sets stay two where both hold a key of one origin, and where
 * somebody said of any of them that it is not one of the others.
 */
final class Sets
{
    public const JOINED = 'joined';

    public const SAME = 'same';

    public const TWO_OF_ONE = 'two_of_one';

    public const KEPT_APART = 'kept_apart';

    /** Two that are known by different things, and only a record between them carries both. */
    public const TWO_PERSONS = 'two_persons';

    /** @var array<string, string> each node and the one above it */
    private array $above = [];

    /** @var array<string, array{refs: array<string, true>, origins: array<string, true>, persons: array<string, true>, keys: list<int>, things: list<int>}> */
    private array $held = [];

    /** @var array<string, array<string, true>> */
    private array $apart = [];

    /**
     * A key that was told. `$origin` is null for one that only stands for another of its source, `$person` what somebody is
     * known by where the key is that.
     */
    public function key(int $id, string $ref, ?string $origin, ?int $thing, ?string $person = null): void
    {
        $node = $thing === null ? 'k'.$id : 'e'.$thing;
        $this->above['k'.$id] = $node;
        $this->above[$node] ??= $node;
        $this->held[$node] ??= ['refs' => [], 'origins' => [], 'persons' => [], 'keys' => [], 'things' => $thing === null ? [] : [$thing]];
        $this->held[$node]['refs'][$ref] = true;
        $this->held[$node]['keys'][] = $id;

        if ($person !== null) {
            $this->held[$node]['persons'][$person] = true;
        }

        if ($origin !== null) {
            $this->held[$node]['origins'][$origin] = true;
        }
    }

    /** What hangs on a thing already, looked at now or not. */
    public function standing(int $thing, string $ref, ?string $origin, ?string $person = null): void
    {
        $node = 'e'.$thing;
        $this->above[$node] ??= $node;
        $this->held[$node] ??= ['refs' => [], 'origins' => [], 'persons' => [], 'keys' => [], 'things' => [$thing]];
        $this->held[$node]['refs'][$ref] = true;

        if ($person !== null) {
            $this->held[$node]['persons'][$person] = true;
        }

        if ($origin !== null) {
            $this->held[$node]['origins'][$origin] = true;
        }
    }

    /** @param  list<string>  $others */
    public function keepApart(string $ref, array $others): void
    {
        foreach ($others as $other) {
            $this->apart[$ref][$other] = $this->apart[$other][$ref] = true;
        }
    }

    public function join(int $one, int $other): string
    {
        [$one, $other] = [$this->top('k'.$one), $this->top('k'.$other)];

        if ($one === $other) {
            return self::SAME;
        }

        if (array_intersect_key($this->held[$one]['origins'], $this->held[$other]['origins']) !== []) {
            return self::TWO_OF_ONE;
        }

        foreach (array_keys($this->held[$one]['refs']) as $ref) {
            if (isset($this->apart[$ref]) && array_intersect_key($this->apart[$ref], $this->held[$other]['refs']) !== []) {
                return self::KEPT_APART;
            }
        }

        [$ours, $theirs] = [$this->held[$one]['persons'], $this->held[$other]['persons']];

        // Only a person who knows more may say that somebody goes by both.
        if (array_diff_key($ours, $theirs) !== [] && array_diff_key($theirs, $ours) !== []) {
            return self::TWO_PERSONS;
        }

        $this->above[$other] = $one;
        $this->held[$one] = [
            'refs' => $this->held[$one]['refs'] + $this->held[$other]['refs'], 'origins' => $this->held[$one]['origins'] + $this->held[$other]['origins'],
            'persons' => $ours + $theirs,
            'keys' => [...$this->held[$one]['keys'], ...$this->held[$other]['keys']], 'things' => [...$this->held[$one]['things'], ...$this->held[$other]['things']],
        ];
        unset($this->held[$other]);

        return self::JOINED;
    }

    /** @return iterable<array{list<int>, list<int>}> of each set its keys and the things among them */
    public function all(): iterable
    {
        foreach ($this->held as $one) {
            yield [$one['keys'], $one['things']];
        }
    }

    private function top(string $node): string
    {
        while ($this->above[$node] !== $node) {
            $node = $this->above[$node] = $this->above[$this->above[$node]];
        }

        return $node;
    }
}
