<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The compliance modules use what the platform already has, and none of them is an empty entry.
 *
 * Read from the source and the router, so a module added tomorrow is held to it the same day.
 */
final class ComplianceModuleReuseTest extends TestCase
{
    /** What a module may not do for itself, and what does it instead. */
    private const FORBIDDEN = [
        '/\bStorage::|\bdisk\(/' => 'keeps its own files. The document register holds every file.',
        '/\b(?:Schedule|Scheduler)::|->(?:hourly|daily|dailyAt|cron)\(/' => 'schedules itself. The schedule is in routes/console.php.',
        '/\bHttp::|\bcurl_|GuzzleHttp|\bMail::|\bNotification::|FirebaseMessaging|\bmail\(/' => 'reaches outside. Nothing leaves by itself.',
        '/\bfputcsv\(|SpreadsheetWriter|PhpSpreadsheet|OpenSpout|Browsershot/' => 'writes its own export. ReportRunner writes files.',
        '/\bfunction evaluate\w*\(|->expression\b|\[\'operator\'\]|\beval\(/' => 'evaluates rules itself. LegalRuleVersion::evaluate() does.',
        '/\bApproval::query\(\)->(?:create|insert)|\bApproval::create\(/' => 'writes an approval itself. ApprovalGate does.',
    ];

    #[Test]
    public function a_module_uses_the_shared_files_exports_schedule_rules_and_approvals(): void
    {
        $files = self::sources();
        self::assertGreaterThan(40, count($files), 'the modules were not found, so this test is reading nothing');

        $broken = [];

        foreach ($files as $path) {
            $source = self::withoutComments((string) file_get_contents($path));

            foreach (self::FORBIDDEN as $pattern => $why) {
                if (preg_match($pattern, $source) === 1) {
                    $broken[] = str_replace(base_path().'/', '', $path).' '.$why;
                }
            }
        }

        self::assertSame([], $broken);
    }

    /** The comparison above is only worth something if each pattern can match at all. */
    #[Test]
    public function every_pattern_recognises_what_it_forbids(): void
    {
        $examples = [
            "Storage::disk('local')->put('a', 'b');", "Schedule::command('x')->daily();", "Http::post('https://example.org');",
            'fputcsv($handle, $row);', 'public function evaluateRule(): bool', 'Approval::query()->create([]);',
        ];

        foreach (array_keys(self::FORBIDDEN) as $i => $pattern) {
            self::assertMatchesRegularExpression($pattern, $examples[$i]);
        }
    }

    /** A module is reachable, says which permission it costs, and holds or shows something. */
    #[Test]
    public function no_module_is_an_entry_that_opens_onto_nothing(): void
    {
        self::assertCount(19, ComplianceModuleRegistry::all());

        foreach (ComplianceModuleRegistry::every() as $key => $module) {
            self::assertNotSame([], $module->workspaces, $key.' is on no page');
            self::assertTrue($module->kinds() !== [] || $module->panels !== [], $key.' keeps no register and shows no panel');
            self::assertNotSame('', $module->about, $key.' does not say what it is for');
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $module->labelAr.$module->aboutAr, $key.' has no Arabic');
        }

        // The two workspaces between them show every module, so none can be declared and forgotten.
        $shown = array_merge(...array_map(static fn (string $w): array => array_keys(ComplianceModuleRegistry::in($w)), ComplianceModule::WORKSPACES));
        self::assertEqualsCanonicalizing(array_keys(ComplianceModuleRegistry::every()), array_values(array_unique($shown)));
    }

    #[Test]
    public function every_register_belongs_to_a_module_and_every_field_is_named_in_both_languages(): void
    {
        foreach (RecordKindRegistry::all() as $kind) {
            self::assertInstanceOf(RecordKind::class, $kind);
            self::assertTrue(ComplianceModuleRegistry::exists($kind->module), $kind->key.' belongs to no module');

            foreach ($kind->fields as $field) {
                self::assertNotSame('', $field->label);
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $field->labelAr, $kind->key.'.'.$field->key.' has no Arabic name');
            }

            // A register about people must be able to hide who they are.
            if ($kind->namesPeople) {
                self::assertNotSame([], array_filter($kind->fields, static fn ($field): bool => $field->personal), $kind->key.' names people and marks no field as theirs');
            }
        }
    }

    /** Every panel a module declares has a route or an answer behind it. */
    #[Test]
    public function every_panel_a_module_declares_is_answered(): void
    {
        $answered = [
            ComplianceModuleRegistry::PANEL_SCREENING => 'sanctions-runs.index',
            ComplianceModuleRegistry::PANEL_CONTROLS => 'internal-controls.index',
            ComplianceModuleRegistry::PANEL_REGISTRATIONS => 'compliance-modules.show',
            ComplianceModuleRegistry::PANEL_PARTIES => 'compliance-modules.show',
            ComplianceModuleRegistry::PANEL_REGIME => 'compliance-modules.show',
            ComplianceModuleRegistry::PANEL_REQUIRED_AND_HELD => 'compliance-modules.show',
            ComplianceModuleRegistry::PANEL_MARKETS => 'compliance-modules.show',
            ComplianceModuleRegistry::PANEL_INVOICE_READINESS => 'invoice-readiness.show',
            ComplianceModuleRegistry::PANEL_CASES => 'compliance-modules.show',
            ComplianceModuleRegistry::PANEL_CHANGES => 'compliance-modules.show',
            ComplianceModuleRegistry::PANEL_WORKFLOWS => 'compliance-workflows.index',
            ComplianceModuleRegistry::PANEL_KNOWLEDGE => 'legal-knowledge.search',
            ComplianceModuleRegistry::PANEL_REPORTS => 'compliance-reports.index',
            ComplianceModuleRegistry::PANEL_COST => 'legal-cost-entries.index',
            ComplianceModuleRegistry::PANEL_EVIDENCE => 'compliance-reports.show',
        ];

        $declared = array_unique(array_merge(...array_map(static fn (ComplianceModule $m): array => $m->panels, array_values(ComplianceModuleRegistry::every()))));
        self::assertSame([], array_values(array_diff($declared, array_keys($answered))), 'a panel was declared and nothing answers it');

        $names = array_map(static fn ($route): string => (string) $route->getName(), Route::getRoutes()->getRoutes());

        foreach (array_unique($answered) as $route) {
            self::assertContains('api.v1.legal.entities.'.$route, $names);
        }
    }

    /** @return list<string> */
    private static function sources(): array
    {
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Domain/Legal/Modules'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $found[] = $file->getPathname();
            }
        }

        // The controllers of the same modules, which are where a shortcut would be taken.
        return [...$found, ...glob(app_path('Http/Controllers/Api/V1/Legal/Compliance*.php')) ?: [], ...glob(app_path('Http/Controllers/Api/V1/Legal/{Sanctions,InternalControl,LegalCost}Controller.php'), GLOB_BRACE) ?: []];
    }

    private static function withoutComments(string $source): string
    {
        return implode('', array_map(
            static fn (array|string $token): string => is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token,
            token_get_all($source),
        ));
    }
}
