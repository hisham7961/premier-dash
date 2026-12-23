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

    /** Whether the answer can hold something of every legal entity in view, and not of the chosen companies alone. */
    private bool $spansEntities = true;

    private bool $forAFile = false;

    /** @var array<string, string> what was left out of the file, and the permission for want of which it was */
    private array $leftOut = [];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
    ) {}

    /**
     * @param  (Closure(): (list<int>|null))|null  $companyIds  null, or answering null, for a request
     *                                                          that names nothing of a company's, and
     *                                                          empty for something no company stands behind
     * @param  bool  $spansEntities  false where only the books of the chosen companies are read
     */
    public function isAbout(?Closure $companyIds, bool $spansEntities = true): void
    {
        $this->named = $companyIds;
        $this->companyIds = null;
        $this->spansEntities = $spansEntities;
    }

    /**
     * Ask something about these companies, whatever the request itself is about. A file is the case: it
     * covers the companies it was written for, and not the ones its reader has chosen by now.
     *
     * @template T
     *
     * @param  list<int>  $companyIds
     * @param  Closure(): T  $ask
     * @return T
     */
    public function about(array $companyIds, Closure $ask): mixed
    {
        $before = [$this->named, $this->companyIds];
        [$this->named, $this->companyIds] = [null, $companyIds];

        try {
            return $ask();
        } finally {
            [$this->named, $this->companyIds] = $before;
        }
    }

    /**
     * Write a file, with every figure in it asked for as one that leaves. What is read for it before
     * the first row is written belongs in here as well.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    public function forAFile(Closure $write): mixed
    {
        $before = $this->forAFile;
        $this->forAFile = true;
        $this->leftOut = $before ? $this->leftOut : [];

        try {
            return $write();
        } finally {
            $this->forAFile = $before;
        }
    }

    public function isForAFile(): bool
    {
        return $this->forAFile;
    }

    /**
     * Its reader sees something on the page that stays out of the file, for want of this permission.
     *
     * @param  string  $what  the sentence that says what: {@see MissingPermission::leftOut()}
     */
    public function leaveOut(string $permission, string $what = 'left_out_of_the_file'): void
    {
        $this->leftOut[$what] = $permission;
    }

    /** @return array<string, string> what was left out so far, and the permission it takes */
    public function leftOut(): array
    {
        return $this->leftOut;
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

        foreach ($this->spansEntities ? $this->entities->ids() : [] as $entity) {
            $behind = CompanyAuthority::companiesBehind($entity);

            if ($behind === []) {
                return [];
            }

            $all = [...$all, ...$behind];
        }

        return array_values(array_unique($all));
    }
}
