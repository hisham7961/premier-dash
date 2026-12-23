<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ClosingBlocker;
use App\Models\ClosingException;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\LegalAdviceRequest;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Entries;

/**
 * Everything that was done about one close, out of the one audit trail: who prepared it, who reviewed
 * and approved it, what was taken back, and who was given the authority to do any of it.
 *
 * Nothing is kept here a second time. Each line is an entry of the trail with what it was about in
 * words, and with the version of the period it belongs to. Whoever only read something is left to the
 * trail itself.
 */
final class ClosingHistory
{
    /** A request somebody took back before it was answered. The rest of what happens to one the close says itself. */
    private const WITHDRAWN = 'legal.approval.withdrawn';

    private const GIVEN = 'admin.company_authority_given';

    private const TAKEN_BACK = 'admin.company_authority_taken_back';

    /** What an adviser asked for that this close waited for, and what became of it. Their pages write these. */
    private const ADVISER = 'advisor.request\_%';

    private const ANSWERED = 'advisor.request_answered';

    private const MOST = 300;

    /**
     * @return array{rows: list<array<string, mixed>>, more: bool} the latest first
     */
    public static function of(ClosingPeriod $period, User $reader): array
    {
        $grants = self::grantsBehind($period);
        $requests = self::requestsAbout($period);
        $advisers = AdviceAwaited::tiedTo([$period])->pluck('asked_by', 'id')->all();
        $found = self::entries($period, $grants->modelKeys(), $requests->keys()->all(), array_keys($advisers));
        $entries = $found->take(self::MOST);
        $versions = ClosingVersions::of($period)->sortBy('number')->values();
        $say = self::words($entries, $grants, $requests, $advisers, $reader);

        return [
            'rows' => $entries->map(static fn (AuditLog $entry): array => [
                'id' => (int) $entry->id,
                'action' => (string) $entry->action,
                'by' => $entry->user->name ?? $entry->actor_label,
                'at' => $entry->created_at?->toIso8601String(),
                'version' => (int) ($entry->changes['version']
                    ?? ($entry->action === ClosingWorkspace::APPROVAL_LAPSED ? $entry->changes['ended_version'] ?? null : null)
                    ?? self::versionAt($entry, $versions)),
                ...$say($entry),
            ])->values()->all(),
            'more' => $found->count() > self::MOST,
        ];
    }

    /**
     * @param  list<int>  $grants
     * @param  list<int>  $requests
     * @param  list<int>  $advice
     * @return Collection<int, AuditLog>
     */
    private static function entries(ClosingPeriod $period, array $grants, array $requests, array $advice): Collection
    {
        $number = (string) $period->id;
        $ids = static fn (array $of): array => array_map(strval(...), $of);

        return AuditLog::query()
            ->with('user:id,name,deleted_at')
            ->where(static fn (Builder $any) => $any
                // An entity that comes on to Odoo later has a company from then on, and its trail is filed there.
                ->where(static fn (Builder $filed) => $filed
                    ->where($period->book()->isOwn() ? 'legal_entity_id' : 'company_id', $period->company_id ?? $period->legal_entity_id)
                    ->where(static fn (Builder $one) => $one
                        ->where(static fn (Builder $act) => $act
                            ->where('action', 'like', 'legal.closing\_%')
                            ->where('action', 'not like', '%\_downloaded')
                            ->where(static fn (Builder $about) => $about
                                ->where(static fn (Builder $itself) => $itself->where('subject_type', ClosingPeriod::class)->where('subject_id', $number))
                                ->orWhere('changes->closing_period_id', $number)
                                ->orWhere('context->closing_period_id', $number)))
                        ->orWhere(static fn (Builder $request) => $request
                            ->where('action', self::WITHDRAWN)->where('subject_type', Approval::class)->whereIn('subject_id', $ids($requests)))
                        ->orWhere(static fn (Builder $given) => $given
                            ->whereIn('action', [self::GIVEN, self::TAKEN_BACK])->where('subject_type', UserCompanyPermission::class)->whereIn('subject_id', $ids($grants)))))
                // Filed under the entity's first company, which these books need not be. The question names the period.
                ->orWhere(static fn (Builder $adviser) => $adviser
                    ->where('action', 'like', self::ADVISER)->where('subject_type', LegalAdviceRequest::class)->whereIn('subject_id', $ids($advice))))
            ->orderByDesc('id')
            ->limit(self::MOST + 1)
            ->get(['id', 'action', 'user_id', 'actor_label', 'subject_type', 'subject_id', 'changes', 'context', 'created_at']);
    }

