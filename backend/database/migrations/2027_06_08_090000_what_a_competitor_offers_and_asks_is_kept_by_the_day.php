<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a competitor is to one company, beside its row in the book of outside parties.
        Schema::create('strategy_rivals', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            // What a person said, which stands, and what was worked out, which is shown beside it.
            $table->string('said_kind', 16)->nullable();
            $table->text('said_because')->nullable();
            $table->foreignId('said_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('said_at')->nullable();
            $table->string('worked_kind', 16)->nullable();
            $table->jsonb('worked_because')->default('[]');
            $table->unsignedBigInteger('fit_score_id')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            // Which of our activities it stands beside. A competitor in one is none in all of them.
            $table->text('scope')->nullable();
            // On what terms its prices are shown, where somebody looked.
            $table->string('tax', 16)->default('unknown');
            $table->string('shipping', 16)->default('unknown');
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique('strategy_party_id');
            $table->index('legal_entity_id');
            $table->index('said_by');
            $table->index('fit_score_id');
            $table->index('profile_version_id');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['fit_score_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_scores')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_rivals ADD CONSTRAINT strategy_rivals_kind_known CHECK (said_kind IN ('direct', 'indirect', 'aspirational') AND worked_kind IN ('direct', 'indirect', 'aspirational'))");
        DB::statement('ALTER TABLE strategy_rivals ADD CONSTRAINT strategy_rivals_said_by_somebody CHECK ((said_kind IS NULL) = (said_by IS NULL) AND (said_kind IS NULL) = (said_at IS NULL))');
        DB::statement("ALTER TABLE strategy_rivals ADD CONSTRAINT strategy_rivals_terms_known CHECK (tax IN ('included', 'excluded', 'unknown') AND shipping IN ('included', 'extra', 'unknown'))");

        // The public pages of a competitor that are looked at again.
        Schema::create('strategy_rival_pages', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            $table->string('address', 2048);
            $table->char('address_digest', 64);
            $table->string('kind', 16);
            $table->string('found_by', 16);
            $table->boolean('is_followed')->default(true);
            $table->foreignId('research_page_id')->nullable()->constrained('research_pages')->nullOnDelete();
            // The version whose facts were taken last. The same version is not taken for news twice.
            $table->unsignedBigInteger('taken_version_id')->nullable();
            $table->string('state', 24)->nullable();
            $table->string('reason', 64)->nullable();
            $table->timestampTz('tried_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['strategy_party_id', 'address_digest']);
            $table->index(['legal_entity_id', 'is_followed', 'tried_at']);
            $table->index('research_page_id');
            $table->index('added_by');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_rival_pages ADD CONSTRAINT strategy_rival_pages_kind_known CHECK (kind IN ('site', 'catalogue', 'product', 'plans', 'offers', 'news', 'app', 'channel'))");
        DB::statement("ALTER TABLE strategy_rival_pages ADD CONSTRAINT strategy_rival_pages_found_by_known CHECK (found_by IN ('person', 'site', 'research'))");

        Schema::create('strategy_rival_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            $table->unsignedBigInteger('strategy_rival_page_id')->nullable();
            $table->string('kind', 16);
            $table->string('name', 500);
            $table->string('name_ar', 500)->nullable();
            // The name without its marks, which it is found again by.
            $table->string('folded', 500);
            $table->string('brand', 255)->nullable();
            $table->string('category', 255)->nullable();
            $table->jsonb('identifiers')->default('{}');
            $table->string('measure_kind', 16)->nullable();
            $table->decimal('measure_amount', 20, 6)->nullable();
            $table->unsignedInteger('pack')->nullable();
            $table->string('period', 16)->nullable();
            $table->jsonb('features')->default('[]');
            $table->jsonb('limits')->default('{}');
            $table->string('address', 2048)->nullable();
            $table->date('first_seen_on');
            $table->date('last_seen_on');
            // Since when it is not where it stood. Not the same as nobody having looked.
            $table->date('gone_since')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['strategy_party_id', 'kind']);
            $table->index('strategy_rival_page_id');
            $table->index('legal_entity_id');
            $table->index('entered_by');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['strategy_rival_page_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_pages')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_rival_items ADD CONSTRAINT strategy_rival_items_kind_known CHECK (kind IN ('product', 'service', 'plan', 'app'))");
        DB::statement("ALTER TABLE strategy_rival_items ADD CONSTRAINT strategy_rival_items_measured CHECK ((measure_kind IS NULL) = (measure_amount IS NULL) AND (measure_amount IS NULL OR measure_amount > 0) AND (pack IS NULL OR pack > 0) AND measure_kind IN ('volume', 'mass', 'length', 'count', 'data', 'seats'))");
        DB::statement("ALTER TABLE strategy_rival_items ADD CONSTRAINT strategy_rival_items_period_known CHECK (period IN ('once', 'day', 'week', 'month', 'quarter', 'year'))");
        DB::statement('CREATE INDEX strategy_rival_items_name_trgm ON strategy_rival_items USING gin (lower(name) gin_trgm_ops)');

        // A price as it stood on one day, and what it was worth on that day in the money of the company.
        Schema::create('strategy_rival_prices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_rival_item_id');
            $table->string('kind', 8);
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->date('seen_on');
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->char('place', 2)->nullable();
            $table->string('seller', 255)->nullable();
            $table->string('tax', 16)->default('unknown');
            $table->string('shipping', 16)->default('unknown');
            $table->decimal('shipping_amount', 20, 6)->nullable();
            $table->char('base_currency', 3)->nullable();
            $table->decimal('base_amount', 24, 6)->nullable();
            // How old the rate was on the day the price was seen.
            $table->unsignedSmallInteger('rate_age')->nullable();
            $table->jsonb('doubts')->default('[]');
            $table->unsignedBigInteger('research_observation_id')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['strategy_rival_item_id', 'seen_on']);
            $table->index('legal_entity_id');
            $table->index('entered_by');
            $table->foreign(['strategy_rival_item_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_items')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_rival_prices ADD CONSTRAINT strategy_rival_prices_kind_known CHECK (kind IN ('list', 'offer', 'from', 'to'))");
        DB::statement('ALTER TABLE strategy_rival_prices ADD CONSTRAINT strategy_rival_prices_amounts CHECK (amount >= 0 AND (shipping_amount IS NULL OR shipping_amount >= 0) AND (base_amount IS NULL) = (base_currency IS NULL))');
        DB::statement("ALTER TABLE strategy_rival_prices ADD CONSTRAINT strategy_rival_prices_terms_known CHECK (tax IN ('included', 'excluded', 'unknown') AND shipping IN ('included', 'extra', 'unknown'))");
        DB::statement('ALTER TABLE strategy_rival_prices ADD CONSTRAINT strategy_rival_prices_once UNIQUE NULLS NOT DISTINCT (strategy_rival_item_id, kind, seen_on, place, seller, currency, amount)');
        DB::unprepared('CREATE TRIGGER strategy_rival_prices_are_kept BEFORE UPDATE ON strategy_rival_prices FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');

        // Everything else that was seen or said in public, from the first day it stood there to the last.
        Schema::create('strategy_rival_sightings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            $table->unsignedBigInteger('strategy_rival_item_id')->nullable();
            $table->unsignedBigInteger('strategy_rival_page_id')->nullable();
            $table->string('kind', 24);
            $table->string('dimension', 16);
            $table->text('value');
            $table->string('topic', 32)->nullable();
            $table->decimal('number', 24, 6)->nullable();
            $table->string('unit', 32)->nullable();
            $table->unsignedBigInteger('sample')->nullable();
            $table->char('place', 2)->nullable();
            $table->string('nature', 16);
            $table->string('address', 2048)->nullable();
            $table->date('happened_on')->nullable();
            $table->date('published_on')->nullable();
            $table->date('valid_until')->nullable();
            $table->date('seen_on');
            $table->date('last_seen_on');
            $table->date('gone_since')->nullable();
            $table->jsonb('doubts')->default('[]');
            $table->unsignedBigInteger('research_observation_id')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['strategy_party_id', 'kind', 'last_seen_on']);
            $table->index('strategy_rival_item_id');
            $table->index('strategy_rival_page_id');
            $table->index('legal_entity_id');
            $table->index('entered_by');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['strategy_rival_item_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_items')->restrictOnDelete();
            $table->foreign(['strategy_rival_page_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_pages')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_rival_sightings ADD CONSTRAINT strategy_rival_sightings_dimension_known CHECK (dimension IN ('product', 'price', 'marketing', 'customers', 'market', 'technology', 'claims'))");
        // A figure of theirs that nobody can see from outside stands here only as their own published word.
        DB::statement("ALTER TABLE strategy_rival_sightings ADD CONSTRAINT strategy_rival_sightings_claims_are_theirs CHECK ((dimension = 'claims') = (topic IS NOT NULL) AND (topic IS NULL OR (nature = 'claim' AND address IS NOT NULL)))");
    }

    public function down(): void
    {
        foreach (['strategy_rival_sightings', 'strategy_rival_prices', 'strategy_rival_items', 'strategy_rival_pages', 'strategy_rivals'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
