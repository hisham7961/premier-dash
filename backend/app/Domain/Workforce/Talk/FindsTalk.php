<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\Contracts\Searched;
use App\Domain\Workforce\Search\FoundGroup;
use App\Models\User;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMessage;
use App\Models\WorkforceOffice;

/** Meetings by what they are about and what they are for, and messages by their words, of those the reader may open. */
final readonly class FindsTalk implements Searched
{
    public function find(WorkforceOffice $office, User $reader, string $words, int $most): array
    {
        $like = '%'.addcslashes($words, '\\%_').'%';
        $meetings = MeetingRights::openTo($reader)->where('office_id', $office->id)->where(static fn ($any) => $any->where('subject', 'ilike', $like)->orWhere('aim', 'ilike', $like));
        $messages = MessageList::openTo($reader)->where('office_id', $office->id)->where('words', 'ilike', $like);
        $groups = [];

        if (($total = $meetings->count()) > 0) {
            $groups[] = new FoundGroup('meetings', TalkWords::say('found.meetings'), $total, $meetings->orderByDesc('id')->limit($most)->get()->map(static fn (WorkforceMeeting $one): array => [
                'id' => (int) $one->id, 'title' => $one->subject, 'to' => MeetingRights::page($one), 'subtitle' => (string) __('workforce_talk.words.meeting.'.$one->state),
            ])->all());
        }

        if (($total = $messages->count()) > 0) {
            $groups[] = new FoundGroup('messages', TalkWords::say('found.messages'), $total, $messages->orderByDesc('id')->limit($most)->get()->map(static fn (WorkforceMessage $one): array => [
                'id' => (int) $one->id, 'title' => mb_strimwidth((string) $one->words, 0, 120, '…'), 'to' => '/workforce/messages/'.$one->id.'?office='.$one->office_id, 'subtitle' => (string) __('workforce_talk.words.message.'.$one->kind),
            ])->all());
        }

        return $groups;
    }
}
