<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Local management targets. NEVER written back to Odoo.
        Schema::create('sales_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_brand_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('salesperson_odoo_id')->nullable();
            $table->string('salesperson_name')->nullable();
            $table->string('metric', 32)->default('net_invoiced_sales'); // or confirmed_orders
            $table->string('period_type', 12);     // month | quarter | year
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('target_amount', 20, 6);
            $table->string('currency_code', 3);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'period_start', 'period_end']);
            $table->index(['period_type', 'period_start']);
        });

        Schema::create('notification_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null = default for all
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 48);            // new_sales_order | overdue_invoice | low_stock | ...
            $table->boolean('enabled')->default(true);
            $table->jsonb('channels')->nullable(); // ["in_app","push"]
            $table->decimal('threshold_amount', 20, 6)->nullable();
            $table->string('threshold_currency', 3)->nullable();
            $table->decimal('threshold_qty', 20, 6)->nullable();
            $table->unsignedSmallInteger('threshold_days')->nullable();
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
            $table->unsignedSmallInteger('max_per_day')->default(50);
            $table->jsonb('config')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'company_id', 'type'], 'notification_rules_unique');
            $table->index('type');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 48);
            $table->string('severity', 16)->default('info'); // info|success|warning|danger
            $table->string('title');
            $table->string('title_ar')->nullable();
            $table->text('body')->nullable();
            $table->text('body_ar')->nullable();
            $table->jsonb('data')->nullable();
            $table->string('deep_link')->nullable();
            // Dedupe: one notification per (user, logical event). Enforced by a unique index.
            $table->string('dedupe_key', 191);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('push_sent_at')->nullable();
            $table->string('push_result', 24)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'read_at', 'created_at']);
            $table->index(['company_id', 'type']);
        });

        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 512);
            $table->string('token_hash', 64)->unique();  // sha256, for lookups without exposing the token
            $table->string('platform', 12);              // ios | android | web
            $table->string('app_version', 32)->nullable();
            $table->string('os_version', 32)->nullable();
            $table->string('device_name')->nullable();
            $table->string('device_model')->nullable();
            $table->string('locale', 8)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'revoked_at']);
        });

        Schema::create('sync_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->string('model', 96);        // the Odoo model, e.g. account.move
            $table->string('step_key', 64);    // the registry step, e.g. invoices / accounting_entries
            $table->string('mode', 24);     // initial | incremental | backfill | reconcile
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('queued'); // queued|running|succeeded|failed|partial|skipped
            $table->uuid('batch_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('records_read')->default(0);
            $table->unsignedInteger('records_written')->default(0);
            $table->unsignedInteger('records_skipped')->default(0);
            $table->unsignedInteger('api_calls')->default(0);
            $table->timestamp('window_start')->nullable();
            $table->timestamp('window_end')->nullable();
            $table->text('error_summary')->nullable();
            $table->timestamps();
            $table->index(['odoo_connection_id', 'step_key', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index('batch_id');
        });

        Schema::create('sync_checkpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            // Two registry steps can read the same Odoo model over disjoint domains
            // (account.move splits into invoices and journal entries), so the cursor is
            // keyed by step, and the model is recorded for interval lookup and reporting.
            $table->string('model', 96);
            $table->string('step_key', 64);
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            // Composite cursor: (write_date, odoo_id) gives a stable total order across pages.
            $table->timestamp('cursor_write_date')->nullable();
            $table->unsignedBigInteger('cursor_odoo_id')->default(0);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->boolean('backfill_complete')->default(false);
            $table->date('backfill_oldest_date')->nullable();
            $table->date('backfill_target_date')->nullable();
            $table->unsignedInteger('total_records')->default(0);
            $table->unsignedSmallInteger('interval_seconds')->nullable(); // adaptive override
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'step_key', 'company_id'], 'sync_checkpoints_unique');
        });

        Schema::create('sync_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_job_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->string('model', 96)->nullable();
            $table->unsignedBigInteger('odoo_id')->nullable();
            $table->string('severity', 16)->default('error'); // warning|error|critical
            $table->string('error_code', 48)->nullable();     // auth|permission|rate_limit|timeout|mapping|unknown
            $table->text('message');
            $table->jsonb('context')->nullable();             // secrets are redacted before write
            $table->timestamp('occurred_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['odoo_connection_id', 'occurred_at']);
            $table->index(['error_code', 'resolved_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type', 24)->default('user'); // user | system | scheduler
            $table->string('actor_label')->nullable();
            $table->string('action', 64);
            $table->string('subject_type', 96)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->jsonb('changes')->nullable();   // redacted: never stores secrets
            $table->jsonb('context')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('report_key', 64);
            $table->string('format', 8);          // pdf | xlsx | csv
            $table->jsonb('filters');             // the exact filter set the export was built from
            $table->string('status', 16)->default('queued'); // queued|processing|ready|failed|expired
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->string('download_token', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 96)->unique();
            $table->jsonb('value')->nullable();
            $table->string('group', 48)->default('general');
            $table->boolean('is_secret')->default(false); // value encrypted + never serialised
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('group');
        });

        // Saved filter sets (web "saved views").
        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('module', 48);
            $table->string('name');
            $table->jsonb('filters');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_filters');
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('report_exports');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('sync_errors');
        Schema::dropIfExists('sync_checkpoints');
        Schema::dropIfExists('sync_jobs');
        Schema::dropIfExists('device_tokens');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_rules');
        Schema::dropIfExists('sales_targets');
    }
};
