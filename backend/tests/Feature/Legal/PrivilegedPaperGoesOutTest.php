<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Engagement;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Outward\OutwardActs;
use App\Models\AiAttachment;
use App\Models\LegalDocument;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardrailWorld;
use Tests\TestCase;
use ZipArchive;

/**
 * Nobody outside is given a privileged paper by being given "everything".
 *
 * There are three ways to a paper from outside: the pack made for an adviser, the door a paper is sent
 * through, and an engagement that lets somebody in. Each leaves it out until a person has chosen it,
 * knowing what it is.
 */
final class PrivilegedPaperGoesOutTest extends TestCase
{
    use GuardrailWorld, RefreshDatabase;

    private ?User $counsel = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildGuardrailWorld();
        Storage::fake((string) config('premier.exports.disk', 'local'));
    }

    #[Test]
    public function the_pack_for_an_adviser_leaves_it_out_and_says_only_how_many(): void
    {
        $this->paper('Trade licence');
        $this->marked($this->paper('Advice on the dispute'));

        // Made by somebody who may read it, which is no reason to hand it on.
        $made = $this->actingAs($this->counsel())->postJson('/api/v1/legal/entities/'.$this->entity->id.'/advisor-packs', [
            'purpose' => 'legal_review', 'from' => '2026-01-01', 'to' => '2026-06-30',
        ])->assertCreated();
        $pack = $this->everythingIn((int) $made->json('data.id'));

        self::assertStringContainsString('Trade licence', $pack);
        self::assertStringNotContainsString('Advice on the dispute', $pack);
        self::assertStringContainsString('left out, because they are privileged', $pack);
    }

    #[Test]
    public function it_is_sent_only_where_somebody_chose_it_as_the_privileged_paper_it_is(): void
    {
        $licence = $this->paper('Trade licence');
        $advice = $this->paper('Advice on the dispute');
        $this->marked($advice);
        $send = fn (LegalDocument $paper, array $more = []): array => app(OutwardActs::class)->compose(AutonomyCatalogue::SHARE_A_DOCUMENT, $this->entity, [
            'subject_kind' => 'document', 'subject_id' => $paper->id, 'recipient' => 'Example counsel',
            'purpose' => 'The objection', 'until' => '2026-12-31', ...$more,
        ]);

        $this->actAs($this->counsel());
        [$act, $problems] = $send($licence);
        self::assertSame([], $problems);
        self::assertFalse($act?->payload['as_privileged']);

        self::assertSame([null, ['document_is_privileged']], $send($advice));
        self::assertSame([null, ['document_is_privileged']], $send($advice, ['as_privileged' => 'yes']));

        [$act, $problems] = $send($advice, ['as_privileged' => true]);
        self::assertSame([], $problems);
        self::assertTrue($act?->payload['as_privileged'], 'whoever approves it has to be told that it is privileged');

        // Without the key there is no such paper to send.
        $this->actAs($this->staff([Permissions::LEGAL_MANAGE_DOCUMENTS]));
        self::assertSame([null, ['unknown:record']], $send($advice, ['as_privileged' => true]));
    }

    /** The marker asks for one permission, and an engagement gives it only where its terms name it. */
    #[Test]
    public function an_engagement_opens_it_only_where_its_terms_say_so(): void
    {
        $terms = static fn (bool $privileged): UserLegalEntityAccess => (new UserLegalEntityAccess)->forceFill([
            'opens_accounting' => true, 'opens_payroll' => true, 'opens_owners' => true,
            'opens_privileged' => $privileged, 'may_take_copies' => true,
        ]);

        self::assertNotContains(Permissions::LEGAL_VIEW_PRIVILEGED, Engagement::keysOf($terms(false)));
        self::assertContains(Permissions::LEGAL_VIEW_PRIVILEGED, Engagement::keysOf($terms(true)));
    }

    /** Somebody who may read a privileged paper, and may make a pack. */
    private function counsel(): User
    {
        return $this->counsel ??= $this->staff([
            Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_PRIVILEGED, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_EXPORT,
            Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT,
        ]);
    }

    private function paper(string $title): LegalDocument
    {
        $file = AiAttachment::query()->create([
            'legal_entity_id' => $this->entity->id, 'user_id' => $this->counsel()->id, 'company_ids' => [], 'original_name' => 'fixture.pdf',
            'mime' => 'application/pdf', 'extension' => 'pdf', 'bytes' => 7, 'sha256' => hash('sha256', $title),
            'path' => 'legal-documents/fixture.pdf', 'kind' => 'pdf', 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ]);

        /** @var LegalDocument $paper */
        $paper = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => DocumentCategory::COMMERCIAL_LICENCE, 'ai_attachment_id' => $file->id,
            'title' => $title, 'title_ar' => 'مستند تجريبي', 'state' => LegalDocument::ACTIVE,
        ]);

        return $paper;
    }

    private function marked(LegalDocument $paper): void
    {
        $this->actAs($this->counsel());
        [, $problems] = app(DocumentPrivilege::class)->mark($paper, 'Written by counsel', null, $this->counsel());

        self::assertSame([], $problems);
    }

    /** The words of every file in the pack, one after another. */
    private function everythingIn(int $export): string
    {
        $file = ReportExport::query()->withoutGlobalScopes()->findOrFail($export)->file_path;
        $zip = new ZipArchive;
        self::assertTrue($zip->open(Storage::disk((string) config('premier.exports.disk', 'local'))->path((string) $file)));
        $words = '';

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $words .= $zip->getFromIndex($i)."\n";
        }

        $zip->close();

        return $words;
    }
}
