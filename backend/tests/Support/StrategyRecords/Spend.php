<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchCeiling;
use App\Models\ResearchCeilingCompany;
use App\Models\ResearchPause;
use App\Models\ResearchUsage;
use App\Models\User;

/** What the research of a company may take, what it took, and what stands still. */
final class Spend implements OneOfEach
{
    public function models(): array
    {
        return [
            'research budget' => ResearchBudget::class,
            'what research took' => ResearchUsage::class,
            'pause of research' => ResearchPause::class,
            'company under a common ceiling' => ResearchCeilingCompany::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            ResearchBudget::query()->create($its + [
                'version' => 1, 'state' => ResearchBudget::REFUSED, 'currency' => 'USD', 'paid_sources' => [], 'limits' => ['pages' => ['month' => 10]],
                'when_used_up' => ResearchBudget::GO_ON_FREE, 'because' => 'Invented', 'asked_by' => $by->id,
            ]);
            ResearchUsage::query()->create($its + ['module' => 'markets', 'run_key' => 'invented', 'day' => '2027-01-31', 'unit' => 'pages', 'amount' => 1]);
            ResearchPause::query()->create($its + ['what' => ResearchPause::READING, 'cause' => ResearchPause::BY_A_PERSON, 'because' => 'Invented', 'paused_by' => $by->id, 'paused_at' => now(), 'resumed_at' => now()]);
            $ceiling = ResearchCeiling::query()->create(['name' => 'Invented', 'reaches_all' => false, 'month_pages' => 10, 'is_on' => false, 'set_by' => $by->id]);
            ResearchCeilingCompany::query()->create($its + ['research_ceiling_id' => $ceiling->id]);
        });
    }
}
