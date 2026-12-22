<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Two plain sentences about a changed official text, written by a model for whoever has to
         * read the change. Kept apart from the reading itself, which is a person's: nothing here can
         * be taken for a decision, and the row says which model wrote it and what was paid for it.
         */
        Schema::create('legal_change_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_change_id')->unique()->constrained('legal_source_changes')->cascadeOnDelete();
            $table->text('words');
            $table->text('words_ar');
            $table->string('model', 191);
            $table->foreignId('ai_spend_id')->nullable()->constrained('ai_spend')->nullOnDelete();
            $table->timestampTz('written_at');
            $table->timestamps();

            $table->index('ai_spend_id');
        });

        DB::statement("alter table legal_change_suggestions add constraint legal_change_suggestions_say_something
            check (btrim(words) <> '' and btrim(words_ar) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_change_suggestions');
    }
};
