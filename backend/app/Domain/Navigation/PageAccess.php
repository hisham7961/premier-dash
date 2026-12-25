<?php

declare(strict_types=1);

namespace App\Domain\Navigation;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\Permissions;
use App\Models\User;

/**
 * Which pages one reader has, for the menus, searches and links of both clients.
 *
 * It is not the lock. It repeats what the permissions of this person already say, and no service asks
 * it whether an act is allowed: each address asks for its own permission when it is used, whatever was
 * drawn. `PageAccessIsNotTheLockTest` holds that.
 *
 * A page that is closed is not in the answer at all. The reason is given to somebody who followed an
 * address to it, by {@see self::why()}.
 */
final readonly class PageAccess
{
    public const OPEN = 'open';

    /** It opens, and a section of it does not. */
    public const PARTIAL = 'partial';

    /** The part of the centre it belongs to is turned off for every company this reader can open. */
    public const OFF = 'off';

    public const CLOSED = 'closed';

    /** Theirs as well as everybody else's, whatever an adviser is engaged for. */
    private const OF_ANY_ACCOUNT = ['notifications', 'settings'];

    public function __construct(private EngagementInForce $engagements, private AdviserAssignments $assignments) {}

    /**
     * What is held for named companies only is said with those companies, so that the answer stays true
     * whichever of them is chosen at the top.
     *
     * @param  list<string>  $off  the parts of the centre that are off for everything this reader can open
     * @param  list<string>  $resting  those of them that are still read
     * @return array<string, array<string, mixed>> by the id of the page
     */
    public function for(User $reader, array $off = [], array $resting = []): array
    {
        $pages = [];
        $engaged = $this->engaged($reader);

        foreach (PageRegistry::all() as $id => $page) {
            $standing = $engaged === null ? $this->standing($reader, $page) : self::asAdviser($page, $engaged);

            if ($standing === null) {
                continue;
            }

            $part = $page->capability();

            $pages[$id] = match (true) {
                in_array($part, $off, true) => ['state' => self::OFF],
                in_array($part, $resting, true) => $standing + ['resting' => true],
                default => $standing,
            };
        }

        return $pages;
    }

    /** Whether an address can be offered to this reader. One that is no page of ours is not judged here. */
    public function opens(User $reader, ?string $address): bool
    {
        return array_values($this->openAmong($reader, [$address])) === [true];
    }

    /**
     * The same for a list of them, such as the notices of an inbox.
     *
     * @param  array<array-key, string|null>  $addresses
     * @return array<array-key, bool>
     */
    public function openAmong(User $reader, array $addresses): array
    {
        $engaged = $this->engaged($reader);

        return array_map(function (?string $address) use ($reader, $engaged): bool {
            $page = PageRegistry::at($address);

            return $page === null || ($engaged === null ? $this->standing($reader, $page) : self::asAdviser($page, $engaged)) !== null;
        }, $addresses);
    }

    /**
     * Why somebody who works here cannot open a page: the permissions they lack, by the names they have
     * where permissions are given, and who gives them.
     *
     * @return array{page: string, state: string, one_is_enough: bool, needs: list<array{permission: string, name: array{en: string, ar: string}}>, ask: list<string>}
     */
    public function why(User $reader, Page $page): array
    {
        $isOpen = ! $reader->isFromOutside() && $this->standing($reader, $page) !== null;
        $lacks = $isOpen ? [] : $this->lacking($reader, $page->all);
        // One of these would do, so they are named only where nothing else stands in the way.
        $one = ! $isOpen && $lacks === [];

        return [
            'page' => $page->id,
            'state' => $isOpen ? self::OPEN : self::CLOSED,
            'one_is_enough' => $one && count($page->any) > 1,
            'needs' => self::named($one ? $page->any : $lacks),
            'ask' => $isOpen ? [] : self::whoGives(),
        ];
    }

    /** @return array<string, mixed>|null null where the page is closed */
    private function standing(User $reader, Page $page): ?array
    {
        if ($page->forAdvisers) {
            return null;
        }

        $companies = $this->reach($reader, $page);

        if ($companies === []) {
            return null;
        }

        $closed = [];

        foreach ($page->parts as $part => $needs) {
            $for = $this->reachOf($reader, $needs);

            if ($for !== null) {
                $closed[] = [
                    'part' => $part,
                    'name' => self::inBoth('pages.parts.'.$page->id.'.'.$part),
                    'needs' => self::named($this->lacking($reader, $needs)),
                    // Held for these companies, for which the section is open.
                    'companies' => $for,
                ];
            }
        }

        return array_filter([
            'state' => $closed === [] ? self::OPEN : self::PARTIAL,
            'companies' => $companies,
            'parts' => $closed,
        ], static fn (mixed $said): bool => $said !== null && $said !== []);
    }

    /**
     * @param  array<int, array{open_pages: array<string, list<string>>, closed_pages: list<string>}>  $engaged
     * @return array<string, mixed>|null
     */
    private static function asAdviser(Page $page, array $engaged): ?array
    {
        if ($page->engagedFor === null) {
            return $page->forAdvisers || in_array($page->id, self::OF_ANY_ACCOUNT, true) ? ['state' => self::OPEN] : null;
        }

        $entities = array_keys(array_filter($engaged, static fn (array $one): bool => in_array($page->id, $one['open_pages'][$page->engagedFor] ?? [], true)));

        return $entities === [] ? null : ['state' => self::OPEN, 'entities' => $entities];
    }

    /**
     * What the engagements of somebody from outside open today, or null for everybody who works here.
     *
     * @return array<int, array{open_pages: array<string, list<string>>, closed_pages: list<string>}>|null by legal entity
     */
    private function engaged(User $reader): ?array
    {
        if (! $reader->isFromOutside()) {
            return null;
        }

        $engaged = [];

        foreach ($this->engagements->standing($reader) as $one) {
            $engaged[(int) $one->legal_entity_id] = PageRegistry::engagedFor($one->areas ?? [], $this->assignments->registers($reader, $one));
        }

        return $engaged;
    }

    /**
     * For which companies a page opens.
     *
     * @return list<int>|null null for all of them, and an empty list for none
     */
    private function reach(User $reader, Page $page): ?array
    {
        $all = $this->reachOf($reader, $page->all);

        if ($all === [] || $page->any === []) {
            return $all;
        }

        $one = array_map(fn (string $key): ?array => $this->reachOf($reader, [$key]), $page->any);

        return in_array(null, $one, true) ? $all : self::both($all, array_values(array_unique(array_merge(...array_filter($one)))));
    }

    /**
     * @param  list<string>  $keys
     * @return list<int>|null
     */
    private function reachOf(User $reader, array $keys): ?array
    {
        $reach = null;

        foreach ($this->lacking($reader, $keys) as $key) {
            $reach = self::both($reach, $reader->companyPermissions()[$key] ?? []);
        }

        return $reach;
    }

    /**
     * Those that are not held for every company.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function lacking(User $reader, array $keys): array
    {
        return $reader->actsAsOwner() ? [] : array_values(array_diff($keys, $reader->grantedPermissionKeys()));
    }

    /**
     * @param  list<int>|null  $some
     * @param  list<int>  $others
     * @return list<int>
     */
    private static function both(?array $some, array $others): array
    {
        return $some === null ? $others : array_values(array_intersect($some, $others));
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{permission: string, name: array{en: string, ar: string}}>
     */
    private static function named(array $keys): array
    {
        return array_map(static function (string $key): array {
            [, $name, $nameAr] = Permissions::catalogue()[$key];

            return ['permission' => $key, 'name' => ['en' => $name, 'ar' => $nameAr]];
        }, $keys);
    }

    /** @return array{en: string, ar: string} */
    private static function inBoth(string $words): array
    {
        return ['en' => (string) __($words, [], 'en'), 'ar' => (string) __($words, [], 'ar')];
    }

    /**
     * The owners, who can give every permission there is.
     *
     * @return list<string>
     */
    private static function whoGives(): array
    {
        return User::query()->where('is_owner', true)->where('is_active', true)->orderBy('id')->limit(3)->pluck('name')->map(strval(...))->all();
    }
}
