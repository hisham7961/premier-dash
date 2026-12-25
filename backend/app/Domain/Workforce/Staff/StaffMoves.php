<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Access\Permissions;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion as V;

/** The closed list of moves of an employee in an office and of a version, and which permission each takes. */
final class StaffMoves
{
    /** @var array<string, list<string>> */
    public const OF_AN_EMPLOYEE = [
        D::DRAFT => [D::TESTING, D::RETIRED],
        D::TESTING => [D::IN_REVIEW, D::DRAFT, D::RETIRED],
        D::IN_REVIEW => [D::APPROVED, D::DRAFT, D::RETIRED],
        D::APPROVED => [D::ACTIVE, D::LIMITED, D::RETIRED],
        D::ACTIVE => [D::LIMITED, D::SUSPENDED, D::RETIRED],
        D::LIMITED => [D::ACTIVE, D::SUSPENDED, D::RETIRED],
        D::SUSPENDED => [D::ACTIVE, D::LIMITED, D::RETIRED],
        // Back as a draft: what it may do is written, tested and approved anew.
        D::RETIRED => [D::DRAFT],
    ];

    /** One that was approved is replaced by the next and by nobody's hand. @var array<string, list<string>> */
    public const OF_A_VERSION = [
        V::DRAFT => [V::TESTING],
        V::TESTING => [V::IN_REVIEW, V::REFUSED],
        V::IN_REVIEW => [V::APPROVED, V::REFUSED],
        V::APPROVED => [],
        V::REFUSED => [],
        V::REPLACED => [],
    ];

    /** Moves that are explained to whoever works with it. */
    private const EXPLAINED = [D::DRAFT, D::LIMITED, D::SUSPENDED, D::RETIRED, V::REFUSED];

    /**
     * Whoever may stop an employee lets it go on as it was before, and as nothing else.
     *
     * @param  string|null  $before  for one that is suspended: the state it was suspended from
     * @return list<string> one of these permissions is enough
     */
    public static function takes(string $from, string $to, ?string $before = null): array
    {
        return match (true) {
            $to === D::SUSPENDED || self::putsBack($from, $to, $before) => [Permissions::WORKFORCE_APPOINT, Permissions::WORKFORCE_STOP],
            in_array($to, [D::APPROVED, D::ACTIVE, D::LIMITED], true) => [Permissions::WORKFORCE_APPOINT],
            $to === D::RETIRED && ! in_array($from, [D::DRAFT, D::TESTING, D::IN_REVIEW], true) => [Permissions::WORKFORCE_APPOINT],
            default => [Permissions::WORKFORCE_STAFF, Permissions::WORKFORCE_APPOINT],
        };
    }

    /** What is put back as it was has its reason from then. */
    public static function isExplained(string $from, string $to, ?string $before = null): bool
    {
        return in_array($to, self::EXPLAINED, true) && $from !== D::RETIRED && ! ($from === D::APPROVED && $to === D::LIMITED) && ! self::putsBack($from, $to, $before);
    }

    public static function putsBack(string $from, string $to, ?string $before): bool
    {
        return $from === D::SUSPENDED && $to === $before;
    }

    /** Whether it has terms in force: what it does is changed by a new version, and its place by whoever appoints. */
    public static function hasTerms(string $state): bool
    {
        return in_array($state, [D::APPROVED, D::ACTIVE, D::LIMITED, D::SUSPENDED], true);
    }
}
