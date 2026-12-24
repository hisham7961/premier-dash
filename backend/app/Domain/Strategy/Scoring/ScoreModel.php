<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Scoring;

use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;

/**
 * A way to score something, as the piece that owns it declares it: its parts, what each weighs to begin
 * with, and how much has to be known before there is a value at all.
 *
 * A company's own weights are rows of `strategy_score_models`. Until it has one, these hold as version 1.
 */
final readonly class ScoreModel
{
    /**
     * @param  string  $key  `brand.health`, `party.fit`: lasting
     * @param  array<string, string>  $weights  by the key of the part, as decimals. They need not add up to anything
     * @param  string  $leastCoverage  the share of the weights, out of 100, that has to be known
     * @param  string  $words  where the names of the parts stand, `strategy_presence.score.parts`
     * @param  string|null  $name  the sentence with its own name, `strategy_presence.score.name`
     */
    public function __construct(public string $key, public array $weights, public string $leastCoverage, public string $words, public ?string $name = null)
    {
        if ($weights === [] || array_filter($weights, static fn (string $one): bool => bccomp($one, '0', 6) <= 0) !== []) {
            throw new InvalidArgumentException("The score '{$key}' has a part that weighs nothing.");
        }

        if (bccomp($leastCoverage, '0', 6) < 0 || bccomp($leastCoverage, '100', 6) > 0) {
            throw new InvalidArgumentException("The score '{$key}' asks for a coverage there is not.");
        }
    }

    public function nameIn(string $locale): string
    {
        return (string) __($this->name ?? 'strategy_core.score.a_score', [], $locale);
    }

    /** What a part of it is called, or its key where nobody wrote that down. */
    public function partIn(string $part, string $locale): string
    {
        return Lang::has($this->words.'.'.$part, $locale) ? (string) __($this->words.'.'.$part, [], $locale) : $part;
    }
}
