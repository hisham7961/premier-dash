<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\Documents\DocumentSharing;
use App\Models\AuditLog;
use App\Models\LegalCase;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsARiskRegister;
use Tests\TestCase;

/**
 * A privileged paper is not there for somebody without the key, and every opening of one is written
 * down for somebody with it.
 */
final class DocumentPrivilegeTest extends TestCase
{
    use KeepsARiskRegister, RefreshDatabase;

    #[Test]
    public function without_the_key_it_is_absent_and_nothing_says_that_it_is(): void
    {
        $plain = $this->paper('Trade licence');
        $advice = $this->paper('Advice on the dispute');
        $this->marked($advice);

        $clerk = $this->clerk();
        $list = $this->actingAs($clerk)->getJson($this->url())->assertOk();

        self::assertSame([(int) $plain->id], $list->json('data.*.id'));
        self::assertSame(0, $list->json('meta.withheld_count'), 'a count of what is withheld would say that it exists');
        self::assertStringNotContainsString('Advice', $list->getContent());

        // The same answer as a number that was never used.
        foreach ([(int) $advice->id, 999_999] as $number) {
            $this->actingAs($clerk)->getJson($this->url('/'.$number))->assertNotFound();
            $this->actingAs($clerk)->get($this->url('/'.$number.'/download'))->assertNotFound();
        }

        // Nor may somebody without it mark one, lift one, or ask which there are.
        $this->actingAs($clerk)->postJson($this->url('/'.$plain->id.'/privilege'), ['reason' => 'x'])->assertForbidden();
        self::assertSame(0, AuditLog::query()->where('action', DocumentPrivilege::READ)->where('user_id', $clerk->id)->count());
    }

    #[Test]
    public function with_the_key_it_is_read_and_each_reading_is_written_down_once(): void
    {
        $advice = $this->paper('Advice on the dispute');
        $this->marked($advice);
        $counsel = $this->counsel();
        // Marking it was a reading of its own.
        $before = $this->readings($counsel, $advice);

        // A page reads the document several times over. That is one reading.
        $this->actingAs($counsel)->getJson($this->url('/'.$advice->id))->assertOk()->assertJsonPath('data.id', (int) $advice->id);
        self::assertSame($before + 1, $this->readings($counsel, $advice));

        $this->actingAs($counsel)->getJson($this->url('/'.$advice->id))->assertOk();
        self::assertSame($before + 2, $this->readings($counsel, $advice));

        // Seeing it in a list is seeing it.
        $this->actingAs($counsel)->getJson($this->url())->assertOk();
        self::assertSame($before + 3, $this->readings($counsel, $advice));

        $row = AuditLog::query()->where('action', DocumentPrivilege::READ)->latest('id')->first();
        self::assertStringNotContainsString('Advice', json_encode([$row->context, $row->changes ?? null], JSON_THROW_ON_ERROR));

        // An ordinary document leaves no such row.
        $plain = $this->paper('Trade licence');
        $this->actingAs($counsel)->getJson($this->url('/'.$plain->id))->assertOk();
        self::assertSame(0, $this->readings($counsel, $plain));
    }

    #[Test]
    public function it_is_marked_for_a_case_with_a_reason_and_lifted_with_one(): void
    {
        $advice = $this->paper('Advice on the dispute');
        $case = $this->aCase($this->company());
        $elsewhere = $this->aCase($this->anotherCompany('Desert Star', 'نجمة الصحراء'));
        $counsel = $this->counsel();
        $mark = $this->url('/'.$advice->id.'/privilege');

        $this->actingAs($counsel)->postJson($mark, ['reason' => ''])->assertStatus(422);
        $this->actingAs($counsel)->postJson($mark, ['reason' => 'Counsel wrote it', 'legal_case_id' => $elsewhere->id])
            ->assertStatus(422)->assertJsonPath('problems', ['case_not_found'])
            ->assertJsonPath('details.0.ar', 'لا توجد قضية بهذا الرقم لهذه الشركة.');

        $this->actingAs($counsel)->postJson($mark, ['reason' => 'Counsel wrote it for the objection', 'legal_case_id' => $case->id])
            ->assertOk()->assertJsonPath('data.is_privileged', true)->assertJsonPath('data.privileged_by', $counsel->name);
        $this->actingAs($counsel)->postJson($mark, ['reason' => 'again'])->assertStatus(422)->assertJsonPath('problems', ['already_privileged']);

        $ofCase = '/api/v1/legal/entities/'.$this->company()->id.'/cases/'.$case->id.'/privileged-documents';
        $papers = $this->actingAs($counsel)->getJson($ofCase)->assertOk();
        self::assertSame([(int) $advice->id], $papers->json('data.*.id'));
        self::assertSame(DocumentCategory::labels()[(string) $advice->classification]['ar'], $papers->json('data.0.classification_label_ar'));
        $this->actingAs($this->clerk())->getJson($ofCase)->assertForbidden();

        $lift = $this->url('/'.$advice->id.'/privilege-lift');
        $this->actingAs($counsel)->postJson($lift, ['reason' => 'The opinion was published'])->assertOk()->assertJsonPath('data.is_privileged', false);
        $this->actingAs($this->clerk())->getJson($this->url('/'.$advice->id))->assertOk();

        // While the paper was privileged only the paper said why. The marker is gone, so the record of the
        // act that took it away says both.
        [$marked, $lifted] = AuditLog::query()->whereIn('action', [DocumentPrivilege::MARKED, DocumentPrivilege::LIFTED])->orderBy('id')->get()->all();
        self::assertStringNotContainsString('Counsel wrote it', (string) json_encode($marked->context));
        self::assertSame('The opinion was published', $lifted->context['reason']);
        self::assertSame('Counsel wrote it for the objection', $lifted->context['was_privileged_because']);
    }

