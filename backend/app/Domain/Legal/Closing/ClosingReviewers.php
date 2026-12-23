<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\ClosingPeriod;
use App\Models\User;

/**
 * Who the accountant's review of a close is waiting for.
 *
 * Naming somebody is what lets them record it: they need nothing beyond being able to read the
 * period and its figures. It lets them decide this one review and nothing else, and it keeps them
 * from the work: somebody who prepared the period, or approves it, is not the one to review it.
 */
final class ClosingReviewers
{
    public const ASSIGNED = 'legal.closing_reviewer_assigned';

    /** What a person has to be able to read before their review can mean anything. */
    public const READS = [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW];

    private readonly ClosingGuard $guard;

    public function __construct(
        CompanyContext $companies,
        ClosingReadiness $readiness,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {
        $this->guard = new ClosingGuard($companies, $readiness);
    }

    public static function canReview(User $person, int $companyId): bool
    {
        if (! $person->is_active || ! $person->canAccessCompany($companyId)) {
            return false;
        }

        foreach (self::READS as $permission) {
            if (! $person->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Everybody who could be named, for the person choosing.
     *
     * @return list<array{id: int, name: string, sign_in: ?string}>
     */
    public function candidates(ClosingPeriod $period): array
    {
        $company = (int) $period->company_id;

        return WorkHolder::listed(User::query()
            ->where('is_active', true)
            ->where(static fn ($q) => $q
                ->where('is_owner', true)
                ->orWhereHas('companyAccess', static fn ($access) => $access->where('company_id', $company)))
            ->with(['role', 'permissionOverrides'])
            ->orderBy('name')
            ->get()
            ->filter(static fn (User $person): bool => self::canReview($person, $company) && ClosingDuties::whyNotReview($period, $person) === null));
    }

    /**
     * Name the reviewer, or clear the name with null.
     *
     * @return array{0: ClosingPeriod|null, 1: list<string>}
     */
    public function assign(ClosingPeriod $period, ?int $reviewerId, User $by): array
    {
        $problems = $this->guard->problemsWriting($period);
        $reviewer = $reviewerId === null ? null : User::query()->with(['role', 'permissionOverrides'])->find($reviewerId);

        // A number that is nobody is answered as somebody who may not review, so that neither says which it is.
        if ($reviewerId !== null && ($reviewer === null || ! self::canReview($reviewer, (int) $period->company_id))) {
            $problems[] = 'reviewer_cannot_read_the_figures';
        } elseif ($reviewer !== null && ($theirs = ClosingDuties::whyNotReview($period, $reviewer)) !== null) {
            $problems[] = $theirs === 'you_prepared_it' ? 'reviewer_prepared_it' : 'reviewer_approved_it';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $was = $period->reviewer_id === null ? null : (int) $period->reviewer_id;

        $period->forceFill([
            'reviewer_id' => $reviewer?->id,
            'reviewer_assigned_by' => $reviewer === null ? null : $by->id,
            'reviewer_assigned_at' => $reviewer === null ? null : now(),
        ])->save();

        $this->audit->log(self::ASSIGNED, $period, [
            'from' => $was,
            'to' => $reviewer === null ? null : (int) $reviewer->id,
            ...$this->guard->carry($period),
        ], actor: $by, companyId: (int) $period->company_id);

        return [$period->fresh(), []];
    }
}
