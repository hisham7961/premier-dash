<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Which units the quantities of one answer are in, so that all of them can be stated in one.
 *
 * {@see UnitBasis} settles one figure: a product sold by the dozen is told in dozens. An answer
 * with several figures ranks them, adds them up, sets them side by side and compares them, and ten
 * dozen beside a hundred pieces is then no smaller figure. So the unit is settled for the whole
 * answer: where a category of units occurs in more than one size, everything in that category is
 * told in its reference unit; where it occurs in one size alone, it stays in it.
 *
 * Categories are never brought together. A row in kilograms and a row in pieces keep their own
 * figures, and {@see severalKinds()} says that no order between them means anything.
 */
final class AnswerUnits
{
    /** The companion that tells `UnitBasis::decide()` what a figure is to be told in. */
    public const INTO = 'uom_into';

    public const REFERENCE = 'reference';

    /** @var array<string, array<string, true>> category => sizes of the units met in it */
    private array $sizes = [];

    /** @var array<string, string> category => a unit it is counted in, for a sentence */
    private array $names = [];

    /** @var array<string, array<string, string>> row => figure => category */
    private array $categories = [];

    /**
     * Take in one figure by what its lines were counted in.
     *
     * @param  array<string, mixed>  $companions  the aggregates of {@see UnitBasis::columns()}
     */
    public function note(string $row, string $figure, array $companions, ?BigDecimal $raw): void
    {
        $category = $companions['uom_group'] ?? null;

        if ($category === null || (int) ($companions['uom_categories'] ?? 0) !== 1) {
            return;
        }

        $category = (string) $category;
        $this->categories[$row][$figure] = $category;
        $this->names[$category] ??= (string) ($companions['uom_reference'] ?? '');

        if ((int) ($companions['uom_count'] ?? 0) > 1) {
            $this->sizes[$category]['several'] = true;
            $this->sizes[$category][self::REFERENCE] = true;

            return;
        }

        $size = self::sizeOf($companions, $raw);

        // Nothing, in whatever unit, is nothing in every other one: it settles no unit.
        if ($size !== null) {
            $this->sizes[$category][$size] = true;
        }
    }

    /** What this and another answer have to be told in to be set beside each other. */
    public function and(self $other): self
    {
        $both = clone $this;

        foreach ($other->sizes as $category => $sizes) {
            $both->sizes[$category] = [...($both->sizes[$category] ?? []), ...$sizes];
        }

        foreach ($other->categories as $row => $figures) {
            $both->categories[$row] = [...$figures, ...($both->categories[$row] ?? [])];
        }

        $both->names += $other->names;

        return $both;
    }

    /** What has to be converted, without the rows it was found in. */
    public function withoutRows(): self
    {
        $bare = clone $this;
        $bare->categories = [];

        return $bare;
    }

    /** Whether a figure of this category has to be converted. */
    public function converts(?string $category): bool
    {
        return $category !== null && count($this->sizes[$category] ?? []) > 1;
    }

    /** Whether this answer left something in its own unit that `$all` tells in the reference unit. */
    public function fallsShortOf(self $all): bool
    {
        foreach (array_keys($this->sizes) as $category) {
            if ($all->converts((string) $category) && ! $this->converts((string) $category)) {
                return true;
            }
        }

        return false;
    }

    /** The category a figure of a row is counted in, or null where it is not known. */
    public function categoryOf(string $row, string $figure): ?string
    {
        return $this->categories[$row][$figure] ?? null;
    }

    /** A unit a category is counted in, for a sentence. */
    public function nameOf(string $category): string
    {
        return $this->names[$category] ?? '';
    }

    /** Whether a figure is in units that do not convert into one another from one row to the next. */
    public function severalKinds(string $figure): bool
    {
        return count($this->places($figure)) > 1;
    }

    /** The one category of a figure over the whole answer; null where it has none or several. */
    public function categoryOfAll(string $figure): ?string
    {
        $met = array_keys($this->places($figure));

        return count($met) === 1 ? (string) $met[0] : null;
    }

    /**
     * In which order the kinds of a figure are told: the one with the most rows first.
     *
     * @return array<string, int> category => place
     */
    public function places(string $figure): array
    {
        $rows = [];

        foreach ($this->categories as $figures) {
            if (isset($figures[$figure])) {
                $rows[$figures[$figure]] = ($rows[$figures[$figure]] ?? 0) + 1;
            }
        }

        uksort($rows, static fn (string $a, string $b): int => ($rows[$b] <=> $rows[$a]) ?: strcmp($a, $b));

        return array_flip(array_keys($rows));
    }

    /** @return list<string> The names of the units a figure is counted in, one for each category. */
    public function kinds(string $figure): array
    {
        return array_values(array_filter(
            array_map(fn (string|int $category): string => $this->nameOf((string) $category), array_keys($this->places($figure))),
            static fn (string $name): bool => $name !== '',
        ));
    }

    /**
     * How large the one unit of a figure is, read off the figure itself.
     *
     * The same lines were summed as written and in the reference unit, so the one over the other is
     * the ratio of the unit; an aggregate of its own for it would be asked of every line again.
     *
     * @param  array<string, mixed>  $companions
     */
    private static function sizeOf(array $companions, ?BigDecimal $raw): ?string
    {
        $converted = $companions['uom_converted'] ?? null;

        if ($raw === null || $converted === null) {
            return null;
        }

        $placed = $raw->minus(BigDecimal::of((string) ($companions['uom_unplaced'] ?? '0')));

        if ($placed->isZero()) {
            return null;
        }

        $ratio = BigDecimal::of((string) $converted)->dividedBy($placed, 9, RoundingMode::HalfUp);

        // One of the reference unit is that unit, whatever it is called.
        return $ratio->isEqualTo(1) ? self::REFERENCE : UnitBasis::trim((string) $ratio);
    }
}
