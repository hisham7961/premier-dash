<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The session a phone was signed in with when it gave its address for notices.
 *
 * Whoever ends that session ends the notices as well. It is empty for a phone that registered before
 * this was kept, and for one whose session ran out and was cleared away.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_tokens', function (Blueprint $table): void {
            $table->foreignId('access_token_id')->nullable()->index()->constrained('personal_access_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('device_tokens', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('access_token_id');
        });
    }
};
