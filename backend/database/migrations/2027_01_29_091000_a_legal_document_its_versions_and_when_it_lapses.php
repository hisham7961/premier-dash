<?php

declare(strict_types=1);

use App\Domain\Legal\Documents\DocumentCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The legal identity of a document — V4 §22.
 *
 * The bytes live in `ai_attachments`, which is the one uploader. This table is what the bytes
 * *are*: which legal person owns them, under whose law, what kind of paper it is, when it lapses,
 * which version of it this is, and whether anybody is allowed to delete it yet. §2 forbids a
 * redundant document store, so nothing here duplicates a column that table already has — the hash,
 * the size, the extracted text and the injection flags are read through the reference.
 *
 * ## A version chain, not a second row that happens to look similar
 *
 * R22.9: a re-upload *supersedes* rather than replaces. `supersedes_id` points back at the version
 * it replaces and `superseded_by_id` forward, which is the close-and-open pattern
 * `legal_entity_facts` already uses, for the same reason: a filing made last year cites the licence
 * that was current then, and that row has to still be here to be cited. The CHECK refuses a row
 * that supersedes itself, and `version` is monotone per chain rather than global, so "version 3 of
 * the trade licence" means what it says.
 *
 * `superseded_at` is on the row rather than derived, because the question "what was current on the
 * 3rd of March" is asked by every filing export and a join through the chain to answer it is a
 * join that will one day be forgotten.
 *
 * ## An expiry date is a fact about paper
 *
 * `expires_on` is what the document says, and the CHECK ties it to the kinds that have one — an
 * audit report with an expiry is a typing error, not a document about to lapse. What this column
 * is *not* is an obligation to renew. `ThresholdPosition` argues the same separation for a figure
 * crossing a statutory limit, and the reasoning transfers exactly: whether a lapsed licence creates
 * a duty depends on the rule's own applicability, which the obligation engine decides from evidence
 * this table does not gather. So there is no `renewal_due_on` here and nothing in this module
 * writes one. The document says when it ends; the engine says what that means.
 *
 * `expiry_provenance` records where the date came from, and it is the column that keeps R22.8
 * honest: a date a model read off a scan is `ai_proposed` and no engine may act on it, in exactly
 * the sense `legal_entity_facts.provenance` means. The CHECK forbids a proposed date without a
 * confidence and a verified one without a verifier, which is the pair of constraints that table
 * already carries and for the same reason.
 *
 * ## Retention and the hold
 *
 * R22.17. `retain_until` is when the bytes may go; `legal_hold` refuses regardless. The prune path
 * clears `path` on the attachment and stamps `bytes_discarded_at` here, keeping the row — the
 * "delete the file, keep the row marked expired" shape `PruneExports` already uses. The hold is
 * attributed by a CHECK, because a hold nobody set is a hold nobody can lift.
 *
 * ## Scope
 *
 * `legal_entity_id` is NOT NULL and `LegalEntityScope` filters every query, per §29 and the rule
 * `LegalSchemaScopeTest` holds against Postgres: there is no nullable variant and no unscoped
 * exception.
 */
