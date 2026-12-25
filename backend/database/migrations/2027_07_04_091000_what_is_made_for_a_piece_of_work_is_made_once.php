<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A use that leaves something behind for a piece of work keeps a digest of what it was asked, and not the words. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workforce_skill_uses', static function (Blueprint $table): void {
            $table->char('asked', 64)->nullable();
            $table->index(['order_id', 'asked']);
        });
    }

    public function down(): void
    {
        Schema::table('workforce_skill_uses', static function (Blueprint $table): void {
            $table->dropIndex(['order_id', 'asked']);
            $table->dropColumn('asked');
        });
    }
};
