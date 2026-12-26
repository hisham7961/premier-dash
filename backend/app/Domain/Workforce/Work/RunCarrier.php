<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Ports\StateOfTheBooks;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Gates;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Contracts\Projects;
use App\Domain\Workforce\Contracts\PurseOfARun;
use App\Domain\Workforce\Contracts\PursesOfRuns;
use App\Domain\Workforce\Contracts\Recall;
use App\Domain\Workforce\Contracts\Recovery;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Costs\WhyNot;
use App\Domain\Workforce\Governance\WorkRequests;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\RecallLimits;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\HeldMeanwhile;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillDesk as Skills;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use App\Models\WorkforceRunStep;
use Closure;
use Throwable;

/**
 * Carries one run from where it stands to its end, for as long as it holds the lease.
 *
 * Before each step everything is asked that may have changed since the one before: whether somebody told it to stop,
 * for whom it works and whether they still may, whether something is held, how much is left. Each step is written
 * before it begins and when it ends, so whoever takes the run up after a crash goes on behind the last one that
 * ended. Nothing here knows a figure: what a step gives comes from {@see SkillDesk}, and whether it counts from
 * {@see Results}.
 */
final readonly class RunCarrier
{
    /** So often the same question is asked of the same aim. */
    private const MOST_QUESTIONS = 3;

    /** What a finished result was made of is another by now. */
    private const MOVED_ON = 'what_it_rests_on_changed';

    public function __construct(
        private RunBook $book,
        private OrderBoard $board,
        private OrderStanding $standing,
        private OfficeContext $offices,
        private Fields $fields,
        private Methods $methods,
        private Results $results,
        private WordsForAResult $words,
        private SkillCatalogue $catalogue,
        private SkillDesk $skills,
        private StateOfTheBooks $books,
        private OfficeClock $clock,
    ) {}

    /**
     * Whatever goes wrong inside a step comes out of here, and the run stands as it stood: {@see wentWrong()}.
     *
     * @throws Throwable
     */
    public function carry(int $run, string $lease): void
    {
        [$run, $order, $office] = $this->offices->upkeep(static function () use ($run, $lease): array {
            $run = WorkforceRun::query()->with(['deployment.version', 'version'])->where('lease', $lease)->find($run);

            return $run === null ? [null, null, null] : [$run, WorkforceOrder::query()->with(['deployment.version', 'version', 'behalf'])->findOrFail($run->order_id), WorkforceOffice::query()->findOrFail($run->office_id)];
        });

        if ($run === null) {
            return;
        }

        $purse = null;

        try {
            $end = $this->mayBegin($run, $order, $office);

            if ($end !== null) {
                $this->offices->upkeep(fn () => $this->finish($run, $order, $end, null), $office);

                return;
            }

            $this->offices->within((int) $office->id, (int) $order->on_behalf_of, function (WorkforceOffice $office, User $for) use ($run, $order, &$purse): void {
                $acting = $this->actingFor($order, $office, $for);
                $purse = app(PursesOfRuns::class)->ofRun((int) $run->id, $acting, Amounts::nothing());
                $pulse = new RunPulse((int) $run->id, (string) $run->lease, $this->secondsLeft($run, $order), $run->seconds);
                $end = $this->steps($run, $order, $acting, $purse, $pulse);
                $this->finish($run, $order, $end, $purse);
            });
        } catch (OfficeIsClosed $closed) {
            $why = $this->offices->upkeep(fn (): ?string => $this->standing->whyNot($order, $office), $office) ?? Results::key($closed->why);
            $this->offices->upkeep(fn () => $this->finish($run, $order, OrderStanding::waits($why) ? $this->rests($why) : RunEnd::blocked($why), $purse), $office);
        } finally {
            $purse?->close();
        }
    }

    /** What is done after a step broke: tried again where that may help and an attempt is left, and otherwise with a person. */
    public function wentWrong(int $run, string $lease, string $why = 'went_wrong'): void
    {
        $this->offices->upkeep(function () use ($run, $lease, $why): void {
            $run = WorkforceRun::query()->where('lease', $lease)->find($run);
            $order = $run === null ? null : WorkforceOrder::query()->with(['deployment.version', 'behalf'])->find($run->order_id);

            if ($order !== null) {
                try {
                    $end = $this->afterAFault($order, $why);
                    // Before its first step it is not running yet, and has spent no attempt.
                    $this->finish($run, $order, $order->stage === Stage::Queued ? RunEnd::restsUntil(now()->addMinutes(5), $why) : $end, null);
                } catch (LeaseIsGone) {
                }
            }
        });
    }

    /** What is asked before anything is read, in no office yet. */
    private function mayBegin(WorkforceRun $run, WorkforceOrder $order, WorkforceOffice $office): ?RunEnd
    {
        return $this->offices->upkeep(function () use ($run, $order, $office): ?RunEnd {
            if ($run->state === WorkforceRun::STOPPING) {
                return RunEnd::stopped((string) $run->stop_why);
            }

            if ($order->stage === Stage::Waiting) {
                return $this->rests((string) $order->stage_reason);
            }

            // It was finished, called off or given to somebody else while nobody was at work on it.
            if (! in_array($order->stage, [Stage::Queued, Stage::Running], true) || $order->deployment_id !== $run->deployment_id || $order->deployment_id === null) {
                return RunEnd::stopped('the_work_went_on_without_it');
            }

            if (($why = $this->standing->whyNot($order, $office)) !== null) {
                return OrderStanding::waits($why) ? $this->rests($why) : RunEnd::blocked($why);
            }

            if (app(Holds::class)->on($this->actingFor($order, $office)) !== null) {
                return $this->rests('held');
            }

            if ($run->taken_up > (int) config('premier.workforce.ceilings.attempts')) {
                return RunEnd::failed('the_worker_stopped_too_often');
            }

            if ($order->stage === Stage::Queued) {
                $problems = $this->book->write($run, function (WorkforceRun $run) use ($order, $office): array {
                    $goesOn = $run->began_at !== null;
                    // The attempts are for faults. Whoever only waited for a word goes on with the same one.
                    $problems = $this->board->move($order, Stage::Running, $this->actingFor($order, $office), null, ['goes_on' => $goesOn || self::onlyWaited($this->runBefore($run))]);

                    if ($problems === []) {
                        $run->fill(['began_at' => $run->began_at ?? now(), 'attempt' => $order->attempts, 'version_id' => $order->version_id, 'plan_version' => $order->plan_version, 'input_digest' => $order->input_digest, 'why' => null])->save();
                        $goesOn || $this->book->tellThatItBegan($run, $order);
                    }

                    return $problems;
                });

                if ($problems !== []) {
                    // Held or put to rest in the moment before it began: it lies by like whatever was held earlier.
                    if (OrderStanding::waits($problems[0])) {
                        return $this->rests($problems[0]);
                    }

                    return $problems[0] === 'no_attempt_is_left' ? RunEnd::failed($problems[0]) : RunEnd::blocked(Results::key($problems[0]));
                }

                $order->load(['deployment.version', 'version']);
            }

            return null;
        }, $office);
    }

    private function steps(WorkforceRun $run, WorkforceOrder $order, ActingFor $acting, PurseOfARun $purse, RunPulse $pulse): RunEnd
    {
        $said = $run->said + Questions::answered($order, $this->runBefore($run));

        if ($said !== $run->said) {
            $this->book->write($run, static fn (WorkforceRun $run): bool => $run->fill(['said' => (object) $said])->save());
        }

        [$method, $end] = $this->prepare($run, $order, $acting, $said, $pulse);

        if ($method === null) {
            return $end;
        }

        // Once each time it is carried: the books of a busy day would otherwise be read for ever.
        $isLookedAt = false;

        while (true) {
            foreach ($run->steps()->get() as $step) {
                if (in_array($step->state, WorkforceRunStep::BEHIND, true)) {
                    continue;
                }

                if (($end = $this->checkpoint($run, $order, $acting, $purse, $pulse)) !== null) {
                    return $end;
                }

                // The person, their rights and the employee as they are now, and no longer as the run found them.
                $order->load(['deployment.version']);
                $acting = $this->actingFor($order, $acting->office, $this->offices->within((int) $acting->office->id, (int) $order->on_behalf_of, static fn (WorkforceOffice $office, User $for): User => $for));

                // What was cut off while it was leaving something behind is not made a second time by itself.
                if ($step->state === WorkforceRunStep::RUNNING && $step->kind === 'skill' && $this->leavesSomething($step)) {
                    $this->book->ends($run, $step, WorkforceRunStep::UNCLEAR, 'cut_off_in_the_middle');

                    return RunEnd::blocked('cut_off_in_the_middle');
                }

                // Everything it rests on is looked at once more before it is put together, and before what was put
                // together is checked where it lay by in between.
                if (! $isLookedAt && in_array($step->kind, ['result', 'check'], true)) {
                    $isLookedAt = true;
                    $moved = $this->whatMoved($run, $order, $method, $said, $acting);

                    if ($moved !== [] && $step->kind === 'check') {
                        return $this->againWithWhatIsNow($run);
                    }

                    if ($moved !== []) {
                        array_walk($moved, fn (WorkforceRunStep $one) => $this->book->takesBack($run, $one));

                        continue 2;
                    }
                }

                // As the employee, so that whatever a step pays for stands with the work it was paid for.
                $end = $this->offices->as($acting, fn (): ?RunEnd => match ($step->kind) {
                    'recall' => $this->recall($run, $step, $order, $acting),
                    'gather' => $this->gather($run, $step, $order),
                    'skill' => $this->skill($run, $step, $order, $method, $acting, $purse, $pulse, $said),
                    // As the employee whose work it is, so that the model is paid from what they, their department and this work may spend.
                    'words' => $this->offices->as($acting, fn (): ?RunEnd => $this->putIntoWords($run, $step, $order, $method, $acting, $purse, $pulse)),
                    'result' => $this->putTogether($run, $step, $order, $method),
                    'check' => $this->check($run, $step, $order, $acting, $purse, $pulse),
                });

                if ($end !== null) {
                    return $end;
                }
            }

            return RunEnd::failed(Results::NOTHING_CAME_OUT);
        }
    }

    /**
     * What is to be done and with what. Written as the steps of the run, once.
     *
     * @return array{0: Method|null, 1: RunEnd|null}
     */
    private function prepare(WorkforceRun $run, WorkforceOrder $order, ActingFor $acting, array $said, RunPulse $pulse): array
    {
        if ($run->steps_known !== null) {
            return [$this->methods->get((string) $run->method_key), null];
        }

        $pulse->beat();
        $before = app(Gates::class)->before($acting, $order);

        if (! $before->passed) {
            $fault = array_find($before->checks, static fn (array $one): bool => ! $one['passed']);

            $why = Results::key($fault['why'] ?? $fault['key'] ?? 'it_did_not_pass');

            return [null, match (true) {
                $why === 'held' => $this->rests(OrderStanding::HELD),
                OrderStanding::waits($why) => $this->rests($why),
                default => RunEnd::blocked($why),
            }];
        }

        $skills = array_column($order->deployment->version?->terms['skills'] ?? [], 'key');
        $role = $order->deployment->employee?->template_key;
        $method = $this->methods->meant($order, $skills, $role, (string) $order->task()->withoutGlobalScopes()->value('title'), $said[Questions::METHOD] ?? null);

        if ($method === null) {
            $can = Methods::doneWith($skills, $role);

            return [null, $can === [] ? RunEnd::blocked('has_no_way_to_do_it') : $this->ask($run, 'say_which_work', [Questions::whichWork($can)])];
        }

        if (($missing = $this->fields->missing($method, $order, $said, $acting->office)) !== []) {
            return [null, $this->ask($run, 'say_first', $missing)];
        }

        $needsResults = $order->waitsFor()->wherePivot('kind', 'result')->exists() || $method->key === Methods::JOIN;
        $steps = [
            self::step('recall', 'recall'),
            ...($needsResults ? [self::step('gather', 'gather')] : []),
            ...array_map(fn (MethodStep $one): array => [
                'title' => $this->catalogue->get($one->skill)?->definition()->names ?? Fields::words('steps.skill', $one->skill), 'skill_key' => $one->skill, 'skill_version' => $this->catalogue->get($one->skill)?->definition()->version,
                'may_be_missing' => $one->mayBeMissing, 'input' => (object) $this->fields->input($one, $order, $said),
            ] + self::step($one->key, 'skill'), $method->steps),
            ...($this->words->areWanted($order) ? [self::step('words', 'words')] : []),
            self::step('result', 'result'), self::step('check', 'check'),
        ];
        $this->book->write($run, function (WorkforceRun $run) use ($method, $steps): void {
            $run->fill(['method_key' => $method->key, 'method_version' => $method->version]);
            $this->book->plan($run, $steps);
        });

        return [$method, null];
    }

    /** Asked before every step. Null: go on. */
    private function checkpoint(WorkforceRun $run, WorkforceOrder $order, ActingFor $acting, PurseOfARun $purse, RunPulse $pulse): ?RunEnd
    {
        $goesOn = $pulse->beat();

        if ($pulse->isLost()) {
            throw new LeaseIsGone;
        }

        $now = $this->offices->upkeep(static fn (): ?WorkforceRun => WorkforceRun::query()->find($run->id), $acting->office);

        if ($now->state === WorkforceRun::STOPPING) {
            return RunEnd::stopped((string) $now->stop_why);
        }

        if (! $goesOn) {
            return $this->afterAFault($order, 'out_of_time');
        }

        // Its office as it stands now, which another worker or a person may have changed meanwhile.
        $office = $this->offices->upkeep(static fn (): WorkforceOffice => WorkforceOffice::query()->findOrFail($acting->office->id), $acting->office);

        if (($why = $this->standing->whyNot($order, $office)) !== null) {
            return OrderStanding::waits($why) ? $this->rests($why) : RunEnd::blocked($why);
        }

        return match (true) {
            app(Holds::class)->on($acting) !== null => $this->rests('held'),
            ! $purse->allows(Amounts::nothing()) => $this->noneLeft($purse),
            default => null,
        };
    }

    private function recall(WorkforceRun $run, WorkforceRunStep $step, WorkforceOrder $order, ActingFor $acting): ?RunEnd
    {
        $this->book->begins($run, $step);

        try {
            $known = app(Recall::class)->for($acting, mb_substr($order->task()->withoutGlobalScopes()->value('title').' '.($order->input['question'] ?? $order->purpose), 0, 500), new RecallLimits(atMost: 8, characters: 4000));
        } catch (Throwable $broken) {
            // Work can be done without it, and says so.
            report($broken);
            $this->book->ends($run, $step, WorkforceRunStep::SKIPPED, 'memory_did_not_answer');

            return null;
        }

        $this->book->ends($run, $step, WorkforceRunStep::DONE, null, [
            'result' => ['known' => array_map(get_object_vars(...), $known)], 'rests_on' => array_values(array_unique(array_merge([], ...array_map(static fn (Known $one): array => $one->restsOn, $known)))),
        ]);

        return null;
    }

    /** What came out of the work it waited for. One its reader may not open is not passed on, and is not left out in silence. */
    private function gather(WorkforceRun $run, WorkforceRunStep $step, WorkforceOrder $order): ?RunEnd
    {
        $this->book->begins($run, $step);
        [$found, $rests, $why] = $this->resultsBefore($run, $order);

        if ($why !== null) {
            $this->book->ends($run, $step, WorkforceRunStep::REFUSED, $why);

            return RunEnd::blocked($why);
        }

        // What was planned and is not there is said by whoever joins the rest.
        $leftOut = $run->method_key === Methods::JOIN && $order->project_id !== null ? app(Projects::class)->leftOut($order) : [];
        $this->book->ends($run, $step, WorkforceRunStep::DONE, null, ['result' => ['results' => $found, 'left_out' => $leftOut], 'digest' => WorkResult::digestOf([...$found, ...$leftOut]), 'rests_on' => array_values(array_unique($rests))]);

        return null;
    }

    /** @return array{0: list<array{deliverable: int, order: int, digest: string}>, 1: list<string>, 2: string|null} what counts now of the work before it, what that rests on, and what stands in the way */
    private function resultsBefore(WorkforceRun $run, WorkforceOrder $order): array
    {
        [$found, $rests] = [[], []];

        foreach ($this->sourcesOf($order, $run->method_key === Methods::JOIN) as $one) {
            $number = $this->results->passed($one);
            $made = $number === null ? null : WorkforceDeliverable::query()->find($number);

            if ($made === null) {
                return [[], [], $number === null ? OrderBoard::NO_RESULT_BEFORE : 'a_result_is_kept_from_you'];
            }

            $found[] = ['deliverable' => $number, 'order' => (int) $one->id, 'digest' => $made->digest];
            $rests = [...$rests, ...$made->needs];
        }

        return [$found, $rests, null];
    }

    private function skill(WorkforceRun $run, WorkforceRunStep $step, WorkforceOrder $order, Method $method, ActingFor $acting, PurseOfARun $purse, RunPulse $pulse, array $said): ?RunEnd
    {
        $digest = $this->digestOf($step, $order, $method, $said, $acting);
        $made = $this->madeBefore($run, $step, $order, $digest);

        // Made with a right, a skill or a policy that is gone since, it is asked for at the desk like anything else.
        if ($made !== null && $this->skills->whyNot($acting, (string) $step->skill_key, $step->input, $made->rests_on) !== null) {
            $made = null;
        }

        if ($made !== null) {
            $this->book->ends($run, $step, WorkforceRunStep::KEPT, null, ['digest' => $digest, 'result' => $made->result, 'rests_on' => $made->rests_on, 'kept_from' => $made->id, 'began_at' => $made->began_at]);

            return null;
        }

        $taken = $purse->taken();
        $this->book->begins($run, $step, $digest);
        $result = $this->skills->use($acting, (string) $step->skill_key, $step->input, $pulse);

        if ($pulse->isLost()) {
            throw new LeaseIsGone;
        }

        $kept = ['result' => ResultOfASkill::written($result), 'rests_on' => $result->restsOn] + RunBook::spent($purse->taken(), $taken);

        if (in_array($result->state, [SkillResult::DONE, SkillResult::NOTHING_FOUND], true)) {
            $this->book->ends($run, $step, WorkforceRunStep::DONE, null, $kept);

            return null;
        }

        $why = Results::key((string) $result->why);

        // Told to end, or something is held: that is for the next checkpoint, and the step is made another time, also
        // where it was let go on again in the moment between.
        if (in_array($result->why, ['stopped', 'held', 'office_does_not_work'], true)) {
            return $this->checkpoint($run, $order, $acting, $purse, $pulse) ?? $this->rests('held');
        }

        $asks = $result->state === SkillResult::NEEDS_INPUT;
        $state = $asks ? WorkforceRunStep::ASKS : ($result->state === SkillResult::FAILED ? WorkforceRunStep::FAILED : WorkforceRunStep::REFUSED);

        if ($step->may_be_missing) {
            $this->book->ends($run, $step, WorkforceRunStep::SKIPPED, $why, $kept);

            return null;
        }

        $this->book->ends($run, $step, $state, $why, $kept);

        return match (true) {
            $asks => $this->askForInput($run, $step, $result, $acting),
            $result->why === 'needs_approval' => RunEnd::needsApproval('needs_approval', $this->actsWanted((string) $step->skill_key, $result)),
            $result->why === 'budget' => $this->noneLeft($purse),
            $result->state === SkillResult::FAILED => $this->afterAFault($order, $why),
            default => RunEnd::blocked($why),
        };
    }

    private function putIntoWords(WorkforceRun $run, WorkforceRunStep $step, WorkforceOrder $order, Method $method, ActingFor $acting, PurseOfARun $purse, RunPulse $pulse): ?RunEnd
    {
        $taken = $purse->taken();
        $this->book->begins($run, $step);
        [$words, $why] = $this->words->of($this->together($run, $order, $method), $order, $run, $acting, $purse, $pulse);

        // Told to end before a model was asked: that is for the checkpoint, and the words are asked for another time.
        if ($why === 'stopped' && ($end = $this->checkpoint($run, $order, $acting, $purse, $pulse)) !== null) {
            return $end;
        }

        $spent = RunBook::spent($purse->taken(), $taken);
        // The result stands without them, so their absence stops nothing.
        $words === null ? $this->book->ends($run, $step, WorkforceRunStep::SKIPPED, $why, $spent) : $this->book->ends($run, $step, WorkforceRunStep::DONE, null, ['result' => ['words' => $words]] + $spent);

        return null;
    }

    private function putTogether(WorkforceRun $run, WorkforceRunStep $step, WorkforceOrder $order, Method $method): ?RunEnd
    {
        $this->book->begins($run, $step);
        [$made, $problems] = $this->results->keep($order, $this->together($run, $order, $method), $run, $this->leastReview($method));

        if ($made === null) {
            $this->book->ends($run, $step, WorkforceRunStep::FAILED, $problems[0]);

            return RunEnd::failed($problems[0]);
        }

        $this->book->ends($run, $step, WorkforceRunStep::DONE, null, ['result' => ['deliverable' => (int) $made->id], 'digest' => $made->digest, 'rests_on' => $made->needs]);

        return null;
    }

    private function check(WorkforceRun $run, WorkforceRunStep $step, WorkforceOrder $order, ActingFor $acting, PurseOfARun $purse, RunPulse $pulse): RunEnd
    {
        $this->book->begins($run, $step);

        try {
            $end = $this->results->check($run->deliverable()->withoutGlobalScopes()->firstOrFail(), $acting, fn (Closure $do): RunEnd => $this->book->write($run, static fn (): RunEnd => $do()));
        } catch (HeldMeanwhile) {
            // As with a skill: that is for the next checkpoint, and what was made is checked another time.
            return $this->checkpoint($run, $order, $acting, $purse, $pulse) ?? $this->rests('held');
        }

        $this->book->ends($run, $step, WorkforceRunStep::DONE, null, ['result' => ['outcome' => $end->outcome]]);

        return $end;
    }

    /** The run and its work move together, or neither does. */
    private function finish(WorkforceRun $run, WorkforceOrder $order, RunEnd $end, ?PurseOfARun $purse): void
    {
        $this->book->write($run, function (WorkforceRun $run) use ($order, $end, $purse): void {
            if ($run->state === WorkforceRun::STOPPING) {
                $isHeld = $order->refresh()->stage === Stage::Running && $order->deployment_id === $run->deployment_id;
                $end = match (true) {
                    // The board knows of no halt, so something over it is held. What came to an end meanwhile has ended; the rest lies by.
                    $isHeld => $end->to === null ? RunEnd::restsUntil(now(), OrderStanding::HELD) : $end,
                    // Told to stop in the last moment: that comes first, and what was made is kept back.
                    default => $end->to === null ? $end : RunEnd::stopped((string) $run->stop_why),
                };
            }

            if ($end->to === null) {
                $this->keepWhatCameTooLate($run, $order);
                $this->book->close($run, $end, $purse);
                $this->board->stopped($order);

                return;
            }

            $by = in_array($end->to, [Stage::Queued, Stage::RetryScheduled, Stage::Failed], true) ? Actor::platform() : Actor::employee($order->deployment);

            if ($end->outcome === null) {
                $this->book->rest($run, $end);
                // What rests or is held is said by the board, where it still is so.
                $order->refresh()->stage === Stage::Running && $this->board->move($order, Stage::Queued, $by, OrderStanding::waits($end->why) ? null : $end->why);
                $order->stage === Stage::Queued && OrderStanding::waits($end->why) && $this->board->move($order, Stage::Waiting, $by, $end->why);

                return;
            }

            $problems = $order->refresh()->stage === $end->to ? [] : $this->board->move($order, $end->to, $by, $end->why, $end->facts + ['began_at' => $run->began_at]);

            // Completed as far as it goes, and the board has it wait for a person: so the run and its result do too.
            if ($problems === [] && $end->to === Stage::Completed && $order->refresh()->stage === Stage::InReview) {
                $end = $this->results->waitsForAPerson($order, (int) $end->facts['deliverable'], $this->actingFor($order, $this->offices->office()));
                $problems = $end->to === Stage::Blocked ? [(string) $end->why] : [];
            }

            if ($problems !== []) {
                // Put down already by the board itself, or by us: what could not be completed is not told as completed.
                $end = RunEnd::blocked(Results::key($problems[0]));
                $order->refresh()->stage === Stage::Blocked || $this->board->move($order, Stage::Blocked, Actor::platform(), $end->why);
            }

            $this->book->close($run, $end, $purse);
        });
    }

    /** All steps were made and the work was called off or changed: what came of them is kept, and counts for nothing. */
    private function keepWhatCameTooLate(WorkforceRun $run, WorkforceOrder $order): void
    {
        if ($run->deliverable()->withoutGlobalScopes()->exists()) {
            return;
        }

        $method = $run->steps_known === null ? null : $this->methods->get((string) $run->method_key);

        if ($method !== null && $method->steps !== [] && ! $run->steps()->where('kind', 'skill')->whereNotIn('state', WorkforceRunStep::BEHIND)->exists()) {
            $this->results->keep($order, $this->together($run, $order, $method), $run, $this->leastReview($method), Results::TOO_LATE);
        }
    }

    private function together(WorkforceRun $run, WorkforceOrder $order, Method $method): WorkResult
    {
        $steps = $run->steps()->get();
        $of = static fn (string $kind): array => $steps->firstWhere('kind', $kind)->result ?? [];
        $parts = array_map(static function (MethodStep $one) use ($steps): Part {
            $step = $steps->firstWhere('key', $one->key);

            return new Part($one->key, $step->title, $one->skill, $step->skill_version, $step->given(), $step->why, $one->advises);
        }, $method->steps);
        $parts = [...$parts, ...array_map(static fn (array $one): Part => new Part($one['key'], $one['title'], null, null, SkillResult::without(SkillResult::FAILED, $one['why'])), $of('gather')['left_out'] ?? [])];
        $known = array_map(static fn (array $one): Known => new Known($one['layer'], $one['text'], $one['source'], $one['standing'], $one['asOf'] ?? null, $one['restsOn'] ?? [], $one['id'] ?? null, about: $one['about'] ?? '', aboutAr: $one['aboutAr'] ?? null, textAr: $one['textAr'] ?? null, kind: $one['kind'] ?? 'fact'), $of('recall')['known'] ?? []);
        $zone = $this->clock->zone($this->offices->office());
        $others = array_map(static function (array $one) use ($zone): array {
            $made = WorkforceDeliverable::query()->whateverItNeeds()->findOrFail($one['deliverable']);

            return ['id' => (int) $made->id, 'order' => $made->order_id, 'title' => $made->content['asked']['title'] ?? null, 'as_of' => $made->created_at?->setTimezone($zone)->toDateString(), 'result' => $made->result()];
        }, $of('gather')['results'] ?? []);

        return PutsTogether::of(Results::asked($order, $method), $parts, $known, $others, $method->key === Methods::JOIN, [], $of('words')['words'] ?? null);
    }

    /**
     * What a step rests on, as one word: the skill and its version, what it was asked with, for whom and with which
     * rights, and for what is read in the books how those stand. What leaves something behind is held to its question
     * alone, because it is not to be made again when the books move.
     */
    private function digestOf(WorkforceRunStep $step, WorkforceOrder $order, Method $method, array $said, ActingFor $acting): string
    {
        $is = $this->catalogue->get((string) $step->skill_key)?->definition();
        $one = array_find($method->steps, static fn (MethodStep $of): bool => $of->key === $step->key);
        $input = $one === null ? $step->input : $this->fields->input($one, $order, $said);
        $rests = ['skill' => $step->skill_key, 'version' => $is?->version, 'input' => $input];

        if ($is === null || $is->effect === 'none') {
            $office = $this->offices->office();
            $rests += [
                'for' => $order->on_behalf_of, 'rights' => array_values(array_unique($order->version?->terms['permissions'] ?? [])), 'day' => $office === null ? null : $this->clock->today($office)->toDateString(),
                'books' => $is !== null && array_intersect(['books', 'books_in_odoo'], $is->needs) !== [] && $office !== null ? $this->stateOfTheBooks($office) : null,
            ];
            // Lent for other kinds of data than before, it is another answer.
            $lent = $is === null ? [] : array_filter(app(Grants::class)->fields($acting, Skills::actOf($this->catalogue->get((string) $step->skill_key))));
            $rests += $lent === [] ? [] : ['lent' => $lent];
        }

        return WorkResult::digestOf($rests);
    }

    private function stateOfTheBooks(WorkforceOffice $office): string
    {
        $behind = array_values(array_unique(array_merge([], ...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()))));

        return $behind === [] ? '' : $this->books->stateOf($behind);
    }

    /** The same step of this order out of an earlier run, where nothing it rests on is another by now. */
    private function madeBefore(WorkforceRun $run, WorkforceRunStep $step, WorkforceOrder $order, string $digest): ?WorkforceRunStep
    {
        // Somebody looked at the result and sent it back. What it was made of is read anew.
        $since = WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $order->id)->whereIn('state', [WorkforceDeliverable::SENT_BACK, WorkforceDeliverable::REFUSED])->max('created_at');

        return WorkforceRunStep::query()->whereIn('run_id', WorkforceRun::query()->where('order_id', $order->id)->whereKeyNot($run->id)->select('id'))
            ->where('kind', 'skill')->where('digest', $digest)->whereIn('state', [WorkforceRunStep::DONE, WorkforceRunStep::KEPT])
            ->unless($this->leavesSomething($step), static fn ($made) => $made->where('began_at', '>=', now()->subMinutes((int) config('premier.workforce.runs.keep_minutes')))->when($since !== null, static fn ($made) => $made->where('ended_at', '>', $since)))
            ->orderByDesc('id')->first();
    }

    /**
     * The steps whose ground is another by now, or is no longer theirs to read, and the words over them.
     *
     * @return list<WorkforceRunStep>
     */
    private function whatMoved(WorkforceRun $run, WorkforceOrder $order, Method $method, array $said, ActingFor $acting): array
    {
        $isMoved = fn (WorkforceRunStep $step): bool => match ($step->kind) {
            'recall' => array_any($step->rests_on, static fn (string $right): bool => ! OfficesInReach::holdsFor($acting->user, explode('@', $right)[0], $acting->office)),
            'gather' => ($now = $this->resultsBefore($run, $order))[2] !== null || $step->digest !== WorkResult::digestOf($now[0]),
            'skill' => ! $this->leavesSomething($step) && ($step->digest !== $this->digestOf($step, $order, $method, $said, $acting) || $this->skills->whyNot($acting, (string) $step->skill_key, $step->input, $step->rests_on) !== null),
            default => false,
        };
        $moved = $run->steps()->whereIn('state', [WorkforceRunStep::DONE, WorkforceRunStep::KEPT])->get()->filter($isMoved)->values()->all();

        return $moved === [] ? [] : [...$moved, ...$run->steps()->where('kind', 'words')->get()->all()];
    }

    /** What was put together already is never written over, so it is kept back and the next run makes it anew. */
    private function againWithWhatIsNow(WorkforceRun $run): RunEnd
    {
        $this->book->write($run, static fn (WorkforceRun $run) => Results::keepBack('run_id', (int) $run->id, why: self::MOVED_ON));

        return RunEnd::again(self::MOVED_ON, now()->addSeconds(5));
    }

    private function askForInput(WorkforceRun $run, WorkforceRunStep $step, SkillResult $result, ActingFor $acting): RunEnd
    {
        $known = $this->catalogue->get((string) $step->skill_key)?->definition()->input['properties'] ?? [];
        $names = array_map(static fn (string $one): string => substr($one, 6), array_filter($result->unknown, static fn (string $one): bool => str_starts_with($one, 'input:')));
        $fields = array_values(array_map(fn (string $name): array => $this->fields->field($name, $known[$name], $acting->office), array_filter($names, static fn (string $name): bool => isset($known[$name]))));

        return $fields === [] ? RunEnd::blocked(Results::key((string) $result->why)) : $this->ask($run, 'say_first', $fields);
    }

    /** @param  list<array<string, mixed>>  $fields */
    private function ask(WorkforceRun $run, string $why, array $fields): RunEnd
    {
        $names = array_column($fields, 'name');
        $asked = WorkforceRun::query()->where('order_id', $run->order_id)->where('plan_version', $run->plan_version)->where('outcome', WorkforceRun::NEEDS_ANSWER)->get()
            ->filter(static fn (WorkforceRun $one): bool => array_column($one->asks['fields'] ?? [], 'name') === $names)->count();

        return $asked >= self::MOST_QUESTIONS ? RunEnd::blocked('no_answer_that_fits') : RunEnd::asks($why, Questions::inWords($fields), Questions::of($fields));
    }

    private function runBefore(WorkforceRun $run): ?WorkforceRun
    {
        return WorkforceRun::query()->where('order_id', $run->order_id)->where('number', '<', $run->number)->orderByDesc('number')->first();
    }

    /** It ended without a fault: for an answer, for a yes, for the next day of its budget, or because something moved on. */
    private static function onlyWaited(?WorkforceRun $before): bool
    {
        return $before !== null && (in_array($before->outcome, [WorkforceRun::NEEDS_ANSWER, WorkforceRun::NEEDS_APPROVAL], true)
            || ($before->outcome === WorkforceRun::RETRY && ($before->why === self::MOVED_ON || in_array($before->why, array_diff(WhyNot::ALL, [WhyNot::OUT_OF_TIME]), true))));
    }

    private function noneLeft(PurseOfARun $purse): RunEnd
    {
        $why = Results::key($purse->why() ?? 'no_budget');

        // The purse tells the hour by the clock of the office. What is written down is one of everywhere.
        return ($again = $purse->again()?->utc()) === null ? RunEnd::blocked($why) : RunEnd::again($why, $again->isFuture() ? $again : now()->addMinute());
    }

    private function afterAFault(WorkforceOrder $order, string $why): RunEnd
    {
        $remedy = app(Recovery::class)->for($order, $why);

        return match (true) {
            $remedy === null, $remedy->what === 'give_up' => RunEnd::failed($why),
            $remedy->what === 'ask_somebody' => RunEnd::blocked($why),
            default => RunEnd::again($why, $remedy->at !== null && $remedy->at > now() ? $remedy->at : now()->addSeconds(5)),
        };
    }

    /** @return list<string> the act a skill was refused for until somebody agrees. The skill that asks in words was not refused for one */
    private function actsWanted(string $skill, SkillResult $result): array
    {
        $is = in_array('why:'.WorkRequests::A_RULE_WANTS_IT, $result->unknown, true) ? app(SkillCatalogue::class)->get($skill) : null;

        return $is === null ? [] : [Skills::actOf($is)];
    }

    private function rests(string $why): RunEnd
    {
        return RunEnd::restsUntil(now()->addMinutes($why === 'held' ? 1 : 5), $why);
    }

    private function actingFor(WorkforceOrder $order, WorkforceOffice $office, ?User $for = null): ActingFor
    {
        return ActingFor::employee($order->deployment, $for ?? $order->behalf, $office, $order->version?->terms['permissions'] ?? $order->deployment->version?->terms['permissions'] ?? [], $order);
    }

    /** @return list<WorkforceOrder> whose results it is given: those it waits for, and where it joins, its parts as well */
    private function sourcesOf(WorkforceOrder $order, bool $isJoined): array
    {
        $before = $order->waitsFor()->wherePivot('kind', 'result')->orderBy('workforce_orders.id')->get();

        return $isJoined ? $before->merge($order->children()->whereIn('stage', [Stage::Completed->value, Stage::Closed->value])->orderBy('id')->get())->unique('id')->values()->all() : $before->all();
    }

    private function leastReview(Method $method): string
    {
        return array_reduce($method->needs(), fn (string $least, string $skill): string => Results::stricter($least, $this->catalogue->get($skill)?->definition()->review ?? 'none'), 'none');
    }

    private function leavesSomething(WorkforceRunStep $step): bool
    {
        return ($this->catalogue->get((string) $step->skill_key)?->definition()->effect ?? SkillDefinition::EFFECTS[1]) !== 'none';
    }

    private function secondsLeft(WorkforceRun $run, WorkforceOrder $order): int
    {
        return max(1, (int) ($order->limits['seconds'] ?? config('premier.workforce.ceilings.seconds')) - $run->seconds);
    }

    /** @return array{key: string, kind: string, title: array{en: string, ar: string}} */
    private static function step(string $key, string $kind): array
    {
        return ['key' => $key, 'kind' => $kind, 'title' => Fields::words('steps.'.$kind, $kind)];
    }
}
