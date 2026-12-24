<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Board\Measures;
use App\Models\LegalEntity;
use App\Models\StrategyBoardResult;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBoardVoice;
use App\Models\StrategyBoardWords;
use App\Models\StrategyCalibration;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionStep;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyInboxMark;
use App\Models\StrategyLesson;
use App\Models\StrategyOutcome;
use App\Models\StrategyRecommendationMark;
use App\Models\User;

/** One of everything the war room and the decision center keep. */
final class Board implements OneOfEach
{
    public function models(): array
    {
        return [
            'decision' => StrategyDecision::class,
            'version of a decision' => StrategyDecisionVersion::class,
            'meeting of the board' => StrategyBoardSession::class,
            'voice of the board' => StrategyBoardVoice::class,
            'options side by side' => StrategyBoardResult::class,
            'words of a model about a meeting' => StrategyBoardWords::class,
            'step of a decision' => StrategyDecisionStep::class,
            'outcome of a decision' => StrategyOutcome::class,
            'lesson from a decision' => StrategyLesson::class,
            'mark on a recommendation' => StrategyRecommendationMark::class,
            'how sure recommendations are told' => StrategyCalibration::class,
            'what somebody saw of what waits' => StrategyInboxMark::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            $said = ['key' => 'strategy_board.marks.nothing', 'with' => []];
            $decision = StrategyDecision::query()->create($its + ['kind' => 'other', 'question' => 'Invented', 'language' => 'en', 'state' => 'draft', 'asked_by' => $by->id]);
            $of = $its + ['decision_id' => $decision->id];
            $version = StrategyDecisionVersion::query()->create($of + ['version' => 1, 'question' => 'Invented', 'options' => [], 'writers' => [$by->id]]);
            $session = StrategyBoardSession::query()->create($of + ['decision_version_id' => $version->id, 'because' => 'person', 'asked_digest' => str_repeat('a', 64)]);
            $at = $its + ['session_id' => $session->id];
            StrategyBoardVoice::query()->create($at + ['voice' => 'law', 'position' => 'abstains']);
            StrategyBoardResult::query()->create($at + ['matrix' => [], 'weights' => [], 'weights_version' => 1, 'why' => [$said], 'confidence' => ['level' => 'unknown', 'because' => [$said]], 'digest' => str_repeat('a', 64)]);
            StrategyBoardWords::query()->create($at + ['language' => 'en', 'text' => 'Invented', 'model' => 'invented', 'provider' => 'invented', 'written_at' => now(), 'asked_by' => $by->id]);
            StrategyDecisionStep::query()->create($of + ['step' => 'opened']);
            $measure = ['metric' => Measures::OWN, 'name' => 'Invented', 'unit' => 'shops', 'expected' => '1', 'currency' => null, 'higher_is_better' => true, 'tolerance' => '0', 'from' => '2027-01-01', 'to' => '2027-01-31', 'before' => null, 'needs' => []];
            StrategyOutcome::query()->create($of + ['decision_version_id' => $version->id, 'measure' => $measure, 'days_from' => '2027-01-01', 'days_to' => '2027-01-31', 'after' => ['value' => '1', 'metric' => null, 'waits' => null, 'from' => '2027-01-01', 'to' => '2027-01-31'], 'expected' => '1', 'variance' => '0', 'outcome' => 'as_expected']);
            StrategyLesson::query()->create($of + ['kind' => 'other', 'text' => 'Invented', 'language' => 'en', 'written_by' => $by->id]);
            StrategyRecommendationMark::query()->create($at + ['kind' => 'other', 'mark' => 'useful', 'by_id' => $by->id]);
            StrategyCalibration::query()->create($its + ['kind' => 'other', 'counts' => [], 'mark_ids' => []]);
            StrategyInboxMark::query()->create($its + ['user_id' => $by->id, 'kind' => 'board.decision', 'record_id' => $decision->id, 'severity' => 'low']);
        });
    }
}
