<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A page of the strategic center and what it is narrowed to, under a name of somebody's own. It belongs to one
 * person and one company, because a brand or a market it names is one of that company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_saved_views', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('page', 120);
            $table->jsonb('view');
            $table->timestampsTz();

            $table->unique(['user_id', 'legal_entity_id', 'name']);
            $table->index('legal_entity_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_saved_views');
    }
};
