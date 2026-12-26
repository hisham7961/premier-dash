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

    /** @var array<string, true> pairs of ways that said something different of one cell */
    private array $differ = [];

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

        foreach ($reads as $one => $as) {
            foreach ($reads as $other => $asOther) {
                if ($one !== $other && $as !== $asOther) {
                    $this->differ["{$one}/{$other}"] = true;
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
}
