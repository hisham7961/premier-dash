<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\StrategyBriefMark;
use App\Models\StrategyBriefSetting;
use App\Models\StrategyMeeting;
use App\Models\User;

/** What the executive office keeps. */
final class Office implements OneOfEach
{
    public function models(): array
    {
        return [
            'brief of a company' => StrategyBrief::class,
            'who saw a brief' => StrategyBriefMark::class,
            'when somebody wants which brief' => StrategyBriefSetting::class,
            'meeting over a brief' => StrategyMeeting::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            $brief = StrategyBrief::query()->create($its + [
                'kind' => 'daily', 'slot' => '2027-01-01_2027-01-01', 'edition' => 1, 'days_from' => '2027-01-01', 'days_to' => '2027-01-01', 'sections' => [], 'charts' => [],
                'coverage' => ['asked' => 0, 'silent' => [], 'failed' => [], 'lines_failed' => false, 'sources' => [], 'profile_version' => null],
                'digest' => hash('sha256', 'invented'), 'because' => StrategyBrief::BY_SCHEDULE, 'made_at' => now(),
            ]);
            StrategyBriefMark::query()->create($its + ['brief_id' => $brief->id, 'user_id' => $by->id, 'seen_at' => now()]);
            StrategyBriefSetting::query()->create($its + ['user_id' => $by->id, 'rhythms' => []]);
            StrategyMeeting::query()->create($its + ['user_id' => $by->id, 'brief_id' => $brief->id, 'language' => 'en', 'opened_at' => now()]);
        });
    }
}
