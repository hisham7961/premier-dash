<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * Deciding an approval — V4 §4, and the repair of a defect that made the whole legal engine inert.
 *
 * `ApprovalGate` could approve, reject and withdraw from the day M1 landed, and **nothing called
 * any of them**. Three routes spend an approval — accept a source version, publish a pack
 * version, activate a rule version — and `consume()` refuses with `not_approved` unless the row
 * is approved. So on a real installation a curator raised a request, watched it sit `pending`,
 * and never put a rule in force; and every engine built above the registry reads only *active*
 * versions, so obligations, deadlines, the tax position, the rate decision and the registration
 * thresholds would all have answered "no approved rule" for ever.
 *
 * The first test here is the one that was impossible before, and it is deliberately end to end:
 * raise, decide, spend, and watch the rule become active **through HTTP only**. Every other
 * fixture in this suite reaches into the gate from PHP, which no HTTP caller can do — which is
 * precisely why the suite was green while the product was broken.
 *
 * The rest hold §4's four properties: the digest invalidates a stale decision, the authority is
 * the operation's own and not the route's, a decision is a transition and not an edit, and
 * approving is not acting.
 */
final class LegalApprovalApiTest extends TestCase
{
    use BuildsAnApprovedRule, RefreshDatabase;

    private Company $company;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->company = $company;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    #[Test]
    public function a_rule_can_now_be_put_in_force_through_http_alone(): void
    {
        // Reviewed and cited and nothing more: the state the product could never get out of.
        $version = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '5', 'unit' => 'percent'],
            key: 'vat.standard',
            packCode: 'AE.vat',
            activate: false,
            publish: false,
        );
        $rule = $version->rule;

        $curator = $this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_JURISDICTIONS,
            Permissions::LEGAL_APPROVE_RULES,
        ]);

        // The curator asks for activation. Before this milestone the story stopped here for ever.
        $this->actingAs($curator)
            ->postJson("/api/v1/legal/packs/{$rule->country_pack_id}/rules/{$rule->id}/versions/{$version->id}/activation")
            ->assertSuccessful();

        $pending = $this->actingAs($curator)->getJson('/api/v1/legal/approvals?status=pending')
            ->assertOk()->json('data');

        self::assertCount(1, $pending, 'the activation request should be waiting in the queue');
        self::assertSame(ApprovalOperation::RULE_ACTIVATE, $pending[0]['operation']);
        self::assertTrue($pending[0]['may_decide']);

        // The decision, against the digest the queue showed.
        $this->actingAs($curator)
            ->postJson("/api/v1/legal/approvals/{$pending[0]['id']}/approval", [
                'seen_digest' => $pending[0]['payload_digest'],
                'qualification' => 'Head of tax, licensed in the United Arab Emirates',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Approval::APPROVED);

        // And only now can the act be performed, naming the approval it spends. This is the
        // request that answered `not_approved` for ever.
        $this->actingAs($curator)
            ->postJson(
                "/api/v1/legal/packs/{$rule->country_pack_id}/rules/{$rule->id}/versions/{$version->id}/activate",
                ['approval_id' => $pending[0]['id']],
            )
            ->assertSuccessful();

        self::assertSame(
            LegalRuleVersion::ACTIVE,
            LegalRuleVersion::query()->findOrFail($version->id)->status,
            'the whole point: a rule version can reach `active` without anybody touching PHP',
        );
    }

    #[Test]
    public function every_decision_and_every_attempt_that_was_turned_away_is_on_the_audit_trail(): void
    {
        $asker = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]);
        $decider = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]);
        $bystander = $this->reader([Permissions::LEGAL_VIEW]);
        $this->contextFor($asker);

        $waiting = fn (string $letter): Approval => tap(app(ApprovalGate::class)->request(
            operation: ApprovalOperation::DOCUMENT_SHARE_EXTERNAL,
            by: $asker,
            payload: ['paper' => $letter],
            companyId: (int) $this->company->id,
        )[0], fn (?Approval $row) => self::assertNotNull($row));

        [$agreed, $declined, $kept] = [$waiting('one'), $waiting('two'), $waiting('three')];
        $seen = static fn (Approval $row): array => ['seen_digest' => $row->payload_digest];

        $this->actingAs($decider)->postJson("/api/v1/legal/approvals/{$agreed->id}/approval", $seen($agreed))->assertOk();
        $this->actingAs($decider)->postJson("/api/v1/legal/approvals/{$declined->id}/refusal", $seen($declined))->assertOk();
        $this->actingAs($bystander)->postJson("/api/v1/legal/approvals/{$kept->id}/approval", $seen($kept))->assertForbidden();
        $this->actingAs($asker)->postJson("/api/v1/legal/approvals/{$kept->id}/withdrawal")->assertOk();

        $rows = AuditLog::query()->where('action', 'like', 'legal.approval.%')->orderBy('id')->get();

        self::assertSame([
            ['legal.approval.requested', (int) $asker->id, (string) $agreed->id],
            ['legal.approval.requested', (int) $asker->id, (string) $declined->id],
            ['legal.approval.requested', (int) $asker->id, (string) $kept->id],
            ['legal.approval.granted', (int) $decider->id, (string) $agreed->id],
            ['legal.approval.refused', (int) $decider->id, (string) $declined->id],
            ['legal.approval.decision_refused', (int) $bystander->id, (string) $kept->id],
            ['legal.approval.withdrawn', (int) $asker->id, (string) $kept->id],
        ], $rows->map(static fn (AuditLog $row): array => [$row->action, (int) $row->user_id, (string) $row->subject_id])->all());
        self::assertSame([(int) $this->company->id], $rows->pluck('company_id')->unique()->values()->all());
        self::assertSame([['not_permitted'], Approval::APPROVED], [$rows[5]->context['problems'], $rows[5]->context['attempted']]);

        // Using it is an act of its own, and so is trying to use it twice.
        $gate = app(ApprovalGate::class);
        $use = static fn (): array => $gate->consume(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, (int) $agreed->id, $asker, ['paper' => 'one'])[1];
        self::assertSame([], $use());
        self::assertSame(['already_consumed'], $use());
        $spent = AuditLog::query()->where('subject_id', (string) $agreed->id)->orderByDesc('id')->limit(2)->get();
        self::assertSame(['legal.approval.decision_refused', 'legal.approval.used'], $spent->pluck('action')->all());
        self::assertSame(['used', ['already_consumed']], [$spent[0]->context['attempted'], $spent[0]->context['problems']]);
    }

    #[Test]
    public function rewriting_a_rule_declarations_after_the_approval_invalidates_it(): void
    {
        // §4: "Bind approvals to exact immutable payload hashes; changes invalidate approval." Until
        // M5c the binding covered `expression` alone — `expression_digest` is a digest of the
        // expression, `activationPayload()` carried no digest of `inputs`, and the freeze trigger
        // protects `inputs` only once a version is already `active`. So a curator could have an
        // activation approved and then change what the rule asks about the business, with the
        // digest the approver signed unchanged.
        $version = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '5', 'unit' => 'percent'],
            key: 'vat.standard',
            packCode: 'AE.vat',
            expression: ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
            inputs: ['activity' => ['type' => 'string', 'source' => 'fact', 'fact_key' => LegalFactKey::LICENSED_ACTIVITY]],
            activate: false,
            publish: false,
        );
        $rule = $version->rule;

        $curator = $this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_JURISDICTIONS,
            Permissions::LEGAL_APPROVE_RULES,
        ]);

        $this->actingAs($curator)
            ->postJson("/api/v1/legal/packs/{$rule->country_pack_id}/rules/{$rule->id}/versions/{$version->id}/activation")
            ->assertSuccessful();

        $pending = $this->actingAs($curator)->getJson('/api/v1/legal/approvals?status=pending')
            ->assertOk()->json('data');

        $this->actingAs($curator)
            ->postJson("/api/v1/legal/approvals/{$pending[0]['id']}/approval", [
                'seen_digest' => $pending[0]['payload_digest'],
                'qualification' => 'Head of tax, licensed in the United Arab Emirates',
            ])
            ->assertOk();

        // The declarations are rewritten to ask about a different fact of the business. The
        // expression is untouched, so `expression_digest` still matches and `digestMatches()` is
        // still true — the whole point.
        $inputs = is_array($version->inputs) ? $version->inputs : [];
        $first = (string) array_key_first($inputs);
        $inputs[$first]['fact_key'] = LegalFactKey::ACTUAL_ACTIVITY;

        LegalRuleVersion::query()->whereKey($version->id)->update(['inputs' => $inputs]);

        // And the approval no longer covers it.
        $this->actingAs($curator)
            ->postJson(
                "/api/v1/legal/packs/{$rule->country_pack_id}/rules/{$rule->id}/versions/{$version->id}/activate",
                ['approval_id' => $pending[0]['id']],
            )
            ->assertStatus(422)
            ->assertJsonFragment(['digest_mismatch']);

        self::assertNotSame(
            LegalRuleVersion::ACTIVE,
            LegalRuleVersion::query()->findOrFail($version->id)->status,
        );
    }

    #[Test]
    public function a_decision_against_a_payload_the_decider_never_saw_is_refused(): void
    {
        $approver = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $approval = $this->pendingApproval($approver);

        // §4: "changes invalidate approval". A digest from a screen drawn before the payload was
        // corrected names a thing this request no longer is.
        $this->actingAs($approver)
            ->postJson("/api/v1/legal/approvals/{$approval->id}/approval", [
                'seen_digest' => str_repeat('a', 64),
                'qualification' => 'Head of tax',
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'digest_mismatch')
            // Both are named, and both are on the trail.
            ->assertJsonPath('seen_digest', str_repeat('a', 64))
            ->assertJsonPath('payload_digest', $approval->payload_digest);

        $kept = AuditLog::query()->where('action', 'legal.approval.decision_refused')->latest('id')->firstOrFail()->context;
        self::assertSame([str_repeat('a', 64), $approval->payload_digest], [$kept['seen_digest'], $kept['payload_digest']]);

        self::assertSame(
            Approval::PENDING,
            Approval::query()->findOrFail($approval->id)->status,
            'a refused decision leaves the request where it was',
        );
    }

    #[Test]
    public function the_authority_is_the_operations_own_and_not_the_routes(): void
    {
        $approver = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $approval = $this->pendingApproval($approver);

        // A reader who may open the centre and may not activate rules. The route carries no
        // permission of its own, deliberately — a middleware here would be a second, coarser gate
        // that could only disagree with `ApprovalOperation::permissionFor()`.
        $bystander = $this->reader([Permissions::LEGAL_VIEW]);

        $this->actingAs($bystander)
            ->postJson("/api/v1/legal/approvals/{$approval->id}/approval", [
                'seen_digest' => $approval->payload_digest,
                'qualification' => 'Head of tax',
            ])
            ->assertForbidden()
            ->assertJsonPath('problems.0', 'not_permitted');

        // And the queue tells them so rather than hiding the row: something is waiting, and it is
        // not theirs to decide.
        $body = $this->actingAs($bystander)->getJson('/api/v1/legal/approvals')->assertOk()->json();

        self::assertCount(1, $body['data']);
        self::assertFalse($body['data'][0]['may_decide']);
        self::assertSame([], $body['meta']['may_decide']);
    }

    #[Test]
    public function an_operation_that_needs_two_people_refuses_the_person_who_asked(): void
    {
        // `enforcement_activate` is one of the two operations declared `second_person`. The owner
        // is not exempt: dual control is not about authority, it is about a second pair of eyes.
        $owner = $this->userWith([], [(int) $this->company->id], isOwner: true);

        $approval = $this->raise($owner, ApprovalOperation::ENFORCEMENT_ACTIVATE);

        $this->actingAs($owner)
            ->postJson("/api/v1/legal/approvals/{$approval->id}/approval", [
                'seen_digest' => $approval->payload_digest,
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'needs_a_second_person')
            // Somebody other than whom.
            ->assertJsonPath('requested_by', $owner->name);

        // And the queue said so before they pressed it.
        $row = $this->actingAs($owner)->getJson('/api/v1/legal/approvals')->assertOk()->json('data.0');

        self::assertTrue($row['needs_a_second_person']);
        self::assertTrue($row['is_mine']);
        self::assertFalse($row['may_decide'], 'a client must not draw a button the gate will refuse');
    }

    #[Test]
    public function an_operation_that_needs_a_qualified_reviewer_refuses_a_bare_approval(): void
    {
        $approver = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $approval = $this->pendingApproval($approver);

        $this->actingAs($approver)
            ->postJson("/api/v1/legal/approvals/{$approval->id}/approval", [
                'seen_digest' => $approval->payload_digest,
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'needs_a_stated_qualification');
    }

    #[Test]
    public function a_decided_request_cannot_be_decided_again(): void
    {
        $approver = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $approval = $this->pendingApproval($approver);

        $this->actingAs($approver)
            ->postJson("/api/v1/legal/approvals/{$approval->id}/refusal", [
                'seen_digest' => $approval->payload_digest,
                'note' => 'The citation does not support the rate.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', Approval::REJECTED);

        // A decision is a transition, not an edit. Changing one's mind raises a new request.
        $this->actingAs($approver)
            ->postJson("/api/v1/legal/approvals/{$approval->id}/approval", [
                'seen_digest' => $approval->payload_digest,
                'qualification' => 'Head of tax',
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'not_pending');
    }

    #[Test]
    public function the_request_can_be_taken_back_without_a_digest(): void
    {
        $approver = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $approval = $this->pendingApproval($approver);

        // Withdrawing makes no claim about what the payload said, so it needs no digest.
        $this->actingAs($approver)
            ->postJson("/api/v1/legal/approvals/{$approval->id}/withdrawal", ['note' => 'Raised in error.'])
            ->assertOk()
            ->assertJsonPath('data.status', Approval::WITHDRAWN);
    }

    #[Test]
    public function one_request_shows_the_payload_it_is_a_decision_about_and_its_history(): void
    {
        $approver = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $approval = $this->pendingApproval($approver);

        $body = $this->actingAs($approver)
            ->getJson("/api/v1/legal/approvals/{$approval->id}")
            ->assertOk()->json('data');

        // A decision recorded against something the decider could not read is the thing the
        // digest exists to prevent, so the payload is returned in full beside the hash of it.
        self::assertIsArray($body['payload']);
        self::assertSame(ApprovalDigest::of($body['payload']), $body['payload_digest']);

        // The first event is the request, and it names whoever raised it — not the reader
        // looking at it now, who in this fixture is a different person entirely.
        self::assertSame('requested', $body['events'][0]['action']);
        self::assertSame(
            (string) User::query()->findOrFail($approval->requested_by)->name,
            $body['events'][0]['actor'],
        );
    }

    #[Test]
    public function its_history_says_in_words_why_an_attempt_was_turned_away(): void
    {
        $approver = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $approval = $this->pendingApproval($approver);
        $at = "/api/v1/legal/approvals/{$approval->id}";

        $this->actingAs($approver)->postJson($at.'/approval', ['seen_digest' => str_repeat('a', 64)])->assertStatus(422);
        $this->actingAs($approver)->postJson($at.'/refusal', ['seen_digest' => $approval->payload_digest, 'note' => 'The citation does not support the rate.'])->assertOk();

        [, $tried, $refused] = $this->actingAs($approver)->getJson($at)->assertOk()->json('data.events');

        // The gate keeps its reasons as keys. A reader is shown a sentence, in either language, and no key.
        self::assertSame(['refused', null], [$tried['action'], $tried['note']]);
        self::assertSame(['digest_mismatch', 'needs_a_stated_qualification'], array_column($tried['because'], 'code'));

        foreach ($tried['because'] as $why) {
            self::assertMatchesRegularExpression('/^[A-Z][^_]+\.$/', $why['en']);
            self::assertMatchesRegularExpression('/^\p{Arabic}[^_]+\.$/u', $why['ar']);
        }

        // What a person wrote stays as they wrote it.
        self::assertSame(['rejected', 'The citation does not support the rate.', []], [$refused['action'], $refused['note'], $refused['because']]);
    }

    #[Test]
    public function the_payload_goes_to_whoever_may_act_on_it_and_not_to_everyone_who_may_look(): void
    {
        // Found by the design review for the governance acts, in code this milestone's predecessor
        // shipped. `show` served the payload in full behind `legal.view`, and M5a's own reason for
        // putting the queue there — *seeing that something needs a decision is not deciding it* —
        // says nothing about reading what the decision is **about**. Eight of the eleven operations
        // have no caller yet and they include authorising a payment, sharing a document outside the
        // organisation and sending correspondence; their payloads will name a payee, an instrument
        // and a recipient, all of which §5 masks everywhere else.
        $version = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '5', 'unit' => 'percent'],
            key: 'vat.standard',
            packCode: 'AE.vat',
            activate: false,
            publish: false,
        );
        $rule = $version->rule;

        $curator = $this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_JURISDICTIONS,
            Permissions::LEGAL_APPROVE_RULES,
        ]);

        $this->actingAs($curator)
            ->postJson("/api/v1/legal/packs/{$rule->country_pack_id}/rules/{$rule->id}/versions/{$version->id}/activation")
            ->assertSuccessful();

        $id = (int) $this->actingAs($curator)->getJson('/api/v1/legal/approvals?status=pending')
            ->assertOk()->json('data.0.id');

        // The decider, who is also the requester here, reads it whole: without the payload the
        // digest they echo back would be a hash of something they never saw.
        $mine = $this->actingAs($curator)->getJson("/api/v1/legal/approvals/{$id}")->assertOk();
        self::assertNotNull($mine->json('data.payload'));
        self::assertNull($mine->json('data.payload_withheld_because'));

        // A reader who may open the centre and nothing more sees the request and not its contents —
        // withheld by name rather than absent, so it reads as withheld and not as a request about
        // nothing.
        $onlooker = $this->reader([Permissions::LEGAL_VIEW]);

        $theirs = $this->actingAs($onlooker)->getJson("/api/v1/legal/approvals/{$id}")->assertOk();

        self::assertNull($theirs->json('data.payload'));
        self::assertSame(
            'the_operation_is_decided_by_somebody_else',
            $theirs->json('data.payload_withheld_because'),
        );

        // What they do still see is that something is waiting, who asked and what for — which is
        // the whole of what `legal.view` was given the queue for.
        self::assertSame(ApprovalOperation::RULE_ACTIVATE, $theirs->json('data.operation'));
        self::assertSame(Approval::PENDING, $theirs->json('data.status'));
        self::assertNotNull($theirs->json('data.payload_digest'));
        self::assertFalse($theirs->json('data.may_decide'));
    }

    #[Test]
    public function the_requester_reads_their_own_payload_even_when_a_second_person_must_decide(): void
    {
        // The second-person rule governs deciding, not reading. A requester who may not decide
        // their own request wrote it, and withholding it from them would withhold their own words.
        $operation = collect(ApprovalOperation::keys())
            ->first(static fn (string $key): bool => ApprovalOperation::needsASecondPerson($key));

        self::assertIsString($operation, 'at least one operation must need a second person');

        $requester = $this->reader([Permissions::LEGAL_VIEW]);

        [$row] = app(ApprovalGate::class)->request(
            $operation,
            $requester,
            ['subject' => 'a payload only its author and its decider may read'],
        );

        self::assertInstanceOf(Approval::class, $row);

        $seen = $this->actingAs($requester)->getJson("/api/v1/legal/approvals/{$row->id}")->assertOk();

        self::assertNotNull($seen->json('data.payload'));
        self::assertTrue($seen->json('data.is_mine'));
        // And still cannot decide it, which is the distinction.
        self::assertFalse($seen->json('data.may_decide'));
    }

    #[Test]
    public function the_queue_is_scoped_and_an_id_alone_is_not_an_authority(): void
    {
        $other = Company::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'odoo_id' => 9_201,
            'name' => 'Another Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 9,
        ]);

        $approver = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);

        // Raised by somebody who does hold the other company. The gate refuses a request naming a
        // company the *requester* cannot reach — `unknown:company` — so a scoped fixture has to
        // come from inside that scope, which is itself the first half of the property.
        $insider = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS],
            [(int) $other->id],
        );

        app(CompanyContext::class)->resolve($insider);

        $elsewhere = $this->raise(
            $insider,
            ApprovalOperation::OBLIGATION_CLOSE,
            ['company_id' => (int) $other->id],
        );

        $body = $this->actingAs($approver)->getJson('/api/v1/legal/approvals')->assertOk()->json();

        self::assertSame([], $body['data'], 'a company-scoped request outside the selection is not in the queue');

        // And it cannot be reached by guessing its id: the scope is on the model, so the row was
        // never in the query and binding answers 404 rather than 403.
        $this->actingAs($approver)
            ->getJson("/api/v1/legal/approvals/{$elsewhere->id}")
            ->assertNotFound();
    }

    #[Test]
    public function approving_does_not_perform_the_act(): void
    {
        $version = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '5', 'unit' => 'percent'],
            key: 'vat.standard',
            packCode: 'AE.vat',
            activate: false,
            publish: false,
        );
        $rule = $version->rule;

        $curator = $this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_JURISDICTIONS,
            Permissions::LEGAL_APPROVE_RULES,
        ]);

        $this->actingAs($curator)
            ->postJson("/api/v1/legal/packs/{$rule->country_pack_id}/rules/{$rule->id}/versions/{$version->id}/activation")
            ->assertSuccessful();

        $pending = $this->actingAs($curator)->getJson('/api/v1/legal/approvals?status=pending')
            ->assertOk()->json('data.0');

        $this->actingAs($curator)
            ->postJson("/api/v1/legal/approvals/{$pending['id']}/approval", [
                'seen_digest' => $pending['payload_digest'],
                'qualification' => 'Head of tax',
            ])
            ->assertOk();

        // §4: approval "is necessary but not sufficient". The rule is not in force until somebody
        // activates it, and keeping the two apart is what makes the digest check at spend time
        // mean anything.
        self::assertNotSame(
            LegalRuleVersion::ACTIVE,
            LegalRuleVersion::query()->findOrFail($version->id)->status,
            'approving a rule version must not activate it',
        );
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $permissions
     */
    private function reader(array $permissions): User
    {
        return $this->userWith($permissions, [(int) $this->company->id]);
    }

    /** A pending rule-activation request, raised by somebody other than the approver. */
    private function pendingApproval(User $approver): Approval
    {
        $requester = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);

        return $this->raise($requester, ApprovalOperation::RULE_ACTIVATE);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function raise(User $by, string $operation, array $overrides = []): Approval
    {
        [$row, $problems] = app(ApprovalGate::class)->request(
            $operation,
            $by,
            ['rate' => '5', 'unit' => 'percent'],
            $overrides['company_id'] ?? null,
            $overrides['legal_entity_id'] ?? null,
            null,
            'legal_rule_version',
            1,
        );

        self::assertSame([], $problems, 'the fixture could not raise its request');
        self::assertInstanceOf(Approval::class, $row);

        return $row;
    }
}
