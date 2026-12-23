<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An entry that says what goods are worth names the delivery they went with, and what two companies of a
 * group hold with each other is told apart from it by that number. The deliveries of a company had no
 * way in by number but the index of the search, which reads many names that look alike.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', static fn (Blueprint $table) => $table->index(
            ['odoo_connection_id', 'company_id', 'name'], 'shipments_connection_company_name_index',
        ));
    }

    public function down(): void
    {
        Schema::table('shipments', static fn (Blueprint $table) => $table->dropIndex('shipments_connection_company_name_index'));
    }
};
