<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Models\AiAttachment;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * The register's refusals: the version chain, the hold, and the hash it re-reads.
 *
 * Each case is one way the filing cabinet could lie — a superseded version that silently replaced
 * its predecessor, a held document that a prune deleted anyway, bytes that were swapped under a row
 * that still vouches for them.
 */
final class LegalDocumentRegisterTest extends TestCase
{
    use RefreshDatabase;

    private ?LegalEntity $entityRow = null;

    private ?LegalEntity $otherEntityRow = null;

    private ?User $writerRow = null;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    #[Test]
    public function a_second_upload_supersedes_the_first_and_the_first_is_still_readable(): void
    {
        /*
         * R22.9's whole point. A filing made in March cites the licence that was current in March,
         * and that row has to still be here to be cited — so the predecessor is closed, not
         * replaced. The test reads it back through the chain after the supersession, which is the
         * assertion a soft-delete implementation would fail.
         */
        [$first] = $this->register()->record($this->licence(), $this->writer(), $this->attachment('licence-2026.pdf'));

        self::assertInstanceOf(LegalDocument::class, $first);
        self::assertSame(1, (int) $first->version);

        [$second, $problems] = $this->register()->record(
            $this->licence(['supersedes_id' => (int) $first->id, 'expires_on' => '2028-03-01']),
            $this->writer(),
            $this->attachment('licence-2027.pdf'),
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalDocument::class, $second);
        self::assertSame(2, (int) $second->version);
        self::assertSame((int) $first->id, (int) $second->supersedes_id);

        $first->refresh();

        self::assertSame(LegalDocument::SUPERSEDED, (string) $first->state);
        self::assertSame((int) $second->id, (int) $first->superseded_by_id);
        self::assertNotNull($first->superseded_at);
        self::assertNotNull($first->attachment, 'version 1 still has its original');
        self::assertNotSame((string) $first->ai_attachment_id, (string) $second->ai_attachment_id);
    }

    #[Test]
    public function a_chain_cannot_fork(): void
    {
        // Superseding an already-superseded version would give "which one was current in March"
        // two answers, which is a filing cabinet that cannot be audited.
        [$first] = $this->register()->record($this->licence(), $this->writer());
        [$second] = $this->register()->record($this->licence(['supersedes_id' => (int) $first->id]), $this->writer());

        self::assertInstanceOf(LegalDocument::class, $second);

        [$third, $problems] = $this->register()->record(
            $this->licence(['supersedes_id' => (int) $first->id]),
            $this->writer(),
        );

        self::assertNull($third);
        self::assertSame(['already_superseded'], $problems);
    }

    #[Test]
    public function a_predecessor_belonging_to_another_legal_person_is_not_a_predecessor(): void
    {
        /*
         * The isolation case. Without the entity comparison in the register a writer holding both
         * entities could chain one company's licence onto another's, and the two would then appear
         * in each other's version history — a cross-entity disclosure through a column nobody reads
         * as a scope.
         */
        $theirs = $this->document($this->otherEntity());

        [$document, $problems] = $this->register()->record(
            $this->licence(['supersedes_id' => (int) $theirs->id]),
            $this->writer(),
        );

        self::assertNull($document);
        // Out of the reader's own scope it does not resolve at all, which is the stronger refusal.
        self::assertContains($problems[0], ['unknown:supersedes', 'scope_mismatch:supersedes']);
    }

    #[Test]
    public function the_original_cannot_be_repointed_once_it_is_written(): void
    {
        // R22.9. A document whose bytes were swapped under it is a forgery with an audit trail
        // saying otherwise, so the model refuses rather than the controller.
        [$document] = $this->register()->record($this->licence(), $this->writer(), $this->attachment('a.pdf'));
        $other = $this->attachment('b.pdf');

        self::assertInstanceOf(LegalDocument::class, $document);

        $this->expectException(RuntimeException::class);

        $document->forceFill(['ai_attachment_id' => $other->id])->save();
    }

    #[Test]
    public function a_corrupted_file_fails_verification_rather_than_being_served(): void
    {
        /*
         * R22.10. The hash is computed once at upload and nothing in the platform re-read it
         * before this: a stored hash that is never checked again records what arrived, which is a
         * different claim from what is on the disk now.
         */
        $attachment = $this->attachment('statement.pdf');
        [$document] = $this->register()->record($this->licence(), $this->writer(), $attachment);

        self::assertInstanceOf(LegalDocument::class, $document);
        [$intact, $problems] = $this->register()->verifyBytes($document->fresh());

        self::assertTrue($intact, 'as stored, it verifies');
        self::assertSame([], $problems);

        Storage::disk('local')->put((string) $attachment->path, 'these are not the bytes that arrived');

        [$intactNow, $problemsNow] = $this->register()->verifyBytes($document->fresh());

        self::assertFalse($intactNow);
        self::assertSame(['integrity:hash_mismatch'], $problemsNow);
    }

