<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Board;

use App\Domain\Strategy\Board\Calibrations;
use App\Domain\Strategy\Board\OutcomeDesk;
use App\Domain\Strategy\Contracts\AnswersForItself;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Board\DecideCalibrationRequest;
use App\Http\Requests\Strategy\Board\ReviewLessonRequest;
use App\Http\Resources\Strategy\BoardAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyCalibration;
use App\Models\StrategyDecision;
use App\Models\StrategyLesson;
use App\Models\StrategyOutcome;
use App\Models\StrategyRecommendationMark;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** What was decided and foretold beside what came of it, and what the company learned. */
final class AccountabilityController extends Controller
{
    private const MOST = 100;

    /** @param  iterable<AnswersForItself>  $parts */
    public function __construct(private readonly iterable $parts) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $reader = $request->user();
        $of = static fn (string $class) => $class::query()->where('legal_entity_id', $entity->id);
        $outcomes = $of(StrategyOutcome::class)->with(['toldBy', 'decision.holder', 'decision.askedBy'])->orderByDesc('id')->limit(self::MOST)->get();
        $all = $of(StrategyOutcome::class)->toBase()->selectRaw('outcome, count(*) as many')->groupBy('outcome')->pluck('many', 'outcome');
        [$accounts, $failed] = [[], 0];

        foreach ($this->parts as $part) {
            try {
                array_push($accounts, ...DB::transaction(static fn (): array => $part->accounts($entity, $reader)));
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        // One figure moved by two decisions is no measure of either, so those are counted apart.
        $alone = $outcomes->filter(static fn (StrategyOutcome $one): bool => $one->beside === [])->count();
        $waiting = $of(StrategyDecision::class)->where('state', StrategyDecision::CLOSED)->whereNotNull('began_on')->with(['holder', 'askedBy'])->orderBy('id')->get();
        $marks = $of(StrategyRecommendationMark::class)->whereNull('taken_back_at')->toBase()->selectRaw('mark, count(*) as many')->groupBy('mark')->pluck('many', 'mark');

        $evenHidden = static fn (Builder $its): Builder => $its->whateverItNeeds();

        return response()->json(['data' => [
            'decisions' => [
                'counts' => array_map(static fn (string $one): array => ['key' => $one, 'name' => Said::of('strategy_board.outcomes.'.$one), 'count' => (int) ($all[$one] ?? 0)], [StrategyOutcome::AS_EXPECTED, StrategyOutcome::BETTER, StrategyOutcome::WORSE]),
                'nothing_else_moved' => $alone, 'some_are_withheld' => $of(StrategyOutcome::class)->whateverItNeeds()->count() !== (int) $all->sum(),
                'outcomes' => $outcomes->map(static fn (StrategyOutcome $one): array => [...BoardAnswer::outcome($one, $reader), 'decision' => $one->decision === null ? null : BoardAnswer::decision($one->decision)])->all(),
                // Whether what was agreed was also done.
                'carried_out' => array_map(static fn (string $key, Closure $asks): array => ['key' => $key, 'name' => Said::of('strategy_board.carried_out.'.$key), 'count' => $asks($of(StrategyDecision::class))->count()], array_keys($ends = [
                    'waits' => static fn (Builder $all): Builder => $all->where('state', StrategyDecision::APPROVED),
                    'underway' => static fn (Builder $all): Builder => $all->where('state', StrategyDecision::IN_PROGRESS),
                    'done' => static fn (Builder $all): Builder => $all->whereIn('state', [StrategyDecision::CLOSED, StrategyDecision::OUTCOME_MEASURED])->where(static fn (Builder $either): Builder => $either->whereNotNull('began_on')->orWhereHas('outcomes', $evenHidden)),
                    'dropped' => static fn (Builder $all): Builder => $all->where('state', StrategyDecision::CLOSED)->whereNull('began_on')->whereDoesntHave('outcomes', $evenHidden),
                ]), array_values($ends)),
                'not_measured_yet' => $waiting->map(static fn (StrategyDecision $one): array => [...BoardAnswer::decision($one), 'waits_for' => $one->waits === null ? null : Said::fromKept($one->waits)])->all(),
            ],
            'accounts' => $accounts, 'could_not_say' => $failed === 0 ? null : Said::of('strategy_board.inbox.could_not_say', ['count' => $failed]),
            'marks' => array_map(static fn (string $one): array => ['key' => $one, 'name' => Said::of('strategy_board.marks_of.'.$one), 'count' => (int) ($marks[$one] ?? 0)], StrategyRecommendationMark::MARKS),
            'lessons' => $of(StrategyLesson::class)->with(['writtenBy', 'reviewedBy'])->orderByRaw("array_position(array['proposed','approved','retired'], state::text)")->orderByDesc('id')->limit(self::MOST)->get()->map(BoardAnswer::lesson(...))->all(),
            'calibrations' => $of(StrategyCalibration::class)->with('reviewedBy')->orderByRaw("array_position(array['suggested','in_force','dismissed','ended'], state::text)")->orderByDesc('id')->limit(self::MOST)->get()->map(BoardAnswer::calibration(...))->all(),
            'is_no_proof' => Said::of('strategy_board.outcome.is_no_proof'),
        ]]);
    }

    public function review(ReviewLessonRequest $request, LegalEntity $entity, StrategyLesson $lesson, OutcomeDesk $outcomes): JsonResponse
    {
        $problems = $outcomes->review($lesson, $request->validated('state'), $request->validated('note'), $request->user());

        return $problems === [] ? response()->json(['data' => BoardAnswer::lesson($lesson->refresh())]) : Refusal::because($problems, 'strategy_board');
    }

    public function decide(DecideCalibrationRequest $request, LegalEntity $entity, StrategyCalibration $calibration, Calibrations $calibrations): JsonResponse
    {
        $problems = $calibrations->decide($calibration, $request->boolean('is_taken'), $request->validated('note'), $request->user());

        return $problems === [] ? response()->json(['data' => BoardAnswer::calibration($calibration->refresh())]) : Refusal::because($problems, 'strategy_board');
    }
}
