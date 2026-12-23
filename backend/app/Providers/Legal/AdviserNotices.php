<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Access\StandingGrant;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalAdviceRequest;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What passes between a business and somebody from outside, told to whoever it is waiting for: the
 * person an adviser asked, and the adviser once there is an answer.
 *
 * Each of them hears of one request once, and is told that there is one. What was asked for and what
 * was answered can name anybody, so both are read on the page.
 */
final class AdviserNotices
{
    use BidiText;

    /** @return list<Candidate> */
    public function of(LegalEntity $entity, DetectionWindow $window): array
    {
        $since = $window->now->subHours((int) config('premier.notifications.max_event_age_hours', 48));

        $requests = LegalAdviceRequest::query()
            ->where('legal_entity_id', '=', $entity->id)
            // Nobody waits for an answer to somebody whose engagement has run out.
            ->whereHas('engagement', static fn (Builder $engagement) => StandingGrant::only($engagement))
            ->where(static fn (Builder $either) => $either
                ->where('state', '=', LegalAdviceRequest::OPEN)
                ->orWhere(static fn (Builder $answered) => $answered
                    ->where('state', '=', LegalAdviceRequest::ANSWERED)
                    ->where('answered_at', '>=', $since)))
            ->with('askedOf')
            ->orderBy('id')
            ->get();

        return $requests->map(fn (LegalAdviceRequest $request): Candidate => $request->isOpen()
            ? $this->notice($entity, $request, 'asked', $this->whoCanAnswer($entity, $request)?->id, (string) RecordPage::about($request), [Permissions::LEGAL_MANAGE_ADVISORS])
            : $this->notice($entity, $request, 'answered', (int) $request->asked_by, RecordPage::portal((int) $entity->id)))->values()->all();
    }

    /**
     * Whoever was asked, while they can still open the request and answer it. Null where they no
     * longer can: then everybody who runs the advisers of this entity is told, and it waits for no one.
     */
    private function whoCanAnswer(LegalEntity $entity, LegalAdviceRequest $request): ?User
    {
        $asked = $request->askedOf;

        return $asked !== null && ! $asked->trashed()
            && WorkHolder::problems($asked, (int) $entity->id) === []
            && $asked->hasPermission(Permissions::LEGAL_MANAGE_ADVISORS)
                ? $asked
                : null;
    }

    /** @param  list<string>  $alsoRequires */
    private function notice(LegalEntity $entity, LegalAdviceRequest $request, string $what, ?int $only, string $page, array $alsoRequires = []): Candidate
    {
        $words = static fn (string $part, string $locale): string => (string) __("legal_advisers.notice.{$what}.{$part}", [
            'whose' => self::isolated($entity->displayName($locale)),
        ], $locale);

        return new Candidate(
            type: NotificationTypes::LEGAL_ADVISER_REQUEST,
            companyId: null,
            dedupeKey: "legal_advice_request:{$request->id}:{$what}",
            severity: 'info',
            title: $words('title', 'en'),
            titleAr: $words('title', 'ar'),
            body: $words('body', 'en'),
            bodyAr: $words('body', 'ar'),
            data: ['advice_request_id' => (int) $request->id, 'engagement_id' => (int) $request->engagement_id, 'said' => $what],
            deepLink: $page,
            onlyForUserId: $only,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: (int) $entity->id,
            alsoRequires: $alsoRequires,
        );
    }
}
