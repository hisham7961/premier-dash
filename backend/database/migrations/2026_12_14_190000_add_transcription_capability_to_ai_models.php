<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a model can turn speech into text.
 *
 * Nullable, like the capability columns beside it, and for the same reason: *null* is "nobody
 * has established this", which is a different fact from *false*, "this model cannot". The
 * router refuses both, and says which it was, so a reader is never told a model lacks a
 * capability when the truth is that nobody has checked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->boolean('supports_transcription')->nullable()->after('supports_vision');
        });
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->dropColumn('supports_transcription');
        });
    }
};
