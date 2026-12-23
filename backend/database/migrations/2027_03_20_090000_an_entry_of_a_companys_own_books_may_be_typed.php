<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Three ways into a company's own books: a file, an entry somebody typed, and somebody's word that
 * nothing was booked in some months.
 *
 * A typed entry counts from the moment it is typed and is never edited or taken back: a second entry
 * reverses it. A month nobody said anything about stays unknown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_accounting_imports', function (Blueprint $table): void {
            $table->string('kind', 16)->default('file');
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->string('file_name', 255)->nullable()->change();
            $table->char('file_sha256', 64)->nullable()->change();
        });

        Schema::table('legal_accounting_entries', function (Blueprint $table): void {
            // A small ledger has names for its accounts and often no codes.
            $table->string('account_code', 64)->nullable()->change();
        });

        foreach ([
            'legal_accounting_imports_kind_known' => "kind IN ('file', 'typed', 'nothing_booked')",
            'legal_accounting_imports_file_is_named' => "kind <> 'file' OR (file_name IS NOT NULL AND file_sha256 IS NOT NULL)",
            'legal_accounting_imports_typed_stays' => "kind <> 'typed' OR state = 'accepted'",
            'legal_accounting_imports_quiet_names_its_months' => "kind <> 'nothing_booked' OR (covers_from IS NOT NULL AND covers_to IS NOT NULL AND covers_from <= covers_to AND rows_new = 0)",
            'legal_accounting_imports_reversal_says_why' => "(reverses_id IS NULL AND reversal_reason IS NULL) OR (reverses_id IS NOT NULL AND kind = 'typed' AND btrim(COALESCE(reversal_reason, '')) <> '')",
            'legal_accounting_imports_typed_rests_on_something' => "kind = 'file' OR evidence_document_id IS NOT NULL OR btrim(COALESCE(source_note, '')) <> '' OR reverses_id IS NOT NULL",
        ] as $name => $holds) {
            DB::statement("ALTER TABLE legal_accounting_imports ADD CONSTRAINT {$name} CHECK ({$holds})");
        }

        DB::statement("ALTER TABLE legal_accounting_entries ADD CONSTRAINT legal_accounting_entries_names_its_account CHECK (account_code IS NOT NULL OR btrim(COALESCE(account_name, '')) <> '')");
        DB::statement('ALTER TABLE legal_accounting_imports ADD CONSTRAINT legal_accounting_imports_reverses_foreign FOREIGN KEY (reverses_id, legal_entity_id) REFERENCES legal_accounting_imports (id, legal_entity_id) ON DELETE RESTRICT');
        DB::statement('CREATE UNIQUE INDEX legal_accounting_imports_reversed_once ON legal_accounting_imports (reverses_id) WHERE reverses_id IS NOT NULL');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION legal_accounting_entries_stay_as_booked() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' OR EXISTS (
                    SELECT 1 FROM legal_accounting_imports i
                    WHERE i.id = OLD.legal_accounting_import_id AND i.state IN ('accepted', 'withdrawn')
                ) THEN
                    RAISE EXCEPTION 'a line of a company''s books stays as it was booked; a mistake is reversed by a second entry'
                        USING ERRCODE = 'restrict_violation';
                END IF;

                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_accounting_entries_stay_as_booked
                BEFORE UPDATE OR DELETE ON legal_accounting_entries
                FOR EACH ROW EXECUTE FUNCTION legal_accounting_entries_stay_as_booked();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS legal_accounting_entries_stay_as_booked ON legal_accounting_entries;');
        DB::unprepared('DROP FUNCTION IF EXISTS legal_accounting_entries_stay_as_booked();');
        DB::statement('DROP INDEX IF EXISTS legal_accounting_imports_reversed_once');
        DB::statement('ALTER TABLE legal_accounting_imports DROP CONSTRAINT IF EXISTS legal_accounting_imports_reverses_foreign');
        DB::statement('ALTER TABLE legal_accounting_entries DROP CONSTRAINT IF EXISTS legal_accounting_entries_names_its_account');

        foreach (['kind_known', 'file_is_named', 'typed_stays', 'quiet_names_its_months', 'reversal_says_why', 'typed_rests_on_something'] as $name) {
            DB::statement("ALTER TABLE legal_accounting_imports DROP CONSTRAINT IF EXISTS legal_accounting_imports_{$name}");
        }

        DB::statement("DELETE FROM legal_accounting_imports WHERE kind <> 'file'");
        DB::statement('UPDATE legal_accounting_entries SET account_code = left(account_name, 64) WHERE account_code IS NULL');

        Schema::table('legal_accounting_entries', function (Blueprint $table): void {
            $table->string('account_code', 64)->nullable(false)->change();
        });
        Schema::table('legal_accounting_imports', function (Blueprint $table): void {
            $table->string('file_name', 255)->nullable(false)->change();
            $table->char('file_sha256', 64)->nullable(false)->change();
            $table->dropColumn(['kind', 'reverses_id', 'reversal_reason']);
        });
    }
};
