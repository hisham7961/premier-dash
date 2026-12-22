<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Models\User;

/**
 * Who may be handed a piece of legal work: somebody who can open it.
 *
 * Asked about the person being named and never about the one naming them. Work given to somebody who
 * cannot read it is work nobody is doing, and telling them about it would be the first they heard of
 * an entity they were never granted.
 */
final class WorkHolder
{
    public const NO_ACCOUNT = 'the_person_has_no_active_account';

    public const NO_LEGAL_ACCESS = 'the_person_may_not_read_legal_work';

    public const NOT_THIS_ENTITY = 'the_person_does_not_reach_this_entity';

    public const NOT_THIS_COMPANY = 'the_person_does_not_reach_this_company';

    /** The business's own duties stay with its own people. An adviser is asked for a verdict and nothing else. */
    public const FROM_OUTSIDE = 'the_person_is_from_outside';

    /**
     * @param  bool  $askedForAdvice  whether the work is a verdict an adviser was asked for
     * @return list<string>
     */
    public static function problems(User $person, ?int $legalEntityId, ?int $companyId = null, bool $askedForAdvice = false): array
    {
        if (! $person->is_active) {
            return [self::NO_ACCOUNT];
        }

        if ($person->isFromOutside() && ! $askedForAdvice) {
            return [self::FROM_OUTSIDE];
        }

        if (! $person->hasPermission(Permissions::LEGAL_VIEW)) {
            return [self::NO_LEGAL_ACCESS];
        }

        if ($legalEntityId !== null && ! in_array($legalEntityId, LegalEntityContext::grantedTo($person), true)) {
            return [self::NOT_THIS_ENTITY];
        }

        return $companyId !== null && ! $person->canAccessCompany($companyId) ? [self::NOT_THIS_COMPANY] : [];
    }

    /**
     * Everybody a duty of this entity could be given to.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function forEntity(int $legalEntityId): array
    {
        return User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides'])
            ->orderBy('name')
            ->get()
            ->filter(static fn (User $person): bool => self::problems($person, $legalEntityId) === [])
            ->map(static fn (User $person): array => ['id' => (int) $person->id, 'name' => (string) $person->name])
            ->values()
            ->all();
    }
}
