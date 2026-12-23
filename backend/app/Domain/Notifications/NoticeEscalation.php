<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Models\Notification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Says it again, higher up, when nobody answered.
 *
 * One event is one line on the ladder however many people were told of it: if any of them answered,
 * it is answered. If none did and the window has passed, one second-level notice goes to the people
 * who can act on the matter. Its key is the first one with a suffix, so the same unique index that
 * stops a notice being repeated stops the escalation being repeated too, and there is no third
 * level to climb to. What stays open after that is asked about again, under a notice of its own that
 * climbs like the first.
 */
final class NoticeEscalation
{
    /** What a second-level key carries after the event's own. */
    public const SUFFIX = ':unanswered';

    /**
     * How long a notice that was not raised a level is looked at again, in days.
     *
     * Whatever is still open is asked about again within thirty days, under a notice of its own. An
     * older one was settled or taken over by a later one, and asking after it every hour finds nothing.
     */
    private const LOOKED_AT_FOR = 35;

    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly LegalNotices $legal,
    ) {}

    /** @return array{unanswered: int, escalated: int, settled: int} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $hours = max(1, (int) config('premier.notifications.escalate_after_hours', 48));
        $counts = ['unanswered' => 0, 'escalated' => 0, 'settled' => 0];

        foreach ($this->unansweredSince($now->subHours($hours)) as $notice) {
            $counts['unanswered']++;

            $stands = $this->legal->stillStands(
                (string) $notice->type,
                $notice->legal_entity_id === null ? null : (int) $notice->legal_entity_id,
                (array) $notice->data,
            );

            if (! $stands) {
                $counts['settled']++;

                continue;
            }

            $this->dispatcher->dispatch($this->secondLevel($notice, $hours), new DetectionWindow($now, $now));
            $counts['escalated']++;
        }

        return $counts;
    }

    /**
     * One row per event that nobody answered in time and nobody has been told of again.
     *
     * `DISTINCT ON` the key, because every person told of an event holds a copy of the same row. Read a
     * slice at a time and to the end: what no longer stands is not marked, so a list cut short would be
     * filled by the same settled ones every hour and never reach the notice that does stand.
     *
     * @return iterable<Notification>
     */
    private function unansweredSince(CarbonImmutable $before): iterable
    {
        $slice = max(1, (int) config('premier.notifications.detector_row_limit', 200));
        $after = '';

        do {
            $notices = $this->unanswered($before)->where('dedupe_key', '>', $after)->limit($slice)->get();

            yield from $notices;

            $after = (string) $notices->last()?->dedupe_key;
        } while ($notices->count() === $slice);
    }

    /** @return Builder<Notification> */
    private function unanswered(CarbonImmutable $before): Builder
    {
        return Notification::query()
            ->selectRaw('distinct on (dedupe_key) notifications.*')
            ->whereIn('type', NotificationTypes::escalating())
            ->where('level', 1)
            ->where('created_at', '<=', $before)
            ->where('created_at', '>=', $before->subDays(self::LOOKED_AT_FOR))
            ->whereNotExists(static fn ($answered) => $answered
                ->selectRaw('1')
                ->from('notifications as same_event')
                ->whereColumn('same_event.dedupe_key', 'notifications.dedupe_key')
                ->whereNotNull('same_event.acknowledged_at'))
            ->whereNotExists(static fn ($again) => $again
                ->selectRaw('1')
                ->from('notifications as second')
                ->whereRaw("second.dedupe_key = notifications.dedupe_key || '".self::SUFFIX."'"))
            ->orderBy('dedupe_key')
            ->orderBy('id');
    }

    private function secondLevel(Notification $notice, int $hours): Candidate
    {
        // Somebody may well have taken an earlier question on. What nobody did is answer this one.
        [$said, $saidAr] = (bool) ($notice->data['asked_again'] ?? false)
            ? ['Asked again %d hours ago and not answered. %s', 'سُئل عنه مجددًا قبل %d ساعة ولم يُجب أحد. %s']
            : ['Raised %d hours ago and not taken on by anyone. %s', 'أُرسل قبل %d ساعة ولم يتولَّه أحد. %s'];

        return new Candidate(
            type: (string) $notice->type,
            companyId: $notice->company_id === null ? null : (int) $notice->company_id,
            dedupeKey: mb_substr((string) $notice->dedupe_key, 0, 191 - mb_strlen(self::SUFFIX)).self::SUFFIX,
            severity: 'danger',
            title: 'Nobody has answered: '.$notice->title,
            titleAr: 'لم يستجب أحد: '.($notice->title_ar ?? $notice->title),
            body: trim(sprintf($said, $hours, (string) $notice->body)),
            bodyAr: trim(sprintf($saidAr, $hours, (string) ($notice->body_ar ?? $notice->body))),
            data: ['escalated_from' => (int) $notice->id] + array_diff_key((array) $notice->data, ['asked_first' => true]),
            deepLink: $notice->deep_link,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: $notice->legal_entity_id === null ? null : (int) $notice->legal_entity_id,
            level: 2,
            alsoRequires: $notice->also_requires,
            companyDecides: (bool) $notice->company_decides,
            matter: $notice->matter,
            needsCompanies: $notice->needs_companies,
        );
    }
}
