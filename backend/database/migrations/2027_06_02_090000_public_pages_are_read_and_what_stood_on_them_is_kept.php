<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Public pages, the rules under which they are read, and what stood on them on which day.
 *
 * Every row here belongs to nobody. None says who asked for a page, for which company, why, or in which
 * words, and there is no column to write it in: whoever follows a page keeps that on a row of their own.
 *
 * A version of a page and what was read out of it are not changed afterwards. The one thing that may
 * leave a version is the wording, when it has been kept as long as it may be; its digest and the facts
 * with their short excerpts stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_hosts', function (Blueprint $table): void {
            $table->id();
            $table->string('host', 255)->unique();
            $table->string('standing', 16)->default('open');
            // A word from a short list. A sentence could say what somebody was after.
            $table->string('standing_because', 32)->nullable();
            $table->timestampTz('standing_since')->nullable();
            $table->boolean('with_subdomains')->default(false);
            $table->jsonb('closed_paths')->default('[]');
            $table->boolean('may_render')->default(true);
            // What kind of publisher it is, which decides how far its word reaches.
            $table->string('kind', 32)->default('unknown');
            $table->string('publisher', 255)->nullable();
            // Under which terms its pages may be kept, for how long and how much of them.
            $table->string('licence', 160)->nullable();
            $table->string('terms_address', 2048)->nullable();
            $table->unsignedSmallInteger('excerpt_length')->nullable();
            $table->unsignedSmallInteger('keep_days')->nullable();
            $table->boolean('keeps_wording')->default(true);
            // How often it may be asked. Empty is the setting of the installation.
            $table->unsignedInteger('seconds_between')->nullable();
            $table->unsignedInteger('pages_a_day')->nullable();
            $table->string('robots', 16)->default('unread');
            $table->text('robots_text')->nullable();
            $table->timestampTz('robots_read_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestampTz('next_at')->nullable();
            $table->timestampTz('rests_until')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->timestampTz('last_error_at')->nullable();
            $table->string('last_error', 48)->nullable();
            $table->timestamps();
        });

        DB::statement("alter table research_hosts
            add constraint research_hosts_host_is_a_name check (host = lower(host) and host ~ '^[a-z0-9_-]+(\.[a-z0-9_-]+)+$'),
            add constraint research_hosts_standing_known check (standing in ('open', 'paused', 'excluded')),
            add constraint research_hosts_a_closed_door_has_a_reason check ((standing = 'open') = (standing_because is null)),
            add constraint research_hosts_robots_known check (robots in ('unread', 'read', 'none', 'unreadable')),
            add constraint research_hosts_robots_say_something check ((robots = 'read') = (robots_text is not null)),
            add constraint research_hosts_paths_are_a_list check (jsonb_typeof(closed_paths) = 'array')");

        Schema::create('research_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('research_host_id')->constrained('research_hosts')->restrictOnDelete();
            $table->char('address_digest', 64)->unique();
            $table->string('address', 2048);
            // What the page itself names as its address, kept only where that is on the same host.
            $table->string('canonical_address', 2048)->nullable();
            // Where the site sent the reader on to. The words are kept there, once.
            $table->foreignId('moved_to_id')->nullable()->constrained('research_pages')->restrictOnDelete();
            $table->string('title', 500)->nullable();
            $table->string('language', 16)->nullable();
            $table->char('market', 2)->nullable();
            $table->string('state', 24)->nullable();
            $table->string('reason', 48)->nullable();
            $table->string('access', 16)->nullable();
            $table->string('etag', 255)->nullable();
            $table->string('last_modified', 64)->nullable();
            $table->timestampTz('visited_at')->nullable();
            // The last day on which the page was seen as its newest version has it.
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('changed_at')->nullable();
            $table->timestamps();

            $table->index('research_host_id');
            $table->index('moved_to_id');
        });

        DB::statement("alter table research_pages
            add constraint research_pages_address_is_encrypted check (address like 'https://%'),
            add constraint research_pages_state_known check (state in ('read', 'unchanged', 'moved', 'refused', 'blocked', 'needs_a_browser', 'gone', 'failed')),
            add constraint research_pages_access_known check (access in ('plain', 'rendered')),
            add constraint research_pages_not_moved_to_itself check (moved_to_id <> id)");

        Schema::create('research_page_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('research_page_id')->constrained('research_pages')->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('because', 16);
            $table->string('kind', 16);
            $table->string('access', 16);
            $table->string('title', 500)->nullable();
            $table->string('language', 16)->nullable();
            $table->text('wording')->nullable();
            $table->date('wording_until')->nullable();
            $table->char('wording_digest', 64);
            $table->char('facts_digest', 64);
            $table->jsonb('links')->default('[]');
            $table->jsonb('signs')->default('[]');
            $table->unsignedInteger('bytes');
            $table->unsignedSmallInteger('extraction');
            // Three days that are not the same: said to be published, said to be changed, and seen here.
            $table->date('published_on')->nullable();
            $table->date('modified_on')->nullable();
            $table->timestampTz('observed_at');

            $table->unique(['research_page_id', 'number']);
            $table->index('wording_digest');
            $table->index('wording_until');
        });

        DB::statement("alter table research_page_versions
            add constraint research_page_versions_because_known check (because in ('first', 'changed', 'read_anew')),
            add constraint research_page_versions_kind_known check (kind in ('html', 'feed', 'site_map', 'json', 'text')),
            add constraint research_page_versions_access_known check (access in ('plain', 'rendered')),
            add constraint research_page_versions_lists check (jsonb_typeof(links) = 'array' and jsonb_typeof(signs) = 'array')");

        Schema::create('research_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('research_page_version_id')->constrained('research_page_versions')->restrictOnDelete();
            // Facts of one thing on the page have one number: the price and the name of the same product.
            $table->unsignedSmallInteger('item');
            $table->string('about', 32);
            $table->string('named', 300)->nullable();
            $table->string('attribute', 40);
            $table->text('said')->nullable();
            $table->decimal('number', 24, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('unit', 40)->nullable();
            $table->char('place', 2)->nullable();
            $table->string('language', 16)->nullable();
            $table->date('happened_on')->nullable();
            $table->date('valid_until')->nullable();
            $table->date('published_on')->nullable();
            $table->string('nature', 16);
            $table->string('method', 16);
            $table->string('excerpt', 600)->nullable();
            // Why it is not taken for sure. An empty list is a fact read in one way only.
            $table->jsonb('doubts')->default('[]');
            $table->char('digest', 64);
            $table->timestampTz('observed_at');

            $table->index(['research_page_version_id', 'item']);
            $table->index(['about', 'attribute']);
        });

        DB::statement("alter table research_observations
            add constraint research_observations_nature_known check (nature in ('fact', 'statement', 'claim', 'opinion', 'measurement', 'estimate')),
            add constraint research_observations_method_known check (method in ('json_ld', 'microdata', 'open_graph', 'feed', 'site_map', 'table', 'markup')),
            add constraint research_observations_say_something check (said is not null or number is not null),
            add constraint research_observations_a_price_has_a_currency check (attribute not in ('price', 'low_price', 'high_price', 'list_price') or currency is not null),
            add constraint research_observations_doubts_are_a_list check (jsonb_typeof(doubts) = 'array')");

        foreach (['research_page_versions' => 'new.wording is not null or new.links <> \'[]\'::jsonb or
                (to_jsonb(new) - \'wording\' - \'links\') is distinct from (to_jsonb(old) - \'wording\' - \'links\')', 'research_observations' => 'true'] as $table => $changed) {
            DB::unprepared(<<<SQL
                create or replace function {$table}_stay() returns trigger as \$\$
                begin
                    if {$changed} then
                        raise exception 'what was read on a page is kept as it was read' using errcode = 'check_violation';
                    end if;

                    return new;
                end;
                \$\$ language plpgsql;
                create trigger {$table}_stay before update on {$table} for each row execute function {$table}_stay();
                SQL);
        }

        Schema::create('research_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('research_host_id')->constrained('research_hosts')->cascadeOnDelete();
            $table->foreignId('research_page_id')->nullable()->constrained('research_pages')->cascadeOnDelete();
            $table->string('what', 16);
            $table->string('state', 24);
            $table->string('reason', 48)->nullable();
            $table->unsignedSmallInteger('status')->nullable();
            $table->unsignedSmallInteger('hops')->default(0);
            $table->unsignedInteger('bytes')->default(0);
            $table->unsignedInteger('milliseconds')->default(0);
            $table->timestampTz('at');

            $table->index(['research_host_id', 'at']);
            $table->index('research_page_id');
            $table->index('at');
        });

        DB::statement("alter table research_visits
            add constraint research_visits_what_known check (what in ('page', 'robots', 'render'))");
    }

    public function down(): void
    {
        foreach (['research_visits', 'research_observations', 'research_page_versions', 'research_pages', 'research_hosts'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('drop function if exists research_page_versions_stay(); drop function if exists research_observations_stay()');
    }
};
