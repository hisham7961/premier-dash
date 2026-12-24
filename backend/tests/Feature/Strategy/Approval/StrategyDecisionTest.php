<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Approval;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Money\Money;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Models\Approval;
use App\Models\StrategyParty;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/**
 * A yes in the center is given to one version of one record of one company, by somebody who may.
 *
 * No part of the center asks for one yet, so a party stands in for its record.
 */
final class StrategyDecisionTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private StrategyParty $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_APPROVE, P::STRATEGY_PREPARE, P::STRATEGY_VIEW_FINANCE]);
        app(ApprovedRecords::class)->register(ApprovalOperation::STRATEGY_PLAN_APPROVE, ApprovesAParty::class);

        $this->record = StrategyParty::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->ours->id, 'name' => 'Spring plan', 'found_by' => 'look', 'confidence' => ['level' => 'low', 'because' => []],
        ]);
    }

    #[Test]
    public function a_yes_is_carried_out_once_and_the_person_who_prepared_it_may_give_it(): void
    {
        $request = $this->asked();
        $this->assertSame([], $this->answered($request));

        $this->assertSame('Approved', $this->fresh()->name_ar);
        $this->assertNotSame([], $this->answered($request));
    }

    #[Test]
    public function what_changed_since_it_was_asked_is_not_approved(): void
    {
        $request = $this->asked();
        $this->unattended($this->ours, fn () => $this->fresh()->update(['name' => 'Another plan']));

        $this->assertContains('state_moved', $this->answered($request));
        $this->assertNull($this->fresh()->name_ar);
    }

    #[Test]
    public function nothing_is_approved_for_a_company_the_center_is_off_for_nor_of_a_record_that_is_gone(): void
    {
        $request = $this->asked();
        $this->turnFor($this->ours, false);
        $this->assertContains('strategy_is_off', $this->answered($request));

        $this->turnFor($this->ours, true);
        $this->unattended($this->ours, fn () => $this->fresh()->delete());
        $this->assertContains('unknown:record', $this->answered($request));
    }

    #[Test]
    public function it_takes_the_permission_and_the_figures_it_shows(): void
    {
        $request = $this->asked();

        foreach ([[P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [P::STRATEGY_VIEW, P::STRATEGY_APPROVE]] as $toFew) {
            $this->assertNotSame([], $this->answered($request, $this->userWith($toFew, [$this->books['ours']->id])));
        }

        $this->assertSame([], $this->answered($request));
    }

    private function asked(): Approval
    {
        $what = app(ApprovesAParty::class)->whatIsApproved($this->record)->payload();
        [$request, $problems] = $this->readingAs($this->insider, fn (): array => app(ApprovalGate::class)->request(
            ApprovalOperation::STRATEGY_PLAN_APPROVE, $this->insider, $what,
            legalEntityId: (int) $this->ours->id, subjectType: 'strategy_parties', subjectId: (int) $this->record->id,
        ));
        $this->assertSame([], $problems);

        return $request;
    }

    /** @return list<string> */
    private function answered(Approval $request, ?User $by = null): array
    {
        $by ??= $this->insider;

        return $this->readingAs($by, static fn (): array => app(ApprovalGate::class)->approve((int) $request->id, $by, (string) $request->payload_digest))[1];
    }

    private function fresh(): StrategyParty
    {
        return StrategyParty::query()->withoutLegalEntityScope()->findOrFail($this->record->id);
    }
}

final class ApprovesAParty implements ApprovedRecord
{
    public function find(Approval $request, bool $lock = false): ?Model
    {
        return StrategyParty::query()->when($lock, static fn ($records) => $records->lockForUpdate())->find($request->subject_id);
    }

    public function whatIsApproved(Model $record): WhatIsApproved
    {
        return new WhatIsApproved($record->name, 1, hash('sha256', $record->name), Money::of('1200.500', 'KWD'), ['The shop opens in March'], until: '2027-12-31');
    }

    public function preparers(Model $record): array
    {
        return [];
    }

    public function objections(Model $record, User $by): array
    {
        return [];
    }

    public function decided(Model $record, Approval $decided, User $by): void
    {
        $record->update(['name_ar' => 'Approved']);
    }
}
