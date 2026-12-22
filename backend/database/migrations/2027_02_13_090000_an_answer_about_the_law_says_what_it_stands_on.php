<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Three things a stored answer about the law could not say. What it stands on: the evidence, the
 * rule version, how fresh both are and what was missing. Which legal entity each of its citations
 * belongs to. And which entities a conversation and its title are about, so that both close with the
 * access they were written under.
 *
 * Null for whatever was written before this, which is not the same as nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->jsonb('legal_basis')->nullable();
        });

        Schema::table('ai_message_sources', function (Blueprint $table): void {
            $table->unsignedBigInteger('legal_entity_id')->nullable();
        });

        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->jsonb('legal_entity_ids')->nullable();
            $table->jsonb('title_entity_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->dropColumn(['legal_entity_ids', 'title_entity_ids']);
        });

        Schema::table('ai_message_sources', function (Blueprint $table): void {
            $table->dropColumn('legal_entity_id');
        });

        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->dropColumn('legal_basis');
        });
    }
};
