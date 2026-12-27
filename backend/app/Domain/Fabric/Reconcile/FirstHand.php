<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\Facts;
use Illuminate\Support\Facades\DB;

/**
 * Who is heard first where two sources of a company tell of the same money: whoever the company decided to believe, and
 * otherwise the one that did it before the one that passes it on, as a payment account before a shop.
 */
final class FirstHand
{
    /**
     * As rows of `(source_id, since, until, place)` for a statement: the smaller the place, the sooner it is heard. Only
     * numbers and days stand in them.
     */
    public static function rows(int $company, string $dataset): string
    {
        $rows = [];

        foreach (self::places($company, $dataset) as [$source, $since, $until, $place]) {
            $rows[] = "({$source}::bigint, '".($since ?? '-infinity')."'::date, '".($until ?? 'infinity')."'::date, {$place})";
        }

        return '(values '.implode(', ', $rows === [] ? ["(0::bigint, 'infinity'::date, 'infinity'::date, 0)"] : $rows).') as ranks (source_id, since, until, place)';
    }

    /**
     * Those that are told by whoever is heard first among them.
     *
     * @template T of object{connect_source_id: int, on_day: string}
     *
     * @param  list<T>  $told
     * @return list<T>
     */
    public static function among(int $company, string $dataset, array $told): array
    {
        if ($told === []) {
            return [];
        }

        $places = self::places($company, $dataset);
        $of = array_map(static fn (object $one): int => array_find($places, static fn (array $at): bool => $at[0] === (int) $one->connect_source_id && ($at[1] ?? '') <= $one->on_day && ($at[2] === null || $one->on_day <= $at[2]))[3] ?? PHP_INT_MAX, $told);
        $first = min($of);

        return array_values(array_filter($told, static fn (int $at): bool => $of[$at] === $first, ARRAY_FILTER_USE_KEY));
    }

    /** @return list<array{0: int, 1: ?string, 2: ?string, 3: int}> */
    private static function places(int $company, string $dataset): array
    {
        $kinds = DB::table('connect_sources')->where('legal_entity_id', $company)->orderBy('id')->pluck('kind', 'id')->all();
        $found = [];

        foreach (app(Authorities::class)->over([$company], (string) Facts::of($dataset))[$company] as $part) {
            foreach ($kinds as $source => $kind) {
                $isDecided = $part->isApproved() && in_array((int) $source, $part->sources, true);
                $found[] = [(int) $source, $part->from, $part->to, $isDecided ? 0 : 1 + Facts::rank($dataset, (string) $kind)];
            }
        }

        return $found;
    }
}
