<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Workforce\Orders\Stage;
use App\Models\Concerns\KeptInAnOffice;
use App\Models\Scopes\EmployeeScope;
use App\Models\Scopes\OnesOwnScope;
use App\Models\WorkforceBudget;
use App\Models\WorkforceCostShare;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceKnowledgeRead;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderNeed;
use App\Models\WorkforcePerson;
use App\Models\WorkforcePreference;
use App\Models\WorkforcePublicKnowledge;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What every piece of the workforce is held to: whose a row is, and that nothing leaves the house or goes round the engines. */
final class WorkforceBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private const PLACES = ['Domain/Workforce', 'Providers/Workforce', 'Http/Controllers/Api/V1/Workforce', 'Http/Resources/Workforce', 'Http/Requests/Workforce', 'Jobs/Workforce'];

    /** Tables that are the same for every office. They name no office, no company and no person. */
    private const SHARED = ['workforce_skills', 'workforce_public_knowledge'];

    /** The office itself, and the employee, who may be of several: each has a way of its own to be found. */
    private const NAMED_OTHERWISE = ['workforce_offices', 'workforce_employees'];

    /** What somebody said of themselves, for one office or for all of theirs: it names its person always and is found by nobody else. */
    private const ONE_PERSONS = ['workforce_preferences'];

    /** One kind of row in it stands over every office, and the database holds that no other may name none. */
    private const ALSO_OF_EVERY_OFFICE = ['workforce_holds' => "((scope)::text = 'everything'::text) = (office_id IS NULL)"];

    /** Every module it may ever use. Which of them it does use is the row of `ModuleBoundaryTest`. */
    private const MAY_USE = ['Access', 'Ai', 'Analytics', 'Approvals', 'Budgeting', 'Business', 'Dashboards', 'Intelligence', 'Legal', 'Money', 'Navigation', 'Notifications', 'Quality', 'Reporting', 'Research', 'Strategy', 'Support', 'Workforce'];

    #[Test]
    public function every_private_row_names_its_office_and_is_found_only_there(): void
    {
        $models = $this->models();
        $tables = array_values(array_filter(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false), static fn (string $table): bool => str_starts_with($table, 'workforce_')));
        $this->assertGreaterThan(9, count($tables));

        foreach ($tables as $table) {
            $columns = array_column(Schema::getColumns($table), 'nullable', 'name');

            if (in_array($table, self::SHARED, true)) {
                $this->assertSame([], array_intersect(['office_id', 'legal_entity_id', 'company_id', 'user_id'], array_keys($columns)), $table);

                continue;
            }

            $this->assertArrayHasKey($table, $models, $table.' has no model');

            if (in_array($table, self::ONE_PERSONS, true)) {
                $this->assertFalse($columns['user_id'] ?? null, $table.' may hold a row of nobody');
                $this->assertTrue($models[$table]::hasGlobalScope(OnesOwnScope::class), $table);
            } elseif (! in_array($table, self::NAMED_OTHERWISE, true)) {
                isset(self::ALSO_OF_EVERY_OFFICE[$table])
                    ? $this->assertContains('CHECK (('.self::ALSO_OF_EVERY_OFFICE[$table].'))', array_column(DB::select('select pg_get_constraintdef(oid) as held from pg_constraint where conrelid = ?::regclass', [$table]), 'held'), $table)
                    : $this->assertFalse($columns['office_id'] ?? null, $table.' may hold a row of no office');
                $this->assertContains(KeptInAnOffice::class, class_uses_recursive($models[$table]), $table);
            }

            $this->assertStringContainsString('1 = 0', $models[$table]::query()->toRawSql(), $table.' shows something with no office in scope');
        }

        $this->assertContains(KeptInAnOffice::class, class_uses_recursive(WorkforceOffice::class));
        $this->assertTrue(WorkforceEmployee::hasGlobalScope(EmployeeScope::class));
    }

    #[Test]
    public function nothing_in_it_reaches_odoo_the_mirror_or_anybody_outside(): void
    {
        $mirrored = array_filter(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false), static fn (string $table): bool => $table !== 'companies' && Schema::hasColumns($table, ['odoo_id', 'synced_at']));
        $this->assertGreaterThan(20, count($mirrored));
        $found = [];

        foreach ($this->code() as $path => $code) {
            if (preg_match('/\bApp\\\\Domain\\\\(?:Odoo|Sync)\b|\bHttp::|\bGuzzleHttp\b|\bcurl_\w+\(|\bfsockopen\(|\bMail::|\bmail\(|\bproc_open\(|\bshell_exec\(|\beval\(|file_get_contents\(\s*[\'"]https?:/', $code, $way) === 1) {
                $found[] = $path.' '.$way[0];
            }

            preg_match_all('/(?:table|from|[jJ]oin)\(\s*[\'"](\w+)/', $code, $named);
            $found = [...$found, ...array_map(static fn (string $table): string => $path.' reads '.$table, array_intersect($named[1], $mirrored))];
        }

        $this->assertSame([], $found);
    }

    #[Test]
    public function it_stands_above_the_other_modules_and_none_of_them_knows_it(): void
    {
        $used = [];

        foreach (array_filter($this->code(), static fn (string $path): bool => str_starts_with($path, 'Domain/'), ARRAY_FILTER_USE_KEY) as $code) {
            preg_match_all('/\bApp\\\\Domain\\\\(\w+)/', $code, $named);
            $used = [...$used, ...$named[1]];
        }

        $this->assertSame([], array_values(array_diff(array_unique($used), self::MAY_USE)));

        $knows = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Domain'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_contains($file->getPathname(), '/Domain/Workforce/') && str_contains((string) file_get_contents($file->getPathname()), 'App\\Domain\\Workforce\\')) {
                $knows[] = $file->getPathname();
            }
        }

        $this->assertSame([], $knows);
    }

    /** Money is worked out by the engines, and a share by counting. */
    #[Test]
    public function no_figure_goes_through_a_binary_fraction(): void
    {
        $this->assertSame([], array_keys(array_filter($this->code(), static fn (string $code): bool => preg_match('/\(float\)|\bfloatval\(|\bround\(|\bnumber_format\(/', $code) === 1)));
    }

    /** The words of the database and of the program are the same words. */
    #[Test]
    public function what_a_record_can_be_is_the_same_in_the_database_and_in_the_program(): void
    {
        $known = static function (string $constraint): array {
            preg_match_all("/'([a-z_]+)'::character varying/", (string) DB::scalar('select pg_get_constraintdef(oid) from pg_constraint where conname = ?', [$constraint]), $words);

            return $words[1];
        };

        foreach ([
            'workforce_knowledge_authority_known' => WorkforceKnowledge::AUTHORITIES,
            'workforce_knowledge_confidence_known' => WorkforceKnowledge::CONFIDENCES,
            'workforce_knowledge_kind_known' => WorkforceKnowledge::KINDS,
            'workforce_knowledge_layer_known' => WorkforceKnowledge::LAYERS,
            'workforce_knowledge_reads_purpose_known' => WorkforceKnowledgeRead::PURPOSES,
            'workforce_knowledge_state_known' => WorkforceKnowledge::STATES,
            'workforce_knowledge_terms_kind_known' => WorkforceKnowledge::KINDS,
            'workforce_knowledge_visibility_known' => WorkforceKnowledge::VISIBILITIES,
            'workforce_preferences_kind_known' => WorkforcePreference::KINDS,
            'workforce_public_knowledge_kind_known' => WorkforcePublicKnowledge::KINDS,
            'workforce_public_knowledge_state_known' => WorkforcePublicKnowledge::STATES,
            'workforce_offices_state_known' => WorkforceOffice::STATES,
            'workforce_people_part_known' => WorkforcePerson::PARTS,
            'workforce_people_standing_known' => WorkforcePerson::STANDINGS,
            'workforce_employees_kind_known' => WorkforceEmployee::KINDS,
            'workforce_deployments_state_known' => WorkforceDeployment::STATES,
            'workforce_deployment_versions_state_known' => WorkforceDeploymentVersion::STATES,
            'workforce_orders_kind_known' => WorkforceOrder::KINDS,
            'workforce_orders_priority_known' => WorkforceOrder::PRIORITIES,
            'workforce_orders_risk_known' => WorkforceOrder::RISKS,
            'workforce_order_needs_kind_known' => WorkforceOrderNeed::KINDS,
            'workforce_orders_stage_known' => array_column(Stage::cases(), 'value'),
            'workforce_budgets_scope_known' => WorkforceBudget::SCOPES,
            'workforce_budgets_state_known' => WorkforceBudget::STATES,
            'workforce_budgets_when_near_known' => WorkforceBudget::WHEN_NEAR,
            'workforce_cost_shares_how_known' => WorkforceCostShare::WAYS,
        ] as $constraint => $words) {
            $this->assertEqualsCanonicalizing($words, $known($constraint), $constraint);
        }
    }

    /** @return array<string, class-string<Model>> by table */
    private function models(): array
    {
        $models = [];

        foreach (glob(app_path('Models/Workforce*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $models[(new $class)->getTable()] = $class;
        }

        return $models;
    }

    /** @return array<string, string> the program without its comments, by path */
    private function code(): array
    {
        $code = [];

        foreach (array_filter(array_map(app_path(...), self::PLACES), is_dir(...)) as $place) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($place, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $code[str_replace(app_path().'/', '', $file->getPathname())] = implode('', array_map(
                    static fn (array|string $token): string => is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]),
                    token_get_all((string) file_get_contents($file->getPathname())),
                ));
            }
        }

        $this->assertNotSame([], $code);

        return $code;
    }
}
