<?php

declare(strict_types=1);

use App\Models\CountryPack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sources of law that nobody entered by hand.
 *
 * What is found by itself stands as `observed`: it is read, watched and compared like any other source, and
 * nothing may be cited from it until a person has taken it up and the review of V4 has accepted it.
 */
return new class extends Migration
{
    private const OUTCOMES_BEFORE = [
        'fetched', 'not_authorised', 'needs_credentials', 'host_not_allowed', 'host_moved', 'not_encrypted', 'host_does_not_resolve', 'address_is_not_public',
        'too_many_redirects', 'redirect_without_a_target', 'not_found', 'refused_by_the_server', 'server_error', 'too_large', 'not_a_document', 'did_not_complete',
    ];

    private const OUTCOMES_NEW = ['robots_file_forbids_it', 'blocked_by_the_site', 'site_reserves_its_text', 'needs_a_browser', 'a_picture_of_a_text'];

    public function up(): void
    {
        self::known('research_page_versions', 'kind', 'research_page_versions_kind_known', ['html', 'feed', 'site_map', 'json', 'text', 'pdf']);
        self::known('research_lists', 'finds', 'research_lists_finds_known', ['pages', 'news', 'shops', 'official']);
        self::known('legal_sources', 'review_state', 'legal_sources_review_state_known', ['observed', 'proposed', 'accepted', 'rejected', 'retired']);
        self::known('legal_source_checks', 'outcome', 'legal_source_checks_outcome_known', [...self::OUTCOMES_BEFORE, ...self::OUTCOMES_NEW]);

        DB::statement('alter table legal_sources drop constraint legal_sources_review_is_attributed');
        DB::statement("alter table legal_sources
            add constraint legal_sources_review_is_attributed check (review_state in ('observed', 'proposed') or (reviewed_by is not null and reviewed_at is not null)),
            add constraint legal_sources_observed_is_nobodys_word check (review_state <> 'observed' or (fetch_allowed = false and url is not null and trust_tier = 'secondary'))");

        // The words of a page found by itself stay with the shared copy, for as long as that one keeps them.
        Schema::table('legal_source_texts', function (Blueprint $table): void {
            $table->foreignId('research_page_version_id')->nullable()->constrained('research_page_versions')->restrictOnDelete();
            $table->index('research_page_version_id');
        });

        Schema::table('legal_source_searches', function (Blueprint $table): void {
            $table->decimal('cost_usd', 14, 6)->nullable();
        });

        // What a person said of a site: that a public body of a place publishes there, or that the law is not read there.
        Schema::create('legal_host_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('host', 255)->unique();
            $table->boolean('with_subdomains')->default(false);
            $table->string('standing', 16);
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->string('start_address', 2048)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('jurisdiction_id');
            $table->index('set_by');
        });

        DB::statement("alter table legal_host_rules
            add constraint legal_host_rules_host_is_a_name check (host = lower(host) and host ~ '^[a-z0-9_-]+(\\.[a-z0-9_-]+)+$'),
            add constraint legal_host_rules_standing_known check (standing in ('official', 'refused')),
            add constraint legal_host_rules_an_official_one_has_a_place check (standing <> 'official' or jurisdiction_id is not null),
            add constraint legal_host_rules_start_is_encrypted check (start_address like 'https://%')");

        $topics = implode(', ', array_map(static fn (string $one): string => "'".$one."'", CountryPack::TOPICS));

        // One walk through what the public bodies of a place publish. It names a person who asked, and never a company.
        Schema::create('legal_discoveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->string('topic', 40)->nullable();
            $table->string('state', 16);
            $table->string('why', 48)->nullable();
            $table->string('cause', 16);
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('sites')->default('[]');
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedInteger('searches')->default(0);
            $table->timestampTz('asked_at');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestamps();
            $table->index(['jurisdiction_id', 'id']);
            $table->index('asked_by');
        });

        DB::statement("alter table legal_discoveries
            add constraint legal_discoveries_topic_known check (topic in ({$topics})),
            add constraint legal_discoveries_state_known check (state in ('waiting', 'running', 'done', 'stopped')),
            add constraint legal_discoveries_cause_known check (cause in ('schedule', 'person', 'company')),
            add constraint legal_discoveries_a_company_is_not_told check (cause = 'person' or asked_by is null),
            add constraint legal_discoveries_stopping_has_a_reason check ((state = 'stopped') = (why is not null)),
            add constraint legal_discoveries_an_end_has_a_time check ((state in ('done', 'stopped')) = (ended_at is not null)),
            add constraint legal_discoveries_sites_are_a_list check (jsonb_typeof(sites) = 'array')");
        DB::statement("create unique index legal_discoveries_one_at_a_time on legal_discoveries (jurisdiction_id, coalesce(topic, '')) where state in ('waiting', 'running')");

        // What each walk came upon, and what became of it.
        Schema::create('legal_discovery_finds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_discovery_id')->constrained('legal_discoveries')->cascadeOnDelete();
            $table->char('address_digest', 64);
            $table->string('address', 2048);
            $table->string('host', 255);
            $table->string('title', 300)->nullable();
            $table->string('how', 16);
            $table->string('state', 16);
            $table->string('why', 48)->nullable();
            $table->foreignId('legal_source_id')->nullable()->constrained('legal_sources')->nullOnDelete();
            $table->timestamps();
            $table->unique(['legal_discovery_id', 'address_digest']);
            $table->index('legal_source_id');
        });

        DB::statement("alter table legal_discovery_finds
            add constraint legal_discovery_finds_how_known check (how in ('site_map', 'feed', 'page', 'search')),
            add constraint legal_discovery_finds_state_known check (state in ('observed', 'known', 'refused')),
            add constraint legal_discovery_finds_a_refusal_has_a_reason check ((state = 'refused') = (why is not null))");

        // What is known of a source nobody entered: how it was found, by what its publisher is known, and its days.
        Schema::create('legal_observed_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_id')->unique()->constrained('legal_sources')->cascadeOnDelete();
            $table->char('address_digest', 64)->unique();
            $table->foreignId('research_page_id')->nullable()->constrained('research_pages')->restrictOnDelete();
            $table->string('topic', 40)->nullable();
            $table->string('how', 16);
            $table->string('publisher_known_by', 24);
            $table->string('title', 500)->nullable();
            $table->boolean('language_was_said')->default(false);
            $table->date('published_on')->nullable();
            $table->date('modified_on')->nullable();
            $table->date('effective_on')->nullable();
            $table->string('effective_quote', 400)->nullable();
            $table->string('effective_doubt', 32)->nullable();
            $table->timestampTz('found_at');
            $table->timestampTz('read_at')->nullable();
            $table->string('last_state', 24);
            $table->string('last_reason', 48)->nullable();
            $table->unsignedSmallInteger('misses')->default(0);
            $table->timestampTz('next_look_at');
            $table->foreignId('taken_up_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('taken_up_at')->nullable();
            $table->timestamps();
            $table->index('research_page_id');
            $table->index('next_look_at');
            $table->index('taken_up_by');
        });

        DB::statement("alter table legal_observed_sources
            add constraint legal_observed_sources_topic_known check (topic in ({$topics})),
            add constraint legal_observed_sources_how_known check (how in ('site_map', 'feed', 'page', 'search')),
            add constraint legal_observed_sources_publisher_known check (publisher_known_by in ('named_authority', 'accepted_source', 'listed_site')),
            add constraint legal_observed_sources_a_day_has_its_words check (effective_on is null or effective_quote is not null)");

        // What research into the law that no company asked for has taken, day by day.
        Schema::create('legal_research_usage', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('unit', 16);
            $table->unsignedBigInteger('used')->default(0);
            $table->unique(['day', 'unit']);
        });

        // Which company asked for a walk or a search. The shared rows above do not say it.
        Schema::create('legal_research_errands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('legal_discovery_id')->nullable()->constrained('legal_discoveries')->cascadeOnDelete();
            $table->foreignId('legal_source_search_id')->nullable()->constrained('legal_source_searches')->cascadeOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('by_officer')->default(false);
            $table->timestampTz('asked_at');
            $table->timestamps();
            $table->index(['legal_entity_id', 'id']);
            $table->index('legal_discovery_id');
            $table->index('legal_source_search_id');
            $table->index('asked_by');
        });

        DB::statement('alter table legal_research_errands
            add constraint legal_research_errands_is_for_one_thing check ((legal_discovery_id is null) <> (legal_source_search_id is null))');

        // What one company wants looked for. Without a row the usual holds.
        Schema::create('legal_research_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->unique()->constrained('legal_entities')->cascadeOnDelete();
            $table->boolean('is_on')->default(true);
            $table->boolean('may_pay')->default(true);
            $table->jsonb('topics')->nullable();
            $table->jsonb('languages')->nullable();
            $table->jsonb('left_out_places')->default('[]');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('updated_by');
        });

        DB::statement("alter table legal_research_preferences
            add constraint legal_research_preferences_are_lists check (
                (topics is null or jsonb_typeof(topics) = 'array') and (languages is null or jsonb_typeof(languages) = 'array') and jsonb_typeof(left_out_places) = 'array')");
    }

    public function down(): void
    {
        foreach (['legal_research_preferences', 'legal_research_errands', 'legal_research_usage', 'legal_observed_sources', 'legal_discovery_finds', 'legal_discoveries', 'legal_host_rules'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('legal_source_searches', fn (Blueprint $table) => $table->dropColumn('cost_usd'));
        Schema::table('legal_source_texts', fn (Blueprint $table) => $table->dropConstrainedForeignId('research_page_version_id'));

        // What nobody took up was never anybody's source. It stays as one that waits for a review.
        DB::statement('alter table legal_sources drop constraint legal_sources_observed_is_nobodys_word, drop constraint legal_sources_review_is_attributed');
        DB::table('legal_sources')->where('review_state', 'observed')->update(['review_state' => 'proposed']);
        DB::statement("alter table legal_sources add constraint legal_sources_review_is_attributed check (review_state = 'proposed' or (reviewed_by is not null and reviewed_at is not null))");
        DB::table('legal_source_checks')->whereIn('outcome', self::OUTCOMES_NEW)->update(['outcome' => 'did_not_complete']);
        DB::table('research_lists')->where('finds', 'official')->update(['finds' => 'pages']);

        self::known('legal_source_checks', 'outcome', 'legal_source_checks_outcome_known', self::OUTCOMES_BEFORE);
        self::known('legal_sources', 'review_state', 'legal_sources_review_state_known', ['proposed', 'accepted', 'rejected', 'retired']);
        self::known('research_lists', 'finds', 'research_lists_finds_known', ['pages', 'news', 'shops']);

        // A version is never changed, so one that was read from a paper keeps its kind and that list stays wide.
    }

    /** @param  list<string>  $values */
    private static function known(string $table, string $column, string $name, array $values): void
    {
        $list = implode(', ', array_map(static fn (string $one): string => "'".$one."'", $values));

        DB::statement("alter table {$table} drop constraint {$name}");
        DB::statement("alter table {$table} add constraint {$name} check ({$column} in ({$list}))");
    }
};
