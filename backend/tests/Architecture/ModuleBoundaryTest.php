<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `ARCHITECTURE.md` §2's module table, held against the tree it describes.
 *
 * The table is the document a V4 engineer reads to decide where a class goes, and until the pre-V4
 * review it was wrong in both directions at once. It had nine rows for seventeen directories —
 * nothing at all about `Intelligence` or `Ai`, the two largest — and seven of its eight real rows
 * named fewer dependencies than the code has. The ninth row, `Settings`, described a directory
 * that does not exist, and `LayeringTest` named `Domain/Settings` in a data set whose source
 * walker returns early on a path that is not a directory, so that case ran green having asserted
 * nothing.
 *
 * The paragraph under the table said the rules were "enforced by an architecture test". This is
 * that test.
 *
 * ## It fails in both directions, and that is the point
 *
 * An **undeclared import** is the obvious half. A **declared dependency the module no longer has**
 * is the half that keeps the table a description rather than a wish: a row that over-states is how
 * nine rows came to be wrong at once, each one individually plausible.
 *
 * So narrowing a boundary is: remove the import, watch this test go red on the stale row, remove
 * the row. In that order. A row removed first is a row that will be put back.
 *
 * ## A dependency nobody wrote
 *
 * Pint's `fully_qualified_strict_types` fixer rewrites a fully qualified class name inside a
 * docblock into a short name plus a real `use` statement. A `{@see}` tag naming a class in
 * `App\Domain\Other` therefore becomes an import of `Other`, and this test goes red on a dependency
 * that no line of runtime code has. V4's `Legal` and `Approvals` modules both acquired one that way, from
 * comments explaining what they were deliberately *not* reusing.
 *
 * The test is right and the fixer is right; the comment is what has to change. Reference a class in
 * another module as inline code — `PlanningAssumptionLog` (in `Domain\Intelligence\CashFlow`)
 * — rather than with a `{@see}` tag, and the explanation survives without the import.
 */
final class ModuleBoundaryTest extends TestCase
{
    /**
     * The shared kernel, excluded from every row.
     *
     * `Analytics\Support` holds the vocabulary a figure is expressed in — `Money`, `Metric`,
     * `Unavailable`, `DateRange`, `BusinessTime`, `UnitBasis` — and nine of the sixteen other
     * domains use it. `Support` holds `Redactor`, `Figures` and `DataVersion`. Naming them on
     * seventeen rows would say nothing, so they are named here once.
     *
     * Note that `Analytics\Support` is not itself dependency-free: `Freshness` reads
     * `Sync\MapperRegistry` and `Odoo\Contracts\OdooProvider`. That edge is recorded in
     * `ARCHITECTURE.md` rather than hidden, because it means a module using the kernel
     * transitively touches the sync layer.
     *
     * @var list<string>
     */
    private const KERNEL = ['Analytics\Support', 'Support'];

