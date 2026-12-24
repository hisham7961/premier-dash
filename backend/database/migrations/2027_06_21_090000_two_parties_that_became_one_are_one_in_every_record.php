<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two rows that say the same thing once are one from then on: the one that does not count any more stays, with
 * all it said, and names the one it went into. A price keeps every word it was written with and goes along with its item.
 */
return new class extends Migration
{
    private const GO_INTO_ANOTHER = [
        'strategy_rivals', 'strategy_rival_pages', 'strategy_rival_items', 'strategy_rival_sightings', 'strategy_rival_changes', 'strategy_item_matches', 'strategy_partners', 'strategy_partner_checks',
    ];

    public function up(): void
    {
        foreach (['strategy_partners', 'strategy_partner_checks'] as $table) {
            Schema::table($table, static fn (Blueprint $columns) => $columns->unique(['id', 'legal_entity_id']));
        }

        foreach (self::GO_INTO_ANOTHER as $table) {
            Schema::table($table, static function (Blueprint $columns) use ($table): void {
                $columns->unsignedBigInteger('joined_into_id')->nullable();
                $columns->index('joined_into_id');
                $columns->foreign(['joined_into_id', 'legal_entity_id'], $table.'_joined_into')->references(['id', 'legal_entity_id'])->on($table)->restrictOnDelete();
            });
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_not_into_itself CHECK (joined_into_id <> id)");
        }

        // When everything that stood on a party that went had gone over. Null while it has not, or where they never went.
        Schema::table('strategy_parties', static fn (Blueprint $columns) => $columns->timestampTz('went_over_at')->nullable());

        // What was concluded about one of two who are one says nothing certain about both, until it is worked again.
        foreach (['strategy_rivals', 'strategy_rival_outlooks'] as $table) {
            Schema::table($table, static fn (Blueprint $columns) => $columns->timestampTz('out_of_date_since')->nullable());
        }

        Schema::table('strategy_opportunities', static fn (Blueprint $columns) => $columns->timestampTz('party_joined_at')->nullable());

        // Two people said two things about the same two articles, and a third has to say which of them holds.
        Schema::table('strategy_item_matches', static fn (Blueprint $columns) => $columns->boolean('is_disputed')->default(false));

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_strategy_price_goes_with_its_item() RETURNS trigger AS $$
            BEGIN
                IF to_jsonb(NEW) - 'strategy_rival_item_id' - 'updated_at' = to_jsonb(OLD) - 'strategy_rival_item_id' - 'updated_at'
                    AND EXISTS (SELECT 1 FROM strategy_rival_items went WHERE went.id = OLD.strategy_rival_item_id AND went.joined_into_id = NEW.strategy_rival_item_id) THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'a row of % is not changed: write a new one', TG_TABLE_NAME USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER strategy_rival_prices_are_kept ON strategy_rival_prices;
            CREATE TRIGGER strategy_rival_prices_are_kept BEFORE UPDATE ON strategy_rival_prices FOR EACH ROW EXECUTE FUNCTION premier_strategy_price_goes_with_its_item();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER strategy_rival_prices_are_kept ON strategy_rival_prices;
            CREATE TRIGGER strategy_rival_prices_are_kept BEFORE UPDATE ON strategy_rival_prices FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept();
            DROP FUNCTION premier_strategy_price_goes_with_its_item();
        SQL);

        Schema::table('strategy_item_matches', static fn (Blueprint $columns) => $columns->dropColumn('is_disputed'));
        Schema::table('strategy_opportunities', static fn (Blueprint $columns) => $columns->dropColumn('party_joined_at'));
        Schema::table('strategy_parties', static fn (Blueprint $columns) => $columns->dropColumn('went_over_at'));

        foreach (['strategy_rivals', 'strategy_rival_outlooks'] as $table) {
            Schema::table($table, static fn (Blueprint $columns) => $columns->dropColumn('out_of_date_since'));
        }

        foreach (self::GO_INTO_ANOTHER as $table) {
            Schema::table($table, static fn (Blueprint $columns) => $columns->dropColumn('joined_into_id'));
        }

        foreach (['strategy_partners', 'strategy_partner_checks'] as $table) {
            Schema::table($table, static fn (Blueprint $columns) => $columns->dropUnique(['id', 'legal_entity_id']));
        }
    }
};
