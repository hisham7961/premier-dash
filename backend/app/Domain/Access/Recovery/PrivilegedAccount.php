<?php

declare(strict_types=1);

namespace App\Domain\Access\Recovery;

use App\Domain\Access\EngagementInForce;
use App\Domain\Access\Escalation;
use App\Domain\Access\LegalEntityContext;
use App\Models\AccountRecovery;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Carbon\CarbonImmutable;

/**
 * Why one administrator alone may not let this person back in.
 *
 * Somebody who can put a new second factor on an account can take it. So an account that administers
 * the platform, or whose yes binds the business, costs two people. So does one that reaches anything
 * the administrator does not, which is the rule {@see Escalation} keeps everywhere else, and one whose
 * owner stopped a recovery a short while ago.
 */
final class PrivilegedAccount
{
    public const OWNER = 'owner';

    public const ADMINISTERS = 'administers';

    public const APPROVES = 'approves';

    public const CONSOLIDATES = 'consolidates';

    public const MORE_THAN_YOU = 'more_than_you';

    public const CONTESTED = 'contested_lately';

    public const REASONS = [self::OWNER, self::ADMINISTERS, self::APPROVES, self::CONSOLIDATES, self::MORE_THAN_YOU, self::CONTESTED];

    public function __construct(private readonly EngagementInForce $engagements) {}

    /** @return list<string> nothing where the administrator may act alone */
    public function because(User $subject, User $by): array
    {
        $keys = $this->keysOf($subject);
        $holds = static fn (callable $kind): bool => array_filter($keys, $kind) !== [];

        return array_keys(array_filter([
            self::OWNER => (bool) $subject->is_owner,
            self::ADMINISTERS => $holds(static fn (string $key): bool => str_starts_with($key, 'admin.')),
            self::APPROVES => $holds(static fn (string $key): bool => str_contains($key, '.approve_')),
            self::CONSOLIDATES => $holds(static fn (string $key): bool => str_contains($key, 'consolidation')),
            self::MORE_THAN_YOU => $this->reachesMoreThan($by, $subject),
            self::CONTESTED => $this->wasContestedLately($subject),
        ]));
    }

    /** Whether this account opens anything that `$by` does not have themselves. Whoever gets into it has all of it. */
    public function reachesMoreThan(User $by, User $subject): bool
    {
        if ($by->is_owner) {
            return false;
        }

        ['companies' => $companies, 'entities' => $entities] = $subject->isFromOutside()
            ? $this->engagements->everythingOf($subject)
            : [
                'companies' => $subject->companyAccess()->pluck('company_id')->map(intval(...))->all(),
                'entities' => LegalEntityContext::grantedTo($subject),
            ];

        return $subject->is_owner
            || Escalation::beyond($by, $this->keysOf($subject)) !== null
            || array_filter($companies, static fn (int $company): bool => ! $by->canAccessCompany($company)) !== []
            || array_diff($entities, LegalEntityContext::grantedTo($by)) !== [];
    }

    /**
     * What is written on the account, not what it opens today: a right that waits for another one to be
     * given is still a right of whoever holds the account. So is one for a single company, and so is
     * what any one engagement of an adviser opens.
     *
     * @return list<string>
     */
    private function keysOf(User $subject): array
    {
        return $subject->isFromOutside()
            ? $this->engagements->everythingOf($subject)['keys']
            : array_values(array_unique([...$subject->permissionKeys(), ...$this->givenByCompany($subject)]));
    }

    /** @return list<string> what was given for named companies and has not ended, begun or not */
    private function givenByCompany(User $subject): array
    {
        return UserCompanyPermission::query()->with('permission')->where('user_id', $subject->id)->get()
            ->filter(static fn (UserCompanyPermission $grant): bool => $grant->isOpen())
            ->map(static fn (UserCompanyPermission $grant): string => (string) $grant->permission->key)
            ->values()
            ->all();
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
