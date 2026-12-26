<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Models\Scopes\NeedsScope;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Rows;

/**
 * Which offices are open to somebody: those of whose companies they hold every book, with the permission to view
 * the center for each. What an employee concludes rests on everything the office holds. The office of a group asks
 * besides for the permission to view a group and to view companies together, for each of its companies.
 *
 * It is asked at the door, by every job when it begins and before it hands anything over, and by whatever tells
 * somebody of an office without standing in it: a notice, a file, a search. An adviser from outside reaches none.
 */
final readonly class OfficesInReach
{
    /** Not theirs to know of, or not there: the two are told in the same words. */
    public const NOT_THERE = 'not_there';

    public const PART_OF_THE_BOOKS = 'part_of_the_books';

    public const NOT_PERMITTED = 'not_permitted';

    public const OFF = WorkforceSwitch::OFF;

    /** What says of a person whether they reach an office: a list of people brings it along in one go. @var list<string> */
    public const BY_PERSON = ['role', 'permissionOverrides'];

    /** Why it is closed to them, or null where it is open. Read anew at each asking. */
    public static function whyNot(User $reader, int $officeId): ?string
    {
        return ReadOnce::during(static function () use ($reader, $officeId): ?string {
            $office = WorkforceOffice::asItIs($officeId);

            return $office === null ? self::NOT_THERE : self::whyNotThis($reader, $office);
        });
    }

    /** @return list<int> the offices that are open to them now */
    public static function of(User $reader): array
    {
        // Every list of tasks asks this, so it costs nothing where the center is off.
        return ! app(WorkforceSwitch::class)->isOn() ? [] : ReadOnce::of('offices open to '.$reader->id, static fn (): array => array_values(array_map(
            static fn (array $one): int => (int) $one[0]->id,
            array_filter(self::known($reader), static fn (array $one): bool => $one[1] === null),
        )));
    }

    /**
     * Where work of an office may be read in what is being asked now. Null is wherever the work reaches: it is
     * done for nobody, and no ceiling keeps it from the workforce.
     *
     * @return list<int>|null
     */
    public static function whereWorkIsRead(?User $reader): ?array
    {
        return match (true) {
            $reader !== null => self::of($reader),
            app(AuthorityCeiling::class)->allows(Permissions::WORKFORCE_VIEW) => null,
            default => [],
        };
    }

    /**
     * The companies whose own office may be read in what is being asked now, or null for whichever. What such an
     * office asks somebody to decide is kept under its company, and is as closed as the office is.
     *
     * @return list<int>|null
     */
    public static function companiesWhereWorkIsRead(?User $reader): ?array
    {
        $offices = self::whereWorkIsRead($reader);

        return $offices === null || $offices === [] ? $offices : ReadOnce::of('companies whose office is open to '.$reader?->id, static fn (): array => self::rows()->whereKey($offices)
            ->where('kind', WorkforceOffice::COMPANY)->orderBy('id')->get()->flatMap(static fn (WorkforceOffice $one): array => $one->companyIds())->values()->all());
    }

    /**
     * The offices they may know of, each with why it is closed to them.
     *
     * @return list<array{0: WorkforceOffice, 1: string|null}>
     */
    public static function known(User $reader): array
    {
        // One question for all of them: this is asked with every list of tasks, however many offices there are.
        return $reader->isFromOutside() ? [] : ReadOnce::during(static function () use ($reader): array {
            $offices = ReadOnce::of('every office there is', static fn (): Rows => self::rows()->orderBy('id')->get());
            $whole = CompanyAuthority::withAllTheirBooks($reader, $offices->flatMap(static fn (WorkforceOffice $office): array => $office->companyIds())->unique()->values()->all());

            return $offices->map(static fn (WorkforceOffice $office): array => [$office, self::whyNotThis($reader, $office, $whole)])
                ->reject(static fn (array $one): bool => $one[1] === self::NOT_THERE)->values()->all();
        });
    }

    /** What an office asks of whoever reads it, for every company in it. @return list<string> */
    public static function asks(WorkforceOffice $office): array
    {
        return $office->isOfAGroup() ? [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_VIEW_GROUP, Permissions::REPORTS_VIEW_COMBINED] : [Permissions::WORKFORCE_VIEW];
    }

    /** Which permission of the door they lack for it, or null where they hold them all. */
    public static function lacks(User $reader, WorkforceOffice $office): ?string
    {
        // The two doors of a group are asked of people. The terms of an employee hold what it does and not where its place
        // is, so in its own office a person stands as they stand, and in any other they are asked under its ceiling.
        $itsOwn = app(OfficeContext::class)->office()?->is($office) === true;

        foreach (self::asks($office) as $permission) {
            $holds = static fn (): bool => self::holdsFor($reader, $permission, $office);

            if (! ($itsOwn && $permission !== Permissions::WORKFORCE_VIEW ? app(AuthorityCeiling::class)->ofTheirOwn($holds) : $holds())) {
                return $permission;
            }
        }

        return null;
    }

    /** Whether somebody holds a permission for every company of an office. */
    public static function holdsFor(User $reader, string $permission, WorkforceOffice $office): bool
    {
        return array_all($office->companyIds(), static fn (int $company): bool => CompanyAuthority::holdsForEntity($reader, $permission, $company));
    }

    /**
     * Whether somebody holds one of these in every office there is that is not off: what touches all of them is not
     * decided out of one.
     *
     * @param  list<string>  $permissions  one of them is enough in each
     */
    public static function holdsInEveryOffice(User $person, array $permissions): bool
    {
        $all = self::rows()->where('state', '<>', WorkforceOffice::OFF)->get();

        return $all->isNotEmpty() && $all->every(static fn (WorkforceOffice $one): bool => in_array(self::whyNotThis($person, $one), [null, self::OFF], true)
            && array_any($permissions, static fn (string $any): bool => self::holdsFor($person, $any, $one)));
    }

    /** @return list<string> the permissions somebody holds for every company of an office, given as it is at hand or by its number */
    public static function heldAt(User $reader, int|WorkforceOffice $of): array
    {
        $office = $of instanceof WorkforceOffice ? $of : WorkforceOffice::asItIs($of);
        $held = array_map(static fn (int $company): array => NeedsScope::heldAt($reader, $company), $office?->companyIds() ?? []);

        return $held === [] ? [] : array_values(array_intersect(...$held));
    }

    /** Who was named by a number to do something in an office. One who does not reach it is as nobody. */
    public static function person(mixed $number, int $officeId): ?User
    {
        return $number === null ? null : ReadOnce::of('person '.$number.' of the office '.$officeId, static function () use ($number, $officeId): ?User {
            $person = self::accounts([(int) $number])[(int) $number];

            return $person === null || ! in_array(self::whyNot($person, $officeId), [null, self::OFF], true) ? null : $person;
        });
    }

    /**
     * Looks up for all of these people at once what is asked of each of them afterwards, here and at the rights they hold.
     *
     * @param  iterable<User|null>  $people
     */
    public static function ahead(iterable $people): void
    {
        $all = [];

        // Three hundred employees are answered for by a dozen people.
        foreach (ReadOnce::isGoingOn() ? $people : [] as $one) {
            $one === null || $all[spl_object_id($one)] = $one;
        }

        if ($all !== []) {
            self::withWhatTheyWereGiven(array_values($all));
            CompanyAuthority::ahead(array_values($all));
        }
    }

    /**
     * Somebody who comes twice in one step, as a colleague and as whoever answers for an employee, was given the same.
     *
     * @param  non-empty-list<User>  $all
     */
    private static function withWhatTheyWereGiven(array $all): void
    {
        $known = ReadOnce::among('given to ', array_map(static fn (User $one): int => (int) $one->id, $all), static function (array $of) use ($all): array {
            $first = (new Rows($all))->unique('id')->whereIn('id', $of);
            $first->loadMissing(self::BY_PERSON);

            return $first->keyBy('id')->all();
        });

        foreach ($all as $one) {
            foreach (self::BY_PERSON as $what) {
                $one->relationLoaded($what) || $one->setRelation($what, $known[(int) $one->id]->getRelation($what));
            }
        }
    }

    /**
     * The same for people who are known by their number alone, before {@see person()} is asked for each of them.
     *
     * @param  iterable<int|string|null>  $numbers
     */
    public static function named(iterable $numbers): void
    {
        ReadOnce::isGoingOn() && self::ahead(self::accounts(array_values(array_map(intval(...), array_filter([...$numbers])))));
    }

    /**
     * @param  list<int>  $numbers
     * @return array<int, User|null> those whose account is in use
     */
    private static function accounts(array $numbers): array
    {
        return ReadOnce::among('account in use ', $numbers, static fn (array $of): array => User::query()->where('is_active', true)->whereKey($of)->get()->keyBy('id')->all());
    }

    /** The same for somebody and an office that are at hand. Whether the office is on today is another question. */
    public static function reaches(?User $person, WorkforceOffice $office): bool
    {
        return $person !== null && ! $person->trashed() && ReadOnce::of("{$person->id} reaches the office {$office->id}", static fn (): bool => in_array(self::whyNotThis($person->loadMissing(self::BY_PERSON), $office), [null, self::OFF], true));
    }

    /**
     * One question has many parts that ask who was given what. It is read once for them all, and anew for the next question.
     *
     * @param  list<int>|null  $whole  the companies whose books are open to them in whole, where that was asked for many offices at once
     */
    private static function whyNotThis(User $reader, WorkforceOffice $office, ?array $whole = null): ?string
    {
        return ReadOnce::during(static fn (): ?string => self::partsOfWhyNot($reader, $office, $whole));
    }

    /** @param  list<int>|null  $whole */
    private static function partsOfWhyNot(User $reader, WorkforceOffice $office, ?array $whole): ?string
    {
        $companies = $office->companyIds();

        // A company that is not found any more would leave an office of others. Nobody opens that.
        if (! $reader->is_active || $reader->isFromOutside() || count($companies) !== $office->companies_count
            || array_diff($companies, LegalEntityContext::grantedTo($reader)) !== []) {
            return self::NOT_THERE;
        }

        return match (true) {
            self::lacks($reader, $office) !== null => self::NOT_PERMITTED,
            array_diff($companies, $whole ?? CompanyAuthority::withAllTheirBooks($reader, $companies)) !== [] => self::PART_OF_THE_BOOKS,
            ! app(WorkforceSwitch::class)->isOnFor($office) => self::OFF,
            default => null,
        };
    }

    /** @return Builder<WorkforceOffice> */
    private static function rows(): Builder
    {
        return WorkforceOffice::query()->whateverTheOffice()->with('members');
    }
}
