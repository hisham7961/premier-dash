<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Who stopped the reading of what, why and until when, and who said that it goes on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_stops', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('scope', 8);
            $table->unsignedBigInteger('connect_account_id')->nullable();
            $table->string('provider', 64)->nullable();
            $table->string('why', 500);
            // Empty is until somebody says that it goes on.
            $table->timestampTz('until')->nullable();
            $table->timestampTz('stopped_at')->useCurrent();
            $table->foreignId('stopped_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('lifted_why', 500)->nullable();
            $table->timestampsTz();

            $table->foreign(['connect_account_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_accounts')->restrictOnDelete();
            $table->index(['connect_account_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('stopped_by');
            $table->index('lifted_by');
        });
        DB::statement("ALTER TABLE connect_stops
            ADD CONSTRAINT connect_stops_scope_known CHECK (scope IN ('company', 'account', 'provider')),
            ADD CONSTRAINT connect_stops_names_what CHECK ((scope = 'account') = (connect_account_id IS NOT NULL) AND (scope = 'provider') = (provider IS NOT NULL)),
            ADD CONSTRAINT connect_stops_lifted_by_somebody CHECK ((lifted_at IS NULL) = (lifted_by IS NULL))");
        DB::statement("CREATE UNIQUE INDEX connect_stops_once ON connect_stops (legal_entity_id, scope, coalesce(connect_account_id, 0), coalesce(provider, '')) WHERE lifted_at IS NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_stops');
    }
};
