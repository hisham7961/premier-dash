<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

/** How a case went once: right, wrong with what came instead, or not run with the reason. */
final readonly class Judged
{
    public const RIGHT = 'right';

    public const WRONG = 'wrong';

    public const NOT_RUN = 'not_run';

    /** Nothing was asked of a model, not even in play. */
    public const NO_MODEL = 'no model';

    /**
     * @param  string  $source  {@see NO_MODEL}, the name of a {@see Prepared} answer, or `model: ` and the one that was asked
     * @param  list<array{at: string, expected: string, got: string|null, right: bool}>  $points
     * @param  string|null  $cost  in US dollars, where a provider was asked
     */
    public function __construct(public JudgedCase $case, public string $source, public string $state, public ?string $why, public array $points = [], public int $ms = 0, public ?string $cost = null) {}

    /** @return list<string> what was expected and what came, where the two are not the same */
    public function differences(): array
    {
        return array_values(array_map(
            static fn (array $one): string => "{$one['at']}: expected {$one['expected']}, came ".($one['got'] ?? 'nothing'), array_filter($this->points, static fn (array $one): bool => ! $one['right']),
        ));
    }
}
