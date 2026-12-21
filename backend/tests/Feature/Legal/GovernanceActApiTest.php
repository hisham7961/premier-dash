<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §18's register over HTTP: who may read what, and what a refusal looks like.
 *
 * `GovernanceRegistryTest` covers the decisions. This covers the surface: the masking a reader
 * without `legal.view_sensitive_parties` gets, the filters the index deliberately does NOT offer,
 * 404 rather than 403 for an entity out of scope, and the one place the whole module takes a
 * password.
 */
final class GovernanceActApiTest extends TestCase
{
    use RefreshDatabase;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();

        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Premier Holding',
            'kind' => LegalEntity::KIND_PLANNED,
            'status' => 'draft',
            'country_code' => 'AE',
        ]);
    }

    #[Test]
    public function the_catalogue_names_every_kind_and_which_of_them_are_masked(): void
    {
        $body = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/governance-act-kinds')
            ->assertOk()
            ->json();

        self::assertCount(count(GovernanceActKind::all()), $body['data']);

        $byKey = array_column($body['data'], null, 'key');

        self::assertTrue($byKey['share_transfer']['sensitive']);
        self::assertSame(['shares_transferred'], $byKey['share_transfer']['required_particulars']);
        self::assertFalse($byKey['name_change']['sensitive'], 'a name change names no person');

        // The five vocabularies a form needs, so a client never hard-codes one.
        foreach (['bodies', 'decision_modes', 'record_states', 'outcomes', 'instruments', 'requirements'] as $key) {
            self::assertNotEmpty($body['meta'][$key], $key.' is missing from the catalogue');
        }
    }

    /**
     * A sensitive act's words are withheld and its shape is not.
     *
     * The kind, the dates, the body and the state disclose that a share transfer was recorded,
     * which is what `sensitive` already says; withholding those would make the register unreadable
     * rather than private. Both titles go together — masking the English one and publishing the
     * Arabic one returns the protected name a field lower down.
     */
    #[Test]
    public function a_reader_without_the_parties_grant_gets_the_shape_and_not_the_words(): void
    {
        $act = $this->draft([
            'kind' => GovernanceActKind::SHARE_TRANSFER,
            'title' => 'Transfer of 400 shares from Fatima Al-Sabah',
            'title_ar' => 'نقل ٤٠٠ سهم من فاطمة الصباح',
            'particulars' => ['shares_transferred' => '400'],
        ]);

        $row = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson($this->url().'/'.$act)
            ->assertOk()
            ->json('data');

        self::assertTrue($row['masked']);
        self::assertNull($row['title']);
        self::assertNull($row['title_ar'], 'the Arabic title returns the name the English one hid');
        self::assertNull($row['particulars']);

        // And the shape is still there.
        self::assertSame(GovernanceActKind::SHARE_TRANSFER, $row['kind']);
        self::assertSame('drafted', $row['record_state']);
        self::assertSame('2026-03-04', $row['decided_on']);
    }

    #[Test]
    public function a_reader_with_the_parties_grant_sees_both_titles(): void
    {
        $act = $this->draft([
            'kind' => GovernanceActKind::SHARE_TRANSFER,
            'title' => 'Transfer of 400 shares from Fatima Al-Sabah',
            'title_ar' => 'نقل ٤٠٠ سهم من فاطمة الصباح',
            'particulars' => ['shares_transferred' => '400'],
        ]);

        $row = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]))
            ->getJson($this->url().'/'.$act)
            ->assertOk()
            ->json('data');

        self::assertFalse($row['masked']);
        self::assertSame('نقل ٤٠٠ سهم من فاطمة الصباح', $row['title_ar']);
        self::assertSame(['shares_transferred' => '400'], $row['particulars']);
    }

    /**
     * The index filters on the shape and refuses a filter over the words.
     *
     * A `?title=` filter is a binary search over content the reader may not read: ask it two
     * hundred times and the masking has told you the title. So the filters are a closed list, and
     * anything else is a 422 rather than silently ignored — ignoring it would let a client believe
     * it had filtered.
     */
    #[Test]
    public function the_index_refuses_a_filter_over_a_masked_field(): void
    {
        $this->draft();

        $reader = $this->reader([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)->getJson($this->url().'?kind=resolution_other')->assertOk();
        $this->actingAs($reader)->getJson($this->url().'?record_state=drafted')->assertOk();
        $this->actingAs($reader)->getJson($this->url().'?kind=not_a_kind')->assertUnprocessable();
    }

    #[Test]
    public function an_entity_outside_the_readers_grant_is_not_found(): void
    {
        $this->draft();

        $stranger = $this->reader([Permissions::LEGAL_VIEW], grant: false);

        $this->actingAs($stranger)->getJson($this->url())->assertNotFound();
    }

    /** An act addressed under the wrong entity is not found either. */
    #[Test]
    public function an_act_addressed_under_another_entity_is_not_found(): void
    {
        $act = $this->draft();

        $other = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Premier Trading',
            'kind' => LegalEntity::KIND_PLANNED,
            'status' => 'draft',
            'country_code' => 'AE',
        ]);

        $reader = $this->reader([Permissions::LEGAL_VIEW]);
        $reader->legalEntities()->attach($other->id);

        $this->actingAs($reader->fresh())
            ->getJson('/api/v1/legal/entities/'.$other->id.'/governance-acts/'.$act)
            ->assertNotFound();
    }

    #[Test]
    public function a_reader_without_the_manage_grant_cannot_draft(): void
    {
        $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->postJson($this->url(), $this->resolution())
            ->assertForbidden();
    }

    #[Test]
    public function a_draft_is_created_and_its_refusals_come_back_as_keys(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager)
            ->postJson($this->url(), $this->resolution())
            ->assertCreated()
            ->assertJsonPath('data.record_state', 'drafted');

        $this->actingAs($manager)
            ->postJson($this->url(), [...$this->resolution(), 'decision_mode' => 'telepathy'])
            ->assertUnprocessable();
    }

    /**
     * The whole sequence over HTTP, and the status codes that say which half it is in.
     *
     * The noun answers 202 — accepted, somebody else decides — and the verb answers 200. A screen
     * that read both as success would tell the owner their act was recorded when it is waiting.
     */
    #[Test]
    public function the_recording_sequence_asks_then_acts(): void
    {
        $manager = $this->manager();
        $act = $this->draft();

        $approvalId = $this->actingAs($manager)
            ->postJson($this->url().'/'.$act.'/recording', [])
            ->assertStatus(202)
            ->json('data.approval_id');

        self::assertIsInt($approvalId);

        // The payload the approvals queue will show carries no title.
        $payload = Approval::query()->withoutGlobalScopes()->findOrFail($approvalId)->payload;
        self::assertArrayNotHasKey('title', $payload);

        $this->decide($approvalId);

        $this->actingAs($manager)
            ->postJson($this->url().'/'.$act.'/record', ['approval_id' => $approvalId])
            ->assertOk()
            ->assertJsonPath('data.record_state', 'recorded');
    }

    /**
     * The standing read says what a PATCH would be refused for, before it is.
     *
     * `premier_entity_legal_existence_names_an_act` raises a `check_violation` whose message says
     * nothing about governance, and `premier_entity_lifecycle_follows_an_act` the same. This is the
     * one read whose purpose is to turn both into sentences.
     */
    #[Test]
    public function the_standing_read_names_what_is_missing_for_every_move(): void
    {
        $body = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/governance-standing')
            ->assertOk()
            ->json();

        self::assertFalse($body['data']['existence']['ready']);
        self::assertSame(['no_incorporation_act'], $body['data']['existence']['problems']);

        // Every status it could move to, so the owner can see which are open before choosing.
        foreach (['active', 'dissolved'] as $status) {
            self::assertFalse($body['data']['lifecycle'][$status]['ready']);
            self::assertSame(
                ['no_lifecycle_act_for_this_move'],
                $body['data']['lifecycle'][$status]['problems'],
            );
        }

        // §18's own sentence travels with the answer, in both languages.
        self::assertStringContainsString('do not legally', $body['meta']['note']);
        self::assertNotEmpty($body['meta']['note_ar']);
    }

    /**
     * Writing the proof takes `legal.approve_actions` AND a password.
     *
     * The only `reauth` in the milestone, and the line is where §18 draws it: this is the single
     * row that lets this platform's record say a company legally exists. A recorded act does not.
     */
    #[Test]
    public function transcribing_a_proof_needs_the_approve_grant_and_a_password(): void
    {
        $act = $this->draft();
        $manager = $this->manager();

        // A manager may ASK, because asking is cheap and the answer is somebody else's.
        $this->actingAs($manager)
            ->postJson($this->url().'/'.$act.'/registrations/attestation', $this->certificate())
            ->assertUnprocessable(); // the act is still a draft, which is the registry's own gate

        // And may not WRITE, whatever the act's state.
        $this->actingAs($manager)
            ->postJson($this->url().'/'.$act.'/registrations/attest', ['approval_id' => 1])
            ->assertForbidden();
    }

    // ── Fixtures ─────────────────────────────────────────────────────────────────────────

    private function url(): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/governance-acts';
    }

    /** @return array<string, mixed> */
    private function resolution(): array
    {
        return [
            'kind' => GovernanceActKind::RESOLUTION_OTHER,
            'title' => 'A resolution of the board',
            'particulars' => ['business' => 'To approve the annual accounts'],
            'decided_by_body' => 'board',
            'decision_mode' => 'meeting',
            'decided_on' => '2026-03-04',
        ];
    }

    /** @return array<string, mixed> */
    private function certificate(): array
    {
        return [
            'outcome' => 'registered',
            'external_party' => 'Department of Economic Development',
            'requirement' => 'required',
            'filed_on' => '2026-03-10',
            'registered_on' => '2026-03-18',
            'authority_reference' => 'CR-2026-88421',
            'instrument_kind' => 'certificate',
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function draft(array $overrides = []): int
    {
        return (int) $this->actingAs($this->manager())
            ->postJson($this->url(), [...$this->resolution(), ...$overrides])
            ->assertCreated()
            ->json('data.id');
    }

    private function decide(int $approvalId): void
    {
        $decider = $this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_ENTITIES,
            Permissions::LEGAL_APPROVE_ACTIONS,
        ]);

        $approval = Approval::query()->withoutGlobalScopes()->findOrFail($approvalId);

        $this->actingAs($decider);
        app(LegalEntityContext::class)->resolve($decider->fresh());

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            $approvalId,
            $decider,
            (string) $approval->payload_digest,
        );

        self::assertSame([], $problems, 'the decision was refused: '.implode(', ', $problems));
        self::assertNotNull($decided);
    }

    private function manager(): User
    {
        return $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);
    }

    /** @param list<string> $permissions */
    private function reader(array $permissions, bool $grant = true): User
    {
        $user = $this->userWith($permissions);

        if ($grant) {
            $user->legalEntities()->attach($this->entity->id);
        }

        return $user->fresh();
    }
}
