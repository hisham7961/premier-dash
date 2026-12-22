<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §22's document centre on the wire, and the four ways it could disclose something it should not.
 *
 * Masking, revocation, the upload's own refusals, and the bytes. Every case here is a payload that
 * would otherwise publish a counterparty's name, serve a file to a reader who has lost the company
 * it belongs to, trust a client's claim about what a file is, or stream bytes that are no longer
 * the bytes that arrived.
 */
final class LegalDocumentApiTest extends TestCase
{
    use RefreshDatabase;

    private ?LegalEntity $entityRow = null;

    private ?Company $firstCompany = null;

    private ?Company $secondCompany = null;

    /** @var array<string, User> */
    private array $readers = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    #[Test]
    public function the_catalogue_holds_exactly_the_owners_twelve_categories_and_the_honest_one(): void
    {
        $response = $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW], [(int) $this->first()->id]))
            ->getJson('/api/v1/legal/document-vocabulary');

        $response->assertOk();

        $categories = $response->json('data.categories');

        self::assertCount(13, $categories, 'twelve owner categories plus `unclassified`');
        self::assertContains(DocumentCategory::UNCLASSIFIED, $categories);
        self::assertSame(DocumentCategory::CATEGORIES, $categories);

        foreach ($categories as $category) {
            self::assertNotSame('', trim((string) $response->json('data.category_labels.'.$category.'.ar')));
        }
    }

    #[Test]
    public function the_centre_is_closed_to_a_reader_without_it(): void
    {
        $this->document();

        $this->actingAs($this->readerWith([Permissions::DASHBOARD_VIEW], [(int) $this->first()->id]))
            ->getJson($this->url())
            ->assertForbidden();
    }

    #[Test]
    public function an_entity_outside_the_readers_scope_is_a_404_not_a_403(): void
    {
        // A 403 would confirm the entity exists, which is the one thing a reader outside its scope
        // must not learn.
        $this->document();

        /** @var LegalEntity $theirs */
        $theirs = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Someone Else Holdings',
            'name_ar' => 'شركة أخرى',
            'country_code' => 'AE',
            'status' => 'active',
        ]);

        $this->actingAs($this->fullReader())
            ->getJson('/api/v1/legal/entities/'.$theirs->id.'/documents')
            ->assertNotFound();
    }

    #[Test]
    public function a_reader_without_the_parties_grant_gets_the_shape_and_not_the_words(): void
    {
        /*
         * A contract's title and its reference number name a counterparty and a price. Both
         * languages are masked together: masking one and publishing the other would disclose the
         * same facts in Arabic, which is a gate with a hole in it rather than a gate.
         *
         * Masked, not dropped. A contract that vanished from the list would read as a business
         * with no contracts, which is a false fact; a masked one reads as a contract this reader
         * may not open, which is true.
         */
        $this->document([
            'classification' => DocumentCategory::CONTRACT,
            'title' => 'Distribution agreement with the counterparty',
            'title_ar' => 'اتفاقية توزيع مع الطرف المقابل',
            'reference' => 'DIST-2027-004',
            'expires_on' => null,
            'expiry_provenance' => null,
        ]);

        $response = $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW], [(int) $this->first()->id]))->getJson($this->url());

        $response->assertOk();
        $response->assertJsonCount(1, 'data');

        $row = $response->json('data.0');

        self::assertTrue($row['masked']);
        self::assertSame(DocumentDisclosure::MASK, $row['title']);
        self::assertSame(DocumentDisclosure::MASK, $row['title_ar']);
        self::assertSame(DocumentDisclosure::MASK, $row['reference']);
        self::assertSame(DocumentCategory::CONTRACT, $row['classification'], 'the shape is not a secret');

        $body = $response->getContent();
        self::assertStringNotContainsString('Distribution agreement', (string) $body);
        self::assertStringNotContainsString('DIST-2027-004', (string) $body);
        self::assertStringNotContainsString('اتفاقية توزيع', (string) $body);
    }

    #[Test]
    public function a_licence_number_is_not_masked_because_it_names_nobody(): void
    {
        // The counterpart of the case above, and the reason masking is per category rather than
        // blanket: a commercial licence number is the business's own and is printed on every
        // invoice it issues. Masking it would withhold a figure the owner publishes themselves.
        $this->document(['reference' => 'CL-77-2027']);

        $row = $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW], [(int) $this->first()->id]))
            ->getJson($this->url())->json('data.0');

        self::assertFalse($row['masked']);
        self::assertSame('CL-77-2027', $row['reference']);
    }

    #[Test]
    public function the_extracted_text_of_a_document_never_appears_in_any_payload(): void
    {
        /*
         * The owner's privacy rule, held from the outside: *"do not expose raw sensitive evidence
         * values through ... ordinary API responses"*. The body of a document is not a field with a
         * permission on it — it is reached by authenticating and downloading the original, or not
         * at all. So the text is put on the attachment and both payloads are searched for it, by
         * the reader who holds every grant there is.
         */
        $document = $this->document();
        $secret = 'CONFIDENTIAL CLAUSE: the counterparty shall pay 48,500.000 KWD on signature.';

        $document->attachment->forceFill(['text' => $secret, 'flags' => ['addressed_the_assistant']])->save();

        $list = $this->actingAs($this->fullReader())->getJson($this->url());
        $detail = $this->actingAs($this->fullReader())->getJson($this->url().'/'.$document->id);

        $list->assertOk();
        $detail->assertOk();

        foreach ([$list, $detail] as $response) {
            self::assertStringNotContainsString('CONFIDENTIAL CLAUSE', (string) $response->getContent());
            self::assertStringNotContainsString('48,500.000', (string) $response->getContent());
        }

        // The scan flag IS published: R22.13 is explicit that a detection nobody renders is wasted.
        self::assertSame(['addressed_the_assistant'], $detail->json('data.content_flags'));
    }

    #[Test]
    public function a_reader_who_has_lost_the_company_loses_the_document_everywhere(): void
    {
        /*
         * R22.15. The file was scoped to the companies the entity was verifiably linked to when it
         * arrived, and the gate is re-evaluated on every read — so revocation is retroactive. The
         * withheld payload is an allowlist of five keys; the assertion that the original file name
         * is absent is the one that matters, because a denylist in the AI module once returned it
         * verbatim in the very response meant to withhold the file.
         */
        $document = $this->document(['title' => 'Trade licence', 'reference' => 'CL-77-2027']);
        $document->attachment->forceFill(['company_ids' => [(int) $this->second()->id]])->save();

        $reader = $this->readerWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS], [(int) $this->first()->id]);

        $list = $this->actingAs($reader)->getJson($this->url());

        $list->assertOk();
        self::assertSame(1, $list->json('meta.withheld_count'));
        self::assertTrue($list->json('data.0.withheld'));
        self::assertSame(LegalDocument::WITHHELD_STATE, $list->json('data.0.state'));
        self::assertNull($list->json('data.0.original_name'));
        self::assertNull($list->json('data.0.sha256'));
        self::assertStringNotContainsString('CL-77-2027', (string) $list->getContent());
        self::assertNotSame('', trim((string) $list->json('data.0.reason_ar')));

        $this->actingAs($reader)->getJson($this->url().'/'.$document->id)->assertForbidden();
        $this->actingAs($reader)->get($this->url().'/'.$document->id.'/download')->assertForbidden();
    }

    #[Test]
    public function the_upload_decides_the_type_from_the_bytes_and_not_from_the_client(): void
    {
        /*
         * R22.11. The browser's content-type header is never consulted; `AcceptedTypes` sniffs with
         * `fileinfo` and refuses a mismatch by name. Here a ZIP's magic bytes are sent under a .pdf
         * extension, which is the shape of the attack the sniff exists for.
         */
        $response = $this->actingAs($this->fullReader())->postJson($this->url(), [
            'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => 'Trade licence',
            'title_ar' => 'الرخصة التجارية',
            'file' => UploadedFile::fake()->createWithContent(
                'licence.pdf',
                "PK\x03\x04".str_repeat("\x00", 80),
            ),
        ]);

        $response->assertStatus(422);

        self::assertSame(
            0,
            LegalDocument::query()->withoutLegalEntityScope()->count(),
            'no legal record is left behind by a refused upload',
        );
        self::assertSame(0, AiAttachment::query()->count(), 'and no orphan attachment either');
    }

    #[Test]
    public function an_accepted_upload_lands_under_the_legal_entity_and_not_under_the_uploader(): void
    {
        /*
         * R22.3 and R23.3: one pipeline, widened. The assertions are about the three things that
         * had to change — the owner column, the path, and the absence of a conversation — plus the
         * two that must not have: the hash is still computed and the file is still on the private
         * disk under a generated name.
         */
        $response = $this->actingAs($this->fullReader())->postJson($this->url(), [
            'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => 'Trade licence',
            'title_ar' => 'الرخصة التجارية',
            // Relative to today, not a fixed date: a hard-coded 2027-03-01 made this case pass in
            // January and fail in December, which is a test asserting the calendar rather than the
            // code.
            'expires_on' => CarbonImmutable::now()->addDays(10)->toDateString(),
            'expiry_provenance' => LegalDocument::OBSERVED,
            'file' => UploadedFile::fake()->createWithContent('../../etc/passwd.csv', "a,b\n1,2"),
        ]);

        $response->assertCreated();

        /** @var AiAttachment $attachment */
        $attachment = AiAttachment::query()->firstOrFail();

        self::assertNull($attachment->ai_conversation_id);
        self::assertSame((int) $this->entity()->id, (int) $attachment->legal_entity_id);
        self::assertStringStartsWith('legal-documents/'.$this->entity()->id.'/', (string) $attachment->path);
        self::assertStringNotContainsString('..', (string) $attachment->path);
        self::assertStringNotContainsString('passwd', (string) $attachment->path);
        self::assertSame(64, mb_strlen((string) $attachment->sha256));
        self::assertTrue(Storage::disk('local')->exists((string) $attachment->path));

        self::assertSame((string) $attachment->sha256, $response->json('data.sha256'));
        self::assertSame('lapsing', $response->json('data.expiry.position'));
    }

    #[Test]
    public function the_database_refuses_an_attachment_that_belongs_to_nobody_or_to_both(): void
    {
        // The CHECK that replaced the NOT NULL. A row with no owner is a file nothing reaches and
        // nothing deletes; a row with two is a file reachable through two different grants.
        $this->expectExceptionMessageMatches('/ai_attachments_has_exactly_one_owner/');

        DB::table('ai_attachments')->insert([
            'ai_conversation_id' => null,
            'legal_entity_id' => null,
            'user_id' => $this->fullReader()->id,
            'company_ids' => json_encode([]),
            'original_name' => 'orphan.csv',
            'mime' => 'text/plain',
            'extension' => 'csv',
            'bytes' => 3,
            'sha256' => hash('sha256', 'abc'),
            'path' => 'legal-documents/1/x.csv',
            'kind' => 'delimited',
            'state' => AiAttachment::EXTRACTED,
            'created_at' => now(),
        ]);
    }

    #[Test]
    public function the_download_refuses_bytes_that_no_longer_match_the_recorded_hash(): void
    {
        // R22.10's acceptance. 409 rather than 500: the document exists and the reader may have it,
        // but what is on the disk is not what this platform recorded.
        $document = $this->document();

        $this->actingAs($this->fullReader())
            ->get($this->url().'/'.$document->id.'/download')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        Storage::disk('local')->put((string) $document->attachment->path, 'swapped under it');

        $this->actingAs($this->fullReader())
            ->get($this->url().'/'.$document->id.'/download')
            ->assertStatus(409);

        self::assertSame(
            1,
            AuditLog::query()->where('action', 'legal.document.integrity_failed')->count(),
            'and the failure is on the security channel, not only in a response',
        );
    }

    #[Test]
    public function one_download_writes_exactly_one_audit_row_naming_the_document(): void
    {
        // R22.16's acceptance. The existing attachment download writes no audit row at all, which
        // is the defect this route exists not to inherit.
        $document = $this->document();

        $this->actingAs($this->fullReader())->get($this->url().'/'.$document->id.'/download')->assertOk();

        $rows = AuditLog::query()->where('action', 'legal.document.downloaded')->get();

        self::assertCount(1, $rows);
        self::assertSame(LegalDocument::class, (string) $rows[0]->subject_type);
        self::assertSame((string) $document->id, (string) $rows[0]->subject_id);

        $history = $this->actingAs($this->fullReader())
            ->getJson($this->url().'/'.$document->id)->json('data.access_history');

        self::assertContains('legal.document.downloaded', array_column($history, 'action'));
    }

    #[Test]
    public function reading_the_cabinet_does_not_let_a_reader_take_paper_out_of_it(): void
    {
        // The two grants are different authorities. `legal.view` opens the centre; taking a copy of
        // a bank letter out of it costs `legal.manage_documents`, and the grant sits on the route
        // prefix so it covers the download as well as the upload.
        $document = $this->document();

        $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW], [(int) $this->first()->id]))
            ->getJson($this->url())
            ->assertOk();

        $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW], [(int) $this->first()->id]))
            ->get($this->url().'/'.$document->id.'/download')
            ->assertForbidden();
    }

    private function url(): string
    {
        return '/api/v1/legal/entities/'.$this->entity()->id.'/documents';
    }

    /** @param array<string, mixed> $overrides */
    private function document(array $overrides = []): LegalDocument
    {
        $body = 'synthetic licence body '.str_repeat('x', 48);
        $path = 'legal-documents/'.$this->entity()->id.'/'.bin2hex(random_bytes(8)).'.pdf';

        Storage::disk('local')->put($path, $body);

        /** @var AiAttachment $attachment */
        $attachment = AiAttachment::query()->create([
            'legal_entity_id' => $this->entity()->id,
            'user_id' => $this->fullReader()->id,
            'company_ids' => [(int) $this->first()->id],
            'original_name' => 'trade-licence-2027.pdf',
            'mime' => 'application/pdf',
            'extension' => 'pdf',
            'bytes' => mb_strlen($body),
            'sha256' => hash('sha256', $body),
            'path' => $path,
            'kind' => 'pdf',
            'state' => AiAttachment::EXTRACTED,
            'created_at' => now(),
        ]);

        /** @var LegalDocument $document */
        $document = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id,
            'ai_attachment_id' => $attachment->id,
            'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => 'Trade licence',
            'title_ar' => 'الرخصة التجارية',
            'expires_on' => '2027-03-01',
            'expiry_provenance' => LegalDocument::OBSERVED,
            ...$overrides,
        ]);

        return $document;
    }

    private function fullReader(): User
    {
        return $this->readerWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES],
            [(int) $this->first()->id],
        );
    }

    /**
     * A reader holding exactly these permissions, with access to the entity.
     *
     * Memoised per permission set, because every `actingAs` in a case must be the same row: a
     * second user would carry a second legal-entity grant and the scope would be resolved twice.
     *
     * The company ids matter: `LegalEntityContext`'s default scope is derived from the resolved
     * company scope, so a reader holding no company reaches no *linked* entity at all and every
     * route 404s at route-model binding before the permission middleware is consulted. An earlier
     * draft of this file omitted them and five cases failed with a 404 that looked like a routing
     * bug.
     *
     * @param  list<string>  $permissions
     * @param  list<int>  $companyIds
     */
    private function readerWith(array $permissions, array $companyIds = []): User
    {
        $key = implode('|', $permissions).'#'.implode(',', $companyIds);

        if (isset($this->readers[$key])) {
            return $this->readers[$key];
        }

        $this->seedPermissions();

        $user = $this->userWith($permissions, $companyIds);

        UserLegalEntityAccess::query()->create([
            'user_id' => $user->id,
            'legal_entity_id' => $this->entity()->id,
        ]);

        app(LegalEntityContext::class)->resolve($user->fresh());

        return $this->readers[$key] = $user;
    }

    private function first(): Company
    {
        $this->companies();

        return $this->firstCompany;
    }

    private function second(): Company
    {
        $this->companies();

        return $this->secondCompany;
    }

    private function companies(): void
    {
        if ($this->firstCompany !== null) {
            return;
        }

        [, $first, $second] = $this->seedCompanies();

        $this->firstCompany = $first;
        $this->secondCompany = $second;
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

        $this->entityRow = $entity;

        // A verified link names who verified it and when — the table's own CHECK says so, because
        // verifying a link turns another company's mirrored financials into this entity's legal
        // evidence. The fixture has to satisfy it rather than work around it.
        $this->seedPermissions();
        $linker = $this->userWith([]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $this->first()->id,
            'odoo_connection_id' => $this->first()->odoo_connection_id,
            'link_state' => 'verified',
            'verified_by' => $linker->id,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $entity;
    }
}
