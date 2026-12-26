<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Support\Redactor;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Projects;
use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Office\Catalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMeeting as M;
use App\Models\WorkforceMeetingItem as Item;
use App\Models\WorkforceMeetingPerson as Part;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The only writer of meetings. A person calls one; an employee may ask for one, and there is none until a person agrees.
 *
 * What an employee gives to it is a piece of work of its own, with its result and its sources, at its own pace. Of a
 * person is written what they did: joined, wrote, left. Whoever did nothing was invited, and nothing else is ever said.
 * A decision counts when somebody who may review said so, and what belongs to the board of the strategic center or to
 * the legal center is decided there. Nobody from outside can be asked in, and nothing is sent out.
 */
final readonly class MeetingDesk
{
    public const CHANGED = 'changed_meanwhile';

    public function __construct(
        private Capabilities $capabilities,
        private WorkforceSwitch $switch,
        private WhatItPointsTo $references,
        private OrderBoard $board,
        private Seats $seats,
        private Projects $projects,
        private OfficeEvents $events,
        private OfficeTrail $trail,
        private TalkNotices $notices,
    ) {}

    /**
     * Called by a person, or asked for by an employee within what it may do.
     *
     * @return array{0: M|null, 1: list<string>}
     */
    public function call(MeetingDraft $draft, ActingFor $by): array
    {
        if ($by->isAnEmployee()) {
            $verdict = $this->capabilities->of($by, 'open_meeting');

            if (! $verdict->allowed) {
                return [null, [(string) $verdict->why]];
            }
        }

        $key = $draft->key === null ? null : hash('sha256', json_encode([$by->actor(), $draft->key], JSON_THROW_ON_ERROR));
        // What it is about becomes work of others and stands in their notices. A secret in it goes no further.
        [$subject, $aim] = [Redactor::string(trim($draft->subject)), Redactor::string(trim($draft->aim))];

        return DB::transaction(function () use ($draft, $by, $key, $subject, $aim): array {
            $this->hold($by->office);

            if ($key !== null && ($there = M::query()->where(['office_id' => $by->office->id, 'dedupe_key' => $key])->first()) !== null) {
                return $by->isAnEmployee() && $there->state === M::DECLINED ? [null, ['the_person_said_no']] : [$there, []];
            }

            // What an employee asked its person for waits for their word. Until then it is one meeting, in whatever words it asks again.
            if ($by->isAnEmployee() && $by->order !== null && ($asked = M::query()->where(['office_id' => $by->office->id, 'order_id' => $by->order->id, 'asked_by_deployment_id' => $by->deployment->id, 'state' => M::ASKED])->first()) !== null) {
                return [$asked, []];
            }

            $problems = $this->problems($draft, $by);

            if ($problems !== []) {
                return [null, $problems];
            }

            $meeting = M::query()->create([
                'office_id' => $by->office->id, 'kind' => $draft->kind, 'subject' => mb_substr($subject, 0, 200), 'aim' => $aim, 'agenda' => array_values(array_map(static fn (string $one): string => Redactor::string(trim($one)), $draft->agenda)), 'evidence' => $draft->evidence,
                'order_id' => $draft->about !== null && $draft->about[0] === 'order' ? $draft->about[1] : null, 'project_id' => $draft->about !== null && $draft->about[0] === 'project' ? $draft->about[1] : null, 'department_id' => $draft->about !== null && $draft->about[0] === 'department' ? $draft->about[1] : null,
                'state' => $by->isAnEmployee() ? M::ASKED : M::PLANNED, 'called_by' => $by->user->id, 'asked_by_deployment_id' => $by->deployment?->id, 'starts_at' => $draft->startsAt?->utc(), 'limits' => $draft->limits, 'keeps_words' => $draft->keepsWords, 'dedupe_key' => $key,
            ]);

            foreach (array_unique([(int) $by->user->id, ...$draft->people]) as $person) {
                Part::query()->create(['office_id' => $meeting->office_id, 'meeting_id' => $meeting->id, 'user_id' => $person]);
            }

            foreach ($draft->employees as $employee => $asked) {
                Part::query()->create(['office_id' => $meeting->office_id, 'meeting_id' => $meeting->id, 'deployment_id' => $employee, 'asked_for' => self::askedFor($asked)]);
            }

            $this->wrote($by->isAnEmployee() ? 'asked_for' : 'called', $meeting, $by->office, $by->isAnEmployee() ? null : $by->user);

            if ($by->isAnEmployee()) {
                $this->notices->ofAMeeting($meeting, $by->office, (int) $by->user->id, 'asked');

                return [$meeting, []];
            }

            if ($draft->startsAt === null) {
                $this->begin($meeting, $by->office, $by->user);
            }

            $this->tellThem($meeting, $by->office, $draft->startsAt === null ? 'open' : 'planned', $by->user);

            return [$meeting->refresh(), []];
        });
    }

    /** @return list<string> whether there is one at all, of those an employee asked for */
    public function agree(M $meeting, User $by, ?CarbonImmutable $startsAt, int $seen): array
    {
        return $this->change($meeting, $by, 'agree', $seen, function (M $row, WorkforceOffice $office) use ($by, $startsAt): array {
            if ($startsAt !== null && $startsAt->isPast()) {
                return ['that_moment_is_over'];
            }

            if ($startsAt === null && ! $this->switch->worksFor($office)) {
                return ['the_office_rests'];
            }

            $row->update(['state' => M::PLANNED, 'called_by' => $by->id, 'starts_at' => $startsAt?->utc()]);
            Part::query()->firstOrCreate(['office_id' => $office->id, 'meeting_id' => $row->id, 'user_id' => $by->id]);
            $startsAt === null && $this->begin($row, $office, $by);
            $this->tellThem($row, $office, $startsAt === null ? 'open' : 'planned', $by);

            return [];
        });
    }

    /** @return list<string> */
    public function decline(M $meeting, User $by, string $why, int $seen): array
    {
        return $this->change($meeting, $by, 'decline', $seen, static function (M $row) use ($why): array {
            $row->update(['state' => M::DECLINED, 'ended_at' => now(), 'why' => $why]);

            return [];
        });
    }

    /** @return list<string> */
    public function open(M $meeting, User $by, int $seen): array
    {
        return $this->change($meeting, $by, 'open', $seen, function (M $row, WorkforceOffice $office) use ($by): array {
            if (! $this->switch->worksFor($office)) {
                return ['the_office_rests'];
            }

            $this->begin($row, $office, $by);
            $this->tellThem($row, $office, 'open', $by);

            return [];
        });
    }

    /** @return list<string> to another moment, before it begins */
    public function move(M $meeting, User $by, CarbonImmutable $startsAt, int $seen): array
    {
        return $this->change($meeting, $by, 'move', $seen, function (M $row, WorkforceOffice $office) use ($by, $startsAt): array {
            if ($startsAt->isPast()) {
                return ['that_moment_is_over'];
            }

            $row->update(['starts_at' => $startsAt->utc()]);
            $this->tellThem($row, $office, 'moved', $by);

            return [];
        });
    }

    /**
     * Somebody comes in. Whether what they say may be kept is asked of each for themselves; without a yes it is gone
     * when the meeting ends.
     *
     * @return list<string>
     */
    public function join(M $meeting, User $by, bool $agreesToKeep): array
    {
        return $this->change($meeting, $by, 'join', null, function (M $row, WorkforceOffice $office) use ($by, $agreesToKeep): array {
            $mine = $this->partOf($row, $by);
            $mine->update(['joined_at' => $mine->joined_at ?? now(), 'last_did_at' => now(), 'left_at' => null, 'stays' => [...$mine->stays, ['from' => now()->toIso8601ZuluString(), 'to' => null]], 'agrees_to_keep' => $row->keeps_words && $agreesToKeep]);
            $this->events->tell($office, new OfficeEvent(EventType::MeetingJoined, Actor::person($by), meeting: (int) $row->id, department: $row->department_id, facts: ['kind' => $row->kind, 'people' => $this->present($row)]));

            return [];
        });
    }

    /** @return list<string> */
    public function leave(M $meeting, User $by): array
    {
        return $this->change($meeting, $by, 'leave', null, function (M $row) use ($by): array {
            $this->partOf($row, $by)->leaves(now()->toImmutable());

            return [];
        });
    }

    /**
     * Something is laid before the meeting by somebody who is in it.
     *
     * @param  array{kind: string, words: string, answers?: int|null, refs?: list<array{kind: string, id: int}>, belongs_to?: string, to?: Assignee|null, due_on?: string|null}  $what
     * @return array{0: Item|null, 1: list<string>}
     */
    public function put(M $meeting, User $by, array $what): array
    {
        $put = null;
        $problems = $this->change($meeting, $by, 'write', null, function (M $row, WorkforceOffice $office) use ($by, $what, &$put): array {
            $words = trim($what['words']);
            $to = $what['to'] ?? null;
            $answered = ($what['answers'] ?? null) === null ? null : Item::query()->where('meeting_id', $row->id)->find($what['answers']);
            $problems = array_keys(array_filter([
                'kind_not_known' => ! in_array($what['kind'], Item::KINDS, true),
                'write_something' => $words === '' || mb_strlen($words) > (int) config('premier.workforce.talk.words'),
                'item_not_found' => ($what['answers'] ?? null) !== null && $answered === null,
                'belongs_somewhere_unknown' => ! in_array($what['belongs_to'] ?? 'here', Item::BELONGS_TO, true) || (($what['belongs_to'] ?? 'here') !== 'here' && $what['kind'] !== 'decision'),
                'say_who_does_it' => $what['kind'] === 'action' && $to === null,
                'receiver_not_found' => $to !== null && ! $this->isOfTheOffice($to, $office, $by),
                'the_meeting_holds_enough' => Item::query()->whateverItNeeds()->where('meeting_id', $row->id)->count() >= (int) config('premier.workforce.talk.items_of_a_meeting'),
            ])) ?: $this->references->problems($what['refs'] ?? [], ActingFor::person($by, $office));

            if ($problems !== []) {
                return $problems;
            }

            $put = Item::query()->create([
                'office_id' => $row->office_id, 'meeting_id' => $row->id, 'kind' => $what['kind'], 'words' => Redactor::string($words), 'by_user_id' => $by->id, 'answers_id' => $answered?->id, 'refs' => $what['refs'] ?? [],
                'belongs_to' => $what['belongs_to'] ?? 'here', 'to_user_id' => $to?->person?->id, 'to_deployment_id' => $to?->employee?->id, 'due_on' => $what['due_on'] ?? null,
                'state' => match ($what['kind']) {
                    'question' => 'open',
                    'decision', 'action' => 'proposed',
                    default => 'noted',
                },
            ]);
            $answered?->kind === 'question' && $answered->state === 'open' && $answered->update(['state' => 'answered', 'lock_version' => $answered->lock_version + 1]);

            return [];
        });

        return [$put, $problems];
    }

    /**
     * A decision is approved or refused by somebody who may review. One of the board or of the legal center is not
     * decided here.
     *
     * @return list<string>
     */
    public function decide(M $meeting, Item $item, bool $yes, User $by, ?string $note, int $seen): array
    {
        return $this->change($meeting, $by, 'decide', null, function (M $row, WorkforceOffice $office) use ($item, $yes, $by, $note, $seen): array {
            $held = Item::query()->where('meeting_id', $row->id)->lockForUpdate()->find($item->id);
            $problems = array_keys(array_filter([
                'item_not_found' => $held?->kind !== 'decision',
                'it_is_decided_elsewhere' => $held !== null && $held->belongs_to !== 'here',
                self::CHANGED => $held !== null && $held->lock_version !== $seen,
                'decided_already' => $held !== null && $held->state !== 'proposed',
                'not_ones_own' => $held !== null && ! Minutes::mayJudge($held, $by),
                'say_why' => ! $yes && trim((string) $note) === '',
            ]));

            if ($problems !== []) {
                return $problems;
            }

            $held->update(['state' => $yes ? 'approved' : 'refused', 'decided_by' => $by->id, 'decided_at' => now(), 'note' => trim((string) $note) ?: null, 'lock_version' => $held->lock_version + 1]);
            $this->wrote($yes ? 'decision_approved' : 'decision_refused', $row, $office, $by, ['item' => ['before' => null, 'after' => (int) $held->id]]);

            return [];
        });
    }

    /** @return array{0: WorkforceOrder|null, 1: list<string>} an action that was named becomes work of whoever it names, once */
    public function give(M $meeting, Item $item, User $by): array
    {
        $order = null;
        $problems = $this->change($meeting, $by, 'give', null, function (M $row, WorkforceOffice $office) use ($item, $by, &$order): array {
            $held = Item::query()->where('meeting_id', $row->id)->lockForUpdate()->find($item->id);

            if ($held?->kind !== 'action') {
                return ['item_not_found'];
            }

            if ($held->state === 'given') {
                $order = $held->order;

                return [];
            }

            if ($held->state !== 'proposed' || $held->words === null) {
                return ['this_cannot_happen_now'];
            }

            $to = match (true) {
                $held->to_user_id !== null => ($person = OfficesInReach::person($held->to_user_id, (int) $office->id)) === null ? null : Assignee::person($person),
                default => ($employee = WorkforceDeployment::query()->find($held->to_deployment_id)) === null ? null : Assignee::employee($employee),
            };
            $given = $this->board->give(new OrderDraft(
                title: mb_strimwidth($held->words, 0, 160, '…'), purpose: mb_substr($held->words, 0, 2000), to: $to, kind: 'follow_up', project: $this->stillTakes($row, $office), meeting: (int) $row->id,
                input: ['question' => mb_substr($held->words, 0, 4000)], expects: ['result' => self::says('expects', $by)], dueOn: $held->due_on?->toDateString(), key: "meeting:{$row->id}:action:{$held->id}",
            ), ActingFor::person($by, $office));

            if ($given->order === null) {
                return $given->problems;
            }

            $order = $given->order;
            $held->update(['state' => 'given', 'order_id' => $order->id, 'lock_version' => $held->lock_version + 1]);

            return [];
        });

        return [$order, $problems];
    }

    /** @return list<string> takes back what somebody laid before it themselves and nobody acted on; what waits of somebody who is gone also by whoever leads it */
    public function takeBack(M $meeting, Item $item, User $by): array
    {
        return $this->change($meeting, $by, 'take_back', null, static function (M $row, WorkforceOffice $office) use ($item, $by): array {
            $held = Item::query()->where('meeting_id', $row->id)->lockForUpdate()->find($item->id);
            $isTheirs = $held?->by_user_id === (int) $by->id;

            if ($held === null || (! $isTheirs && (MeetingRights::of($row, $by, $office)->whyNot('take_back_for_another') !== null || ! Minutes::isLeftBehind($held)))) {
                return ['item_not_found'];
            }

            if (! in_array($held->state, $isTheirs ? ['noted', 'open', 'proposed'] : ['open', 'proposed'], true)) {
                return ['this_cannot_happen_now'];
            }

            $held->update(['state' => 'withdrawn', 'lock_version' => $held->lock_version + 1]);

            // A question is answered for as long as an answer to it stands.
            if ($held->answers_id !== null && ! Item::query()->whateverItNeeds()->where(['meeting_id' => $row->id, 'answers_id' => $held->answers_id])->where('state', '<>', 'withdrawn')->exists()) {
                Item::query()->whateverItNeeds()->where(['kind' => 'question', 'state' => 'answered'])->whereKey($held->answers_id)->increment('lock_version', 1, ['state' => 'open']);
            }

            return [];
        });
    }

    /**
     * More people, or another employee with something to find out. Before it begins or while it runs.
     *
     * @param  list<int>  $people
     * @param  array<int, string>  $employees
     * @return list<string>
     */
    public function invite(M $meeting, User $by, array $people, array $employees): array
    {
        return $this->change($meeting, $by, $employees === [] ? 'invite' : ($meeting->state === M::OPEN ? 'ask_an_employee' : 'invite'), null, function (M $row, WorkforceOffice $office) use ($by, $people, $employees): array {
            $problems = [...$this->whoIsNotThere($people, array_keys($employees), $office), ...($this->tooMany($row, $people, $employees) ? ['too_many_in_a_meeting'] : [])];

            if ($problems !== []) {
                return $problems;
            }

            foreach ($people as $person) {
                $part = Part::query()->firstOrCreate(['office_id' => $office->id, 'meeting_id' => $row->id, 'user_id' => $person]);
                $part->wasRecentlyCreated && $this->notices->ofAMeeting($row, $office, $person, $row->state === M::OPEN ? 'open' : 'planned', $by);
            }

            foreach ($employees as $employee => $asked) {
                $part = Part::query()->firstOrCreate(['office_id' => $office->id, 'meeting_id' => $row->id, 'deployment_id' => $employee], ['asked_for' => self::askedFor($asked)]);

                // One whose work is not begun can be asked otherwise. What it works on already is changed there.
                if (! $part->wasRecentlyCreated && $part->order_id === null) {
                    $part->update(['asked_for' => self::askedFor($asked), 'why_not' => null]);
                } elseif (! $part->wasRecentlyCreated) {
                    return ['it_works_on_that_already'];
                }
            }

            $row->state === M::OPEN && $employees !== [] && $this->askTheEmployees($row, $office, $by);

            return [];
        });
    }

    /** @return list<string> */
    public function end(M $meeting, User $by): array
    {
        return $this->change($meeting, $by, 'end', null, function (M $row, WorkforceOffice $office) use ($by): array {
            $this->over($row, $office, M::ENDED, Actor::person($by));

            foreach (Part::query()->where('meeting_id', $row->id)->whereNotNull('user_id')->whereNull('joined_at')->pluck('user_id') as $away) {
                $this->notices->ofAMeeting($row, $office, (int) $away, 'was_held', $by);
            }

            return [];
        });
    }

    /** @return list<string> */
    public function callOff(M $meeting, User $by, string $why, int $seen): array
    {
        return $this->change($meeting, $by, 'call_off', $seen, function (M $row, WorkforceOffice $office) use ($by, $why): array {
            $row->update(['state' => M::CALLED_OFF, 'ended_at' => now(), 'why' => $why]);
            $this->tellThem($row, $office, 'called_off', $by);

            return [];
        });
    }

    /** @return list<string> whoever leads it says that the minutes are right, as they were shown */
    public function confirm(M $meeting, User $by, string $digest): array
    {
        return $this->change($meeting, $by, 'confirm', null, static function (M $row) use ($by, $digest): array {
            if (! hash_equals(Minutes::digest($row), $digest)) {
                return [self::CHANGED];
            }

            $row->update(['confirmed_digest' => $digest, 'confirmed_by' => $by->id, 'confirmed_at' => now()]);

            return [];
        });
    }

    /** One nobody did anything in for long is over. It says that it went quiet and not that somebody ended it. */
    public function wentQuiet(M $meeting, WorkforceOffice $office): void
    {
        DB::transaction(function () use ($meeting, $office): void {
            $this->hold($office);
            $row = M::query()->lockForUpdate()->find($meeting->id);
            $row?->state === M::OPEN && $row->last_did_at < self::quietSince() && $this->over($row, $office, M::WENT_QUIET, Actor::platform());
        });
    }

    /** The moment before which somebody has to have done something last for a meeting to be over by itself. */
    public static function quietSince(): CarbonImmutable
    {
        return now()->toImmutable()->subMinutes((int) config('premier.workforce.talk.quiet_minutes'));
    }

    /** @param  Closure(M, WorkforceOffice): list<string>  $work */
    private function change(M $meeting, User $by, string $act, ?int $seen, Closure $work): array
    {
        $office = WorkforceOffice::query()->findOrFail($meeting->office_id);
        $problems = [];

        DB::beginTransaction();

        try {
            $this->hold($office);
            $row = M::query()->lockForUpdate()->findOrFail($meeting->id);
            $why = MeetingRights::of($row, $by, $office)->whyNot($act);
            $problems = match (true) {
                $seen !== null && $row->lock_version !== $seen && $why !== 'not_yours_to_do' => [self::CHANGED],
                $why !== null => [$why],
                default => $work($row, $office),
            };

            if ($problems === []) {
                // Whatever somebody does in it keeps it going, and whoever does it is there.
                $row->update(['lock_version' => $row->lock_version + 1] + ($row->state === M::OPEN ? ['last_did_at' => now()] : []));
                $row->state === M::OPEN && Part::query()->where(['meeting_id' => $row->id, 'user_id' => $by->id])->whereNotNull('joined_at')->whereNull('left_at')->update(['last_did_at' => now()]);
                in_array($act, ['write', 'take_back', 'decide', 'give', 'join', 'leave'], true) || $this->wrote($act, $row, $office, $by);
            }

            $problems === [] ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $meeting->refresh();

        return $problems;
    }

    private function begin(M $meeting, WorkforceOffice $office, User $by): void
    {
        $meeting->update(['state' => M::OPEN, 'opened_at' => now(), 'last_did_at' => now(), 'room' => $this->freeRoom($office, $meeting->people()->count())]);
        $this->events->tell($office, new OfficeEvent(EventType::MeetingOpened, Actor::person($by), meeting: (int) $meeting->id, department: $meeting->department_id, facts: ['kind' => $meeting->kind, 'people' => $meeting->people()->count()]));
        $this->askTheEmployees($meeting, $office, $by);
    }

    /** Each employee gets its part as a piece of work, once. Why one did not is kept beside its name. */
    private function askTheEmployees(M $meeting, WorkforceOffice $office, User $by): void
    {
        $sources = array_values(array_map(static fn (array $one): array => ['type' => $one['kind'], 'id' => $one['id']], $meeting->evidence));
        // Results laid before the meeting are given to each as what it works with, and the rest is named to it.
        $results = array_column(array_filter($meeting->evidence, static fn (array $one): bool => $one['kind'] === 'result'), 'id');
        $resultsOf = $results === [] ? [] : WorkforceDeliverable::query()->whereKey($results)->orderBy('order_id')->distinct()->pluck('order_id')->map(intval(...))->all();

        foreach (Part::query()->where('meeting_id', $meeting->id)->whereNotNull('deployment_id')->whereNull('order_id')->with(['deployment.employee', 'deployment.version', 'deployment.responsible', 'deployment.office', 'deployment.department'])->get() as $part) {
            $asked = $part->asked_for ?? $meeting->aim;
            $given = $this->board->give(new OrderDraft(
                title: mb_strimwidth($meeting->subject, 0, 200, '…'), purpose: mb_substr($meeting->aim, 0, 2000), to: Assignee::employee($part->deployment), kind: 'collaborative', project: $this->stillTakes($meeting, $office), meeting: (int) $meeting->id,
                input: ['question' => mb_substr($asked, 0, 4000)], expects: ['result' => self::says('expects', $by)], sources: $sources, limits: $meeting->limits, resultsOf: $resultsOf, key: "meeting:{$meeting->id}:part:{$part->id}",
            ), ActingFor::person($by, $office));
            $part->update(['order_id' => $given->order?->id, 'why_not' => $given->problems[0] ?? null]);
        }
    }

    private function over(M $row, WorkforceOffice $office, string $outcome, Actor $by): void
    {
        $row->update(['state' => M::ENDED, 'outcome' => $outcome, 'ended_at' => now(), 'room' => null]);

        // Whoever ends it closes it for all who are in it. Where nobody did, each was there until what they did last.
        foreach (Part::query()->where('meeting_id', $row->id)->whereNotNull('joined_at')->whereNull('left_at')->get() as $part) {
            $part->leaves($outcome === M::WENT_QUIET ? ($part->last_did_at ?? $part->joined_at) : now()->toImmutable());
        }

        // What was said is kept of those who agreed to it. Decisions, actions, options and questions are the outcome and stay.
        $agreed = Part::query()->where('meeting_id', $row->id)->where('agrees_to_keep', true)->pluck('user_id');
        Item::query()->whateverItNeeds()->where('meeting_id', $row->id)->where('kind', 'said')->whereNotNull('words')->whereNotIn('by_user_id', $row->keeps_words ? $agreed : [])->update(['words' => null, 'words_gone_at' => now()]);

        $of = static fn (string $kind, array $states): int => Item::query()->whateverItNeeds()->where(['meeting_id' => $row->id, 'kind' => $kind])->whereIn('state', $states)->count();
        $this->events->tell($office, new OfficeEvent(EventType::MeetingEnded, $by, meeting: (int) $row->id, department: $row->department_id, facts: ['kind' => $row->kind, 'outcome' => $outcome, 'decisions' => $of('decision', ['approved']), 'tasks' => $of('action', ['given'])]));
    }

    /** @return list<string> */
    private function problems(MeetingDraft $draft, ActingFor $by): array
    {
        $about = $draft->about;
        $personal = $by->deployment?->isPersonal() === true;

        return array_keys(array_filter([
            'not_permitted' => ! $by->isAnEmployee() && ! OfficesInReach::holdsFor($by->user, Permissions::WORKFORCE_ASSIGN, $by->office),
            'the_office_rests' => ! $this->switch->worksFor($by->office),
            'kind_not_known' => ! in_array($draft->kind, M::KINDS, true),
            'say_what_it_is_about' => trim($draft->subject) === '' || mb_strlen(trim($draft->subject)) > 200,
            'say_what_it_is_for' => trim($draft->aim) === '' || mb_strlen($draft->aim) > 2000,
            'agenda_too_long' => count($draft->agenda) > 20 || array_any($draft->agenda, static fn (string $one): bool => trim($one) === '' || mb_strlen($one) > 300),
            'that_moment_is_over' => $draft->startsAt?->isPast() === true,
            'an_assistant_speaks_for_nobody' => $personal,
            'order_not_found' => $about !== null && $about[0] === 'order' && ! WorkforceOrder::query()->seenBy($by->user)->where('office_id', $by->office->id)->whereKey($about[1])->exists(),
            'an_employee_speaks_of_its_own_work' => $by->isAnEmployee() && ($about === null || $about[0] !== 'order' || $by->order === null || $about[1] !== (int) $by->order->id),
            'department_not_found' => $about !== null && $about[0] === 'department' && ! WorkforceDepartment::query()->where('office_id', $by->office->id)->whereKey($about[1])->exists(),
            'project_not_found' => $about !== null && $about[0] === 'project' && ! $this->projects->isThere($about[1], $by->office),
            'too_many_in_a_meeting' => count($draft->people) + count($draft->employees) + 1 > (int) config('premier.workforce.talk.people_in_a_meeting'),
            'nobody_is_asked_in' => ! $by->isAnEmployee() && $draft->people === [] && $draft->employees === [],
        ])) ?: [...$this->whoIsNotThere($draft->people, array_keys($draft->employees), $by->office), ...$this->references->problems($draft->evidence, $by)];
    }

    /** The project the meeting is about, as long as work can be added to it. What follows from one that is over stands by itself. */
    private function stillTakes(M $meeting, WorkforceOffice $office): ?int
    {
        return $meeting->project_id !== null && $this->projects->takesWork($meeting->project_id, $office) ? $meeting->project_id : null;
    }

    /**
     * @param  list<int>  $people
     * @param  list<int>  $employees
     * @return list<string>
     */
    private function whoIsNotThere(array $people, array $employees, WorkforceOffice $office): array
    {
        $found = $employees === [] ? 0 : WorkforceDeployment::query()->where('office_id', $office->id)->whereKey($employees)->whereNull('person_allows')->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->count();

        return array_keys(array_filter([
            // The same words for whoever is not known and whoever may not enter: a list of who is asked in betrays nobody.
            'person_not_of_the_office' => array_any($people, static fn (int $one): bool => ($person = OfficesInReach::person($one, (int) $office->id)) === null || ! OfficesInReach::reaches($person, $office)),
            'employee_not_at_work' => $found !== count($employees),
        ]));
    }

    private function tooMany(M $meeting, array $people, array $employees): bool
    {
        return $meeting->people()->count() + count($people) + count($employees) > (int) config('premier.workforce.talk.people_in_a_meeting');
    }

    private function isOfTheOffice(Assignee $to, WorkforceOffice $office, User $by): bool
    {
        return $to->person !== null ? OfficesInReach::reaches($to->person, $office)
            : (int) $to->employee?->office_id === (int) $office->id && $to->employee->isSetToWork() && ! $to->employee->isPersonal();
    }

    /** A room for meetings that nobody uses now: the smallest that has a chair for each, or else the largest. */
    private function freeRoom(WorkforceOffice $office, int $people): ?string
    {
        $taken = M::query()->where(['office_id' => $office->id, 'state' => M::OPEN])->whereNotNull('room')->pluck('room')->all();
        $furniture = Catalogue::furniture();
        $rooms = [];

        foreach ($this->seats->of($office)['layout']['floors'] ?? [] as $floor) {
            foreach ($floor['rooms'] ?? [] as $room) {
                if (in_array($room['kind'] ?? null, ['meeting', 'board'], true) && ! in_array($room['id'], $taken, true)) {
                    $rooms[(string) $room['id']] = array_sum(array_map(static fn (array $piece): int => count($furniture[$piece['kind']]['seats'] ?? []), $room['pieces'] ?? []));
                }
            }
        }

        asort($rooms);

        return array_find_key($rooms, static fn (int $seats): bool => $seats >= $people) ?? array_key_last($rooms);
    }

    private function partOf(M $meeting, User $person): Part
    {
        return Part::query()->where('meeting_id', $meeting->id)->where('user_id', $person->id)->firstOrFail();
    }

    private function present(M $meeting): int
    {
        return Part::query()->where('meeting_id', $meeting->id)->whereNotNull('joined_at')->whereNull('left_at')->count();
    }

    private function tellThem(M $meeting, WorkforceOffice $office, string $what, User $by): void
    {
        foreach (Part::query()->where('meeting_id', $meeting->id)->whereNotNull('user_id')->pluck('user_id') as $person) {
            $this->notices->ofAMeeting($meeting, $office, (int) $person, $what, $by);
        }
    }

    private static function askedFor(string $words): ?string
    {
        return trim($words) === '' ? null : Redactor::string(trim($words));
    }

    /** @param  array<string, mixed>  $changes */
    private function wrote(string $what, M $meeting, WorkforceOffice $office, ?User $by, array $changes = []): void
    {
        $this->trail->write('workforce.meeting.'.$what, $office, $meeting, $by, ['state' => ['before' => null, 'after' => $meeting->state]] + $changes);
    }

    private static function says(string $key, User $by): string
    {
        return (string) __('workforce_talk.'.$key, locale: $by->locale === 'en' ? 'en' : 'ar');
    }

    /** What is done to the meetings of one office is done one after the other. */
    private function hold(WorkforceOffice $office): void
    {
        DB::select('select pg_advisory_xact_lock(?, ?)', [crc32('workforce_meetings') % 2_000_000_000, (int) $office->id]);
    }
}
