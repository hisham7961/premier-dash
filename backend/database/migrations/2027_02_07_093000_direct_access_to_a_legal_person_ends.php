<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A direct grant says what it is for, when it ends and who took it back.
 *
 * One row is one decision and is kept after it ends, so the records of a legal person can always
 * answer who was allowed to read them and until when. That is why the pair is no longer unique:
 * what may not happen twice is two grants for the same person at the same moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_legal_entity_access', function (Blueprint $table): void {
            $table->string('kind', 16)->default('colleague');
            $table->text('purpose')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revoked_reason')->nullable();
            $table->foreignId('replaces_id')->nullable()->constrained('user_legal_entity_access')->nullOnDelete();

            $table->dropUnique(['user_id', 'legal_entity_id']);
            $table->index(['user_id', 'legal_entity_id']);
        });

        DB::statement('create extension if not exists btree_gist');

        foreach ([
            'kind_check' => "check (kind in ('colleague', 'advisor'))",
            // Somebody from outside the business is never let in without an end to it.
            'advisor_ends_check' => "check (kind <> 'advisor' or expires_at is not null)",
            'revocation_check' => 'check ((revoked_at is null) = (revoked_reason is null))',
            'one_at_a_time' => 'exclude using gist (user_id with =, legal_entity_id with =, '
                .'tsrange(created_at, least(expires_at, revoked_at)) with &&)',
        ] as $name => $rule) {
            DB::statement("alter table user_legal_entity_access add constraint user_legal_entity_access_{$name} {$rule}");
        }
    }

    public function down(): void
    {
        foreach (['one_at_a_time', 'revocation_check', 'advisor_ends_check', 'kind_check'] as $name) {
            DB::statement("alter table user_legal_entity_access drop constraint if exists user_legal_entity_access_{$name}");
        }

        // What has ended would otherwise come back to life with the columns that ended it gone.
        DB::table('user_legal_entity_access')
            ->where(static fn ($ended) => $ended->whereNotNull('revoked_at')->orWhere('expires_at', '<=', now()))
            ->delete();

        Schema::table('user_legal_entity_access', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'legal_entity_id']);
            $table->dropConstrainedForeignId('replaces_id');
            $table->dropConstrainedForeignId('revoked_by');
            $table->dropColumn(['kind', 'purpose', 'expires_at', 'revoked_at', 'revoked_reason']);
            $table->unique(['user_id', 'legal_entity_id']);
        });
    }
};
