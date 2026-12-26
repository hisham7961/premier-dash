<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Support\Redactor;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Projects;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\OrderGraph;
use App\Domain\Workforce\Orders\OrderRights;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMessage;
use App\Models\WorkforceMessageRead;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRunStep;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of messages between employees and people of one office. Each is about a piece of work, a project, a
 * department or a meeting. A request is a piece of work on the one board, with its limits, and what comes of it is the
 * result there: nobody writes an answer by itself, so two employees can never keep each other busy.
 *
 * Nothing leaves the office, and nobody outside can be named.
 */
final readonly class Messages
{
    public function __construct(
        private Capabilities $capabilities,
        private WorkforceSwitch $switch,
        private WhatItPointsTo $references,
        private OrderBoard $board,
        private Projects $projects,
        private OfficeEvents $events,
        private OfficeTrail $trail,
        private TalkNotices $notices,
    ) {}

    /** @return array{0: WorkforceMessage|null, 1: list<string>} */
    public function send(MessageDraft $draft, ActingFor $by): array
    {
        $key = $draft->key === null ? null : substr(hash('sha256', json_encode([$by->actor(), $draft->key], JSON_THROW_ON_ERROR)), 0, 64);

        if ($by->isAnEmployee()) {
            // A word to the person it works for is a notice. Writing to anybody else is a message, and takes a level more.
            $tells = $draft->kind === 'note' && $draft->mentions === [] && $draft->to?->person !== null && (int) $draft->to->person->id === (int) $by->user->id;
            $verdict = $this->capabilities->of($by, $tells ? 'notify' : 'send_message');

            if (! $verdict->allowed) {
                return [null, [(string) $verdict->why]];
            }
        }

        return DB::transaction(function () use ($draft, $by, $key): array {
            // Two clicks at once are one message, and a count is not passed by many at once.
            DB::select('select pg_advisory_xact_lock(?, ?)', [crc32('workforce_messages') % 2_000_000_000, (int) $by->office->id]);

            if ($key !== null && ($there = WorkforceMessage::query()->whateverItNeeds()->where(['office_id' => $by->office->id, 'dedupe_key' => $key])->first()) !== null) {
                return [$there, []];
            }

            $answered = $draft->answers === null ? null : WorkforceMessage::query()->where('office_id', $by->office->id)->find($draft->answers);
            [$about, $problems] = $this->about($draft->about, $by);
            $problems = [...$problems, ...$this->problems($draft, $by, $about), ...($draft->answers !== null && $answered === null ? ['message_not_found'] : [])];

            if ($problems !== []) {
                return [null, array_values(array_unique($problems))];
            }

            $people = $this->whoIsTold($draft, $by, $about, $answered);

            if (! $this->isOpenToAll(array_keys($people), $draft, $by)) {
                return [null, ['not_open_to_all_of_them']];
            }

            [$asked, $problems] = $draft->kind === WorkforceMessage::REQUEST ? $this->ask($draft, $by, $about) : [null, []];

            if ($problems !== []) {
                return [null, $problems];
            }

            $message = WorkforceMessage::query()->create([
                'office_id' => $by->office->id, 'kind' => $draft->kind, WorkforceMessage::ABOUT[$draft->about[0]] => $draft->about[1],
                'from_user_id' => $by->isAnEmployee() ? null : $by->user->id, 'from_deployment_id' => $by->deployment?->id, 'on_behalf_of' => $by->user->id,
                'to_user_id' => $draft->to?->person?->id, 'to_deployment_id' => $draft->to?->employee?->id, 'answers_id' => $answered?->id,
                'words' => Redactor::string(trim($draft->words)), 'refs' => array_map(static fn (array $one): array => ['kind' => $one['kind'], 'id' => (int) $one['id']], $draft->refs),
                'needs' => $this->needs($by, $answered), 'asked_order_id' => $asked?->id, 'dedupe_key' => $key, 'created_at' => now(),
            ]);
            $this->putInTheInboxes($message, $people, $by);
            $this->events->tell($by->office, new OfficeEvent(EventType::MessageSent, $by->actor(), deployment: $message->to_deployment_id ?? $message->from_deployment_id, order: $message->order_id, meeting: $message->meeting_id, department: $message->department_id, facts: ['message' => (int) $message->id, 'kind' => $message->kind]));
            $by->isAnEmployee() || $this->trail->write('workforce.message.sent', $by->office, $message, $by->user, ['kind' => ['before' => null, 'after' => $message->kind], 'references' => ['before' => null, 'after' => count($draft->refs)]]);

            return [$message, []];
        });
    }

    /** Somebody opened it. What they did not receive is not marked for them. */
    public function read(User $person, int ...$messages): void
    {
        WorkforceMessageRead::query()->where('user_id', $person->id)->whereIn('message_id', $messages)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /**
     * @param  array{0: string, 1: int}  $about
     * @return array{0: WorkforceOrder|null, 1: list<string>} the piece of work, where it is one
     */
    private function about(array $about, ActingFor $by): array
    {
        [$what, $id] = $about;

        // An employee speaks of the work it does and of nothing else.
        if ($by->isAnEmployee() && ($what !== 'order' || $by->order === null || ! in_array($id, [(int) $by->order->id, ...array_map(static fn (WorkforceOrder $one): int => (int) $one->id, OrderGraph::above($by->order))], true))) {
            return [null, ['an_employee_speaks_of_its_own_work']];
        }

        $order = $what === 'order' ? WorkforceOrder::query()->seenBy($by->user)->where('office_id', $by->office->id)->find($id) : null;
        $isThere = match ($what) {
            'order' => $order !== null,
            'project' => $this->projects->takesWork($id, $by->office) || WorkforceOrder::query()->where(['office_id' => $by->office->id, 'project_id' => $id])->exists(),
            'department' => WorkforceDepartment::query()->where('office_id', $by->office->id)->whereNull('archived_at')->whereKey($id)->exists(),
            'meeting' => MeetingRights::openTo($by->user)->where('office_id', $by->office->id)->whereKey($id)->exists(),
            default => false,
        };

        return [$order, $isThere ? [] : ['say_what_it_is_about']];
    }

    /** @return list<string> */
    private function problems(MessageDraft $draft, ActingFor $by, ?WorkforceOrder $about): array
    {
        $to = $draft->to;
        $words = trim($draft->words);
        $mine = $to !== null && ($by->isAnEmployee() ? (int) $to->employee?->id === (int) $by->deployment->id && $to->employee !== null : (int) $to->person?->id === (int) $by->user->id && $to->person !== null);

        return array_keys(array_filter([
            'the_office_rests' => ! $this->switch->worksFor($by->office),
            'kind_not_known' => ! in_array($draft->kind, WorkforceMessage::KINDS, true),
            'write_something' => $words === '' || mb_strlen($words) > (int) config('premier.workforce.talk.words'),
            'you_write_to_yourself' => $mine,
            'say_who_is_asked' => $draft->kind === WorkforceMessage::REQUEST && $to === null,
            'receiver_not_found' => $to !== null && ! $this->receives($to, $by),
            // It prepares and reminds. It is not the person, and nobody hears from it in their place.
            'an_assistant_speaks_for_nobody' => $by->deployment?->isPersonal() === true && $to !== null && (int) $to->person?->id !== (int) $by->user->id && ! ($draft->kind === WorkforceMessage::REQUEST && $to->employee !== null),
            'mention_not_found' => array_any($draft->mentions, fn (int $one): bool => ($person = OfficesInReach::person($one, (int) $by->office->id)) === null || ! OfficesInReach::reaches($person, $by->office)),
            'too_many_mentions' => count($draft->mentions) > (int) config('premier.workforce.talk.mentions'),
            'this_piece_of_work_said_enough' => $by->isAnEmployee() && $about !== null && WorkforceMessage::query()->whateverItNeeds()->where(['office_id' => $by->office->id, 'from_deployment_id' => $by->deployment->id, 'order_id' => $about->id])->count() >= (int) config('premier.workforce.talk.of_an_employee_about_one_order'),
        ])) ?: $this->references->problems($draft->refs, $by);
    }

    private function receives(Assignee $to, ActingFor $by): bool
    {
        return $to->person !== null
            ? OfficesInReach::reaches($to->person, $by->office)
            : (int) $to->employee?->office_id === (int) $by->office->id && $to->employee->state !== WorkforceDeployment::RETIRED && (! $to->employee->isPersonal() || (int) $to->employee->employee?->for_user_id === (int) $by->user->id);
    }

    /** @return array{0: WorkforceOrder|null, 1: list<string>} */
    private function ask(MessageDraft $draft, ActingFor $by, ?WorkforceOrder $about): array
    {
        // The title of the work and what it is asked for are read by more than the one it was written to.
        $words = Redactor::string(trim($draft->words));
        $parent = $by->order ?? $about;

        if ($about !== null && ! $by->isAnEmployee()) {
            $why = OrderRights::of($about, $by->user, $by->office)->whyNot('add_part');

            if ($why === OrderRights::NOT_YOURS) {
                return [null, ['not_yours_to_give']];
            }

            // Work that is over takes no further part. What is asked because of it is work of its own.
            $parent = $why === null ? $about : null;
        }

        $given = $this->board->give(new OrderDraft(
            title: mb_strimwidth(preg_replace('/\s+/u', ' ', $words) ?? $words, 0, 160, '…'), purpose: mb_substr($words, 0, 2000), to: $draft->to,
            kind: $by->isAnEmployee() ? 'delegated' : ($parent === null ? 'direct' : 'collaborative'), parent: $parent,
            project: $draft->about[0] === 'project' ? $draft->about[1] : null, meeting: $draft->about[0] === 'meeting' ? $draft->about[1] : null,
            input: ['question' => mb_substr($words, 0, 4000)], expects: ['result' => $draft->expects ?? (string) __('workforce_talk.expects', locale: $by->user->locale === 'en' ? 'en' : 'ar')],
            dueOn: $draft->dueOn, key: $draft->key === null ? null : 'message:'.hash('sha256', json_encode([$by->actor(), $draft->key], JSON_THROW_ON_ERROR)),
        ), $by);

        return [$given->order, $given->problems];
    }

    /**
     * What whoever reads the words has to hold. An employee may repeat what its work has read so far, and an answer what
     * it answers.
     *
     * @return list<string>
     */
    private function needs(ActingFor $by, ?WorkforceMessage $answered): array
    {
        $read = ! $by->isAnEmployee() || $by->order === null ? [] : [
            ...$by->order->needs,
            ...WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $by->order->id)->pluck('needs')->flatten()->all(),
            ...WorkforceRunStep::query()->where('office_id', $by->office->id)->whereHas('run', static fn ($run) => $run->where('order_id', $by->order->id))->pluck('rests_on')->flatten()->filter()->all(),
        ];

        return array_values(array_unique([...$read, ...($answered->needs ?? [])]));
    }

    /** @return array<int, string> why each person has it in their inbox, by their number */
    private function whoIsTold(MessageDraft $draft, ActingFor $by, ?WorkforceOrder $about, ?WorkforceMessage $answered): array
    {
        $people = array_fill_keys($draft->mentions, 'mention');

        // What an employee says to nobody in particular is for whoever answers for the work.
        if ($draft->to === null && $by->isAnEmployee()) {
            $people += [(int) ($about->responsible_user_id ?? $about->on_behalf_of) => 'team'];
        } elseif ($draft->to === null && $answered?->from_user_id !== null) {
            $people += [(int) $answered->from_user_id => 'team'];
        }

        if ($draft->to?->person !== null) {
            $people[(int) $draft->to->person->id] = 'to_you';
        }

        if (! $by->isAnEmployee()) {
            unset($people[(int) $by->user->id]);
        }

        return $people;
    }

    /**
     * Whether each of them will be able to open it: a message stands with what it is about, and opens where that does.
     *
     * @param  list<int>  $people
     */
    private function isOpenToAll(array $people, MessageDraft $draft, ActingFor $by): bool
    {
        [$what, $id] = $draft->about;
        $assistant = array_find([$by->deployment, $draft->to?->employee], static fn (?WorkforceDeployment $one): bool => $one?->isPersonal() === true);

        return array_all($people, static function (int $one) use ($what, $id, $assistant, $by): bool {
            $person = OfficesInReach::person($one, (int) $by->office->id);

            return $person !== null && ($assistant === null || (int) $assistant->employee?->for_user_id === $one) && match ($what) {
                'order' => WorkforceOrder::query()->whateverItNeeds()->seenBy($person)->whereKey($id)->exists(),
                'meeting' => MeetingRights::openTo($person)->whereKey($id)->exists(),
                default => true,
            };
        });
    }

    /** @param  array<int, string>  $people */
    private function putInTheInboxes(WorkforceMessage $message, array $people, ActingFor $by): void
    {
        foreach ($people as $person => $why) {
            $told = $this->notices->ofAMessage($message, $by, (int) $person);
            WorkforceMessageRead::query()->create(['office_id' => $message->office_id, 'message_id' => $message->id, 'user_id' => $person, 'why' => $why, 'told_at' => $told ? now() : null, 'created_at' => now()]);
        }
    }
}
