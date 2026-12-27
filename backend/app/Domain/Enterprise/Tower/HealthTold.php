<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Models\LegalEntity;

/** How a company does, dimension by dimension, and what has to be known before anybody believes it. */
final readonly class HealthTold
{
    /**
     * @param  array<string, array{score: ?Score, link: string, as_of: ?string, coverage: ?string, doubts: array<string, Said>}>  $dimensions  the ones that fit this kind of business, and what is said beside a part that is not sure
     * @param  list<string>  $out  the ones that do not fit it
     * @param  list<Said>  $twice  what counts in more than one of them
     * @param  list<string>  $needs  rights that stand behind what is in it
     */
    public function __construct(public LegalEntity $company, public string $kind, public Score $score, public array $dimensions, public array $out, public array $twice, public array $needs, public bool $isWhole) {}
}
