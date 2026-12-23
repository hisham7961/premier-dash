<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Domain\Notifications\NotificationTypes;
use App\Models\AppSetting;
use App\Models\CashFlowAssumption;
use App\Models\Company;
use App\Models\ConsolidationStructure;
use App\Models\ExpenseKindClassification;
use App\Models\Notification;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\Support\PostsExpensesOfUnknownKind;
use Tests\TestCase;

/**
 * A decision that is given on a page of the business is told to whoever gives it there.
 *
 * Planned cash, what to buy, how a company is set up for tax and what a group is added up by are decided
 * by people who need not open the legal centre. Its own notice leads to the centre's list, and goes to
 * whoever may decide and does not open the page.
 */
final class DecisionWaitingTest extends TestCase
{
    use ConsolidatesAGroup;
    use PostsExpensesOfUnknownKind;
    use RefreshDatabase;

    /** What it takes to open the page and decide there, by what is decided. */
    private const DECIDES = [
        ApprovalOperation::PLANNED_CASH_APPROVE => [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_PLAN_CASH],
        ApprovalOperation::REORDER_APPROVE => [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW, Permissions::INVENTORY_DECIDE_REORDER],
        ApprovalOperation::TAX_SETTINGS_CHANGE => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_APPROVE_SETTINGS],
        ApprovalOperation::EXPENSE_KIND_APPROVE => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_APPROVE_CLASSIFICATION],
        ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION],
    ];

    /** Which of those has to go for the page to stay closed. */
    private const WITHOUT_THE_PAGE = [
        ApprovalOperation::PLANNED_CASH_APPROVE => Permissions::FINANCE_VIEW,
        ApprovalOperation::REORDER_APPROVE => Permissions::INVENTORY_VIEW,
        ApprovalOperation::TAX_SETTINGS_CHANGE => Permissions::FINANCE_VIEW_TAX,
        ApprovalOperation::EXPENSE_KIND_APPROVE => Permissions::FINANCE_VIEW_EXPENSES,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        Queue::fake();
        AppSetting::set(
            ApprovalOperation::SECOND_PERSON_SETTING,
            [ApprovalOperation::PLANNED_CASH_APPROVE, ApprovalOperation::REORDER_APPROVE], 'legal', false, $this->preparer->id,
        );
    }

    /** @return iterable<string, array{string}> */
    public static function decisions(): iterable
    {
        foreach (array_keys(self::DECIDES) as $operation) {
            yield $operation => [$operation];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function decisionsAboutACompany(): iterable
    {
        foreach (array_keys(self::WITHOUT_THE_PAGE) as $operation) {
            yield $operation => [$operation];
        }
    }

    #[Test]
    #[DataProvider('decisions')]
    public function it_is_told_once_to_whoever_decides_it_on_its_page_and_leads_there(string $operation): void
    {
        [$asks, $decides] = [$this->somebody($operation), $this->somebody($operation)];
        $inTheCentreToo = $this->somebody($operation, [Permissions::LEGAL_VIEW]);
        $onlyReads = $this->userWith(array_values(array_diff(self::DECIDES[$operation], [ApprovalOperation::permissionFor($operation)])), $this->everyCompany());
        $elsewhere = $this->userWith(self::DECIDES[$operation], $operation === ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE ? [$this->head->id, $this->dollars->id] : [$this->dollars->id]);
        $owner = $this->userWith([], isOwner: true);

        $page = $this->ask($operation, $asks);
        $this->tell();
        $this->tell();

        $told = Notification::query()->whereIn('user_id', [$asks->id, $decides->id, $inTheCentreToo->id, $onlyReads->id, $elsewhere->id, $owner->id])->get();
        self::assertEqualsCanonicalizing([$decides->id, $inTheCentreToo->id, $owner->id], $told->pluck('user_id')->all());
        self::assertSame([NotificationTypes::DECISION_WAITING], $told->pluck('type')->unique()->values()->all());
        self::assertSame([$page], $told->pluck('deep_link')->unique()->values()->all());

        foreach ([[$decides, 1], [$asks, 0], [$onlyReads, 0], [$elsewhere, 0]] as [$person, $times]) {
            $this->actingAs($person)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', $times);
        }
    }

    #[Test]
    #[DataProvider('decisionsAboutACompany')]
    public function whoever_may_decide_and_does_not_open_the_page_is_sent_to_the_list_of_the_centre(string $operation): void
    {
        $asks = $this->somebody($operation);
        $withoutThePage = $this->userWith(
            [Permissions::LEGAL_VIEW, ...array_values(array_diff(self::DECIDES[$operation], [self::WITHOUT_THE_PAGE[$operation]]))],
            $this->everyCompany(),
        );

        $this->ask($operation, $asks);
        $this->tell();

        $told = Notification::query()->where('user_id', $withoutThePage->id)->sole();
        self::assertSame(
            [NotificationTypes::LEGAL_APPROVAL_PENDING, '/legal/approvals?request='.$told->data['approval_id']],
            [$told->type, $told->deep_link],
        );
    }

    /** What the gate would turn down is not waiting for them, whatever they hold. */
    #[Test]
    #[DataProvider('decisions')]
    public function whoever_the_gate_would_not_take_a_yes_from_is_not_told(string $operation): void
    {
        [$asks, $decides] = [$this->somebody($operation), $this->somebody($operation)];
        $decides->forceFill(['created_by' => $asks->id])->save();

        $this->ask($operation, $asks);
        $this->tell();

        self::assertSame(0, Notification::query()->whereIn('user_id', [$asks->id, $decides->id])->count());
    }

    /** One company of it can be out of use. The group is still the group, and is told of to whoever holds all of it. */
    #[Test]
    public function a_paper_of_a_group_is_told_while_the_group_stands(): void
    {
        $owner = $this->userWith([], isOwner: true);
        $this->ask(ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE, $this->preparer);

        $this->group->forceFill(['archived_at' => now()])->save();
        $this->tell();
        self::assertSame(0, Notification::query()->count(), 'nothing of a group that was put away waits for anybody');

        $this->group->forceFill(['archived_at' => null])->save();
        Company::query()->whereKey($this->riyals->id)->update(['is_active' => false]);
        $this->tell();

        $told = Notification::query()->where('user_id', $owner->id)->sole();
        self::assertEqualsCanonicalizing($this->everyCompany(), $told->needs_companies);
        self::assertStringContainsString('Fixture group', (string) $told->body);
        self::assertStringContainsString('مجموعة تجريبية', (string) $told->body_ar);
    }

    #[Test]
    public function its_switch_is_shown_to_whoever_may_give_one_of_these_decisions(): void
    {
        foreach (array_keys(self::DECIDES) as $operation) {
            $this->actingAs($this->somebody($operation));

            self::assertContains(NotificationTypes::DECISION_WAITING, $this->getJson('/api/v1/notifications/rules')->assertOk()->json('data.*.type'), $operation);
            $this->putJson('/api/v1/notifications/rules', ['type' => NotificationTypes::DECISION_WAITING, 'enabled' => false])->assertOk();
        }

        $this->actingAs($this->userWith([Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW, Permissions::INVENTORY_VIEW], $this->everyCompany()));

        self::assertNotContains(NotificationTypes::DECISION_WAITING, $this->getJson('/api/v1/notifications/rules')->assertOk()->json('data.*.type'));
        $this->putJson('/api/v1/notifications/rules', ['type' => NotificationTypes::DECISION_WAITING, 'enabled' => false])
            ->assertForbidden()->assertJsonPath('error', 'not_permitted');
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────────

    /** @param  list<string>  $and */
    private function somebody(string $operation, array $and = []): User
    {
        return $this->userWith([...self::DECIDES[$operation], ...$and], $this->everyCompany());
    }

    /** @return list<int> */
    private function everyCompany(): array
    {
        return [(int) $this->head->id, (int) $this->dollars->id, (int) $this->riyals->id];
    }

    /** Both kinds, in the order the schedule has them. */
    private function tell(): void
    {
        $this->artisan('notifications:evaluate --type=legal_approval_pending --type=decision_waiting')->assertSuccessful();
    }

    /** @return string the page it is decided on */
    private function ask(string $operation, User $by): string
    {
        $this->contextFor($by, [$this->head->id]);

        if ($operation === ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE) {
            [$paper, $problems] = app(PaperDesk::class)->draft(ConsolidationStructure::class, $this->group, $this->structure(), $by);
            self::assertSame([], $problems);
            [, $problems] = app(PaperDesk::class)->putUp($paper, $by, null);
            self::assertSame([], $problems);

            return "/finance/consolidation/{$this->group->id}/structures/{$paper->id}";
        }

        [$about, $page] = match ($operation) {
            ApprovalOperation::PLANNED_CASH_APPROVE => [CashFlowAssumption::query()->create([
                'company_id' => $this->head->id, 'direction' => 'outflow', 'label' => 'Loan', 'amount' => '500', 'currency' => 'KWD',
                'expected_on' => '2026-04-20', 'status' => CashFlowAssumption::PROPOSED, 'created_by' => $by->id,
            ]), '/cash-flow'],
            ApprovalOperation::REORDER_APPROVE => [$product = Product::query()->create([
                'odoo_connection_id' => $this->head->odoo_connection_id, 'odoo_id' => 601, 'name' => 'Fixture product', 'product_type' => 'consu',
                'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
            ]), '/reorder?product='.$product->id],
            ApprovalOperation::TAX_SETTINGS_CHANGE => [$this->head, '/legal/tax'],
            ApprovalOperation::EXPENSE_KIND_APPROVE => [ExpenseKindClassification::query()->create([
                'company_id' => $this->head->id, 'accounting_account_id' => $this->account($this->head, 602, 'Services', null)->id, 'kind' => 'expense',
                'valid_from' => '2026-04-01', 'reason' => 'Services bought in', 'proposed_by' => $by->id,
            ]), '/finance/account-kinds'],
        };

        [, $problems] = app(ApprovalGate::class)->request(
            $operation, $by, ['fixture' => 1], companyId: (int) $this->head->id, subjectType: $about::class, subjectId: (int) $about->id,
        );
        self::assertSame([], $problems);

        return $page;
    }
}
