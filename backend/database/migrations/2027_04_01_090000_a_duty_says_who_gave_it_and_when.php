<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who gave a duty to whoever has it, and when.
 *
 * A piece of work has said so from the start. A duty only named its holder, so nobody could tell the
 * person it was given to, and they learned of it where they happened to look. Duties given out before
 * this say nothing: who gave them is in the trail, and telling their holders now would be old news.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at')->nullable();
        });

        DB::statement('alter table legal_obligations add constraint legal_obligations_who_gave_it_says_when
            check (assigned_by is null or assigned_at is not null)');
        // Read every hour for what was given out lately, which is a handful of rows.
        DB::statement('create index legal_obligations_given_out_index on legal_obligations (legal_entity_id, assigned_at) where assigned_at is not null');
    }

    public function down(): void
    {
        DB::statement('drop index if exists legal_obligations_given_out_index');
        DB::statement('alter table legal_obligations drop constraint if exists legal_obligations_who_gave_it_says_when');

        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropColumn('assigned_at');
        });
    }
};