    /**
     * What was given for this company about preparing, reviewing or approving a close, while this one
     * was being worked on or signed. A permission that ended before it was opened never touched it.
     *
     * @return Collection<int, UserCompanyPermission>
     */
    private static function grantsBehind(ClosingPeriod $period): Collection
    {
        $from = $period->opened_at ?? $period->created_at;
        $until = ClosingVersions::inForce($period)?->approved_at ?? now();

        return UserCompanyPermission::query()
            ->with(['permission', 'user:id,name,deleted_at'])
            ->where('company_id', $period->company_id)
            ->whereRelation('permission', static fn (Builder $which) => $which->whereIn('key', array_values(ClosingPeople::PERMISSION)))
            ->where('starts_at', '<=', $until)
            ->where(static fn (Builder $end) => $end->whereNull('revoked_at')->orWhere('revoked_at', '>', $from))
            ->where(static fn (Builder $end) => $end->whereNull('expires_at')->orWhere('expires_at', '>', $from))
            ->get()
            ->keyBy('id');
    }

    /** @return Collection<int, Approval> everything ever asked about the period and about what is missing in it, by number */
    private static function requestsAbout(ClosingPeriod $period): Collection
    {
        $exceptions = ClosingException::query()->where('closing_period_id', '=', $period->id)->pluck('id');

        return Approval::query()
            ->where(static fn (Builder $about) => $about
                ->where(static fn (Builder $itself) => $itself->where('subject_type', $period->approvalSubjectType())->where('subject_id', $period->id))
                ->orWhere(static fn (Builder $missing) => $missing->where('subject_type', ClosingException::class)->whereIn('subject_id', $exceptions)))
            ->with('takenBack')
            ->get(['id', 'operation', 'payload', 'subject_type', 'subject_id', 'status', 'decision_note'])
            ->keyBy('id');
    }

