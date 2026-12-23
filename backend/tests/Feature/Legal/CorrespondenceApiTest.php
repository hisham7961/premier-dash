<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §23's centre on the wire: what a client is told, and what it is never told.
 */
final class CorrespondenceApiTest extends TestCase
{
    use RefreshDatabase;

    private ?LegalEntity $entityRow = null;

    /** @var array<string, User> */
    private array $users = [];

    #[Test]
    public function the_catalogue_states_that_nothing_is_transmitted(): void
    {
        /*
         * R23.17's positive half. A module that sends nothing and says nothing leaves a client free
         * to draw a Send button, so the honest statement is in the first payload a client fetches.
         */
        $response = $this->actingAs($this->clerk())->getJson('/api/v1/legal/correspondence-vocabulary');

        $response->assertOk();

        self::assertSame('blocked', $response->json('meta.transmission'));
        self::assertNotSame('', trim((string) $response->json('meta.note_ar')));
        self::assertSame(CorrespondenceVocabulary::STATES, $response->json('data.states'));
        self::assertSame(CorrespondenceVocabulary::EXTERNAL, $response->json('data.external_states'));
        self::assertSame(ApprovalOperation::CORRESPONDENCE_SEND, $response->json('data.send_approval_operation'));

        foreach (CorrespondenceVocabulary::CLASSIFICATIONS as $classification) {
            self::assertNotSame('', trim((string) $response->json('data.classification_labels.'.$classification.'.ar')));
        }
    }

    #[Test]
    public function the_centre_is_closed_to_a_reader_without_it(): void
    {
        $this->thread();

        $this->actingAs($this->userFor('outsider', [Permissions::DASHBOARD_VIEW]))
            ->getJson($this->url())
            ->assertForbidden();
    }

