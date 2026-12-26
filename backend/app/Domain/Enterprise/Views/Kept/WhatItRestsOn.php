<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LastOnTheTrail;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\ViewDefinition;
use Illuminate\Contracts\Container\Container;

/**
 * Everything one answer rests on, as one text that is another one as soon as any of it is: who asks with which rights,
 * what is asked, the day, what a person decided, what the sources told, what changed at Odoo.
 */
final readonly class WhatItRestsOn
{
    /** Another one as soon as an answer is kept in another shape. */
    private const SHAPE = 1;

    public function __construct(private Container $container) {}

    public function of(ViewDefinition $view, Ask $ask): string
    {
        $reader = $ask->reader;

        return json_encode([
            self::SHAPE, $view->key, $view->version, app()->getLocale(),
            (int) $reader->id, $reader->actsAsOwner(), $reader->grantedPermissionKeys(), $reader->companyPermissions(), CompanyAuthority::standingAtEntities($reader), app(AuthorityCeiling::class)->mark(), app(AuthorityInView::class)->isForAFile(),
            $ask->companies, $ask->days->key(), $ask->against?->key(), $ask->currency, $ask->withTax, $ask->only, $ask->page, $ask->size, $ask->sort,
            BusinessTime::today()->toDateString(),
            LastOnTheTrail::of($ask->companies),
            KpiCacheVersion::ofCompanies(array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $ask->companies))))),
            array_map(static fn (SaysWhatMoved $one): string => $one->mark($ask->companies, $view->datasets), iterator_to_array($this->container->tagged(SaysWhatMoved::TAG), false)),
        ], JSON_THROW_ON_ERROR);
    }
}
