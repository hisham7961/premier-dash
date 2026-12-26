<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Support\Redactor;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\Given;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Collection;

/**
 * A question to an employee. About its own work it answers out of its records: what it does, what holds it up, what
 * came out, on what that rests and what it cost. Anything else is work, and work goes over the one board: it offers
 * to take it, and the reader says yes. It asks no model here, and where its records say nothing it says so.
 */
final readonly class WithAnEmployee
{
    /** So many of anything are told by name. How many there are is said beside it. */
    public const TOLD = 5;

    public function __construct(private WhatItDoes $work, private OrderBoard $board, private WorkforceSwitch $switch) {}

    public function answer(WorkforceDeployment $employee, WorkforceOffice $office, User $reader, string $question, Reply $reply): Reply
    {
        $entity = $office->companyIds()[0];
        $asked = Asked::in($question);

        switch ($asked) {
            case Asked::Doing: case Asked::Waiting:
                $this->told($employee, $reader, WhatItDoes::atWork(...), $reply, 'does', 'does_nothing_now');
                $this->told($employee, $reader, WhatItDoes::stuck(...), $reply, 'held_up', null);
                break;
            case Asked::HeldUp:
                $this->told($employee, $reader, WhatItDoes::stuck(...), $reply, 'held_up', 'nothing_holds_it_up');
                break;
            case Asked::Results: case Asked::Evidence:
                $this->results($employee, $reader, $asked === Asked::Evidence, $reply, $entity);
                break;
            case Asked::Cost:
                $this->cost($employee, $office, $reader, $reply);
                break;
            case Asked::WhoAreYou:
                $who = $employee->employee;
                $reply->say('who', ['name' => $reply->in(['en' => (string) $who?->name_en, 'ar' => (string) $who?->name_ar]), 'title' => $reply->in(['en' => (string) $who?->title_en, 'ar' => (string) $who?->title_ar])]);
                $reply->say($employee->isSetToWork() ? 'at_work' : 'not_at_work');
                break;
            default:
                $this->offer($employee, $office, $reader, $question, $reply);
        }

        // The same words can be meant as work. Whoever meant that gives it with one press.
        if (in_array($asked, [Asked::Results, Asked::Evidence, Asked::Cost], true)) {
            $this->offer($employee, $office, $reader, $question, $reply, 'or_as_work');
        }

        return $reply;
    }

    /**
     * What was asked becomes work of this employee, once for the same turn of the conversation.
     *
     * @param  string|null  $key  of the turn or the click
     */
    public function give(WorkforceDeployment $employee, WorkforceOffice $office, User $by, string $question, ?string $dueOn = null, ?string $key = null): Given
    {
        $question = Redactor::string(trim($question));

        return $this->board->give(new OrderDraft(
            title: mb_strimwidth(preg_replace('/\s+/u', ' ', $question) ?? $question, 0, 160, '…'), purpose: mb_substr($question, 0, 2000), to: Assignee::employee($employee), kind: 'direct',
            input: ['question' => mb_substr($question, 0, 4000)], expects: ['result' => (string) __('workforce_talk.expects', locale: $by->locale === 'en' ? 'en' : 'ar')], dueOn: $dueOn,
            key: $key === null ? null : "talk:{$by->id}:{$employee->id}:{$key}",
        ), ActingFor::person($by, $office));
    }

    /** Why this reader cannot give it work from here, as a key of `problems`; null where they can. */
    public function whyNotToBeAsked(WorkforceDeployment $employee, WorkforceOffice $office, User $reader): ?string
    {
        return match (true) {
            ! $this->switch->worksFor($office) => 'the_office_rests',
            ! $employee->isSetToWork() => 'employee_not_at_work',
            ! OfficesInReach::holdsFor($reader, $employee->isPersonal() ? Permissions::WORKFORCE_USE_AI : Permissions::WORKFORCE_ASSIGN, $office) => 'not_yours_to_give',
            default => null,
        };
    }

    public function offer(WorkforceDeployment $employee, WorkforceOffice $office, User $reader, string $question, Reply $reply, string $as = 'it_is_work'): void
    {
        $why = $this->whyNotToBeAsked($employee, $office, $reader);
        $reply->say($as)->offer([
            'key' => 'workforce_work', 'label' => TalkWords::say('talk.give_it'), 'about' => $reply->in(['en' => (string) $employee->employee?->name_en, 'ar' => (string) $employee->employee?->name_ar]),
            'holds' => [TalkWords::say('talk.holds_result'), TalkWords::say('talk.holds_board')],
            'path' => "/workforce/offices/{$office->id}/employees/{$employee->id}/work", 'parameters' => ['question' => $question], 'can_make' => $why === null, 'why_not' => $why === null ? null : TalkWords::both($why),
        ]);
    }

    private function results(WorkforceDeployment $employee, User $reader, bool $evidence, Reply $reply, int $entity): void
    {
        $came = static fn (Builder $of): Builder => WhatItDoes::finished($of)->whereExists(static fn (Query $its): Query => $its->selectRaw('1')->from('workforce_deliverables as made')
            ->whereColumn('made.order_id', 'workforce_orders.id')->whereColumn('made.plan_version', 'workforce_orders.plan_version')->where('made.state', WorkforceDeliverable::PASSED));
        $counts = $came($this->work->of($employee, $reader));
        [$all, $isMore] = [(clone $counts)->count(), $this->work->hasMore($employee, $reader, $came)];

        if ($all === 0) {
            $reply->say($isMore ? 'none_open_to_you' : 'no_results_yet');

            return;
        }

        $some = $counts->limit(self::TOLD)->get();
        $reply->say($evidence ? 'rests_on' : 'results', ['number' => $all]);
        $reply->restsOn = [...$reply->restsOn, ...$some->pluck('needs')->flatten()->all(), ...MeetingRights::behindWork($some, $reader)];

        foreach (WhatItDoes::withWhatCameOut($some, $reader) as $one) {
            $came = $one['came_out'];

            if ($came['withheld']) {
                $reply->say('result_withheld', ['title' => $one['title']]);

                continue;
            }

            $evidence
                ? $reply->say('result_evidence', ['title' => $one['title'], 'sources' => $came['sources'], 'unknown' => $came['unknown']])
                : $reply->say('result', ['title' => $one['title']])->list(array_map($reply->in(...), array_slice($came['lines'], 0, 3)));
            $reply->from('workforce_result', $came['result'], $one['title'], $came['to'], $entity);
            // The next reading of this turn is judged by what was told in it.
            $reply->restsOn = [...$reply->restsOn, ...$came['needs']];
        }

        $reply->andMore($all - $some->count());
        $isMore && $reply->say('more_not_open_to_you');
    }

    private function cost(WorkforceDeployment $employee, WorkforceOffice $office, User $reader, Reply $reply): void
    {
        $bill = $this->work->cost($employee, $office, $reader);

        if ($bill === null) {
            $reply->say('costs_are_not_yours');

            return;
        }

        $reply->restsOn[] = Permissions::WORKFORCE_VIEW_COSTS;

        if ($bill->unknown !== null || ($bill->actual === [] && $bill->estimated === [])) {
            $reply->say($bill->unknown !== null ? 'cost_unknown' : 'cost_nothing');

            return;
        }

        $reply->say('cost')->list([...self::amounts($bill->actual, 'cost_actual', $reply), ...self::amounts($bill->estimated, 'cost_estimated', $reply)]);
    }

    /**
     * @param  list<array{currency: string, amount: string}>  $all
     * @return list<string>
     */
    private static function amounts(array $all, string $key, Reply $reply): array
    {
        return array_map(static fn (array $one): string => $reply->in(TalkWords::say('talk.'.$key, $one)), $all);
    }

    /**
     * How many there are, the first of them by name, and that there is more where some are not open to the reader.
     *
     * @param  Closure(Builder<WorkforceOrder>): Builder<WorkforceOrder>  $sort  of its work
     * @param  string|null  $none  what is said where there is none at all; null says nothing
     */
    private function told(WorkforceDeployment $employee, User $reader, Closure $sort, Reply $reply, string $says, ?string $none): void
    {
        $orders = $sort($this->work->of($employee, $reader));
        [$all, $isMore] = [(clone $orders)->count(), $this->work->hasMore($employee, $reader, $sort)];

        if ($all === 0) {
            $none = $isMore ? 'none_open_to_you' : $none;
            $none === null || $reply->say($none);

            return;
        }

        $some = $orders->limit(self::TOLD)->get();
        $reply->say($says, ['number' => $all])->list(self::cite($reply, $some, $reader, $employee->office->companyIds()[0], static fn (array $one): string => ' ('.$reply->in($one['stage_said']).($one['why'] === null ? '' : ': '.$reply->in($one['why'])).')'))->andMore($all - $some->count());
        $isMore && $reply->say('more_not_open_to_you');
    }

    /**
     * Names pieces of work in an answer. Whoever reads it again later has to hold what each of them asks for,
     * and the right by which it was open to them.
     *
     * @param  Collection<int, WorkforceOrder>  $orders
     * @param  Closure(array<string, mixed>): string  $beside  what stands beside the name of each
     * @return list<string>
     */
    public static function cite(Reply $reply, Collection $orders, User $reader, int $entity, Closure $beside): array
    {
        $reply->restsOn = [...$reply->restsOn, ...$orders->pluck('needs')->flatten()->all(), ...MeetingRights::behindWork($orders, $reader)];

        return array_map(static function (array $one) use ($reply, $entity, $beside): string {
            $reply->from('workforce_order', $one['id'], $one['title'], $one['to'], $entity);

            return $one['title'].$beside($one);
        }, WhatItDoes::lines($orders, $reader));
    }
}
