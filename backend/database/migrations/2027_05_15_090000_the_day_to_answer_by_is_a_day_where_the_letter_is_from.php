<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The day a letter has to be answered by was written down as midnight in UTC, whatever place the letter
 * came from, and is read by the clock of that place. East of Greenwich that gives the same day. West of it
 * the letter was shown as due the day before.
 *
 * Only a day that reads wrongly is moved, and only while nobody has confirmed it. A person who confirmed one
 * confirmed the day that was shown, which can be a day early and never late, and that is theirs to change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE legal_correspondence
            SET response_due_at = (response_due_at AT TIME ZONE 'UTC') AT TIME ZONE response_due_zone
            WHERE response_due_at IS NOT NULL
              AND response_due_reviewed_at IS NULL
              AND (response_due_at AT TIME ZONE 'UTC')::time = '00:00'
              AND (response_due_at AT TIME ZONE response_due_zone)::date < (response_due_at AT TIME ZONE 'UTC')::date
            SQL);
    }

    public function down(): void
    {
        // The day a letter states stays the day it states.
    }
};
