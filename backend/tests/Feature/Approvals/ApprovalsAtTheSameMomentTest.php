<?php

declare(strict_types=1);

namespace Tests\Feature\Approvals;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingScope;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AtTheSameMoment;
use Tests\Support\KeepsBooks;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

final class ApprovalsAtTheSameMomentTest extends TestCase
{
    use AtTheSameMoment;
    use KeepsBooks;
    use RefreshDatabase;
    use SignsInAfresh;

    private const URL = '/api/v1/legal/closing/periods/';

    private Company $company;

    private User $closer;

    private User $reviewer;

    private User $approver;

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
    }

    /** A button pressed twice. The key is there so that the second finds what the first raised. */
    #[Test]
    public function the_same_request_twice_at_once_is_one_request(): void
    {
        $this->contextFor($this->closer);
        $ask = fn (): array => app(ApprovalGate::class)->request(
            operation: ApprovalOperation::PLANNED_CASH_APPROVE, by: $this->closer, payload: ['amount' => '10.000'],
            companyId: (int) $this->company->id, idempotencyKey: 'pressed-twice',
        );
        $first = null;
        $this->meanwhile(static function () use ($ask, &$first): void {
            [$first] = $ask();
        });

        [$again, $problems] = $ask();

        self::assertSame([[], (int) $first?->id], [$problems, (int) $again?->id]);
    }

    #[Test]
    public function a_request_that_the_index_turns_away_is_looked_for_again_and_no_fault(): void
    {
        $this->contextFor($this->closer);
        $ask = fn (): array => app(ApprovalGate::class)->request(
            operation: ApprovalOperation::PLANNED_CASH_APPROVE, by: $this->closer, payload: ['amount' => '10.000'],
            companyId: (int) $this->company->id, idempotencyKey: 'pressed-twice',
        );
        $this->asItIsWritten(Approval::class, static fn (): array => $ask());

        [$one, $problems] = $ask();

        self::assertSame([[], (int) $one?->id], [$problems, (int) Approval::query()->withoutGlobalScopes()->sole()->id]);
    }

    /** The signature is given while the reviewer takes the review back, which the page says goes signature first. */
    #[Test]
    public function a_period_is_not_left_signed_on_a_review_that_was_taken_back(): void
    {
        $id = $this->reviewed();
        $review = $this->last($id, Approval::APPROVED);
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $waiting = $this->last($id, Approval::PENDING);
        $signed = null;
        $this->meanwhile(function () use ($waiting, &$signed): void {
            $signed = app(ApprovalGate::class)->approve((int) $waiting->id, $this->approver, $waiting->payload_digest, null, 'Chartered accountant')[1];
        });

        [, $refused] = $this->here(fn (): array => app(ApprovalGate::class)->takeBack((int) $review->id, $this->reviewer, 'I was wrong about the bank.'));

        self::assertSame([], $signed);
        $period = ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id);
        self::assertSame([['approval_rests_on_it'], true, false], [$refused, $period->isApproved(), $review->refresh()->wasTakenBack()]);
    }

    /** The other way round: the review goes first, and nobody signs on it. */
    #[Test]
    public function a_period_is_not_signed_on_a_review_that_is_taken_back_meanwhile(): void
    {
        $id = $this->reviewed();
        $review = $this->last($id, Approval::APPROVED);
        $this->callAs($this->closer, 'POST', self::URL.$id.'/approval')->assertCreated();
        $waiting = $this->last($id, Approval::PENDING);
        $this->meanwhile(fn (): array => app(ApprovalGate::class)->takeBack((int) $review->id, $this->reviewer, 'I was wrong about the bank.'));

        [$signed, $problems] = $this->here(fn (): array => app(ApprovalGate::class)->approve((int) $waiting->id, $this->approver, $waiting->payload_digest, null, 'Chartered accountant'));

        self::assertNull($signed);
        self::assertSame(['not_pending'], $problems);
        self::assertSame([false, true], [ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($id)->isApproved(), $review->refresh()->wasTakenBack()]);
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

    private function here(Closure $do): mixed
    {
        return app(CompanyContext::class)->runOver([(int) $this->company->id], $do);
    }
}
