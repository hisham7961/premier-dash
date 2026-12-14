<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the reader was looking at when they asked.
 *
 * Recorded on the question rather than on the conversation, because a conversation moves: it
 * may start on a product screen and carry on about the brand. Each turn carries its own
 * subject, so reading a conversation back shows which screen each question came from, and an
 * audit of how an answer was reached can see what the model was told at the time.
 *
 * It holds the resolved subject — kind, id, the label read off the record, the period,
 * currency and tax basis — and nothing the client wrote. Null for a question typed in the
 * assistant's own page, which is most of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->json('asked_about')->nullable()->after('company_ids');
        });
    }

    public function down(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->dropColumn('asked_about');
        });
    }
};
