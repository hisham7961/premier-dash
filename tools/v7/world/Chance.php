<?php

declare(strict_types=1);

namespace World;

use Random\Engine\Xoshiro256StarStar;

/** What falls by chance, and falls the same way each time for the same seed. Nothing here reads a clock. */
final class Chance
{
    private readonly Xoshiro256StarStar $engine;

    public function __construct(string $seed)
    {
        $this->engine = new Xoshiro256StarStar(hash('sha256', $seed, true));
    }

    /** Beside others that only this seed knows of: another word is another row of numbers. */
    public static function of(string|int ...$words): self
    {
        return new self(implode('|', $words));
    }

    public function between(int $least, int $most): int
    {
        // 56 bits are more than any span here, and reading them is quicker than asking a Randomizer.
        return $most <= $least ? $least : $least + (unpack('P', substr($this->engine->generate(), 0, 7)."\0")[1] % ($most - $least + 1));
    }

    /** Whether it happens, in so many of ten thousand. */
    public function hits(int $ofTenThousand): bool
    {
        return $this->between(1, 10_000) <= $ofTenThousand;
    }

    /** A number that lies near what is expected, and is that on average. */
    public function about(float $expected): int
    {
        $spread = max(1, (int) round(sqrt($expected) * 1000));
        $drawn = $expected + ($this->between(-$spread, $spread) + $this->between(-$spread, $spread)) / 1000;
        $whole = (int) floor($drawn);

        return max(0, $whole + ($this->between(0, 999) < ($drawn - $whole) * 1000 ? 1 : 0));
    }

    /**
     * One of them, those with a higher weight more often.
     *
     * @template T of string|int
     *
     * @param  array<T, int>  $weights
     * @return T
     */
    public function one(array $weights): string|int
    {
        $at = $this->between(1, max(1, array_sum($weights)));

        foreach ($weights as $which => $weight) {
            if (($at -= $weight) <= 0) {
                return $which;
            }
        }

        return array_key_last($weights);
    }
}