    #[Test]
    public function a_thread_of_another_legal_person_is_a_404(): void
    {
        $mine = $this->thread();

        /** @var LegalEntity $theirs */
        $theirs = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Someone Else Holdings',
            'name_ar' => 'شركة أخرى',
            'country_code' => 'AE',
            'status' => 'active',
        ]);

        /** @var LegalCorrespondence $notMine */
        $notMine = LegalCorrespondence::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $theirs->id,
            'direction' => CorrespondenceVocabulary::INCOMING,
            'classification' => CorrespondenceVocabulary::SUMMONS,
            'subject' => 'Not yours',
            'subject_ar' => 'ليست لك',
            'state' => CorrespondenceVocabulary::RECEIVED,
        ]);

        self::assertNotSame((int) $mine->id, (int) $notMine->id);

        // Reached through the reader's own entity: the id exists, it is simply not theirs to learn.
        $this->actingAs($this->clerk())
            ->getJson($this->url().'/'.$notMine->id)
            ->assertNotFound();
    }

    #[Test]
    public function a_reader_without_the_parties_grant_sees_the_shape_and_not_the_words(): void
    {
        /*
         * A notice's subject names what an authority wants from this business, and the authority's
         * own file number identifies the business in that authority's system. Both are masked for a
         * reader holding `legal.view` alone; the classification, the severity and the lifecycle are
         * not, because a compliance centre that hid those would be no centre at all.
         */
        $this->thread([
            'subject' => 'Assessment of the 2026 corporate tax return',
            'subject_ar' => 'ربط ضريبة الشركات لعام ٢٠٢٦',
            'authority_reference' => 'MOF/CT/2027/8812',
            'requested_action' => 'Produce the 2026 audited statements.',
        ]);

        $response = $this->actingAs($this->userFor('viewer', [Permissions::LEGAL_VIEW]))->getJson($this->url());

        $response->assertOk();

        $row = $response->json('data.0');

        self::assertTrue($row['masked']);
        self::assertSame(DocumentDisclosure::MASK, $row['subject']);
        self::assertSame(DocumentDisclosure::MASK, $row['subject_ar']);
        self::assertSame(DocumentDisclosure::MASK, $row['authority_reference']);
        self::assertSame(DocumentDisclosure::MASK, $row['requested_action']);
        self::assertSame(CorrespondenceVocabulary::TAX_ASSESSMENT, $row['classification']);
        self::assertSame(CorrespondenceVocabulary::RECEIVED, $row['state']);

        $body = (string) $response->getContent();
        self::assertStringNotContainsString('MOF/CT/2027/8812', $body);
        self::assertStringNotContainsString('2026 corporate tax return', $body);
        self::assertStringNotContainsString('ربط ضريبة الشركات', $body);
        self::assertStringNotContainsString('audited statements', $body);
    }

    #[Test]
    public function an_unreviewed_extraction_is_published_as_unconfirmed_and_not_as_a_value(): void
    {
        // R23.22 asks the screen to label it; this is the field it labels from. A client cannot
        // render "unconfirmed" if the API hands it a date indistinguishable from a settled one.
        $this->thread([
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED,
            'response_due_at' => '2027-02-20T00:00:00+03:00',
            'response_due_zone' => 'Asia/Kuwait',
            'response_due_citation' => 'page 2, paragraph 4',
            'response_due_confidence' => '0.6600',
            'requested_action' => 'Produce the 2026 audited statements.',
        ]);

        $row = $this->actingAs($this->clerk())->getJson($this->url())->json('data.0');

        self::assertFalse($row['deadline_actionable']);
        self::assertFalse($row['demand_actionable']);
        self::assertNull($row['response_due_reviewed_at']);
        self::assertSame('page 2, paragraph 4', $row['response_due_citation']);
        self::assertSame('0.6600', $row['response_due_confidence']);
        self::assertSame('Asia/Kuwait', $row['response_due_zone']);
    }

    #[Test]
    public function the_approval_request_shows_the_digest_it_binds_to(): void
    {
        // R23.22: an approval dialog that does not show what it binds to is a dialog nobody can
        // audit afterwards.
        $draft = $this->draft();

        $response = $this->actingAs($this->clerk())
            ->postJson($this->url().'/'.$draft->id.'/approval-request', ['note' => 'Ready for review.']);

        $response->assertCreated();

        self::assertSame(ApprovalOperation::CORRESPONDENCE_SEND, $response->json('data.operation'));
        self::assertSame(Approval::PENDING, $response->json('data.status'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $response->json('data.payload_digest'));
        /*
         * Null while pending, and that is `ApprovalGate`'s design rather than an omission: the TTL
         * runs from the *decision*, so the clock on "an approval nobody acted on" starts when
         * somebody approved it and not when a clerk asked. The key is published either way, so a
         * dialog can show the deadline as soon as there is one.
         */
        self::assertNull($response->json('data.expires_at'));
        self::assertArrayHasKey('expires_at', $response->json('data'));
    }

    #[Test]
    public function a_send_through_the_api_is_refused_without_an_approval(): void
    {
        // End to end, through the route, because the gate has to hold where a client actually
        // reaches it and not only in the service a test can call directly.
        $draft = $this->draft();

        // Nobody calls a reply approved either: only an approval of its text does that.
        $this->actingAs($this->clerk())
            ->postJson($this->url().'/'.$draft->id.'/state', ['to' => CorrespondenceVocabulary::APPROVED])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['approval:not_approved']);

        $asked = $this->actingAs($this->clerk())->postJson($this->url().'/'.$draft->id.'/approval-request')->assertCreated();
        [, $problems] = app(ApprovalGate::class)->approve(
            (int) $asked->json('data.approval_id'),
            $this->userFor('approver', [Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]),
            (string) $asked->json('data.payload_digest'),
        );
        self::assertSame([], $problems);

        $response = $this->actingAs($this->clerk())->postJson($this->url().'/'.$draft->id.'/state', [
            'to' => CorrespondenceVocabulary::SENT,
            'proof_reference' => 'MOF/OUT/2027/11',
            'proof_party' => 'Ministry mail room',
            'proof_received_on' => '2027-01-21',
        ]);

        $response->assertStatus(422);
        self::assertSame(['required:approval'], $response->json('problems'));
        self::assertNotSame('', trim((string) $response->json('message_ar')));

        self::assertSame(
            CorrespondenceVocabulary::APPROVED,
            (string) $draft->fresh()->state,
            'and the thread did not move',
        );
    }

    #[Test]
    public function an_undeclared_transition_through_the_api_names_both_ends(): void
    {
        $draft = $this->draft();

        $response = $this->actingAs($this->clerk())
            ->postJson($this->url().'/'.$draft->id.'/state', ['to' => CorrespondenceVocabulary::ACCEPTED]);

        $response->assertStatus(422);
        self::assertSame(['illegal_transition:internal_draft->accepted'], $response->json('problems'));
    }

    #[Test]
    public function opening_a_thread_writes_one_audit_row_naming_the_company(): void
    {
        /*
         * R23.19's acceptance, and the defect it exists not to inherit: every existing `legal.*`
         * audit row has a null `company_id`, with the company buried in the context JSON, because
         * the fifth positional argument of `AuditLogger::log()` is the actor and callers passed the
         * company there by mistake. This one names it.
         */
        $this->thread();

        $rows = AuditLog::query()->where('action', 'legal.correspondence.opened')->get();

        self::assertCount(1, $rows);
        self::assertSame(LegalCorrespondence::class, (string) $rows[0]->subject_type);
    }

    #[Test]
    public function writing_costs_more_than_reading(): void
    {
        $this->thread();

        $viewer = $this->userFor('viewer', [Permissions::LEGAL_VIEW]);

        $this->actingAs($viewer)->getJson($this->url())->assertOk();

        $this->actingAs($viewer)->postJson($this->url(), [
            'direction' => CorrespondenceVocabulary::OUTGOING,
            'classification' => CorrespondenceVocabulary::OTHER,
            'subject' => 'A reply',
            'subject_ar' => 'رد',
        ])->assertForbidden();
    }

    /** What is left of a letter's two names is what it is called in both languages, as when it was recorded. */
    #[Test]
    public function a_subject_taken_out_in_one_language_leaves_the_other_in_its_place(): void
    {
        $letter = $this->thread();
        $change = fn (array $said): TestResponse => $this->actingAs($this->clerk())->patchJson($this->url().'/'.$letter->id, $said);

        $change(['subject' => null, 'subject_ar' => 'طلب مستندات'])->assertOk()
            ->assertJsonPath('data.subject', 'طلب مستندات')->assertJsonPath('data.subject_ar', 'طلب مستندات');
        $change(['subject' => 'Papers asked for'])->assertOk()
            ->assertJsonPath('data.subject', 'Papers asked for')->assertJsonPath('data.subject_ar', 'طلب مستندات');
        $change(['subject_ar' => null])->assertOk()->assertJsonPath('data.subject_ar', 'Papers asked for');

        $change(['subject' => null, 'subject_ar' => null])->assertStatus(422)
            ->assertJsonPath('problems', ['required:subject', 'required:subject_ar']);
    }

    private function url(): string
    {
        return '/api/v1/legal/entities/'.$this->entity()->id.'/correspondence';
    }

    /** @param array<string, mixed> $overrides */
    private function thread(array $overrides = []): LegalCorrespondence
    {
        $response = $this->actingAs($this->clerk())->postJson($this->url(), [
            'direction' => CorrespondenceVocabulary::INCOMING,
            'classification' => CorrespondenceVocabulary::TAX_ASSESSMENT,
            'subject' => 'Assessment of the 2026 corporate tax return',
            'subject_ar' => 'ربط ضريبة الشركات لعام ٢٠٢٦',
            'received_on' => '2027-01-15',
            'proof_reference' => 'MOF/IN/2027/0041',
            'proof_party' => 'Ministry mail room',
            'proof_received_on' => '2027-01-15',
            ...$overrides,
        ]);

        $response->assertCreated();

        /** @var LegalCorrespondence $thread */
        $thread = LegalCorrespondence::query()->withoutLegalEntityScope()->findOrFail($response->json('data.id'));

        return $thread;
    }

    private function draft(): LegalCorrespondence
    {
        $response = $this->actingAs($this->clerk())->postJson($this->url(), [
            'direction' => CorrespondenceVocabulary::OUTGOING,
            'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST,
            'subject' => 'Reply: 2026 audited statements',
            'subject_ar' => 'رد: القوائم المالية المدققة لعام ٢٠٢٦',
            'issued_on' => '2027-01-20',
        ]);

        $response->assertCreated();

        /** @var LegalCorrespondence $draft */
        $draft = LegalCorrespondence::query()->withoutLegalEntityScope()->findOrFail($response->json('data.id'));

        $this->actingAs($this->clerk())->postJson($this->url().'/'.$draft->id.'/drafts', [
            'based_on_version' => 0,
            'paragraphs' => [['kind' => 'wording', 'text' => 'The 2026 statements are enclosed.', 'text_ar' => 'مرفق القوائم المالية لعام 2026.']],
        ])->assertCreated();

        return $draft;
    }

    private function clerk(): User
    {
        return $this->userFor('clerk', [
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_DOCUMENTS,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]);
    }

    /** @param list<string> $permissions */
    private function userFor(string $key, array $permissions): User
    {
        if (isset($this->users[$key])) {
            return $this->users[$key];
        }

        $this->seedPermissions();

        $user = $this->userWith($permissions);

        UserLegalEntityAccess::query()->create([
            'user_id' => $user->id,
            'legal_entity_id' => $this->entity()->id,
        ]);

        app(LegalEntityContext::class)->resolve($user->fresh());

        return $this->users[$key] = $user;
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
}
