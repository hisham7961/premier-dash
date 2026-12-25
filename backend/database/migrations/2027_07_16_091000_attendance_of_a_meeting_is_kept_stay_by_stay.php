<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Whoever comes into a meeting, goes and comes again was there twice and not in between: `stays` holds each with its hours. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workforce_meeting_people', static function (Blueprint $table): void {
            $table->jsonb('stays')->default('[]');
        });
        DB::statement(<<<'SQL'
            UPDATE workforce_meeting_people SET stays = jsonb_build_array(jsonb_build_object(
                'from', to_char(joined_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"'), 'to', to_char(left_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"')))
            WHERE joined_at IS NOT NULL
            SQL);
        DB::statement("ALTER TABLE workforce_meeting_people ADD CONSTRAINT workforce_meeting_people_stays_are_of_whoever_joined CHECK (jsonb_typeof(stays) = 'array' AND (stays = '[]'::jsonb OR joined_at IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE workforce_meeting_people DROP CONSTRAINT IF EXISTS workforce_meeting_people_stays_are_of_whoever_joined');
        Schema::table('workforce_meeting_people', static function (Blueprint $table): void {
            $table->dropColumn('stays');
        });
    }
};
