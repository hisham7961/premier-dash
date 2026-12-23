<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Closure;

/**
 * Whose companies the request in hand is about, so that a permission given for one of them answers
 * there and nowhere else.
 *
 * A record at an address is about the companies behind its legal entity. Everything else is about
 * all that the request was opened for: with two companies in view, a permission held for one of them
 * would show the figures of the other in the same total, so it is held for both or it is not held.
 */
final class AuthorityInView
{
    /** @var (Closure(): (list<int>|null))|null what the address names, looked up only if somebody asks */
    private ?Closure $named = null;

    /** @var list<int>|null */
    private ?array $companyIds = null;

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
    ) {}

    /**
     * @param  Closure(): (list<int>|null)  $companyIds  null for an address that names nothing of a
     *                                                   company's, and empty for something no company
     *                                                   stands behind
     */
    public function isAbout(Closure $companyIds): void
    {
        $this->named = $companyIds;
        $this->companyIds = null;
    }

    /** Whether what this person was given for named companies covers everything the request is about. */
    public function covers(User $user, string $permission): bool
    {
        $given = $user->companyPermissions()[$permission] ?? [];

        // Of anybody else than the reader it cannot be said here: the request is not theirs.
        if ($given === [] || (int) $this->companies->user()?->id !== (int) $user->id) {
            return false;
        }

        $about = $this->addressed() ?? $this->inScope();

        return $about !== [] && array_diff($about, $given) === [];
    }

    /** @return list<int>|null */
    private function addressed(): ?array
    {
        return $this->companyIds ??= $this->named === null ? null : ($this->named)();
    }

    /**
     * Every company in view, and none where something in view has no company behind it.
     *
     * Asked again each time. A job goes through one legal entity after another with the same reader.
     *
     * @return list<int>
     */
    private function inScope(): array
    {
        $all = $this->companies->ids();

        foreach ($this->entities->ids() as $entity) {
            $behind = CompanyAuthority::companiesBehind($entity);

            if ($behind === []) {
                return [];
            }

            $all = [...$all, ...$behind];
        }

        return array_values(array_unique($all));
    }
}
