<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-company business activities — V3 §15, and §11's step 10.
 *
 * §15 asks for configurable business profiles per company, with several activity modules enabled
 * within one company and no permanent binding to a preset. So what a company carries is a set,
 * which is why this is a table of rows rather than a column of one word.
 *
 * ## Why this is not mirrored from Odoo, and must never be
 *
 * It would be easy to derive: a company with no stock moves is probably a services business, and
 * Odoo knows which modules are installed. Deriving it on every sync is exactly the failure
 * `companies.is_active` already has — `CompanyMapper` rewrites that column from Odoo on every
 * run, so any answer the owner gave there would be overwritten at whatever hour the scheduler
 * next ran, silently.
 *
 * §15 says it in so many words: "Require user confirmation of detected business types." Detection
 * suggests, in `ActivityDetector`, from what the mirror actually holds; the owner confirms; and
 * nothing in the sync path writes to either of these tables. `BusinessProfileTest` syncs,
 * changes a profile, syncs again and checks that the profile stood.
 *
 * ## What a profile may do
 *
 * Narrow what is offered, and nothing else. §15: "The profile changes presentation and feature
 * availability. It must not change accounting facts." The figures are computed by the same
 * engine from the same mirror whatever is enabled here; what changes is which of them the
 * interface puts in front of the owner, which parts of the navigation it shows, and what it calls
 * things. A company with no rows in this table is in exactly the state every install was in
 * before it existed: everything shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_business_activities', function (Blueprint $table): void {
            $table->id();

            // Cascades with the company, like the rest of the owner's own per-company work. It
            // is listed in `ConnectionRetention::LOCAL_CONFIGURATION_TABLES` so that removing a
            // connection reports it as something the owner would miss, rather than as a mirror
            // row nobody will notice.
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            // One of `ActivityRegistry::keys()`. Validated at the endpoint against that registry
            // rather than by a database check, so adding an activity is a code change in one
            // place instead of a migration.
            $table->string('activity', 32);

            $table->foreignId('enabled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'activity']);
        });

        Schema::table('companies', function (Blueprint $table): void {
            // §15's "Require user confirmation of detected business types". Null means the
            // profile has never been confirmed by a person, whatever rows exist above — which is
            // what the Integration Center and the wizard read to know whether to ask.
            $table->timestamp('profile_confirmed_at')->nullable()->after('deselected_at');
            $table->foreignId('profile_confirmed_by')->nullable()->after('profile_confirmed_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('profile_confirmed_by');
            $table->dropColumn('profile_confirmed_at');
        });

        Schema::dropIfExists('company_business_activities');
    }
};
