<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Response;

use App\Domain\Intelligence\WhatIf\Models\Number;

/**
 * What a line of least squares needs to know of the weeks so far, so that one more week costs one step and not all of them
 * again. Beside the amount that is looked at stands what else was spent in the week, which is given its own part.
 */
final class Sums
{
    private const int PLACES = 24;

    private int $n = 0;

    /** @var array<string, string> of the amount (`x`), of what stands beside it (`z`) and of what followed (`y`) */
    private array $of = ['x' => '0', 'y' => '0', 'z' => '0', 'xx' => '0', 'zz' => '0', 'xz' => '0', 'xy' => '0', 'zy' => '0'];

    public function add(Number $x, Number $y, ?Number $z = null): void
    {
        $its = ['x' => (string) $x->told(12), 'y' => (string) $y->told(6), 'z' => (string) ($z?->told(6) ?? '0')];
        $this->n++;

        foreach ($this->of as $key => $sum) {
            $this->of[$key] = bcadd($sum, strlen($key) === 1 ? $its[$key] : bcmul($its[$key[0]], $its[$key[1]], self::PLACES), self::PLACES);
        }
    }

    /**
     * Null where all weeks are alike or more of the one went with less of the other, and where the two amounts always move
     * as one. Nothing is sold below nought: where the line would say so, without spend there are no sales. Nor does what
     * else is spent take sales away.
     *
     * @return array{base: Number, top: Number, beside: Number}|null
     */
    public function line(): ?array
    {
        $around = [];

        foreach (['xx', 'zz', 'xz', 'xy', 'zy'] as $key) {
            $around[$key] = bcsub(bcmul((string) $this->n, $this->of[$key], self::PLACES), bcmul($this->of[$key[0]], $this->of[$key[1]], self::PLACES), self::PLACES);
        }

        $found = self::solved($around);

        if ($found === null) {
            return null;
        }

        $base = bcdiv(bcsub(bcsub($this->of['y'], bcmul($found[0], $this->of['x'], self::PLACES), self::PLACES), bcmul($found[1], $this->of['z'], self::PLACES), self::PLACES), (string) $this->n, self::PLACES);

        if (bccomp($base, '0', 12) < 0) {
            [$found, $base] = [self::solved($this->of), '0'];
        }

        return $found === null ? null : ['base' => Number::of($base)->short(), 'top' => Number::of($found[0])->short(), 'beside' => Number::of($found[1])->short()];
    }

    /**
     * @param  array<string, string>  $of
     * @return array{string, string}|null how much follows the amount, and how much what stands beside it
     */
    private static function solved(array $of): ?array
    {
        $isAbove = static fn (string $one): bool => bccomp($one, '0', self::PLACES) > 0;
        $less = static fn (string $a, string $b, string $c, string $d): string => bcsub(bcmul($a, $b, self::PLACES), bcmul($c, $d, self::PLACES), self::PLACES);

        if (! $isAbove($of['xx'])) {
            return null;
        }

        if ($isAbove($of['zz'])) {
            $apart = $less($of['xx'], $of['zz'], $of['xz'], $of['xz']);

            if (! $isAbove($apart)) {
                return null;
            }

            $beside = $less($of['zy'], $of['xx'], $of['xy'], $of['xz']);

            if ($isAbove($beside)) {
                $its = $less($of['xy'], $of['zz'], $of['zy'], $of['xz']);

                return $isAbove($its) ? [bcdiv($its, $apart, self::PLACES), bcdiv($beside, $apart, self::PLACES)] : null;
            }
        }

        return $isAbove($of['xy']) ? [bcdiv($of['xy'], $of['xx'], self::PLACES), '0'] : null;
    }
}
