<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Beside one account, one provider and a whole company: everything of one area, as shops or banks, whoever provides it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connect_stops', static function (Blueprint $table): void {
            $table->string('area', 16)->nullable();
        });
        DB::statement("ALTER TABLE connect_stops
            DROP CONSTRAINT connect_stops_scope_known,
            DROP CONSTRAINT connect_stops_names_what,
            ADD CONSTRAINT connect_stops_scope_known CHECK (scope IN ('company', 'account', 'provider', 'area')),
            ADD CONSTRAINT connect_stops_names_what CHECK ((scope = 'account') = (connect_account_id IS NOT NULL) AND (scope = 'provider') = (provider IS NOT NULL) AND (scope = 'area') = (area IS NOT NULL))");
        DB::statement('DROP INDEX connect_stops_once');
        DB::statement("CREATE UNIQUE INDEX connect_stops_once ON connect_stops (legal_entity_id, scope, coalesce(connect_account_id, 0), coalesce(provider, ''), coalesce(area, '')) WHERE lifted_at IS NULL");
    }

    public function down(): void
    {
        // What was stopped for an area stays stopped: for the whole company, which is wider and never narrower.
        DB::statement("UPDATE connect_stops SET lifted_at = now(), lifted_by = stopped_by WHERE scope = 'area' AND lifted_at IS NULL
            AND EXISTS (SELECT 1 FROM connect_stops AS whole WHERE whole.legal_entity_id = connect_stops.legal_entity_id AND whole.scope = 'company' AND whole.lifted_at IS NULL)");
        DB::statement("UPDATE connect_stops AS one SET lifted_at = now(), lifted_by = stopped_by WHERE scope = 'area' AND lifted_at IS NULL
            AND EXISTS (SELECT 1 FROM connect_stops AS other WHERE other.legal_entity_id = one.legal_entity_id AND other.scope = 'area' AND other.lifted_at IS NULL AND other.id < one.id)");
        DB::statement('DROP INDEX connect_stops_once');
        DB::statement('ALTER TABLE connect_stops DROP CONSTRAINT connect_stops_scope_known, DROP CONSTRAINT connect_stops_names_what');
        DB::statement("UPDATE connect_stops SET scope = 'company' WHERE scope = 'area'");
        Schema::table('connect_stops', static function (Blueprint $table): void {
            $table->dropColumn('area');
        });
        DB::statement("ALTER TABLE connect_stops
            ADD CONSTRAINT connect_stops_scope_known CHECK (scope IN ('company', 'account', 'provider')),
            ADD CONSTRAINT connect_stops_names_what CHECK ((scope = 'account') = (connect_account_id IS NOT NULL) AND (scope = 'provider') = (provider IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX connect_stops_once ON connect_stops (legal_entity_id, scope, coalesce(connect_account_id, 0), coalesce(provider, '')) WHERE lifted_at IS NULL");
    }
};
