<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Models\ReportSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Guards on §24's module surface that a feature test cannot reach.
 *
 * Each of these is about a disagreement that would appear later, in another module, as a bug nobody
 * would trace back here: a control whose test frequency no report schedule can deliver, a registry
 * that names a table nothing created, a new figure whose column name makes it a compliance score by
 * another name.
 */
final class ComplianceModuleCoverageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every cadence a report can be scheduled on is a frequency a control may declare.
     *
     * The containment runs one way on purpose. A control may be tested quarterly even though no
     * report is scheduled quarterly — that is a gap in reporting, not a contradiction — but a report
     * cadence with no matching control frequency would mean a reviewer could schedule a control
     * review this platform has no word for, and the schedule would quietly deliver nothing.
     */
    #[Test]
    public function every_report_cadence_is_a_control_frequency(): void
    {
        foreach (ReportSchedule::CADENCES as $cadence) {
            $this->assertContains(
                $cadence,
                ControlVocabulary::FREQUENCIES,
                'A report may be scheduled '.$cadence.', and no control may declare that frequency.',
            );
        }
    }

    /** Every module key is a readable lower-case identifier, because clients route on it. */
    #[Test]
    public function every_module_key_is_a_stable_identifier(): void
    {
        foreach (ComplianceModuleRegistry::keys() as $key) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $key);
        }

        $this->assertSame(
            ComplianceModuleRegistry::keys(),
            array_values(array_unique(ComplianceModuleRegistry::keys())),
            'Two modules share a key, so one of them is unreachable.',
        );
    }

    /**
     * Every record store a module names is an Eloquent model whose table exists.
     *
     * The failure this catches is a registry that went on naming a model after the migration behind
     * it was renamed — which turns §24's "no placeholder entries" promise into a tile that opens onto
     * a 500.
     */
    #[Test]
    public function every_declared_record_store_resolves_to_a_table_that_exists(): void
    {
        foreach (ComplianceModuleRegistry::withARecordStore() as $key => $module) {
            $class = (string) $module->recordModel;

            $this->assertTrue(class_exists($class), $key.' names a missing class: '.$class);
            $this->assertTrue(is_subclass_of($class, Model::class), $key.' names a non-model: '.$class);

            /** @var Model $model */
            $model = new $class;
            $table = $model->getTable();

            $this->assertNotEmpty(
                DB::table('information_schema.tables')
                    ->where('table_schema', 'public')
                    ->where('table_name', $table)
                    ->get(),
                $key.' names '.$class.', whose table '.$table.' does not exist.',
            );
        }
    }

    /**
     * No §24 table holds a column that is a compliance score by another name.
     *
     * §4 forbids a single number that says how compliant a business is, and the way one arrives is
     * never as a figure somebody designed — it is as a stored percentage on a table that already
     * exists, added because a screen wanted one value instead of four.
     */
    #[Test]
    public function no_new_module_table_stores_a_verdict_as_a_number(): void
    {
        $tables = [
            'sanctions_screening_runs',
            'sanctions_potential_matches',
            'compliance_controls',
            'compliance_control_tests',
            'compliance_control_exceptions',
            'legal_costs',
            'compliance_records',
            'compliance_requirements',
            'compliance_assessments',
            'compliance_workflow_runs',
            'compliance_report_definitions',
        ];

        foreach ($tables as $table) {
            $columns = DB::table('information_schema.columns')
                ->where('table_schema', 'public')
                ->where('table_name', $table)
                ->pluck('column_name')
                ->all();

            $this->assertNotEmpty($columns, $table.' does not exist');

            foreach ([
                'compliance_score', 'compliance_percent', 'compliance_rate', 'risk_score',
                'readiness_score', 'legal_health', 'effectiveness_score', 'confidence_score',
            ] as $forbidden) {
                $this->assertNotContains(
                    $forbidden,
                    $columns,
                    $table.'.'.$forbidden.' stores a verdict as a number, which §4 forbids.',
                );
            }
        }
    }
}