    #[Test]
    public function a_missing_file_and_a_pruned_one_are_different_findings(): void
    {
        // Reporting "integrity failure" for a document retention deliberately pruned would be
        // reporting a forgery that did not happen.
        $attachment = $this->attachment('pruned.pdf');
        [$document] = $this->register()->record($this->licence(), $this->writer(), $attachment);

        Storage::disk('local')->delete((string) $attachment->path);
        [, $missing] = $this->register()->verifyBytes($document->fresh());
        self::assertSame(['integrity:file_missing'], $missing);

        $attachment->forceFill(['path' => null])->save();
        [, $pruned] = $this->register()->verifyBytes($document->fresh());
        self::assertSame(['integrity:bytes_discarded'], $pruned);
    }

    #[Test]
    public function a_held_document_survives_the_prune_with_its_bytes_and_an_unheld_one_does_not(): void
    {
        /*
         * R22.17's acceptance, both halves in one case. The held document keeps its file; the
         * expired one loses the bytes and keeps the row. The second half is the one that is easy
         * to get wrong by deleting the row as well, which would lose the account of what was held.
         */
        $heldFile = $this->attachment('held.pdf');
        $expiredFile = $this->attachment('expired.pdf');

        [$held] = $this->register()->record($this->licence(['retain_until' => '2026-01-01']), $this->writer(), $heldFile);
        [$expired] = $this->register()->record($this->licence(['retain_until' => '2026-01-01']), $this->writer(), $expiredFile);

        $this->register()->setHold($held, true, 'Named in a tax objection.', $this->writer());

        [$refused, $problems] = $this->register()->discardBytes($held->fresh(), CarbonImmutable::parse('2027-06-01'), $this->writer());

        self::assertNull($refused);
        self::assertSame(['hold:set'], $problems);
        self::assertTrue(Storage::disk('local')->exists((string) $heldFile->path));

        [$pruned, $noProblems] = $this->register()->discardBytes($expired->fresh(), CarbonImmutable::parse('2027-06-01'), $this->writer());

        self::assertSame([], $noProblems);
        self::assertInstanceOf(LegalDocument::class, $pruned);
        self::assertFalse(Storage::disk('local')->exists((string) $expiredFile->path));
        self::assertNotNull($pruned->fresh()->bytes_discarded_at);
        self::assertSame(
            1,
            LegalDocument::query()->withoutLegalEntityScope()->whereKey($expired->id)->count(),
            'the row stays, marked, with its hash and size',
        );
        self::assertSame((string) $expiredFile->sha256, (string) $expiredFile->fresh()->sha256);
    }

    #[Test]
    public function a_prune_refuses_a_document_whose_retention_has_not_arrived(): void
    {
        // A prune that deleted whatever it was pointed at would make `retain_until` decorative.
        [$document] = $this->register()->record($this->licence(['retain_until' => '2030-01-01']), $this->writer(), $this->attachment('future.pdf'));

        [$refused, $problems] = $this->register()->discardBytes($document, CarbonImmutable::parse('2027-06-01'), $this->writer());

        self::assertNull($refused);
        self::assertSame(['retention:not_reached'], $problems);

        [$alsoRefused, $alsoProblems] = $this->register()->discardBytes(
            $this->document($this->entity()),
            CarbonImmutable::parse('2027-06-01'),
            $this->writer(),
        );

        self::assertNull($alsoRefused);
        self::assertSame(['retention:not_set'], $alsoProblems);
    }

    #[Test]
    public function deleting_the_attachment_of_a_held_document_is_refused_too(): void
    {
        /*
         * The back door. `legal_documents.ai_attachment_id` is `nullOnDelete`, so without the guard
         * on the attachment a delete there would take the file off the disk and quietly null the
         * reference — the hold would have protected a row describing bytes that are gone.
         */
        $file = $this->attachment('held.pdf');
        [$held] = $this->register()->record($this->licence(), $this->writer(), $file);
        $this->register()->setHold($held, true, 'Named in a tax objection.', $this->writer());

        try {
            $file->fresh()->delete();
            self::fail('the attachment of a held document was deleted');
        } catch (RuntimeException) {
            // Expected.
        }

        self::assertTrue(Storage::disk('local')->exists((string) $file->path));
    }

    #[Test]
    public function a_verified_expiry_cannot_be_recorded_straight_from_a_request(): void
    {
        // R22.8: a verified value names its verifier, so the only route to `verified` is the method
        // that attributes it. Accepting it on create would be a value verified by nobody.
        [$document, $problems] = $this->register()->record(
            $this->licence(['expiry_provenance' => LegalDocument::VERIFIED]),
            $this->writer(),
        );

        self::assertNull($document);
        self::assertContains('not_recordable:verified', $problems);
    }