    /**
     * Module => the modules it may import, as `ARCHITECTURE.md` §2 declares.
     *
     * Measured, not aspirational. Change the code first.
     *
     * @var array<string, list<string>>
     */
    private const BOUNDARIES = [
        // OPS5's federated sign-in reads the provider's `client_id`, and whether the owner
        // enabled it at all, from `Platform`'s integration vault. One-way and read-only:
        // `Platform` knows nothing about authentication. The alternative is a second home
        // for a provider's credentials, which is what that vault exists to prevent.
        'Access' => ['Platform'],
        // V4 §27's legal officer reads `Legal\Workspace`, so a legal answer comes from recorded
        // obligations and cited rules. `Legal` knows nothing about a model, and neither does `Strategy`.
        // V7: an employee of the connectivity center reads it through tools of its own, and only reads.
        // What it may ever reach stands in `EnterpriseBoundaryTest`; `Workforce` is reached through ports alone.
        'Ai' => ['Access', 'Analytics', 'Business', 'Enterprise', 'Fabric', 'Intelligence', 'Legal', 'Quality', 'Reporting', 'Research', 'Strategy'],
        'Analytics' => ['Access', 'Intelligence', 'Money', 'Odoo', 'Sync'],
        'Approvals' => ['Access'],
        'Budgeting' => ['Access', 'Analytics', 'Business', 'Intelligence', 'Money'],
        'Business' => ['Access', 'Analytics', 'Intelligence', 'Money'],
        // V7: how a source outside is reached and read, and read only. What each of the three may ever use is in `EnterpriseBoundaryTest`.
        'Connect' => ['Access', 'Approvals', 'Fabric'],
        // The one place where figures of several Odoo accounts are added together. It reads ledgers
        // through `Reporting\Statements`, and asks what the registers of legal entities know through
        // ports answered in `app/Providers/Consolidation`: neither `Legal` nor `Odoo` is imported here.
        'Consolidation' => ['Access', 'Approvals', 'Money', 'Reporting'],
        'Dashboards' => ['Access', 'Analytics', 'Business', 'Intelligence'],
        // V7: what it means for a company. Only this one uses `Connect`; none of the older modules knows any of the three.
        'Enterprise' => ['Access', 'Analytics', 'Approvals', 'Budgeting', 'Business', 'Connect', 'Consolidation', 'Fabric', 'Intelligence', 'Legal', 'Money', 'Notifications', 'Reporting', 'Research', 'Strategy'],
        // V7: what the sources said, what of it is one thing, and who is believed.
        'Fabric' => ['Access', 'Approvals', 'Money'],
        'Intelligence' => ['Access', 'Analytics', 'Budgeting', 'Business', 'Money', 'Quality', 'Reporting', 'Tax'],
        // Legal depends on Approvals, never the reverse. §8 requires that a source version be
        // accepted on an approval, and §2 forbids a legal-only workflow engine beside the shared
        // one — so `SourceRegistry` consumes `ApprovalGate`, and `Approvals` knows nothing about
        // legal sources.
        // `Money` arrived with M4's tax position, which is the first thing in this module to
        // hold an amount rather than a date or a rule: a tax collected is money, and adding
        // it across companies is `MoneySum`'s job and must not be a second one here.
        // `Research` is the one reader of public pages: the texts of the law are looked for with it.
        'Legal' => ['Access', 'Approvals', 'Money', 'Research'],
        'Money' => [],
        'Navigation' => ['Access'],
        'Notifications' => ['Access', 'Analytics', 'Budgeting', 'Intelligence', 'Money'],
        'Odoo' => ['Business'],
        'Platform' => ['Access'],
        'Quality' => ['Analytics', 'Business', 'Money', 'Odoo', 'Reconciliation', 'Tax'],
        'Reconciliation' => ['Money', 'Odoo', 'Sync'],
        'Reporting' => ['Access', 'Analytics', 'Budgeting', 'Business', 'Intelligence', 'Money', 'Quality', 'Tax'],
        // Public retrieval, for law as for strategy: it knows of neither.
        'Research' => ['Access'],
        // The strategic center reads figures through the engines and never a mirrored table. What law, the
        // books kept here, the task board and a model know comes through its ports, answered in
        // `app/Providers/Strategy`: it imports neither `Legal` nor `Ai` nor `Odoo`.
        'Strategy' => ['Access', 'Analytics', 'Approvals', 'Business', 'Intelligence', 'Money', 'Notifications', 'Research'],
        'Support' => ['Money'],
        'Sync' => ['Business', 'Money', 'Odoo', 'Tax'],
        'Tax' => ['Access'],
        // Above all others: none of them knows it. What it may ever use is in `WorkforceBoundaryTest`.
        'Workforce' => ['Access', 'Ai', 'Approvals', 'Business', 'Enterprise', 'Fabric', 'Intelligence', 'Legal', 'Money', 'Notifications', 'Reporting', 'Research', 'Strategy'],
    ];

