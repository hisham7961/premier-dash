<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use App\Models\StrategySavedView;
use App\Models\User;

final class Web implements OneOfEach
{
    public function models(): array
    {
        return ['saved view of the strategic center' => StrategySavedView::class];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static fn () => StrategySavedView::query()->create([
            'legal_entity_id' => $company->id, 'user_id' => $by->id, 'name' => 'Invented', 'page' => 'strategy.settings', 'view' => ['country' => 'OM'],
        ]));
    }
}
