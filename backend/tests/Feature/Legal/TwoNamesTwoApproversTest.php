<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingScope;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** What two people have to sign rests on two people who may still sign. */
final class TwoNamesTwoApproversTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;
    use SignsInAfresh;

    private const URL = '/api/v1/legal/closing/periods/';

    private Company $company;

    private User $closer;

    private User $reviewer;

    private User $approver;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->journalEntry($this->company, '2026-11-02', [['1010', '9000', '0'], ['3000', '0', '9000']], 'bank');
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');
        $here = [(int) $this->company->id];
        $this->closer = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE,
            Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
        ], $here);
        $this->reviewer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_REVIEW_CLOSING], $here);
        $this->approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING], $here);
        $this->second = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING], $here);
    }

    /** Two approvers have to agree. The first of them is no approver any more when the second does. */
    #[Test]
    public function the_first_of_two_names_counts_only_while_whoever_gave_it_may_still_give_it(): void
    {
        $id = $this->reviewed();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $this->agree($this->approver, $id)->assertOk();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/reopening', ['reason' => 'A late bill.'])->assertCreated();
        $this->agree($this->approver, $id)->assertOk();
        $this->approver->permissionOverrides()->detach();
        $this->approver->forceFill(['is_active' => false])->save();

        $this->agree($this->second, $id)->assertUnprocessable()->assertJsonPath('problems', ['first_signature_gone']);

        self::assertTrue(ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id)->isApproved(), 'opened again by one approver');
    }

    #[Test]
    public function two_who_may_both_still_give_it_open_a_signed_period_again(): void
    {
        $id = $this->reviewed();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $this->agree($this->approver, $id)->assertOk();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/reopening', ['reason' => 'A late bill.'])->assertCreated();
        $this->agree($this->approver, $id)->assertOk();
        $this->agree($this->second, $id)->assertOk();

        self::assertFalse(ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id)->isApproved());
    }

    private function reviewed(): int
    {
        $id = (int) $this->callAs($this->closer, 'POST', '/api/v1/legal/closing/periods', [
            'company_id' => $this->company->id, 'scope' => ClosingScope::MONTH, 'as_of' => '2026-11-15',
        ])->assertCreated()->json('data.id');

        foreach (array_keys(ChecklistRegistry::forScope(ClosingScope::MONTH)) as $key) {
            $this->callAs($this->closer, 'PUT', self::URL.$id.'/checklist/'.$key)->assertOk();
        }

        $this->callAs($this->closer, 'PUT', self::URL.$id.'/reviewer', ['reviewer_id' => $this->reviewer->id])->assertOk();
        $this->callAs($this->closer, 'POST', self::URL.$id.'/review')->assertCreated();
        $this->agree($this->reviewer, $id)->assertOk();

        return $id;
    }

    private function agree(User $by, int $id): TestResponse
    {
        $waiting = $this->last($id, Approval::PENDING);

        return $this->callAs($by, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', ['seen_digest' => $waiting->payload_digest, 'qualification' => 'Chartered accountant']);
    }

    private function last(int $id, string $status): Approval
    {
        return Approval::query()->withoutGlobalScopes()->where('subject_type', ClosingPeriod::class)->where('subject_id', $id)
            ->where('status', $status)->orderByDesc('id')->firstOrFail();
    }
}