    /**
     * The rule that was asserting nothing.
     *
     * `LayeringTest` walked `Domain/Settings`, which has not existed for some time, and
     * `sourcesIn()` returns an empty list for a path that is not a directory — so the assertion
     * became `assertSame([], [])` and reported a pass. A boundary map that names a module which
     * is not there is a map nobody has read recently.
     */
    #[Test]
    public function every_module_named_in_the_boundary_map_exists_on_disk(): void
    {
        $missing = [];

        foreach (self::BOUNDARIES as $module => $dependencies) {
            if (! is_dir(app_path('Domain/'.$module))) {
                $missing[] = $module.' (a row in the map)';
            }

            foreach ($dependencies as $dependency) {
                if (! is_dir(app_path('Domain/'.$dependency))) {
                    $missing[] = $dependency.' (named as a dependency of '.$module.')';
                }
            }
        }

        $this->assertSame([], $missing, implode("\n", array_unique($missing)));
    }

    /** Every directory under `app/Domain` has a row, and every row has a directory. */
    #[Test]
    public function the_map_and_the_tree_hold_the_same_modules(): void
    {
        $onDisk = $this->modulesOnDisk();

        $this->assertNotEmpty($onDisk, 'app/Domain has no directories — this guard is vacuous');

        $this->assertSame(
            $onDisk,
            array_keys(self::BOUNDARIES),
            "app/Domain and this test's map hold different modules. Add the new module here and\n"
            .'to the table in ARCHITECTURE.md §2, or remove the row for one that has gone.',
        );
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function modules(): iterable
    {
        foreach (self::BOUNDARIES as $module => $dependencies) {
            yield $module => [$module, $dependencies];
        }
    }

    #[Test]
    #[DataProvider('modules')]
    public function a_module_imports_nothing_the_boundary_map_does_not_name(string $module, array $declared): void
    {
        $imported = $this->importsOf($module);
        $undeclared = array_values(array_diff($imported, $declared));

        $this->assertSame(
            [],
            $undeclared,
            'app/Domain/'.$module.' imports '.implode(', ', $undeclared).', which ARCHITECTURE.md '
            ."§2 does not give it.\nEither remove the import, or add it to the table and to this "
            .'test — in that order, so the table stays a description of the tree.',
        );
    }

    #[Test]
    #[DataProvider('modules')]
    public function a_module_still_has_every_dependency_the_map_claims(string $module, array $declared): void
    {
        $imported = $this->importsOf($module);
        $stale = array_values(array_diff($declared, $imported));

        $this->assertSame(
            [],
            $stale,
            'ARCHITECTURE.md §2 gives app/Domain/'.$module.' a dependency on '
            .implode(', ', $stale)." that it no longer has.\nRemove the row: a boundary that "
            .'over-states is how the table came to be wrong on seven rows at once.',
        );
    }

    /**
     * Every `App\Domain\X` the module's own files import, excluding itself and the kernel.
     *
     * Read from `use` statements rather than from a parsed symbol table. A class referenced by a
     * fully qualified name in the body would be missed, which is a real limit — and `grep -rn
     * '\\App\\\\Domain' app/Domain` finds none, so it is not one that bites here.
     *
     * @return list<string>
     */
    private function importsOf(string $module): array
    {
        $base = app_path('Domain/'.$module);

        $this->assertDirectoryExists($base);

        $imports = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all(
                '/^use\s+App\\\\Domain\\\\([A-Za-z]+(?:\\\\[A-Za-z]+)?)/m',
                (string) file_get_contents($file->getPathname()),
                $matches,
            );

            foreach ($matches[1] as $reference) {
                // The kernel is matched on its two-segment form, everything else on its first.
                if (in_array($reference, self::KERNEL, true)) {
                    continue;
                }

                $top = explode('\\', $reference)[0];

                if ($top === $module || in_array($top, self::KERNEL, true)) {
                    continue;
                }

                $imports[$top] = true;
            }
        }

        $imports = array_keys($imports);
        sort($imports);

        return $imports;
    }

    /** @return list<string> */
    private function modulesOnDisk(): array
    {
        $modules = [];

        foreach ((array) scandir(app_path('Domain')) as $entry) {
            if (is_string($entry) && $entry[0] !== '.' && is_dir(app_path('Domain/'.$entry))) {
                $modules[] = $entry;
            }
        }

        sort($modules);

        return $modules;
    }
}
