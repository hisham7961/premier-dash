<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A key of Odoo 17 or older has no end date, and one that an administrator of a later Odoo made may have none.
 *
 * Without a word for it such a key had to be given an invented day, on which its account stopped being read.
 * It is said, and not guessed from an empty day: that nobody recorded one is something else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->boolean('api_key_without_end')->default(false)->after('api_key_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->dropColumn('api_key_without_end');
        });
    }
};
