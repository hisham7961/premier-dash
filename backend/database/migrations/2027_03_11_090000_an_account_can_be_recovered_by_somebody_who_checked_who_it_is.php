<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Letting somebody back in who lost the telephone their codes came from, and the codes they wrote down.
 *
 * One row is one attempt: who opened it and for whom, how they made sure who it was, and how far it has
 * come. Nothing in it opens the account. The link and the session it starts are kept as digests, what a
 * person wrote and the new second factor are sealed, and when an attempt is over whatever could still
 * have been used is gone from the row.
 */
return new class extends Migration
{
    private const OPEN = ['waiting', 'ready', 'issued', 'begun'];

    private const OVER = ['finished', 'withdrawn', 'contested', 'refused', 'expired'];

    private const METHODS = ['recognised', 'identity_document', 'known_answers', 'manager_confirmed'];

    private const CHANNELS = ['in_person', 'video_call', 'known_number'];

    public function up(): void
    {
        Schema::create('account_recoveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 16);

            $table->string('identity_method', 24);
            $table->string('identity_channel', 24);
            // Sealed. Read by whoever may recover accounts, and by no log.
            $table->text('identity_checked');
            $table->text('reason');

            // Whether the person types the password they have, or chooses a new one.
            $table->string('password_mode', 8);
            // Why somebody else has to agree first. Nothing in it where nobody has to.
            $table->jsonb('second_person_because')->default('[]');
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            $table->timestamp('usable_from');
            $table->timestamp('stands_until');

            $table->char('link_hash', 64)->nullable()->unique();
            $table->timestamp('link_expires_at')->nullable();
            $table->unsignedSmallInteger('links_made')->default(0);

            $table->timestamp('begun_at')->nullable();
            $table->char('session_hash', 64)->nullable()->unique();
            $table->timestamp('session_expires_at')->nullable();
            // The second factor being set up. The one before it stands until this one is proven.
            $table->text('new_secret')->nullable();
            $table->string('new_password')->nullable();
            $table->unsignedSmallInteger('wrong_attempts')->default(0);

            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['opened_by', 'created_at']);
            $table->index(['state', 'stands_until']);
        });

        $in = static fn (array $words): string => "('".implode("', '", $words)."')";

        foreach ([
            'state_check' => 'check (state in '.$in([...self::OPEN, ...self::OVER]).')',
            'method_check' => 'check (identity_method in '.$in(self::METHODS).')',
            'channel_check' => 'check (identity_channel in '.$in(self::CHANNELS).')',
            'password_check' => "check (password_mode in ('confirm', 'set'))",
            'nobody_their_own_check' => 'check (opened_by is null or opened_by <> user_id)',
            'over_check' => 'check ((ended_at is null) = (state in '.$in(self::OPEN).'))',
            'waits_for_a_reason_check' => "check (state <> 'waiting' or jsonb_array_length(second_person_because) > 0)",
            'link_check' => "check ((state = 'issued') = (link_hash is not null) and (link_hash is null) = (link_expires_at is null))",
            'session_check' => "check ((state = 'begun') = (session_hash is not null) and (session_hash is null) = (session_expires_at is null) and (session_hash is null) = (new_secret is null))",
            'new_password_check' => 'check (new_password is null or session_hash is not null)',
            'links_check' => 'check (links_made between 0 and 5)',
        ] as $name => $rule) {
            DB::statement("alter table account_recoveries add constraint account_recoveries_{$name} {$rule}");
        }

        DB::statement('create unique index account_recoveries_one_open on account_recoveries (user_id) where ended_at is null');

        Schema::table('users', function (Blueprint $table): void {
            // Set exactly while a recovery of this account is open. Nobody signs in to it meanwhile.
            $table->timestamp('recovering_since')->nullable();
        });

        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            // When this session last proved the password and a code from the authenticator together.
            $table->timestamp('second_factor_at')->nullable();
        });

        Schema::table('device_tokens', function (Blueprint $table): void {
            // The recovery that signed this device out, whose own notices still go to it.
            $table->foreignId('account_recovery_id')->nullable()->constrained('account_recoveries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('device_tokens', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('account_recovery_id');
        });

        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('second_factor_at');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('recovering_since');
        });

        Schema::dropIfExists('account_recoveries');
    }
};
