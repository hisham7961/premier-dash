<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use App\Models\LegalCase;
use App\Models\LegalDocumentLink;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * One document, several records it bears on.
 */
final class DocumentLinkTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
        $this->cedarFollowsALaw();
    }

    #[Test]
    public function one_document_is_linked_to_several_records_and_each_is_a_real_one(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE]);
        $duty = $this->duty($this->cedar, $filed['id']);
        $branch = $this->branch($this->cedar);

        $this->link($filed['id'], 'obligation', $duty->id)->assertCreated();
        $shown = $this->link($filed['id'], 'establishment', $branch->id, ['note' => 'The new address'])->assertCreated()->json('data.links');

        self::assertSame([['obligation', $duty->id], ['establishment', $branch->id]], array_map(static fn (array $link): array => [$link['kind'], $link['record_id']], $shown));
        self::assertSame('Northern branch', $shown[1]['title']);
        self::assertSame('The new address', $shown[1]['note']);

        $this->link($filed['id'], 'establishment', $branch->id)->assertStatus(422)->assertJsonPath('problems', ['already_linked']);

        $this->actingAs($this->clerk())->deleteJson($this->documentsUrl().'/'.$filed['id'].'/links/'.$shown[0]['id'])
            ->assertOk()->assertJsonCount(1, 'data.links');
        self::assertSame(1, LegalObligation::query()->withoutLegalEntityScope()->count(), 'removing a link removes nothing it pointed at');
        self::assertSame(2, AuditLog::query()->where('action', 'legal.document.linked')->count());
        self::assertSame(1, AuditLog::query()->where('action', 'legal.document.unlinked')->count());
    }

    #[Test]
    public function a_record_of_another_legal_person_reads_as_no_such_record_and_the_table_would_refuse_it_too(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $theirs = $this->branch($this->harbour);

        $this->link($filed['id'], 'establishment', $theirs->id)->assertStatus(422)->assertJsonPath('problems', ['unknown:record']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/foreign key/');
        LegalDocumentLink::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->cedar->id, 'legal_document_id' => $filed['id'], 'legal_entity_establishment_id' => $theirs->id, 'linked_at' => now(),
        ]);
    }

    #[Test]
    public function filing_a_document_as_evidence_checks_the_file_first_and_changes_no_status(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'Named after somebody']);
        $duty = $this->duty($this->cedar, $filed['id']);
        $path = (string) AiAttachment::query()->sole()->path;
        $sealed = (string) Storage::disk('local')->get($path);

        Storage::disk('local')->put($path, 'something else');
        $this->link($filed['id'], 'obligation', $duty->id, ['as_evidence' => true])
            ->assertStatus(422)->assertJsonPath('problems', ['integrity:seal_broken']);
        self::assertSame(0, LegalObligationEvidence::query()->withoutLegalEntityScope()->count());
        self::assertSame(0, LegalDocumentLink::query()->withoutLegalEntityScope()->count());

        Storage::disk('local')->put($path, $sealed);
        $this->link($filed['id'], 'obligation', $duty->id, ['as_evidence' => true])->assertCreated();

        $evidence = LegalObligationEvidence::query()->withoutLegalEntityScope()->sole();
        self::assertSame(LegalObligationEvidence::DOCUMENT, $evidence->kind);
        self::assertStringContainsString('Document '.$filed['id'].', version 1', (string) $evidence->reference);
        self::assertSame($filed['id'], (int) $evidence->legal_document_id);
        self::assertSame($filed['sha256'], $evidence->sha256, 'the evidence holds the hash of the file that was read');
        self::assertStringNotContainsString('Named after somebody', (string) json_encode($evidence->toArray()));
        self::assertSame(LegalObligation::UNDER_REVIEW, $duty->refresh()->compliance_status, 'evidence on file is not a duty met until somebody accepts it');
    }

    #[Test]
    public function only_a_duty_takes_evidence(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');

        $this->link($filed['id'], 'establishment', $this->branch($this->cedar)->id, ['as_evidence' => true])
            ->assertStatus(422)->assertJsonPath('problems', ['not_applicable:as_evidence']);
    }

    #[Test]
    public function a_link_is_not_a_second_way_to_read_the_title_of_a_dispute(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE]);
        $case = LegalCase::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->cedar->id,
            'type' => CaseVocabulary::DISPUTE,
            'forum' => CaseVocabulary::BETWEEN_THE_PARTIES,
            'posture' => CaseVocabulary::BROUGHT_AGAINST_US,
            'title' => 'Claim by a named supplier',
            'title_ar' => 'مطالبة من مورّد',
            'description' => 'Synthetic.',
            'description_ar' => 'تجريبي.',
            'recorded_at' => now(),
        ]);
        $this->link($filed['id'], 'case', $case->id, ['note' => 'Names them again'])->assertCreated();

        $answer = $this->actingAs($this->onlooker())->getJson($this->documentsUrl().'/'.$filed['id'])->assertOk();
        self::assertTrue($answer->json('data.links.0.masked'));
        self::assertStringNotContainsString('named supplier', (string) $answer->getContent());
        self::assertStringNotContainsString('Names them again', (string) $answer->getContent());
    }

    #[Test]
    public function a_person_choosing_is_offered_records_of_this_entity_only(): void
    {
        $mine = $this->branch($this->cedar);
        $this->branch($this->harbour);

        $offered = $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/link-targets?kind=establishment')->assertOk()->json('data');
        self::assertSame([(int) $mine->id], array_column($offered, 'record_id'));
        $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/link-targets?kind=payroll')->assertStatus(422);
        $this->actingAs($this->onlooker())->getJson($this->documentsUrl().'/link-targets?kind=establishment')->assertForbidden();
    }

    #[Test]
    public function a_duty_worked_out_from_a_rule_is_offered_by_the_name_of_the_rule(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE]);
        $pack = DB::table('country_packs')->insertGetId([
            'jurisdiction_id' => DB::table('jurisdictions')->value('id'), 'topic' => 'value_added_tax', 'code' => 'ZZ.synthetic',
            'title' => 'Synthetic pack', 'title_ar' => 'حزمة تجريبية', 'test_only' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rule = DB::table('legal_rules')->insertGetId([
            'country_pack_id' => $pack, 'key' => 'synthetic.return', 'kind' => 'due_date', 'title' => 'A synthetic return', 'title_ar' => 'إقرار تجريبي',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Two, because one row on its own may load what several may not.
        foreach (['2027-Q1', '2027-Q2'] as $period) {
            $this->duty($this->cedar, $filed['id'])->forceFill([
                'origin' => LegalObligation::DERIVED, 'manual_provenance' => null, 'recorded_by' => null,
                'due_on' => null, 'due_timezone' => null, 'due_document_id' => null,
                'legal_rule_id' => $rule, 'obligation_key' => 'synthetic:'.$period,
            ])->save();
        }

        $offered = $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/link-targets?kind=obligation')->assertOk()->json('data');
        self::assertSame(['A synthetic return', 'A synthetic return'], array_column($offered, 'title'));
        self::assertSame(['إقرار تجريبي', 'إقرار تجريبي'], array_column($offered, 'title_ar'));
    }

    /** @param  array<string, mixed>  $more */
    private function link(int $document, string $kind, int $record, array $more = []): TestResponse
    {
        return $this->actingAs($this->clerk())->postJson($this->documentsUrl().'/'.$document.'/links', ['kind' => $kind, 'record_id' => $record] + $more);
    }

    private function branch(LegalEntity $entity): LegalEntityEstablishment
    {
        return LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'kind' => 'branch', 'name' => 'Northern branch',
        ]);
    }

    private function duty(LegalEntity $entity, int $statedBy): LegalObligation
    {
        $row = new LegalObligation;
        $row->forceFill([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => (int) DB::table('jurisdictions')->value('id'),
            'obligation_key' => 'synthetic:renewal', 'topic' => 'licensing', 'recurrence' => 'one_off', 'period_key' => 'once', 'trigger_key' => 'test',
            'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'A synthetic duty', 'applicability' => 'yes', 'applicability_reason' => [],
            'compliance_status' => LegalObligation::PENDING, 'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
            'due_on' => '2027-01-31', 'due_timezone' => 'Asia/Kuwait', 'due_document_id' => $statedBy, 'recorded_by' => $this->clerk()->id,
        ]);
        $row->save();

        return $row;
    }
}
