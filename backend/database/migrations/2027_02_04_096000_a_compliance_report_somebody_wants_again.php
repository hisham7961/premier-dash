<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A compliance report under a name: which question, which columns and which filters.
 *
 * It holds no rows and no figures. Opening it asks the question again, for whoever opens it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_report_definitions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('dataset', 32);
            $table->jsonb('columns');
            $table->jsonb('filters');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['legal_entity_id', 'name'], 'compliance_report_definitions_name_unique');
        });

        DB::statement("ALTER TABLE compliance_report_definitions ADD CONSTRAINT compliance_report_definitions_are_named CHECK (btrim(name) <> '')");
        DB::statement("ALTER TABLE compliance_report_definitions ADD CONSTRAINT compliance_report_definitions_columns_are_a_list CHECK (jsonb_typeof(columns) = 'array' AND jsonb_array_length(columns) > 0)");
        DB::statement("ALTER TABLE compliance_report_definitions ADD CONSTRAINT compliance_report_definitions_filters_are_an_object CHECK (jsonb_typeof(filters) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_report_definitions');
    }
};
