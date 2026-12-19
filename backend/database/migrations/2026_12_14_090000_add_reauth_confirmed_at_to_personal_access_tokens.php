<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When this token last proved it was still held by the person it was issued to.
 *
 * A token lives for a week (`premier.token_ttl_minutes`). That is right for reading the
 * dashboard and wrong for installing an Odoo key, so the routes that change who can see
 * what ask for the password again, and the answer is recorded here rather than in a
 * session: confirming on a laptop must not unlock the phone's token too (SEC-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->timestamp('reauth_confirmed_at')->nullable()->after('last_used_at');
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('reauth_confirmed_at');
        });
    }
};
