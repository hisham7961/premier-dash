<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Some providers never say whose an account is. After another right was given, a source of theirs waits for the word of a person. */
return new class extends Migration
{
    private const WHY = "'not_seen_again', 'not_there', 'in_another_currency'";

    public function up(): void
    {
        $this->known(self::WHY.", 'whose_not_told'");
    }

    public function down(): void
    {
        DB::table('connect_sources')->where('held_back_why', 'whose_not_told')->update(['held_back_why' => 'not_seen_again']);
        $this->known(self::WHY);
    }

    private function known(string $why): void
    {
        DB::statement("ALTER TABLE connect_sources DROP CONSTRAINT connect_sources_held_back_known, ADD CONSTRAINT connect_sources_held_back_known CHECK (held_back_why IN ({$why}))");
    }
};
