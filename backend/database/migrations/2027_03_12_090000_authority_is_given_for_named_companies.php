<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One permission, given to one person for one company, between two moments.
 *
 * A role answers for every company its holder reaches. This is for the rest: whoever is to prepare
 * the returns of one business and not of the next. One row is one decision about one company, kept
 * after it ends, so that a company can always say who was allowed what and until when.
 */
return new class extends Migration
{
    private const TABLE = 'user_company_permissions';

    public function up(): void
    {
        DB::statement('create extension if not exists btree_gist');

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('purpose');
            $table->timestamp('starts_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revoked_reason')->nullable();
            $table->foreignId('replaces_id')->nullable()->constrained(self::TABLE)->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'permission_id']);
        });

        foreach ([
            'begins_before_it_ends_check' => 'check (expires_at is null or starts_at < expires_at)',
            'revocation_check' => 'check ((revoked_at is null) = (revoked_reason is null))',
            // The same permission for the same company twice at once, and taking one back would leave the other.
            'one_at_a_time' => 'exclude using gist (user_id with =, permission_id with =, company_id with =, '
                ."(case when starts_at < least(expires_at, revoked_at, 'infinity'::timestamp) "
                ."then tsrange(starts_at, least(expires_at, revoked_at)) else 'empty'::tsrange end) with &&)",
        ] as $name => $rule) {
            DB::statement('alter table '.self::TABLE.' add constraint '.self::TABLE."_{$name} {$rule}");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
