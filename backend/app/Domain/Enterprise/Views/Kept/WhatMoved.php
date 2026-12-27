<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What every module says of what moved, in one word. It is asked before each answer, also before one that was kept, so
 * all of them share one way to the database.
 */
final readonly class WhatMoved
{
    public function __construct(private Container $container) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<string>  $datasets  what the answer rests on
     * @param  list<string|array{0: string, 1: list<mixed>}|Builder>  $beside  what else it rests on, as a module would say it
     */
    public function of(array $companies, array $datasets, array $beside = []): string
    {
        $parts = $beside;

        foreach ($this->container->tagged(SaysWhatMoved::TAG) as $one) {
            array_push($parts, ...$one->mark($companies, $datasets));
        }

        return self::said($parts);
    }

    /** @param  list<string|array{0: string, 1: list<mixed>}|Builder>  $parts */
    public static function said(array $parts): string
    {
        $words = $asked = $with = [];

        foreach ($parts as $part) {
            if (is_string($part)) {
                $words[] = $part;

                continue;
            }

            [$sql, $its] = $part instanceof Builder ? [$part->toSql(), $part->getBindings()] : $part;
            $asked[] = "({$sql})::text as m".count($asked);
            array_push($with, ...$its);
        }

        return md5(json_encode([$words, $asked === [] ? [] : (array) DB::selectOne('select '.implode(', ', $asked), $with)], JSON_THROW_ON_ERROR));
    }
}
