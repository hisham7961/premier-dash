<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every page says from when to when a source tells of parcels. A carrier has hundreds of thousands of them a month. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fabric_parcels', static fn (Blueprint $table) => $table->index(['connect_source_id', 'on_day']));
    }

    public function down(): void
    {
        Schema::table('fabric_parcels', static fn (Blueprint $table) => $table->dropIndex(['connect_source_id', 'on_day']));
    }
};
