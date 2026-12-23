<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\LegalFactKey;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ClosingException;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ClosesBooks;
use Tests\Support\KeepsBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * Whose name may stand where on a close: three people for its three parts, two for what weighs most,
 * and whoever the owner lets approve in their place, for the companies and the days they were given.
 *
 * Most of the people here hold every permission there is, so that what stops them is what they did.
 */
final class ClosingDutiesTest extends TestCase
{
    use ClosesBooks;
    use KeepsBooks;
    use RefreshDatabase;

    private const URL = '/api/v1/legal/closing/periods/';

    private const APPROVALS = '/api/v1/legal/approvals/';

    private Company $company;

    private Company $other;

    private User $owner;

    private User $preparer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->tradesIn($this->company, '2026-11');

        $this->owner = $this->userWith([], [(int) $this->company->id, (int) $this->other->id], isOwner: true);
        $this->preparer = $this->userWithEverything([(int) $this->company->id]);
    }

    // ── Three people ──────────────────────────────────────────────────────────────────

    #[Test]
    public function nobody_takes_two_of_the_three_parts_of_one_close(): void
    {
        [$maker, $reader, $signer] = [$this->preparer, $this->userWithEverything([(int) $this->company->id]), $this->userWithEverything([(int) $this->company->id])];
        $id = $this->readiedPeriod($maker, $this->company, ClosingScope::MONTH, '2026-11-15');

        $this->callAs($maker, 'POST', self::URL.$id.'/review')->assertCreated();
        $this->isRefused($maker, $id, 'you_prepared_it');
        $this->yes($reader, $this->waitingOn($id))->assertOk();

        $this->callAs($maker, 'POST', self::URL.$id.'/approval')->assertCreated();
        $this->isRefused($maker, $id, 'you_prepared_it');
        $this->isRefused($reader, $id, 'you_reviewed_it');
        $this->works($reader, $id)->assertUnprocessable()->assertJsonPath('problems', ['you_reviewed_it']);
        $this->yes($signer, $this->waitingOn($id))->assertOk();

        // It is asked of the period and not of one version of it.
        $this->reopenPeriod($maker, $id, 'A late supplier bill.');
        $this->works($signer, $id)->assertUnprocessable()->assertJsonPath('problems', ['you_approved_it']);
        $this->works($reader, $id)->assertUnprocessable()->assertJsonPath('problems', ['you_reviewed_it']);
        $this->callAs($maker, 'POST', self::URL.$id.'/review')->assertCreated();
        $this->isRefused($signer, $id, 'you_approved_it');
    }

    /** They hold every permission without being given one, and are told why before they try. */
    #[Test]
    public function an_owner_who_prepared_a_close_is_refused_its_approval(): void
    {
        $id = $this->readiedPeriod($this->owner, $this->company, ClosingScope::MONTH, '2026-11-15');
        // Somebody else sends it on, so that having asked is not what stands in the owner's way.
        $this->sendForApproval($id, $this->preparer);

        $said = $this->page($this->owner, $id)['waiting'];
        self::assertSame([false, 'you_prepared_it'], [$said['may_decide'], $said['why_not']['code']]);

        $this->yes($this->owner, $this->waitingOn($id))->assertUnprocessable()
            ->assertJsonPath('problems', ['you_prepared_it'])->assertJsonPath('details', [$said['why_not']]);
        self::assertSame(ClosingLifecycle::IN_REVIEW, $this->page($this->owner, $id)['status']);

        // Another owner did none of it.
        $this->yes($this->userWith([], [(int) $this->company->id], isOwner: true), $this->waitingOn($id))->assertOk();
        self::assertSame(ClosingLifecycle::APPROVED, $this->page($this->owner, $id)['status']);
    }

    #[Test]
    public function a_year_takes_two_approvers_and_one_person_is_not_both(): void
    {
        $this->fiscalYearOnRecord();
        $this->tradesIn($this->company, '2025-03');
        $id = $this->readiedPeriod($this->preparer, $this->company, ClosingScope::YEAR, '2025-06-30');
        $this->sendForApproval($id, $this->preparer);
        [$first, $second] = [$this->closer($id, Permissions::LEGAL_APPROVE_CLOSING), $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING, second: true)];

        $this->yes($first, $this->waitingOn($id))->assertOk();
        $page = $this->page($first, $id);
        self::assertSame(
            [ClosingLifecycle::IN_REVIEW, 'second_approval', $first->name, []],
            [$page['status'], $page['waiting']['stage'], $page['waiting']['first_signed']['by'], $page['versions']],
        );

        $this->isRefused($first, $id, 'you_signed_first');
        $this->isRefused($this->preparer, $id, 'you_prepared_it');
        $this->yes($second, $this->waitingOn($id))->assertOk();

        $page = $this->page($second, $id);
        self::assertSame(ClosingLifecycle::APPROVED, $page['status']);
        self::assertSame([$first->name, $second->name], array_column($page['versions'][0]['approved_by'], 'name'));
    }

    // ── In the owner's place ──────────────────────────────────────────────────────────

    #[Test]
    public function a_delegate_approves_for_the_company_and_the_days_they_were_given_and_not_once_it_is_revoked(): void
    {
        $this->openBook($this->other);
        $this->tradesIn($this->other, '2026-11');
        $this->tradesIn($this->company, '2026-10');
        $delegate = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id, (int) $this->other->id]);
        [$november, $october, $elsewhere] = [
            $this->awaitingApproval($this->company, '2026-11-15'), $this->awaitingApproval($this->company, '2026-10-15'), $this->awaitingApproval($this->other, '2026-11-15'),
        ];

        $this->delegates($delegate, '2026-12-12', '2026-12-20');
        $this->isNotTheirs($delegate, $november);

        $this->travelTo(CarbonImmutable::parse('2026-12-12 08:00:00', 'Asia/Kuwait'));
        $this->isNotTheirs($delegate, $elsewhere);
        self::assertTrue($this->page($delegate, $november)['waiting']['may_decide']);
        $this->yes($delegate, $this->waitingOn($november))->assertOk();
        self::assertSame($delegate->name, $this->page($delegate, $november)['versions'][0]['approved_by'][0]['name']);

        // The day after the last one.
        $this->travelTo(CarbonImmutable::parse('2026-12-21 08:00:00', 'Asia/Kuwait'));
        $this->isNotTheirs($delegate, $october);

        // Given again, and taken back while something waits for them.
        $grant = $this->delegates($delegate, '2026-12-21', '2026-12-31');
        self::assertTrue($this->page($delegate, $october)['waiting']['may_decide']);
        $this->callAs($this->owner, 'POST', "/api/v1/admin/users/{$delegate->id}/company-permissions/{$grant}/revocation", ['reason' => 'The finance director is back.'])->assertOk();
        $this->isNotTheirs($delegate, $october);

        // What they signed while it was theirs to sign stands.
        self::assertSame(ClosingLifecycle::APPROVED, $this->page($this->owner, $november)['status']);
    }

    /** Who holds what is told for the companies a reader has, and why it was given to whoever it concerns. */
    #[Test]
    public function who_was_given_it_is_told_company_by_company_and_why_only_to_those_it_concerns(): void
    {
        $here = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $there = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->other->id]);
        $this->delegates($here, '2026-12-10', '2026-12-20');
        $this->delegates($there, '2026-12-10', '2026-12-20', $this->other);

        $told = fn (User $reader): array => $this->callAs($reader, 'GET', '/api/v1/legal/closing/authority?companies='.$this->company->id)->assertOk()->json('data');
        $colleague = $told($this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]));

        self::assertSame([(int) $this->company->id], array_column($colleague['companies'], 'id'));
        self::assertContains(['name' => $here->name, 'how' => 'delegated'], $colleague['companies'][0]['holders']['approve']);
        self::assertStringNotContainsString('"'.$there->name.'"', (string) json_encode($colleague));
        self::assertSame([$here->name, null], [$colleague['delegations'][0]['person']['name'], $colleague['delegations'][0]['purpose']]);
        self::assertSame([], $colleague['may_give'], 'only an owner is told who could be given it');

        foreach ([$here, $this->owner] as $concerned) {
            self::assertSame('While the finance director is away', $told($concerned)['delegations'][0]['purpose']);
        }
    }

    // ── What is undone, and what is kept of it ────────────────────────────────────────

    #[Test]
    public function an_approval_taken_back_reopens_the_decision_and_keeps_what_was_decided(): void
    {
        $id = $this->signedPeriod($this->preparer, $this->company, ClosingScope::MONTH, '2026-11-15');
        $signer = $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING);
        $given = (int) $this->page($signer, $id)['versions'][0]['approval_id'];
        $body = ['reason' => 'A supplier bill is missing.'];

        // Whoever could have given it did not give this one.
        $this->callAs($this->closer($id, Permissions::LEGAL_APPROVE_CLOSING, second: true), 'POST', self::APPROVALS.$given.'/taking-back', $body)
            ->assertForbidden()->assertJsonPath('problems', ['not_yours_to_take_back']);
        $this->callAs($signer, 'POST', self::APPROVALS.$given.'/taking-back', $body)->assertOk();

        $page = $this->page($signer, $id);
        self::assertSame([ClosingLifecycle::IN_REVIEW, 2], [$page['status'], $page['version']]);
        self::assertSame(
            [1, ClosingVersion::APPROVAL_TAKEN_BACK, 'A supplier bill is missing.', $signer->name, $signer->name],
            [$page['versions'][0]['number'], $page['versions'][0]['ended']['because'], $page['versions'][0]['ended']['note'],
                $page['versions'][0]['approved_by'][0]['name'], $page['versions'][0]['approved_by'][0]['taken_back']['by']],
        );
        self::assertSame(Approval::APPROVED, Approval::query()->withoutGlobalScopes()->findOrFail($given)->status, 'what was decided is not rewritten');
        $this->callAs($signer, 'POST', self::APPROVALS.$given.'/taking-back', $body)->assertUnprocessable()->assertJsonPath('problems', ['already_taken_back']);

        // The review still stands on the same figures, so it is only signed again.
        $this->callAs($this->preparer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $this->yes($this->owner, $this->waitingOn($id))->assertOk();
        self::assertSame([2, 1], array_column($this->page($signer, $id)['versions'], 'number'));
    }

    #[Test]
    public function a_period_opened_again_keeps_the_version_that_was_signed_and_every_act_is_in_its_history_once(): void
    {
        $delegate = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        $this->delegates($delegate, '2026-12-10', '2026-12-20');
        $id = $this->readiedPeriod($this->preparer, $this->company, ClosingScope::MONTH, '2026-11-15');
        $this->sendForApproval($id, $this->preparer);
        $this->yes($delegate, $this->waitingOn($id))->assertOk();
        $signedOn = $this->callAs($this->preparer, 'GET', self::URL.$id.'/versions/1')->assertOk()->json('data.signed_on');

        $this->reopenPeriod($this->preparer, $id, 'A late supplier bill.');
        $this->works($this->preparer, $id, 'Counted again.')->assertOk();
        $this->signPeriod($this->preparer, $id);

        $page = $this->page($this->preparer, $id);
        self::assertSame([ClosingLifecycle::APPROVED, 2], [$page['status'], $page['version']]);
        self::assertSame([[2, true, null], [1, false, ClosingVersion::REOPENED]], array_map(
            static fn (array $one): array => [$one['number'], $one['in_force'], $one['ended']['because'] ?? null],
            $page['versions'],
        ));
        // The first version still answers with what it was signed on, not with what is there now.
        $this->callAs($this->preparer, 'GET', self::URL.$id.'/versions/1')->assertOk()
            ->assertJsonPath('data.signed_on', $signedOn)->assertJsonPath('data.approved_by.0.name', $delegate->name);
        $signed = static fn () => DB::table('legal_closing_versions')->where('closing_period_id', $id)->where('number', 1);

        foreach (['rewritten' => static fn () => $signed()->update(['prepared_by' => '[]']), 'deleted' => static fn () => $signed()->delete()] as $what => $change) {
            try {
                DB::transaction($change);
                self::fail('A version that was signed was '.$what.'.');
            } catch (QueryException) {
                self::assertSame([(int) $this->preparer->id], json_decode((string) $signed()->value('prepared_by'), true));
            }
        }

        $history = $this->callAs($this->owner, 'GET', self::URL.$id.'/history')->assertOk()->json('data');
        $trail = AuditLog::query()->where('company_id', $this->company->id)
            ->where(static fn ($one) => $one->where('action', 'like', 'legal.closing\_%')->orWhere('action', 'admin.company_authority_given'))
            ->orderByDesc('id')->pluck('id')->map(intval(...))->all();
        self::assertSame($trail, array_column($history, 'id'));

        $counted = array_count_values(array_column($history, 'action'));
        self::assertSame(
            [1, 2, 2, 1, 1, 1],
            array_map(static fn (string $act): int => $counted[$act] ?? 0, [
                'admin.company_authority_given', 'legal.closing_review_recorded', 'legal.closing_approved',
                'legal.closing_reopening_asked', 'legal.closing_first_signature', 'legal.closing_period_reopened',
            ]),
        );
        self::assertSame([2, 1], array_column(array_values(array_filter($history, static fn (array $row): bool => $row['action'] === 'legal.closing_approved')), 'version'));
    }

    // ── What is missing ───────────────────────────────────────────────────────────────

    #[Test]
    public function what_is_missing_holds_the_close_until_two_approvers_accept_it(): void
    {
        $id = $this->lackingAStep();
        $this->callAs($this->preparer, 'POST', self::URL.$id.'/review')->assertCreated();
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_REVIEW_CLOSING));
        $this->callAs($this->preparer, 'POST', self::URL.$id.'/approval')->assertUnprocessable()->assertJsonPath('problems', ['blocked']);

        [$first, $second] = [$this->closer($id, Permissions::LEGAL_APPROVE_CLOSING), $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING, second: true)];
        $this->asksToAccept($id, '2026-12-20');
        self::assertContains('you_prepared_it', $this->yes($this->preparer, $this->exception($first, $id)['waiting']['approval_id'])->assertUnprocessable()->json('problems'));

        $this->yes($first, $this->exception($first, $id)['waiting']['approval_id'])->assertOk();
        self::assertSame(ClosingException::ASKED, $this->exception($first, $id)['state']);
        self::assertCount(1, $this->page($first, $id)['readiness']['holding_the_close'], 'one approver alone accepted it');
        self::assertContains('you_signed_first', $this->yes($first, $this->exception($first, $id)['waiting']['approval_id'])->assertUnprocessable()->json('problems'));

        $this->yes($second, $this->exception($second, $id)['waiting']['approval_id'])->assertOk();
        $accepted = $this->exception($second, $id);
        self::assertSame(
            [ClosingException::ACCEPTED, 'The bank answers in January.', '2026-12-20', $this->preparer->name, [$first->name, $second->name]],
            [$accepted['state'], $accepted['because'], $accepted['until'], $accepted['asked_by'], array_column($accepted['accepted_by'], 'name')],
        );
        $readiness = $this->page($second, $id)['readiness'];
        self::assertSame([[], ['bank_and_cash_reconciled']], [$readiness['holding_the_close'], array_column($readiness['accepted_as_missing'], 'subject')]);

        // The review was of a period that did not say so yet. It is given again, and then it is signed.
        $this->callAs($this->preparer, 'POST', self::URL.$id.'/approval')->assertUnprocessable()->assertJsonPath('problems', ['review_not_standing']);
        $this->sendForApproval($id, $this->preparer);
        $this->yes($first, $this->waitingOn($id))->assertOk();

        // Its day passes. The approval stands, and what is still missing is said beside it.
        $this->travelTo(CarbonImmutable::parse('2026-12-21 08:00:00', 'Asia/Kuwait'));
        $page = $this->page($first, $id);
        self::assertSame([ClosingLifecycle::APPROVED, ClosingException::RAN_OUT], [$page['status'], $page['readiness']['exceptions'][0]['state']]);
        self::assertSame(['exception_ran_out'], array_column($page['readiness']['noticed_since_approval'], 'reason'));
    }

    #[Test]
    public function what_was_accepted_until_a_day_holds_the_close_again_after_it(): void
    {
        $id = $this->lackingAStep();
        $this->asksToAccept($id, '2026-12-20');

        foreach ([false, true] as $second) {
            $approver = $this->closer($id, Permissions::LEGAL_APPROVE_CLOSING, $second);
            $this->yes($approver, $this->exception($approver, $id)['waiting']['approval_id'])->assertOk();
        }

        $this->sendForApproval($id, $this->preparer);
        $this->travelTo(CarbonImmutable::parse('2026-12-21 08:00:00', 'Asia/Kuwait'));

        $this->yes($this->owner, $this->waitingOn($id))->assertUnprocessable()->assertJsonPath('problems', ['blocked']);
        self::assertSame(['bank_and_cash_reconciled'], array_column($this->page($this->owner, $id)['readiness']['holding_the_close'], 'subject'));
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** Money put in and one sale, in one month of a company's books. */
    private function tradesIn(Company $company, string $month): void
    {
        $this->journalEntry($company, $month.'-02', [['1010', '9000', '0'], ['3000', '0', '9000']], 'bank');
        $this->document($company, $month.'-05', '1000.000', '50.000');
    }

    /** Nobody assumes that a year begins in January. */
    private function fiscalYearOnRecord(): void
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Fixture Holding WLL', 'country_code' => 'KW', 'functional_currency' => 'KWD']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $this->company->id, 'odoo_connection_id' => $this->company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->owner->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'fact_key' => LegalFactKey::FISCAL_PERIOD, 'value' => ['start_month' => 1, 'start_day' => 1],
            'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2020-01-01', 'recorded_by' => $this->owner->id, 'recorded_at' => now(),
        ]);
    }

    /** Handed in, reviewed by whoever only reviews, and waiting for its approval. */
    private function sendForApproval(int $id, User $by): void
    {
        $this->callAs($by, 'POST', self::URL.$id.'/review')->assertCreated();
        $this->agreesTo($id, $this->closer($id, Permissions::LEGAL_REVIEW_CLOSING));
        $this->callAs($by, 'POST', self::URL.$id.'/approval')->assertCreated();
    }

    private function awaitingApproval(Company $company, string $asOf): int
    {
        $by = $this->userWithEverything([(int) $company->id]);
        $id = $this->readiedPeriod($by, $company, ClosingScope::MONTH, $asOf);
        $this->sendForApproval($id, $by);

        return $id;
    }

    /** November with every step done but the one that nobody has the papers for. */
    private function lackingAStep(): int
    {
        $id = $this->openedPeriod($this->preparer, $this->company, ClosingScope::MONTH, '2026-11-15');

        foreach (array_diff(array_keys(ChecklistRegistry::forScope(ClosingScope::MONTH)), ['bank_and_cash_reconciled']) as $step) {
            $this->callAs($this->preparer, 'PUT', self::URL.$id.'/checklist/'.$step)->assertOk();
        }

        return $id;
    }

    private function asksToAccept(int $id, string $until): void
    {
        [$hold] = $this->page($this->preparer, $id)['readiness']['holding_the_close'];
        self::assertSame(['bank_and_cash_reconciled', true], [$hold['subject'], $hold['may_be_accepted']]);

        $this->callAs($this->preparer, 'POST', self::URL.$id.'/exceptions', [
            'hold_digest' => $hold['digest'], 'because' => 'The bank answers in January.', 'until' => $until,
        ])->assertCreated();
    }

    /** @return array<string, mixed> the one exception of the period, as this person is shown it */
    private function exception(User $reader, int $id): array
    {
        return $this->page($reader, $id)['readiness']['exceptions'][0];
    }

    /** The owner lets somebody approve the closes of one company, from the first day to the end of the last. */
    private function delegates(User $to, string $from, string $until, ?Company $for = null): int
    {
        return (int) $this->callAs($this->owner, 'POST', "/api/v1/admin/users/{$to->id}/company-permissions", [
            'permission' => Permissions::LEGAL_APPROVE_CLOSING, 'company_ids' => [($for ?? $this->company)->id],
            'purpose' => 'While the finance director is away', 'from' => $from, 'until' => $until,
        ])->assertCreated()->json('data.0.id');
    }

    /** @return array<string, mixed> the period's own page as this person is shown it */
    private function page(User $reader, int $id): array
    {
        return $this->callAs($reader, 'GET', self::URL.$id.'?companies='.$this->companyOf($id))->assertOk()->json('data');
    }

    /** A step of the checklist recorded, which is preparing. */
    private function works(User $by, int $id, ?string $note = null): TestResponse
    {
        return $this->callAs($by, 'PUT', self::URL.$id.'/checklist/bank_and_cash_reconciled', array_filter(['note' => $note]));
    }

    /** Said yes on the page where everything that waits is decided, having seen exactly what is asked. */
    private function yes(User $by, int $approval): TestResponse
    {
        $asked = Approval::query()->withoutGlobalScopes()->findOrFail($approval);

        return $this->callAs($by, 'POST', self::APPROVALS.$approval.'/approval?companies='.$asked->company_id, [
            'seen_digest' => $asked->payload_digest, 'qualification' => 'Chartered accountant',
        ]);
    }

    /** Told on the page that it is not theirs and why, and refused for the same reason. */
    private function isRefused(User $by, int $id, string $why): void
    {
        $said = $this->page($by, $id)['waiting'];
        self::assertSame([false, $why], [$said['may_decide'], $said['why_not']['code'] ?? null]);
        self::assertContains($why, $this->yes($by, $this->waitingOn($id))->assertUnprocessable()->json('problems'));
    }

    /** They hold no permission for it, on this day and for this company. */
    private function isNotTheirs(User $by, int $id): void
    {
        self::assertFalse($this->page($by, $id)['waiting']['may_decide']);
        $this->yes($by, $this->waitingOn($id))->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
    }

    private function waitingOn(int $id): int
    {
        return (int) $this->approvalWaitingOn($id)->id;
    }

    private function companyOf(int $id): int
    {
        return (int) ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id)->company_id;
    }
}
