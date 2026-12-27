<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A carrier and a file may tell of the same parcel. The page of deliveries asks whether somebody else told of it later. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fabric_parcels', static fn (Blueprint $table) => $table->index(['legal_entity_id', 'key']));
    }

    public function down(): void
    {
        Schema::table('fabric_parcels', static fn (Blueprint $table) => $table->dropIndex(['legal_entity_id', 'key']));
    }
};
