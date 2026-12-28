<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;

/** Two to five things beside each other, by the same questions. Nothing is added up. */
final readonly class Beside extends Block
{
    /**
     * @param  list<array{key: string, title: Said|string, link: ?string}>  $things
     * @param  list<array{key: string, title: Said, values: array<string, Metric>, better: ?string}>  $questions  a value by the key of the thing
     */
    public function __construct(string $key, Said $title, public array $things, public array $questions, ?Said $says = null)
    {
        parent::__construct($key, $title, $says);
    }

    /**
     * Which of them does best: said only where each one is known, one of them alone stands out, and nothing is estimated.
     *
     * @param  array<int|string, Metric>  $values  by the key of the thing
     */
    public static function best(array $values, bool $isMore): ?string
    {
        if (count($values) < 2 || array_any($values, static fn (Metric $one): bool => $one->state !== Metric::OK || $one->decimal() === null) || count(array_unique(array_map(static fn (Metric $one): ?string => $one->money()?->currency, $values))) > 1) {
            return null;
        }

        $known = array_map(static fn (Metric $one): string => (string) $one->decimal(), $values);
        uasort($known, static fn (string $one, string $other): int => $isMore ? bccomp($other, $one, 6) : bccomp($one, $other, 6));
        [$first, $second] = array_values($known);

        return bccomp($first, $second, 6) === 0 ? null : (string) array_key_first($known);
    }

    public function kind(): string
    {
        return 'beside';
    }

    protected function holds(): array
    {
        return ['things' => $this->things, 'questions' => $this->questions];
    }
}
