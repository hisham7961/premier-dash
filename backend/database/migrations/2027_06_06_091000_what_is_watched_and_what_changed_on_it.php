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
        Schema::create('strategy_watchlists', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // Empty for the one the center keeps itself, whose name is worded by the reader's language.
            $table->string('name', 160)->nullable();
            // What it is about: a brand, a category, a product, a market of the profile, or a party.
            $table->string('about', 16)->default('company');
            $table->string('about_key', 160)->nullable();
            $table->unsignedBigInteger('strategy_party_id')->nullable();
            $table->string('state', 16)->default('watched');
            $table->text('paused_because')->nullable();
            $table->string('priority', 8)->default('normal');
            // From which weight on somebody is told, and `none` for nobody.
            $table->string('tells_from', 8)->default('major');
            $table->decimal('threshold', 6, 2)->default(5);
            $table->unsignedInteger('pages_a_month')->nullable();
            $table->jsonb('countries')->default('[]');
            $table->jsonb('languages')->default('[]');
            $table->jsonb('left_out')->default('[]');
            $table->boolean('follows_suggestions')->default(true);
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state']);
            $table->index('strategy_party_id');
            $table->index('owner_id');
            $table->index('created_by');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_watchlists ADD CONSTRAINT strategy_watchlists_known CHECK (
            about IN ('company', 'brand', 'category', 'product', 'market', 'party') AND (about = 'company') = (about_key IS NULL AND strategy_party_id IS NULL)
            AND state IN ('watched', 'paused', 'stopped') AND (state <> 'paused' OR paused_because IS NOT NULL)
            AND priority IN ('high', 'normal', 'low') AND tells_from IN ('none', 'minor', 'notable', 'major') AND threshold > 0 AND threshold <= 1000
            AND (pages_a_month IS NULL OR pages_a_month > 0))");
        DB::statement('CREATE UNIQUE INDEX strategy_watchlists_one_of_the_center ON strategy_watchlists (legal_entity_id) WHERE created_by IS NULL');

        Schema::create('strategy_watch_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_watchlist_id');
            $table->string('kind', 16);
            $table->string('way', 8);
            $table->string('name', 300);
            $table->string('address', 2048)->nullable();
            $table->string('words', 200)->nullable();
            $table->char('country', 2)->nullable();
            $table->char('language', 2)->nullable();
            // The name of the one thing on the page that is followed, where it is not the whole page.
            $table->string('only', 300)->nullable();
            $table->unsignedBigInteger('strategy_party_id')->nullable();
            $table->unsignedBigInteger('strategy_find_id')->nullable();
            $table->char('digest', 64);
            $table->string('origin', 16);
            $table->jsonb('because')->default('[]');
            $table->string('state', 16)->default('watched');
            $table->date('snoozed_until')->nullable();
            $table->text('paused_because')->nullable();
            $table->string('priority', 8)->nullable();
            $table->decimal('threshold', 6, 2)->nullable();
            // Asked for by a person. Otherwise the rhythm follows how often something changes.
            $table->unsignedInteger('asked_hours')->nullable();
            $table->unsignedInteger('every_hours');
            $table->timestampTz('next_at')->nullable();
            $table->timestampTz('asked_at')->nullable();
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('changed_at')->nullable();
            $table->string('last_state', 24)->nullable();
            $table->string('last_reason', 64)->nullable();
            $table->unsignedInteger('failures')->default(0);
            $table->unsignedInteger('visits')->default(0);
            $table->unsignedInteger('changes')->default(0);
            $table->jsonb('now')->nullable();
            $table->jsonb('before')->nullable();
            $table->unsignedBigInteger('research_page_version_id')->nullable();
            $table->jsonb('cost')->default('{}');
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['strategy_watchlist_id', 'digest']);
            $table->index(['legal_entity_id', 'state', 'next_at']);
            $table->index('strategy_party_id');
            $table->index('strategy_find_id');
            $table->index('owner_id');
            $table->index('created_by');
            $table->foreign(['strategy_watchlist_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_watchlists')->restrictOnDelete();
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['strategy_find_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_finds')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_watch_items ADD CONSTRAINT strategy_watch_items_known CHECK (
            kind IN ('competitor', 'product', 'price', 'brand', 'site', 'channel', 'category', 'market', 'supplier', 'partner', 'opportunity', 'word', 'law')
            AND way IN ('page', 'search', 'law') AND (way = 'law') = (kind = 'law')
            AND (way = 'page') = (address IS NOT NULL) AND (way = 'search') = (words IS NOT NULL) AND (way <> 'law' OR country IS NOT NULL)
            AND origin IN ('seed', 'suggestion') AND state IN ('suggested', 'watched', 'snoozed', 'paused', 'stopped')
            AND (state = 'snoozed') = (snoozed_until IS NOT NULL) AND (state <> 'paused' OR paused_because IS NOT NULL)
            AND priority IN ('high', 'normal', 'low') AND every_hours > 0 AND (asked_hours IS NULL OR asked_hours > 0))");

        Schema::table('strategy_searches', static function (Blueprint $table): void {
            $table->foreign(['strategy_watch_item_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_watch_items')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE strategy_searches ADD CONSTRAINT strategy_searches_asked_for_one_thing CHECK (num_nonnulls(strategy_research_run_id, strategy_watch_item_id) = 1)');

        Schema::create('strategy_watch_changes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_watch_item_id');
            $table->string('kind', 24);
            $table->string('about', 300)->nullable();
            $table->string('before', 500)->nullable();
            $table->string('now', 500)->nullable();
            $table->string('unit', 40)->nullable();
            $table->char('currency', 3)->nullable();
            $table->char('place', 2)->nullable();
            // Of the value before, where both are amounts in one currency. A share nobody can work out is none.
            $table->decimal('percent', 12, 2)->nullable();
            $table->unsignedInteger('how_many')->default(1);
            $table->jsonb('names')->default('[]');
            $table->string('weight', 8);
            $table->jsonb('doubts')->default('[]');
            // When it was said to hold, when it was published, when it was seen before and when it was seen now.
            $table->date('happened_on')->nullable();
            $table->date('published_on')->nullable();
            $table->timestampTz('seen_before_at')->nullable();
            $table->timestampTz('observed_at');
            $table->unsignedBigInteger('research_observation_id')->nullable();
            $table->unsignedBigInteger('research_page_version_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampTz('created_at');

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'observed_at']);
            $table->index(['strategy_watch_item_id', 'observed_at']);
            $table->foreign(['strategy_watch_item_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_watch_items')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_watch_changes ADD CONSTRAINT strategy_watch_changes_known CHECK (weight IN ('minor', 'notable', 'major') AND how_many > 0
            AND kind IN ('price', 'offer', 'availability', 'new_item', 'item_not_shown', 'published', 'reviews', 'about_them', 'wording', 'gone', 'new_find', 'law'))");
        DB::unprepared(<<<'SQL'
            create or replace function strategy_watch_changes_stay() returns trigger as $$
            begin
                raise exception 'a change that was seen stays as it was seen' using errcode = 'check_violation';
            end;
            $$ language plpgsql;
            create trigger strategy_watch_changes_stay before update on strategy_watch_changes for each row execute function strategy_watch_changes_stay();
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE strategy_searches DROP CONSTRAINT IF EXISTS strategy_searches_asked_for_one_thing');
        DB::statement('ALTER TABLE strategy_searches DROP CONSTRAINT IF EXISTS strategy_searches_strategy_watch_item_id_legal_entity_id_foreign');
        DB::table('strategy_searches')->whereNotNull('strategy_watch_item_id')->delete();

        foreach (['strategy_watch_changes', 'strategy_watch_items', 'strategy_watchlists'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('drop function if exists strategy_watch_changes_stay()');
    }
};
