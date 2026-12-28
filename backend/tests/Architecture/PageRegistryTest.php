<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Domain\Navigation\PageRegistry;
use App\Http\Support\AdviserDoors;
use Illuminate\Routing\Route as Address;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The table of pages says what the addresses behind each page ask for, and nothing else says it.
 *
 * A page whose row asks for less leads somebody to a refusal. One whose row asks for more hides what
 * is theirs. Both are looked for here, in the router itself.
 */
final class PageRegistryTest extends TestCase
{
    /**
     * Pages that ask for more than the list of permissions on their first address, because the rest is
     * asked where the figures are put together, or by the section the page stands in.
     */
    private const ASKED_FURTHER_IN = [
        // The section is asked for by whatever else the page does.
        'admin.ai' => [Permissions::ADMIN_VIEW, Permissions::AI_MANAGE],
        'admin.benchmarks' => [Permissions::ADMIN_VIEW],
        // Amounts of tax are withheld where they are added up, by company.
        'legal.taxPosition' => [Permissions::TAX_VIEW_EXPOSURE],
        'legal.otherTaxes' => [Permissions::TAX_VIEW_EXPOSURE],
        'legal.taxReconciliation' => [Permissions::TAX_VIEW_EXPOSURE],
        'legal.withholding' => [Permissions::TAX_VIEW_EXPOSURE],
        'legal.taxWorkings' => [Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE],
        'legal.taxWorking' => [Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE],
        // These pages are for writing, and what they open with may be read by more people than may write.
        'legal.onboarding' => [Permissions::LEGAL_MANAGE_ENTITIES],
        'legal.onboarding.steps' => [Permissions::LEGAL_MANAGE_ENTITIES],
        'legal.rule.write' => [Permissions::LEGAL_MANAGE_JURISDICTIONS],
        'legal.entity-file' => [Permissions::LEGAL_MANAGE_DOCUMENTS],
        'legal.redacted-copy' => [Permissions::LEGAL_MANAGE_DOCUMENTS],
        'enterprise.connect' => [Permissions::ENTERPRISE_CONNECT],
        // The section is asked for by whatever leads there. The weights are kept at the desk of all scores.
        'enterprise.weights' => [Permissions::ENTERPRISE_VIEW],
        'workforce.employee.look' => [Permissions::WORKFORCE_DESIGN_OFFICE],
    ];

    /** One of them is enough, and which of them decides what the page holds. */
    private const ONE_OF_ASKED_FURTHER_IN = ['payments', 'legal.entity-file'];

    public function test_each_page_asks_for_what_the_addresses_it_opens_with_ask_for(): void
    {
        $wrong = [];

        foreach (PageRegistry::all() as $id => $page) {
            if ($page->reads === []) {
                continue;
            }

            [$asked, $choices] = [[], []];

            foreach ($page->reads as $name) {
                $route = Route::getRoutes()->getByName('api.v1.'.$name);
                self::assertInstanceOf(Address::class, $route, "{$id} reads {$name}, which is no address");

                foreach (self::asks($route) as $oneOf) {
                    if (count($oneOf) === 1) {
                        $asked[] = $oneOf[0];
                    } elseif (array_intersect($oneOf, $page->all) === []) {
                        $choices[] = $oneOf;
                    }
                }
            }

            $here = array_values(array_unique([...$asked, ...self::ASKED_FURTHER_IN[$id] ?? []]));

            if (array_diff($here, $page->all) !== [] || array_diff($page->all, $here) !== []) {
                $wrong[$id] = ['the page' => $page->all, 'its addresses' => $here];
            }
            if ($choices !== ($page->any === [] || in_array($id, self::ONE_OF_ASKED_FURTHER_IN, true) ? [] : [$page->any])) {
                $wrong[$id.' (one of)'] = ['the page' => $page->any, 'its addresses' => $choices];
            }
        }

        self::assertSame('', implode("\n", array_map(static fn (string $id, array $said): string => $id.' '.json_encode($said), array_keys($wrong), $wrong)));
    }

