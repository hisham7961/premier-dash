<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Standing;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use App\Models\LegalEntity;
use App\Models\Scopes\BothOptionsScope;
use App\Models\Scopes\HoldsAllItsCompaniesScope;
use App\Models\Scopes\OfAGroupViewScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ReadsTheLegalCode;
use Tests\TestCase;

/**
 * What the strategic center and the public research under it may never do, whoever adds to them.
 *
 * `ModuleBoundaryTest` holds which modules they may name. This holds what could be done without naming one.
 */
final class StrategyBoundaryTest extends TestCase
{
    use ReadsTheLegalCode;
    use RefreshDatabase;

    private const PLACES = ['Domain/Strategy', 'Domain/Research', 'Providers/Strategy', 'Http/Controllers/Api/V1/Strategy', 'Http/Resources/Strategy', 'Http/Requests/Strategy'];

    /** Who is in a set of books, which everything here is told apart by. It is no figure. */
    private const NAMES_THE_BOOKS = ['companies'];

    /**
     * Tables of the center that conclude nothing from what a reader might not see, so that no row of them
     * says which permissions it takes.
     */
    private const CONCLUDES_NOTHING = [
        'strategy_companies' => 'whether the center is on',
        'strategy_evidence_links' => 'two numbers, and the evidence behind one says what it takes',
        'strategy_evidence_sightings' => 'the days a piece of evidence was seen again, and the evidence says what it takes',
        'strategy_score_models' => 'weights somebody approved',
        'strategy_saved_views' => 'an address somebody keeps for themselves, which asks for its rights when it is opened',
        'strategy_score_proposals' => 'weights somebody asks for',
        'strategy_inbox_marks' => 'what one person has seen or put off, which only that person is told',
        'strategy_guardians' => 'when a guardian looks, and whom it tells',
        'strategy_guardian_versions' => 'how a guardian was set, and why',
        'strategy_officer_mandates' => 'what the strategy adviser may do on its own',
        'strategy_officer_runs' => 'a day of the strategy adviser, and whether it ended',
        'strategy_officer_steps' => 'a piece of its work, which everybody may see; what it came to says what it takes',
        'strategy_opportunity_looks' => 'what each question came to, and each answer in it says what it takes',
        'strategy_guardian_proposals' => 'limits somebody asks for, or that follow from how alarms were judged',
        'strategy_group_view_members' => 'which companies a record of several is about, and the record says what it takes',
    ];

    /**
     * Records about several companies at once, which no column can say the owner of. Each names the scope that
     * asks for every company behind it, and `GroupRecordsTest` and `CapitalTest` show what holding one of two opens.
     */
    private const OF_SEVERAL = [
        'strategy_group_views' => HoldsAllItsCompaniesScope::class,
        'strategy_group_view_versions' => OfAGroupViewScope::class,
        'strategy_capital_ties' => BothOptionsScope::class,
    ];

    /** What the pieces stand on. It says what is known, and concludes nothing itself. */
    private const GROUND = ['Approval', 'Center', 'Contracts', 'Evidence', 'Figures', 'Parties', 'Ports', 'Profile', 'Scoring', 'Work'];

    #[Test]
    public function nothing_in_them_reaches_odoo(): void
    {
        $found = [];

        foreach ($this->code() as $path => $code) {
            foreach (self::waysOut($code) as $way) {
                $found[] = $path.' '.$way;
            }
        }

        $this->assertSame([], $found);
    }

    /** A figure comes from the engines, which know what may be added to what. */
    #[Test]
    public function nothing_in_them_reads_a_mirrored_table(): void
    {
        $mirrored = array_values(array_filter(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            static fn (string $table): bool => ! in_array($table, self::NAMES_THE_BOOKS, true) && Schema::hasColumns($table, ['odoo_id', 'synced_at']),
        ));
        $this->assertGreaterThan(20, count($mirrored));

        $models = array_filter($this->models(), static fn (string $model): bool => in_array((new $model)->getTable(), $mirrored, true));
        $this->assertGreaterThan(20, count($models));

        $found = [];

        foreach ($this->code() as $path => $code) {
            foreach ($models as $model) {
                if (preg_match('/\buse '.preg_quote($model, '/').'\b/', $code) === 1) {
                    $found[] = $path.' reads '.class_basename($model);
                }
            }

            preg_match_all('/(?:table|from|[jJ]oin)\(\s*[\'"](\w+)/', $code, $named);
            $found = [...$found, ...array_map(static fn (string $table): string => $path.' reads '.$table, array_intersect($named[1], $mirrored))];
        }

        $this->assertSame([], $found);
    }

