<?php

declare(strict_types=1);

namespace Tests\Feature\Consolidation;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Consolidation\Papers\ChartDesk;
use App\Http\Support\Consolidation\GroupAccess;
use App\Jobs\RunConsolidation;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunPart;
use App\Models\ConsolidationStructure;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\TestCase;

/**
 * Who may see a group, prepare for it and approve, and what somebody without the whole of it is told.
 */
final class ConsolidationDoorsTest extends TestCase
{
    use ConsolidatesAGroup;
    use RefreshDatabase;

    private const NAMES = 'api.v1.finance.consolidation.';

    private const BASE = '/api/v1/finance/consolidation';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
    }

    // -------------------------------------------------------------- permissions

    /**
     * Every address costs the key of viewing. Whatever writes costs the key of preparing, a decision the
     * key of approving, and whatever shows an amount every key a balance sheet asks for.
     */
    #[Test]
    public function every_address_costs_the_keys_it_should(): void
    {
        $seen = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (! str_starts_with($name, self::NAMES)) {
                continue;
            }

            $seen++;
            $short = substr($name, strlen(self::NAMES));
            $showsAmounts = preg_match('/^groups\.(entries|matches|reports)\./', $short) === 1 && $short !== 'groups.reports.index';
            $decides = preg_match('/\.(approve|refuse)$/', $short) === 1;
            // Asking for a report changes no record of the group, and neither does putting one in a file.
            $prepares = $route->methods()[0] !== 'GET' && ! $decides && ! str_starts_with($short, 'groups.reports.');
            $asked = [];

            foreach ($route->gatherMiddleware() as $one) {
                if (is_string($one) && str_starts_with($one, 'permission:')) {
                    $asked[] = substr($one, 11);
                }
            }

            self::assertEqualsCanonicalizing(array_values(array_unique([
                Permissions::FINANCE_VIEW_CONSOLIDATION,
                // What a journal rests on is asked by the permission itself and not once more at the door.
                ...$showsAmounts ? array_diff(self::READS, [Permissions::FINANCE_VIEW_TAX, Permissions::INVENTORY_VIEW_VALUATION]) : [],
                ...$short === 'groups.reports.entries' ? [Permissions::FINANCE_VIEW_JOURNAL_DETAILS] : [],
                ...$prepares ? [Permissions::FINANCE_PREPARE_CONSOLIDATION] : [],
                ...$decides ? [Permissions::FINANCE_APPROVE_CONSOLIDATION] : [],
                ...$short === 'groups.reports.export' ? [Permissions::REPORTS_EXPORT, Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS] : [],
            ])), $asked, $short);
            self::assertSame(str_ends_with($short, '.approve'), in_array('reauth', $route->gatherMiddleware(), true), $short.' asks for the password again where something is approved, and nowhere else');
        }

        self::assertSame(62, $seen);
    }

    #[Test]
    public function every_other_key_together_opens_none_of_it(): void
    {
        $keys = [Permissions::FINANCE_VIEW_CONSOLIDATION, Permissions::FINANCE_PREPARE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION];
        $stranger = $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), $keys)), $this->all());

        self::assertTrue($stranger->hasPermission(Permissions::REPORTS_VIEW_COMBINED));
        $this->actingAs($stranger)->getJson(self::BASE.'/groups')->assertForbidden();
        $this->actingAs($stranger)->getJson($this->at())->assertForbidden();
        $this->actingAs($stranger)->postJson($this->at('/reports'), $this->quarter())->assertForbidden();
    }

    #[Test]
    public function seeing_a_group_is_not_preparing_for_it_and_preparing_is_not_approving(): void
    {
        $reader = $this->userWith(self::READS, $this->all());
        $this->actingAs($reader)->getJson($this->at())->assertOk()->assertJsonPath('data.may', [
            'prepare' => false, 'approve' => false, 'see_figures' => true, 'see_entries' => false, 'export' => false, 'lacks' => [],
        ]);
        $this->actingAs($reader)->postJson($this->at('/structures'), $this->structure())->assertForbidden();
        $this->actingAs($reader)->postJson($this->at('/matches/find'), ['from' => '2026-01-01', 'to' => '2026-03-31'])->assertForbidden();

        $waiting = $this->putUp('/structures', $this->structure());
        $decision = ['seen_digest' => $waiting['approval']['digest']];
        $this->actingAs($this->preparer)->postJson($this->at('/structures/'.$waiting['id'].'/approve'), $decision)->assertForbidden();
        $this->actingAs($this->approver)->postJson($this->at('/structures'), $this->structure())->assertForbidden();
        $this->actingAs($this->approver)->postJson($this->at('/structures/'.$waiting['id'].'/approve'), $decision)->assertOk()->assertJsonPath('data.status.code', ConsolidationStructure::APPROVED);
    }

    /** The key of consolidation says nothing about an amount, and the page says which keys are wanting. */
    #[Test]
    public function without_every_key_of_a_balance_sheet_there_is_a_group_and_no_figure(): void
    {
        $this->approveTheBasis();
        $run = $this->report();
        $reader = $this->userWith(array_values(array_diff(self::READS, [Permissions::FINANCE_VIEW_PAYROLL_EXPENSES])), $this->all());

        $this->actingAs($reader)->getJson($this->at())->assertOk()
            ->assertJsonPath('data.may.see_figures', false)->assertJsonPath('data.may.lacks.0.key', Permissions::FINANCE_VIEW_PAYROLL_EXPENSES);
        $this->actingAs($reader)->getJson($this->at('/reports/'.$run->id))->assertForbidden();
        $this->actingAs($reader)->getJson($this->at('/entries'))->assertForbidden();
        $this->actingAs($reader)->getJson($this->at('/matches'))->assertForbidden();
        // The policy and the structure carry no amount.
        $this->actingAs($reader)->getJson($this->at('/policies'))->assertOk()->assertJsonCount(1, 'data');
    }

    // -------------------------------------------------------------- the second person

    /** The owner is subject to it as anybody is. */
    #[Test]
    public function nobody_approves_what_they_wrote_and_the_owner_does_not_either(): void
    {
        $owner = $this->userWith([], $this->all(), isOwner: true);

        foreach ([$this->userWith([...self::READS, Permissions::FINANCE_PREPARE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION], $this->all()), $owner] as $both) {
            $waiting = $this->putUp('/policies', $this->policy(), $both);
            $at = $this->at('/policies/'.$waiting['id']);

            self::assertFalse($waiting['may']['decide']);
            $this->actingAs($both)->postJson($at.'/approve', ['seen_digest' => $waiting['approval']['digest']])->assertUnprocessable();
            self::assertSame(ConsolidationPolicy::WAITING, ConsolidationPolicy::query()->withoutGlobalScopes()->findOrFail($waiting['id'])->status);
            $this->actingAs($both)->postJson($at.'/take-back')->assertOk();
            $this->actingAs($both)->deleteJson($at)->assertOk();
        }
    }

    #[Test]
    public function whoever_wrote_it_does_not_approve_it_because_somebody_else_put_it_up(): void
    {
        $both = $this->userWith([...self::READS, Permissions::FINANCE_PREPARE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION], $this->all());
        $id = $this->actingAs($both)->postJson($this->at('/policies'), $this->policy())->assertCreated()->json('data.id');
        $at = $this->at('/policies/'.$id);
        $digest = $this->actingAs($this->preparer)->postJson($at.'/put-up')->assertOk()->json('data.approval.digest');

        $this->actingAs($both)->getJson($at)->assertOk()->assertJsonPath('data.may.decide', false)->assertJsonPath('data.decided_by_another.code', 'you_prepared_it');
        $this->actingAs($both)->postJson($at.'/approve', ['seen_digest' => $digest])->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
        $this->actingAs($this->approver)->postJson($at.'/approve', ['seen_digest' => $digest])->assertOk();
    }

    /** One word of it changed by a colleague does not make it the colleague's. */
    #[Test]
    public function whoever_wrote_any_of_it_does_not_approve_it_because_somebody_else_wrote_in_it_last(): void
    {
        $both = $this->userWith([...self::READS, Permissions::FINANCE_PREPARE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION], $this->all());
        $at = $this->at('/policies/'.$this->actingAs($both)->postJson($this->at('/policies'), $this->policy())->assertCreated()->json('data.id'));

        $this->actingAs($this->preparer)->putJson($at, $this->policy(['note' => 'Read once more.']))->assertOk()->assertJsonPath('data.prepared_by', $this->preparer->name);
        $digest = $this->actingAs($this->preparer)->postJson($at.'/put-up')->assertOk()->json('data.approval.digest');

        self::assertSame([(int) $both->id, (int) $this->preparer->id], ConsolidationPolicy::query()->withoutGlobalScopes()->sole()->preparers());
        $this->actingAs($both)->getJson($at)->assertOk()->assertJsonPath('data.may.decide', false)->assertJsonPath('data.decided_by_another.code', 'you_prepared_it');
        $this->actingAs($both)->postJson($at.'/approve', ['seen_digest' => $digest])->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
        $this->actingAs($this->approver)->postJson($at.'/approve', ['seen_digest' => $digest])->assertOk();
    }

    /** What somebody dropped can be started from. It stays theirs until somebody else has approved it. */
    #[Test]
    public function accounts_copied_from_a_version_nobody_approved_are_still_the_work_of_whoever_wrote_that(): void
    {
        $both = $this->userWith([...self::READS, Permissions::FINANCE_PREPARE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION], $this->all());
        $dropped = $this->actingAs($both)->postJson($this->at('/charts'), ['effective_from' => '2025-01-01', 'start' => ChartDesk::TYPES])->assertCreated()->json('data.id');
        $this->actingAs($both)->deleteJson($this->at('/charts/'.$dropped))->assertOk();

        $copy = fn (int $from): int => $this->actingAs($this->preparer)
            ->postJson($this->at('/charts'), ['effective_from' => '2025-01-01', 'start' => ChartDesk::VERSION, 'from_id' => $from])->assertCreated()->json('data.id');
        $wrote = static fn (int $chart): array => ConsolidationChart::query()->withoutGlobalScopes()->findOrFail($chart)->preparers();

        $second = $copy($dropped);
        $at = $this->at('/charts/'.$second);
        $digest = $this->actingAs($this->preparer)->postJson($at.'/put-up')->assertOk()->json('data.approval.digest');
        self::assertEqualsCanonicalizing([(int) $both->id, (int) $this->preparer->id], $wrote($second));
        $this->actingAs($both)->postJson($at.'/approve', ['seen_digest' => $digest])->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);

        $this->actingAs($this->approver)->postJson($at.'/approve', ['seen_digest' => $digest])->assertOk();
        self::assertSame([(int) $this->preparer->id], $wrote($copy($second)), 'what was approved is nobody\'s unfinished work');
    }

    /** The trail has an entry for every draft and every change, so what was written before the upgrade is not lost. */
    #[Test]
    public function the_upgrade_takes_everybody_who_wrote_in_a_paper_from_the_trail(): void
    {
        $first = $this->userWith([...self::READS, Permissions::FINANCE_PREPARE_CONSOLIDATION], $this->all());
        $at = $this->at('/policies/'.$this->actingAs($first)->postJson($this->at('/policies'), $this->policy())->assertCreated()->json('data.id'));
        $this->actingAs($this->preparer)->putJson($at, $this->policy(['note' => 'Read once more.']))->assertOk();

        $upgrade = require database_path('migrations/2027_03_16_090000_what_a_group_rests_on_names_everybody_who_wrote_it.php');
        $upgrade->down();
        $upgrade->up();

        self::assertEqualsCanonicalizing([(int) $first->id, (int) $this->preparer->id], ConsolidationPolicy::query()->withoutGlobalScopes()->sole()->written_by);
    }

    // -------------------------------------------------------------- the list of approvals

    /**
     * Whoever may approve for a group and may not see a balance sheet is told there that an entry waits,
     * and neither what it says nor how to say yes to it. The page of the group asks for the same.
     */
    #[Test]
    public function the_list_of_approvals_is_no_cheaper_way_to_the_amounts_of_an_entry(): void
    {
        $this->approveTheBasis();
        $waiting = $this->putUp('/entries', $this->entry('equity', 'asset_non_current', '240', $this->dollars, ConsolidationAdjustment::INVESTMENT));
        $at = '/api/v1/legal/approvals/'.$waiting['approval']['id'];
        $decision = ['seen_digest' => $waiting['approval']['digest']];
        $keys = [...self::READS, Permissions::LEGAL_VIEW, Permissions::FINANCE_APPROVE_CONSOLIDATION];

        $cheap = $this->userWith(array_values(array_diff($keys, [Permissions::FINANCE_VIEW_BANK_BALANCES])), $this->all());
        $this->actingAs($cheap)->getJson($at)->assertOk()
            ->assertJsonPath('data.payload', null)->assertJsonPath('data.summary', null)->assertJsonPath('data.may_decide', false);
        $listed = $this->actingAs($cheap)->getJson('/api/v1/legal/approvals?operation='.ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE)->assertOk();
        self::assertSame([[]], $listed->json('data.*.turns_on'));
        self::assertNotContains(ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE, $listed->json('meta.may_decide'));
        $this->actingAs($cheap)->postJson($at.'/approval', $decision)->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
        $this->actingAs($cheap)->postJson($at.'/refusal', $decision)->assertForbidden();

        $whole = $this->userWith($keys, $this->all());
        $this->actingAs($whole)->getJson($at)->assertOk()->assertJsonPath('data.payload.number', 1)->assertJsonPath('data.may_decide', true);
        $this->actingAs($whole)->postJson($at.'/approval', $decision)->assertOk();
    }

    /** Written out in one place and read off the page of a balance sheet in the other. */
    #[Test]
    public function an_entry_costs_in_the_list_of_approvals_what_it_costs_on_the_page_of_the_group(): void
    {
        self::assertEqualsCanonicalizing(GroupAccess::figures(), ApprovalOperation::alsoCosts(ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE));
    }

    /** What is asked about a group names no company of its own. Under none it would be told to everybody who may read the trail. */
    #[Test]
    public function what_was_asked_about_a_group_stands_on_the_trail_under_its_head(): void
    {
        $waiting = $this->putUp('/policies', $this->policy());
        $read = fn (Company $of): array => $this->actingAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_AUDIT_LOG], [$of->id]))
            ->getJson('/api/v1/admin/audit-log?action=legal.approval.requested')->assertOk()->json('data.*.subject.id');

        self::assertSame([(int) $this->head->id], AuditLog::query()->where('action', 'legal.approval.requested')->pluck('company_id')->map(intval(...))->all());
        self::assertSame([(string) $waiting['approval']['id']], $read($this->head));
        self::assertSame([], $read($this->otherCompany()));
    }

    /** And whoever sends it back says why. */
    #[Test]
    public function what_was_read_is_what_is_approved(): void
    {
        $waiting = $this->putUp('/policies', $this->policy());
        $at = $this->at('/policies/'.$waiting['id']);

        $this->actingAs($this->approver)->postJson($at.'/approve', ['seen_digest' => str_repeat('0', 64)])->assertUnprocessable()->assertJsonPath('problems', ['digest_mismatch']);
        $this->actingAs($this->preparer)->putJson($at, $this->policy(['flows_rate' => ConsolidationPolicy::TRANSACTION_DATE]))->assertUnprocessable()->assertJsonPath('problems', ['it_is_waiting']);
        $this->actingAs($this->approver)->postJson($at.'/refuse', ['seen_digest' => $waiting['approval']['digest']])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->actingAs($this->approver)->postJson($at.'/refuse', ['seen_digest' => $waiting['approval']['digest'], 'note' => 'State the source of the rates.'])->assertOk();
        self::assertSame(1, Approval::query()->withoutGlobalScopes()->where('consolidation_group_id', $this->group->id)->where('status', 'rejected')->count());
    }

    /** It is there to be read. What still waits in it can be taken back, and nothing in it can be approved. */
    #[Test]
    public function nothing_is_added_to_a_group_that_was_put_away(): void
    {
        $waiting = $this->putUp('/policies', $this->policy());
        $at = $this->at('/policies/'.$waiting['id']);
        $this->actingAs($this->preparer)->postJson($this->at('/archive'))->assertOk()->assertJsonPath('data.may.prepare', false);

        $refused = ['problems', ['group_is_put_away']];
        $this->actingAs($this->approver)->postJson($at.'/approve', ['seen_digest' => $waiting['approval']['digest']])->assertUnprocessable()->assertJsonPath(...$refused);
        $this->actingAs($this->preparer)->postJson($at.'/take-back')->assertOk()->assertJsonPath('data.may.put_up', false);
        $this->actingAs($this->preparer)->postJson($at.'/put-up')->assertUnprocessable()->assertJsonPath(...$refused);
        $this->actingAs($this->preparer)->postJson($this->at('/structures'), $this->structure())->assertUnprocessable()->assertJsonPath(...$refused);
        $this->actingAs($this->preparer)->postJson($this->at('/reports'), $this->quarter())->assertUnprocessable()->assertJsonPath(...$refused);
    }

    // -------------------------------------------------------------- the way back to an entry

    /** What is earned stands on the credit side of the books. The entries state it the way the report does, without a minus sign. */
    #[Test]
    public function the_entries_behind_an_amount_come_to_what_the_report_took(): void
    {
        $this->approveTheBasis();
        $this->takeOutTheInvestment($this->dollars, '240');
        $run = $this->report();
        $behind = fn (string $type, string $side): TestResponse => $this->actingAs($this->preparer)->getJson($this->at('/reports/'.$run->id.'/parts/'.
            $this->lineOf($run, 'account:'.$this->groupAccount($type))->madeOf->where('side', $side)->firstWhere('company_id', $this->dollars->id)->id.'/entries'));

        foreach (['income' => '400', 'equity' => '1000', 'asset_cash' => '1300', 'expense' => '100'] as $type => $amount) {
            $behind($type, ConsolidationRunPart::COMPANIES)->assertOk()
                ->assertJsonPath('meta.net.meta.exact', $amount)->assertJsonPath('meta.net.currency', 'USD')->assertJsonPath('meta.agrees', true);
        }

        // An entry of the group is not one of the books, and nobody is shown entries that are not behind it.
        $behind('equity', ConsolidationRunPart::ADJUSTMENTS)->assertUnprocessable()->assertJsonPath('problems', ['part_has_no_entries']);
    }

    // -------------------------------------------------------------- companies somebody does not hold

    #[Test]
    public function whoever_holds_part_of_a_group_sees_that_part_and_none_of_what_the_whole_rests_on(): void
    {
        $this->approveTheBasis();
        $run = $this->report();
        $part = $this->userWith([...self::READS, Permissions::FINANCE_PREPARE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION, Permissions::REPORTS_EXPORT], [$this->head->id]);

        $shown = $this->actingAs($part)->getJson($this->at())->assertOk();
        $shown->assertJsonPath('data.holds_all', false)->assertJsonPath('data.company_count', 3)->assertJsonPath('data.governs', null)->assertJsonPath('data.in_hand', null);
        self::assertSame([$this->head->id], array_column($shown->json('data.companies'), 'id'));
        self::assertStringNotContainsString('Beta Second Company', $shown->getContent());

        $structure = ConsolidationStructure::query()->withoutGlobalScopes()->firstOrFail();
        $this->actingAs($part)->getJson($this->at('/structures'))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($part)->getJson($this->at('/structures/'.$structure->id))->assertNotFound();
        $this->actingAs($part)->postJson($this->at('/structures'), $this->structure())->assertNotFound();
        $this->actingAs($part)->getJson($this->at('/reports/'.$run->id))->assertNotFound();
        $this->actingAs($part)->postJson($this->at('/reports/'.$run->id.'/export'), ['format' => 'csv'])->assertNotFound();

        $nobody = $this->userWith(self::READS, [$this->otherCompany()->id]);
        $this->actingAs($nobody)->getJson($this->at())->assertNotFound();
        $this->actingAs($nobody)->getJson(self::BASE.'/groups')->assertOk()->assertJsonCount(0, 'data');
    }

    /** They are told there is a group. What it is called and whether it is kept is for whoever holds all of it. */
    #[Test]
    public function whoever_holds_part_of_a_group_neither_renames_it_nor_puts_it_away(): void
    {
        $part = $this->holderOfTwo();

        $this->actingAs($part)->getJson($this->at())->assertOk()->assertJsonPath('data.may.prepare', false);
        $this->actingAs($part)->putJson($this->at(), ['name' => 'Another name'])->assertNotFound();
        $this->actingAs($part)->postJson($this->at('/archive'))->assertNotFound();

        $kept = ConsolidationGroup::query()->withoutGlobalScopes()->sole();
        self::assertSame(['Fixture group', null], [$kept->name, $kept->archived_at]);
        self::assertSame(['finance.consolidation.group_opened'], AuditLog::query()->where('action', 'like', 'finance.consolidation.%')->pluck('action')->all());

        $this->actingAs($this->preparer)->putJson($this->at(), ['name' => 'Another name'])->assertOk()->assertJsonPath('data.name', 'Another name');
        $this->actingAs($this->preparer)->postJson($this->at('/archive'))->assertOk();
        $this->actingAs($this->preparer)->putJson($this->at(), ['name' => 'A third'])->assertUnprocessable()->assertJsonPath('problems', ['group_is_put_away']);
    }

    /** The trail is read by the companies of its reader as well, and a group is known to nobody who holds none of its own. */
    #[Test]
    public function what_a_group_is_called_is_on_the_trail_of_its_own_companies_only(): void
    {
        $this->actingAs($this->preparer)->putJson($this->at(), ['name' => 'Another name', 'name_ar' => 'اسم آخر'])->assertOk();
        $trail = fn (Company $of): TestResponse => $this->actingAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_AUDIT_LOG], [$of->id]))
            ->getJson('/api/v1/admin/audit-log')->assertOk();

        $theirs = $trail($this->head);
        self::assertEqualsCanonicalizing(['finance.consolidation.group_opened', 'finance.consolidation.group_renamed'], $theirs->json('meta.actions'));
        self::assertStringContainsString('Another name', $theirs->getContent());

        $strangers = $trail($this->otherCompany());
        self::assertSame([], $strangers->json('meta.actions'));
        self::assertStringNotContainsString('Another name', $strangers->getContent());
    }

    /**
     * Both documents are of companies they hold, so they see the two beside each other. What is said of
     * them changes the report of all three.
     */
    #[Test]
    public function whoever_holds_part_of_a_group_does_not_say_what_its_dealings_are(): void
    {
        $sold = $this->headBooks->invoice('INV/2026/0001', '2026-02-10', ['untaxed' => '62', 'partner' => $this->headBooks->partner('Beta Second Company')]);
        $bought = $this->dollarBooks->bill('BILL/2026/0001', '2026-02-12', ['untaxed' => '200', 'partner' => $this->dollarBooks->partner('First Company'), 'ref' => 'INV/2026/0001']);
        $quarter = ['from' => '2026-01-01', 'to' => '2026-03-31'];
        $this->actingAs($this->preparer)->postJson($this->at('/matches/find'), $quarter)->assertOk()->assertJsonPath('data.proposed', 1);
        $match = ConsolidationMatch::query()->withoutGlobalScopes()->sole();
        $part = $this->holderOfTwo();

        $seen = $this->actingAs($part)->getJson($this->at('/matches/'.$match->id))->assertOk()->json('data.digest');

        // Whether what was sent is whole or not, they are told the same.
        foreach ([
            '/matches/find' => $quarter,
            '/matches' => ['sold_id' => $sold->id, 'bought_id' => $bought->id],
            '/matches/'.$match->id.'/decision' => ['state' => ConsolidationMatch::VERIFIED, 'seen_digest' => $seen],
            '/matches/decisions' => ['ids' => [$match->id], 'state' => ConsolidationMatch::VERIFIED, 'seen_digests' => [$match->id => $seen]],
        ] as $address => $sent) {
            $this->actingAs($part)->postJson($this->at($address), $sent)->assertNotFound();
        }

        $this->actingAs($part)->postJson($this->at('/matches/'.$match->id.'/decision'), [])->assertNotFound();
        $this->actingAs($part)->postJson($this->at('/matches/decisions'), [])->assertNotFound();

        self::assertSame(ConsolidationMatch::CANDIDATE, $match->fresh()->state);
        $this->actingAs($this->preparer)->postJson($this->at('/matches/'.$match->id.'/decision'), ['state' => ConsolidationMatch::VERIFIED, 'seen_digest' => $seen])->assertOk();
    }

    /** The policy is of the whole group and a combined view of some of it, so what the rates came from may not be theirs to know. */
    #[Test]
    public function a_view_of_part_of_a_group_does_not_name_the_company_whose_rates_it_takes(): void
    {
        Queue::fake();
        $this->approved(ConsolidationPolicy::class, $this->policy(['rate_source' => ConsolidationPolicy::ONE_COMPANYS_RATES, 'rate_company_id' => $this->dollars->id]));
        $asked = ['kind' => ConsolidationRun::COMBINED, 'reach' => ConsolidationRun::COMPANIES, 'ids' => [$this->head->id, $this->riyals->id]] + $this->quarter();

        $told = $this->actingAs($this->userWith(self::READS, [$this->head->id, $this->riyals->id]))->postJson($this->at('/reports'), $asked)->assertCreated();
        $told->assertJsonPath('data.rests_on.policy.rate_source.code', ConsolidationPolicy::ONE_COMPANYS_RATES)->assertJsonPath('data.rests_on.policy.rate_company', null);
        self::assertStringNotContainsString($this->dollars->name, $told->getContent());

        $this->actingAs($this->preparer)->getJson($this->at('/reports/'.$told->json('data.id')))->assertOk()
            ->assertJsonPath('data.rests_on.policy.rate_company.id', (int) $this->dollars->id);
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: list<string>}> */
    public static function reaches(): array
    {
        return [
            'one company' => [ConsolidationRun::ONE_COMPANY, ['head'], ['head']],
            'chosen companies' => [ConsolidationRun::COMPANIES, ['head', 'riyals'], ['head', 'riyals']],
            'one Odoo account' => [ConsolidationRun::ONE_ACCOUNT, ['dollars'], ['dollars', 'riyals']],
            'chosen Odoo accounts' => [ConsolidationRun::ACCOUNTS, ['head', 'dollars'], ['head', 'dollars', 'riyals']],
            'the whole group' => [ConsolidationRun::WHOLE_GROUP, [], ['head', 'dollars', 'riyals']],
        ];
    }

    /**
     * @param  list<string>  $chosen
     * @param  list<string>  $taken
     */
    #[Test]
    #[DataProvider('reaches')]
    public function a_reader_chooses_what_is_added_and_the_report_keeps_what_was_chosen(string $reach, array $chosen, array $taken): void
    {
        Queue::fake();
        $this->approved(ConsolidationPolicy::class, $this->policy());
        $reader = $this->userWith(self::READS, $this->all());
        $isAccount = in_array($reach, [ConsolidationRun::ONE_ACCOUNT, ConsolidationRun::ACCOUNTS], true);
        $ids = array_map(fn (string $one): int => (int) ($isAccount ? $this->{$one}->odoo_connection_id : $this->{$one}->id), $chosen);

        $asked = $this->actingAs($reader)->postJson($this->at('/reports'), ['kind' => 'combined', 'reach' => $reach, 'ids' => $ids] + $this->quarter())->assertCreated();
        Queue::assertPushed(RunConsolidation::class, 1);
        $asked->assertJsonPath('data.reach.code', $reach)->assertJsonPath('data.kind.en', 'Combined view');
        self::assertEqualsCanonicalizing($ids, ConsolidationRun::query()->findOrFail($asked->json('data.id'))->reach_ids);
        self::assertCount(count($ids), $asked->json('data.chosen'), 'each is named');
        self::assertEqualsCanonicalizing(array_map(fn (string $one): int => (int) $this->{$one}->id, $taken), array_map(static fn (array $one): int => $one['company']['id'], $asked->json('data.companies')));

        // The same question again, before it is answered, is the same report.
        $this->actingAs($reader)->postJson($this->at('/reports'), ['kind' => 'combined', 'reach' => $reach, 'ids' => $ids] + $this->quarter())->assertOk()->assertJsonPath('data.id', $asked->json('data.id'));
        Queue::assertPushed(RunConsolidation::class, 1);
    }

    /** Never answered with the companies that are left. */
    #[Test]
    public function a_question_that_names_a_company_somebody_does_not_hold_is_answered_by_nothing(): void
    {
        Queue::fake();
        $this->approved(ConsolidationPolicy::class, $this->policy());
        $reader = $this->userWith(self::READS, [$this->head->id, $this->riyals->id]);
        $ask = fn (string $reach, array $ids) => $this->actingAs($reader)->postJson($this->at('/reports'), ['kind' => 'combined', 'reach' => $reach, 'ids' => $ids] + $this->quarter());

        $ask(ConsolidationRun::COMPANIES, [$this->head->id, $this->dollars->id])->assertNotFound();
        $ask(ConsolidationRun::ONE_COMPANY, [$this->dollars->id])->assertNotFound();
        $ask(ConsolidationRun::ONE_ACCOUNT, [$this->dollars->odoo_connection_id])->assertNotFound();
        $ask(ConsolidationRun::WHOLE_GROUP, [])->assertNotFound();
        self::assertSame(0, ConsolidationRun::query()->withoutGlobalScopes()->count());
        Queue::assertNothingPushed();

        $ask(ConsolidationRun::COMPANIES, [$this->head->id, $this->riyals->id])->assertCreated();
    }

    /** These keys are about a group. What else a company has stays behind the keys and the grants it had. */
    #[Test]
    public function the_keys_of_consolidation_open_no_other_record_and_no_other_company(): void
    {
        $keys = [Permissions::FINANCE_VIEW_CONSOLIDATION, Permissions::FINANCE_PREPARE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION];
        $alone = $this->userWith($keys, [$this->head->id]);

        // They rest on the key of the finance pages, and open nothing without it.
        $this->actingAs($alone)->getJson('/api/v1/invoices')->assertForbidden();
        $this->actingAs($alone)->getJson('/api/v1/exports')->assertForbidden();
        $this->actingAs($alone)->getJson(self::BASE.'/options')->assertForbidden();

        $holder = $this->userWith([...$keys, Permissions::FINANCE_VIEW], [$this->head->id]);
        $this->actingAs($holder)->getJson('/api/v1/exports')->assertForbidden();
        self::assertSame([$this->head->id], array_column($this->actingAs($holder)->getJson(self::BASE.'/options')->assertOk()->json('data.companies'), 'id'));
        $this->actingAs($holder)->postJson(self::BASE.'/groups', ['name' => 'Another', 'head_company_id' => $this->head->id, 'company_ids' => [$this->dollars->id]])->assertNotFound();
    }

    // -------------------------------------------------------------- the file

    #[Test]
    public function the_file_goes_through_the_one_pipeline_and_costs_the_keys_of_both(): void
    {
        Storage::fake((string) config('premier.exports.disk', 'local'));
        $this->approveTheBasis();
        $run = $this->report();
        $at = $this->at('/reports/'.$run->id.'/export');

        $this->actingAs($this->preparer)->postJson($at, ['format' => 'csv'])->assertForbidden();
        $clerk = $this->userWith([...self::READS, Permissions::REPORTS_EXPORT], $this->all());
        $this->actingAs($clerk)->postJson($at, ['format' => 'csv'])->assertForbidden();
        $clerk = $this->userWith([...self::READS, Permissions::REPORTS_EXPORT, Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS], $this->all());
        $made = $this->actingAs($clerk)->postJson($at, ['format' => 'csv'])->assertCreated();

        $export = ReportExport::query()->withoutGlobalScopes()->findOrFail($made->json('data.id'));
        self::assertSame('formal_consolidation', $export->filters['view']);
        self::assertEqualsCanonicalizing($this->all(), $export->filters['companies']);

        $url = (string) parse_url((string) $made->json('data.download_url'), PHP_URL_PATH);
        $file = $this->actingAs($clerk)->get($url)->assertOk()->streamedContent();
        self::assertStringContainsString('5683.100', $file, 'the bank of all three');
        self::assertStringContainsString('A formal consolidation under the approved structure', $file);
        self::assertStringContainsString('This report is incomplete.', $file);

        // Whoever lost a company since has lost the file.
        $clerk->companies()->sync([$this->head->id]);
        self::assertGreaterThanOrEqual(400, $this->actingAs($clerk->fresh())->get($url)->getStatusCode());
    }

    // --------------------------------------------------------------

    private function at(string $path = ''): string
    {
        return self::BASE.'/groups/'.$this->group->id.$path;
    }

    /** @return list<int> */
    private function all(): array
    {
        return [(int) $this->head->id, (int) $this->dollars->id, (int) $this->riyals->id];
    }

    /** Somebody with every key there is for a group, who was given two of its three companies. */
    private function holderOfTwo(): User
    {
        return $this->userWith([...self::READS, Permissions::FINANCE_PREPARE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CONSOLIDATION], [$this->head->id, $this->dollars->id]);
    }

    /** A company of the first account that belongs to no group. */
    private function otherCompany(): Company
    {
        return Company::query()->withoutGlobalScopes()->where('odoo_connection_id', $this->head->odoo_connection_id)->whereKeyNot($this->head->id)->firstOrFail();
    }

    /** @return array<string, string> */
    private function quarter(): array
    {
        return ['kind' => 'combined', 'reach' => ConsolidationRun::WHOLE_GROUP, 'from' => '2026-01-01', 'to' => '2026-03-31'];
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array<string, mixed> as its author sees it once it waits
     */
    private function putUp(string $papers, array $given, ?User $by = null): array
    {
        $by ??= $this->preparer;
        $id = $this->actingAs($by)->postJson($this->at($papers), $given)->assertCreated()->json('data.id');

        return $this->actingAs($by)->postJson($this->at($papers.'/'.$id.'/put-up'))->assertOk()->json('data');
    }
}
