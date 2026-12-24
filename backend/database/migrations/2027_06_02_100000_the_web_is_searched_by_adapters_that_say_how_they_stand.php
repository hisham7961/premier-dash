<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How each way to the public web stands, the public lists that are searched, and translations beside what a
 * page said. Nothing here says what was looked for or for whom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_adapters', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 16)->unique();
            $table->boolean('is_on')->default(false);
            $table->string('service', 24)->nullable();
            $table->text('secret')->nullable();
            $table->decimal('price', 12, 6)->nullable();
            $table->unsignedInteger('searches_a_day')->nullable();
            // Whoever turned a paid way on answers for what it costs.
            $table->foreignId('payer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('day')->nullable();
            $table->unsignedInteger('asked_that_day')->default(0);
            $table->timestampTz('last_success_at')->nullable();
            $table->timestampTz('last_error_at')->nullable();
            $table->string('last_error', 48)->nullable();
            $table->timestamps();
            $table->index('payer_id');
        });

        DB::statement("alter table research_adapters
            add constraint research_adapters_key_known check (key in ('browser', 'lists', 'named', 'service', 'model')),
            add constraint research_adapters_service_known check (service in ('brave', 'tavily')),
            add constraint research_adapters_price_is_one check (price > 0)");

        Schema::create('research_lists', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16);
            $table->string('name', 160);
            $table->string('address', 2048);
            $table->char('address_digest', 64)->unique();
            $table->char('language', 2)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('finds', 16)->default('pages');
            $table->boolean('is_on')->default(true);
            $table->string('state', 24)->nullable();
            $table->string('reason', 48)->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestamps();
        });

        DB::statement("alter table research_lists
            add constraint research_lists_kind_known check (kind in ('feed', 'site_map', 'page', 'open_search')),
            add constraint research_lists_finds_known check (finds in ('pages', 'news', 'shops')),
            add constraint research_lists_address_is_encrypted check (address like 'https://%'),
            add constraint research_lists_place_for_the_words check ((kind = 'open_search') = (address like '%{words}%'))");

        Schema::create('research_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('research_observation_id')->constrained('research_observations')->restrictOnDelete();
            $table->char('language', 2);
            $table->text('words');
            $table->string('made_by', 160);
            $table->timestampTz('made_at');
            $table->unique(['research_observation_id', 'language']);
        });

        DB::unprepared(<<<'SQL'
            create or replace function research_translations_stay() returns trigger as $$
            begin
                raise exception 'a translation is kept as it was made' using errcode = 'check_violation';
            end;
            $$ language plpgsql;
            create trigger research_translations_stay before update on research_translations for each row execute function research_translations_stay();
            SQL);

        DB::statement("alter table research_visits drop constraint research_visits_what_known,
            add constraint research_visits_what_known check (what in ('page', 'robots', 'render', 'search'))");
    }

    public function down(): void
    {
        DB::statement("delete from research_visits where what = 'search'");
        DB::statement("alter table research_visits drop constraint research_visits_what_known,
            add constraint research_visits_what_known check (what in ('page', 'robots', 'render'))");

        foreach (['research_translations', 'research_lists', 'research_adapters'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('drop function if exists research_translations_stay()');
    }
};