    #[Test]
    public function verifying_an_expiry_refuses_a_stale_screen_and_records_the_verifier(): void
    {
        [$document] = $this->register()->record(
            $this->licence(['expiry_provenance' => LegalDocument::AI_PROPOSED, 'expiry_confidence' => '0.8100']),
            $this->writer(),
        );

        self::assertInstanceOf(LegalDocument::class, $document);
        self::assertFalse($document->expiryIsAuthoritative());

        [$stale, $staleProblems] = $this->register()->verifyExpiry($document, '2099-01-01', $this->writer());

        self::assertNull($stale);
        self::assertSame(['stale:expires_on'], $staleProblems);

        [$verified, $noProblems] = $this->register()->verifyExpiry($document, '2027-03-01', $this->writer());

        self::assertSame([], $noProblems);
        self::assertInstanceOf(LegalDocument::class, $verified);
        self::assertSame(LegalDocument::VERIFIED, (string) $verified->expiry_provenance);
        self::assertSame((int) $this->writer()->id, (int) $verified->expiry_verified_by);
        self::assertNotNull($verified->expiry_verified_at);
        self::assertNull($verified->expiry_confidence, 'a verified value is not a confidence any more');
        self::assertTrue($verified->fresh()->expiryIsAuthoritative());
    }

    #[Test]
    public function an_expiry_on_a_kind_that_does_not_expire_is_refused_and_not_dropped(): void
    {
        // Silently discarding the date would lose the one field the owner cares most about, and
        // the misfiling would go unreported.
        [$document, $problems] = $this->register()->record(
            $this->licence(['classification' => DocumentCategory::AUDIT_REPORT]),
            $this->writer(),
        );

        self::assertNull($document);
        self::assertContains('not_expirable:classification', $problems);
    }

    #[Test]
    public function an_unlisted_classification_is_refused_rather_than_stored(): void
    {
        [$document, $problems] = $this->register()->record(
            $this->licence(['classification' => 'bank_guarantee_letter']),
            $this->writer(),
        );

        self::assertNull($document);
        self::assertContains('unknown:classification', $problems);
    }

    #[Test]
    public function the_database_refuses_a_classification_the_service_would_have_caught(): void
    {
        /*
         * Belt and braces, deliberately. The register validates, and so does Postgres — because the
         * register is one caller and a seeder, a console command or a future importer is another.
         */
        $this->expectExceptionMessageMatches('/legal_documents_classification_known/');

        DB::table('legal_documents')->insert([
            'legal_entity_id' => $this->entity()->id,
            'classification' => 'not_a_category',
            'title' => 'x',
            'title_ar' => 'س',
            'version' => 1,
            'state' => LegalDocument::ACTIVE,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function licence(array $overrides = []): array
    {
        return [
            'legal_entity_id' => (int) $this->entity()->id,
            'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => 'Trade licence',
            'title_ar' => 'الرخصة التجارية',
            'expires_on' => '2027-03-01',
            'expiry_provenance' => LegalDocument::OBSERVED,
            ...$overrides,
        ];
    }

    private function document(LegalEntity $entity): LegalDocument
    {
        /** @var LegalDocument $document */
        $document = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'classification' => DocumentCategory::CONTRACT,
            'title' => 'Distribution agreement',
            'title_ar' => 'اتفاقية توزيع',
        ]);

        return $document;
    }

    /** A real file on the fake disk, with a real hash, so verification has something to check. */
    private function attachment(string $name): AiAttachment
    {
        $body = 'synthetic '.$name.' '.str_repeat('x', 64);
        $path = 'legal-documents/'.$this->entity()->id.'/'.bin2hex(random_bytes(8)).'.pdf';

        Storage::disk('local')->put($path, $body);

        /** @var AiAttachment $attachment */
        $attachment = AiAttachment::query()->create([
            'legal_entity_id' => $this->entity()->id,
            'user_id' => $this->writer()->id,
            'company_ids' => [],
            'original_name' => $name,
            'mime' => 'application/pdf',
            'extension' => 'pdf',
            'bytes' => mb_strlen($body),
            'sha256' => hash('sha256', $body),
            'path' => $path,
            'kind' => 'pdf',
            'state' => AiAttachment::EXTRACTED,
            'created_at' => now(),
        ]);

        return $attachment;
    }

    private function register(): DocumentRegister
    {
        return app(DocumentRegister::class);
    }

    private function writer(): User
    {
        if ($this->writerRow !== null) {
            return $this->writerRow;
        }

        $this->seedPermissions();

        $user = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $user->id,
            'legal_entity_id' => $this->entity()->id,
        ]);

        app(LegalEntityContext::class)->resolve($user->fresh());

        return $this->writerRow = $user;
    }

    private function entity(): LegalEntity
    {
        if ($this->entityRow !== null) {
            return $this->entityRow;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
            'functional_currency' => 'KWD',
        ]);

        return $this->entityRow = $entity;
    }

    private function otherEntity(): LegalEntity
    {
        if ($this->otherEntityRow !== null) {
            return $this->otherEntityRow;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Someone Else Holdings',
            'name_ar' => 'شركة أخرى',
            'country_code' => 'AE',
            'status' => 'active',
        ]);

        return $this->otherEntityRow = $entity;
    }
}
