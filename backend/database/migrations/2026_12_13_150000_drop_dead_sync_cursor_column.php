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
 * write_date could be resumed exactly. The sync engine does not work that way: it pages by
 * offset inside a write_date window, and (write_date, id) is the sort order that makes those
 * offsets stable, not a cursor that is stored and resumed from.
 *
 * So the column was written once at creation, always as 0, and read nowhere. A column that
 * records nothing invites somebody to trust it later, which is the more expensive mistake.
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
