<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Campaigns, what they cost by day, visits and searches. One table for each dataset of `Fabric\Datasets\Datasets`, each row with its company, its source and its key there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_campaigns', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('level', 24);
            $table->string('parent_key', 191)->nullable();
            $table->string('campaign_key', 191)->nullable();
            $table->string('name', 500)->nullable();
            $table->string('state', 24);
            $table->string('said_state', 120)->nullable();
            $table->string('purpose', 120)->nullable();
            $table->string('kind', 24)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('budget_day', 20, 6)->nullable();
            $table->decimal('budget_all', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('bidding', 120)->nullable();
            $table->string('learning', 24)->nullable();
            $table->string('creative_key', 191)->nullable();
            $table->jsonb('countries')->nullable();
            $table->string('audience', 24)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_campaigns
                ADD CONSTRAINT fabric_campaigns_level_known CHECK ("level" IN ('campaign', 'set', 'ad')),
                ADD CONSTRAINT fabric_campaigns_state_known CHECK ("state" IN ('on', 'paused', 'ended', 'draft', 'refused', 'unknown')),
                ADD CONSTRAINT fabric_campaigns_kind_known CHECK ("kind" IN ('search', 'social', 'shopping', 'app', 'display', 'video', 'email', 'affiliate', 'other')),
                ADD CONSTRAINT fabric_campaigns_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_campaigns_learning_known CHECK ("learning" IN ('learning', 'done', 'limited', 'unknown')),
                ADD CONSTRAINT fabric_campaigns_countries_shaped CHECK (jsonb_typeof("countries") = 'array'),
                ADD CONSTRAINT fabric_campaigns_audience_known CHECK ("audience" IN ('new', 'returning', 'broad', 'list', 'unknown'))
            SQL);
        DB::statement('CREATE INDEX fabric_campaigns_campaign_key_index ON fabric_campaigns (legal_entity_id, "campaign_key") WHERE "campaign_key" IS NOT NULL');

        Schema::create('fabric_creatives', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('campaign_key', 191)->nullable();
            $table->string('ad_key', 191)->nullable();
            $table->string('format', 24);
            $table->string('language', 120)->nullable();
            $table->bigInteger('seconds')->nullable();
            $table->string('headline', 500)->nullable();
            $table->string('landing_path', 500)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_creatives
                ADD CONSTRAINT fabric_creatives_format_known CHECK ("format" IN ('image', 'video', 'carousel', 'words', 'collection', 'other'))
            SQL);
        DB::statement('CREATE INDEX fabric_creatives_campaign_key_index ON fabric_creatives (legal_entity_id, "campaign_key") WHERE "campaign_key" IS NOT NULL');

        Schema::create('fabric_ad_days', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('campaign_key', 191);
            $table->string('set_key', 191)->nullable();
            $table->string('ad_key', 191)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('placement', 120)->nullable();
            $table->string('device', 120)->nullable();
            $table->char('currency', 3);
            $table->decimal('spend', 20, 6)->nullable();
            $table->bigInteger('shown')->nullable();
            $table->bigInteger('clicks')->nullable();
            $table->bigInteger('link_clicks')->nullable();
            $table->bigInteger('reached')->nullable();
            $table->bigInteger('views')->nullable();
            $table->boolean('is_final')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
            // A child names all three, so it can be of no other company and no other source than its parent.
            $table->unique(['id', 'connect_source_id', 'legal_entity_id'], 'fabric_ad_days_whose');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_ad_days
                ADD CONSTRAINT fabric_ad_days_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_ad_days_campaign_key_index ON fabric_ad_days (legal_entity_id, "campaign_key")');

        Schema::create('fabric_ad_claims', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->unsignedBigInteger('parent_id');
            $table->string('key', 191);

            $table->string('action', 24);
            $table->string('window', 120)->nullable();
            $table->string('model', 120)->nullable();
            $table->decimal('number', 24, 8)->nullable();
            $table->decimal('value', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();

            $table->foreign(['parent_id', 'connect_source_id', 'legal_entity_id'])->references(['id', 'connect_source_id', 'legal_entity_id'])->on('fabric_ad_days')->cascadeOnDelete();
            $table->unique(['parent_id', 'key']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_ad_claims
                ADD CONSTRAINT fabric_ad_claims_action_known CHECK ("action" IN ('purchase', 'lead', 'cart', 'checkout', 'install', 'signup', 'other')),
                ADD CONSTRAINT fabric_ad_claims_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_ad_claims_number_index ON fabric_ad_claims (legal_entity_id, "number") WHERE "number" IS NOT NULL');

        Schema::create('fabric_web_days', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('source', 120)->nullable();
            $table->string('medium', 120)->nullable();
            $table->string('campaign', 500)->nullable();
            $table->string('channel', 120)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('device', 120)->nullable();
            $table->bigInteger('visits')->nullable();
            $table->bigInteger('people')->nullable();
            $table->bigInteger('new_people')->nullable();
            $table->bigInteger('product_views')->nullable();
            $table->bigInteger('carts')->nullable();
            $table->bigInteger('checkouts')->nullable();
            $table->bigInteger('purchases')->nullable();
            $table->decimal('value', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('is_sampled')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_web_days
                ADD CONSTRAINT fabric_web_days_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);

        Schema::create('fabric_search_days', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 191);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('fabric_record_id');
            $table->timestampTz('seen_at', 6);
            $table->timestampTz('taken_at', 6);
            $table->timestampTz('gone_at', 6)->nullable();
            $table->date('on_day');

            $table->string('page', 500)->nullable();
            $table->string('query', 500)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('device', 120)->nullable();
            $table->bigInteger('shown')->nullable();
            $table->bigInteger('clicks')->nullable();
            $table->decimal('position', 24, 8)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_search_days');
        Schema::dropIfExists('fabric_web_days');
        Schema::dropIfExists('fabric_ad_claims');
        Schema::dropIfExists('fabric_ad_days');
        Schema::dropIfExists('fabric_creatives');
        Schema::dropIfExists('fabric_campaigns');
    }
};
