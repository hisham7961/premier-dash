<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A contract is chosen by typing part of its name or number, and `ILIKE '%term%'` cannot use an ordinary index. */
return new class extends Migration
{
    private const SEARCHED = ['label', 'label_ar', 'reference'];

    public function up(): void
    {
        DB::statement('create extension if not exists pg_trgm');

        foreach (self::SEARCHED as $column) {
            DB::statement("create index if not exists compliance_records_{$column}_trgm on compliance_records using gin ({$column} gin_trgm_ops)");
        }
    }

    public function down(): void
    {
        foreach (self::SEARCHED as $column) {
            DB::statement("drop index if exists compliance_records_{$column}_trgm");
        }
    }
};
