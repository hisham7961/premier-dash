<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where somebody has got to in entering a company.
 *
 * What the company's record holds is in the record. This keeps only what no fact says: which parts
 * a person went through and called finished, and which they put off and why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_onboardings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->unique()->constrained('legal_entities')->cascadeOnDelete();
            $table->string('way_in', 24);
            $table->jsonb('steps')->default('{}');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE legal_onboardings ADD CONSTRAINT legal_onboardings_way_in_known CHECK (way_in IN ('in_odoo', 'without_odoo', 'planned', 'brought_in'))");
        DB::statement("ALTER TABLE legal_onboardings ADD CONSTRAINT legal_onboardings_steps_are_an_object CHECK (jsonb_typeof(steps) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_onboardings');
    }
};
