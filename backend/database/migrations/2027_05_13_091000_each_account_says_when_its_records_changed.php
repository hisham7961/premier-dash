<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A number for each Odoo account that is another one as soon as a record of it changed, and when that was.
 *
 * It stands in the database and not in the cache: whoever asks which accounts changed since their last turn
 * must hear the truth after the cache was emptied too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', static function (Blueprint $table): void {
            $table->bigInteger('figures_version')->default(0);
            $table->timestampTz('figures_changed_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('odoo_connections', static function (Blueprint $table): void {
            $table->dropColumn(['figures_version', 'figures_changed_at']);
        });
    }
};
