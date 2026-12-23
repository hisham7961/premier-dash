<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalWritesLeaveATrace;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Legal acts no other test performs, each found on the audit trail afterwards, and the watcher that
 * asks it of every test shown to notice.
 *
 * Most of the question is put by {@see LegalWritesLeaveATrace}, to whatever the suite does. A route
 * nothing calls is a route nobody asked about, so the ones that had no test of their own are here.
 */
final class LegalWriteTrailTest extends TestCase
{
    use RefreshDatabase;
    use SignsInAfresh;

    /** Typed into every act below, and never to be found on the trail. */
    private const WORDS = 'Fatima Example sells her part';

    private LegalEntity $entity;

    private User $clerk;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedPermissions();
        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Example Holding', 'kind' => LegalEntity::KIND_PLANNED, 'status' => 'draft', 'country_code' => 'AE']);

        $all = [
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_MANAGE_DOCUMENTS,
            Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_APPROVE_ACTIONS,
        ];
        [$this->clerk, $this->approver] = [$this->userWith($all), $this->userWith($all)];
        $this->clerk->legalEntities()->attach($this->entity->id);
        $this->approver->legalEntities()->attach($this->entity->id);
    }

    #[Test]
    public function an_act_of_governance_is_on_the_trail_from_its_draft_to_the_day_its_proof_is_taken_back(): void
    {
        $draft = $this->draft();
        $this->asClerk('patch', "governance-acts/{$draft}", $this->act(['decided_on' => '2026-03-05']))->assertOk();
        $this->asClerk('delete', "governance-acts/{$draft}")->assertOk();
        self::assertSame(['legal.governance_act.drafted', 'legal.governance_act.revised', 'legal.governance_act.discarded'], $this->trailOf($draft));

        $act = $this->recorded();
        $proof = $this->agreed($this->asClerk('post', "governance-acts/{$act}/registrations/attestation", $this->certificate()), 'company secretary');
        $id = (int) $this->asClerk('post', "governance-acts/{$act}/registrations/attest", [...$this->certificate(), 'approval_id' => $proof])->assertCreated()->json('data.id');
        $taking = $this->agreed($this->asClerk('post', "governance-acts/{$act}/registrations/{$id}/withdrawal", ['reason' => self::WORDS]), 'company secretary');
        $this->asClerk('post', "governance-acts/{$act}/registrations/{$id}/withdraw", ['reason' => self::WORDS, 'approval_id' => $taking])->assertOk();

        $next = $this->recorded(['supersedes_act_id' => $act, 'minute_reference' => 'BM-2']);
        $this->asClerk('post', "governance-acts/{$act}/supersession", ['successor_act_id' => $next, 'reason' => self::WORDS])->assertOk();
        $leaving = $this->agreed($this->asClerk('post', "governance-acts/{$next}/withdrawal", ['reason' => self::WORDS]));
        $this->asClerk('post', "governance-acts/{$next}/withdraw", ['reason' => self::WORDS, 'approval_id' => $leaving])->assertOk();

        self::assertSame(['legal.governance_act.drafted', 'legal.governance_act.recorded', 'legal.governance_act.proof_recorded', 'legal.governance_act.superseded'], $this->trailOf($act));
        self::assertSame(['legal.governance_act.drafted', 'legal.governance_act.recorded', 'legal.governance_act.withdrawn'], $this->trailOf($next));

        $taken = AuditLog::query()->where('action', 'legal.governance_act.proof_withdrawn')->sole();
        self::assertSame([(int) $this->entity->id, (int) $this->clerk->id, $act], [(int) $taken->legal_entity_id, (int) $taken->user_id, $taken->context['legal_governance_act_id']]);
    }

    /** Who did it, to what, for whom and from where, on one line. Nothing that opens a door can be read on it. */
    #[Test]
    public function an_entry_says_who_did_what_for_whom_and_from_where_and_keeps_no_secret(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeader('User-Agent', 'Example browser 1.0');
        $draft = $this->draft();
        $entry = AuditLog::query()->where('action', 'legal.governance_act.drafted')->sole();

        self::assertSame(
            [(int) $this->clerk->id, $this->clerk->signInLabel(), (string) $draft, (int) $this->entity->id, '203.0.113.9', 'Example browser 1.0'],
            [(int) $entry->user_id, $entry->actor_label, (string) $entry->subject_id, (int) $entry->legal_entity_id, $entry->ip, $entry->user_agent],
        );
        // It is on no company of Odoo's, and the entry does not say that it is.
        self::assertNull($entry->company_id);
        self::assertNotNull($entry->created_at);

        $kept = app(AuditLogger::class)->log('legal.governance_act.revised', $this->entity, [
            'api_key' => 'example-key-0001', 'note' => 'It was sent with Authorization: Bearer abcdefgh12345678',
        ], ['password' => 'Winter-2026'], actor: $this->clerk)->refresh();
        $written = json_encode([$kept->changes, $kept->context], JSON_THROW_ON_ERROR);

        foreach (['example-key-0001', 'abcdefgh12345678', 'Winter-2026'] as $secret) {
            self::assertStringNotContainsString($secret, $written);
        }
        self::assertStringContainsString('It was sent with', $written, 'what is no secret stays readable');
    }

    #[Test]
    public function a_paper_put_on_hold_and_a_case_against_another_are_on_the_trail_by_name(): void
    {
        $file = $this->app->make(Attachments::class)->storeForLegalEntity($this->entity->id, $this->clerk, [], UploadedFile::fake()->createWithContent('licence.txt', 'An invented licence'));
        $paper = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'Licence', 'title_ar' => 'رخصة',
            'reference' => 'REF-1', 'issued_on' => '2026-01-04', 'expires_on' => '2027-01-03', 'expiry_provenance' => 'asserted', 'state' => LegalDocument::ACTIVE, 'ai_attachment_id' => $file->id,
        ]);
        // Whoever decides when a file may be destroyed is not, by that, whoever files one.
        $keeper = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_SETTINGS]);
        $keeper->legalEntities()->attach($this->entity->id);

        foreach ([true, false] as $held) {
            $this->callAs($keeper, 'POST', "/api/v1/legal/entities/{$this->entity->id}/documents/{$paper->id}/hold", ['legal_hold' => $held, 'reason' => self::WORDS])->assertOk();
        }

        $this->asClerk('post', "documents/{$paper->id}/expiry-verification", ['expires_on' => '2027-01-03'])->assertOk();
        self::assertSame(['legal.document.hold_placed', 'legal.document.hold_lifted', 'legal.document.expiry_verified'], $this->trailOf($paper->id));

        [$first, $second] = [$this->aCase('Assessment'), $this->aCase('Objection')];
        $this->asClerk('patch', "cases/{$second}", [...$this->caseAbout('Objection'), 'description' => self::WORDS])->assertOk();
        $this->asClerk('post', "cases/{$second}/contest", ['contests_case_id' => $first])->assertOk();
        self::assertSame(['legal.case_opened', 'legal.case_revised', 'legal.case_contested'], $this->trailOf($second));

        $this->asClerk('patch', '', ['short_name' => 'Example'])->assertOk();
        self::assertSame('legal.entity.updated', AuditLog::query()->latest('id')->value('action'));
    }

    /**
     * The watcher, broken in each of the ways it is there to find.
     *
     * It sits in the base class of every test, so if it ever stopped noticing, nothing would fail.
     */
    #[Test]
    public function the_watcher_notices_a_silent_write_a_nameless_entry_and_a_copied_sentence(): void
    {
        $risk = fn (string $title): LegalRisk => LegalRisk::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'title' => $title, 'title_ar' => 'خطر', 'description' => 'Invented', 'description_ar' => 'تجربة', 'recorded_at' => now(),
            'severity' => RiskVocabulary::LOW, 'likelihood' => RiskVocabulary::RARE, 'provenance' => 'observed', 'detected_on' => '2026-06-01',
        ]);
        $log = $this->app->make(AuditLogger::class);

        $ways = [
            'silent' => [static fn (Request $r) => $risk($r->string('title')->value()), 'nothing says so'],
            'nameless' => [static fn (Request $r) => [$risk($r->string('title')->value()), $log->log('legal.risk_recorded')], 'no entry names it'],
            'copied' => [static fn (Request $r) => $log->log('legal.risk_recorded', $risk($r->string('title')->value()), context: ['said' => $r->string('title')->value()]), 'copied what somebody wrote in "title"'],
            'moved' => [static fn () => tap(LegalRisk::query()->withoutLegalEntityScope()->firstOrFail(), static fn (LegalRisk $row) => $row->update(['severity' => RiskVocabulary::HIGH])), 'nothing says so'],
            'gone' => [static fn () => [$log->log('legal.risk_recorded'), LegalRisk::query()->withoutLegalEntityScope()->firstOrFail()->delete()], 'no entry names it'],
            'proper' => [static fn (Request $r) => $log->log('legal.risk_recorded', $risk($r->string('title')->value())), null],
            'read' => [static fn () => LegalRisk::query()->withoutLegalEntityScope()->count(), null],
        ];

        foreach ($ways as $way => [$does, $finding]) {
            Route::middleware('api')->post("/api/v1/legal/watched-{$way}", static function (Request $request) use ($does): array {
                $does($request);

                return ['done' => true];
            })->name("api.v1.legal.watched.{$way}");

            $this->untraced = [];
            $this->actingAs($this->clerk)->postJson("/api/v1/legal/watched-{$way}", ['title' => self::WORDS])->assertOk();

            $finding === null
                ? self::assertSame([], $this->untraced, $way)
                : self::assertStringContainsString($finding, implode(' ', $this->untraced), $way);
        }

        $this->untraced = [];
    }

    // ── What the acts are made of ────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $body */
    private function asClerk(string $verb, string $path, array $body = []): TestResponse
    {
        return $this->actingAs($this->clerk)->json($verb, rtrim("/api/v1/legal/entities/{$this->entity->id}/{$path}", '/'), $body);
    }

    /** Somebody else agrees to what was asked for, and the number of their approval. */
    private function agreed(TestResponse $asked, ?string $qualification = null): int
    {
        $id = (int) $asked->assertStatus(202)->json('data.approval_id');
        $digest = Approval::query()->withoutGlobalScopes()->findOrFail($id)->payload_digest;
        $this->actingAs($this->approver)->postJson("/api/v1/legal/approvals/{$id}/approval", array_filter(['seen_digest' => $digest, 'qualification' => $qualification]))->assertOk();

        return $id;
    }

    /** @param  array<string, mixed>  $with */
    private function draft(array $with = []): int
    {
        return (int) $this->asClerk('post', 'governance-acts', $this->act($with))->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $with */
    private function recorded(array $with = []): int
    {
        $act = $this->draft($with);
        $approval = $this->agreed($this->asClerk('post', "governance-acts/{$act}/recording"));
        $this->asClerk('post', "governance-acts/{$act}/record", ['approval_id' => $approval])->assertOk();

        return $act;
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function act(array $with = []): array
    {
        return [
            'kind' => GovernanceActKind::INCORPORATION, 'title' => self::WORDS, 'particulars' => ['jurisdiction' => 'Dubai', 'entity_form' => 'LLC'],
            'decided_by_body' => 'board', 'decision_mode' => 'meeting', 'decided_on' => '2026-03-04', ...$with,
        ];
    }

    /** @return array<string, mixed> */
    private function certificate(): array
    {
        return [
            'outcome' => 'registered', 'external_party' => 'Department of Examples', 'requirement' => 'required', 'filed_on' => '2026-03-10',
            'registered_on' => '2026-03-18', 'authority_reference' => 'CR-2026-1', 'instrument_kind' => 'certificate',
        ];
    }

    private function aCase(string $title): int
    {
        return (int) $this->asClerk('post', 'cases', $this->caseAbout($title))->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> */
    private function caseAbout(string $title): array
    {
        return [
            'type' => CaseVocabulary::DISPUTE, 'forum' => CaseVocabulary::BETWEEN_THE_PARTIES, 'posture' => CaseVocabulary::BROUGHT_AGAINST_US,
            'title' => $title, 'title_ar' => 'قضية', 'description' => 'Invented for a test', 'description_ar' => 'مثال للاختبار',
        ];
    }

    /** @return list<string> what the trail says of one record, in order, leaving out the approvals */
    private function trailOf(int $record): array
    {
        return AuditLog::query()->where('subject_id', (string) $record)->where('action', 'not like', 'legal.approval.%')->orderBy('id')->pluck('action')
            ->filter(static fn (string $action): bool => $action !== 'legal.document.recorded')->values()->all();
    }
}
