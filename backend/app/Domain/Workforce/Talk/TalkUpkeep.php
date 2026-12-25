<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Ai\Chat\ConversationsKept;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMeetingItem;
use App\Models\WorkforceMessage;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;

/**
 * What time does to what was said in an office: a meeting nobody did anything in is over, and words go when those of a
 * conversation would. That there was a message, from whom and about what, stays with the work.
 */
final readonly class TalkUpkeep
{
    public function __construct(private MeetingDesk $desk, private ConversationsKept $kept) {}

    /** @return array{quiet: int, forgotten: int} */
    public function of(WorkforceOffice $office): array
    {
        $quiet = WorkforceMeeting::query()->where(['office_id' => $office->id, 'state' => WorkforceMeeting::OPEN])->where('last_did_at', '<', now()->subMinutes((int) config('premier.workforce.talk.quiet_minutes')))->get();

        foreach ($quiet as $one) {
            // While an employee still works on its part it is not quiet.
            $one->people()->whereHas('order', static fn ($its) => $its->whateverItNeeds()->whereIn('stage', ['queued', 'running', 'stopping']))->exists() || $this->desk->wentQuiet($one, $office);
        }

        $days = $this->kept->days();

        return ['quiet' => $quiet->count(), 'forgotten' => $days === null ? 0 : $this->forget($office, now()->toImmutable()->subDays($days))];
    }

    private function forget(WorkforceOffice $office, CarbonImmutable $before): int
    {
        $gone = ['words' => null, 'words_gone_at' => now()];

        return WorkforceMessage::query()->whateverItNeeds()->where('office_id', $office->id)->whereNotNull('words')->where('created_at', '<', $before)
            // Of work that is not over nothing goes.
            ->whereDoesntHave('order', static fn ($its) => $its->whateverItNeeds()->whereNotIn('stage', ['completed', 'closed', 'cancelled']))->update($gone)
            + WorkforceMeetingItem::query()->whateverItNeeds()->where(['office_id' => $office->id, 'kind' => 'said'])->whereNotNull('words')->where('created_at', '<', $before)->update($gone);
    }
}
