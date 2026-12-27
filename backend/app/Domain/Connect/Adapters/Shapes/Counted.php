<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * What was used of something stands with every provider as one row of many numbers, each under its own name. Here each number
 * is a row of its own and called the same everywhere. For a model, what was read anew, what came out of the cache and what
 * was written into it stand apart, so nothing is counted twice.
 */
final readonly class Counted implements ShapesARow
{
    /**
     * @param  array<string, array{0: list<string>, 1: string}>  $measures  our name => [where it stands, added up where it stands in several places, its unit]
     * @param  list<string>  $service  the words that name what is charged
     * @param  list<string>  $of  all that tells one row from its neighbours
     */
    public function __construct(private array $measures, private array $service, private array $of) {}

    public function shape(string $dataset, array $told): array
    {
        $told['@what'] = substr(hash('sha256', implode("\x1f", array_map(static fn (string $place): string => (string) self::at($told, $place), $this->of))), 0, 24);

        if ($dataset === 'cost_lines') {
            $told['@service'] = implode(', ', array_filter(array_map(static fn (string $place): string => (string) self::at($told, $place), $this->service))) ?: 'Not told';

            return [$told];
        }

        $rows = [];

        foreach ($this->measures as $measure => [$places, $unit]) {
            $values = array_filter(array_map(static fn (string $place): mixed => self::at($told, $place), $places), static fn (mixed $value): bool => $value !== null);

            if ($values !== []) {
                $rows[] = ['@measure' => $measure, '@unit' => $unit, '@value' => count($values) === 1 ? reset($values) : (string) array_sum($values)] + $told;
            }
        }

        // A row in which nothing is counted goes on and is laid aside aloud: the provider has changed its names.
        return $rows === [] ? [$told] : $rows;
    }

    /** @param  array<array-key, mixed>  $told */
    private static function at(array $told, string $place): string|int|float|null
    {
        $at = $told;

        foreach (explode('.', $place) as $name) {
            $at = is_array($at) ? $at[$name] ?? null : null;
        }

        return is_scalar($at) && ! is_bool($at) && $at !== '' ? $at : null;
    }
}
