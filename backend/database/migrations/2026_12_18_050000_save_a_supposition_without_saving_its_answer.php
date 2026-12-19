<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V3 §36: a supposition somebody wants to put again.
 *
 * What is stored is the question and never the answer: a set of levers, a period and a reporting
 * currency. No figure from the simulation is kept, and that is the whole of the isolation argument
 * — a row that held last month's simulated profit would be a financial figure with no permission
 * attached to it, readable by whoever could read the row. Instead the engine re-runs against the
 * reader who asked, through the same guards as the finance screen, so a shared scenario shares the
 * supposition and never the money behind it.
 *
 * For the same reason the row holds **no company list**. A saved scope would either be a grant,
 * which it must not be, or decoration that the replay re-resolves anyway. The companies are the
 * reader's own at the moment they run it.
 *
 * `definition_version` is the shape of the stored configuration, not a revision count. It exists so
 * that a later change to the lever vocabulary can migrate old rows rather than misread them: a
 * scenario naming a lever this platform has stopped modelling is reported as unrunnable, with the
 * lever named, rather than quietly run with that assumption dropped.
 *
 * `shared` means other readers may run it, not that they may see what it produced for its author.
 *
 * Local only: no `odoo_connection_id`, no `odoo_id`, no `synced_at`. Nothing here is mirrored from
 * Odoo and nothing here is ever written to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('what_if_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->string('description', 500)->nullable();

            $table->jsonb('definition');
            $table->unsignedSmallInteger('definition_version')->default(1);

            $table->boolean('shared')->default(false);
            $table->timestamp('last_run_at')->nullable();

            $table->timestamps();

            // One reader cannot hold two scenarios under the same name, so saving again under a
            // name they have used overwrites it rather than accumulating a second copy.
            $table->unique(['user_id', 'name']);
            $table->index(['shared']);
            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('what_if_scenarios');
    }
};
