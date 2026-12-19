<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V3 §30 monitors *source schema changes*, and nothing here could see one.
 *
 * `odoo_capabilities` holds the shape of each model as the last probe found it, and overwrites it
 * at every probe. So an Odoo upgrade that renames a field, or a module that adds one, left no trace:
 * the row simply started describing a different database, and a figure that stopped being available
 * did so with no record of when or why.
 *
 * Three columns, and all three exist so the *change* can be reported rather than only the current
 * state:
 *
 * - `fields_signature` — a digest of the field names the probe found, so the next probe can tell
 *   whether the shape moved without storing every field twice.
 * - `shape_changed_at` — when it last moved. Null on a model whose shape has been the same since it
 *   was first probed, which is most of them.
 * - `shape_change` — what moved: the field names that appeared and disappeared. Kept small on
 *   purpose; it is evidence for a finding, not a second copy of the field map.
 *
 * Nothing is backfilled. A model probed before this migration has no signature, and the first probe
 * after it records one **without** reporting a change — a shape that has never been compared has not
 * been seen to change, and claiming otherwise would report an upgrade on every connection the day
 * this shipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_capabilities', function (Blueprint $table): void {
            $table->string('fields_signature', 64)->nullable()->after('missing_fields');
            $table->timestampTz('shape_changed_at')->nullable()->after('fields_signature');
            $table->jsonb('shape_change')->nullable()->after('shape_changed_at');
        });
    }

    public function down(): void
    {
        Schema::table('odoo_capabilities', function (Blueprint $table): void {
            $table->dropColumn(['fields_signature', 'shape_changed_at', 'shape_change']);
        });
    }
};
