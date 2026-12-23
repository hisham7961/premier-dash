<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** An authority's own layout has a page, so the search box finds it as it finds the form it is of. */
return new class extends Migration
{
    private const SEARCHED = ['title', 'title_ar', 'code'];

    public function up(): void
    {
        DB::statement('create extension if not exists pg_trgm');

        foreach (self::SEARCHED as $column) {
            DB::statement("create index if not exists legal_form_layouts_{$column}_trgm on legal_form_layouts using gin ({$column} gin_trgm_ops)");
        }
    }

    public function down(): void
    {
        foreach (self::SEARCHED as $column) {
            DB::statement("drop index if exists legal_form_layouts_{$column}_trgm");
        }
    }
};
