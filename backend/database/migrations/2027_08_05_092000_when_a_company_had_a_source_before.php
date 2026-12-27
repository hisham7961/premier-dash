<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A company that is given a store again gets its row of then again. From when to when it had the store before is kept
 * with it: what was sold in between belongs to whoever had the store in between.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE connect_sources ADD COLUMN held_before jsonb NOT NULL DEFAULT '[]', ADD CONSTRAINT connect_sources_held_before_is_a_list CHECK (jsonb_typeof(held_before) = 'array')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE connect_sources DROP COLUMN held_before');
    }
};
