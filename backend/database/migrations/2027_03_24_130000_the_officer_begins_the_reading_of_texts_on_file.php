<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the legal officer began a reading of a place's texts, or a person asked for it.
 *
 * Both are paid for by somebody, who stands in `asked_by`. A reader is told that nobody pressed a
 * button for this one. Whose officer it was is not said here: the row is about the law and is read by
 * everybody, and a run of the officer belongs to one legal entity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_rule_research_runs', function (Blueprint $table): void {
            $table->boolean('begun_by_officer')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('legal_rule_research_runs', function (Blueprint $table): void {
            $table->dropColumn('begun_by_officer');
        });
    }
};