    /** A public page is read by `Research`, behind its rules for hosts. */
    #[Test]
    public function the_center_opens_no_address_itself(): void
    {
        $found = array_keys(array_filter($this->code(), static fn (string $code, string $path): bool => ! str_starts_with($path, 'Domain/Research/')
            && preg_match('/\bHttp::|\bGuzzleHttp\b|\bcurl_\w+\(|\bfsockopen\(|file_get_contents\(\s*[\'"]https?:/', $code) === 1, ARRAY_FILTER_USE_BOTH));

        $this->assertSame([], $found);
    }

    /** What it works out stays in the application, and a file leaves by the one door every file leaves by. */
    #[Test]
    public function nothing_in_the_center_writes_to_anybody_outside(): void
    {
        $found = array_keys(array_filter($this->code(), static fn (string $code): bool => preg_match('/\bMail::|\bNotification::route\(|\bmail\(|\bSmtpTransport\b|\bftp_\w+\(|\bproc_open\(|\bshell_exec\(/', $code) === 1));

        $this->assertSame([], $found);
    }

    /** A binary fraction cannot hold a tenth, so an amount that went through one is another amount. */
    #[Test]
    public function no_figure_goes_through_a_binary_fraction(): void
    {
        $found = array_keys(array_filter($this->code(), static fn (string $code, string $path): bool => str_starts_with($path, 'Domain/Strategy/')
            && preg_match('/\(float\)|\bfloatval\(|\bnumber_format\(|[?:]\s*float\b/', $code) === 1, ARRAY_FILTER_USE_BOTH));

        $this->assertSame([], $found);
    }

    /**
     * What a piece concludes about a company rests on what is known of it, so whoever is given a company is
     * given its knowledge as well. Asked of every piece that is there, whichever were built since.
     */
    #[Test]
    public function every_entry_of_a_piece_is_given_what_is_known_of_the_company(): void
    {
        $pieces = array_filter(array_keys($this->code()), static fn (string $path): bool => preg_match('#^Domain/Strategy/(\w+)/#', $path, $in) === 1 && ! in_array($in[1], self::GROUND, true));
        $found = array_merge([], ...array_map(self::entriesWithoutKnowledge(...), array_values(array_map(static fn (string $path): string => 'App\\'.strtr(substr($path, 0, -4), '/', '\\'), $pieces))));

        $this->assertSame([], $found);

        // The rule finds what it is meant to find.
        $this->assertSame(['concludes'], array_map(static fn (string $entry): string => Str::after($entry, '::'), self::entriesWithoutKnowledge((new class
        {
            public function concludes(LegalEntity $company): void {}

            public function knows(LegalEntity $company, Knowledge $who): void {}
        })::class)));
    }

    /**
     * A part that tells of so many and no more counts them past what the reader put off, or whoever put off all
     * that is listed would never be told of the next ones.
     */
    #[Test]
    public function what_a_reader_put_off_takes_no_place_in_a_part_that_tells_only_of_the_first(): void
    {
        $parts = array_map(static fn (object $part): string => $part::class, [...$this->app->tagged(SaysWhatWaits::class)]);
        $this->assertGreaterThan(12, count($parts));
        $found = array_filter($parts, static function (string $part): bool {
            $reads = self::withoutItsComments(self::sourceOf(new \ReflectionMethod($part, 'waiting')));

            return preg_match('/->(?:limit|take)\((?!\$putOff->reading\()/', $reads) === 1 || preg_match('/hasMoreBehind/', $reads) === 1;
        });

        $this->assertSame([], array_values($found));
    }

    /** Pages of the public are shared, and one that said for whom it was read would tell the others. */
    #[Test]
    public function nothing_in_research_knows_a_company(): void
    {
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            if (preg_match('/^research_(?:pages|page_versions|observations|hosts)$/', $table) === 1) {
                $this->assertSame([], array_intersect(Schema::getColumnListing($table), ['company_id', 'legal_entity_id', 'user_id', 'asked_by', 'odoo_connection_id']), $table);
            }
        }

        $knows = array_keys(array_filter(Arr::where($this->code(), static fn (string $code, string $path): bool => str_starts_with($path, 'Domain/Research/')),
            static fn (string $code): bool => preg_match('/App\\\\Domain\\\\(?:Legal|Strategy|Ai)\b/', $code) === 1));

