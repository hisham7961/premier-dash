<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How an adviser's account is first opened, and on what professional standing they sign.
 *
 * Both belong to the person and to no company: the same adviser may be engaged by two of them, and
 * is the same accountant for each.
 */
return new class extends Migration
{
    private const DISCIPLINES = ['accounting', 'tax', 'audit', 'law', 'other'];

    public function up(): void
    {
        Schema::create('advisor_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            // The link itself is shown once and not kept: what is here cannot open the account.
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });

        DB::statement('alter table advisor_invitations add constraint advisor_invitations_ended_once_check check (accepted_at is null or withdrawn_at is null)');
        DB::statement('create unique index advisor_invitations_one_open on advisor_invitations (user_id) where accepted_at is null and withdrawn_at is null');

        Schema::create('advisor_standings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('discipline', 16);
            $table->string('body', 200);
            $table->string('body_ar', 200)->nullable();
            $table->string('number', 80);
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            // Somebody here who saw it, and what they saw. No register is asked: none is connected.
            $table->foreignId('attested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('attested_at');
            $table->string('attested_on', 500);
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdrawn_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'discipline']);
        });

        $known = "'".implode("', '", self::DISCIPLINES)."'";

        foreach ([
            'discipline_check' => "check (discipline in ({$known}))",
            'runs_forwards_check' => 'check (valid_until is null or valid_until >= valid_from)',
            'says_something_check' => "check (btrim(body) <> '' and btrim(number) <> '' and btrim(attested_on) <> '')",
            'withdrawal_check' => 'check ((withdrawn_at is null) = (withdrawn_reason is null))',
        ] as $name => $rule) {
            DB::statement("alter table advisor_standings add constraint advisor_standings_{$name} {$rule}");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('advisor_standings');
        Schema::dropIfExists('advisor_invitations');
    }
};
