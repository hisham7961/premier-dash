<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Response;

use App\Domain\Intelligence\WhatIf\Models\Number;

/** What a line of least squares needs to know of the weeks so far, so that one more week costs one step and not all of them again. */
final class Sums
{
    private const int PLACES = 24;

    private int $n = 0;

    private string $x = '0';

    private string $y = '0';

    private string $xx = '0';

    private string $xy = '0';

    public function add(Number $x, Number $y): void
    {
        [$one, $other] = [(string) $x->told(12), (string) $y->told(6)];
        $this->n++;
        $this->x = bcadd($this->x, $one, self::PLACES);
        $this->y = bcadd($this->y, $other, self::PLACES);
        $this->xx = bcadd($this->xx, bcmul($one, $one, self::PLACES), self::PLACES);
        $this->xy = bcadd($this->xy, bcmul($one, $other, self::PLACES), self::PLACES);
    }

    /**
     * Null where all weeks are alike or more of the one went with less of the other. Nothing is sold below nought: where
     * the line would say so, without spend there are no sales.
     *
     * @return array{base: Number, top: Number}|null
     */
    public function line(): ?array
    {
        $spread = bcsub(bcmul((string) $this->n, $this->xx, self::PLACES), bcmul($this->x, $this->x, self::PLACES), self::PLACES);
        $together = bcsub(bcmul((string) $this->n, $this->xy, self::PLACES), bcmul($this->x, $this->y, self::PLACES), self::PLACES);

        if (bccomp($spread, '0', self::PLACES) <= 0 || bccomp($together, '0', self::PLACES) <= 0) {
            return null;
        }

        $top = bcdiv($together, $spread, self::PLACES);
        $base = bcdiv(bcsub($this->y, bcmul($top, $this->x, self::PLACES), self::PLACES), (string) $this->n, self::PLACES);

        if (bccomp($base, '0', 12) < 0) {
            [$top, $base] = [bcdiv($this->xy, $this->xx, self::PLACES), '0'];
        }

        return ['base' => Number::of($base)->short(), 'top' => Number::of($top)->short()];
    }
}
