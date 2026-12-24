<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyGroupView;
use App\Models\StrategyGroupViewMember;
use App\Models\User;

/** What a company asks capital for, and its place in a record of several companies. */
final class Group implements OneOfEach
{
    public function models(): array
    {
        return [
            'option for capital' => StrategyCapitalOption::class,
            'company in a record of several' => StrategyGroupViewMember::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            StrategyCapitalOption::query()->create([
                'legal_entity_id' => $company->id, 'title' => 'Invented', 'language' => 'en', 'act' => StrategyCapitalOption::START, 'subject' => 'place', 'because' => 'Invented',
                'amount' => '100', 'currency' => 'KWD', 'amount_basis' => 'assumed', 'amount_source' => 'Invented', 'digest' => str_repeat('a', 64), 'needs' => [], 'created_by' => $by->id,
            ]);
            $record = StrategyGroupView::query()->create(['kind' => StrategyGroupView::SELECTION, 'name' => 'Invented', 'language' => 'en', 'state' => 'kept', 'companies_count' => 1, 'created_by' => $by->id]);
            StrategyGroupViewMember::query()->create(['strategy_group_view_id' => $record->id, 'legal_entity_id' => $company->id, 'position' => 1]);
        });
    }
}
