<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * A share worked out from several counts, published with every count and what each weighs.
 *
 * Counts go in and never another score, so that whoever doubts it can add it up again. What nobody
 * could tell is in neither half of its count and is named beside it: it raises nothing and lowers
 * nothing, and the share says it is not the whole picture. Where nothing at all could be counted
 * there is no share.
 *
 * A group's share is worked out from the counts of its companies added together, never from their
 * shares.
 */
final class Scorecard
{
    /**
     * @param  list<array{id: string, weight: int, met: int, of: int, unknown: int}>  $inputs
     * @param  string  $words  where this score's words are, under `scores`
     * @param  array<string, mixed>  $meta
     * @param  bool  $worded  whether the inputs carry their words: a list of companies says them once
     */
    public static function of(array $inputs, string $words, array $meta = [], bool $worded = true): Metric
    {
        $counted = array_filter($inputs, static fn (array $one): bool => $one['of'] > 0);
        $meta = [...$meta, ...($worded ? self::published($inputs, $words) : ['inputs' => $inputs])];

        if ($counted === []) {
            [$en, $ar] = TowerWords::pair('scores.'.$words.'.nothing_counted');

            return Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, $en, $meta, $ar);
        }

        $share = BigRational::zero();
        $weights = 0;

        foreach ($counted as $one) {
            $share = $share->plus(BigRational::of($one['met'])->dividedBy($one['of'])->multipliedBy($one['weight']));
            $weights += $one['weight'];
        }

        $percent = $share->dividedBy($weights)->multipliedBy(100)->toScale(2, RoundingMode::HalfUp);
        $left = array_values(array_filter($inputs, static fn (array $one): bool => $one['of'] === 0 || $one['unknown'] > 0));

        if ($left === []) {
            return Metric::ok($percent, $meta);
        }

        [$names, $namesAr] = TowerWords::names(array_map(static fn (array $one): array => self::label($one['id'], $words), $left));
        [$basis, $basisAr] = TowerWords::pair('scores.left_out', ['names' => $names], ['names' => $namesAr]);

        return Metric::estimated($percent, $basis, $meta, $basisAr);
    }

    /**
     * The counts of several companies as one list of inputs.
     *
     * @param  iterable<list<array{id: string, weight: int, met: int, of: int, unknown: int}>>  $lists
     * @return list<array{id: string, weight: int, met: int, of: int, unknown: int}>
     */
    public static function added(iterable $lists): array
    {
        $sum = [];

        foreach ($lists as $inputs) {
            foreach ($inputs as $one) {
                $so = $sum[$one['id']] ?? ['id' => $one['id'], 'weight' => $one['weight'], 'met' => 0, 'of' => 0, 'unknown' => 0];
                $sum[$one['id']] = [
                    ...$so,
                    'met' => $so['met'] + $one['met'],
                    'of' => $so['of'] + $one['of'],
                    'unknown' => $so['unknown'] + $one['unknown'],
                ];
            }
        }

        return array_values($sum);
    }

    /**
     * @param  list<array{id: string, weight: int, met: int, of: int, unknown: int}>  $inputs
     * @return array<string, mixed>
     */
    private static function published(array $inputs, string $words): array
    {
        [$method, $methodAr] = TowerWords::pair('scores.'.$words.'.method');

        return [
            'inputs' => array_map(static function (array $one) use ($words): array {
                [$what, $whatAr] = TowerWords::pair('scores.'.$words.'.inputs.'.$one['id'].'.counts');

                return [...$one, ...self::label($one['id'], $words), 'counts' => $what, 'counts_ar' => $whatAr];
            }, $inputs),
            'weights_add_up_to' => array_sum(array_column($inputs, 'weight')),
            'how_this_was_measured' => $method,
            'how_this_was_measured_ar' => $methodAr,
        ];
    }

    /** @return array{name: string, name_ar: string} */
    private static function label(string $id, string $words): array
    {
        [$name, $nameAr] = TowerWords::pair('scores.'.$words.'.inputs.'.$id.'.name');

        return ['name' => $name, 'name_ar' => $nameAr];
    }
}
