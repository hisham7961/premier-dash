<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A kind of another module goes by its module and its name, and needs no change of the table to be let in. */
return new class extends Migration
{
    /** As it stood before, so that taking this back leaves the table as it was. */
    private const LEGAL = [
        'obligation_filing', 'obligation_evidence', 'obligation_review', 'source_review', 'rule_review', 'registration_renewal',
        'general', 'risk_corrective_action', 'recall_action', 'correspondence_action', 'audit_remediation', 'audit_review',
        'compliance_review', 'guardrail_escalation', 'guardrail_remediation', 'lifecycle_stage', 'outward_answer', 'adviser_review',
        'adviser_request', 'report_action', 'product_file_action', 'closing_information',
    ];

    private const PLURAL = ['risk_corrective_action', 'recall_action', 'correspondence_action', 'report_action', 'product_file_action'];

    public function up(): void
    {
        Schema::table('tasks', static function (Blueprint $table): void {
            // One of several of its kind on its record. Which legal kinds are is in the index by name.
            $table->boolean('one_of_several')->default(false);
        });

        $this->kinds(self::listed(self::LEGAL)." OR kind ~ '^[a-z]+(\\.[a-z_]+)+$'");
        $this->oneLive(' AND NOT one_of_several');
    }

    public function down(): void
    {
        DB::table('tasks')->whereRaw("kind like '%.%'")->delete();
        $this->kinds(self::listed(self::LEGAL));
        $this->oneLive('');
        Schema::table('tasks', static fn (Blueprint $table) => $table->dropColumn('one_of_several'));
    }

    private function kinds(string $known): void
    {
        DB::statement('ALTER TABLE tasks DROP CONSTRAINT tasks_kind_known');
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK ('.$known.')');
    }

    private function oneLive(string $and): void
    {
        DB::statement('DROP INDEX tasks_one_live_per_subject_and_kind');
        DB::statement('CREATE UNIQUE INDEX tasks_one_live_per_subject_and_kind ON tasks (subject_type, subject_id, kind) '
            ."WHERE subject_type IS NOT NULL AND state IN ('open', 'in_progress', 'blocked') AND NOT ".self::listed(self::PLURAL).$and);
    }

    /** @param  list<string>  $kinds */
    private static function listed(array $kinds): string
    {
        return "(kind IN ('".implode("', '", $kinds)."'))";
    }
};
