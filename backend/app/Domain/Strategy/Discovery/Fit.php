<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;

/** How something that was found fits this company, and what of it is not known. */
final readonly class Fit
{
    /**
     * @param  string  $strength  one of `StrategyFind::STRENGTHS`
     * @param  string|null  $closeness  one of `StrategyFind::CLOSENESS`, for somebody who competes
     * @param  list<Said>  $why
     * @param  list<Said>  $against
     * @param  list<string>  $matched  keys of the statements of the profile it was matched with
     */
    public function __construct(
        public Score $score,
        public string $strength,
        public ?string $closeness,
        public array $why,
        public array $against,
        public Confidence $confidence,
        public array $matched,
    ) {}
}