    /** The version before says nearly the same thing, and so will the one after. */
    #[Test]
    public function every_version_shares_the_privilege(): void
    {
        $counsel = $this->counsel();
        $first = $this->paper('Advice, first draft');
        $second = $this->paper('Advice, second draft', (int) $first->id);
        $this->marked($second);

        $third = $this->paper('Advice, final', (int) $second->id);
        self::assertNotNull($third->fresh()?->privileged_at, 'a new version of a privileged document was in the open');

        $this->actingAs($this->clerk())->getJson($this->url())->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($counsel)->getJson($this->url())->assertOk()->assertJsonCount(3, 'data');

        $this->actingAs($counsel)->postJson($this->url('/'.$third->id.'/privilege-lift'), ['reason' => 'Published'])->assertOk();
        $this->actingAs($this->clerk())->getJson($this->url())->assertOk()->assertJsonCount(3, 'data');
    }

    /** Retention has to see every paper, or a hold on a privileged one would not stop a purge. */
    #[Test]
    public function a_purge_sees_it_and_is_not_somebody_reading_it(): void
    {
        $advice = $this->paper('Advice on the dispute');
        $this->marked($advice);
        $before = AuditLog::query()->where('action', DocumentPrivilege::READ)->count();

        $context = app(LegalEntityContext::class);
        self::assertNotNull($context->runUnscoped(static fn () => LegalDocument::query()->find($advice->id)));
        self::assertSame($before, AuditLog::query()->where('action', DocumentPrivilege::READ)->count());

        // With nobody there at all, there is nothing to see.
        $context->resolve(null);
        self::assertNull(LegalDocument::query()->find($advice->id));
    }

    #[Test]
    public function a_bundle_for_somebody_outside_leaves_it_out_unless_it_was_chosen_by_name(): void
    {
        $plain = $this->paper('Trade licence');
        $advice = $this->paper('Advice on the dispute');
        $this->marked($advice);
        app(LegalEntityContext::class)->resolve($this->counsel());
        $everything = LegalDocument::query()->orderBy('id')->get();

        $bundle = DocumentSharing::sort($everything);
        self::assertSame([(int) $plain->id], $bundle['include']);
        self::assertSame([(int) $advice->id], array_column($bundle['refused'], 'legal_document_id'));
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $bundle['refused'][0]['ar']);

        // Naming a different one does not let it through.
        self::assertSame([(int) $plain->id], DocumentSharing::sort($everything, [(int) $plain->id])['include']);
        self::assertSame([(int) $plain->id, (int) $advice->id], DocumentSharing::sort($everything, [(int) $advice->id])['include']);
    }

    #[Test]
    public function the_database_refuses_a_marker_nobody_stands_behind(): void
    {
        $paper = $this->paper('Trade licence');

        $this->expectException(QueryException::class);
        LegalDocument::query()->withoutLegalEntityScope()->whereKey($paper->id)->update(['privileged_at' => now()]);
    }

    private function url(string $rest = ''): string
    {
        return '/api/v1/legal/entities/'.$this->company()->id.'/documents'.$rest;
    }

    private function paper(string $title, ?int $supersedes = null): LegalDocument
    {
        $counsel = $this->counsel();
        app(LegalEntityContext::class)->resolve($counsel);

        [$document, $problems] = app(DocumentRegister::class)->record([
            'legal_entity_id' => (int) $this->company()->id, 'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => $title, 'title_ar' => 'مستند', ...($supersedes === null ? [] : ['supersedes_id' => $supersedes]),
        ], $counsel);

        self::assertSame([], $problems);

        return $document;
    }

    private function marked(LegalDocument $document): void
    {
        [, $problems] = app(DocumentPrivilege::class)->mark($document, 'Written by counsel', null, $this->counsel());
        self::assertSame([], $problems);
    }

    private function aCase(LegalEntity $entity): LegalCase
    {
        /** @var LegalCase $case */
        $case = LegalCase::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->place('KW', 'Kuwait', 'الكويت')->id,
            'type' => CaseVocabulary::PROCEEDING, 'forum' => CaseVocabulary::COURT, 'forum_name' => 'First instance court',
            'posture' => 'brought_by_us', 'title' => 'A dispute', 'title_ar' => 'نزاع', 'description' => 'A dispute.',
            'description_ar' => 'نزاع.', 'recorded_by' => $this->counsel()->id, 'recorded_at' => now(),
        ]);

        return $case;
    }

    private function readings(User $reader, LegalDocument $document): int
    {
        return AuditLog::query()->where('action', DocumentPrivilege::READ)->where('user_id', $reader->id)->where('subject_id', $document->id)->count();
    }

    private function counsel(): User
    {
        return $this->person('counsel', [Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_PRIVILEGED, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
    }

    private function clerk(): User
    {
        return $this->person('clerk', [Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
    }
}
