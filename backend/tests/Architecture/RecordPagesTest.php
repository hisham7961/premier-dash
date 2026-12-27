<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Roles;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\RequestedRecords;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Navigation\Page;
use App\Domain\Navigation\PageRegistry;
use App\Domain\Navigation\Pages\EnterprisePages;
use App\Domain\Notifications\NotificationTypes;
use App\Models\CashFlowAssumption;
use App\Models\ClosingPeriod;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\ComplianceWorkflow;
use App\Models\ComplianceWorkflowRun;
use App\Models\ComplianceWorkflowRunStep;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationStructure;
use App\Models\ExpenseKindClassification;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalStandingTask;
use App\Models\LegalTaxonomy;
use App\Models\Product;
use App\Models\Role;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardianProposal;
use App\Models\User;
use App\Providers\Legal\WaitingNotices;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An address the server gives a record is a page the web has.
 *
 * A notice, a search hit and an entry of the calendar all lead there. One that named a page nobody
 * drew would be found out by the person who followed it.
 */
final class RecordPagesTest extends TestCase
{
    /** What a task can be about and no page is. */
    private const HAS_NO_PAGE = [
        LegalStandingTask::class => 'the task says all there is, and who set it up changes it in the settings',
    ];

    #[Test]
    public function every_address_in_the_book_is_a_page_of_the_web(): void
    {
        $pages = self::pages();
        self::assertGreaterThan(40, count($pages), 'the routes of the web could not be read');

        foreach (RecordPage::PAGES as $class => $address) {
            self::assertTrue(is_subclass_of($class, Model::class), $class);
            $record = new $class;
            $record->setAttribute($record->getKeyName(), 41);
            $path = RecordPage::about($record);

            self::assertSame($address.'41', $path);
            self::assertNotEmpty(
                array_filter($pages, static fn (string $page): bool => preg_match($page, $path) === 1),
                "{$path} leads nowhere: resources/js/router.js has no such page",
            );
        }
    }

    /** Whoever is given work is taken to what it is about, whatever kind of thing that is. */
    #[Test]
    public function every_kind_of_thing_a_task_can_be_about_leads_to_a_page(): void
    {
        preg_match_all('/\$subject instanceof (\w+)/', (string) file_get_contents((string) (new \ReflectionClass(TaskBoard::class))->getFileName()), $named);
        $kinds = array_map(static fn (string $name): string => 'App\\Models\\'.$name, array_values(array_unique($named[1])));
        self::assertGreaterThan(12, count($kinds), 'what the board opens tasks about could not be read');

        foreach ($kinds as $class) {
            $record = self::standIn($class);

            foreach ($record instanceof LegalAuditRemediationRequest ? self::requests() : [$record] as $about) {
                $path = RecordPage::about($about);
                self::assertSame(! isset(self::HAS_NO_PAGE[$class]), $path !== null, "{$class} has no page: ".(self::HAS_NO_PAGE[$class] ?? 'give it one in RecordPage'));

                if ($path !== null) {
                    $on = (string) parse_url($path, PHP_URL_PATH);
                    self::assertNotEmpty(array_filter(self::pages(), static fn (string $page): bool => preg_match($page, $on) === 1), "{$path} leads nowhere");
                }
            }
        }
    }

    /** Whoever decides on a request can open what it is about, whatever kind of thing that is. */
    #[Test]
    public function every_kind_of_thing_a_decision_is_asked_about_leads_to_a_page(): void
    {
        // These name themselves: the ones a method shared by several kinds asks about.
        $kinds = [...array_values(RequestedRecords::CALLED), ClosingPeriod::class, LegalFormDefinition::class, LegalFormLayout::class, LegalTaxonomy::class, ...array_keys(RecordPage::OF_A_GROUP)];

        foreach (self::phpFiles() as $file => $code) {
            preg_match_all('/subjectType: (?:(\w+)::class|\'(\w+)\')/', $code, $asked, PREG_SET_ORDER);

            foreach ($asked as $one) {
                if (isset($one[2])) {
                    self::assertArrayHasKey($one[2], RequestedRecords::CALLED, "{$file} asks about {$one[2]}, and nothing says what record that is");
                }

                $kinds[] = isset($one[2]) ? RequestedRecords::CALLED[$one[2]] : 'App\\Models\\'.$one[1];
            }
        }

        self::assertGreaterThan(28, count(array_unique($kinds)), 'what decisions are asked about could not be read');

        foreach (array_unique($kinds) as $class) {
            $path = RecordPage::about(self::standIn($class));
            self::assertNotNull($path, "{$class} has no page: give it one in RecordPage");
            $on = (string) parse_url($path, PHP_URL_PATH);
            self::assertNotEmpty(array_filter(self::pages(), static fn (string $page): bool => preg_match($page, $on) === 1), "{$path} leads nowhere");
        }

        foreach (RequestedRecords::READ_ON as $path) {
            self::assertNotEmpty(array_filter(self::pages(), static fn (string $page): bool => preg_match($page, $path) === 1), "{$path} leads nowhere");
        }
    }

