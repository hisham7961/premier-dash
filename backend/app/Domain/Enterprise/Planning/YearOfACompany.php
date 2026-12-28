<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\EntityClock;
use App\Models\ClosingPeriod;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** With which month the year of a company begins: as its last closing said it, and else with January. */
final readonly class YearOfACompany
{
    public function __construct(private EntityClock $clock) {}

    /** The first day of the year this company is in. */
    public function startOf(LegalEntity $company): CarbonImmutable
    {
        $month = (int) (ClosingPeriod::query()->withoutGlobalScopes()->where('legal_entity_id', $company->id)->whereNotNull('fiscal_year_start_month')->orderByDesc('id')->value('fiscal_year_start_month') ?? 1);
        $today = CarbonImmutable::parse($this->clock->today($company)->toDateString());
        $first = $today->setDate($today->year, $month, 1);

        return $first->greaterThan($today) ? $first->subYear() : $first;
    }
}
