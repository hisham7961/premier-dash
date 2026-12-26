<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CompaniesOfTheCenter;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Center\OpenCompanies;

/**
 * The companies whose sources may answer a figure: those in view, for which the center is on and open to the reader,
 * with every one of their books in the question.
 *
 * A page of the older parts of the product shows one company of Odoo, and beside it the default view holds every company
 * that has no books there. Those are not added to it in silence: they come in where they were named, or where several
 * were asked for together by somebody who may see them so.
 */
final readonly class CompaniesInAFigure implements CompaniesOfTheCenter
{
    public function __construct(private EnterpriseSwitch $switch, private LegalEntityContext $entities) {}

    public function of(CompanyContext $companies): array
    {
        if (! $this->switch->isOn()) {
            return [];
        }

        $reader = $companies->user();
        // A job that stands for a person resolves the books alone; the companies are then those of the books.
        $inView = $this->entities->user() === null && $reader !== null ? $this->entities->entityIdsForCompanies($companies->ids()) : $this->entities->ids();
        $open = OpenCompanies::whereItIsRead($reader) ?? $this->switch->among($inView);
        $inView = $this->narrowedTo(array_values(array_intersect($inView, $open)), $companies->ids());

        if (count($inView) < 2 || $companies->answersOnNobodysBehalf()) {
            return $inView;
        }

        if (! $companies->isCombined() && ! $this->entities->isCombined()) {
            $inView = array_values(array_filter($inView, static fn (int $one): bool => CompanyAuthority::companiesBehind($one) !== []));
        }

        return count($inView) < 2 || $reader?->hasPermission(Permissions::REPORTS_VIEW_COMBINED) === true ? $inView : [];
    }

    public function narrowedTo(array $entities, array $books): array
    {
        sort($entities);
        $behind = CompanyAuthority::companiesBehindEach($entities);

        return array_values(array_filter($entities, static fn (int $one): bool => array_diff($behind[$one], $books) === []));
    }
}
