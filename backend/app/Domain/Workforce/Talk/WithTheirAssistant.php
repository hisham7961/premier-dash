<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Orders\OrderList;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMessageRead;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Support\Collection;

/**
 * A question of one person to the assistant that works for them. What waits, who wrote and what is planned it answers
 * out of records. For the rest a model is asked as with any question, and reads no more than the person allowed their
 * assistant. It approves nothing and writes to nobody in their name.
 */
final readonly class WithTheirAssistant
{
    /** What each part of what waits for them is called. */
    private const WAITS = ['asks_you', 'to_review', 'yours', 'stands_still'];

    public function __construct(private WithAnEmployee $employee) {}

    /** @return Reply|null null where a model is asked */
    public function answer(WorkforceDeployment $assistant, WorkforceOffice $office, User $person, string $question, Reply $reply): ?Reply
    {
        return match ($asked = Asked::in($question)) {
            Asked::Waiting, Asked::Doing => $this->waits($person, $office, $reply),
            Asked::Messages => $this->messages($person, $office, $reply),
            Asked::Meetings => $this->meetings($person, $office, $reply),
            Asked::WhoAreYou => $reply->say('assistant', ['name' => $reply->in(['en' => (string) $assistant->employee?->name_en, 'ar' => (string) $assistant->employee?->name_ar])])->say('assistant_may', ['number' => count($assistant->person_allows ?? [])]),
            default => match (true) {
                AiGateway::enabled() && AiGateway::probePassed() => null,
                $asked !== null => $this->employee->answer($assistant, $office, $person, $question, $reply),
                default => $this->withoutAModel($assistant, $office, $person, $question, $reply),
            },
        };
    }

    private function waits(User $person, WorkforceOffice $office, Reply $reply): Reply
    {
        $found = 0;

        foreach (OrderList::waitingFor($person) as $what => $orders) {
            /** @var Collection<int, WorkforceOrder> $some */
            $some = (clone $orders)->where('workforce_orders.office_id', $office->id)->orderByRaw('due_on nulls last')->orderByDesc('id')->limit(5)->get();

            if ($some->isEmpty() || ! in_array($what, self::WAITS, true)) {
                continue;
            }

            $found += $some->count();
            $lines = WhatItDoes::lines($some->loadMissing(['task' => static fn ($task) => $task->withoutGlobalScopes()]), $person);
            $reply->say('waits_'.$what)->list(array_map(static fn (array $one): string => $one['title'].($one['due_on'] === null ? '' : ' ('.$reply->in(TalkWords::say('talk.due', ['day' => $one['due_on']])).')'), $lines));

            foreach ($lines as $one) {
                $reply->from('workforce_order', $one['id'], $one['title'], $one['to'], $office->companyIds()[0]);
            }
        }

        return $found === 0 ? $reply->say('nothing_waits') : $reply;
    }

    private function messages(User $person, WorkforceOffice $office, Reply $reply): Reply
    {
        $unread = WorkforceMessageRead::query()->where(['office_id' => $office->id, 'user_id' => $person->id])->whereNull('read_at')->with(['message.fromPerson:id,name', 'message.fromEmployee.employee'])->orderByDesc('id')->limit(5)->get()->filter(static fn (WorkforceMessageRead $one): bool => $one->message !== null);

        return $unread->isEmpty() ? $reply->say('no_messages') : $reply->say('messages', ['number' => $unread->count()])->list($unread->map(static function (WorkforceMessageRead $one) use ($reply): string {
            $from = $one->message->fromEmployee?->employee;

            return ($from === null ? (string) $one->message->fromPerson?->name : $reply->in(['en' => (string) $from->name_en, 'ar' => (string) $from->name_ar])).': '.mb_strimwidth((string) $one->message->words, 0, 160, '…');
        })->values()->all());
    }

    private function meetings(User $person, WorkforceOffice $office, Reply $reply): Reply
    {
        $coming = WorkforceMeeting::query()->where('office_id', $office->id)->whereIn('state', [WorkforceMeeting::PLANNED, WorkforceMeeting::OPEN])
            ->whereHas('people', static fn ($its) => $its->where('user_id', $person->id))->orderByRaw("case when state = 'open' then 0 else 1 end")->orderByRaw('starts_at nulls last')->limit(5)->get();

        if ($coming->isEmpty()) {
            return $reply->say('no_meetings');
        }

        $zone = app(OfficeClock::class)->zone($office);
        $reply->say('meetings', ['number' => $coming->count()])->list($coming->map(static fn (WorkforceMeeting $one): string => $one->subject.' ('.($one->state === WorkforceMeeting::OPEN ? $reply->in(TalkWords::say('talk.runs_now')) : (string) $one->starts_at?->setTimezone($zone)->format('Y-m-d H:i')).')')->all());

        foreach ($coming as $one) {
            $reply->from('workforce_meeting', (int) $one->id, $one->subject, MeetingRights::page($one), $office->companyIds()[0]);
        }

        return $reply;
    }

    private function withoutAModel(WorkforceDeployment $assistant, WorkforceOffice $office, User $person, string $question, Reply $reply): Reply
    {
        $reply->say('no_model');
        $this->employee->offer($assistant, $office, $person, $question, $reply);

        return $reply;
    }
}
