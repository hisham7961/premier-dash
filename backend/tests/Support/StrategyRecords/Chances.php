<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityLook;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyOpportunityReading;
use App\Models\StrategyOpportunityReview;
use App\Models\StrategyOpportunitySign;
use App\Models\StrategyPaper;
use App\Models\StrategyPaperVersion;
use App\Models\User;
use Illuminate\Support\Str;

/** One opportunity with everything that hangs on it. */
final class Chances implements OneOfEach
{
    public function models(): array
    {
        return [
            'opportunity' => StrategyOpportunity::class,
            'sign of an opportunity' => StrategyOpportunitySign::class,
            'look for opportunities' => StrategyOpportunityLook::class,
            'step of an opportunity' => StrategyOpportunityMove::class,
            'feasibility paper' => StrategyPaper::class,
            'version of a feasibility paper' => StrategyPaperVersion::class,
            'reading against a paper' => StrategyOpportunityReading::class,
            'review of an opportunity' => StrategyOpportunityReview::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            $words = ['en' => 'Invented', 'ar' => 'Invented'];
            $sure = ['level' => 'low', 'because' => []];
            $days = ['days_from' => '2027-01-01', 'days_to' => '2027-01-31'];
            StrategyOpportunityLook::query()->create($its + ['slot' => Str::random(20), 'state' => 'done', 'started_at' => now()]);
            $one = StrategyOpportunity::query()->create($its + [
                'key' => hash('sha256', Str::random()), 'type' => 'market', 'scope' => 'market', 'titled' => $words, 'found_on' => '2027-01-31', 'last_seen_on' => '2027-01-31', 'confidence' => $sure,
            ]);
            $of = $its + ['opportunity_id' => $one->id, 'round' => 1];
            StrategyOpportunitySign::query()->create($of + $days + [
                'finder' => 'growing_product', 'digest' => str_repeat('a', 64), 'titled' => $words, 'told' => $words, 'method' => $words, 'figures' => [], 'strength' => 'fair', 'is_material' => true, 'seen_on' => '2027-01-31',
            ]);
            StrategyOpportunityMove::query()->create($of + ['kind' => 'step', 'from_stage' => 'discover', 'to_stage' => 'qualify', 'state' => 'made', 'made_by' => $by->id]);
            $paper = StrategyPaper::query()->create($of + ['name' => 'Invented', 'started_by' => $by->id]);
            $version = StrategyPaperVersion::query()->create($its + [
                'strategy_paper_id' => $paper->id, 'version' => 1, 'language' => 'en', 'content' => ['summary' => 'Invented', 'alternatives' => [], 'budget' => null, 'until' => null, 'responsible_id' => null], 'figures' => ['chosen' => 'do_nothing', 'alternatives' => [], 'needed' => null], 'gaps' => [],
                'verdict' => ['state' => 'open', 'because' => [], 'criteria' => []], 'law' => ['state' => 'not_researched', 'country' => 'KW'], 'digest' => str_repeat('a', 64), 'made_by' => $by->id,
            ]);
            StrategyOpportunityReading::query()->create($of + $days + [
                'paper_version_id' => $version->id, 'measure' => 'invented', 'agreed' => ['name' => 'Invented', 'expected' => '1', 'low' => '1', 'high' => '1'], 'actual' => ['value' => null, 'currency' => null, 'why' => null],
                'state' => 'not_known', 'read_at' => now(),
            ]);
            StrategyOpportunityReview::query()->create($of + ['kind' => 'progress', 'on_day' => '2027-01-31', 'stood' => [], 'reasons' => ['Invented'], 'chosen' => 'continue', 'language' => 'en', 'written_by' => $by->id]);
        });
    }
}
