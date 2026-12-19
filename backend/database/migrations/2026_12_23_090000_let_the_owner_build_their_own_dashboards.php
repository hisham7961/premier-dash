<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A dashboard somebody arranged for themselves — V3 §38.
 *
 * `widgets` holds a LAYOUT, never an answer and never SQL: a list of widget kinds from
 * `App\Domain\Dashboards\WidgetKind`, each with identifiers from the metric and dimension
 * registries, a period named by preset, a comparison and a size. `DashboardLayout` validates
 * it on the way in and the renderer re-authorises every widget on the way out, against the
 * reader who opened it.
 *
 * What the row deliberately does not hold:
 *
 *  - A company grant. §38: *"Prevent shared dashboards from granting access to restricted
 *    companies or metrics."* `company_id` below is a FILTER — "this dashboard is about that
 *    company" — and it narrows against the reader's own scope; it never widens it. A reader
 *    who does not hold that company sees the dashboard answer with nothing, not with figures.
 *  - A permission. Every widget is gated when it runs.
 *  - Results of any kind.
 *
 * `shared` means other readers may open it. Each gets their own answer, because the layout
 * carries no authority — the same reasoning as `saved_analyses`, and the same mechanism.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->string('name_ar')->nullable();

            // A dashboard about one company, or one Odoo connection. Both are filters applied
            // on top of the reader's own scope, never grants: §38 asks for company-specific and
            // connection-specific dashboards, and this is the whole of what that means.
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('odoo_connection_id')->nullable()->constrained()->nullOnDelete();

            $table->jsonb('widgets');
            $table->unsignedSmallInteger('layout_version')->default(1);

            // Which one opens when this person goes to their dashboards. One per person, held
            // by a partial index rather than by hope.
            $table->boolean('is_default')->default(false);
            $table->boolean('shared')->default(false);

            // Where a starter layout came from, so "reset" can put it back and so a template
            // that changes later can be recognised. Null for a dashboard built from nothing.
            $table->string('template', 40)->nullable();

            $table->timestamps();

            $table->unique(['user_id', 'name']);
            $table->index(['user_id', 'updated_at']);
            $table->index('shared');
        });

        // One default per person. A partial unique index makes two defaults impossible rather
        // than merely unlikely: the one place a race between two tabs could otherwise leave a
        // person with two dashboards both claiming to be the one that opens.
        DB::statement(
            'CREATE UNIQUE INDEX dashboards_one_default_per_user ON dashboards (user_id) WHERE is_default',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboards');
    }
};
