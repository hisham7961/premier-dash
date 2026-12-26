<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an account is read with, which hosts of a company's own systems may be asked, what was changed of an account,
 * and what is proof that a connector really reads.
 *
 * A secret is sealed, and taken back it is gone: the row stays to say that there was one, and the seal is empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ofAnAccount = static function (Blueprint $table, bool $mayBeNone = false): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_account_id')->nullable($mayBeNone);
            $table->foreign(['connect_account_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_accounts')->restrictOnDelete();
            $table->index(['connect_account_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
        };

        Schema::create('connect_secrets', static function (Blueprint $table) use ($ofAnAccount): void {
            $ofAnAccount($table);
            // Which of the secrets of the manifest it is; `short` is the short right a lasting one was exchanged for.
            $table->string('key', 40);
            $table->text('sealed')->nullable();
            // What the provider said it reaches. Empty is not told, which is not nothing.
            $table->jsonb('scopes')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampTz('given_at')->useCurrent();
            $table->foreignId('given_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('ended_why', 64)->nullable();
            $table->timestampsTz();

            $table->index('given_by');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE connect_secrets
            ADD CONSTRAINT connect_secrets_gone_once_ended CHECK ((ended_at IS NULL) = (sealed IS NOT NULL)),
            ADD CONSTRAINT connect_secrets_scopes_listed CHECK (scopes IS NULL OR jsonb_typeof(scopes) = 'array')");
        DB::statement('CREATE UNIQUE INDEX connect_secrets_once ON connect_secrets (connect_account_id, key) WHERE ended_at IS NULL');

        Schema::create('connect_hosts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('host', 253);
            $table->string('why', 500);
            $table->string('state', 12)->default('asked');
            $table->timestampTz('asked_at')->useCurrent();
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index('asked_by');
            $table->index('decided_by');
        });
        DB::statement("ALTER TABLE connect_hosts
            ADD CONSTRAINT connect_hosts_state_known CHECK (state IN ('asked', 'approved', 'refused', 'taken_back')),
            ADD CONSTRAINT connect_hosts_a_plain_name CHECK (host = lower(host) AND host ~ '^[a-z0-9.-]+$'),
            ADD CONSTRAINT connect_hosts_says_when CHECK ((state = 'asked') = (decided_at IS NULL)),
            ADD CONSTRAINT connect_hosts_by_somebody_else CHECK (state <> 'approved' OR (decided_by IS NOT NULL AND decided_by <> asked_by))");
        DB::statement("CREATE UNIQUE INDEX connect_hosts_once ON connect_hosts (legal_entity_id, host) WHERE state IN ('asked', 'approved')");

        Schema::create('connect_changes', static function (Blueprint $table) use ($ofAnAccount): void {
            $ofAnAccount($table);
            $table->string('what', 32);
            $table->string('state_before', 16)->nullable();
            $table->string('state_after', 16);
            // Codes, numbers and names of settings. Never a secret, nor a part of one.
            $table->jsonb('facts')->default('{}');
            $table->foreignId('by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('at')->useCurrent();

            $table->index('by');
        });
        DB::statement("ALTER TABLE connect_changes
            ADD CONSTRAINT connect_changes_what_known CHECK (what IN ('drafted', 'settings_changed', 'secret_given', 'secret_taken_back', 'right_ended', 'right_too_wide', 'sources_looked_for', 'source_given', 'source_given_back')),
            ADD CONSTRAINT connect_changes_facts_named CHECK (jsonb_typeof(facts) = 'object')");

        Schema::create('connect_evidence', static function (Blueprint $table) use ($ofAnAccount): void {
            $ofAnAccount($table);
            $table->string('provider', 64);
            $table->unsignedInteger('manifest_version');
            // Of the manifest it was seen with. Another one has to be seen anew.
            $table->char('manifest_digest', 64);
            $table->string('kind', 8);
            $table->string('dataset', 40);
            $table->unsignedInteger('rows');
            $table->timestampTz('seen_at');
            $table->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->useCurrent();
            $table->timestampsTz();

            $table->index(['legal_entity_id', 'provider', 'manifest_digest']);
            $table->index('confirmed_by');
        });
        DB::statement("ALTER TABLE connect_evidence ADD CONSTRAINT connect_evidence_kind_known CHECK (kind IN ('sandbox', 'live'))");
    }

    public function down(): void
    {
        foreach (['connect_evidence', 'connect_changes', 'connect_hosts', 'connect_secrets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
