<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who says that an adviser signs in to their account themselves, and what others did to the account.
 *
 * Both stand in one list, in the order they happened. What a colleague says holds until the next line
 * that is something else, so no line is ever changed.
 *
 * Who let each adviser there is into their account is filled in from the invitations, the recoveries
 * and the audit trail. Nobody has confirmed any of the accounts yet. A signature given before this was
 * asked stays as it is and names no confirmation.
 */
return new class extends Migration
{
    private const KINDS = ['opened', 'password', 'link', 'address', 'name', 'vouched', 'taken_back'];

    private const OUTSIDE = ['external_accountant', 'external_lawyer', 'external_auditor', 'external_advisor'];

    public function up(): void
    {
        Schema::create('advisor_account_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            // Nobody where it was done on the server itself.
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at');
            // How a colleague knows whose account it is, or why that is taken back.
            $table->string('said', 500)->nullable();
            $table->index(['user_id', 'id']);
        });

        foreach ([
            'kind_known' => 'check (kind in ('.self::listed(self::KINDS).'))',
            'a_person_says_why' => "check ((kind in ('vouched', 'taken_back')) = (said is not null) and btrim(coalesce(said, '-')) <> '')",
        ] as $name => $rule) {
            DB::statement("alter table advisor_account_events add constraint advisor_account_events_{$name} {$rule}");
        }

        Schema::table('legal_advice_reviews', function (Blueprint $table): void {
            $table->foreignId('vouching_id')->nullable()->constrained('advisor_account_events')->restrictOnDelete();
        });
        DB::statement('alter table legal_advice_reviews add constraint legal_advice_reviews_only_a_signature_is_vouched_for check (vouching_id is null or signed_as is not null)');

        $outside = self::listed(self::OUTSIDE);

        DB::statement(<<<SQL
            with outsiders as (
                select users.id, users.id::text as as_subject
                from users join roles on roles.id = users.role_id
                where roles.key in ({$outside}) and not users.is_owner
            )
            insert into advisor_account_events (user_id, kind, done_by, done_at)
            select user_id, kind, done_by, done_at
            from (
                select links.user_id, 'opened' as kind, links.invited_by as done_by, links.accepted_at as done_at
                from advisor_invitations as links join outsiders on outsiders.id = links.user_id
                where links.accepted_at is not null
                union all
                select back.user_id, 'link', back.opened_by, back.created_at
                from account_recoveries as back join outsiders on outsiders.id = back.user_id
                where back.links_made > 0
                union all
                select back.user_id, 'opened', back.opened_by, back.ended_at
                from account_recoveries as back join outsiders on outsiders.id = back.user_id
                where back.state = 'finished' and back.password_mode = 'set'
                union all
                select outsiders.id, 'password', case when trail.action = 'auth.password_reset_by_console' then null else trail.user_id end, trail.created_at
                from audit_logs as trail join outsiders on outsiders.as_subject = trail.subject_id
                where trail.subject_type = 'App\\Models\\User'
                    and trail.action in ('admin.user_created', 'admin.user_password_set', 'admin.user_restored', 'auth.password_reset_by_console')
            ) as done
            order by done_at, kind
            SQL);
    }

    public function down(): void
    {
        Schema::table('legal_advice_reviews', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('vouching_id');
        });
        Schema::dropIfExists('advisor_account_events');
    }

    /** @param  list<string>  $words */
    private static function listed(array $words): string
    {
        return "'".implode("', '", $words)."'";
    }
};
