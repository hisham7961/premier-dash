<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Orders\OrderList;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMessage;
use App\Models\WorkforceMessageRead;
use App\Models\WorkforceOffice;

/**
 * A question of one person to the assistant that works for them. What waits, who wrote and what is planned it answers
 * out of records. For the rest a model is asked as with any question, and reads no more than the person allowed their
 * assistant. It approves nothing and writes to nobody in their name.
 */
final readonly class WithTheirAssistant
{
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
        $entity = $office->companyIds()[0];
        [$found, $isMore] = [0, false];

        foreach (OrderList::waitingFor($person) as $what => $orders) {
            $orders->where('workforce_orders.office_id', $office->id);
            $all = (clone $orders)->count();
            $isMore = $isMore || (clone $orders)->whateverItNeeds()->count() > $all;

            if ($all === 0) {
                continue;
            }

            $found += $all;
            $some = $orders->orderByRaw('due_on nulls last')->orderByDesc('id')->limit(WithAnEmployee::TOLD)->get();
            $due = static fn (array $one): string => $one['due_on'] === null ? '' : ' ('.$reply->in(TalkWords::say('talk.due', ['day' => $one['due_on']])).')';
            $reply->say('waits_'.$what)->list(WithAnEmployee::cite($reply, $some, $person, $entity, $due))->andMore($all - $some->count());
        }

        $found === 0 && ! $isMore && $reply->say('nothing_waits');

        return $isMore ? $reply->say($found === 0 ? 'none_open_to_me' : 'more_not_open_to_me') : $reply;
    }

    private function messages(User $person, WorkforceOffice $office, Reply $reply): Reply
    {
        // The same messages that the inbox of the person counts, as far as they are open to the assistant.
        $unread = MessageList::openTo($person)->where('office_id', $office->id)->whereIn('id', WorkforceMessageRead::query()->where('user_id', $person->id)->whereNull('read_at')->select('message_id'));
        $all = (clone $unread)->count();
        $isMore = (clone $unread)->whateverItNeeds()->count() > $all;

        if ($all === 0) {
            return $reply->say($isMore ? 'none_open_to_me' : 'no_messages');
        }

        $some = $unread->with(['fromPerson:id,name', 'fromEmployee.employee'])->orderByDesc('id')->limit(WithAnEmployee::TOLD)->get();
        // Their words stand in this answer from now on. Whoever reads it again has to hold what they ask for.
        $reply->restsOn = [...$reply->restsOn, ...$some->pluck('needs')->flatten()->all(),
            ...MeetingRights::behindWork($some->pluck('order_id')->filter()->unique()->values()->all(), $person), ...MeetingRights::behindMeetings($some->pluck('meeting_id')->filter()->unique()->values()->all(), $person)];
        $reply->say('messages', ['number' => $all])->list($some->map(static function (WorkforceMessage $one) use ($reply): string {
            $from = $one->fromEmployee?->employee;

            return ($from === null ? (string) $one->fromPerson?->name : $reply->in(['en' => (string) $from->name_en, 'ar' => (string) $from->name_ar])).': '.mb_strimwidth((string) $one->words, 0, 160, '…');
        })->values()->all())->andMore($all - $some->count());

        return $isMore ? $reply->say('more_not_open_to_me') : $reply;
    }

    private function meetings(User $person, WorkforceOffice $office, Reply $reply): Reply
    {
        $meetings = WorkforceMeeting::query()->where('office_id', $office->id)->whereIn('state', [WorkforceMeeting::PLANNED, WorkforceMeeting::OPEN])
            ->whereHas('people', static fn ($its) => $its->where('user_id', $person->id));
        $all = (clone $meetings)->count();
        $coming = $meetings->orderByRaw("case when state = 'open' then 0 else 1 end")->orderByRaw('starts_at nulls last')->limit(WithAnEmployee::TOLD)->get();

        if ($coming->isEmpty()) {
            return $reply->say('no_meetings');
        }

        $zone = app(OfficeClock::class)->zone($office);
        $reply->say('meetings', ['number' => $all])->list($coming->map(static fn (WorkforceMeeting $one): string => $one->subject.' ('.($one->state === WorkforceMeeting::OPEN ? $reply->in(TalkWords::say('talk.runs_now')) : (string) $one->starts_at?->setTimezone($zone)->format('Y-m-d H:i')).')')->all())->andMore($all - $coming->count());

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
