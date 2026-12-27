<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The library of scenarios learns models of the whole business. Such a one stands in the table every other scenario is in,
 * with what the facts told then, what was assumed, by which version it was worked out and what came of it. None of that
 * changes afterwards: another try is another one, and names the one it goes on from.
 */
return new class extends Migration
{
    private const FIXED = ['user_id', 'definition', 'model', 'model_version', 'companies', 'currency', 'needs', 'starts_on', 'ends_on', 'ground_from', 'ground_to', 'ground', 'assumed', 'result', 'digest', 'created_at'];

    public function up(): void
    {
        Schema::table('what_if_scenarios', static function (Blueprint $table): void {
            $table->string('model', 32)->nullable();
            $table->unsignedSmallInteger('model_version')->nullable();
            $table->jsonb('companies')->nullable();
            $table->char('currency', 3)->nullable();
            // The rights its ground rests on. Who lacks one of them reads that it is there, and not what is in it.
            $table->jsonb('needs')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->date('ground_from')->nullable();
            $table->date('ground_to')->nullable();
            // As they were written, to the letter: the digest is of these.
            $table->json('ground')->nullable();
            $table->json('assumed')->nullable();
            $table->json('result')->nullable();
            $table->char('digest', 64)->nullable();
            $table->foreignId('follows_id')->nullable()->constrained('what_if_scenarios')->nullOnDelete();
            // What the same days brought, once they are over.
            $table->json('came')->nullable();
            $table->timestampTz('came_at')->nullable();
            $table->index(['model', 'ends_on']);
            $table->index('follows_id');
        });
        DB::statement("ALTER TABLE what_if_scenarios
            ADD CONSTRAINT what_if_scenarios_model_is_whole CHECK (
                CASE WHEN model IS NULL
                    THEN num_nonnulls(model_version, companies, currency, needs, starts_on, ends_on, ground_from, ground_to, ground, assumed, result, digest, follows_id, came, came_at) = 0
                    ELSE num_nulls(model_version, companies, currency, needs, starts_on, ends_on, ground_from, ground_to, ground, assumed, result, digest) = 0 END),
            ADD CONSTRAINT what_if_scenarios_model_names_its_companies CHECK (companies IS NULL OR (jsonb_typeof(companies) = 'array' AND jsonb_array_length(companies) > 0)),
            ADD CONSTRAINT what_if_scenarios_model_needs_a_list CHECK (needs IS NULL OR jsonb_typeof(needs) = 'array'),
            ADD CONSTRAINT what_if_scenarios_model_is_no_legal_question CHECK (model IS NULL OR legal_scenario_type IS NULL),
            ADD CONSTRAINT what_if_scenarios_model_days CHECK (starts_on <= ends_on AND ground_from <= ground_to),
            ADD CONSTRAINT what_if_scenarios_model_came_at CHECK ((came IS NULL) = (came_at IS NULL))");
        $moved = implode(' OR ', array_map(static fn (string $one): string => "NEW.{$one}::text IS DISTINCT FROM OLD.{$one}::text", self::FIXED));
        DB::unprepared("
            CREATE OR REPLACE FUNCTION what_if_scenarios_of_a_model_never_change() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                IF (OLD.model IS NOT NULL OR NEW.model IS NOT NULL) AND ({$moved}
                    OR (NEW.follows_id IS NOT NULL AND NEW.follows_id IS DISTINCT FROM OLD.follows_id) OR (OLD.came IS NOT NULL AND NEW.came::text IS DISTINCT FROM OLD.came::text)) THEN
                    RAISE EXCEPTION 'A scenario that was kept never changes. Another try is another one.';
                END IF;
                RETURN NEW;
            END \$\$;
            CREATE TRIGGER what_if_scenarios_are_kept BEFORE UPDATE ON what_if_scenarios FOR EACH ROW EXECUTE FUNCTION what_if_scenarios_of_a_model_never_change();
        ");
    }

    public function down(): void
    {
        // An older schema has no word for them, and without their model they would read as questions about a margin.
        DB::table('what_if_scenarios')->whereNotNull('model')->delete();
        DB::unprepared('DROP TRIGGER IF EXISTS what_if_scenarios_are_kept ON what_if_scenarios; DROP FUNCTION IF EXISTS what_if_scenarios_of_a_model_never_change();');
        DB::statement('ALTER TABLE what_if_scenarios '.implode(', ', array_map(static fn (string $one): string => 'DROP CONSTRAINT IF EXISTS what_if_scenarios_model_'.$one, ['is_whole', 'names_its_companies', 'needs_a_list', 'is_no_legal_question', 'days', 'came_at'])));
        Schema::table('what_if_scenarios', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('follows_id');
            $table->dropColumn(['model', 'model_version', 'companies', 'currency', 'needs', 'starts_on', 'ends_on', 'ground_from', 'ground_to', 'ground', 'assumed', 'result', 'digest', 'came', 'came_at']);
        });
    }
};
