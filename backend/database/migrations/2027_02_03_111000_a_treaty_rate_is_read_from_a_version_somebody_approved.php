<?php

declare(strict_types=1);

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tax treaties, as dated versions of an official text.
 *
 * Public knowledge and nobody's business record, like a country pack. The countries a treaty binds
 * are rows of their own rather than two columns: a convention may bind more than two, and each row
 * is counted where the register of countries counts everything else that depends on one.
 *
 * A rate is read only from a version that is in force, and only an approval puts one there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_treaties', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('title', 240);
            $table->string('title_ar', 240);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tax_treaty_parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tax_treaty_id')->constrained('tax_treaties')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['tax_treaty_id', 'jurisdiction_id'], 'tax_treaty_parties_once');
            $table->index('jurisdiction_id');
        });

        Schema::create('tax_treaty_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tax_treaty_id')->constrained('tax_treaties')->restrictOnDelete();
            $table->string('version_label', 64);

            /** The official text it was read from. Nothing leaves draft without one. */
            $table->foreignId('legal_source_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('state', 16)->default(CrossBorderVocabulary::TREATY_DRAFT);

            /** How the country of residence relieves tax already paid abroad, and where it says so. */
            $table->string('relief_method', 16)->nullable();
            $table->string('relief_article', 64)->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('drafted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('activated_at')->nullable();
            $table->timestamps();

            $table->unique(['tax_treaty_id', 'version_label'], 'tax_treaty_versions_label_once');
            $table->index(['tax_treaty_id', 'state', 'effective_from'], 'tax_treaty_versions_in_force');
            $table->index('legal_source_version_id');
        });

        $this->known('tax_treaty_versions', 'state', CrossBorderVocabulary::TREATY_STATES);
        $this->known('tax_treaty_versions', 'relief_method', CrossBorderVocabulary::RELIEF_METHODS, true);
        $this->check('tax_treaty_versions', 'tax_treaty_versions_period_ordered', 'effective_to IS NULL OR effective_to >= effective_from');
        $this->check('tax_treaty_versions', 'tax_treaty_versions_cite_a_text', "state = 'draft' OR state = 'withdrawn' OR legal_source_version_id IS NOT NULL");
        $this->check('tax_treaty_versions', 'tax_treaty_versions_in_force_was_approved', <<<'SQL'
            state NOT IN ('active', 'superseded') OR (approval_id IS NOT NULL AND activated_at IS NOT NULL)
        SQL);
        $this->check('tax_treaty_versions', 'tax_treaty_versions_relief_names_its_article', '(relief_method IS NULL) = (relief_article IS NULL)');

        Schema::create('tax_treaty_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tax_treaty_version_id')->constrained('tax_treaty_versions')->cascadeOnDelete();
            $table->string('payment_kind', 24);
            $table->string('article', 64);
            $table->decimal('rate_percent', 9, 4);

            // What has to be true of whoever receives it. Empty means the article asks nothing.
            $table->decimal('minimum_shareholding_percent', 9, 4)->nullable();
            $table->boolean('requires_beneficial_owner')->default(false);
            $table->string('condition_note', 240)->nullable();
            $table->timestamps();

            $table->index(['tax_treaty_version_id', 'payment_kind'], 'tax_treaty_rates_by_payment');
        });

        $this->known('tax_treaty_rates', 'payment_kind', CrossBorderVocabulary::PAYMENT_KINDS);
        $this->check('tax_treaty_rates', 'tax_treaty_rates_are_percentages', <<<'SQL'
            rate_percent BETWEEN 0 AND 100
            AND (minimum_shareholding_percent IS NULL OR minimum_shareholding_percent BETWEEN 0 AND 100)
        SQL);

        // Rates of a version that is in force are what an approval was given on.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_an_approved_treaty_rate_is_kept() RETURNS trigger AS $$
            DECLARE
                version_state text;
            BEGIN
                SELECT state INTO version_state FROM tax_treaty_versions
                    WHERE id = COALESCE(NEW.tax_treaty_version_id, OLD.tax_treaty_version_id);

                IF version_state IS NOT NULL AND version_state <> 'draft' THEN
                    RAISE EXCEPTION 'the rates of a treaty version are settled once it leaves draft';
                END IF;

                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER tax_treaty_rates_are_kept
            BEFORE INSERT OR UPDATE OR DELETE ON tax_treaty_rates
            FOR EACH ROW EXECUTE FUNCTION premier_an_approved_treaty_rate_is_kept()
        SQL);

        Schema::table('cross_border_determinations', function (Blueprint $table): void {
            $table->foreign('treaty_version_id')->references('id')->on('tax_treaty_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cross_border_determinations', function (Blueprint $table): void {
            $table->dropForeign(['treaty_version_id']);
        });

        foreach (['tax_treaty_rates', 'tax_treaty_versions', 'tax_treaty_parties', 'tax_treaties'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('DROP FUNCTION IF EXISTS premier_an_approved_treaty_rate_is_kept()');
    }

    /** @param  list<string>  $values */
    private function known(string $table, string $column, array $values, bool $orNothing = false): void
    {
        $quoted = implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));

        $this->check($table, "{$table}_{$column}_known", ($orNothing ? "{$column} IS NULL OR " : '')."{$column} IN ({$quoted})");
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            $table,
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
