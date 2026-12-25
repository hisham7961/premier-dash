<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Engagement;
use App\Domain\Access\LegalEntityAccessDesk;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\EntityBooks;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Engaging somebody from outside the business for one legal entity, and ending it.
 *
 * Every engagement is an approval on exact terms. Where the business asks for no second person the
 * same act asks and approves, and there is still one row that says who let whom into what. Nobody
 * opens to an adviser what they do not hold themselves.
 */
final class EngagementDesk
{
    public const ASKED = 'advisor.engagement_requested';

    public const GIVEN = 'advisor.engaged';

    public const ENDED = 'advisor.engagement_ended';

    private const LEAST_PURPOSE = 10;

    public function __construct(
        private readonly ApprovalGate $gate,
        private readonly LegalEntityAccessDesk $access,
        private readonly Reviews $reviews,
        private readonly AdviceRequests $requests,
        private readonly WhatMayBeAsked $asked,
        private readonly Assignments $assignments,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The engagement where it stands at once, the request it rests on, and why there is neither.
     *
     * @param  array<string, mixed>  $given
     * @return array{0: UserLegalEntityAccess|null, 1: Approval|null, 2: list<string>}
     */
    public function engage(User $by, LegalEntity $entity, ?User $adviser, array $given): array
    {
        if ($adviser === null || ! $adviser->is_active || ! $adviser->isFromOutside()) {
            return [null, null, ['not_an_adviser']];
        }

        $terms = EngagementTerms::from($adviser, $given);
        $problems = $this->problems($by, $entity, $terms);

        if ($problems !== []) {
            return [null, null, $problems];
        }

        [$request, $refused] = $this->gate->request(
            ApprovalOperation::ADVISER_ENGAGE,
            $by,
            $terms->payload((int) $entity->id, (string) $adviser->name),
            legalEntityId: (int) $entity->id,
            subjectType: User::class,
            subjectId: (int) $adviser->id,
            recipient: mb_substr((string) $adviser->name, 0, 190),
            idempotencyKey: 'advisor.engage:'.$entity->id.':'.$adviser->id,
        );

        if ($request === null) {
            return [null, null, array_map(
                static fn (string $why): string => $why === 'idempotency_key_holds_another_payload' ? 'already_asked' : $why,
                $refused,
            )];
        }

        $this->audit->log(self::ASKED, $adviser, [], $this->said($entity, $terms) + ['approval_id' => (int) $request->id], $by);

        if (ApprovalOperation::needsASecondPerson(ApprovalOperation::ADVISER_ENGAGE)) {
            return [null, $request, []];
        }

        [$decided, $refused] = $this->gate->approve((int) $request->id, $by, (string) $request->payload_digest);

        if ($decided === null) {
            $this->gate->withdraw((int) $request->id, $by);

            return [null, null, $refused];
        }

        return [self::madeBy($decided), $decided, []];
    }

    /** What an approval let in, once it has. */
    public static function madeBy(Approval $approval): ?UserLegalEntityAccess
    {
        return UserLegalEntityAccess::query()
            ->where('legal_entity_id', $approval->legal_entity_id)
            ->where('approval_id', $approval->id)
            ->first();
    }

    /**
     * Why these terms cannot be given by this person, asked when they are written and again when
     * somebody decides on them.
     *
     * @return list<string>
     */
    public function problems(User $by, LegalEntity $entity, EngagementTerms $terms): array
    {
        return array_values(array_unique([
            ...$this->problemsWithTheAccount($terms),
            ...$this->problemsWithTheWords($terms),
            ...$this->problemsWithTheDays($terms),
            ...$this->problemsWithTheGiver($by, $entity, $terms),
            ...$this->problemsWithAnother($entity, $terms),
        ]));
    }

    /** Write the engagement an approval stands for. Inside the transaction that decides it. */
    public function write(Approval $approval): UserLegalEntityAccess
    {
        $terms = EngagementTerms::read((array) $approval->payload);
        $entityId = (int) $approval->legal_entity_id;

        // Two people engaging the same adviser at once meet here and not at the constraint.
        User::query()->whereKey($terms->adviserId)->lockForUpdate()->first();

        // One that stands now and one that was to begin later can both be in the way.
        $before = $this->overlapping($entityId, $terms)->get();

        foreach ($before as $replaced) {
            $replaced->update(['revoked_at' => now(), 'revoked_by' => $approval->requested_by, 'revoked_reason' => $terms->purpose]);
        }

        /** @var UserLegalEntityAccess $engagement */
        $engagement = UserLegalEntityAccess::query()->create($terms->columns() + [
            'legal_entity_id' => $entityId,
            'granted_by' => $approval->requested_by,
            'approval_id' => $approval->id,
            'replaces_id' => $before->first()?->id,
        ]);

        $by = User::query()->withTrashed()->find($approval->requested_by);

        // What was given goes on with it, where the new terms still name its part. Nothing is added.
        foreach ($before as $replaced) {
            $this->assignments->carryOver($by, $replaced, $engagement);
        }

        // A longer end or a wider list is the same work going on, so nothing already asked is asked again.
        $this->settleOpenWork($engagement->user, $entityId, $by);

        return $engagement;
    }

    /**
     * Put what is open between an adviser and an entity where it belongs now.
     *
     * It goes on under the engagement that stands where that one opens the record, and is taken back
     * otherwise. That is done when an engagement is given or ended, and by a schedule for those whose last
     * day has passed, because nobody does anything on that day.
     *
     * @param  ?User  $by  nobody where a schedule does it
     */
    public function settleOpenWork(User $adviser, int $legalEntityId, ?User $by): void
    {
        $now = $this->asked->standing($adviser, $legalEntityId);

        DB::transaction(function () use ($adviser, $legalEntityId, $now, $by): void {
            $this->reviews->settleWith($adviser, $legalEntityId, $now, $by);
            $this->requests->settleWith($adviser, $legalEntityId, $now, $by);
        });
    }

    /**
     * End one now. Everything open under it stops with it: what was asked of the adviser is taken
     * back, and what they asked for is no longer waited for.
     *
     * @return array{0: UserLegalEntityAccess|null, 1: list<string>}
     */
    public function end(User $by, UserLegalEntityAccess $engagement, string $reason): array
    {
        return DB::transaction(function () use ($by, $engagement, $reason): array {
            [$ended, $problems] = $engagement->starts_at?->isFuture() === true && $engagement->revoked_at === null
                ? $this->callOff($by, $engagement, $reason)
                : $this->access->takeBack($by, $engagement, $reason);

            // One whose last day has passed is over already, and what was asked under it may not be.
            if ($ended !== null || $problems === ['already_ended']) {
                $this->settleOpenWork($engagement->user, (int) $engagement->legal_entity_id, $by);
            }

            if ($ended === null) {
                return [null, $problems];
            }

            $this->assignments->closeRooms($by, $ended);
            $this->audit->log(self::ENDED, $ended->user, [], [
                'legal_entity_id' => (int) $ended->legal_entity_id,
                'engagement_id' => (int) $ended->id,
            ], $by);

            return [$ended, []];
        });
    }

    /** @return array<string, mixed> what the trail keeps of the terms: what they open, and not why */
    public function said(LegalEntity $entity, EngagementTerms $terms): array
    {
        return [
            'legal_entity_id' => (int) $entity->id,
            'discipline' => $terms->discipline,
            'from' => $terms->from,
            'until' => $terms->until,
            'areas' => $terms->areas,
            'opens' => $terms->opens,
            'copies' => $terms->copies,
        ];
    }

    /** One that has not begun lets nobody in yet, so the access desk has nothing to take back. */
    private function callOff(User $by, UserLegalEntityAccess $engagement, string $reason): array
    {
        if (trim($reason) === '') {
            return [null, ['reason_missing']];
        }

        $engagement->update(['revoked_at' => now(), 'revoked_by' => $by->id, 'revoked_reason' => trim($reason)]);

        return [$engagement, []];
    }

    /**
     * What an account opens is weighed when it is recovered, so it stays as it is until that is over. The
     * row is held where somebody decides, and a recovery opened at the same moment waits for the decision.
     *
     * @return list<string>
     */
    private function problemsWithTheAccount(EngagementTerms $terms): array
    {
        return User::query()->whereKey($terms->adviserId)->lockForUpdate()->value('recovering_since') === null ? [] : ['is_being_let_back_in'];
    }

    /** @return list<string> */
    private function problemsWithTheWords(EngagementTerms $terms): array
    {
        return array_keys(array_filter([
            'discipline_unknown' => ! in_array($terms->discipline, Engagement::DISCIPLINES, true),
            'purpose_too_short' => mb_strlen($terms->purpose) < self::LEAST_PURPOSE,
            'no_area' => $terms->areas === [],
            'area_unknown' => array_diff($terms->areas, Engagement::AREAS) !== [],
            'category_unknown' => array_diff($terms->opens, array_keys(Engagement::CATEGORIES)) !== [],
        ]));
    }

    /** @return list<string> */
    private function problemsWithTheDays(EngagementTerms $terms): array
    {
        if ($terms->from === null || $terms->until === null) {
            return ['needs_both_days'];
        }

        return array_keys(array_filter([
            'begins_in_the_past' => $terms->from < EngagementTerms::today(),
            'ends_before_it_begins' => $terms->until < $terms->from,
            'end_has_passed' => $terms->until < EngagementTerms::today(),
            'end_too_far_away' => $terms->ends()->greaterThan(LegalEntityAccessDesk::longestForAnAdvisor()->endOfDay()),
        ]));
    }

    /**
     * The parts and the kinds of record this person can open to nobody, because they may not have them
     * themselves, and `copies` where they may take none. For a form that does not offer them: they are
     * refused all the same when it is sent.
     *
     * @return list<string>
     */
    public static function beyond(User $by): array
    {
        if ($by->actsAsOwner()) {
            return [];
        }

        $needs = ['copies' => array_diff(Engagement::keysFor([], [], true), Engagement::keysFor([], [], false))];

        foreach (Engagement::AREAS as $area) {
            $needs[$area] = Engagement::keysFor([$area], [], false);
        }

        foreach (Engagement::CATEGORIES as $category => $what) {
            $needs[$category] = $what['keys'];
        }

        $held = $by->grantedPermissionKeys();

        return array_keys(array_filter($needs, static fn (array $keys): bool => array_diff($keys, $held) !== []));
    }

    /** @return list<string> */
    private function problemsWithTheGiver(User $by, LegalEntity $entity, EngagementTerms $terms): array
    {
        if ($by->actsAsOwner()) {
            return [];
        }

        $until = $terms->until === null ? null : $terms->ends();
        $problems = $this->access->problemsWithTheGiver($by, $entity, UserLegalEntityAccess::ADVISOR, $until);
        $held = $by->grantedPermissionKeys();

        foreach ($terms->opens as $category) {
            if (array_diff(Engagement::CATEGORIES[$category]['keys'] ?? [], $held) !== []) {
                $problems[] = 'more_than_you_hold:'.$category;
            }
        }

        // The pages themselves come with the centre. What some of them show does not.
        if (array_diff(Engagement::keysFor($terms->areas, [], false), $held) !== []) {
            $problems[] = 'more_than_you_hold:areas';
        }

        $withoutCopies = Engagement::keysFor($terms->areas, $terms->opens, false);

        if (array_diff(Engagement::keysFor($terms->areas, $terms->opens, $terms->copies), $withoutCopies, $held) !== []) {
            $problems[] = 'more_than_you_hold:copies';
        }

        // The accounts are those of every company of the entity together, so whoever opens them has
        // to hold each one.
        if (in_array(Engagement::ACCOUNTING, $terms->opens, true)
            && array_diff(EntityBooks::verifiedCompanies($entity), CompanyContext::givenTo($by)) !== []) {
            $problems[] = 'books_you_do_not_hold';
        }

        return $problems;
    }

    /** @return list<string> */
    private function problemsWithAnother(LegalEntity $entity, EngagementTerms $terms): array
    {
        if ($terms->from === null || $terms->until === null) {
            return [];
        }

        // One that begins now takes the place of what stands, as a longer end does. One that begins
        // later would leave a gap or two at once, so the one before is ended first.
        return $terms->beginsNow() || $this->overlapping((int) $entity->id, $terms)->doesntExist() ? [] : ['already_engaged'];
    }

    /** @return Builder<UserLegalEntityAccess> */
    private function overlapping(int $entityId, EngagementTerms $terms): Builder
    {
        return UserLegalEntityAccess::query()
            ->where('legal_entity_id', $entityId)
            ->where('user_id', $terms->adviserId)
            ->whereNull('revoked_at')
            ->where(static fn ($end) => $end->whereNull('expires_at')->orWhere('expires_at', '>', $terms->begins()))
            ->where(static fn ($start) => $start->whereNull('starts_at')->orWhere('starts_at', '<=', $terms->ends()))
            ->orderBy('id');
    }
}