    public function test_what_is_said_to_be_asked_further_in_is_not_asked_by_the_address_already(): void
    {
        foreach (self::ASKED_FURTHER_IN as $id => $keys) {
            $page = PageRegistry::find($id);
            self::assertNotNull($page, $id);
            $asked = array_merge(...array_map(static fn (string $name): array => array_merge(...array_filter(self::asks(Route::getRoutes()->getByName('api.v1.'.$name)), static fn (array $oneOf): bool => count($oneOf) === 1)), $page->reads));
            self::assertSame([], array_values(array_intersect($keys, $asked)), $id);
        }
    }

    public function test_a_page_nobody_needs_a_permission_for_is_one_of_these(): void
    {
        $free = array_keys(array_filter(PageRegistry::all(), static fn ($page): bool => $page->all === [] && ! $page->forAdvisers));

        sort($free);
        self::assertSame(['definitions', 'notifications', 'settings'], $free);
    }

    public function test_an_adviser_is_shown_a_page_only_where_its_addresses_answer_them(): void
    {
        $refused = [];

        foreach (PageRegistry::all() as $id => $page) {
            foreach ($page->engagedFor === null ? [] : $page->reads as $name) {
                if (! in_array(AdviserDoors::headingOf('api.v1.'.$name), [$page->engagedFor, AdviserDoors::COMMON], true)) {
                    $refused[] = "{$id} reads {$name}";
                }
            }
        }

        self::assertSame([], $refused);
    }

    public function test_every_address_leads_to_the_page_whose_it_is(): void
    {
        $pages = PageRegistry::all();

        self::assertCount(count(PageRegistry::written()), array_unique(array_column(PageRegistry::written(), 'address')));

        foreach ($pages as $id => $page) {
            self::assertSame($id, PageRegistry::at(preg_replace('#:\w+#', '7', $page->address).'?company=1#part')?->id, $page->address);
        }

        self::assertNull(PageRegistry::at('/an/address/nobody/has'));
    }

    public function test_every_section_that_can_stay_closed_has_a_name_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $named = [];

            foreach (PageRegistry::all() as $id => $page) {
                foreach (array_keys($page->parts) as $part) {
                    $key = "pages.parts.{$id}.{$part}";
                    self::assertTrue(trans()->hasForLocale($key, $locale), "{$locale}: {$key}");
                    $named[] = $key;
                }
            }

            self::assertCount(count($named), array_filter(Arr::dot((array) trans('pages.parts', [], $locale))), 'a name for a section there is not');
        }
    }

    public function test_the_table_the_clients_are_tested_with_is_this_one(): void
    {
        $written = json_decode((string) file_get_contents(resource_path('js/testing/pages.json')), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(PageRegistry::written(), $written, 'run php tools/navigation/table.php');
    }

    /**
     * The pages are drawn from the table. Whether an act is allowed is asked of the person, where the act is.
     */
    public function test_no_service_asks_the_table_whether_something_is_allowed(): void
    {
        $asking = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace(app_path().'/', '', $file->getPathname());

            if (str_ends_with($path, '.php') && ! str_starts_with($path, 'Domain/Navigation/') && preg_match('/\bPage(?:Access|Registry)\b/', (string) file_get_contents($file->getPathname())) === 1) {
                $asking[] = $path;
            }
        }

        sort($asking);
        self::assertSame(self::DRAWS_WHAT_IS_OFFERED, $asking);
    }

    /** What tells a client which pages there are, or leaves a link out of a list. None of them lets anything happen. */
    private const DRAWS_WHAT_IS_OFFERED = [
        'Http/Controllers/Api/V1/Auth/SessionController.php',
        'Http/Controllers/Api/V1/SearchController.php',
        'Http/Resources/UserResource.php',
        'Http/Support/EngagementView.php',
        'Http/Support/NoticeRows.php',
    ];

    /** @return list<list<string>> each a permission, or several of which one is enough */
    private static function asks(Address $route): array
    {
        $asked = array_filter($route->gatherMiddleware(), static fn (mixed $one): bool => is_string($one) && str_starts_with($one, 'permission:'));

        return array_values(array_map(static fn (string $one): array => explode('|', substr($one, strlen('permission:'))), $asked));
    }
}
