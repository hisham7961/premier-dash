<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_profile_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedInteger('version');
            // By section, each statement with what it rests on.
            $table->jsonb('content');
            $table->char('digest', 64);
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at');
            $table->text('note')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'version']);
            // What is made from a version belongs to the same company, and the database holds it to that.
            $table->unique(['id', 'legal_entity_id']);
            $table->index('approved_by');
        });

        DB::statement('ALTER TABLE strategy_profile_versions ADD CONSTRAINT strategy_profile_versions_begin_at_one CHECK (version > 0)');

        // For every table of the center that is only added to. A correction is another row.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_strategy_row_is_kept() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'a row of % is not changed: write a new one', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER strategy_profile_versions_are_kept BEFORE UPDATE ON strategy_profile_versions
                FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_profile_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_strategy_row_is_kept()');
    }
};
