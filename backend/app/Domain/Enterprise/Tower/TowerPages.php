<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

/** The addresses of the tower, in one place, for the web and the phone. */
final class TowerPages
{
    public const HOME = '/enterprise';

    public static function view(string $key, int $company, array $with = []): string
    {
        return self::HOME.'?'.http_build_query(['view' => 'tower.'.$key, 'entity' => $company, ...$with], '', '&', PHP_QUERY_RFC3986);
    }

    /** One alert, with everybody who tells of it and what can be done. */
    public static function alert(string $key, int $company): string
    {
        return '/enterprise/tower/alerts/'.str_replace(':', '-', $key).'?entity='.$company;
    }
}
