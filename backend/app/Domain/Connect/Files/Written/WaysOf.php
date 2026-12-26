<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Written;

use Closure;

/** Which of several ways of writing a whole column can be read in, heard one cell after the other. */
final class WaysOf
{
    /** @var array<string, int> way => how many cells do not fit it */
    private array $wrong;

    private int $heard = 0;

    /** @var array<string, string> pairs of ways that said something different of one cell => the first such cell */
    private array $differ = [];

    /** @var array<string, string> way => the first cell that does not fit it and fits another */
    private array $unfit = [];

    /** @var array<string, array{string, string}> way => the least and the most it read, for days */
    private array $span = [];

    /**
     * @param  list<string>  $ways
     * @param  Closure(string, string): ?string  $read
     */
    public function __construct(private readonly array $ways, private readonly Closure $read)
    {
        $this->wrong = array_fill_keys($ways, 0);
    }

    public function hear(string $said): void
    {
        if (trim($said) === '') {
            return;
        }

        $this->heard++;
        $reads = [];

        foreach ($this->ways as $way) {
            $read = ($this->read)($said, $way);
            $read === null ? $this->wrong[$way]++ : $reads[$way] = $read;
        }

        foreach ($reads === [] ? [] : $this->ways as $way) {
            if (! isset($reads[$way])) {
                $this->unfit[$way] ??= mb_substr(trim($said), 0, 40);
            } else {
                $this->span[$way] = [min($reads[$way], $this->span[$way][0] ?? $reads[$way]), max($reads[$way], $this->span[$way][1] ?? $reads[$way])];
            }
        }

        foreach ($reads as $one => $as) {
            foreach ($reads as $other => $asOther) {
                if ($one !== $other && $as !== $asOther) {
                    $this->differ["{$one}/{$other}"] ??= mb_substr(trim($said), 0, 40);
                }
            }
        }
    }

    /**
     * A cell that fits no way is one that is wrong, and says nothing of the others. So the ways that fit most are the
     * ones that fit.
     *
     * @return array{fits: list<string>, asks: bool}
     */
    public function told(): array
    {
        if ($this->heard === 0 || min($this->wrong) === $this->heard) {
            return ['fits' => [], 'asks' => false];
        }

        $least = min($this->wrong);
        $fits = array_values(array_filter($this->ways, fn (string $way): bool => $this->wrong[$way] === $least));
        $asks = array_any($fits, fn (string $one): bool => array_any($fits, fn (string $other): bool => isset($this->differ["{$one}/{$other}"])));

        return ['fits' => $asks ? $fits : [$fits[0]], 'asks' => $asks];
    }

    /**
     * How what was heard goes with the one way it is read in: `one` where no other fits as well and says something else,
     * `either` where another does, `other` where another fits better.
     *
     * @return array{state: string, example: ?string, is_odd: bool} `is_odd` where days read the other way lie closer together, or this way lies ahead of today
     */
    public function against(?string $way): array
    {
        $least = min($this->wrong);

        if ($way === null || $this->heard === 0 || $least === $this->heard) {
            return ['state' => 'one', 'example' => null, 'is_odd' => false];
        }

        if ($this->wrong[$way] > $least) {
            return ['state' => 'other', 'example' => $this->unfit[$way] ?? null, 'is_odd' => true];
        }

        $other = array_find($this->ways, fn (string $one): bool => $this->wrong[$one] === $least && isset($this->differ["{$way}/{$one}"]));

        return $other === null ? ['state' => 'one', 'example' => null, 'is_odd' => false]
            : ['state' => 'either', 'example' => $this->differ["{$way}/{$other}"], 'is_odd' => $this->isOdd($way, $other)];
    }

    private function isOdd(string $way, string $other): bool
    {
        [$is, $could] = [array_map(strtotime(...), $this->span[$way]), array_map(strtotime(...), $this->span[$other])];

        if (in_array(false, [...$is, ...$could], true)) {
            return false;
        }

        return ($is[1] > time() + 86400 && $could[1] <= time() + 86400) || 3 * ($could[1] - $could[0] + 10 * 86400) < $is[1] - $is[0];
    }
}
