<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

/** The addresses of the tower, in one place, for the web and the phone. */
final class TowerPages
{
    public const HOME = '/enterprise';

    /** @param  int|non-empty-list<int>  $companies  one, or all that are looked at together */
    public static function view(string $key, int|array $companies, array $with = []): string
    {
        return self::HOME.'?'.http_build_query(['view' => 'tower.'.$key], '', '&', PHP_QUERY_RFC3986).'&'.self::of((array) $companies).($with === [] ? '' : '&'.http_build_query($with, '', '&', PHP_QUERY_RFC3986));
    }

    /** Whose a page of the center is, as its address says it: what is told of several leads to the same several. @param  non-empty-list<int>  $companies */
    public static function of(array $companies): string
    {
        return (count($companies) > 1 ? 'entities=' : 'entity=').implode(',', $companies);
    }

    /** One request of the center, for whoever answers it and does not work in the legal center. */
    public static function request(int $approval, int $company): string
    {
        return '/enterprise/tower/requests/'.$approval.'?entity='.$company;
    }

    /** One alert, with everybody who tells of it and what can be done. */
    public static function alert(string $key, int $company): string
    {
        return '/enterprise/tower/alerts/'.str_replace(':', '-', $key).'?entity='.$company;
    }
}
