<?php

declare(strict_types=1);

namespace App\Domain\Navigation;

use App\Domain\Navigation\Pages\AdminPages;
use App\Domain\Navigation\Pages\ConsolidationPages;
use App\Domain\Navigation\Pages\EnterprisePages;
use App\Domain\Navigation\Pages\LegalPages;
use App\Domain\Navigation\Pages\MainPages;
use App\Domain\Navigation\Pages\StrategyPages;
use App\Domain\Navigation\Pages\WorkforcePages;

/**
 * Every page there is, once.
 *
 * The menus, the searches, the links and the refusals of both clients are drawn from what
 * {@see PageAccess} makes of this table for one reader. A new page is a row in one of the files below
 * and one line on each client. After adding one, run `php tools/navigation/table.php`, which writes
 * the table out for the tests of the clients.
 */
final class PageRegistry
{
    /** Drawn by the clients for everybody, about no record and behind no permission of its own. */
    public const OUTSIDE_THE_TABLE = ['login', 'password', 'unreached', 'forbidden', 'not-found'];

    /** @var array<string, Page>|null */
    private static ?array $pages = null;

    /** @return array<string, Page> by id */
    public static function all(): array
    {
        return self::$pages ??= array_column(
            [...MainPages::all(), ...ConsolidationPages::all(), ...LegalPages::all(), ...StrategyPages::all(), ...WorkforcePages::all(), ...EnterprisePages::all(), ...AdminPages::all()],
            null,
            'id',
        );
    }

    public static function find(string $id): ?Page
    {
        return self::all()[$id] ?? null;
    }

    /** The page an address of the web leads to, whatever is asked for behind it, or null for an address of no page. */
    public static function at(?string $address): ?Page
    {
        $path = '/'.trim((string) parse_url((string) $address, PHP_URL_PATH), '/');
        $found = array_filter(self::all(), static fn (Page $page): bool => $page->isAt($path));

        // `/legal/filings/forms` is a page of its own, and not the filing called "forms".
        usort($found, static fn (Page $a, Page $b): int => substr_count($a->address, ':') <=> substr_count($b->address, ':'));

        return $found[0] ?? null;
    }

    /**
     * The pages of the areas of an engagement: those that are open under it, and those about the whole
     * entity that were not given by their name.
     *
     * @param  list<string>  $areas
     * @param  list<string>|null  $given  the names that were, or null while the engagement does not stand
     * @return array{open_pages: array<string, list<string>>, closed_pages: list<string>} ids, by area where they open
     */
    public static function engagedFor(array $areas, ?array $given): array
    {
        $opens = array_fill_keys($areas, []);
        $closed = [];

        foreach (self::all() as $id => $page) {
            if (! isset($opens[$page->engagedFor])) {
                continue;
            }

            if ($given !== null && ($page->givenAs === null || in_array($page->givenAs, $given, true))) {
                $opens[$page->engagedFor][] = $id;
            } else {
                $closed[] = $id;
            }
        }

        return ['open_pages' => array_filter($opens), 'closed_pages' => $closed];
    }

    /**
     * The table as the clients' tests read it.
     *
     * @return list<array<string, mixed>>
     */
    public static function written(): array
    {
        return array_values(array_map(static fn (Page $page): array => array_filter([
            'id' => $page->id,
            'address' => $page->address,
            'all' => $page->all,
            'any' => $page->any,
            'parts' => $page->parts,
            'capability' => $page->capability(),
            'engaged_for' => $page->engagedFor,
            'given_as' => $page->givenAs,
            'for_advisers' => $page->forAdvisers,
        ], static fn (mixed $said): bool => ! in_array($said, [[], null, false], true)), self::all()));
    }
}
