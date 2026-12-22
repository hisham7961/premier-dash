<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A stored answer is shown again only to somebody who could be given it now. For an answer about
 * legal records its companies do not decide that: a legal entity may have none, and access to one
 * may be personal and end. Null for a turn written before this was recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->jsonb('legal_entity_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->dropColumn('legal_entity_ids');
        });
    }
};
