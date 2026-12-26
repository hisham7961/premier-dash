<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An account at a provider, held by one company, and what is found in it: a store, an ad account, a bank account.
 *
 * Whose a source is, is said by a person and by nobody else. Until then it stands with the company that holds the
 * account and brings nothing in. Once something was read from it, it stays with its company: every fact points at the
 * pair of the two, so giving it to another one ends this row and begins a new one, and what was read stays where it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_accounts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('provider', 64);
            // Whether its reader comes with the platform, was written here, or is a table brought in by hand.
            $table->string('origin', 8)->default('shipped');
            $table->unsignedInteger('manifest_version')->nullable();
            $table->string('name', 160);
            // What a person typed about it. Never a secret: those have a table of their own.
            $table->jsonb('settings')->default('{}');
            $table->string('state', 16)->default('draft');
            $table->string('state_why', 64)->nullable();
            $table->timestampTz('state_at')->useCurrent();
            $table->foreignId('state_by')->nullable()->constrained('users')->restrictOnDelete();
            // How asking it goes. An answer that was judged and good is the only reason to call it well.
            $table->timestampTz('asked_at')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('failing_since')->nullable();
            $table->string('failing_why', 64)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state']);
            $table->index('state_by');
            $table->index('created_by');
        });
        DB::statement("ALTER TABLE connect_accounts
            ADD CONSTRAINT connect_accounts_origin_known CHECK (origin IN ('shipped', 'written', 'file')),
            ADD CONSTRAINT connect_accounts_state_known CHECK (state IN ('draft', 'validated', 'authorised', 'tested', 'active', 'paused', 'needs_authority', 'disconnected', 'retired')),
            ADD CONSTRAINT connect_accounts_well_or_failing CHECK ((failing_since IS NULL) = (failing_why IS NULL)),
            ADD CONSTRAINT connect_accounts_settings_named CHECK (jsonb_typeof(settings) = 'object')");

        Schema::create('connect_sources', static function (Blueprint $table): void {
            $table->id();
            // Whose the facts of it are.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_account_id');
            // Which company holds the account. It is not always the one the facts belong to.
            $table->unsignedBigInteger('held_by');
            $table->string('kind', 16);
            $table->string('key', 191);
            $table->string('name', 160);
            $table->char('currency', 3)->nullable();
            $table->string('zone', 64)->default('UTC');
            // Whether tax is in the amounts it tells. Empty is not known, which is not no.
            $table->boolean('is_tax_inside')->nullable();
            $table->unsignedBigInteger('strategy_brand_id')->nullable();
            $table->string('state', 8)->default('found');
            $table->timestampTz('seen_at')->useCurrent();
            $table->timestampTz('given_at')->nullable();
            $table->foreignId('given_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('ended_why', 64)->nullable();
            $table->timestampsTz();

            $table->foreign(['connect_account_id', 'held_by'])->references(['id', 'legal_entity_id'])->on('connect_accounts')->restrictOnDelete();
            $table->foreign(['strategy_brand_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_brands')->restrictOnDelete();
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state']);
            $table->index(['connect_account_id', 'held_by']);
            $table->index(['strategy_brand_id', 'legal_entity_id']);
            $table->index('given_by');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE connect_sources
            ADD CONSTRAINT connect_sources_kind_known CHECK (kind IN ('store', 'marketplace', 'ad_account', 'web_property', 'payment_account', 'bank_account', 'carrier', 'warehouse', 'project', 'app', 'system', 'table')),
            ADD CONSTRAINT connect_sources_state_known CHECK (state IN ('found', 'given', 'ended')),
            ADD CONSTRAINT connect_sources_currency_code CHECK (currency ~ '^[A-Z]{3}$'),
            ADD CONSTRAINT connect_sources_state_says_when CHECK (
                (state = 'found' AND given_at IS NULL AND ended_at IS NULL AND legal_entity_id = held_by)
                OR (state = 'given' AND given_at IS NOT NULL AND ended_at IS NULL)
                OR (state = 'ended' AND ended_at IS NOT NULL))");
        // One thing at a provider stands with one company at a time.
        DB::statement("CREATE UNIQUE INDEX connect_sources_once ON connect_sources (connect_account_id, key) WHERE state <> 'ended'");
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_sources');
        Schema::dropIfExists('connect_accounts');
    }
};
