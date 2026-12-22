<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A licence on record says the day it ends, and renewing it by then is a duty nobody has to read a
 * rule to find. The duty names the fact its date came from, as every other date names its source.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->unsignedBigInteger('due_fact_id')->nullable()->after('due_rule_version_id');
            $table->index('due_fact_id', 'legal_obligations_by_due_fact');
            $table->foreign(['due_fact_id', 'legal_entity_id'], 'legal_obligations_due_fact_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_entity_facts')->restrictOnDelete();
        });

        $this->dateIsStatedBy(["(origin = 'manual' AND due_fact_id IS NOT NULL)"]);
    }

    public function down(): void
    {
        DB::table('legal_obligations')->whereNotNull('due_fact_id')->delete();
        $this->dateIsStatedBy([]);

        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->dropForeign('legal_obligations_due_fact_foreign');
            $table->dropIndex('legal_obligations_by_due_fact');
            $table->dropColumn('due_fact_id');
        });
    }

    /** @param  list<string>  $also */
    private function dateIsStatedBy(array $also): void
    {
        $sources = ['due_on IS NULL', 'due_rule_version_id IS NOT NULL', ...$also];

        // A document may state a date too, where the documents of a company are kept.
        if (Schema::hasColumn('legal_obligations', 'due_document_id')) {
            $sources[] = "(origin = 'manual' AND due_document_id IS NOT NULL)";
        }

        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS legal_obligations_due_date_names_its_rule');
        DB::statement('ALTER TABLE legal_obligations ADD CONSTRAINT legal_obligations_due_date_names_its_rule CHECK ('.implode(' OR ', $sources).')');
    }
};
