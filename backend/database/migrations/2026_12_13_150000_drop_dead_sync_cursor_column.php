<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drop sync_checkpoints.cursor_odoo_id, which has never been read.
 *
 * The column was added for a composite cursor — advancing through a model by
 * (write_date, odoo_id) so that a page boundary falling inside a group of records sharing a
 * write_date could be resumed exactly. The sync engine cannot resume that way, and the reason
 * is in the wire format: Odoo serialises write_date to the second while it sorts on the
 * microsecond behind it, so no comparison against the pair (write_date, id) names a position
 * inside one second. SyncRunner::after() resumes by naming the boundary second and excluding
 * the ids of it already read, which needs the second — sync_checkpoints.cursor_write_date —
 * and a list, not a single id.
 *
 * So the column was written once at creation, always as 0, and read nowhere. A column that
 * records nothing invites somebody to trust it later, which is the more expensive mistake.
 *
 * (This docblock said until the pre-V4 review that the engine 'pages by offset inside a
 * write_date window'. That was true of every model when it was written; it is now true only
 * of a model whose capability set has no write_date at all — SyncRunner.php:244. See
 * docs/ODOO_INTEGRATION.md §5.)
 *
 * Nothing is lost: there is no value in it to lose. The down() recreates it with the same
 * default, so the previous schema is reachable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_checkpoints', function (Blueprint $table): void {
            $table->dropColumn('cursor_odoo_id');
        });
    }

    public function down(): void
    {
        Schema::table('sync_checkpoints', function (Blueprint $table): void {
            $table->unsignedBigInteger('cursor_odoo_id')->default(0);
        });
    }
};
