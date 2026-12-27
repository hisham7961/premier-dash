<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\ConnectAccount;
use App\Models\ConnectRefused;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStop;
use App\Models\ConnectStream;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What every piece of the connectivity and operational intelligence center is held to: whose a row is, who may name
 * whom, and that no amount is worked out beside the engines.
 */
final class EnterpriseBoundaryTest extends TestCase
{
    use RefreshDatabase;

    /** What each of the three may ever use of the other modules. What it does use today is its row in `ModuleBoundaryTest`. */
    private const MAY_USE = [
        'Fabric' => ['Access', 'Analytics', 'Approvals', 'Money', 'Quality', 'Support'],
        'Connect' => ['Access', 'Approvals', 'Fabric', 'Money', 'Support'],
        'Enterprise' => ['Access', 'Analytics', 'Approvals', 'Budgeting', 'Business', 'Connect', 'Consolidation', 'Dashboards', 'Fabric', 'Intelligence', 'Legal', 'Money', 'Notifications', 'Quality', 'Reporting', 'Research', 'Strategy', 'Support'],
    ];

    /** Which modules may name each of them. Every other one hears of it through a contract of its own. */
    private const NAMED_BY = [
        'Fabric' => ['Connect', 'Enterprise', 'Ai', 'Workforce'],
        'Connect' => ['Enterprise'],
        'Enterprise' => ['Ai', 'Workforce'],
    ];

    /** Tables that are the same for every company. They name no company and no person. */
    private const SHARED = [];

    private const TABLES = ['connect_', 'fabric_', 'enterprise_'];

    /** Folders of theirs outside `Domain`. */
    private const BESIDE = ['Providers/Enterprise', 'Http/Controllers/Api/V1/Enterprise', 'Http/Resources/Enterprise', 'Http/Requests/Enterprise', 'Jobs/Enterprise'];

    #[Test]
    public function every_row_of_it_belongs_to_one_company_and_is_found_only_there(): void
    {
        $models = $this->models();
        $tables = array_values(array_filter(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            static fn (string $table): bool => array_any(self::TABLES, static fn (string $of): bool => str_starts_with($table, $of)),
        ));
        $this->assertGreaterThan(1, count($tables));

        foreach ($tables as $table) {
            $columns = array_column(Schema::getColumns($table), 'nullable', 'name');

            if (in_array($table, self::SHARED, true)) {
                $this->assertSame([], array_intersect(['legal_entity_id', 'company_id', 'user_id'], array_keys($columns)), $table);

                continue;
            }

            $this->assertArrayHasKey($table, $models, $table.' has no model');
            $this->assertFalse($columns['legal_entity_id'] ?? null, $table.' may hold a row of no company');
            $this->assertContains(LegalEntityScoped::class, class_uses_recursive($models[$table]), $table);
            $this->assertStringContainsString('1 = 0', $models[$table]::query()->toRawSql(), $table.' shows something with no company in scope');
        }
    }

    /** @return array<string, array{string}> */
    public static function modules(): array
    {
        return array_map(static fn (string $module): array => [$module], array_combine(array_keys(self::MAY_USE), array_keys(self::MAY_USE)));
    }

    #[Test]
    #[DataProvider('modules')]
    public function a_module_uses_what_it_may_and_is_named_by_whom_it_may(string $module): void
    {
        $used = [];

        foreach ($this->code("Domain/{$module}") as $code) {
            preg_match_all('/\bApp\\\\Domain\\\\(\w+)/', $code, $named);
            $used = [...$used, ...$named[1]];
        }

        $this->assertSame([], array_values(array_diff(array_unique($used), self::MAY_USE[$module], [$module])), "{$module} reaches further than it may");

        $knows = [];

        foreach (array_diff((array) scandir(app_path('Domain')), ['.', '..', $module, ...self::NAMED_BY[$module]]) as $other) {
            foreach ($this->code('Domain/'.$other) as $path => $code) {
                if (preg_match('/\bApp\\\\Domain\\\\'.$module.'\\\\/', $code) === 1) {
                    $knows[] = $path;
                }
            }
        }

        $this->assertSame([], $knows, "{$module} is named by a module that must not know of it");
    }

    /** Money is worked out by the engines of `Intelligence`, in exact decimals. */
    #[Test]
    public function no_figure_goes_through_a_binary_fraction(): void
    {
        $all = array_merge(...array_map($this->code(...), [...array_map(static fn (string $one): string => 'Domain/'.$one, array_keys(self::MAY_USE)), ...self::BESIDE]));

        $this->assertSame([], array_keys(array_filter($all, static fn (string $code): bool => preg_match('/\(float\)|\bfloatval\(|\bround\(|\bnumber_format\(/', $code) === 1)));
    }

    /** A dozen characters such as 1e600000000 ask for a number that fills the memory. What a provider says is read within bounds, and in one place. */
    #[Test]
    public function what_a_provider_says_becomes_a_number_only_within_the_bounds(): void
    {
        $all = $this->code('Domain/Connect/Adapters');

        $this->assertSame(['Domain/Connect/Adapters/Shapes/Amounts.php'], array_keys(array_filter($all, static fn (string $code): bool => str_contains($code, 'BigDecimal::of('))));
        // What takes a text beside a number makes one of it as well.
        $this->assertSame([], array_keys(array_filter($all, static fn (string $code): bool => preg_match('/->(?:plus|minus|multipliedBy|dividedBy|isEqualTo|compareTo)\(\(string\)/', $code) === 1)));
    }

    /** The words of the database and of the program are the same words. */
    #[Test]
    public function what_a_record_can_be_is_the_same_in_the_database_and_in_the_program(): void
    {
        foreach ([
            'connect_accounts_origin_known' => ConnectAccount::ORIGINS,
            'connect_accounts_state_known' => ConnectAccount::STATES,
            'connect_sources_kind_known' => ConnectSource::KINDS,
            'connect_sources_state_known' => ConnectSource::STATES,
            'connect_sources_held_back_known' => ConnectSource::HELD_BACK,
            'connect_streams_state_known' => ConnectStream::STATES,
            'connect_runs_lane_known' => ConnectRun::LANES,
            'connect_runs_mode_known' => ConnectRun::MODES,
            'connect_runs_state_known' => ConnectRun::STATES,
            'connect_refused_kind_known' => ConnectRefused::KINDS,
            'connect_refused_state_known' => ConnectRefused::STATES,
            'connect_stops_scope_known' => ConnectStop::SCOPES,
        ] as $constraint => $words) {
            preg_match_all("/'([a-z_]+)'::character varying/", (string) DB::scalar('select pg_get_constraintdef(oid) from pg_constraint where conname = ?', [$constraint]), $known);
            $this->assertEqualsCanonicalizing($words, $known[1], $constraint);
        }
    }

    /** @return array<string, class-string<Model>> by table */
    private function models(): array
    {
        $models = [];

        foreach (glob(app_path('Models/{Connect,Fabric,Enterprise}*.php'), GLOB_BRACE) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $models[(new $class)->getTable()] = $class;
        }

        return $models;
    }

    /** @return array<string, string> the program without its comments, by path */
    private function code(string $place): array
    {
        if (! is_dir(app_path($place))) {
            return [];
        }

        $code = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path($place), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $code[str_replace(app_path().'/', '', $file->getPathname())] = implode('', array_map(
                static fn (array|string $token): string => is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]),
                token_get_all((string) file_get_contents($file->getPathname())),
            ));
        }

        return $code;
    }
}
