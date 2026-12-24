<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the checks that read whole tables found, for one Odoo account and one set of its companies.
 *
 * One row for a set and not one for the account: a sentence that counts over three companies is not for
 * somebody who holds two of them. `stale_since` is when it was first noticed that a record has changed since,
 * `asked_again_at` when somebody asked for another turn that has not ended yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_findings_kept', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->char('companies_key', 64);
            $table->jsonb('company_ids');
            // Not jsonb, which puts what a finding rests on in another order than the check gave it.
            $table->json('findings');
            $table->char('made_by', 32);
            $table->bigInteger('figures_version');
            $table->timestampTz('worked_out_at', 6);
            $table->timestampTz('stale_since', 6)->nullable();
            $table->timestampTz('asked_at');
            $table->timestampTz('asked_again_at')->nullable();
            $table->integer('took_ms');
            $table->timestampsTz();

            $table->unique(['odoo_connection_id', 'companies_key']);
        });

        DB::statement("ALTER TABLE quality_findings_kept ADD CONSTRAINT quality_findings_kept_of_companies CHECK (jsonb_typeof(company_ids) = 'array' AND jsonb_array_length(company_ids) > 0)");
        DB::statement("ALTER TABLE quality_findings_kept ADD CONSTRAINT quality_findings_kept_by_check CHECK (json_typeof(findings) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_findings_kept');
    }
};
