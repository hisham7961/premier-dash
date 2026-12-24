<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a company looks like in public: its sites and channels, what was seen there at each look, who else
 * names it, and what somebody could do about it.
 *
 * No row holds the name, the account or the words of a private person. What people wrote is kept as counts.
 */
return new class extends Migration
{
    private const TABLES = [
        'strategy_presence_advice', 'strategy_mentions', 'strategy_feedback_sums', 'strategy_channel_figures', 'strategy_channel_imports',
        'strategy_social_posts', 'strategy_presence_findings', 'strategy_site_checks', 'strategy_presence_places',
    ];

    public function up(): void
    {
        // A site or a channel that is looked at: ours, or of a competitor somebody confirmed.
        Schema::create('strategy_presence_places', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_party_id')->nullable();
            $table->string('kind', 24);
            $table->string('address', 2048);
            $table->char('address_digest', 64);
            $table->string('host', 255);
            $table->string('name', 300);
            $table->string('name_ar', 300)->nullable();
            // The statement of the profile that names it, and the brand it is of.
            $table->string('said_in', 160)->nullable();
            $table->string('brand_key', 160)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('language', 16)->nullable();
            $table->string('feed_address', 2048)->nullable();
            $table->boolean('is_followed')->default(true);
            $table->string('state', 24)->nullable();
            $table->string('reason', 64)->nullable();
            $table->timestampTz('tried_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            // The last time it was gone through page by page, and how far that came.
            $table->string('round', 48)->nullable();
            $table->timestampTz('walked_at')->nullable();
            $table->jsonb('walked')->nullable();
            $table->timestampTz('certificate_until')->nullable();
            $table->unique(['legal_entity_id', 'address_digest']);
            $table->index('strategy_party_id');
            $this->belongsWith($table, 'strategy_party_id', 'strategy_parties');
        });
        $this->check('strategy_presence_places', 'kind_known', "kind in ('site', 'feed', 'instagram', 'facebook', 'tiktok', 'snapchat', 'youtube', 'x', 'linkedin', 'marketplace', 'app_store', 'google_play', 'other')");

        // One look at one page, as it was then.
        Schema::create('strategy_site_checks', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_presence_place_id');
            $table->string('round', 48);
            $table->string('kind', 16);
            $table->string('address', 2048);
            $table->char('address_digest', 64);
            $table->unsignedBigInteger('research_page_id')->nullable();
            $table->unsignedBigInteger('research_version_id')->nullable();
            $table->string('state', 24);
            $table->string('reason', 64)->nullable();
            $table->unsignedSmallInteger('status')->nullable();
            $table->unsignedSmallInteger('hops')->default(0);
            $table->string('led_to', 2048)->nullable();
            // Measured by one reader from one place at one moment. Null where no answer was timed.
            $table->unsignedInteger('milliseconds')->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->jsonb('found')->default('{}');
            $table->date('checked_on');
            $table->timestampTz('checked_at');
            $table->unique(['strategy_presence_place_id', 'round', 'address_digest']);
            $table->index(['strategy_presence_place_id', 'kind', 'checked_at']);
            $this->belongsWith($table, 'strategy_presence_place_id', 'strategy_presence_places');
        });
        $this->check('strategy_site_checks', 'kind_known', "kind in ('home', 'product', 'catalogue', 'offers', 'policy', 'help', 'other')");

        // What stands out on a page: a fact, a possible issue or a question, for as long as it is seen.
        Schema::create('strategy_presence_findings', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_presence_place_id');
            $table->string('kind', 40);
            $table->string('severity', 16);
            $table->string('nature', 16);
            $table->string('address', 2048)->nullable();
            $table->string('subject', 300)->nullable();
            $table->char('digest', 64);
            $table->jsonb('said');
            $table->jsonb('confidence');
            $table->string('offer_key', 160)->nullable();
            $table->string('country', 2)->nullable();
            $table->boolean('asks_the_law')->default(false);
            $table->string('law_link', 300)->nullable();
            $table->string('state', 16)->default('open');
            $table->date('first_seen_on');
            $table->date('last_seen_on');
            $table->date('cleared_on')->nullable();
            $this->decided($table);
            $table->unique(['legal_entity_id', 'digest']);
            $table->index(['strategy_presence_place_id', 'state']);
            $this->belongsWith($table, 'strategy_presence_place_id', 'strategy_presence_places');
        });
        $this->check('strategy_presence_findings', 'nature_known', "nature in ('fact', 'possible_issue', 'question') and severity in ('critical', 'high', 'medium', 'low')");
        $this->check('strategy_presence_findings', 'state_known', "state in ('open', 'cleared', 'set_aside') and (state = 'cleared') = (cleared_on is not null) and (state <> 'set_aside' or (decided_by is not null and because is not null))");
        $this->check('strategy_presence_findings', 'law_is_a_link', "law_link is null or law_link like '/legal/%'");

        Schema::create('strategy_social_posts', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_presence_place_id');
            $table->string('address', 2048);
            $table->char('address_digest', 64);
            $table->string('title', 500)->nullable();
            $table->string('format', 16);
            $table->string('language', 16)->nullable();
            $table->jsonb('topics')->default('[]');
            $table->jsonb('offer_keys')->default('[]');
            $table->date('published_on')->nullable();
            $table->string('origin', 16);
            $table->unsignedBigInteger('research_version_id')->nullable();
            $table->date('first_seen_on');
            $table->date('last_seen_on');
            $table->unique(['strategy_presence_place_id', 'address_digest']);
            $table->index(['strategy_presence_place_id', 'published_on']);
            $this->belongsWith($table, 'strategy_presence_place_id', 'strategy_presence_places');
        });
        $this->check('strategy_social_posts', 'words_known', "format in ('video', 'short_video', 'picture', 'article', 'text', 'unknown') and origin in ('public', 'export')");

        // A table of our own statistics that somebody brought, and where it came from.
        Schema::create('strategy_channel_imports', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_presence_place_id');
            $table->string('kind', 16);
            $table->foreignId('attachment_id')->nullable()->constrained('ai_attachments')->nullOnDelete();
            $table->string('file_name', 255);
            $table->char('file_digest', 64);
            $table->string('taken_from', 300);
            $table->date('days_from')->nullable();
            $table->date('days_to')->nullable();
            $table->unsignedInteger('rows');
            $table->unsignedInteger('taken');
            $table->jsonb('problems')->default('[]');
            $table->jsonb('left_out')->default('[]');
            $table->foreignId('brought_by')->constrained('users')->restrictOnDelete();
            $table->unique(['strategy_presence_place_id', 'kind', 'file_digest']);
            $table->index('attachment_id');
            $table->index('brought_by');
            $this->belongsWith($table, 'strategy_presence_place_id', 'strategy_presence_places');
        });
        $this->check('strategy_channel_imports', 'kind_known', "kind in ('figures', 'feedback')");

        // A number that was shown in public on a day, or that stood in an export. A hidden one has no row.
        Schema::create('strategy_channel_figures', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_presence_place_id');
            $table->unsignedBigInteger('strategy_social_post_id')->nullable();
            $table->unsignedBigInteger('strategy_channel_import_id')->nullable();
            $table->string('metric', 24);
            $table->decimal('value', 24, 6);
            $table->char('currency', 3)->nullable();
            $table->string('origin', 16);
            $table->date('days_from')->nullable();
            $table->date('days_to')->nullable();
            $table->date('seen_on');
            $table->unsignedBigInteger('research_observation_id')->nullable();
            $table->index(['strategy_presence_place_id', 'metric', 'seen_on']);
            $table->index('strategy_social_post_id');
            $table->index('strategy_channel_import_id');
            $this->belongsWith($table, 'strategy_presence_place_id', 'strategy_presence_places');
            $this->belongsWith($table, 'strategy_social_post_id', 'strategy_social_posts');
            $this->belongsWith($table, 'strategy_channel_import_id', 'strategy_channel_imports');
        });
        DB::statement("create unique index strategy_channel_figures_once_a_day on strategy_channel_figures
            (strategy_presence_place_id, coalesce(strategy_social_post_id, 0), metric, seen_on) where origin = 'public'");
        $this->check('strategy_channel_figures', 'origin_is_told', "origin in ('public', 'export') and (origin = 'export') = (strategy_channel_import_id is not null)");
        // What a network shows to nobody but the owner can only come from the owner.
        $this->check('strategy_channel_figures', 'own_only_from_us', "origin = 'export' or metric in ('views', 'likes', 'comments', 'shares', 'followers', 'posts')");
        $this->check('strategy_channel_figures', 'money_has_a_currency', "value >= 0 and (metric = 'spend') = (currency is not null)");

        // What people wrote, in sum. Neither who wrote nor what.
        Schema::create('strategy_feedback_sums', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_presence_place_id');
            $table->unsignedBigInteger('strategy_channel_import_id');
            $table->string('language', 16);
            $table->unsignedInteger('sample');
            $table->unsignedInteger('with_rating');
            $table->decimal('rating', 6, 3)->nullable();
            $table->jsonb('tone');
            $table->jsonb('themes');
            $table->jsonb('confidence');
            $table->date('days_from')->nullable();
            $table->date('days_to')->nullable();
            $table->unique(['strategy_channel_import_id', 'language']);
            $table->index('strategy_presence_place_id');
            $this->belongsWith($table, 'strategy_presence_place_id', 'strategy_presence_places');
            $this->belongsWith($table, 'strategy_channel_import_id', 'strategy_channel_imports');
        });

        // A public page of somebody else that names us.
        Schema::create('strategy_mentions', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_party_id')->nullable();
            $table->string('address', 2048);
            $table->char('address_digest', 64);
            $table->string('host', 255);
            $table->unsignedBigInteger('research_page_id')->nullable();
            $table->unsignedBigInteger('research_version_id')->nullable();
            $table->string('title', 500)->nullable();
            $table->string('kind', 16);
            $table->string('nature', 16);
            $table->string('issue', 32)->nullable();
            $table->string('strength', 16);
            $table->jsonb('signs')->default('[]');
            $table->jsonb('named')->default('[]');
            $table->jsonb('concerns')->default('[]');
            $table->decimal('rating', 8, 3)->nullable();
            $table->decimal('rating_of', 8, 3)->nullable();
            $table->unsignedBigInteger('rating_count')->nullable();
            $table->decimal('price', 24, 6)->nullable();
            $table->char('price_currency', 3)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('language', 16)->nullable();
            $table->date('published_on')->nullable();
            $table->date('first_seen_on');
            $table->date('last_seen_on');
            $table->string('found_by', 16);
            $table->foreignId('added_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('state', 16)->default('open');
            $table->string('law_link', 300)->nullable();
            $this->decided($table);
            $table->unique(['legal_entity_id', 'address_digest']);
            $table->index(['legal_entity_id', 'state']);
            $table->index('strategy_party_id');
            $table->index('added_by');
            $this->belongsWith($table, 'strategy_party_id', 'strategy_parties');
        });
        $this->check('strategy_mentions', 'words_known', "kind in ('article', 'review', 'video', 'shop', 'directory', 'other') and nature in ('fact', 'possible_issue', 'question')
            and strength in ('strong', 'moderate', 'weak') and state in ('open', 'looked_at', 'set_aside') and found_by in ('search', 'research', 'person')");
        $this->check('strategy_mentions', 'issue_is_only_possible', "(nature = 'fact') = (issue is null) and (issue is null or issue in ('looks_like_our_site', 'uses_our_name', 'price_far_below', 'unknown_seller', 'concern'))");
        $this->check('strategy_mentions', 'somebody_decided', "state = 'open' or decided_by is not null");
        $this->check('strategy_mentions', 'law_is_a_link', "law_link is null or law_link like '/legal/%'");
        DB::statement('create index strategy_mentions_title_trgm on strategy_mentions using gin (title gin_trgm_ops)');

        // Something people could do, and a draft for it. Nothing here is carried out by the platform.
        Schema::create('strategy_presence_advice', function (Blueprint $table): void {
            $this->ofACompany($table);
            $table->unsignedBigInteger('strategy_presence_place_id')->nullable();
            $table->unsignedBigInteger('strategy_mention_id')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->string('kind', 40);
            $table->string('area', 16);
            $table->char('digest', 64);
            $table->unsignedSmallInteger('priority');
            $table->jsonb('said');
            $table->jsonb('why')->default('[]');
            $table->jsonb('supposed');
            $table->string('effort', 16);
            $table->jsonb('measure');
            $table->jsonb('steps')->default('[]');
            $table->jsonb('confidence');
            $table->jsonb('finding_ids')->default('[]');
            $table->jsonb('offer_keys')->default('[]');
            $table->boolean('asks_the_law')->default(false);
            $table->string('law_link', 300)->nullable();
            $table->text('draft')->nullable();
            $table->string('draft_language', 8)->nullable();
            $table->string('draft_by', 16)->nullable();
            $table->foreignId('drafted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('state', 16)->default('proposed');
            $table->date('worked_on');
            $this->decided($table);
            $table->unique(['legal_entity_id', 'digest']);
            $table->index(['legal_entity_id', 'state', 'priority']);
            $table->index('strategy_presence_place_id');
            $table->index('strategy_mention_id');
            $table->index('profile_version_id');
            $table->index('drafted_by');
            $this->belongsWith($table, 'strategy_presence_place_id', 'strategy_presence_places');
            $this->belongsWith($table, 'strategy_mention_id', 'strategy_mentions');
            $this->belongsWith($table, 'profile_version_id', 'strategy_profile_versions');
        });
        $this->check('strategy_presence_advice', 'words_known', "area in ('site', 'content', 'reputation') and effort in ('small', 'medium', 'large') and priority between 1 and 3
            and state in ('proposed', 'taken', 'done', 'dropped', 'past')");
        $this->check('strategy_presence_advice', 'a_draft_says_whose', "(draft is null) = (draft_by is null) and (draft is null) = (draft_language is null) and (draft_by is null or draft_by in ('pattern', 'person', 'model'))");
        $this->check('strategy_presence_advice', 'somebody_decided', "state in ('proposed', 'past') or decided_by is not null");
        $this->check('strategy_presence_advice', 'law_is_a_link', "law_link is null or law_link like '/legal/%'");
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function ofACompany(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
        $table->jsonb('needs')->default('[]');
        $table->timestampsTz();
        $table->unique(['id', 'legal_entity_id']);
        $table->index('legal_entity_id');
    }

    private function decided(Blueprint $table): void
    {
        $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('decided_at')->nullable();
        $table->text('because')->nullable();
        $table->index('decided_by');
    }

    /** Of the same company, which the database holds and not only the program. */
    private function belongsWith(Blueprint $table, string $column, string $of): void
    {
        $table->foreign([$column, 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on($of)->restrictOnDelete();
    }

    private function check(string $table, string $name, string $holds): void
    {
        DB::statement("alter table {$table} add constraint {$table}_{$name} check ({$holds})");
    }
};
