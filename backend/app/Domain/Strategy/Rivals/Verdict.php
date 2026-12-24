<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;

/** What one of our offers and one of theirs are to each other, with what speaks for it and against it. */
final readonly class Verdict
{
    /**
     * @param  string  $kind  `exact, substitute, refused`
     * @param  list<Said>  $basis
     * @param  list<Said>  $against
     * @param  int  $strength  only to choose between several, never shown
     */
    public function __construct(public string $kind, public array $basis, public array $against, public Confidence $confidence, public int $strength) {}
}
