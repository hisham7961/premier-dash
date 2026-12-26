<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Models\User;
use App\Models\WorkforceOffice;
use Closure;

/**
 * Which office a request or a job stands in. Scoped, and empty until somebody enters one: with no office in scope
 * there is no record of any.
 *
 * Entering asks {@see OfficesInReach} at that moment, whoever calls, and puts the companies of the office and
 * nothing else in front of `CompanyContext` and `LegalEntityContext`. Nobody can stand in an office that is closed
 * to them.
 */
final class OfficeContext
{
    private ?User $reader = null;

    private ?WorkforceOffice $office = null;

    /** @var list<int> */
    private array $ids = [];

    private bool $upkeepOfAll = false;

    private ?ActingFor $acting = null;

    public function __construct(private readonly CompanyContext $companies, private readonly LegalEntityContext $entities) {}

    /**
     * For the rest of a request. Work off a queue goes through {@see within()}, which puts back what was there.
     *
     * @throws OfficeIsClosed
     */
    public function enter(WorkforceOffice|int $office, User $reader, bool $evenWhileOff = false): WorkforceOffice
    {
        $office = $this->opened($office, $reader, $evenWhileOff);
        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()))));

        // No company at all is not the same question as none asked for, which would mean the usual one.
        $this->companies->resolve($reader, $books === [] ? [-1] : $books);
        $this->entities->resolve($reader, $office->companyIds());
        [$this->reader, $this->office, $this->ids, $this->upkeepOfAll, $this->acting] = [$reader, $office, [(int) $office->id], false, null];

        return $office;
    }

    /** All offices open to somebody, for what is about the person and not about one office. Books stay as they were chosen. */
    public function enterAllOf(User $reader): void
    {
        [$this->reader, $this->office, $this->ids, $this->upkeepOfAll, $this->acting] = [$reader, null, OfficesInReach::of($reader), false, null];
    }

    /**
     * One piece of work in an office on somebody's authority, and back to where it was called from. A job gives
     * numbers: the person and the office are then read anew, and so is every right.
     *
     * @template T
     *
     * @param  Closure(WorkforceOffice, User): T  $work
     * @return T
     *
     * @throws OfficeIsClosed
     */
    public function within(WorkforceOffice|int $office, User|int $reader, Closure $work, bool $evenWhileOff = false): mixed
    {
        $reader = $reader instanceof User ? $reader : User::query()->where('is_active', true)->find($reader) ?? throw new OfficeIsClosed(OfficesInReach::NOT_THERE);
        $office = $this->opened($office, $reader, $evenWhileOff);

        // An engine that enters the same office again for the same person is still at the work of whoever called it.
        $acting = $this->acting !== null && (int) $this->office?->id === (int) $office->id && (int) $this->reader?->id === (int) $reader->id ? $this->acting : null;

        return $this->entities->runOverThese($reader, $office->companyIds(), fn (): mixed => $this->during(
            [$reader, $office, [(int) $office->id], false, $acting], static fn (): mixed => $work($office, $reader),
        ));
    }

    /**
     * The same for whoever is acted for. The work is handed them as they are now: what it asks a right of is that
     * one, and never the one that was handed over when the work began.
     *
     * @template T
     *
     * @param  Closure(WorkforceOffice, User, ActingFor): T  $work
     * @return T
     *
     * @throws OfficeIsClosed
     */
    public function as(ActingFor $acting, Closure $work): mixed
    {
        return $this->within((int) $acting->office->id, (int) $acting->user->id, function (WorkforceOffice $office, User $user) use ($acting, $work): mixed {
            $anew = $acting->readAnew($user, $office);

            return $this->during([$user, $office, [(int) $office->id], false, $anew], static fn (): mixed => $work($office, $user, $anew));
        });
    }

    /**
     * Sweeps with nobody behind them: what is due, what was left lying. The records of all offices are in reach,
     * or those of one, and no books of any company besides what was already. Nothing found is shown to anybody
     * from here; whoever is to see it enters the office first.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function upkeep(Closure $work, ?WorkforceOffice $only = null): mixed
    {
        return $this->during([null, $only, $only === null ? [] : [(int) $only->id], $only === null, null], $work);
    }

    /** The one office in scope, or null where there are several or none. */
    public function office(): ?WorkforceOffice
    {
        return $this->office;
    }

    /** @return list<int> */
    public function ids(): array
    {
        return $this->ids;
    }

    /** On whose authority, or null for upkeep and before anybody entered. */
    public function reader(): ?User
    {
        return $this->reader;
    }

    /** Who does the work under way, where somebody was named with {@see as()}. What it costs is put to their account. */
    public function acting(): ?ActingFor
    {
        return $this->acting;
    }

    public function isUpkeepOfAll(): bool
    {
        return $this->upkeepOfAll;
    }

    private function opened(WorkforceOffice|int $office, User $reader, bool $evenWhileOff): WorkforceOffice
    {
        $id = (int) ($office instanceof WorkforceOffice ? $office->id : $office);
        // The office that is entered is the one that was found open, and it is read once for both.
        [$why, $row] = ReadOnce::during(static fn (): array => [OfficesInReach::whyNot($reader, $id), $office instanceof WorkforceOffice ? $office : WorkforceOffice::asItIs($id)]);

        if ($why !== null && ! ($evenWhileOff && $why === OfficesInReach::OFF)) {
            throw new OfficeIsClosed($why);
        }

        return $row ?? throw new OfficeIsClosed(OfficesInReach::NOT_THERE);
    }

    /**
     * @template T
     *
     * @param  array{0: User|null, 1: WorkforceOffice|null, 2: list<int>, 3: bool, 4: ActingFor|null}  $scope
     * @param  Closure(): T  $work
     * @return T
     */
    private function during(array $scope, Closure $work): mixed
    {
        $before = [$this->reader, $this->office, $this->ids, $this->upkeepOfAll, $this->acting];
        [$this->reader, $this->office, $this->ids, $this->upkeepOfAll, $this->acting] = $scope;

        try {
            return $work();
        } finally {
            [$this->reader, $this->office, $this->ids, $this->upkeepOfAll, $this->acting] = $before;
        }
    }
}
