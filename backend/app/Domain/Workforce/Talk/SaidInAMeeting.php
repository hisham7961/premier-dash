<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Models\User;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceOffice;

/**
 * What a person writes in a meeting out of the one conversation. It is laid before the meeting as they wrote it; a
 * question is laid before it as a question, with what the employees have given so far. Whoever has not joined is told
 * what there is, and nothing of theirs is written down.
 */
final readonly class SaidInAMeeting
{
    public function __construct(private MeetingDesk $desk) {}

    public function say(WorkforceMeeting $meeting, WorkforceOffice $office, User $by, string $words, Reply $reply): Reply
    {
        $isAQuestion = preg_match('/[?؟]\s*$/u', $words) === 1;

        if (MeetingRights::of($meeting, $by, $office)->whyNot('write') === null) {
            [$put, $problems] = $this->desk->put($meeting, $by, ['kind' => $isAQuestion ? 'question' : 'said', 'words' => $words]);

            if ($put === null) {
                $reply->say('not_kept', ['why' => $reply->in(TalkWords::both($problems[0]))]);
            } else {
                $reply->say($isAQuestion ? 'asked_in_meeting' : ($meeting->keeps_words ? 'said_in_meeting' : 'said_and_forgotten'));
            }

            if (! $isAQuestion) {
                return $reply;
            }
        } else {
            $reply->say('join_first');
        }

        $gave = array_filter(Minutes::of($meeting, $by)['employees'], static fn (array $one): bool => $one['gave'] !== null);

        if ($gave === []) {
            return $reply->say('nothing_given_yet');
        }

        foreach ($gave as $one) {
            $name = $reply->in(['en' => $one['who']['name'], 'ar' => $one['who']['name_ar']]);

            if ($one['gave']['withheld']) {
                $reply->say('result_withheld', ['title' => $name]);

                continue;
            }

            $reply->say('gave', ['name' => $name])->list(array_map($reply->in(...), array_slice($one['gave']['lines'], 0, 3)))
                ->from('workforce_result', $one['gave']['result'], $name, $one['gave']['to'], $office->companyIds()[0]);
            $reply->restsOn = [...$reply->restsOn, ...$one['gave']['needs']];
        }

        return $reply;
    }
}
