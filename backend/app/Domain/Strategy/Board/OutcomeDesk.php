<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyDecision;
use App\Models\StrategyLesson;
use App\Models\StrategyOutcome;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What came of a decision that was carried out, by the figure that was agreed on, once its days have been read. */
final readonly class OutcomeDesk
{
    public function __construct(private Measures $measures, private EntityClock $clock, private Lifecycle $lifecycle, private AuditLogger $audit) {}

    /**
     * @param  string|null  $own  what a person tells, where no book holds the figure
     * @return list<string>
     */
    public function measure(Knowledge $who, StrategyDecision $decision, ?User $by = null, ?string $own = null, ?string $note = null): array
    {
        $version = DecisionDesk::approvedOf($decision);

        if ($decision->state !== StrategyDecision::CLOSED || $decision->began_on === null || $version === null) {
            return ['not_in_this_state'];
        }

        $measure = $version->measure;
        $isOwn = $measure['metric'] === Measures::OWN;

        if ($isOwn !== ($own !== null)) {
            return [$isOwn ? 'somebody_has_to_tell_it' : 'the_books_tell_it'];
        }

        if ($measure['to'] >= $this->clock->today($who->company)->toDateString()) {
            return ['its_days_are_not_over'];
        }

        $began = $decision->began_on->toDateString();

        // Days that were over before anything was done say nothing about it.
        if ($began > $measure['to']) {
            $this->waits($decision, Said::of('strategy_board.outcome.its_days_were_over', ['day' => $began]));

            return ['its_days_were_over_before'];
        }

        $days = DateRange::of($measure['from'], $measure['to']);
        [$after, $before, $value] = [['metric' => null, 'value' => $own, 'waits' => null, 'from' => $measure['from'], 'to' => $measure['to'], 'digest' => null], null, $own];
        $could = $began > $measure['from'] ? [Said::of('strategy_board.outcome.began_inside_its_days', ['day' => $began])->toKept()] : [];

        if (! $isOwn) {
            $read = $this->measures->read($who, $measure['metric'], $days);

            if ($read['metric'] === null) {
                $this->waits($decision, $read['waits']);

                return ['cannot_be_measured_yet'];
            }

            $money = $read['metric']->money();

            // Two currencies are never set against each other.
            if ($measure['currency'] !== null && $money !== null && $money->currency !== $measure['currency']) {
                $this->waits($decision, Said::of('strategy_board.outcome.another_currency'));

                return ['another_currency'];
            }

            $after = Measures::kept($read);
            $value = $read['metric']->decimal();
            $before = Measures::kept($this->measures->read($who, $measure['metric'], Measures::before(CarbonImmutable::parse($measure['from']), $measure['from'], $measure['to'])));

            if ($before['value'] === null) {
                $could[] = Said::of('strategy_board.outcome.before_is_unknown')->toKept();
            }
        }

        $judged = Measures::judge($measure, (string) $value);

        return DB::transaction(function () use ($decision, $version, $measure, $before, $after, $judged, $could, $note, $by): array {
            $held = Lifecycle::hold($decision);

            if ($held->state !== StrategyDecision::CLOSED) {
                return ['not_in_this_state'];
            }

            StrategyOutcome::query()->create([
                'legal_entity_id' => $held->legal_entity_id, 'decision_id' => $held->id, 'decision_version_id' => $version->id, 'measure' => $measure, 'days_from' => $measure['from'], 'days_to' => $measure['to'],
                'before' => $before, 'after' => $after, 'expected' => $measure['expected'], ...$judged, 'beside' => self::beside($held, $measure['from'], $measure['to']), 'could_not_say' => $could, 'note' => $note, 'told_by' => $by?->id,
                'needs' => Packet::together([$measure['needs'], $held->needs ?? []]),
            ]);
            $this->lifecycle->move($held, StrategyDecision::OUTCOME_MEASURED, 'measured', $by, $version->version, $note, set: ['waits' => null]);
            $decision->setRawAttributes($held->refresh()->getAttributes(), true);

            return [];
        });
    }

    /** Other decisions that were being carried out in the same days: what came of one is not to be read off a figure two of them moved. @return list<array{decision_id: int, needs: list<string>}> */
    private static function beside(StrategyDecision $decision, string $from, string $to): array
    {
        return StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $decision->legal_entity_id)->whereKeyNot($decision->id)->whereNotNull('began_on')->where('began_on', '<=', $to)
            ->where(static fn ($rows) => $rows->whereNull('closed_on')->orWhere('closed_on', '>=', $from))->orderBy('id')->limit(20)->get(['id', 'needs'])
            ->map(static fn (StrategyDecision $one): array => ['decision_id' => (int) $one->id, 'needs' => $one->needs ?? []])->all();
    }

    private function waits(StrategyDecision $decision, ?Said $why): void
    {
        StrategyDecision::query()->whateverItNeeds()->whereKey($decision->id)->where('state', StrategyDecision::CLOSED)->update(['waits' => $why === null ? null : json_encode($why->toKept(), JSON_THROW_ON_ERROR)]);
    }

    /** @return array{0: StrategyLesson|null, 1: list<string>} */
    public function learn(StrategyDecision $decision, string $text, string $language, User $by): array
    {
        return DB::transaction(function () use ($decision, $text, $language, $by): array {
            $held = Lifecycle::hold($decision);

            if (! in_array($held->state, [StrategyDecision::CLOSED, StrategyDecision::OUTCOME_MEASURED, StrategyDecision::REJECTED], true)) {
                return [null, ['not_in_this_state']];
            }

            $its = StrategyLesson::query()->whateverItNeeds()->where('decision_id', $held->id)->where('text', $text)->first();

            if ($its === null) {
                $its = StrategyLesson::query()->create([
                    'legal_entity_id' => $held->legal_entity_id, 'decision_id' => $held->id, 'kind' => $held->kind, 'text' => $text, 'language' => $language, 'written_by' => $by->id, 'needs' => $held->needs ?? [],
                ]);
                $this->audit->log('strategy.board.lesson_written', $its, [], ['decision' => (int) $held->id], actor: $by);
            }

            return [$its, []];
        });
    }

    /** @param  string  $to  approved or retired */
    public function review(StrategyLesson $lesson, string $to, ?string $note, User $by): array
    {
        return DB::transaction(function () use ($lesson, $to, $note, $by): array {
            $held = StrategyLesson::query()->whateverItNeeds()->lockForUpdate()->findOrFail($lesson->id);

            if ($held->state === StrategyLesson::RETIRED || $held->state === $to) {
                return $held->state === $to ? [] : ['not_in_this_state'];
            }

            $before = $held->state;
            $held->forceFill(['state' => $to, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note])->save();
            $this->audit->log('strategy.board.lesson_reviewed', $held, ['state' => ['from' => $before, 'to' => $to]], [], actor: $by);
            $lesson->setRawAttributes($held->getAttributes(), true);

            return [];
        });
    }
}
