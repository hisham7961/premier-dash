<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an answer offered to draft is made once: the answer remembers which draft came of which offer, for as
 * long as the conversation is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_messages', static function (Blueprint $table): void {
            $table->jsonb('drafts_made')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_messages', static function (Blueprint $table): void {
            $table->dropColumn('drafts_made');
        });
    }
};
