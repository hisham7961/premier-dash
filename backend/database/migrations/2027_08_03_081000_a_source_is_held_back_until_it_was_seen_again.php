<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An account that is pointed at another shop, or given another right, may no longer hold what a person gave to a
 * company. Since when a source is held back for it, and why: nothing is read from it until it was seen again.
 */
return new class extends Migration
{
    private const WHAT = "'drafted', 'settings_changed', 'secret_given', 'secret_taken_back', 'right_ended', 'right_too_wide', 'sources_looked_for', 'source_given', 'source_given_back'";

    public function up(): void
    {
        // What the provider says of a source otherwise than it was given is written down beside the other changes.
        DB::statement('ALTER TABLE connect_changes DROP CONSTRAINT connect_changes_what_known, ADD CONSTRAINT connect_changes_what_known CHECK (what IN ('.self::WHAT.", 'source_says_otherwise'))");
        Schema::table('connect_sources', static function (Blueprint $table): void {
            $table->timestampTz('held_back_at')->nullable();
            $table->string('held_back_why', 20)->nullable();
        });
        DB::statement("ALTER TABLE connect_sources
            ADD CONSTRAINT connect_sources_held_back_known CHECK (held_back_why IN ('not_seen_again', 'not_there', 'in_another_currency')),
            ADD CONSTRAINT connect_sources_held_back_says_why CHECK ((held_back_at IS NULL) = (held_back_why IS NULL))");
    }

    public function down(): void
    {
        DB::table('connect_changes')->where('what', 'source_says_otherwise')->delete();
        DB::statement('ALTER TABLE connect_changes DROP CONSTRAINT connect_changes_what_known, ADD CONSTRAINT connect_changes_what_known CHECK (what IN ('.self::WHAT.'))');
        DB::statement('ALTER TABLE connect_sources DROP CONSTRAINT connect_sources_held_back_known, DROP CONSTRAINT connect_sources_held_back_says_why');
        Schema::table('connect_sources', static function (Blueprint $table): void {
            $table->dropColumn(['held_back_at', 'held_back_why']);
        });
    }
};
