<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalCase;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Somebody was put in charge of a risk or a case, told to them and to nobody else.
 *
 * Once for each time it happens, and not to whoever took it on themselves. What it is about can name
 * anybody, so a notice says that there is something and the page says what.
 */
final class GivenNotices
{
    use BidiText;

    public function __construct(private readonly CapabilityStates $parts) {}

    /** @return list<Candidate> */
    public function of(LegalEntity $entity, DetectionWindow $window): array
    {
        $since = $window->now->subHours((int) config('premier.notifications.max_event_age_hours', 48));
        $told = [];

        foreach ([
            'risk' => ['risks', LegalRisk::query()->stillOpen()],
            'case' => ['cases', LegalCase::query()->whereNotIn('stage', CaseVocabulary::CLOSED_STAGES)],
        ] as $kind => [$part, $records]) {
            if (! $this->parts->isOn($part, (int) $entity->id)) {
                continue;
            }

            $given = $records
                ->where('legal_entity_id', '=', $entity->id)
                ->where('responsible_named_at', '>=', $since)
                ->whereRaw('responsible_user_id is distinct from responsible_named_by')
                ->orderBy('id')
                ->get();

            $told = [...$told, ...$this->notices($entity, $kind, $given)];
        }

        return $told;
    }

    /**
     * @param  Collection<int, LegalRisk>|Collection<int, LegalCase>  $given
     * @return list<Candidate>
     */
    private function notices(LegalEntity $entity, string $kind, Collection $given): array
    {
        $people = User::query()->withTrashed()
            ->whereKey($given->pluck('responsible_user_id')->merge($given->pluck('responsible_named_by'))->filter()->unique()->all())
            ->get()->keyBy('id');
        $told = [];

        foreach ($given as $record) {
            $to = $people->get((int) $record->responsible_user_id);

            // Whoever has lost sight of it since is not told that it is theirs.
            if (! $to instanceof User || $to->trashed() || WorkHolder::problems($to, (int) $entity->id) !== []) {
                continue;
            }

            $told[] = $this->notice($entity, $kind, $record, $to, $people->get((int) $record->responsible_named_by));
        }

        return $told;
    }

    private function notice(LegalEntity $entity, string $kind, LegalRisk|LegalCase $record, User $to, ?User $by): Candidate
    {
        $words = static fn (string $part, string $locale): string => (string) __("legal_matters.given.{$kind}.{$part}", [
            'who' => self::isolated((string) $by?->name),
            'whose' => self::isolated($entity->displayName($locale)),
        ], $locale);
        $body = $by === null ? 'body_plain' : 'body';

        return new Candidate(
            type: NotificationTypes::LEGAL_GIVEN_TO_YOU,
            companyId: null,
            dedupeKey: "legal_given:{$kind}:{$record->id}:{$to->id}:{$record->responsible_named_at?->getTimestamp()}",
            severity: 'info',
            title: $words('title', 'en'),
            titleAr: $words('title', 'ar'),
            body: $words($body, 'en'),
            bodyAr: $words($body, 'ar'),
            data: ['given' => $kind, 'record_id' => (int) $record->id],
            deepLink: RecordPage::of(RecordPage::about($record), (int) $entity->id),
            onlyForUserId: (int) $to->id,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: (int) $entity->id,
        );
    }
}
