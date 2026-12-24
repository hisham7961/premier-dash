<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\SimulatedBasis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two guarantees §20 makes that no feature test can make for it — V4 R20.1, R20.24.
 *
 * Both are about absence, and absence is what a feature test cannot see. A test that runs a
 * simulation and finds no filing was written has shown that *this* simulation wrote none; the
 * requirement is that no path exists.
 *
 * ## Why this test imports both modules when the code may not
 *
 * `ARCHITECTURE.md` §2 gives `Legal` a dependency on `Access`, `Approvals` and `Money` and on
 * nothing else, so `SimulatedBasis` restates V3's badge sentence rather than importing it — the
 * argument `RiskVocabulary` makes about `Stratum` and `Finding`, for the same reason: a real module
 * dependency bought for a string.
 *
 * `ModuleBoundaryTest` reads only `app/Domain`, so a test may import what the code may not, and this
 * is the place that closes the gap the import would have closed. It fails in **both** directions: a
 * sentence changed in `SimulationEngine` and not here is as much a defect as the reverse, because a
 * badge that said one thing on the finance column and another on the tax column would be worse than
 * no badge at all — only half the readers could see the discrepancy.
 */
final class SimulationBoundaryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Models whose tables a simulation may never write.
     *
     * The list is of record classes rather than table names, because a write goes through a model
     * here and a class name is what a source file can be searched for. `WhatIfScenario` is absent
     * on purpose: that is the row a scenario IS, and `Approval` and `AuditLog` are absent because
     * §29 requires an approval to be recorded and R20.23 requires a refusal to be.
     *
     * @var list<string>
     */
    private const MAY_NOT_WRITE = [
        'LegalObligation',
        'LegalObligationTask',
        'LegalEntityRegistration',
        'LegalEntityEstablishment',
        'LegalEntityFact',
        'LegalRule',
        'LegalRuleVersion',
        'LegalSource',
        'LegalSourceVersion',
        'CountryPack',
        'CountryPackVersion',
        'LegalRisk',
        'LegalPenalty',
        'LegalCase',
        'GovernanceAct',
        'Invoice',
        'InvoiceItem',
        'InvoiceTax',
        'Partner',
        'PurchaseOrder',
        'InventoryMovement',
        'Company',
        'OdooConnection',
    ];

    /** Methods that write. A simulation may call none of them on a forbidden model. */
    private const WRITES = ['create', 'insert', 'update', 'updateOrCreate', 'firstOrCreate', 'save', 'delete', 'forceFill', 'upsert'];

    #[Test]
    public function the_simulated_basis_sentence_is_the_one_the_v3_engine_publishes(): void
    {
        // R20.24: every simulated figure carries SimulationEngine::BASIS and BASIS_AR. §20's four
        // extra blocks carry the same sentence, not a second one that reads slightly differently.
        $this->assertSame(SimulationEngine::BASIS, SimulatedBasis::SIMULATED);
        $this->assertSame(SimulationEngine::BASIS_AR, SimulatedBasis::SIMULATED_AR);

        // And the legal badge is that sentence plus §20's own clause, in both languages.
        $this->assertStringStartsWith(SimulationEngine::BASIS, SimulatedBasis::legal());
        $this->assertStringStartsWith(SimulationEngine::BASIS_AR, SimulatedBasis::legalAr());
        $this->assertStringContainsString(SimulatedBasis::NOT_DECIDED, SimulatedBasis::legal());
        $this->assertStringContainsString(SimulatedBasis::NOT_DECIDED_AR, SimulatedBasis::legalAr());
    }

    #[Test]
    public function every_figure_the_simulated_basis_produces_is_estimated_or_a_range(): void
    {
        /*
         * Never `ok`. A §20 figure that came back `ok` would be badged by both clients as measured,
         * and the clients are right to do that — which is why the decision is made in one place
         * rather than at each call site, and why that place is asserted here.
         */
        $this->assertTrue(SimulatedBasis::estimated(1)->isEstimated());
        $this->assertFalse(SimulatedBasis::estimated(1)->isRange());
        $this->assertTrue(SimulatedBasis::range(1, 2)->isRange());

        // A range is deliberately not available: `isAvailable()` is false for one, so a caller that
        // has not been taught about bands treats it as nothing to show rather than reading its null
        // value as nought.
        $this->assertFalse(SimulatedBasis::range(1, 2)->isAvailable());

        foreach ([SimulatedBasis::estimated(1), SimulatedBasis::range(1, 2)] as $metric) {
            $this->assertSame(SimulatedBasis::legal(), $metric->basis);
            $this->assertSame(SimulatedBasis::legalAr(), $metric->basisAr);
        }
    }

    #[Test]
    public function no_class_in_the_simulation_module_writes_to_a_record_a_simulation_may_not_change(): void
    {
        /*
         * R20.24: *"no simulation path writes to the ledger, the Odoo mirror, a tax filing, a posted
         * liability or an obligation status."* A feature test can only show that one run wrote
         * nothing. This shows there is nowhere for a write to be.
         *
         * Read from the source rather than by running it, because the paths that matter are the ones
         * nobody has exercised: the branch for the scenario type somebody adds next year.
         */
        $offences = [];

        foreach ($this->sources() as $path => $code) {
            /*
             * Comments stripped first, and that is not a convenience. `LegalScenarioLibrary` names
             * `LegalRuleVersion` in a docblock a few lines above a `forceFill()` on the scenario
             * row, which a proximity match over raw source reports as a write to the rule. A guard
             * that cries wolf on a docblock is a guard somebody eventually deletes, so it reads
             * statements.
             */
            $statements = $this->withoutComments($code);

            foreach (self::MAY_NOT_WRITE as $model) {
                foreach (self::WRITES as $method) {
                    // `Model::query()->create(` and `$model->save(` both, and the fluent forms in
                    // between: the model's name followed by a write, within one statement.
                    if (preg_match('/\b'.$model.'\b[^;]{0,200}->'.$method.'\s*\(/s', $statements) === 1) {
                        $offences[] = basename($path).' reaches '.$model.'->'.$method.'()';
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($offences)), implode("\n", array_unique($offences)));
    }

    #[Test]
    public function only_the_scenario_and_its_run_are_ever_written(): void
    {
        /*
         * The list above names what may not be written, and a list like that is what somebody
         * forgets to add the next table to. So the other way round as well: these two files write,
         * and nothing else that takes part in a simulation contains a write at all.
         */
        $may = ['LegalScenarioLibrary.php', 'ScenarioRuns.php'];
        $taking = [
            ...$this->sources(),
            ...$this->files('Http/Support/LegalSimulation.php', 'Http/Support/ScenarioCash.php', 'Http/Controllers/Api/V1/Legal/LegalSimulationController.php'),
            ...$this->files('Domain/Intelligence/WhatIf/SimulationEngine.php', 'Domain/Intelligence/CashFlow/SupposedCashSchedule.php'),
        ];
        $writes = '/(?:->|::)(?:create|insert|insertGetId|insertOrIgnore|update|updateOrCreate|updateOrInsert|firstOrCreate|save|saveQuietly|push|delete|forceDelete|forceFill|upsert|increment|decrement|sync|attach|detach|statement|unprepared)\s*\(/';

        foreach ($taking as $path => $code) {
            if (in_array(basename($path), $may, true)) {
                continue;
            }

            // The library's own `save` is what the controller calls; it is one of the two files.
            $code = str_replace('$this->library->save(', '', $this->withoutComments($code));

            $this->assertSame(0, preg_match($writes, $code, $found), basename($path).' writes: '.($found[0] ?? ''));
        }

        // And those two write through the two models they are about, by name.
        foreach ($may as $file) {
            $code = $this->withoutComments((string) file_get_contents(app_path('Domain/Legal/Simulation/'.$file)));
            $this->assertStringNotContainsString('DB::table', $code, $file.' writes past the models');
            preg_match_all('/\b([A-Z]\w+)::query\(\)->(?:create|updateOrCreate|firstOrCreate)\(/', $code, $found);
            $this->assertSame([], array_values(array_diff($found[1], ['WhatIfScenario', 'WhatIfScenarioRun'])));
        }
    }

    #[Test]
    public function there_is_one_place_a_baseline_is_measured_and_one_table_a_question_is_kept_in(): void
    {
        /*
         * A second simulator would start as a small one: somebody reads the revenue for a period
         * here, multiplies it there, and the two screens disagree by the rounding. So the legal half
         * reads no measured figure and multiplies none, and the class that joins the two does no
         * arithmetic of its own.
         */
        foreach ($this->sources() as $path => $code) {
            $code = $this->withoutComments($code);

            foreach (['Analytics\\Kpi', 'FinanceMetrics', 'SalesMetrics', 'Domain\\Intelligence', 'DB::table', 'DB::select'] as $reader) {
                $this->assertStringNotContainsString($reader, $code, basename($path).' reads '.$reader);
            }
        }

        foreach ($this->files('Http/Support/LegalSimulation.php', 'Http/Support/ScenarioCash.php') as $path => $code) {
            $this->assertSame(
                0,
                preg_match('/->(?:plus|minus|multipliedBy|dividedBy)\s*\(/', $this->withoutComments($code), $found),
                basename($path).' works a figure out: '.($found[0] ?? ''),
            );
        }

        $asking = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php' || str_contains($file->getPathname(), '/Intelligence/WhatIf/')) {
                continue;
            }

            if (preg_match('/\bSimulationEngine\s+\$|\bSimulationEngine::class/', $this->withoutComments((string) file_get_contents($file->getPathname()))) === 1) {
                $asking[] = basename($file->getPathname());
            }
        }

        sort($asking);
        // What a competitor does is supposed in cases over the figures of one offer, by the same engine,
        // and so is an option the board weighs that turns a price or a cost.
        $this->assertSame(['AnalysisDrawn.php', 'EffectOnUs.php', 'LegalSimulation.php', 'PacketMaker.php', 'Profitability.php', 'ScenarioTool.php', 'Ways.php', 'WhatIfController.php'], $asking, 'another class asks the engine directly');

        // The executives' review takes the measured period from the engine and supposes nothing about it.
        preg_match_all('/->under\(\$\w+, (\[.*?\]|[^,]+),/', (string) file_get_contents(app_path('Domain/Ai/Executives/Steps/Profitability.php')), $supposed);
        $this->assertSame(['[]'], $supposed[1], 'a review of what was measured now supposes a change');

        // The question lives where every other scenario does, and beside it only what a run read.
        $tables = array_column(DB::select(
            "select tablename from pg_tables where schemaname = 'public' and (tablename like '%scenario%' or tablename like '%simulat%') order by tablename",
        ), 'tablename');
        $this->assertSame(['what_if_scenario_runs', 'what_if_scenarios'], $tables);
    }

    #[Test]
    public function the_simulation_module_imports_no_module_the_boundary_map_withholds(): void
    {
        /*
         * The central architectural question of §20, asserted rather than left in a comment.
         * `Legal` may import `Access`, `Approvals` and `Money`; `Intelligence` is not on that list
         * and `Legal` is not on `Intelligence`'s either, so a legal scenario is expressed in Legal's
         * own vocabulary and composed with the what-if engine at the HTTP boundary.
         *
         * `ModuleBoundaryTest` would catch this too. It is asserted here as well because this
         * directory is the one place somebody will be tempted: the engine is right there, and the
         * import looks like reuse.
         */
        foreach ($this->sources() as $path => $code) {
            preg_match_all('/^use\s+App\\\\Domain\\\\([A-Za-z]+)/m', $code, $matches);

            foreach ($matches[1] as $module) {
                $this->assertContains(
                    $module,
                    ['Legal', 'Access', 'Approvals', 'Money', 'Analytics', 'Support'],
                    basename($path).' imports App\\Domain\\'.$module.', which ARCHITECTURE.md §2 does '
                        .'not give the Legal module.',
                );
            }
        }
    }

    #[Test]
    public function every_modelled_scenario_type_is_also_a_declared_one(): void
    {
        // A type that could be run and could not be named. The catalogue derives `modelled` from
        // MODELLED, so a stray entry there would be a type the validator accepts and the catalogue
        // cannot describe.
        foreach (LegalScenarioType::MODELLED as $type) {
            $this->assertContains($type, LegalScenarioType::ALL, $type.' is modelled and not declared');
        }

        $this->assertSame(
            count(LegalScenarioType::MODELLED),
            count(array_unique(LegalScenarioType::MODELLED)),
            'a scenario type is listed as modelled twice',
        );
    }

    /**
     * The same source with every comment and docblock removed.
     *
     * So that a class named in an explanation is not read as a call to it. Prose is how this module
     * refers to things it deliberately does not touch — `ARCHITECTURE.md` §2's pint note is the
     * same point from the other side — and a guard that could not tell the two apart would be
     * telling engineers to stop explaining themselves.
     */
    private function withoutComments(string $code): string
    {
        $kept = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $kept .= is_array($token) ? $token[1] : $token;
        }

        return $kept;
    }

    /** @return array<string, string> */
    private function files(string ...$paths): array
    {
        return array_combine(
            array_map(app_path(...), $paths),
            array_map(static fn (string $path): string => (string) file_get_contents(app_path($path)), $paths),
        );
    }

    /**
     * Every PHP file of the simulation module, keyed by path.
     *
     * @return array<string, string>
     */
    private function sources(): array
    {
        $base = app_path('Domain/Legal/Simulation');

        $this->assertDirectoryExists($base);

        $sources = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $sources[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }

        $this->assertNotEmpty($sources, 'the simulation module has no sources — this guard is vacuous');

        return $sources;
    }
}
