<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Subscribers, bills, costs, usage, services, work and the steps of a process. One table for each dataset of `Fabric\Datasets\Datasets`, each row with its company, its source and its key there. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_subscriptions', static function (Blueprint $table): void {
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

            $table->string('customer', 72)->nullable();
            $table->string('plan_key', 191)->nullable();
            $table->string('state', 24);
            $table->string('said_state', 120)->nullable();
            $table->timestampTz('started_at', 6);
            $table->timestampTz('trial_ends_at', 6)->nullable();
            $table->timestampTz('from_at', 6)->nullable();
            $table->timestampTz('to_at', 6)->nullable();
            $table->timestampTz('ends_at', 6)->nullable();
            $table->timestampTz('ended_at', 6)->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->bigInteger('seats')->nullable();
            $table->decimal('price', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('every', 24)->nullable();
            $table->bigInteger('every_count')->nullable();
            $table->decimal('reduction', 20, 6)->nullable();
            $table->timestampTz('reduction_ends_at', 6)->nullable();
            $table->boolean('is_tax_inside')->nullable();
            $table->string('project_key', 191)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_subscriptions
                ADD CONSTRAINT fabric_subscriptions_customer_is_nobody_by_name CHECK ("customer" ~ '^[etasx][0-9a-f]{64}$'),
                ADD CONSTRAINT fabric_subscriptions_state_known CHECK ("state" IN ('trial', 'active', 'overdue', 'paused', 'ending', 'ended', 'unknown')),
                ADD CONSTRAINT fabric_subscriptions_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_subscriptions_every_known CHECK ("every" IN ('day', 'week', 'month', 'year'))
            SQL);
        DB::statement('CREATE INDEX fabric_subscriptions_customer_index ON fabric_subscriptions (legal_entity_id, "customer") WHERE "customer" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_subscriptions_project_key_index ON fabric_subscriptions (legal_entity_id, "project_key") WHERE "project_key" IS NOT NULL');

        Schema::create('fabric_plans', static function (Blueprint $table): void {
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

            $table->string('name', 500);
            $table->string('project_key', 191)->nullable();
            $table->decimal('price', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('every', 24)->nullable();
            $table->bigInteger('every_count')->nullable();
            $table->string('state', 24)->nullable();
            $table->jsonb('limits')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_plans
                ADD CONSTRAINT fabric_plans_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_plans_every_known CHECK ("every" IN ('day', 'week', 'month', 'year')),
                ADD CONSTRAINT fabric_plans_state_known CHECK ("state" IN ('on', 'off', 'unknown')),
                ADD CONSTRAINT fabric_plans_limits_shaped CHECK (jsonb_typeof("limits") = 'object')
            SQL);
        DB::statement('CREATE INDEX fabric_plans_project_key_index ON fabric_plans (legal_entity_id, "project_key") WHERE "project_key" IS NOT NULL');

        Schema::create('fabric_bills', static function (Blueprint $table): void {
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

            $table->string('subscription_key', 191)->nullable();
            $table->string('customer', 72)->nullable();
            $table->string('number', 500)->nullable();
            $table->string('state', 24);
            $table->timestampTz('issued_at', 6);
            $table->date('due_on')->nullable();
            $table->timestampTz('paid_at', 6)->nullable();
            $table->decimal('total', 20, 6);
            $table->decimal('tax', 20, 6)->nullable();
            $table->decimal('paid', 20, 6)->nullable();
            $table->char('currency', 3);
            $table->date('from_day')->nullable();
            $table->date('to_day')->nullable();
            $table->decimal('credit', 20, 6)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_bills
                ADD CONSTRAINT fabric_bills_customer_is_nobody_by_name CHECK ("customer" ~ '^[etasx][0-9a-f]{64}$'),
                ADD CONSTRAINT fabric_bills_state_known CHECK ("state" IN ('draft', 'open', 'paid', 'written_off', 'void', 'unknown')),
                ADD CONSTRAINT fabric_bills_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_bills_subscription_key_index ON fabric_bills (legal_entity_id, "subscription_key") WHERE "subscription_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_bills_customer_index ON fabric_bills (legal_entity_id, "customer") WHERE "customer" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_bills_number_index ON fabric_bills (legal_entity_id, "number") WHERE "number" IS NOT NULL');

        Schema::create('fabric_cost_lines', static function (Blueprint $table): void {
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

            $table->date('to_day')->nullable();
            $table->string('service', 500);
            $table->string('project_key', 191)->nullable();
            $table->string('resource_key', 191)->nullable();
            $table->string('category', 24);
            $table->string('region', 120)->nullable();
            $table->decimal('used', 24, 8)->nullable();
            $table->string('unit', 120)->nullable();
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->jsonb('tags')->nullable();
            $table->string('kind', 24);
            $table->boolean('is_estimate')->nullable();
            $table->string('bill', 500)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_cost_lines
                ADD CONSTRAINT fabric_cost_lines_category_known CHECK ("category" IN ('compute', 'storage', 'network', 'database', 'ai', 'tool', 'support', 'platform', 'fulfilment', 'tax', 'credit', 'other')),
                ADD CONSTRAINT fabric_cost_lines_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_cost_lines_tags_shaped CHECK (jsonb_typeof("tags") = 'object'),
                ADD CONSTRAINT fabric_cost_lines_kind_known CHECK ("kind" IN ('usage', 'fixed', 'credit', 'tax', 'refund'))
            SQL);
        DB::statement('CREATE INDEX fabric_cost_lines_project_key_index ON fabric_cost_lines (legal_entity_id, "project_key") WHERE "project_key" IS NOT NULL');

        Schema::create('fabric_usage_days', static function (Blueprint $table): void {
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

            $table->string('measure', 120);
            $table->decimal('value', 24, 8);
            $table->string('unit', 120)->nullable();
            $table->decimal('limit', 24, 8)->nullable();
            $table->string('project_key', 191)->nullable();
            $table->string('resource_key', 191)->nullable();
            $table->string('plan_key', 191)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('platform', 120)->nullable();
            $table->char('country', 2)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement('CREATE INDEX fabric_usage_days_project_key_index ON fabric_usage_days (legal_entity_id, "project_key") WHERE "project_key" IS NOT NULL');

        Schema::create('fabric_service_checks', static function (Blueprint $table): void {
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

            $table->string('service_key', 191);
            $table->string('name', 500)->nullable();
            $table->string('project_key', 191)->nullable();
            $table->bigInteger('watched_seconds')->nullable();
            $table->bigInteger('up_seconds')->nullable();
            $table->bigInteger('down_seconds')->nullable();
            $table->bigInteger('checks')->nullable();
            $table->bigInteger('failed')->nullable();
            $table->bigInteger('p50_ms')->nullable();
            $table->bigInteger('p95_ms')->nullable();
            $table->bigInteger('errors')->nullable();
            $table->bigInteger('calls')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement('CREATE INDEX fabric_service_checks_service_key_index ON fabric_service_checks (legal_entity_id, "service_key")');
        DB::statement('CREATE INDEX fabric_service_checks_project_key_index ON fabric_service_checks (legal_entity_id, "project_key") WHERE "project_key" IS NOT NULL');

        Schema::create('fabric_incidents', static function (Blueprint $table): void {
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

            $table->string('service_key', 191)->nullable();
            $table->string('project_key', 191)->nullable();
            $table->string('kind', 24);
            $table->string('severity', 24);
            $table->string('state', 24);
            $table->timestampTz('opened_at', 6);
            $table->timestampTz('closed_at', 6)->nullable();
            $table->bigInteger('count')->nullable();
            $table->string('code', 120)->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_incidents
                ADD CONSTRAINT fabric_incidents_kind_known CHECK ("kind" IN ('outage', 'errors', 'slow', 'security', 'dependency', 'other')),
                ADD CONSTRAINT fabric_incidents_severity_known CHECK ("severity" IN ('low', 'medium', 'high', 'critical', 'unknown')),
                ADD CONSTRAINT fabric_incidents_state_known CHECK ("state" IN ('open', 'watched', 'closed', 'unknown'))
            SQL);
        DB::statement('CREATE INDEX fabric_incidents_service_key_index ON fabric_incidents (legal_entity_id, "service_key") WHERE "service_key" IS NOT NULL');
        DB::statement('CREATE INDEX fabric_incidents_project_key_index ON fabric_incidents (legal_entity_id, "project_key") WHERE "project_key" IS NOT NULL');

        Schema::create('fabric_resources', static function (Blueprint $table): void {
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

            $table->string('kind', 24);
            $table->string('name', 500);
            $table->string('project_key', 191)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('state', 24)->nullable();
            $table->decimal('cpu', 24, 8)->nullable();
            $table->bigInteger('memory_mb')->nullable();
            $table->bigInteger('disk_gb')->nullable();
            $table->bigInteger('seats')->nullable();
            $table->bigInteger('seats_used')->nullable();
            $table->decimal('price_month', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestampTz('made_at', 6)->nullable();
            $table->date('renews_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->jsonb('tags')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_resources
                ADD CONSTRAINT fabric_resources_kind_known CHECK ("kind" IN ('server', 'database', 'volume', 'bucket', 'network', 'domain', 'certificate', 'licence', 'seat_plan', 'app', 'repository', 'other')),
                ADD CONSTRAINT fabric_resources_state_known CHECK ("state" IN ('on', 'off', 'ending', 'ended', 'unknown')),
                ADD CONSTRAINT fabric_resources_currency_told CHECK ("currency" ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT fabric_resources_tags_shaped CHECK (jsonb_typeof("tags") = 'object')
            SQL);
        DB::statement('CREATE INDEX fabric_resources_project_key_index ON fabric_resources (legal_entity_id, "project_key") WHERE "project_key" IS NOT NULL');

        Schema::create('fabric_work_items', static function (Blueprint $table): void {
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

            $table->string('project_key', 191);
            $table->string('kind', 24);
            $table->string('number', 500)->nullable();
            $table->string('title', 500)->nullable();
            $table->string('parent_key', 191)->nullable();
            $table->string('state', 24);
            $table->jsonb('labels')->nullable();
            $table->timestampTz('made_at', 6);
            $table->date('due_on')->nullable();
            $table->timestampTz('merged_at', 6)->nullable();
            $table->timestampTz('closed_at', 6)->nullable();
            $table->bigInteger('count')->nullable();
            $table->string('version', 500)->nullable();
            $table->boolean('is_prerelease')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_work_items
                ADD CONSTRAINT fabric_work_items_kind_known CHECK ("kind" IN ('milestone', 'issue', 'change', 'run', 'release', 'commits')),
                ADD CONSTRAINT fabric_work_items_state_known CHECK ("state" IN ('open', 'merged', 'closed', 'passed', 'failed', 'published', 'cancelled', 'unknown')),
                ADD CONSTRAINT fabric_work_items_labels_shaped CHECK (jsonb_typeof("labels") = 'array')
            SQL);
        DB::statement('CREATE INDEX fabric_work_items_project_key_index ON fabric_work_items (legal_entity_id, "project_key")');
        DB::statement('CREATE INDEX fabric_work_items_number_index ON fabric_work_items (legal_entity_id, "number") WHERE "number" IS NOT NULL');

        Schema::create('fabric_case_events', static function (Blueprint $table): void {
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

            $table->string('process', 120);
            $table->string('case_key', 191);
            $table->string('activity', 120);
            $table->timestampTz('at', 6);
            $table->string('zone', 500)->nullable();
            $table->string('team', 120)->nullable();
            $table->decimal('cost', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('outcome', 120)->nullable();
            $table->boolean('is_end')->nullable();

            $table->foreign(['connect_source_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['connect_source_id', 'key']);
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE fabric_case_events
                ADD CONSTRAINT fabric_case_events_currency_told CHECK ("currency" ~ '^[A-Z]{3}$')
            SQL);
        DB::statement('CREATE INDEX fabric_case_events_case_key_index ON fabric_case_events (legal_entity_id, "case_key")');
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_case_events');
        Schema::dropIfExists('fabric_work_items');
        Schema::dropIfExists('fabric_resources');
        Schema::dropIfExists('fabric_incidents');
        Schema::dropIfExists('fabric_service_checks');
        Schema::dropIfExists('fabric_usage_days');
        Schema::dropIfExists('fabric_cost_lines');
        Schema::dropIfExists('fabric_bills');
        Schema::dropIfExists('fabric_plans');
        Schema::dropIfExists('fabric_subscriptions');
    }
};
