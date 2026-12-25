<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Domain\Access\EngagementInForce;
use App\Domain\Access\Escalation;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\WrittenAuthority;
use App\Models\AccountRecovery;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Why one administrator alone may not let this person back in.
 *
 * Somebody who can put a new second factor on an account can take it. So an account that administers
 * the platform, or whose yes binds the business, costs two people. So does one that reaches anything
 * the administrator does not, which is the rule {@see Escalation} keeps everywhere else, one whose
 * password the administrator set, or that somebody else gave a password or a sign-in name a short while
 * ago, and one whose holder stopped a recovery.
 *
 * What a permission does is read from where it is written down, and not from what it is called: the
 * approvals say which ones decide for two people, and {@see Permissions} which ones administer.
 */
final class PrivilegedAccount
{
    public const OWNER = 'owner';

    public const ADMINISTERS = 'administers';

    public const APPROVES = 'approves';

    public const CONSOLIDATES = 'consolidates';

    public const MORE_THAN_YOU = 'more_than_you';

    /** Whoever opens it set the password the link asks for. */
    public const KNOWN = 'password_known';

    /** Its holder may not know yet what they sign in with, and stopping a recovery takes just that. */
    public const CHANGED = 'changed_by_somebody_else';

    public const CONTESTED = 'contested_lately';

    public const REASONS = [self::OWNER, self::ADMINISTERS, self::APPROVES, self::CONSOLIDATES, self::MORE_THAN_YOU, self::KNOWN, self::CHANGED, self::CONTESTED];

    public function __construct(
        private readonly EngagementInForce $engagements,
        private readonly SecondPerson $second,
    ) {}

    /** @return list<string> nothing where the administrator may act alone */
    public function because(User $subject, User $by): array
    {
        $keys = WrittenAuthority::keysOf($subject);
        $decide = array_diff([...$this->second->permissionsThatDecide(), ...Permissions::givenByAnOwnerOnly()], Permissions::thatAdminister());

        return array_keys(array_filter([
            self::OWNER => (bool) $subject->is_owner,
            self::ADMINISTERS => array_intersect($keys, Permissions::thatAdminister()) !== [],
            self::APPROVES => array_intersect($keys, $decide) !== [],
            self::CONSOLIDATES => array_intersect($keys, Permissions::overAGroup()) !== [],
            self::MORE_THAN_YOU => $this->reachesMoreThan($by, $subject),
            // An owner sets everybody's password as it is, and is often the only one who may let people in.
            self::KNOWN => ! $by->actsAsOwner() && (int) $subject->password_set_by === (int) $by->id,
            self::CHANGED => ! $by->actsAsOwner() && $this->somebodyElseChanged($subject),
            self::CONTESTED => $this->wasContestedLately($subject),
        ]));
    }

    /**
     * Why what was decided when this recovery was opened no longer covers the account, or nothing.
     *
     * Somebody may be given more while a link for them is on its way, and whoever agreed may lose the
     * right to. So it is asked again for every link, and each time one is used.
     */
    public function noLongerCovers(AccountRecovery $recovery): ?string
    {
        if ($recovery->approval_id === null) {
            return $this->because($recovery->user, $recovery->openedBy) === [] ? null : 'takes_two_people_now';
        }

        $agreed = $this->second->whoAgreed($recovery);

        return $agreed !== null && Recoveries::may($agreed) ? null : 'second_person_left';
    }

    /** Whether this account opens anything that `$by` does not have themselves. Whoever gets into it has all of it. */
    public function reachesMoreThan(User $by, User $subject): bool
    {
        if ($by->actsAsOwner()) {
            return false;
        }

        ['companies' => $companies, 'entities' => $entities] = $subject->isFromOutside()
            ? $this->engagements->everythingOf($subject)
            : [
                'companies' => $subject->companyAccess()->pluck('company_id')->map(intval(...))->all(),
                'entities' => LegalEntityContext::grantedTo($subject),
            ];

        return $subject->is_owner
            || Escalation::lackedOf($by, $subject) !== null
            || array_filter($companies, static fn (int $company): bool => ! $by->canAccessCompany($company)) !== []
            || array_diff($entities, LegalEntityContext::grantedTo($by)) !== [];
    }

    /**
     * Whether somebody else decided a short while ago what its holder signs in with: the password, unless
     * they have chosen their own since, or the name.
     */
    private function somebodyElseChanged(User $subject): bool
    {
        $theirOwn = $subject->password_set_by === null || (int) $subject->password_set_by === (int) $subject->id;

        return AuditLog::query()
            ->where('subject_type', User::class)
            ->where('subject_id', (string) $subject->id)
            ->where('user_id', '!=', $subject->id)
            ->where('created_at', '>', CarbonImmutable::now()->subDays(RecoveryTerms::CHANGED_DAYS))
            ->where(static fn ($act) => $act
                ->whereIn('action', $theirOwn ? [] : ['admin.user_created', 'admin.user_password_set', 'admin.user_restored'])
                ->orWhere(static fn ($named) => $named->where('action', 'admin.user_updated')
                    ->where(static fn ($what) => $what->whereNotNull('changes->email')->orWhereNotNull('changes->username'))))
            ->exists();
    }

    private function wasContestedLately(User $subject): bool
    {
        return AccountRecovery::query()
            ->where('user_id', $subject->id)
            ->where('state', AccountRecovery::CONTESTED)
            ->where('ended_at', '>', CarbonImmutable::now()->subDays(RecoveryTerms::CONTESTED_DAYS))
            ->exists();
    }
}
