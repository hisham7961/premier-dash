<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A package made from a close: which stored figures, under which signature, and which file.
 *
 * The file itself is an export like any other. This row says what it was made from, so it can be told
 * later whether the period still says what the package says.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_closing_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('closing_period_id');

            $table->string('kind', 32);
            $table->string('language', 2);

            // The bytes, and the figures the bytes were written from. Neither may go while this row
            // points at it.
            $table->foreignId('report_export_id')->constrained('report_exports')->restrictOnDelete();
            $table->foreignId('calculation_artifact_id')->constrained('calculation_artifacts')->restrictOnDelete();

            // The state of the period it describes, and the signature it was made under if there was one.
            $table->char('source_fingerprint', 64);
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();

            // Over the tables alone, so two packages of the same figures can be seen to be the same.
            $table->char('content_digest', 64);

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique('report_export_id', 'legal_closing_packages_one_row_per_file');
            $table->index(['company_id', 'closing_period_id', 'id']);
        });

        // The composite key into the period, so a row cannot name another company's close.
        DB::statement(<<<'SQL'
            ALTER TABLE legal_closing_packages
            ADD CONSTRAINT legal_closing_packages_period_foreign
            FOREIGN KEY (closing_period_id, company_id)
            REFERENCES legal_closing_periods (id, company_id)
            ON DELETE CASCADE
        SQL);

        $this->check('legal_closing_packages_kind_is_known', "kind IN ('audit_package', 'annual_report')");
        $this->check('legal_closing_packages_language_is_known', "language IN ('en', 'ar')");
        $this->check('legal_closing_packages_fingerprint_is_lowercase_hex', "source_fingerprint ~ '^[0-9a-f]{64}$'");
        $this->check('legal_closing_packages_digest_is_lowercase_hex', "content_digest ~ '^[0-9a-f]{64}$'");
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_closing_packages');
    }

    private function check(string $name, string $expression): void
    {
        DB::statement("ALTER TABLE legal_closing_packages ADD CONSTRAINT {$name} CHECK ({$expression})");
    }
};
