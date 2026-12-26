<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Contracts\Gates;
use App\Domain\Workforce\Contracts\ReviewDesk;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\Checked;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The only writer of results. A result is made once and never rewritten; after it was made it is checked, looked at
 * by whoever has to, and then it counts, goes back or is refused. Work is completed by the number of the last one
 * that counts for the aim it has now, and by nothing else.
 */
final readonly class Results implements Deliverables
{
    public const NOTHING_CAME_OUT = 'nothing_came_out';

    public const LOOKED_AT = 'somebody_looks_at_it';

    public const TOO_LATE = 'came_too_late';

    public function __construct(private Gates $gates, private ReviewDesk $reviews, private OfficeEvents $events, private OfficeContext $offices) {}

    /**
     * Results of skills or of other work, joined by somebody else than a run.
     *
     * @param  list<SkillResult>  $results
     * @return array{0: int|null, 1: list<string>}
     */
    public function make(WorkforceOrder $order, array $results): array
    {
        $parts = [];

        foreach (array_values($results) as $at => $one) {
            $title = Fields::words('steps.part', 'part');
            $parts[] = new Part('part_'.($at + 1), ['en' => $title['en'].' '.($at + 1), 'ar' => $title['ar'].' '.($at + 1)], null, null, $one);
        }

        [$made, $problems] = $this->keep($order, PutsTogether::of(self::asked($order, null), $parts));

        return [$made === null ? null : (int) $made->id, $problems];
    }

    /**
     * The same for whoever put the result together already.
     *
     * @param  string  $review  the least that has to look at it, of `SkillDefinition::REVIEWS`
     * @return array{0: WorkforceDeliverable|null, 1: list<string>}
     */
    public function keep(WorkforceOrder $order, WorkResult $result, ?WorkforceRun $run = null, string $review = 'checks', ?string $keptBack = null): array
    {
        if (! $result->saysSomething() && array_filter($result->parts, static fn (array $one): bool => $one['state'] === SkillResult::NOTHING_FOUND) === []) {
            return [null, [self::NOTHING_CAME_OUT]];
        }

        return DB::transaction(function () use ($order, $result, $run, $review, $keptBack): array {
            OrderBoard::holdTheWorkOf($order->office_id);
            $all = WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $order->id);

            // A run hands over once, also when it was taken up in between.
            if ($run !== null && ($there = $all->clone()->where('run_id', $run->id)->first()) !== null) {
                return [$there, []];
            }

            $content = $result->toArray();
            $made = WorkforceDeliverable::query()->create([
                'office_id' => $order->office_id, 'order_id' => $order->id, 'run_id' => $run?->id, 'number' => (int) $all->clone()->max('number') + 1, 'form' => $result->asked['form'], 'content' => $content, 'digest' => $result->digest(),
                'state' => $keptBack === null ? WorkforceDeliverable::MADE : WorkforceDeliverable::KEPT_BACK, 'why' => $keptBack, 'plan_version' => $run->plan_version ?? $order->plan_version, 'input_digest' => $run->input_digest ?? $order->input_digest,
                'needs' => array_values(array_unique([...$result->restsOn, ...$order->needs])), 'deployment_id' => $run->deployment_id ?? $order->deployment_id, 'version_id' => $run === null ? $order->version_id : $run->version_id,
                'review' => self::stricter($review, match (true) {
                    $order->risk === 'sensitive', $order->reviewer_user_id !== null, $order->reviewer_deployment_id !== null => 'person',
                    default => 'none',
                }), 'model' => $result->words['model'] ?? null,
            ]);
            $this->events->tell(WorkforceOffice::query()->findOrFail($order->office_id), new OfficeEvent(
                EventType::DeliverableMade, $made->deployment === null ? Actor::platform() : Actor::employee($made->deployment), deployment: $made->deployment_id, order: (int) $order->id, run: $run?->id, department: $order->department_id,
                facts: ['deliverable' => (int) $made->id, 'kind' => $made->form, 'number' => $made->number],
            ));

            return [$made, []];
        });
    }

    /**
     * Have it checked, and looked at where that is asked for. What comes back says where the work goes by it; whoever
     * called moves it there: {@see RunCarrier} its run, and {@see handOver()} for everybody else.
     *
     * @param  (Closure(Closure(): RunEnd): RunEnd)|null  $write  writes only while whoever asks still holds the work: checks may take longer than that
     */
    public function check(WorkforceDeliverable $made, ActingFor $by, ?Closure $write = null): RunEnd
    {
        // Asked again after a worker stopped in between: what was said about it holds, and nobody is asked twice.
        $said = match ($made->state) {
            WorkforceDeliverable::PASSED => RunEnd::completed((int) $made->id),
            WorkforceDeliverable::IN_REVIEW => RunEnd::inReview($made->why === null ? self::LOOKED_AT : 'looked_at_with_a_fault'),
            default => null,
        };

        if ($said !== null) {
            return $said;
        }

        $checked = $this->gates->after((int) $made->id);
        $write ??= static fn (Closure $do): RunEnd => DB::transaction(static function () use ($do, $made): RunEnd {
            OrderBoard::holdTheWorkOf($made->office_id);

            return $do();
        });

        return $write(fn (): RunEnd => $made->refresh()->state === WorkforceDeliverable::KEPT_BACK ? RunEnd::stopped(self::TOO_LATE) : $this->saidOf($made, $checked, $by));
    }

    private function saidOf(WorkforceDeliverable $made, Checked $checked, ActingFor $by): RunEnd
    {
        $review = self::stricter($checked->review, $made->review);
        $made->fill(['checks' => $checked->checks, 'checked_at' => now(), 'review' => $review])->save();

        foreach ($checked->checks as $one) {
            $one['passed'] || $this->tellOfAFault($made, $one);
        }

        if ($checked->passed && ! in_array($review, ['person', 'qualified'], true)) {
            $made->fill(['state' => WorkforceDeliverable::PASSED, 'settled_at' => now()])->save();

            return RunEnd::completed((int) $made->id);
        }

        $fault = array_find($checked->checks, static fn (array $one): bool => ! $one['passed']);

        // A fault that a second go may mend is worked over first. The same fault once more is for a person.
        if (! $checked->passed && ! in_array($checked->review, ['person', 'qualified'], true) && $this->mayBeWorkedOver($made)) {
            $made->fill(['state' => WorkforceDeliverable::SENT_BACK, 'why' => self::key($fault['why'] ?? $fault['key'] ?? 'it_did_not_pass')])->save();

            return RunEnd::again('it_did_not_pass', now()->addSeconds(5));
        }

        return $this->askSomebody($made, $by, $checked->passed ? null : 'it_did_not_pass', $checked->passed ? self::LOOKED_AT : 'looked_at_with_a_fault');
    }

    private function askSomebody(WorkforceDeliverable $made, ActingFor $by, ?string $fault, string $why): RunEnd
    {
        [$asked, $problems] = $this->reviews->ask((int) $made->id, $by, $made->review === 'qualified' ? 'qualified' : 'person');

        if ($asked === null) {
            // It stands there as made and counts for nothing until somebody can be asked.
            $made->fill(['state' => WorkforceDeliverable::MADE, 'settled_at' => null])->save();

            return RunEnd::blocked(self::key($problems[0] ?? 'nobody_can_look_at_it'));
        }

        $made->fill(['state' => WorkforceDeliverable::IN_REVIEW, 'review_id' => $asked, 'why' => $fault, 'settled_at' => null])->save();

        return RunEnd::inReview($why);
    }

    /**
     * Its work was to be completed and the board had it wait for a person instead: how it ends then. What came after
     * an emergency stop counts once somebody has looked at it. What only has to happen outside has passed.
     */
    public function waitsForAPerson(WorkforceOrder $order, int $deliverable, ActingFor $by): RunEnd
    {
        return $order->stage_reason !== OrderBoard::AFTER_A_STOP ? RunEnd::inReview((string) $order->stage_reason)
            : $this->askSomebody(WorkforceDeliverable::query()->whateverItNeeds()->findOrFail($deliverable), $by, null, OrderBoard::AFTER_A_STOP);
    }

    /** What its run made is settled with the run. This is for what waits for somebody's look, or was made by hand. */
    public function calledOff(WorkforceOrder $order): void
    {
        self::keepBack('order_id', (int) $order->id, [WorkforceDeliverable::MADE, WorkforceDeliverable::IN_REVIEW], $order->stage === Stage::Cancelled ? self::TOO_LATE : 'the_aim_is_another_by_now');
    }

    /**
     * What a run or a piece of work made is there to be read, and counts for nothing.
     *
     * @param  list<string>  $where  the states it is taken out of
     */
    public static function keepBack(string $of, int $id, array $where = [WorkforceDeliverable::MADE, WorkforceDeliverable::PASSED, WorkforceDeliverable::IN_REVIEW], string $why = self::TOO_LATE): void
    {
        $these = WorkforceDeliverable::query()->whateverItNeeds()->where($of, $id)->whereIn('state', $where)->pluck('id')->all();
        WorkforceDeliverable::query()->whateverItNeeds()->whereKey($these)->update(['state' => WorkforceDeliverable::KEPT_BACK, 'why' => $why, 'updated_at' => now()]);
        // Nobody reads it any more to say whether it may count.
        app(ReviewDesk::class)->withdraw($these);
    }

    /**
     * Check a result that no run made, and move its work by that.
     *
     * @return list<string> what stood in the way of moving it
     */
    public function handOver(WorkforceOrder $order, int $deliverable, ActingFor $by): array
    {
        $made = WorkforceDeliverable::query()->where('order_id', $order->id)->findOrFail($deliverable);
        $end = $this->check($made, $by);
        // The running of the work says it, and not whoever carries it: it follows from the checks by a rule.
        $actor = in_array($end->to, [Stage::Completed, Stage::InReview, Stage::Blocked], true) ? $by->actor() : Actor::platform();

        if ($end->to === null) {
            return [];
        }

        return DB::transaction(function () use ($order, $end, $actor, $made, $by): array {
            $problems = app(OrderBoard::class)->move($order, $end->to, $actor, $end->why, $end->facts);

            if ($problems === [] && $end->to === Stage::Completed && $order->refresh()->stage === Stage::InReview) {
                $end = $this->waitsForAPerson($order, (int) $made->id, $by);

                return $end->to === Stage::Blocked ? app(OrderBoard::class)->move($order, Stage::Blocked, $actor, $end->why) : [];
            }

            return $problems;
        });
    }

    /**
     * What came of a review. Called by the piece that keeps reviews, in the office, after it asked who may decide.
     *
     * @param  string  $verdict  `passed`, `sent_back` or `refused`
     * @return list<string> what stood in the way, empty when it happened
     */
    public function settle(int $deliverable, string $verdict, ActingFor $by, ?string $note = null): array
    {
        // Both or neither: a result that counts for work that could not be completed would be a claim.
        DB::beginTransaction();

        try {
            $problems = $this->settled($deliverable, $verdict, $by, $note);
        } catch (Throwable $failed) {
            DB::rollBack();

            throw $failed;
        }

        $problems === [] ? DB::commit() : DB::rollBack();

        return $problems;
    }

    /** @return list<string> */
    private function settled(int $deliverable, string $verdict, ActingFor $by, ?string $note): array
    {
        OrderBoard::holdTheWorkOf((int) $by->office->id);
        $made = WorkforceDeliverable::query()->whateverItNeeds()->where('office_id', $by->office->id)->lockForUpdate()->find($deliverable);
        $order = $made === null ? null : WorkforceOrder::query()->whateverItNeeds()->find($made->order_id);
        $problems = array_keys(array_filter([
            'result_not_found' => $made === null || $order === null,
            'verdict_not_known' => ! in_array($verdict, [WorkforceDeliverable::PASSED, WorkforceDeliverable::SENT_BACK, WorkforceDeliverable::REFUSED], true),
            // Of what was made for another aim that is the reason, and it says more than that nobody waits.
            'nobody_waits_for_a_review' => $made !== null && $made->state !== WorkforceDeliverable::IN_REVIEW && $made->plan_version === $order?->plan_version,
            'the_aim_is_another_by_now' => $made !== null && $order !== null && $made->plan_version !== $order->plan_version,
            'ones_own_work' => $made !== null && $by->deployment !== null && (int) $by->deployment->id === $made->deployment_id,
            'say_why' => $verdict !== WorkforceDeliverable::PASSED && trim((string) $note) === '',
        ]));

        if ($problems !== []) {
            return $problems;
        }

        $made->fill([
            'state' => $verdict, 'why' => $verdict === WorkforceDeliverable::PASSED ? null : 'by_a_review', 'note' => trim((string) $note) === '' ? null : mb_substr(trim((string) $note), 0, 4000), 'settled_at' => now(),
            'settled_by_user_id' => $by->isAnEmployee() ? null : $by->user->id, 'settled_by_deployment_id' => $by->deployment?->id,
        ])->save();

        $board = app(OrderBoard::class);
        $again = $order->attempts < (int) ($order->limits['attempts'] ?? config('premier.workforce.ceilings.attempts'));

        return match (true) {
            // Somebody took the work elsewhere meanwhile, or whoever has it now made another. The verdict stands with the
            // result it was given to, and says nothing of the one that waits beside it.
            $order->stage !== Stage::InReview || WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $order->id)->where('number', '>', $made->number)->where('state', '<>', WorkforceDeliverable::KEPT_BACK)->exists() => [],
            $verdict === WorkforceDeliverable::PASSED => $board->move($order, Stage::Completed, $by, null, ['deliverable' => (int) $made->id]),
            $verdict === WorkforceDeliverable::SENT_BACK && $again => $board->move($order, Stage::Queued, Actor::platform(), 'sent_back_by_a_review'),
            default => $board->move($order, Stage::Failed, Actor::platform(), $verdict === WorkforceDeliverable::REFUSED ? 'refused_by_a_review' : 'sent_back_too_often', ['note' => $note]),
        };
    }

    public function passed(WorkforceOrder $order): ?int
    {
        return $this->offices->upkeep(static function () use ($order): ?int {
            $last = self::last([(int) $order->id])[(int) $order->id];

            return $last?->state === WorkforceDeliverable::PASSED && $last->plan_version === $order->plan_version ? (int) $last->id : null;
        }, WorkforceOffice::asItIs((int) $order->office_id) ?? throw (new ModelNotFoundException)->setModel(WorkforceOffice::class, [$order->office_id]));
    }

    /**
     * Asks of all of this work at once what {@see passed()} asks of each piece afterwards.
     *
     * @param  iterable<WorkforceOrder>  $orders
     */
    public function ahead(iterable $orders, WorkforceOffice $office): void
    {
        ReadOnce::isGoingOn() && $this->offices->upkeep(static fn (): array => self::last(array_map(static fn (WorkforceOrder $one): int => (int) $one->id, array_values([...$orders]))), $office);
    }

    /**
     * @param  list<int>  $orders
     * @return array<int, WorkforceDeliverable|null> the last result of each, those that were kept back aside
     */
    private static function last(array $orders): array
    {
        return ReadOnce::among('last result of ', $orders, static fn (array $of): array => WorkforceDeliverable::query()->whateverItNeeds()->whereIn('order_id', $of)->where('state', '<>', WorkforceDeliverable::KEPT_BACK)
            ->selectRaw('distinct on (order_id) *')->orderBy('order_id')->orderByDesc('number')->get()->keyBy('order_id')->all());
    }

    /** @return array<string, mixed> the head of a result: what was asked for, as it stood when it was begun */
    public static function asked(WorkforceOrder $order, ?Method $method): array
    {
        $input = array_diff_key($order->input, array_flip(['method', 'period', 'companies']));
        $period = $order->input['period'] ?? [];

        return [
            'title' => $order->task()->withoutGlobalScopes()->value('title'), 'purpose' => $order->purpose, 'result' => $order->expects['result'] ?? null, 'form' => $order->expects['form'] ?? $method->form ?? 'answer', 'plan' => $order->plan_version,
            'method' => $method === null ? null : ['key' => $method->key, 'version' => $method->version, 'name' => $method->names['en'], 'name_ar' => $method->names['ar']],
            // By its days where they are known: read later, `last month` would be another one.
            'period' => $period === [] ? null : (isset($period['from'], $period['to']) ? ['from' => $period['from'], 'to' => $period['to']] : $period), 'companies' => array_map(intval(...), $order->input['companies'] ?? []), 'input' => $input,
        ];
    }

    /** The stricter of two words on who has to look. */
    public static function stricter(string $one, string $other): string
    {
        return array_search($one, SkillDefinition::REVIEWS, true) >= array_search($other, SkillDefinition::REVIEWS, true) ? $one : $other;
    }

    /** A reason as the board keeps it: one key without what it was about. */
    public static function key(string $why): string
    {
        $key = substr((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower(explode(':', $why)[0])), 0, 80);

        return preg_match('/^[a-z][a-z0-9_]+$/D', $key) === 1 ? $key : 'for_another_reason';
    }

    private function mayBeWorkedOver(WorkforceDeliverable $made): bool
    {
        $order = WorkforceOrder::query()->whateverItNeeds()->findOrFail($made->order_id);
        $before = WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $order->id)->where('plan_version', $made->plan_version)->where('state', WorkforceDeliverable::SENT_BACK)->whereNull('settled_at')->count();

        return $before < (int) config('premier.workforce.runs.rework') && $order->attempts < (int) ($order->limits['attempts'] ?? config('premier.workforce.ceilings.attempts'));
    }

    /** @param  array{key: string, passed: bool, why: string|null}  $one */
    private function tellOfAFault(WorkforceDeliverable $made, array $one): void
    {
        DB::transaction(function () use ($made, $one): void {
            OrderBoard::holdTheWorkOf($made->office_id);
            $this->events->tell(WorkforceOffice::query()->findOrFail($made->office_id), new OfficeEvent(
                EventType::CheckFailed, Actor::platform(), deployment: $made->deployment_id, order: $made->order_id, run: $made->run_id, facts: ['deliverable' => (int) $made->id, 'check' => self::key($one['key']), 'why' => self::key($one['why'] ?? 'it_did_not_pass')],
            ));
        });
    }
}
