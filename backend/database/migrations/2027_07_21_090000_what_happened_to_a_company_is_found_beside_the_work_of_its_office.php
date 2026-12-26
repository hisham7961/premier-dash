<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The last thing that happened to a company is asked for by every answer that is kept until something happens to it.
 * An AI office writes many entries of its own on the same trail, and they are passed over like those that leave every
 * record as it was: without this index each such question would read all of them back to the last one that counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("create index audit_logs_beside_the_office_index
            on audit_logs (legal_entity_id, id) where legal_entity_id is not null and action not like 'workforce.%'
            and action not in ('export.requested', 'export.created', 'export.cancelled', 'export.failed', 'legal.guardrail.evaluated', 'strategy.words.asked')");
    }

    public function down(): void
    {
        DB::statement('drop index if exists audit_logs_beside_the_office_index');
    }
};