        $this->assertSame([], $knows);
    }

    #[Test]
    public function every_table_of_the_center_is_of_one_company_and_says_what_it_takes(): void
    {
        $models = [];

        foreach ($this->models() as $model) {
            $models[(new $model)->getTable()] = $model;
        }

        $tables = array_values(array_filter(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            static fn (string $table): bool => str_starts_with($table, 'strategy_'),
        ));
        $this->assertGreaterThanOrEqual(8, count($tables));

        foreach (self::OF_SEVERAL as $table => $scope) {
            $this->assertContains($table, $tables);
            $this->assertFalse(Schema::hasColumn($table, 'legal_entity_id'), $table.' is of one company');
            $model = $models[$table] ?? $this->fail($table.' has no model');
            $this->assertNotEmpty(array_filter((new $model)->getGlobalScopes(), static fn (mixed $one): bool => $one instanceof $scope), $table.' is open to whoever holds one of its companies');
        }

        foreach (array_diff($tables, array_keys(self::OF_SEVERAL)) as $table) {
            $of = Arr::first(Schema::getColumns($table), static fn (array $column): bool => $column['name'] === 'legal_entity_id');
            $this->assertNotNull($of, $table.' does not say whose it is');
            $this->assertFalse($of['nullable'], $table.' may leave open whose it is');

            $uses = class_uses_recursive($models[$table] ?? $this->fail($table.' has no model'));
            $this->assertContains(LegalEntityScoped::class, $uses, $table);

            if (! isset(self::CONCLUDES_NOTHING[$table])) {
                $this->assertContains(ReadWithItsNeeds::class, $uses, $table);
                $this->assertTrue(Schema::hasColumn($table, 'needs'), $table);
            }
        }

        $this->assertSame([], array_diff(array_keys(self::CONCLUDES_NOTHING), $tables));
    }

    /** The files are loaded by their names, so a sentence that is there in one language only is a key in the other. */
    #[Test]
    public function every_sentence_of_the_center_is_there_in_both_languages(): void
    {
        $files = array_map(basename(...), glob(lang_path('en/strategy_*.php')) ?: []);
        $this->assertSame($files, array_map(basename(...), glob(lang_path('ar/strategy_*.php')) ?: []));
        $this->assertContains('strategy_core.php', $files);

        foreach ($files as $file) {
            [$english, $arabic] = [Arr::dot(require lang_path('en/'.$file)), Arr::dot(require lang_path('ar/'.$file))];
            $this->assertSame([], array_diff_key($english, $arabic) + array_diff_key($arabic, $english), $file);

            foreach ($english as $key => $sentence) {
                preg_match_all('/:([a-z_]+)/', (string) $sentence, $here);
                preg_match_all('/:([a-z_]+)/', (string) $arabic[$key], $there);
                $this->assertSame([], array_diff(array_unique($here[1]), $there[1]), $file.' '.$key);
            }
        }

        foreach (['sections' => Section::ALL, 'standing' => Standing::ALL] as $list => $codes) {
            $this->assertSame([], array_diff($codes, array_keys((array) trans('strategy_core.'.$list))), $list);
        }
    }

    /** @return list<string> public methods that take a company and not what is known of it, unless a contract asks for exactly that */
    private static function entriesWithoutKnowledge(string $class): array
    {
        if (! class_exists($class)) {
            return [];
        }

        $about = new \ReflectionClass($class);
        $agreed = array_merge([], ...array_map(static fn (\ReflectionClass $contract): array => array_column($contract->getMethods(), 'name'), array_values($about->getInterfaces())));
        $found = [];

        foreach ($about->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $takes = array_map(static fn (\ReflectionParameter $one): string => ltrim((string) $one->getType(), '?'), $method->getParameters());

            if ($method->class === $class && ! $method->isConstructor() && ! in_array($method->name, $agreed, true)
                && in_array(LegalEntity::class, $takes, true) && ! in_array(Knowledge::class, $takes, true)) {
                $found[] = $class.'::'.$method->name;
            }
        }

        return $found;
    }

    private static function sourceOf(\ReflectionMethod $method): string
    {
        $lines = file((string) $method->getFileName()) ?: [];

        return '<?php '.implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }

    /** @return array<string, string> by its place under `app/`, without its comments */
    private function code(): array
    {
        $code = [];

        foreach (self::PLACES as $place) {
            if (! is_dir(app_path($place))) {
                continue;
            }

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path($place), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $code[str_replace(app_path().'/', '', $file->getPathname())] = self::withoutItsComments((string) file_get_contents($file->getPathname()));
            }
        }

        $this->assertGreaterThan(70, count($code), 'The modules were not found, so this reads nothing.');

        return $code;
    }

    /** @return list<class-string<Model>> */
    private function models(): array
    {
        $models = array_map(static fn (string $file): string => 'App\\Models\\'.basename($file, '.php'), glob(app_path('Models/*.php')) ?: []);

        return array_values(array_filter($models, static fn (string $model): bool => is_subclass_of($model, Model::class) && ! (new \ReflectionClass($model))->isAbstract()));
    }
}
