<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The words of a paper that an entry of a register was read from, and where in the paper they are.
 *
 * A form takes four thousand letters and a passage out of a reading runs to six hundred, while the
 * column held two hundred and fifty-five. The place is kept beside the words, because the words go
 * when the paper's own retention ends and the place is what is then left to say.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE compliance_records ALTER COLUMN citation TYPE text');

        Schema::table('compliance_records', function (Blueprint $table): void {
            $table->unsignedInteger('cited_page')->nullable();
            $table->unsignedInteger('cited_line')->nullable();
            $table->string('cited_section', 64)->nullable();
        });

        // What a machine read from a document says how sure it was, and where it read it: by the
        // words while the paper is kept, and by their place for good.
        DB::statement('ALTER TABLE compliance_records DROP CONSTRAINT compliance_records_an_extract_cites_its_passage');
        DB::statement("ALTER TABLE compliance_records ADD CONSTRAINT compliance_records_an_extract_cites_its_passage CHECK (
            provenance <> 'extracted'
            OR (confidence IS NOT NULL AND (btrim(coalesce(citation, '')) <> '' OR cited_line IS NOT NULL))
        )");
        DB::statement('ALTER TABLE compliance_records ADD CONSTRAINT compliance_records_a_place_names_its_line CHECK (
            cited_line IS NOT NULL OR (cited_page IS NULL AND cited_section IS NULL)
        )');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE compliance_records DROP CONSTRAINT compliance_records_a_place_names_its_line');
        DB::statement('ALTER TABLE compliance_records DROP CONSTRAINT compliance_records_an_extract_cites_its_passage');
        DB::statement("UPDATE compliance_records SET citation = 'line ' || cited_line WHERE provenance = 'extracted' AND btrim(coalesce(citation, '')) = ''");
        DB::statement("ALTER TABLE compliance_records ADD CONSTRAINT compliance_records_an_extract_cites_its_passage CHECK (
            provenance <> 'extracted' OR (citation IS NOT NULL AND btrim(citation) <> '' AND confidence IS NOT NULL)
        )");

        Schema::table('compliance_records', function (Blueprint $table): void {
            $table->dropColumn(['cited_page', 'cited_line', 'cited_section']);
        });

        DB::statement('ALTER TABLE compliance_records ALTER COLUMN citation TYPE varchar(255) USING left(citation, 255)');
    }
};
