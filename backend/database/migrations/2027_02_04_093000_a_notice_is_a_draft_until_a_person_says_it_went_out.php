<?php

declare(strict_types=1);

use App\Domain\Legal\Modules\Notices\NoticeVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The text of a breach notice, or of an answer to a person about their own data.
 *
 * Nothing in this table sends anything. A draft is approved as an exact text, a person then gives
 * it to whoever it is for by whatever means they have, and the row records that they did, when, and
 * what proves it. The database will not hold a "given" notice that names no approval and no person.
 *
 * Who it is for and what it says are encrypted, and leave when the record's own personal data does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_record_id');
            $table->string('purpose', 24);
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->restrictOnDelete();
            $table->string('language', 2);

            $table->text('recipient')->nullable();
            $table->text('body')->nullable();
            $table->timestampTz('erased_at')->nullable();

            // The approval of exactly this text. Whether it still is, is worked out each time.
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();

            // What a person did outside this platform, as they recorded it afterwards.
            $table->timestampTz('given_at')->nullable();
            $table->string('given_by_name', 160)->nullable();
            $table->string('given_how', 24)->nullable();
            $table->string('given_reference', 160)->nullable();
            $table->unsignedBigInteger('proof_document_id')->nullable();

            $table->timestampTz('withdrawn_at')->nullable();
            $table->string('withdrawn_because', 255)->nullable();

            $table->foreignId('drafted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'compliance_notices_id_entity_unique');
            $table->index(['compliance_record_id', 'purpose'], 'compliance_notices_by_record');
        });

        DB::statement('ALTER TABLE compliance_notices ADD CONSTRAINT compliance_notices_record_foreign '
            .'FOREIGN KEY (compliance_record_id, legal_entity_id) REFERENCES compliance_records (id, legal_entity_id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE compliance_notices ADD CONSTRAINT compliance_notices_proof_foreign '
            .'FOREIGN KEY (proof_document_id, legal_entity_id) REFERENCES legal_documents (id, legal_entity_id)');

        $this->check('compliance_notices_purpose_known', 'purpose IN ('.self::quoted(NoticeVocabulary::PURPOSES).')');
        $this->check('compliance_notices_means_known', 'given_how IS NULL OR given_how IN ('.self::quoted(NoticeVocabulary::MEANS).')');
        $this->check('compliance_notices_language_known', "language IN ('ar', 'en')");
        $this->check('compliance_notices_has_a_text', 'erased_at IS NOT NULL OR (body IS NOT NULL AND recipient IS NOT NULL)');
        $this->check('compliance_notices_erased_means_gone', 'erased_at IS NULL OR (body IS NULL AND recipient IS NULL)');

        // Given out only as an approved text, by somebody named, by some stated means.
        $this->check('compliance_notices_given_is_accounted_for', '
            (given_at IS NULL AND given_by_name IS NULL AND given_how IS NULL AND given_reference IS NULL AND proof_document_id IS NULL)
            OR (given_at IS NOT NULL AND approval_id IS NOT NULL AND given_by_name IS NOT NULL AND given_how IS NOT NULL)
        ');
        $this->check('compliance_notices_withdrawn_says_why', '(withdrawn_at IS NULL) = (withdrawn_because IS NULL)');
        $this->check('compliance_notices_given_is_not_withdrawn', 'given_at IS NULL OR withdrawn_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_notices');
    }

    private function check(string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE compliance_notices ADD CONSTRAINT %s CHECK (%s)', $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression)));
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values));
    }
};
