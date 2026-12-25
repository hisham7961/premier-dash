<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Governance\AtTheGate;
use App\Domain\Workforce\Knowledge\CommonKnowledge;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyOutcome;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceLesson;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Brick\Math\BigDecimal;
use Closure;

/**
 * What an office learns from what came of its work. What was recommended, assumed and forecast stands as it was then;
 * what was decided and what came is put beside it later, and somebody says how sure it is that the one came of the
 * other. It is a lesson once an approval adopted it, in this office alone. Nothing is learned without a person.
 */
final readonly class LessonDesk
{
    public const UNITS = ['money', 'count', 'percent', 'days', 'other'];

    public function __construct(private Shelf $shelf, private AtTheGate $gate, private CommonKnowledge $common) {}

    /**
     * @param  array<string, mixed>  $says
     * @return array{0: WorkforceLesson|null, 1: list<string>}
     */
    public function write(WorkforceOffice $office, array $says, User $by): array
    {
        [$content, $problems] = $this->content($office, $says);
        $this->shelf->may($by, $office, Permissions::WORKFORCE_KNOWLEDGE) || $problems = ['not_permitted'];

        return $problems !== [] ? [null, $problems] : [$this->shelf->make($office, $by, 'workforce.lesson.written', static fn (): WorkforceLesson => WorkforceLesson::query()->create([...$content, 'office_id' => $office->id, 'made_by' => $by->id])), []];
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    public function change(WorkforceLesson $one, array $says, int $seen, User $by): array
    {
        return $this->on($one, $seen, $by, 'workforce.lesson.changed', function (WorkforceLesson $row) use ($says, $by): array {
            if (! in_array($row->state, [WorkforceLesson::DRAFT, WorkforceLesson::REVIEWED], true)) {
                return ['state_moved'];
            }

            [$content, $problems] = $this->content(WorkforceOffice::query()->findOrFail($row->office_id), $says);
            // Other words have to be looked at anew.
            $problems === [] && $row->fill([...$content, 'state' => WorkforceLesson::DRAFT, 'made_by' => $by->id, 'reviewed_by' => null, 'reviewed_at' => null]);

            return $problems;
        });
    }

    /**
     * Somebody says how sure it is that it came of what was recommended, and what would be better.
     *
     * @return list<string>
     */
    public function review(WorkforceLesson $one, string $cause, ?string $note, string $better, int $seen, User $by): array
    {
        return $this->on($one, $seen, $by, 'workforce.lesson.reviewed', static function (WorkforceLesson $row) use ($cause, $note, $better, $by): array {
            if (! in_array($row->state, [WorkforceLesson::DRAFT, WorkforceLesson::REVIEWED], true)) {
                return ['state_moved'];
            }

            // What nobody looked at yet proves nothing, and saying that it does would be an invention.
            if ($cause === 'sure' && $row->observed === null && ($row->source['said'] ?? null) === null) {
                return ['nothing_was_observed_yet'];
            }

            $row->fill(['state' => WorkforceLesson::REVIEWED, 'cause' => $cause, 'cause_note' => $note, 'better' => $better, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);

            return [];
        });
    }

    /**
     * Asks somebody else to adopt it.
     *
     * @return list<string>
     */
    public function propose(WorkforceLesson $one, ?string $note, int $seen, User $by): array
    {
        return $this->on($one, $seen, $by, 'workforce.lesson.proposed', function (WorkforceLesson $row) use ($note, $by): array {
            if ($row->state !== WorkforceLesson::REVIEWED) {
                return ['review_it_first'];
            }

            $office = WorkforceOffice::query()->findOrFail($row->office_id);
            [$asked, $problems] = $this->gate->ask($office, ApprovalOperation::WORKFORCE_LESSON_ADOPT, $row, self::digest($row), self::payload($row), $by, $note, ['deployment' => $row->deployment_id, 'order' => $row->order_id]);

            if ($asked !== null) {
                $row->fill(['state' => WorkforceLesson::PROPOSED, 'approval_id' => $asked->id]);
            }

            return $problems;
        });
    }

    /** @return list<string> */
    public function end(WorkforceLesson $one, string $why, int $seen, User $by): array
    {
        return $this->on($one, $seen, $by, 'workforce.lesson.ended', function (WorkforceLesson $row) use ($why, $by): array {
            if (in_array($row->state, [WorkforceLesson::ENDED, WorkforceLesson::REFUSED], true)) {
                return ['state_moved'];
            }

            $row->fill(['state' => WorkforceLesson::ENDED, 'settled_by' => $by->id, 'settled_at' => now(), 'settled_note' => $why]);
            $this->gate->drop(ApprovalOperation::WORKFORCE_LESSON_ADOPT, $row, $by);

            return [];
        });
    }

    /**
     * Offers what is general in it to every office, in words somebody wrote for that. It goes no further than any
     * other proposal there: another person reads it first, and one that names a company, a brand or a person is refused.
     *
     * @param  array{title_en: string, title_ar: string, text_en: string, text_ar: string}  $words
     * @return array{0: int|null, 1: list<string>}
     */
    public function offerToAll(WorkforceLesson $one, array $words, User $by): array
    {
        if ($one->state !== WorkforceLesson::ADOPTED) {
            return [null, ['adopt_it_first']];
        }

        [$offered, $problems] = $this->common->propose([...$words, 'kind' => 'lesson', 'source_name' => 'Premier Dash', 'as_of' => now()->toDateString()], $by);

        return [$offered === null ? null : (int) $offered->id, $problems];
    }

    /** What came less what was forecast, where both are known. */
    public static function difference(WorkforceLesson $one): ?string
    {
        return $one->observed === null || $one->forecast === null ? null : (string) BigDecimal::of($one->observed)->minus($one->forecast);
    }

    /** @return array<string, mixed> what is agreed to, whole */
    public static function payload(WorkforceLesson $one): array
    {
        return [
            'lesson' => (int) $one->id, 'title' => $one->title, 'purpose' => $one->better, 'recommended' => $one->recommended, 'assumed' => $one->assumed, 'decided' => $one->decided, 'measure' => $one->measure, 'unit' => $one->unit,
            'forecast' => $one->forecast, 'observed' => $one->observed, 'cause' => $one->cause, 'deployment' => $one->deployment_id,
        ];
    }

    public static function digest(WorkforceLesson $one): string
    {
        return substr(hash('sha256', (string) json_encode(self::payload($one))), 0, 16);
    }

    /**
     * @param  Closure(WorkforceLesson): list<string>  $do
     * @return list<string>
     */
    private function on(WorkforceLesson $one, int $seen, User $by, string $act, Closure $do): array
    {
        return $this->shelf->change($one, $seen, $by, $act, $do, Permissions::WORKFORCE_KNOWLEDGE);
    }

    /**
     * @param  array<string, mixed>  $says
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function content(WorkforceOffice $office, array $says): array
    {
        $order = isset($says['order_id']) ? WorkforceOrder::query()->find($says['order_id']) : null;
        $result = $order === null ? null : WorkforceDeliverable::query()->where('order_id', $order->id)->when(isset($says['deliverable_id']), static fn ($q) => $q->whereKey($says['deliverable_id']))->orderByDesc('number')->first();
        $decision = isset($says['decision_id']) ? StrategyDecision::query()->whereIn('legal_entity_id', $office->companyIds())->find($says['decision_id']) : null;
        $figures = array_filter([$says['before'] ?? null, $says['forecast'] ?? null, $says['observed'] ?? null], static fn (mixed $one): bool => $one !== null);
        $problems = array_keys(array_filter([
            'work_not_here' => isset($says['order_id']) && $order === null,
            'result_not_here' => isset($says['deliverable_id']) && $result === null,
            'decision_not_here' => isset($says['decision_id']) && $decision === null,
            'a_figure_needs_its_measure' => $figures !== [] && (($says['measure'] ?? null) === null || ($says['unit'] ?? null) === null),
            'say_when_it_was_seen' => isset($says['observed']) && ! isset($says['observed_on']),
        ]));

        if ($problems !== []) {
            return [[], $problems];
        }

        $content = [
            'order_id' => $order?->id, 'deliverable_id' => $result?->id, 'deployment_id' => $result->deployment_id ?? $order?->deployment_id, 'department_id' => $order?->department_id, 'decision_id' => $decision?->id,
            'title' => trim($says['title']), 'language' => $says['language'], 'recommended' => trim($says['recommended']), 'assumed' => array_values($says['assumed'] ?? []), 'measure' => $says['measure'] ?? null, 'unit' => $says['unit'] ?? null,
            'before' => $says['before'] ?? null, 'forecast' => $says['forecast'] ?? null, 'decided' => $says['decided'] ?? null, 'decided_on' => $says['decided_on'] ?? null, 'observed' => $says['observed'] ?? null, 'observed_on' => $says['observed_on'] ?? null,
            'source' => ['kind' => $says['observed'] ?? null ? 'person' : null, 'said' => $says['came_of_it'] ?? null],
            'needs' => array_values(array_unique([...($result->needs ?? []), ...($decision->needs ?? []), ...($decision === null ? [] : [Permissions::STRATEGY_VIEW])])),
        ];

        return [$decision === null ? $content : self::asTheBoardMeasuredIt($content, $decision), []];
    }

    /**
     * What a decision of the board says of itself is read there and not typed again: what was chosen, what was
     * expected of it, and what its figure came to.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private static function asTheBoardMeasuredIt(array $content, StrategyDecision $decision): array
    {
        $version = StrategyDecisionVersion::query()->where('decision_id', $decision->id)->whereNotNull('decided_at')->orderByDesc('version')->first();
        $outcome = StrategyOutcome::query()->where('decision_id', $decision->id)->orderByDesc('id')->first();

        if ($version !== null) {
            $content['decided'] ??= $version->because;
            $content['decided_on'] ??= $version->decided_at?->toDateString();
        }

        return $outcome === null ? $content : [
            ...$content, 'measure' => (string) ($outcome->measure['name'] ?? $outcome->measure['metric'] ?? 'measure'), 'unit' => (string) ($outcome->measure['currency'] ?? $outcome->measure['unit'] ?? 'other'), 'before' => $outcome->before['value'] ?? null, 'forecast' => $outcome->expected,
            'observed' => $outcome->after['value'] ?? null, 'observed_on' => $outcome->days_to instanceof \DateTimeInterface ? $outcome->days_to->format('Y-m-d') : (string) $outcome->getRawOriginal('days_to'),
            'source' => ['kind' => 'strategy_outcome', 'id' => (int) $outcome->id, 'said' => $content['source']['said'] ?? null], 'needs' => array_values(array_unique([...$content['needs'], ...$outcome->needs])),
        ];
    }
}
