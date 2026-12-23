<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A duty has one of three origins: a rule found it, a person added it, or it came in from a list the
 * company keeps. The last two say who brought it and on what basis, and one that no rule describes
 * goes by the name it was given.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->string('manual_title', 200)->nullable()->after('manual_provenance');
            $table->string('manual_title_ar', 200)->nullable()->after('manual_title');
        });

        $this->hold("('manual', 'imported')");
        $this->check('legal_obligations_title_is_said', "(manual_title IS NULL OR btrim(manual_title) <> '') AND (manual_title_ar IS NULL OR manual_title IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement("UPDATE legal_obligations SET origin = 'manual' WHERE origin = 'imported'");
        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS legal_obligations_title_is_said');
        $this->hold("('manual')");

        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->dropColumn(['manual_title', 'manual_title_ar']);
        });
    }

    /** What a duty somebody brought may rest on in place of a rule, for each origin that is one. */
    private function hold(string $brought): void
    {
        $this->check('legal_obligations_origin_known', "origin = 'derived' OR origin IN {$brought}");
        $this->check('legal_obligations_manual_states_its_provenance', "origin NOT IN {$brought} OR (manual_provenance IS NOT NULL AND btrim(manual_provenance) <> '')");
        $this->check('legal_obligations_compliant_rests_on_a_rule', "compliance_status <> 'compliant' OR (applicability = 'yes' AND (determined_rule_version_id IS NOT NULL OR origin IN {$brought}))");
        $this->check('legal_obligations_due_date_names_its_rule', "due_on IS NULL OR due_rule_version_id IS NOT NULL OR (origin IN {$brought} AND (due_document_id IS NOT NULL OR due_fact_id IS NOT NULL))");
    }

    private function check(string $name, string $expression): void
    {
        DB::statement("ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS {$name}");
        DB::statement("ALTER TABLE legal_obligations ADD CONSTRAINT {$name} CHECK ({$expression})");
    }
};
