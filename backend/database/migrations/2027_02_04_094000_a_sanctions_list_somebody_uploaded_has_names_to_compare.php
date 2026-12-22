<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The names on a sanctions list, as somebody uploaded it.
 *
 * A list version used to be a date and a digest, which is enough to cite and nothing to compare
 * with. One row per name the list gives, aliases included, because a comparison is with a name.
 *
 * Public knowledge and no company's: there is no owner column. There is also deliberately no column
 * for nationality, religion, birth date or anything else a list may carry about a person. This
 * platform does not match on them, so it does not keep them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanctions_list_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sanctions_list_version_id')->constrained('sanctions_list_versions')->cascadeOnDelete();
            $table->string('entry_reference', 160);
            $table->string('entry_kind', 16)->default('unstated');
            $table->string('name', 255);
            $table->string('compared_name', 255);
            $table->boolean('is_alias')->default(false);
            $table->timestamps();

            $table->unique(['sanctions_list_version_id', 'entry_reference', 'compared_name'], 'sanctions_list_entries_once');
        });

        DB::statement("ALTER TABLE sanctions_list_entries ADD CONSTRAINT sanctions_list_entries_is_named CHECK (btrim(name) <> '' AND btrim(compared_name) <> '' AND btrim(entry_reference) <> '')");
        DB::statement("ALTER TABLE sanctions_list_entries ADD CONSTRAINT sanctions_list_entries_kind_known CHECK (entry_kind IN ('person', 'organisation', 'vessel', 'unstated'))");
        DB::statement('CREATE INDEX sanctions_list_entries_by_likeness ON sanctions_list_entries USING gin (compared_name gin_trgm_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sanctions_list_entries');
    }
};
