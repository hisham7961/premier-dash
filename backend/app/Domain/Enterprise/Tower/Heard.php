<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Strategy\Said;

/** What one engine had to tell, and what it could not or did not. */
final readonly class Heard
{
    /**
     * @param  list<Signal>  $signals
     * @param  list<Said>  $gaps
     * @param  int  $behind  so many more stand there than it told of, none of them critical
     */
    public function __construct(public array $signals = [], public array $gaps = [], public int $behind = 0) {}
}