    /**
     * Writes what one entry is about: the step, what was missing, the person, the reason.
     *
     * @param  Collection<int, AuditLog>  $entries
     * @param  Collection<int, UserCompanyPermission>  $grants
     * @param  Collection<int, Approval>  $requests
     * @param  array<int, string>  $advisers  who asked each question of an adviser the close waited for
     * @return callable(AuditLog): array{about: list<array{en: string, ar: string}>, until: string|null, why: string|null}
     */
    private static function words(Collection $entries, Collection $grants, Collection $requests, array $advisers, User $reader): callable
    {
        $about = static fn (string $kind): array => $entries->where('subject_type', $kind)->pluck('subject_id')->unique()->all();
        $asked = ClosingBlocker::query()->findMany($about(ClosingBlocker::class))->keyBy('id');
        $missing = ClosingException::query()->findMany($about(ClosingException::class))->keyBy('id');
        $people = User::query()->withTrashed()
            ->whereKey($entries->map(static fn (AuditLog $one): ?int => match ((string) $one->action) {
                ClosingReviewers::ASSIGNED => $one->changes['to'] ?? null,
                ClosingWorkspace::MISSING_DATA_RAISED => $one->changes['asked_of'] ?? null,
                AdviceAwaited::TIED, AdviceAwaited::UNTIED => $one->changes['asked_by'] ?? null,
                default => null,
            })->filter()->unique()->all())
            ->pluck('name', 'id');
        $told = static fn (ClosingException $one): bool => ClosingExceptions::mayRead((string) $one->hold_reason, (string) $one->hold_subject, $reader);

        return static function (AuditLog $entry) use ($asked, $missing, $people, $grants, $requests, $advisers, $told): array {
            $said = $entry->changes ?? [];
            $which = (int) $entry->subject_id;
            $exception = $entry->subject_type === ClosingException::class ? $missing->get($which) : null;
            $grant = $entry->subject_type === UserCompanyPermission::class ? $grants->get($which) : null;
            $request = $entry->subject_type === Approval::class ? $requests->get($which) : null;

            $parts = match ((string) $entry->action) {
                ClosingWorkspace::STATE_MOVED => [ClosingLifecycle::describe((string) ($said['to'] ?? ''))],
                ClosingWorkspace::STAGE_REQUESTED => [ClosingApproval::named((string) ($said['operation'] ?? ''))],
                // With whom it was asked of, where that was a colleague.
                ClosingWorkspace::MISSING_DATA_RAISED, ClosingWorkspace::MISSING_DATA_ANSWERED => [
                    self::pair($asked->get($which)?->subject, $asked->get($which)?->subject_ar),
                    self::pair($people[$said['asked_of'] ?? 0] ?? null),
                ],
                // Whose question it is. What it says is read where it was asked.
                AdviceAwaited::TIED, AdviceAwaited::UNTIED => [self::pair($people[$said['asked_by'] ?? 0] ?? null)],
                self::ANSWERED => [self::pair($advisers[$which] ?? null)],
                ClosingDecision::FIRST_SIGNATURE => [ClosingApproval::named((string) ($said['about'] ?? ''))],
                ClosingReviewers::ASSIGNED => [($said['to'] ?? null) === null ? ['Nobody', 'لا أحد'] : self::pair($people[$said['to']] ?? null)],
                self::WITHDRAWN => [$request === null ? null : ClosingApproval::named(ClosingApproval::subjectOf($request), $request->operation === ClosingApproval::COUNTERSIGN)],
                self::GIVEN, self::TAKEN_BACK => [self::permission($entry->context['permission'] ?? null), self::pair($grant?->user?->name)],
                default => [
                    $exception === null ? null : self::missing($exception, $told($exception)),
                    self::step($said['item_key'] ?? null),
                ],
            };

            $behind = $requests->get((int) ($said['approval_id'] ?? 0));
            $kept = $exception !== null && ! $told($exception);

            return [
                'about' => array_values(array_map(static fn (array $one): array => ['en' => $one[0], 'ar' => $one[1]], array_filter($parts))),
                // Until when: something accepted as missing, or a permission that was given.
                'until' => $exception?->until->toDateString()
                    ?? ($entry->action === self::GIVEN && $grant?->expires_at !== null ? BusinessTime::dayOf($grant->expires_at) : null),
                // What was said with the act itself: why it was asked for, what was written beside a
                // signature or a refusal, why one was taken back.
                'why' => $kept ? null : ($said['reason']
                    ?? match ((string) $entry->action) {
                        ClosingReopening::ASKED, ClosingExceptions::ASKED => $behind?->payload['because'] ?? null,
                        ClosingDecision::REVIEW_TAKEN_BACK, ClosingDecision::APPROVAL_TAKEN_BACK, ClosingExceptions::ENDED => $behind?->takenBack?->note,
                        ClosingReopening::REFUSED => $behind?->takenBack->note ?? $behind?->decision_note,
                        ClosingDecision::REVIEW_RECORDED, ClosingDecision::REVIEW_REFUSED,
                        ClosingDecision::APPROVED, ClosingDecision::APPROVAL_REFUSED, ClosingDecision::FIRST_SIGNATURE,
                        ClosingDecision::EXCEPTION_ACCEPTED, ClosingDecision::EXCEPTION_REFUSED => $behind?->decision_note,
                        default => null,
                    }),
            ];
        };
    }

    /** @return array{0: string, 1: string} */
    private static function missing(ClosingException $exception, bool $told): array
    {
        return $told
            ? [(string) $exception->missing, (string) $exception->missing_ar]
            : ['Something the ledger checks found', 'أمر وجدته فحوص دفتر الأستاذ'];
    }

    /** @return array{0: string, 1: string}|null */
    private static function step(mixed $key): ?array
    {
        $step = is_string($key) ? ChecklistRegistry::get($key) : null;

        return $step === null ? null : [$step->label, $step->labelAr];
    }

    /** @return array{0: string, 1: string}|null */
    private static function permission(mixed $key): ?array
    {
        $known = is_string($key) ? (Permissions::catalogue()[$key] ?? null) : null;

        return $known === null ? null : [(string) $known[1], (string) $known[2]];
    }

    /** @return array{0: string, 1: string}|null */
    private static function pair(?string $en, ?string $ar = null): ?array
    {
        return $en === null || trim($en) === '' ? null : [$en, $ar === null || trim($ar) === '' ? $en : $ar];
    }

    /**
     * Which version of the period was being worked on or stood when this happened. The entry that ends
     * one is written after it has ended and names it itself.
     *
     * @param  Entries<int, ClosingVersion>  $versions
     */
    private static function versionAt(AuditLog $entry, Entries $versions): int
    {
        return $versions->filter(static fn (ClosingVersion $one): bool => $one->ended_at !== null && $one->ended_at->lessThan($entry->created_at))->count() + 1;
    }
}