    /** A notice that leads somebody to a page they cannot open tells them nothing, and one that asks for more leaves people out. */
    #[Test]
    public function a_decision_told_with_its_page_asks_for_what_that_page_asks(): void
    {
        $group = RecordPage::PAGES[ConsolidationGroup::class].'1/';
        $on = [
            ApprovalOperation::PLANNED_CASH_APPROVE => RecordPage::LISTED_ON[CashFlowAssumption::class],
            ApprovalOperation::EXPENSE_KIND_APPROVE => RecordPage::LISTED_ON[ExpenseKindClassification::class],
            ApprovalOperation::REORDER_APPROVE => (string) parse_url((string) RecordPage::about(self::standIn(Product::class)), PHP_URL_PATH),
            ...RequestedRecords::READ_ON,
            ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE => $group.RecordPage::OF_A_GROUP[ConsolidationStructure::class].'/1',
            ApprovalOperation::CONSOLIDATION_POLICY_APPROVE => $group.RecordPage::OF_A_GROUP[ConsolidationPolicy::class].'/1',
            ApprovalOperation::CONSOLIDATION_CHART_APPROVE => $group.RecordPage::OF_A_GROUP[ConsolidationChart::class].'/1',
            ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE => $group.RecordPage::OF_A_GROUP[ConsolidationAdjustment::class].'/1',
        ];

        self::assertEqualsCanonicalizing(array_keys(WaitingNotices::ON_ITS_PAGE), array_keys($on));

        foreach ($on as $operation => $path) {
            $page = PageRegistry::at($path);
            self::assertNotNull($page, "there is no page at {$path}");
            self::assertEqualsCanonicalizing($page->all, WaitingNotices::ON_ITS_PAGE[$operation], $operation);
        }

        // Whoever may give one of these decisions is shown the switch of the notice.
        self::assertEqualsCanonicalizing(
            array_unique(array_map(ApprovalOperation::permissionFor(...), array_keys(WaitingNotices::ON_ITS_PAGE))),
            NotificationTypes::catalogue()[NotificationTypes::DECISION_WAITING]['any_of'],
        );
    }

    /** @param  class-string<Model>  $class */
    private static function standIn(string $class): Model
    {
        $area = array_key_first(ComplianceModuleRegistry::every());
        $record = (new $class)->forceFill([
            'id' => 41, 'legal_entity_id' => 7, 'module_key' => $area,
            'country_pack_id' => 5, 'product_compliance_profile_id' => 5, 'consolidation_group_id' => 5,
            ...(isset(RecordPage::PART_OF[$class]) ? [RecordPage::PART_OF[$class][0] => 5] : []),
        ]);

        // Only somebody from outside is asked about, and only they have a page.
        if ($record instanceof User) {
            $record->setAttribute('role_id', 5)->setRelation('role', (new Role)->forceFill(['id' => 5, 'key' => Roles::EXTERNAL_LAWYER]));
        }

        // A notice is read with its record, and a step with whatever its workflow is run for.
        if ($record instanceof ComplianceNotice) {
            $record->setRelation('record', (new ComplianceRecord)->forceFill(['id' => 5, 'module_key' => $area]));
        }

        if ($record instanceof StrategyGuardianProposal) {
            $record->setRelation('watcher', (new StrategyGuardian)->forceFill(['guardian' => 'revenue']));
        }

        if ($record instanceof ComplianceWorkflowRunStep) {
            $run = (new ComplianceWorkflowRun)->setRelations(['record' => null, 'requirement' => null, 'obligation' => null]);
            $record->setRelation('run', $run->setRelation('workflow', (new ComplianceWorkflow)->forceFill(['module_key' => $area])));
        }

        return $record;
    }

    /** What was asked about a finding in the books, and about one in a past period. */
    private static function requests(): array
    {
        $aboutAPastPeriod = (new LegalAuditRemediationRequest)->forceFill(['id' => 41, 'legal_audit_finding_id' => 5]);
        $aboutAPastPeriod->setRelation('finding', (new LegalAuditFinding)->forceFill(['id' => 5, 'legal_audit_run_id' => 9]));

        return [(new LegalAuditRemediationRequest)->forceFill(['id' => 41, 'books_audit_finding_id' => 5]), $aboutAPastPeriod];
    }

    #[Test]
    public function nobody_writes_the_address_of_a_record_by_hand(): void
    {
        $written = [];

        foreach (self::phpFiles() as $file => $code) {
            foreach (RecordPage::PAGES as $address) {
                if (str_contains($code, "'{$address}'.") || str_contains($code, "\"{$address}{")) {
                    $written[$file] = $address;
                }
            }
        }

        self::assertSame([], $written, 'use RecordPage::about()');
    }

    /** @return list<string> the web's paths, each as a pattern */
    private static function pages(): array
    {
        // Every page has a name in its address. The one that takes in all the rest has none.
        $routes = (string) file_get_contents(resource_path('js/router.js'));
        preg_match_all("~path: '(/[a-z][^']*)'~", $routes, $found);
        // The pages the two compliance workspaces share are written once, under a name for each.
        preg_match_all("~\\['(:module[^']*)', '\\w+'~", $routes, $shared);

        foreach (ComplianceModule::WORKSPACES as $workspace) {
            foreach ($shared[1] as $within) {
                $found[1][] = "/legal/{$workspace}/{$within}";
            }
        }

        // Those of the connectivity center stand in lists of their pieces, and all of them at the server.
        array_push($found[1], ...array_map(static fn (Page $page): string => $page->address, EnterprisePages::all()));

        return array_map(static function (string $path): string {
            // `/legal/entities/:entity(\\\\d+)/:part?`, as the file writes it.
            $path = str_replace('\\\\', '\\', $path);
            $path = (string) preg_replace('~/:\\w+\\?~', '(?:/[^/]+)?', $path);

            return '~^'.preg_replace_callback('~:\\w+(?:\\(([^)]*)\\))?~', static fn (array $part): string => '(?:'.($part[1] ?? '[^/]+').')', $path).'$~';
        }, $found[1]);
    }

    /** @return iterable<string, string> */
    private static function phpFiles(): iterable
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                yield substr($file->getPathname(), strlen(app_path()) + 1) => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
