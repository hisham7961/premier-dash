<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a control test looked at, what proved a failure was put right and what shows that a notice
 * was given are evidence like any other. They enter the list the rest is kept in, with the version
 * and the fingerprint the file had that day.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> the short name, the column and the table it points at */
    private const SUBJECTS = [
        'test' => ['compliance_control_test_id', 'compliance_control_tests'],
        'failure' => ['compliance_control_exception_id', 'compliance_control_exceptions'],
        'notice' => ['compliance_notice_id', 'compliance_notices'],
    ];

    private const BEFORE = ['compliance_record_id', 'compliance_requirement_id', 'compliance_assessment_id', 'compliance_workflow_run_step_id'];

    public function up(): void
    {
        Schema::table('compliance_control_exceptions', function (Blueprint $table): void {
            $table->unique(['id', 'legal_entity_id'], 'compliance_control_exceptions_id_entity_unique');
        });

        Schema::table('compliance_evidence', function (Blueprint $table): void {
            foreach (self::SUBJECTS as $name => [$column]) {
                $table->unsignedBigInteger($column)->nullable();
                $table->index($column, 'compliance_evidence_by_'.$name);
            }
        });

        foreach (self::SUBJECTS as $name => [$column, $parent]) {
            // A paper and what it was relied on for belong to one legal entity.
            DB::statement(sprintf(
                'ALTER TABLE compliance_evidence ADD CONSTRAINT compliance_evidence_%s_foreign FOREIGN KEY (%s, legal_entity_id) REFERENCES %s (id, legal_entity_id) ON DELETE CASCADE',
                $name, $column, $parent,
            ));
        }

        $this->supportsOneOf([...self::BEFORE, ...array_column(self::SUBJECTS, 0)]);
    }

    public function down(): void
    {
        DB::table('compliance_evidence')->whereNotNull('compliance_control_test_id')
            ->orWhereNotNull('compliance_control_exception_id')->orWhereNotNull('compliance_notice_id')->delete();
        $this->supportsOneOf(self::BEFORE);

        Schema::table('compliance_evidence', function (Blueprint $table): void {
            $table->dropColumn(array_column(self::SUBJECTS, 0));
        });
        Schema::table('compliance_control_exceptions', function (Blueprint $table): void {
            $table->dropUnique('compliance_control_exceptions_id_entity_unique');
        });
    }

    /** @param  list<string>  $columns */
    private function supportsOneOf(array $columns): void
    {
        DB::statement('ALTER TABLE compliance_evidence DROP CONSTRAINT compliance_evidence_supports_one_thing');
        DB::statement(sprintf('ALTER TABLE compliance_evidence ADD CONSTRAINT compliance_evidence_supports_one_thing CHECK (num_nonnulls(%s) = 1)', implode(', ', $columns)));
    }
};
