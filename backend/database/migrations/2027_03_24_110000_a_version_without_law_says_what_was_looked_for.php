<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['country_pack_versions', 'legal_rule_versions'];

    /**
     * A version can be marked as one whose law could not be had, or cannot be held here. That is a
     * finding, and a finding nobody can follow is worth little: what was looked for, and where, is kept
     * beside it. Those marked before anybody was asked keep none.
     */
    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->text('status_note')->nullable();
            });

            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_status_note_says_something
                CHECK (status_note IS NULL OR btrim(status_note) <> '')");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('status_note');
            });
        }
    }
};
