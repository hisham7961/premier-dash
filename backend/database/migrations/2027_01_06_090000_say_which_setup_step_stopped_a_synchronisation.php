<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a synchronisation did not start, on the run that did not start.
 *
 * A run that fails because a dataset failed has thirty sync jobs behind it, each with its own
 * error, its own stage and its own sanitised message. A run that never began has none of that: it
 * has a status of `failed`, no steps, and nothing anywhere saying that the server address had not
 * been approved. The owner's report of this is one sentence long — *"No actionable error
 * explanation visible to the owner"* — and that is the shape of it.
 *
 * So the run carries the step that stopped it and the reason that step gave. Two columns and not a
 * message: the step is a key from `OdooSetupGuide`, which the clients already render in both
 * languages with the action that advances it, and the reason is one of that guide's own reason
 * keys, which `lang/{en,ar}/odoo.php` already translates. A sentence stored here would be a third
 * copy of words that exist twice, in whichever language the worker happened to be running in.
 *
 * Null on every run that actually ran, which is the common case and is what `nullable` says.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_runs', function (Blueprint $table): void {
            $table->string('blocked_by_step', 48)->nullable()->after('steps_failed');
            $table->string('blocked_reason', 96)->nullable()->after('blocked_by_step');
        });
    }

    public function down(): void
    {
        Schema::table('sync_runs', function (Blueprint $table): void {
            $table->dropColumn(['blocked_by_step', 'blocked_reason']);
        });
    }
};