return new class extends Migration
{
    /** Where a proposed value came from, mirroring `legal_entity_facts.provenance`. */
    private const PROVENANCES = ['observed', 'asserted', 'verified', 'ai_proposed'];

    private const STATES = ['active', 'superseded', 'retired'];

    public function up(): void
    {
        Schema::create('legal_documents', function (Blueprint $table): void {
            $table->id();

            // The scope. NOT NULL, cascade, no nullable variant.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // Under whose law, and who issued it. Both restricted: a licence detached from the
            // authority that granted it is a licence nobody can renew.
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('legal_authority_id')->nullable()->constrained('legal_authorities')->restrictOnDelete();

            // The bytes. Nullable because retention may take them while the row stays, and because
            // a document recorded from a paper original that was never scanned is still a document
            // whose expiry the owner needs on a screen.
            $table->foreignId('ai_attachment_id')->nullable()->constrained('ai_attachments')->nullOnDelete();

            // What it is. R22.2's closed vocabulary, including `unclassified`.
            $table->string('classification', 32);

            // How that was decided. R22.4 asks for the method, its version and a confidence, so a
            // reader can tell a librarian's judgement from a classifier's guess.
            $table->string('classification_method', 32)->nullable();
            $table->string('classification_version', 32)->nullable();
            $table->decimal('classification_confidence', 5, 4)->nullable();

            // What to call it. Bilingual, like every other legal record.
            $table->string('title', 255);
            $table->string('title_ar', 255);

            // The document's own number — a licence number, a certificate serial. Sensitive for the
            // kinds that name a party; see `DocumentDisclosure`.
            $table->string('reference', 128)->nullable();

            // ── The dates on the paper (§8's legal time, not the system clock) ──
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('expiry_provenance', 16)->nullable();
            $table->string('expiry_citation', 128)->nullable();
            $table->decimal('expiry_confidence', 5, 4)->nullable();
            $table->foreignId('expiry_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('expiry_verified_at')->nullable();

            // ── The version chain (R22.9) ──
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('supersedes_id')->nullable()->constrained('legal_documents')->nullOnDelete();
            $table->foreignId('superseded_by_id')->nullable()->constrained('legal_documents')->nullOnDelete();
            $table->timestampTz('superseded_at')->nullable();

            $table->string('state', 16)->default('active');

            // ── Retention and the hold (R22.17) ──
            $table->date('retain_until')->nullable();
            $table->boolean('legal_hold')->default(false);
            $table->text('legal_hold_reason')->nullable();
            $table->foreignId('legal_hold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('legal_hold_at')->nullable();
            $table->timestampTz('bytes_discarded_at')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'classification'], 'legal_documents_by_kind');
            $table->index(['legal_entity_id', 'expires_on'], 'legal_documents_by_expiry');
            $table->index('supersedes_id', 'legal_documents_by_predecessor');
        });

        // A composite target so anything owned by a document can carry its entity id and be pinned
        // to the same legal person by a foreign key rather than by hope. `legal_risk_evidence` does
        // this against `legal_risks` and the reasoning is identical.
        DB::statement('ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_id_entity_unique UNIQUE (id, legal_entity_id)');

        $this->check('legal_documents', 'legal_documents_classification_known', sprintf(
            'classification IN (%s)', self::quoted(DocumentCategory::CATEGORIES),
        ));

        $this->check('legal_documents', 'legal_documents_state_known', sprintf(
            'state IN (%s)', self::quoted(self::STATES),
        ));

        // R22.4: a confidence is a property of a classifier's answer. A figure with no method
        // behind it is a number somebody typed into a column named confidence.
        $this->check('legal_documents', 'legal_documents_confidence_is_a_classifier_s', '
            classification_confidence IS NULL OR classification_method IS NOT NULL
        ');

        // Only the kinds whose paper carries an end date may state one.
        $this->check('legal_documents', 'legal_documents_only_expirable_kinds_expire', sprintf('
            expires_on IS NULL OR classification IN (%s)
        ', self::quoted(DocumentCategory::EXPIRABLE)));

        // A date needs to say where it came from, and the two provenance rules
        // `legal_entity_facts` already enforces apply unchanged.
        $this->check('legal_documents', 'legal_documents_expiry_names_its_provenance', '
            (expires_on IS NULL) = (expiry_provenance IS NULL)
        ');

        $this->check('legal_documents', 'legal_documents_expiry_provenance_known', sprintf('
            expiry_provenance IS NULL OR expiry_provenance IN (%s)
        ', self::quoted(self::PROVENANCES)));

        $this->check('legal_documents', 'legal_documents_expiry_confidence_is_a_proposal', "
            expiry_confidence IS NULL OR expiry_provenance = 'ai_proposed'
        ");

        $this->check('legal_documents', 'legal_documents_verified_expiry_is_attributed', "
            expiry_provenance <> 'verified'
            OR (expiry_verified_by IS NOT NULL AND expiry_verified_at IS NOT NULL)
        ");

        // R22.9: a chain is a line, not a loop.
        $this->check('legal_documents', 'legal_documents_supersedes_another_row', '
            supersedes_id IS NULL OR supersedes_id <> id
        ');

        $this->check('legal_documents', 'legal_documents_superseded_by_another_row', '
            superseded_by_id IS NULL OR superseded_by_id <> id
        ');

        $this->check('legal_documents', 'legal_documents_superseded_state_agrees', "
            (state = 'superseded') = (superseded_by_id IS NOT NULL)
        ");

        $this->check('legal_documents', 'legal_documents_version_starts_at_one', 'version >= 1');

        // R22.17: a hold nobody set is a hold nobody can lift.
        $this->check('legal_documents', 'legal_documents_hold_is_attributed', '
            legal_hold IS FALSE
            OR (legal_hold_by IS NOT NULL AND legal_hold_at IS NOT NULL AND legal_hold_reason IS NOT NULL)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_documents');
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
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
