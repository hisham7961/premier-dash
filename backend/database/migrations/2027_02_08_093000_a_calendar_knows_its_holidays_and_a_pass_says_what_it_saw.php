<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Official holidays, work that comes round again, and what a scheduled pass saw.
 *
 * There is no table of deadlines here. Every date on the calendar already stands on the record it
 * belongs to, and a copy of it would be a second answer to "when is this due" that nobody corrects.
 */
return new class extends Migration
{
    private const CADENCES = ['daily', 'weekly', 'monthly', 'quarterly', 'annual'];

    private const OUTCOMES = ['opened', 'still_open', 'refused', 'failed'];

    public function up(): void
    {
        // The days of the week nobody works, as ISO numbers (1 is Monday), and where that was read.
        // Null is "nobody has recorded it", which is not the same as "they work every day".
        Schema::table('jurisdictions', function (Blueprint $table): void {
            $table->jsonb('weekend_days')->nullable();
            $table->string('weekend_reference')->nullable();
        });

        $this->check('jurisdictions', 'jurisdictions_a_weekend_names_where_it_was_read',
            '(weekend_days is null) = (weekend_reference is null)');

        // A year's list, so that "no holiday that day" can be told from "nobody entered that year".
        Schema::create('legal_holiday_years', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->smallInteger('year');
            $table->boolean('is_complete')->default(false);
            $table->string('source_reference');
            $table->foreignId('legal_source_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['jurisdiction_id', 'year']);
            $table->index('legal_source_version_id');
            $table->index('recorded_by');
        });

        $this->check('legal_holiday_years', 'legal_holiday_years_names_its_source', "btrim(source_reference) <> ''");
        $this->check('legal_holiday_years', 'legal_holiday_years_is_a_year', 'year between 1990 and 2100');

        Schema::create('legal_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_holiday_year_id')->constrained('legal_holiday_years')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->date('observed_on');
            $table->string('name');
            $table->string('name_ar');
            // Each date says where it came from. An announced holiday is moved by a later decree, and
            // the list it was first on is then not the source of it.
            $table->string('source_reference');
            $table->foreignId('legal_source_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['jurisdiction_id', 'observed_on', 'name']);
            $table->index('legal_holiday_year_id');
            $table->index('legal_source_version_id');
            $table->index('recorded_by');
        });

        $this->check('legal_holidays', 'legal_holidays_names_its_source', "btrim(source_reference) <> ''");

        Schema::create('legal_standing_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->string('title');
            $table->text('detail')->nullable();

            $table->string('cadence', 12);
            $table->smallInteger('hour')->default(8);
            $table->smallInteger('weekday')->nullable();
            $table->smallInteger('day_of_month')->nullable();
            // The month of the quarter, or of the year.
            $table->smallInteger('month')->nullable();
            // How long whoever gets it has, in days. A team's own target and never a statutory date.
            $table->smallInteger('days_to_do_it')->nullable();

            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to')->constrained('users')->restrictOnDelete();
            $table->boolean('enabled')->default(true);

            $table->string('last_slot', 32)->nullable();
            $table->timestampTz('last_fired_at')->nullable();
            $table->string('last_outcome', 16)->nullable();
            $table->string('last_why', 64)->nullable();
            $table->foreignId('last_task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->timestamps();

            $table->index(['enabled', 'cadence']);
            $table->index('legal_entity_id');
            $table->index('company_id');
            $table->index('owner_id');
            $table->index('assigned_to');
            $table->index('last_task_id');
        });

        $this->oneOf('legal_standing_tasks', 'cadence', self::CADENCES);
        $this->oneOf('legal_standing_tasks', 'last_outcome', self::OUTCOMES);
        $this->check('legal_standing_tasks', 'legal_standing_tasks_has_a_title', "btrim(title) <> ''");
        $this->check('legal_standing_tasks', 'legal_standing_tasks_an_hour_of_the_day', 'hour between 0 and 23');
        $this->check('legal_standing_tasks', 'legal_standing_tasks_time_to_do_it', 'days_to_do_it is null or days_to_do_it between 0 and 366');
        // A weekly one names its weekday and the longer ones a day every month has, because one that
        // named neither would never come round and nothing would say so.
        $this->check('legal_standing_tasks', 'legal_standing_tasks_names_its_day', "coalesce(case cadence
            when 'daily' then weekday is null and day_of_month is null and month is null
            when 'weekly' then weekday between 0 and 6 and day_of_month is null and month is null
            when 'monthly' then day_of_month between 1 and 28 and weekday is null and month is null
            when 'quarterly' then day_of_month between 1 and 28 and weekday is null and month between 1 and 3
            else day_of_month between 1 and 28 and weekday is null and month between 1 and 12 end, false)");

        Schema::table('legal_monitoring_runs', function (Blueprint $table): void {
            // The companies whose books were read, the ones left out and why, and what the pass could
            // not look at. A pass that says only how much it found reads as "and nothing else".
            $table->jsonb('company_ids')->default('[]');
            $table->jsonb('left_out')->default('[]');
            $table->jsonb('not_looked')->default('[]');
        });

        Schema::create('legal_monitoring_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_monitoring_run_id')->constrained('legal_monitoring_runs')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('subject', 48);
            $table->string('code', 64);
            $table->integer('how_many')->default(1);
            // Of those, the ones the look before this had not seen. A limit that was passed in March
            // is found again every day until something changes, and is worth telling somebody once.
            $table->integer('how_many_new')->default(0);
            // Which records, by kind and id and nothing else about them.
            $table->jsonb('about')->default('[]');
            // What a reader must hold as well as legal.view before this may be shown to them.
            $table->jsonb('needs')->default('[]');
            $table->string('link', 191)->nullable();
            $table->timestamps();

            $table->index('legal_entity_id');
            $table->index('company_id');
            $table->index(['subject', 'created_at']);
        });

        DB::statement('create unique index legal_monitoring_findings_once on legal_monitoring_findings
            (legal_monitoring_run_id, coalesce(company_id, 0), code)');
        $this->check('legal_monitoring_findings', 'legal_monitoring_findings_found_something', 'how_many > 0');
        $this->check('legal_monitoring_findings', 'legal_monitoring_findings_new_ones_are_some_of_them', 'how_many_new between 0 and how_many');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_monitoring_findings');

        Schema::table('legal_monitoring_runs', function (Blueprint $table): void {
            $table->dropColumn(['company_ids', 'left_out', 'not_looked']);
        });

        Schema::dropIfExists('legal_standing_tasks');
        Schema::dropIfExists('legal_holidays');
        Schema::dropIfExists('legal_holiday_years');

        DB::statement('alter table jurisdictions drop constraint if exists jurisdictions_a_weekend_names_where_it_was_read');
        Schema::table('jurisdictions', function (Blueprint $table): void {
            $table->dropColumn(['weekend_days', 'weekend_reference']);
        });
    }

    /** @param  list<string>  $allowed */
    private function oneOf(string $table, string $column, array $allowed): void
    {
        $this->check($table, "{$table}_{$column}_is_known", $column.' is null or '.$column." in ('".implode("','", $allowed)."')");
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement("alter table {$table} add constraint {$name} check ({$expression})");
    }
};
