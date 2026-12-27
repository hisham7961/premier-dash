<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Response;

use App\Domain\Intelligence\WhatIf\Models\Number;

/**
 * How the sales of a week follow its spend: so much without any, and on top of it `top * spend / (half + spend)`. At
 * `half` a week brings half of the most there is. Without `half` no bend was seen, and `top` is what each amount brings.
 */
final readonly class Curve
{
    public function __construct(public Number $base, public Number $top, public ?Number $half, public Number $topLeast, public Number $topMost) {}

    /** What a week of this spend brings beside what comes anyway. */
    public function brings(Number $spend, ?Number $top = null): Number
    {
        $top ??= $this->top;

        return $this->half === null ? $top->times($spend) : $top->times($spend)->over($this->half->plus($spend));
    }

    /** What the next amount brings, once so much is spent. */
    public function next(Number $spend, ?Number $top = null): Number
    {
        $top ??= $this->top;

        return $this->half === null ? $top : $top->times($this->half)->over($this->half->plus($spend)->times($this->half->plus($spend)));
    }
}
