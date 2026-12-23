<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Looking on the web for where the law of a place on one subject is published, and for the bodies that
 * answer for it there.
 *
 * A search is a record: the place, the subject and the language, who asked and what was not kept. What it
 * finds are proposals. Each is an address the search itself returned, which nobody has opened and nobody
 * trusts yet; what a model says of it stands beside it as the model's words. A person makes a source or an
 * authority of one, or puts it aside, and a source made of one is as unreviewed as any other new source.
 */
return new class extends Migration
{
    private const TOPICS = [
        'corporate_tax', 'value_added_tax', 'sales_tax', 'withholding_tax', 'payroll_and_social',
        'customs_and_trade', 'company_formation', 'licensing', 'accounting_and_audit',
        'governance_and_filings', 'employment', 'sector_specific', 'data_and_privacy', 'penalties',
    ];

    public function up(): void
    {
        Schema::create('legal_source_searches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->string('topic', 32);
            // The language the law is looked for in, the third and last thing a search is told. Null for
            // whichever language it is published in there.
            $table->string('language', 2)->nullable();
            $table->string('state', 16)->default('waiting');
            $table->string('why', 48)->nullable();
            $table->string('model', 160)->nullable();
            // What came back and was not kept: how many, by the reason, and none of the words.
            $table->jsonb('left_out')->default('{}');
            // Who asked, or whose money it was where the legal officer began it.
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('begun_by_officer')->default(false);
            $table->timestampTz('asked_at');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestamps();

            $table->index(['jurisdiction_id', 'id']);
        });

        $topics = implode(', ', array_map(static fn (string $topic): string => "'".$topic."'", self::TOPICS));

        DB::statement("alter table legal_source_searches
            add constraint legal_source_searches_topic_known check (topic in ({$topics})),
            add constraint legal_source_searches_language_is_a_code check (language ~ '^[a-z]{2}$'),
            add constraint legal_source_searches_state_known check (state in ('waiting', 'running', 'done', 'stopped')),
            add constraint legal_source_searches_stopping_has_a_reason check ((state = 'stopped') = (why is not null)),
            add constraint legal_source_searches_an_end_has_a_time check ((state in ('done', 'stopped')) = (ended_at is not null)),
            add constraint legal_source_searches_left_out_is_counted check (jsonb_typeof(left_out) = 'object')");
        // Two at once would pay for the same answer twice.
        DB::statement("create unique index legal_source_searches_one_at_a_time on legal_source_searches (jurisdiction_id, topic)
            where state in ('waiting', 'running')");

        Schema::create('legal_source_finds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_search_id')->constrained('legal_source_searches')->cascadeOnDelete();
            $table->string('what', 16);
            // As the search returned it, without what is hung on an address to count visits.
            $table->string('address', 2048);
            $table->string('host', 255);
            $table->string('title', 500)->nullable();
            // What the model says it is. Its words, and nobody's finding.
            $table->string('name', 255)->nullable();
            $table->string('name_ar', 255)->nullable();
            $table->string('kind', 32)->nullable();
            $table->string('state', 16)->default('proposed');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index('legal_source_search_id');
        });

        DB::statement("alter table legal_source_finds
            add constraint legal_source_finds_what_known check (what in ('source', 'authority')),
            add constraint legal_source_finds_state_known check (state in ('proposed', 'taken_up', 'set_aside')),
            add constraint legal_source_finds_a_decision_has_a_time check ((state = 'proposed') = (decided_at is null)),
            add constraint legal_source_finds_an_authority_has_a_name check (what = 'source' or btrim(coalesce(name, '')) <> ''),
            add constraint legal_source_finds_an_address_can_be_followed check (address ~ '^https?://' and btrim(host) <> '')");
        DB::statement("create unique index legal_source_finds_once_in_a_search on legal_source_finds
            (legal_source_search_id, what, md5(address), md5(coalesce(name, '')))");

        // What was made of one says where it came from, and one find is made into one thing.
        foreach (['legal_sources', 'legal_authorities'] as $register) {
            Schema::table($register, function (Blueprint $table): void {
                $table->foreignId('legal_source_find_id')->nullable()->unique()->constrained('legal_source_finds')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['legal_authorities', 'legal_sources'] as $register) {
            Schema::table($register, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('legal_source_find_id');
            });
        }

        Schema::dropIfExists('legal_source_finds');
        Schema::dropIfExists('legal_source_searches');
    }
};
