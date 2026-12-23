<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who made an account, and who set the password it is signed in to with.
 *
 * Where two people are asked for, the second is somebody the first cannot sign in as. Accounts that
 * exist already are filled in from the audit trail. Where the trail does not say, the field stays
 * empty, and nobody is refused anything because of it.
 */
return new class extends Migration
{
    /** The acts that gave an account a password, each written under the name of whoever typed it. */
    private const GAVE_A_PASSWORD = [
        'admin.user_created',
        'admin.user_password_set',
        'admin.user_restored',
        'auth.password_changed',
        'auth.password_reset_by_console',
        'advisor.account_opened',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('password_set_by')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::statement(<<<'SQL'
            update users set created_by = made.user_id
            from (
                select distinct on (subject_id) subject_id, user_id
                from audit_logs
                where subject_type = 'App\Models\User' and action in ('admin.user_created', 'advisor.invited')
                order by subject_id, id
            ) as made
            where made.subject_id = users.id::text
            SQL);

        $gave = implode(', ', array_map(static fn (string $action): string => "'{$action}'", self::GAVE_A_PASSWORD));

        DB::statement(<<<SQL
            update users set password_set_by = last.user_id
            from (
                select distinct on (subject_id) subject_id, user_id
                from audit_logs
                where subject_type = 'App\\Models\\User' and (
                    action in ({$gave})
                    or (action = 'auth.account_recovery_finished' and context->>'they_chose_a_new_password' = 'true')
                )
                order by subject_id, id desc
            ) as last
            where last.subject_id = users.id::text
            SQL);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('password_set_by');
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
