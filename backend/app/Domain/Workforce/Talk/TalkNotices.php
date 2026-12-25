<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Notification;
use App\Models\User;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMessage;
use App\Models\WorkforceOffice;

/**
 * Tells one person of the office that somebody wrote to them or wants to meet. The words themselves stay inside: a
 * notice says from whom it is and where it is read. That somebody was told is said only where the notice is there.
 */
final readonly class TalkNotices
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function ofAMessage(WorkforceMessage $message, ActingFor $by, int $to): bool
    {
        // Whoever was given work is told of the work, once.
        if ($message->asked_order_id !== null && $message->to_user_id === $to) {
            return Notification::query()->where('user_id', $to)->where('dedupe_key', 'like', 'workforce\_order:'.$message->asked_order_id.':given:%')->exists();
        }

        $from = $by->deployment?->employee;

        return $this->tell($by->office, $to, NotificationTypes::WORKFORCE_MESSAGE, 'workforce_message:'.$message->id, 'message', [
            'en' => (string) ($from?->name_en ?? $by->user->name), 'ar' => (string) ($from?->name_ar ?? $by->user->name),
        ], '/workforce/messages/'.$message->id.'?office='.$message->office_id, ['message_id' => (int) $message->id], $message->needs);
    }

    /** @param  string  $what  a key of `notices` */
    public function ofAMeeting(WorkforceMeeting $meeting, WorkforceOffice $office, int $to, string $what, ?User $by = null): bool
    {
        return $to !== (int) $by?->id && $this->tell($office, $to, NotificationTypes::WORKFORCE_MEETING, "workforce_meeting:{$meeting->id}:{$what}:".($meeting->starts_at?->getTimestamp() ?? 0), 'meeting_'.$what,
            ['en' => $meeting->subject, 'ar' => $meeting->subject], MeetingRights::page($meeting), ['meeting_id' => (int) $meeting->id]);
    }

    /**
     * @param  array{en: string, ar: string}  $body
     * @param  array<string, int>  $data
     * @param  list<string>  $needs
     */
    private function tell(WorkforceOffice $office, int $to, string $type, string $once, string $what, array $body, string $link, array $data, array $needs = []): bool
    {
        if (($person = OfficesInReach::person($to, (int) $office->id)) === null || ! OfficesInReach::reaches($person, $office)) {
            return false;
        }

        $companies = $office->companyIds();
        $this->dispatcher->dispatch(new Candidate(
            type: $type, companyId: null, dedupeKey: $once, severity: 'info',
            title: (string) __('workforce_talk.notices.'.$what, locale: 'en'), titleAr: (string) __('workforce_talk.notices.'.$what, locale: 'ar'), body: $body['en'], bodyAr: $body['ar'],
            data: $data + ['office_id' => (int) $office->id], deepLink: $link, onlyForUserId: $to, ageExempt: true, announceOnFirstRun: true, legalEntityId: $companies[0],
            alsoRequires: $needs, needsCompanies: array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies)))),
        ), new DetectionWindow(null, now()->toImmutable()));

        return Notification::query()->where('user_id', $to)->where('dedupe_key', $once)->exists();
    }
}
