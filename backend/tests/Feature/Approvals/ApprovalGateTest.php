<?php

declare(strict_types=1);

namespace Tests\Feature\Approvals;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The approval primitive, held against the four sentences that shaped it.
 *
 * V4 §4: "Approval is necessary but not sufficient: it must be specific to recipient, payload,
 * company, jurisdiction, version, expiry and operation. Bind approvals to exact immutable payload
 * hashes; changes invalidate approval."
 *
 * V4 §29 lists the security scenarios that must be tested. Four of them are about this class, and
 * each has a test below by name: **stale approvals**, **approval replay**, **repeated external
 * action attempts**, and **file substitution** — which is the digest check again, with a document
 * in place of a figure.
 *
 * The remaining theme is isolation. An approval raised against a company a reader cannot see must
 * not be visible, decidable or consumable by them, and the fixtures collide on `odoo_id` across two
 * Odoo accounts so that the check is real rather than incidental.
 */
final class ApprovalGateTest extends TestCase
{
    use RefreshDatabase;

    private const PAYLOAD = ['period' => '2026-Q1', 'amount' => '1200.000', 'recipient' => 'authority'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
    }

    // ---------------------------------------------------------------- raising

    #[Test]
    public function a_request_starts_pending_and_authorises_nothing(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row, $problems] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
            recipient: 'Ministry of Commerce',
        );

        $this->assertSame([], $problems);
        $this->assertInstanceOf(Approval::class, $row);
        $this->assertSame(Approval::PENDING, $row->status);
        $this->assertFalse($row->isUsable());
        $this->assertNull($row->decided_by);
        $this->assertNull($row->expires_at);
        $this->assertSame(ApprovalDigest::of(self::PAYLOAD), $row->payload_digest);
        $this->assertSame(Approval::SCOPE_COMPANY, $row->scope_kind);

        $this->assertDatabaseHas('approval_events', [
            'approval_id' => $row->id,
            'action' => ApprovalEvent::REQUESTED,
            'to_status' => Approval::PENDING,
        ]);
    }

    #[Test]
    public function an_undeclared_operation_cannot_be_requested(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row, $problems] = $this->gate()->request(
            'legal.filing.submit',           // plausible, close to a real one, and not declared
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
        );

        $this->assertNull($row);
        $this->assertContains('unknown:operation', $problems);
        $this->assertDatabaseCount('approvals', 0);
    }

    #[Test]
    public function an_empty_payload_cannot_be_requested(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row, $problems] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            [],
            companyId: $first->id,
        );

        $this->assertNull($row);
        $this->assertContains('empty:payload', $problems);
    }

    #[Test]
    public function a_company_outside_the_readers_grant_cannot_be_named(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row, $problems] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            self::PAYLOAD,
            companyId: $second->id,
        );

        $this->assertNull($row);
        $this->assertContains('unknown:company', $problems);
    }

    #[Test]
    public function naming_a_company_and_a_legal_entity_at_once_is_refused(): void
    {
        [, $first] = $this->seedCompanies();
        $entity = $this->entityLinkedTo($first);
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row, $problems] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
            legalEntityId: $entity->id,
        );

        $this->assertNull($row);
        $this->assertContains('scope_mismatch', $problems);
    }

    #[Test]
    public function the_database_refuses_a_scope_kind_whose_id_is_missing(): void
    {
        $this->expectException(QueryException::class);

        Approval::query()->create([
            'operation' => ApprovalOperation::CORRESPONDENCE_SEND,
            'scope_kind' => Approval::SCOPE_COMPANY,   // says company, names none
            'company_id' => null,
            'payload' => self::PAYLOAD,
            'payload_digest' => ApprovalDigest::of(self::PAYLOAD),
            'status' => Approval::PENDING,
            'requested_by' => $this->userWith([])->id,
            'requested_at' => now(),
        ]);
    }

    #[Test]
    public function the_same_idempotency_key_returns_the_request_it_already_raised(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$once] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
            idempotencyKey: 'send-2026-q1',
        );

        [$twice, $problems] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
            idempotencyKey: 'send-2026-q1',
        );

        $this->assertSame([], $problems);
        $this->assertNotNull($once);
        $this->assertNotNull($twice);
        $this->assertSame($once->id, $twice->id);
        $this->assertDatabaseCount('approvals', 1);
    }

    #[Test]
    public function the_same_idempotency_key_with_another_payload_is_refused(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
            idempotencyKey: 'send-2026-q1',
        );

        [$row, $problems] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            ['period' => '2026-Q1', 'amount' => '9999.000', 'recipient' => 'authority'],
            companyId: $first->id,
            idempotencyKey: 'send-2026-q1',
        );

        $this->assertNull($row);
        $this->assertContains('idempotency_key_holds_another_payload', $problems);
        $this->assertDatabaseCount('approvals', 1);
    }

    // --------------------------------------------------------------- deciding

    #[Test]
    public function approving_needs_the_permission_the_operation_names(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        // The same reader, who may see the request and may not decide it.
        [$decided, $problems] = $this->gate()->approve($row->id, $requester, $row->payload_digest);

        $this->assertNull($decided);
        $this->assertContains('not_permitted', $problems);
        $this->assertSame(Approval::PENDING, $row->fresh()?->status);
        $this->assertDatabaseHas('approval_events', [
            'approval_id' => $row->id,
            'action' => ApprovalEvent::REFUSED,
        ]);
    }

    #[Test]
    public function a_changed_payload_invalidates_the_approval(): void
    {
        [, $first] = $this->seedCompanies();
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);
        $this->resolveFor($approver);

        [$row] = $this->gate()->request(
            ApprovalOperation::CORRESPONDENCE_SEND,
            $approver,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        $staleDigest = ApprovalDigest::of(['period' => '2026-Q1', 'amount' => '1100.000', 'recipient' => 'authority']);

        [$decided, $problems] = $this->gate()->approve($row->id, $approver, $staleDigest);

        $this->assertNull($decided);
        $this->assertContains('digest_mismatch', $problems);
        $this->assertSame(Approval::PENDING, $row->fresh()?->status);
    }

    #[Test]
    public function approving_sets_an_expiry_from_the_operations_own_window(): void
    {
        [, $first] = $this->seedCompanies();
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);
        $this->resolveFor($approver);

        [$row] = $this->gate()->request(
            ApprovalOperation::DOCUMENT_SHARE_EXTERNAL,
            $approver,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        [$decided, $problems] = $this->gate()->approve($row->id, $approver, $row->payload_digest, 'fine');

        $this->assertSame([], $problems);
        $this->assertNotNull($decided);
        $this->assertSame(Approval::APPROVED, $decided->status);
        $this->assertNotNull($decided->expires_at);
        $this->assertSame(
            ApprovalOperation::ttlMinutes(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL),
            (int) round($decided->requested_at->diffInMinutes($decided->expires_at)),
        );
        $this->assertTrue($decided->isUsable());
    }

    #[Test]
    public function a_decided_approval_is_not_decided_again(): void
    {
        [, $first] = $this->seedCompanies();
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);
        $this->resolveFor($approver);

        // An operation no module has a rule about: a letter can only be approved where there is one.
        [$row] = $this->gate()->request(
            ApprovalOperation::DOCUMENT_SHARE_EXTERNAL,
            $approver,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        $this->gate()->approve($row->id, $approver, $row->payload_digest);

        [$again, $problems] = $this->gate()->reject($row->id, $approver, $row->payload_digest);

        $this->assertNull($again);
        $this->assertContains('not_pending', $problems);
        $this->assertSame(Approval::APPROVED, $row->fresh()?->status);
    }

    /** Each way a request can end, and what the history and the trail call it. */
    private const ENDS = [
        Approval::APPROVED => [ApprovalEvent::APPROVED, 'legal.approval.granted'],
        Approval::REJECTED => [ApprovalEvent::REJECTED, 'legal.approval.refused'],
        Approval::WITHDRAWN => [ApprovalEvent::WITHDRAWN, 'legal.approval.withdrawn'],
        Approval::SUPERSEDED => [ApprovalEvent::SUPERSEDED, 'legal.approval.superseded'],
    ];

    #[Test]
    public function every_step_is_on_the_history_and_on_the_trail_and_none_leads_back(): void
    {
        [, $first] = $this->seedCompanies();
        $person = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);
        $this->resolveFor($person);
        $end = fn (Approval $row, string $as): array => match ($as) {
            Approval::APPROVED => $this->gate()->approve($row->id, $person, $row->payload_digest),
            Approval::REJECTED => $this->gate()->reject($row->id, $person, $row->payload_digest),
            Approval::WITHDRAWN => $this->gate()->withdraw($row->id, $person),
            Approval::SUPERSEDED => $this->gate()->supersede($row->id, $person),
        };

        $this->assertEqualsCanonicalizing(array_values(array_diff(Approval::STATUSES, [Approval::PENDING])), array_keys(self::ENDS), 'a way to end that is tried by nobody here');

        foreach (self::ENDS as $status => [$event, $named]) {
            [$row] = $this->gate()->request(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $person, ['paper' => $status], companyId: $first->id);
            $this->assertNotNull($row);
            $this->assertSame([], $end($row, $status)[1], $status);

            // Decided once. Whatever is tried afterwards changes nothing, and is written down as tried.
            foreach (array_keys(self::ENDS) as $again) {
                $this->assertSame([null, ['not_pending']], $end($row, $again), "{$status}, then {$again}");
            }

            $this->assertSame($status, $row->fresh()?->status);

            $history = ApprovalEvent::query()->where('approval_id', $row->id)->orderBy('id')->pluck('action')->all();
            $trail = AuditLog::query()->where('subject_id', (string) $row->id)->where('action', 'like', 'legal.approval.%')->orderBy('id')->get();

            $this->assertSame([ApprovalEvent::REQUESTED, $event, ...array_fill(0, 4, ApprovalEvent::REFUSED)], $history, $status);
            $this->assertSame(['legal.approval.requested', $named, ...array_fill(0, 4, 'legal.approval.decision_refused')], $trail->pluck('action')->all(), $status);
            $this->assertSame([[(int) $person->id, (int) $first->id]], $trail->map(static fn (AuditLog $one): array => [(int) $one->user_id, (int) $one->company_id])->unique()->values()->all());
        }
    }

    #[Test]
    public function dual_control_stops_the_requester_approving_their_own_enforcement_change(): void
    {
        [, $first] = $this->seedCompanies();
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES], [$first->id]);
        $this->resolveFor($approver);

        [$row] = $this->gate()->request(
            ApprovalOperation::ENFORCEMENT_ACTIVATE,
            $approver,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        [$decided, $problems] = $this->gate()->approve($row->id, $approver, $row->payload_digest, null, 'in-house counsel');

        $this->assertNull($decided);
        $this->assertContains('needs_a_second_person', $problems);
    }

    #[Test]
    public function dual_control_does_not_exempt_the_owner(): void
    {
        [, $first] = $this->seedCompanies();
        $owner = $this->userWith([], [$first->id], isOwner: true);
        $this->resolveFor($owner);

        [$row] = $this->gate()->request(
            ApprovalOperation::ENFORCEMENT_ACTIVATE,
            $owner,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        [$decided, $problems] = $this->gate()->approve($row->id, $owner, $row->payload_digest, null, 'owner');

        $this->assertNull($decided);
        $this->assertContains('needs_a_second_person', $problems);
    }

    #[Test]
    public function a_second_person_may_approve_what_the_first_requested(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(
            ApprovalOperation::ENFORCEMENT_ACTIVATE,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        [$decided, $problems] = $this->gate()->approve($row->id, $approver, $row->payload_digest, null, 'in-house counsel');

        $this->assertSame([], $problems);
        $this->assertNotNull($decided);
        $this->assertSame(Approval::APPROVED, $decided->status);
        $this->assertSame('in-house counsel', $decided->decider_qualification);
    }

    #[Test]
    public function an_operation_needing_qualified_review_refuses_a_decision_with_no_stated_standing(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(ApprovalOperation::RULE_ACTIVATE, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        [$decided, $problems] = $this->gate()->approve($row->id, $approver, $row->payload_digest);

        $this->assertNull($decided);
        $this->assertContains('needs_a_stated_qualification', $problems);
    }

    #[Test]
    public function rejecting_also_checks_the_digest_the_decider_saw(): void
    {
        [, $first] = $this->seedCompanies();
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);
        $this->resolveFor($approver);

        [$row] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $approver, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        [$rejected, $problems] = $this->gate()->reject($row->id, $approver, str_repeat('0', 64));

        $this->assertNull($rejected);
        $this->assertContains('digest_mismatch', $problems);
    }

    // ------------------------------------------------------- withdraw, supersede

    #[Test]
    public function the_requester_may_withdraw_their_own_request(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        [$withdrawn, $problems] = $this->gate()->withdraw($row->id, $requester, 'entered twice');

        $this->assertSame([], $problems);
        $this->assertNotNull($withdrawn);
        $this->assertSame(Approval::WITHDRAWN, $withdrawn->status);
    }

    #[Test]
    public function a_bystander_who_could_not_decide_cannot_withdraw(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $bystander = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        $this->resolveFor($bystander);
        [$withdrawn, $problems] = $this->gate()->withdraw($row->id, $bystander);

        $this->assertNull($withdrawn);
        $this->assertContains('not_permitted', $problems);
        $this->assertSame(Approval::PENDING, $row->fresh()?->status);
    }

    #[Test]
    public function superseding_closes_a_pending_request_so_nobody_approves_a_stale_description(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        [$superseded, $problems] = $this->gate()->supersede($row->id, $requester, 'the figure was corrected');

        $this->assertSame([], $problems);
        $this->assertNotNull($superseded);
        $this->assertSame(Approval::SUPERSEDED, $superseded->status);
        $this->assertDatabaseHas('approval_events', [
            'approval_id' => $row->id,
            'action' => ApprovalEvent::SUPERSEDED,
        ]);
    }

    // ------------------------------------------------- §29's four named scenarios

    #[Test]
    public function stale_approvals_authorise_nothing(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        [$approved] = $this->gate()->approve($row->id, $approver, $row->payload_digest);
        $this->assertNotNull($approved);
        $this->assertTrue($approved->isUsable());

        // Past the window the operation declares. Nothing about the row changes; time does.
        $ttl = ApprovalOperation::ttlMinutes(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL) ?? 0;
        Carbon::setTestNow(now()->addMinutes($ttl + 1));

        $this->assertFalse($approved->fresh()?->isUsable());

        [$used, $problems] = $this->gate()->consume(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $row->id, $approver, self::PAYLOAD);

        $this->assertNull($used);
        $this->assertContains('expired', $problems);

        Carbon::setTestNow();
    }

    #[Test]
    public function approval_replay_is_refused_the_second_time(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);

        // Spent once, and an operation no module has a rule about: sending a return is one too, and that
        // is approved only where there is a return to say who prepared it.
        $this->resolveFor($requester);
        [$row] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        $this->gate()->approve($row->id, $approver, $row->payload_digest, null, 'tax agent');

        [$once, $firstProblems] = $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $approver, self::PAYLOAD, 'receipt-1');
        [$twice, $secondProblems] = $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $approver, self::PAYLOAD, 'receipt-2');

        $this->assertSame([], $firstProblems);
        $this->assertNotNull($once);
        $this->assertNotNull($once->consumed_at);
        $this->assertSame('receipt-1', $once->consumption_reference);

        $this->assertNull($twice);
        $this->assertContains('already_consumed', $secondProblems);

        // The reference from the refused attempt did not overwrite the one that counted.
        $this->assertSame('receipt-1', $row->fresh()?->consumption_reference);
    }

    #[Test]
    public function a_repeated_external_attempt_is_written_down_even_though_it_is_refused(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        $this->gate()->approve($row->id, $approver, $row->payload_digest, null, 'tax agent');
        $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $approver, self::PAYLOAD);
        $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $approver, self::PAYLOAD);
        $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $approver, self::PAYLOAD);

        $refusals = ApprovalEvent::query()
            ->where('approval_id', '=', $row->id)
            ->where('action', '=', ApprovalEvent::REFUSED)
            ->count();

        $this->assertSame(2, $refusals);
    }

    #[Test]
    public function file_substitution_is_the_digest_check_with_a_document_in_place_of_a_figure(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);

        $approved = ['document_sha256' => str_repeat('a', 64), 'pages' => '12'];
        $swapped = ['document_sha256' => str_repeat('b', 64), 'pages' => '12'];

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $requester, $approved, companyId: $first->id);
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        $this->gate()->approve($row->id, $approver, $row->payload_digest);

        [$used, $problems] = $this->gate()->consume(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $row->id, $approver, $swapped);

        $this->assertNull($used);
        $this->assertContains('digest_mismatch', $problems);
        $this->assertNull($row->fresh()?->consumed_at);
    }

    /** The number of an approval comes from whoever asks, and says by itself nothing about what it was given for. */
    #[Test]
    public function an_approval_is_spent_on_the_act_it_was_given_for_and_on_no_other(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        $this->gate()->approve($row->id, $approver, $row->payload_digest);

        // The same payload to the letter, so nothing but the act tells the two apart.
        [$used, $problems] = $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $approver, self::PAYLOAD, 'receipt-1');

        $this->assertNull($used);
        $this->assertSame(['unknown:approval'], $problems);
        $this->assertNull($row->fresh()?->consumed_at);
        // Its own history says what was tried, though whoever tried it is told no more than that.
        $this->assertSame('given_for_something_else', ApprovalEvent::query()
            ->where('approval_id', $row->id)->where('action', ApprovalEvent::REFUSED)->sole()->note);

        [$used, $problems] = $this->gate()->consume(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $row->id, $approver, self::PAYLOAD);
        $this->assertSame([], $problems);
        $this->assertNotNull($used?->consumed_at, 'an attempt at something else used it up');
    }

    #[Test]
    public function a_standing_authority_is_not_spent_by_being_acted_on(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(ApprovalOperation::OBLIGATION_CLOSE, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        $this->gate()->approve($row->id, $approver, $row->payload_digest);

        [$once, $firstProblems] = $this->gate()->consume(ApprovalOperation::OBLIGATION_CLOSE, $row->id, $approver, self::PAYLOAD);
        [$twice, $secondProblems] = $this->gate()->consume(ApprovalOperation::OBLIGATION_CLOSE, $row->id, $approver, self::PAYLOAD);

        $this->assertSame([], $firstProblems);
        $this->assertSame([], $secondProblems);
        $this->assertNotNull($once);
        $this->assertNotNull($twice);
        $this->assertNull($twice->consumed_at);
        $this->assertFalse(ApprovalOperation::isSingleUse(ApprovalOperation::OBLIGATION_CLOSE));
    }

    #[Test]
    public function an_unapproved_request_cannot_be_consumed(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);

        [$row] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $requester, self::PAYLOAD, companyId: $first->id);
        $this->assertNotNull($row);

        [$used, $problems] = $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $requester, self::PAYLOAD);

        $this->assertNull($used);
        $this->assertContains('not_approved', $problems);
    }

    // ------------------------------------------------------------- isolation

    #[Test]
    public function an_approval_for_another_odoo_account_is_invisible(): void
    {
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        $alphaReader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$alphaFirst->id]);
        $betaReader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$betaFirst->id]);

        $this->resolveFor($betaReader);
        [$betaRow] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $betaReader, self::PAYLOAD, companyId: $betaFirst->id);
        $this->assertNotNull($betaRow);

        $this->resolveFor($alphaReader);

        $this->assertSame(0, Approval::query()->count());
        $this->assertNull(Approval::query()->whereKey($betaRow->id)->first());

        [$decided, $problems] = $this->gate()->approve($betaRow->id, $alphaReader, $betaRow->payload_digest);
        $this->assertNull($decided);
        $this->assertContains('unknown:approval', $problems);

        [$used, $useProblems] = $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $betaRow->id, $alphaReader, self::PAYLOAD);
        $this->assertNull($used);
        $this->assertContains('unknown:approval', $useProblems);
    }

    #[Test]
    public function an_approval_for_a_legal_entity_follows_the_legal_entity_scope(): void
    {
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        $alphaEntity = $this->entityLinkedTo($alphaFirst);
        $betaEntity = $this->entityLinkedTo($betaFirst);

        $alphaReader = $this->userWith([Permissions::LEGAL_VIEW], [$alphaFirst->id]);
        $betaReader = $this->userWith([Permissions::LEGAL_VIEW], [$betaFirst->id]);

        $this->resolveFor($betaReader);
        [$betaRow] = $this->gate()->request(
            ApprovalOperation::AI_PROPOSAL_ACCEPT,
            $betaReader,
            self::PAYLOAD,
            legalEntityId: $betaEntity->id,
        );
        $this->assertNotNull($betaRow);
        $this->assertSame(Approval::SCOPE_LEGAL_ENTITY, $betaRow->scope_kind);
        $this->assertSame(1, Approval::query()->count());

        $this->resolveFor($alphaReader);
        $this->assertSame(0, Approval::query()->count());

        // And the alpha reader cannot raise one against the entity they cannot see.
        [$row, $problems] = $this->gate()->request(
            ApprovalOperation::AI_PROPOSAL_ACCEPT,
            $alphaReader,
            self::PAYLOAD,
            legalEntityId: $betaEntity->id,
        );
        $this->assertNull($row);
        $this->assertContains('unknown:legal_entity', $problems);
        $this->assertNotNull($alphaEntity);
    }

    #[Test]
    public function a_global_approval_is_visible_to_a_reader_who_holds_no_company(): void
    {
        [, $first] = $this->seedCompanies();
        $curator = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $this->resolveFor($curator);

        [$row, $problems] = $this->gate()->request(
            ApprovalOperation::COUNTRY_PACK_PUBLISH,
            $curator,
            ['country' => 'AE', 'pack_version' => '2026.1'],
        );

        $this->assertSame([], $problems);
        $this->assertNotNull($row);
        $this->assertSame(Approval::SCOPE_GLOBAL, $row->scope_kind);
        $this->assertSame(1, Approval::query()->count());

        // A reader scoped to a company still sees it — public legal knowledge under §29 — and the
        // permission on the route is what decides who may act on it.
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($reader);
        $this->assertSame(1, Approval::query()->count());
    }

    #[Test]
    public function a_reader_with_no_scope_at_all_sees_only_global_approvals(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $this->resolveFor($requester);
        $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $requester, self::PAYLOAD, companyId: $first->id);

        $curator = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        $this->resolveFor($curator);
        $this->gate()->request(ApprovalOperation::COUNTRY_PACK_PUBLISH, $curator, ['country' => 'KW']);

        $stranger = $this->userWith([Permissions::LEGAL_VIEW]);
        $this->resolveFor($stranger);

        $this->assertSame(1, Approval::query()->count());
        $this->assertSame(Approval::SCOPE_GLOBAL, Approval::query()->firstOrFail()->scope_kind);
    }

    #[Test]
    public function the_company_selector_narrows_the_list(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$first->id, $second->id]);

        $this->resolveFor($reader);
        $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $reader, self::PAYLOAD, companyId: $first->id);
        $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $reader, ['x' => '1'], companyId: $second->id);

        $this->assertSame(2, Approval::query()->count());

        $this->resolveFor($reader, [$second->id]);
        $this->assertSame(1, Approval::query()->count());
        $this->assertSame($second->id, (int) Approval::query()->firstOrFail()->company_id);
    }

    // ------------------------------------------------------------ standingFor

    #[Test]
    public function standing_for_returns_only_an_approval_that_still_authorises(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(
            ApprovalOperation::PAYMENT_AUTHORISE,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
            subjectType: 'filing',
            subjectId: 42,
        );
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        $this->assertNull($this->gate()->standingFor(ApprovalOperation::PAYMENT_AUTHORISE, 'filing', 42));

        $this->gate()->approve($row->id, $approver, $row->payload_digest, null, 'tax agent');
        $this->assertNotNull($this->gate()->standingFor(ApprovalOperation::PAYMENT_AUTHORISE, 'filing', 42));

        $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $approver, self::PAYLOAD);
        $this->assertNull($this->gate()->standingFor(ApprovalOperation::PAYMENT_AUTHORISE, 'filing', 42));
    }

    // ------------------------------------------- what outlives the people and the companies

    /**
     * Users are soft-deleted everywhere in this codebase and nothing in `app/` calls
     * `forceDelete()`, so none of the three actor keys fires in ordinary operation. These two
     * tests pin what happens the day something does hard-delete a user, because the choice
     * between "the record survives" and "the record is deleted" has to be a decision rather
     * than whatever the first `foreignId()` call happened to default to.
     */
    #[Test]
    public function a_hard_delete_of_the_requester_keeps_the_record_of_the_act(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(
            ApprovalOperation::PAYMENT_AUTHORISE,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        $this->resolveFor($approver);
        $this->gate()->approve($row->id, $approver, $row->payload_digest, null, 'tax agent');

        // `cascadeOnDelete` on `requested_by` would take an approved act out of the database because
        // the person who asked for it left the company.
        $requester->forceDelete();

        $kept = Approval::query()->withoutGlobalScopes()->findOrFail($row->id);
        $this->assertSame(Approval::APPROVED, $kept->status);
        $this->assertNull($kept->requested_by, 'what is lost is the name, not the act');
        $this->assertNotNull($kept->requested_at, 'the moment it was asked for survives the asker');
        $this->assertNotNull($kept->decided_at);

        // And the history with it: the events are keyed to the approval, not to the people.
        $this->assertGreaterThanOrEqual(2, ApprovalEvent::query()->where('approval_id', $row->id)->count());
    }

    #[Test]
    public function a_hard_delete_is_refused_while_a_consumed_approval_bears_the_person_s_name(): void
    {
        [, $first] = $this->seedCompanies();
        $actor = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS],
            [$first->id],
        );
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(
            ApprovalOperation::PAYMENT_AUTHORISE,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        $this->resolveFor($actor);
        $this->gate()->approve($row->id, $actor, $row->payload_digest, null, 'tax agent');
        $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, $row->id, $actor, self::PAYLOAD);

        // `consumed_by` is ON DELETE SET NULL, and `approvals_consumption_follows_approval`
        // forbids a consumption with no name on it. So the erasure is refused rather than
        // quietly leaving a row that says an authority was spent by nobody. The refusal is the
        // intended answer; what must not happen is the silent strip.
        $this->expectException(QueryException::class);
        $actor->forceDelete();
    }

    #[Test]
    public function a_company_scoped_approval_goes_with_its_company_rather_than_blocking_the_delete(): void
    {
        [, $first] = $this->seedCompanies();
        $requester = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $this->resolveFor($requester);
        [$row] = $this->gate()->request(
            ApprovalOperation::PAYMENT_AUTHORISE,
            $requester,
            self::PAYLOAD,
            companyId: $first->id,
        );
        $this->assertNotNull($row);

        // Companies are NOT soft-deleted, so this key fires in real operation — purging an Odoo
        // connection deletes its companies. `nullOnDelete` here would set `company_id` to NULL
        // while `scope_kind` still said 'company', which `approvals_company_scope_agrees`
        // forbids: the DELETE would fail, and one stale approval would be enough to block
        // removing the company or purging the connection it hangs off. An approval for a company
        // that no longer exists authorises an act with nothing left to act on.
        $first->delete();

        $this->assertSame(0, Approval::query()->withoutGlobalScopes()->whereKey($row->id)->count());
        $this->assertSame(
            0,
            ApprovalEvent::query()->where('approval_id', $row->id)->count(),
            'the events cascade with the approval; what §29 needs beyond them is in audit_logs',
        );
    }

    // ----------------------------------------------------------------- helpers

    private function gate(): ApprovalGate
    {
        return app(ApprovalGate::class);
    }

    /**
     * Resolve both scopes, in the order the middleware does.
     */
    private function resolveFor(User $user, ?array $companyIds = null): void
    {
        app(CompanyContext::class)->resolve($user, $companyIds);
        app(LegalEntityContext::class)->resolve($user);
    }

    /**
     * A legal entity with a verified link to `$company`, so the company's holders can see it.
     */
    private function entityLinkedTo(Company $company): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'kind' => LegalEntity::KIND_REGISTERED,
            'status' => 'active',
            'name' => 'Entity for '.$company->name,
            'country_code' => $company->country_code ?? 'KW',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([])->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }
}
