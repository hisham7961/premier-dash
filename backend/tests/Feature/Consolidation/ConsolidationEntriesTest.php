<?php

declare(strict_types=1);

namespace Tests\Feature\Consolidation;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Consolidation\Papers\ChartDesk;
use App\Domain\Consolidation\Papers\EntryPaper;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Domain\Consolidation\Papers\ReversalDesk;
use App\Domain\Consolidation\Reason;
use App\Domain\Support\Figures;
use App\Models\Company;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\TestCase;

/**
 * The group's own entries: whose net worth each of them changes, which account it stands on for as long
 * as it counts, and what becomes of it once the group reports in another currency.
 *
 * With the 240 and the 80 paid for two of the companies taken out, the three have assets of 5683.1: 5180
 * in the bank of the first, 396.5 in that of the second (1300 dollars at 0.305) and 106.6 for half of
 * the third (2600 riyals at 0.082). The quarter's result is 617.2: 500 of the first, 92.6 of the second
 * (400 dollars at 0.3115 less 100 at 0.320) and 24.6 for half of the third (600 riyals at 0.082).
 */
final class ConsolidationEntriesTest extends TestCase
{
    use ConsolidatesAGroup;
    use RefreshDatabase;

    private const GONE = 'an_entry_stands_on_another';

    private const APART = 'account_is_not_the_same_throughout';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
    }

    // -------------------------------------------------------------- whose net worth an entry changes

    /**
     * The group owns 80 % of the second company, and that one owns 60 % of the third, for which it paid
     * 320 dollars: 96 dinars at 0.300. So 48 % of the third is the group's and 52 % is not.
     *
     * Other owners have a fifth of the second without the shares it holds, because the third stands in
     * the report by itself: 20 % of 396.5 less 96, which is 60.1. Of the third they have 52 % of 213.2,
     * which is 110.864. The net worth of all three is 5500 and 396.5 and 213.2, less 240 and 96.
     */
    #[Test]
    public function what_a_company_paid_for_another_is_not_counted_for_its_other_owners_as_well(): void
    {
        $this->booked($this->dollarBooks, '2025-12-15', ['asset_non_current', 'Shares in the third company'], ['asset_cash', 'Bank'], '320');
        $this->approveTheBasis(members: [
            $this->riyals->id => ['ownership' => '48', 'control' => ConsolidationMember::CONTROLLED, 'method' => ConsolidationMember::FULL],
        ]);
        $this->takeOutTheInvestment($this->dollars, '240');
        $this->approved(ConsolidationAdjustment::class, ['kind' => ConsolidationAdjustment::INVESTMENT] + $this->lines('2025-12-31', [
            ['equity', $this->riyals, '96', '0'], ['asset_non_current', $this->dollars, '0', '96'],
        ]));
        $run = $this->report();

        $this->assertTotals(['net_worth' => '5773.7', 'result' => '641.8'], $run);
        // Of the result they have a fifth of 92.6 and 52 % of 49.2.
        self::assertSame(['outside' => ['170.964', '44.104'], 'group' => ['5602.736', '597.696']], $this->shared($run));
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);
    }

    /**
     * The second company made 22 on goods the first still has. The cost is entered for the seller and the
     * stock for whoever holds it. What the seller earned is less by 22, and so is what it is worth: a
     * fifth of 70.6 and of 374.5 belongs to its other owners.
     */
    #[Test]
    public function a_profit_taken_out_of_a_company_lessens_what_its_other_owners_have_of_both(): void
    {
        $this->booked($this->headBooks, '2026-02-20', ['asset_current', 'Goods'], ['asset_cash', 'Bank'], '50');
        $this->basisWithInvestments();
        $entry = $this->approved(ConsolidationAdjustment::class, ['kind' => ConsolidationAdjustment::UNREALISED] + $this->lines('2026-03-31', [
            ['expense', $this->dollars, '22', '0'], ['asset_current', $this->head, '0', '22'],
        ]));
        $run = $this->report();

        $this->assertTotals(['assets' => '5661.1', 'result' => '595.2'], $run);
        self::assertSame(['outside' => ['74.9', '14.12'], 'group' => ['5586.2', '581.08']], $this->shared($run));

        // Entered for the year before, it has lessened the net worth since and is no cost of this quarter.
        $this->reversed($entry, '2026-03-31');
        $this->approved(ConsolidationAdjustment::class, ['kind' => ConsolidationAdjustment::UNREALISED] + $this->lines('2025-12-31', [
            ['expense', $this->dollars, '22', '0'], ['asset_current', $this->head, '0', '22'],
        ]));
        self::assertSame(['outside' => ['74.9', '18.52'], 'group' => ['5586.2', '598.68']], $this->shared($this->report()));
    }

    #[Test]
    public function what_was_paid_for_a_company_names_it_on_the_line_of_equity(): void
    {
        $this->approveTheBasis();
        $given = ['kind' => ConsolidationAdjustment::INVESTMENT] + $this->lines('2025-12-31', [
            ['equity', null, '240', '0'], ['asset_non_current', $this->dollars, '0', '240'],
        ]);

        self::assertSame(['say_whose_net_worth'], $this->refused($given));
        self::assertSame([], $this->refused(['kind' => 'other'] + $given));
    }

    // -------------------------------------------------------------- the account an entry stands on

    /** Goods come into the books, a type nobody had, and it sorts before the one the entries stand on. */
    #[Test]
    public function accounts_begun_from_the_types_keep_the_ones_there_are(): void
    {
        $this->basisWithInvestments();
        $shares = $this->groupAccount('asset_non_current');
        self::assertSame('1020', $shares);

        $this->booked($this->headBooks, '2026-02-20', ['asset_current', 'Goods'], ['asset_cash', 'Bank'], '50');
        $this->approveAccounts();
        self::assertSame(['1010', '1030', '1020'], array_map($this->groupAccount(...), ['asset_cash', 'asset_current', 'asset_non_current']));

        $run = $this->report();
        self::assertSame(['0', '-320'], [$this->plain($this->lineOf($run, 'account:1020')->amount), $this->plain($this->lineOf($run, 'account:1020')->adjustments_amount)]);
        self::assertSame('50', $this->plain($this->lineOf($run, 'account:1030')->amount));
        $this->assertTotals(['assets' => '5683.1'], $run);
        self::assertTrue($run->is_complete);

        // Nobody has that type any more, and what the entries stand on is there all the same.
        DB::table('accounting_entry_lines')->where('account_type', 'asset_non_current')->update(['account_type' => 'asset_fixed']);
        $begun = $this->begun(['effective_from' => '2025-01-01'], ChartDesk::TYPES);
        self::assertSame(['1010', '1030', '1040', '1020'], $begun->accounts->where('class', ConsolidationAccount::ASSET)->pluck('code')->all());
        self::assertSame([], app(PaperDesk::class)->putUp($begun, $this->preparer, null)[1]);
    }

    /** @return array<string, array{0: array<string, mixed>|null}> what becomes of the account the entries stand on */
    public static function anotherMeaning(): array
    {
        return [
            'it is called otherwise' => [['name' => 'Other current assets']],
            'it is called otherwise in Arabic' => [['name_ar' => 'أصول متداولة أخرى']],
            'it stands under something else' => [['class' => ConsolidationAccount::LIABILITY]],
            'it has another code' => [['code' => '1500']],
            'it is gone' => [null],
        ];
    }

    /**
     * Two entries of 240 and 80 stand on the shares, and a second version of the accounts gives their
     * code to something else, or to nothing. It is put up only once they were taken back by the day it
     * takes effect.
     */
    #[Test]
    #[DataProvider('anotherMeaning')]
    public function accounts_do_not_give_an_account_that_entries_stand_on_to_something_else(?array $differs): void
    {
        $this->basisWithInvestments();
        $second = $this->second('2026-03-01', $differs);
        self::assertSame([self::GONE], app(PaperDesk::class)->putUp($second->fresh(), $this->preparer, null)[1]);

        [$first, $other] = $this->entries();
        $this->reversed($first, '2026-03-01');
        $this->reversed($other, '2026-03-02');
        $this->contextFor($this->preparer);
        self::assertSame([self::GONE], app(PaperDesk::class)->putUp($second->fresh(), $this->preparer, null)[1], 'on its first day one of the two still counts');

        $second->fresh()->forceFill(['effective_from' => '2026-03-02'])->save();
        self::assertSame([], app(PaperDesk::class)->putUp($second->fresh(), $this->preparer, null)[1]);
    }

    /** One of the two may be put up while the other waits. Whichever is approved second is held to the first. */
    #[Test]
    public function whichever_of_accounts_and_entry_is_approved_second_is_asked_again(): void
    {
        $this->approveTheBasis();
        $this->contextFor($this->preparer);
        $desk = app(PaperDesk::class);
        [$entry] = $desk->draft(ConsolidationAdjustment::class, $this->group, $this->entry('equity', 'asset_non_current', '240', $this->dollars), $this->preparer);
        $second = $this->second('2026-03-01', ['name' => 'Other current assets']);
        [$entry] = $desk->putUp($entry->fresh(), $this->preparer, null);
        [$second] = $desk->putUp($second->fresh(), $this->preparer, null);
        self::assertSame([ConsolidationChart::WAITING, ConsolidationAdjustment::WAITING], [$second->status, $entry->status]);

        DB::beginTransaction();
        self::assertSame([[], [self::GONE]], [$this->answeredYes($entry), $this->answeredYes($second)]);
        DB::rollBack();

        self::assertSame([[], [self::APART]], [$this->answeredYes($second), $this->answeredYes($entry)]);
    }

    /** From March on the group has an account it did not have before, so nothing of December stands on it. */
    #[Test]
    public function an_entry_stands_on_an_account_there_is_from_its_day_on(): void
    {
        $this->approveTheBasis();
        $this->booked($this->headBooks, '2026-03-20', ['asset_current', 'Goods'], ['asset_cash', 'Bank'], '50');
        $this->putUpAndApproved($this->begun(['effective_from' => '2026-03-01'], ChartDesk::TYPES));

        self::assertSame([self::APART], $this->refused($this->entry('asset_current', 'equity', '7', $this->head)));
        self::assertSame([], $this->refused($this->entry('asset_current', 'equity', '7', $this->head, on: '2026-03-01')));
    }

    /** What the approver reads is what was picked and what is signed, whatever the accounts say on some other day. */
    #[Test]
    public function an_entry_shows_and_signs_what_its_accounts_are_called(): void
    {
        $this->basisWithInvestments();
        $entry = ConsolidationAdjustment::query()->where('number', 1)->sole();
        $at = '/api/v1/finance/consolidation/groups/'.$this->group->id.'/entries/'.$entry->id;
        $named = ['account_code' => '1020', 'account_name' => 'Other non-current assets', 'account_name_ar' => ChartDesk::typeNamed('asset_non_current', 'ar')];

        self::assertSame($named, array_intersect_key($this->actingAs($this->approver)->getJson($at)->assertOk()->json('data.lines.1'), $named));
        self::assertEquals($named + ['account_class' => 'asset'], array_intersect_key($entry->approval->payload['lines'][1], $named + ['account_class' => '']));

        $entry->lines()->where('account_code', '1020')->update(['account_name' => 'Something else']);
        self::assertNotSame($entry->digest, ApprovalDigest::of(app(EntryPaper::class)->payload($entry->fresh())));
    }

    /**
     * A version approved before this was asked calls the code of the shares something else. The entries
     * stay out of that line: 320 is missing from nothing, and stands where everybody sees it. They can be
     * taken back although the accounts of today do not have what they stand on.
     */
    #[Test]
    public function an_entry_on_an_account_that_became_another_is_named_and_can_be_taken_back(): void
    {
        $this->basisWithInvestments();
        ConsolidationAccount::query()->where('code', '1020')->update(['name' => 'Other current assets']);
        $run = $this->report();

        $this->assertTotals(['assets' => '5683.1'], $run);
        self::assertSame(['320', '-320'], [$this->plain($this->lineOf($run, 'account:1020')->amount), $this->plain($this->lineOf($run, 'unplaced:asset')->amount)]);
        self::assertContains(
            'Group entry 1 stands with 240.000 KWD on account 1020, which is missing from the accounts of this report or is another account there. It is under the accounts that are not placed yet. Reverse the entry and enter it again.',
            $this->said($run, $this->dollars),
        );
        self::assertSame([false, true], [$run->is_complete, $run->is_reconciled]);

        foreach ($this->entries() as $entry) {
            $turned = $this->reversed($entry, '2026-03-31');
            self::assertSame(['Other non-current assets'], $turned->lines()->where('account_code', '1020')->pluck('account_name')->all());
        }

        $this->contextFor($this->preparer);
        $this->takeOutAgain($this->dollars, '240');
        $this->takeOutAgain($this->riyals, '80');
        $run = $this->report();
        self::assertSame(['0', '0'], [$this->plain($this->lineOf($run, 'account:1020')->amount), $this->plain($this->lineOf($run, 'unplaced:asset')->amount)]);
        $this->assertTotals(['assets' => '5683.1'], $run);
        self::assertTrue($run->is_complete);
    }

    /** What was approved before the names were kept is named by the accounts in force when it was written. */
    #[Test]
    public function the_upgrade_names_the_account_of_every_line_that_is_there(): void
    {
        $this->basisWithInvestments();
        $entry = ConsolidationAdjustment::query()->where('number', 1)->sole();

        CarbonImmutable::setTestNow('2026-04-11 09:00:00');
        $second = $this->second('2025-06-01', null);
        ConsolidationAccount::query()->create(['consolidation_chart_id' => $second->id, 'code' => '1020', 'name' => 'Other current assets', 'name_ar' => 'أصول متداولة أخرى', 'class' => 'asset', 'position' => 9]);
        $second->forceFill(['status' => ConsolidationChart::APPROVED, 'decided_at' => now(), 'digest' => str_repeat('0', 64)])->save();

        CarbonImmutable::setTestNow('2026-04-12 09:00:00');
        $turned = $this->reversed($entry, '2026-04-12');
        $new = $this->approved(ConsolidationAdjustment::class, ['effective_on' => '2026-04-12'] + $this->entry('equity', 'asset_cash', '7', $this->dollars));
        $new->lines()->where('position', 1)->update(['account_code' => '1020']);
        $upgrade = require database_path('migrations/2027_04_14_092000_an_entry_of_a_group_keeps_the_account_it_was_approved_for.php');
        $upgrade->down();
        $upgrade->up();

        $called = static fn (Model $one): ?string => ConsolidationAdjustmentLine::query()->withoutGlobalScopes()->where('consolidation_adjustment_id', $one->id)->where('account_code', '1020')->value('account_name');
        self::assertSame(['Other non-current assets', 'Other non-current assets', 'Other current assets'], array_map($called, [$entry, $turned, $new]));
    }

    // -------------------------------------------------------------- taking one back

    #[Test]
    public function a_reversal_is_not_moved_before_the_entry_it_takes_back(): void
    {
        $this->approveTheBasis();
        $entry = $this->takeOutTheInvestment($this->dollars, '240');
        $this->contextFor($this->preparer);
        self::assertSame([null, ['reversed_before_its_day']], app(ReversalDesk::class)->draft($entry, '2025-12-30', 'Entered twice.', 'A fixture paper.', $this->preparer));

        [$turned] = app(ReversalDesk::class)->draft($entry, '2025-12-31', 'Entered twice.', 'A fixture paper.', $this->preparer);
        $at = '/api/v1/finance/consolidation/groups/'.$this->group->id.'/entries/'.$turned->id;
        $given = ['reason' => 'Entered twice.', 'evidence' => 'A fixture paper.'];
        $this->actingAs($this->preparer)->putJson($at, $given + ['effective_on' => '2025-12-30'])->assertUnprocessable()->assertJsonPath('problems', ['reversed_before_its_day']);
        $this->actingAs($this->preparer)->putJson($at, $given + ['effective_on' => '2026-01-31'])->assertOk()->assertJsonPath('data.effective_from', '2026-01-31');
    }

    // -------------------------------------------------------------- another currency

    /**
     * From March on the group reports in dollars: 3.2 for a dinar until then and 3.25 after, and 0.25 and
     * 0.26 for a riyal. At the end of March that is 17875 for the 5500 dinars of the first, 1300 of the
     * second and 338 for half of the 2600 riyals of the third, together 19513. The 240 and the 80 were 768
     * and 256 dollars when they were paid, so 18489 is left. The result of March is half of 600 riyals.
     *
     * To the end of February it goes on reporting in dinars: 5500, 416 for 1300 dollars at 0.320 and 81.5
     * for half of 2000 riyals at 0.0815, less the 320.
     */
    #[Test]
    public function entries_in_the_currency_there_was_are_taken_back_and_entered_again(): void
    {
        $this->basisWithInvestments();
        $this->inDollarsFromMarch();

        $run = $this->report(from: '2026-03-01');
        self::assertSame(ConsolidationRun::WITHHELD, $run->state);
        self::assertSame([
            'Group entry 1 is in KWD, and this report is in USD. Reverse it, and enter it again in USD from the day the currency changed.',
            'Group entry 2 is in KWD, and this report is in USD. Reverse it, and enter it again in USD from the day the currency changed.',
        ], $this->whyWithheld($run));
        $this->assertTotals(['assets' => '5677.5'], $this->report(to: '2026-02-28'));

        // On a day on which the group reported in dinars, an entry in dollars would hold up those reports in turn.
        self::assertSame(['another_currency_on_its_day'], $this->refused($this->entry('equity', 'asset_non_current', '768', $this->dollars)));

        foreach ($this->entries() as $entry) {
            self::assertSame('KWD', $this->reversed($entry, '2026-03-01')->currency_code);
        }

        self::assertSame(ConsolidationRun::COMPLETED, $this->report(from: '2026-03-01')->state);
        $this->takeOutAgain($this->dollars, '768', '2026-03-01');
        $this->takeOutAgain($this->riyals, '256', '2026-03-01');
        $run = $this->report(from: '2026-03-01');
        $this->assertTotals(['assets' => '18489', 'result' => '78'], $run);
        self::assertSame('-1024', $this->plain($this->stated($run, 'assets', 'adjustments')));
        self::assertSame([true, true], [$run->is_complete, $run->is_reconciled]);

        $earlier = $this->report(to: '2026-02-28');
        $this->assertTotals(['assets' => '5677.5'], $earlier);
        self::assertTrue($earlier->is_complete);
    }

    /**
     * A cost of 22 entered in December and taken back in March. In a report that begins between the two it
     * is 22 less of the earlier results and 22 less of the costs of the period, and neither can be stated
     * in dollars. In one that begins before both, or after both, they come to nothing.
     */
    #[Test]
    public function one_that_was_taken_back_on_the_other_side_of_the_first_day_is_not_left_out(): void
    {
        $this->approveTheBasis();
        $entry = $this->approved(ConsolidationAdjustment::class, $this->entry('expense', 'asset_cash', '22', $this->dollars));
        $this->inDollarsFromMarch();
        $this->reversed($entry, '2026-03-05');

        $run = $this->report(from: '2026-03-01');
        self::assertSame(
            ['Group entry 1 and the entry that reverses it, 2, are not both in the currency of this report. Its first day lies between them, so they do not cancel each other in it. Choose a first day before both of them or after both.'],
            $this->whyWithheld($run),
        );
        self::assertSame([
            [ConsolidationRun::COMPLETED, '0'], [ConsolidationRun::COMPLETED, '0'],
        ], array_map(function (string $from): array {
            $run = $this->report(from: $from);

            return [$run->state, $this->plain($this->stated($run, 'expenses', 'adjustments'))];
        }, ['2025-12-01', '2026-03-06']));
    }

    // --------------------------------------------------------------

    /** The policy says dollars from March on, and every month has a rate to say it by. */
    private function inDollarsFromMarch(): void
    {
        foreach (['2025-12-01' => ['3.2', '0.25'], '2026-01-01' => ['3.2', '0.25'], '2026-02-01' => ['3.2', '0.25'], '2026-03-01' => ['3.25', '0.26']] as $day => [$dinar, $riyal]) {
            $this->headBooks->rate('USD', $day, $dinar);
            $this->riyalBooks->rate('USD', $day, $riyal);
        }

        $this->approved(ConsolidationPolicy::class, $this->policy(['effective_from' => '2026-03-01', 'currency_code' => 'USD']));
    }

    /** What was paid for a company, entered on whatever account the shares stand on today. */
    private function takeOutAgain(Company $company, string $amount, string $on = '2025-12-31'): void
    {
        $given = $this->entry('equity', 'equity', $amount, $company, ConsolidationAdjustment::INVESTMENT, $on);
        $given['lines'][1]['account_code'] = '1020';
        $this->approved(ConsolidationAdjustment::class, $given);
    }

    /** @return list<ConsolidationAdjustment> every entry there is, by its number, each as its own page finds it */
    private function entries(): array
    {
        return ConsolidationAdjustment::query()->orderBy('number')->pluck('id')->map(static fn (int $id): ConsolidationAdjustment => ConsolidationAdjustment::query()->findOrFail($id))->all();
    }

    /** @return list<string> why a report has no figures, as it reads in English */
    private function whyWithheld(ConsolidationRun $run): array
    {
        return array_map(Figures::plain(...), array_column(Reason::said($run->withheld), 'en'));
    }

    /** @return list<string> why an entry is not kept, or nothing where it is */
    private function refused(array $given): array
    {
        $this->contextFor($this->preparer);

        return app(PaperDesk::class)->draft(ConsolidationAdjustment::class, $this->group, $given, $this->preparer)[1];
    }

    private function begun(array $given, string $start): ConsolidationChart
    {
        $this->contextFor($this->preparer);
        $from = $start === ChartDesk::VERSION ? ConsolidationChart::query()->where('status', ConsolidationChart::APPROVED)->latest('id')->first() : null;
        [$chart, $problems] = app(ChartDesk::class)->draft($this->group, $given, $this->preparer, $start, $from);
        self::assertSame([], $problems);

        /** @var ConsolidationChart */
        return $chart;
    }

    /** A second version of the accounts, in which the one the shares stand on is changed or missing. */
    private function second(string $from, ?array $differs): ConsolidationChart
    {
        $chart = $this->begun(['effective_from' => $from], ChartDesk::VERSION);
        $shares = $chart->accounts()->where('code', '1020');
        $differs === null ? $shares->delete() : $shares->update($differs);

        return $chart->fresh();
    }

    /** @return list<string> why the one who may approve cannot approve this */
    private function answeredYes(Model $paper): array
    {
        $this->contextFor($this->approver);

        return app(ApprovalGate::class)->approve((int) $paper->approval_id, $this->approver, (string) $paper->digest)[1];
    }

    /** @return array{outside: array{0: string, 1: string}, group: array{0: string, 1: string}} net worth and result, by whose they are */
    private function shared(ConsolidationRun $run): array
    {
        $owners = $run->totals['owners'];

        return array_map(
            fn (string $whose): array => [$this->plain($owners['net_worth'][$whose]['amount']), $this->plain($owners['result'][$whose]['amount'])],
            ['outside' => 'outside', 'group' => 'group'],
        );
    }

    /**
     * An entry of the group on several lines, each with the company it is about or with none.
     *
     * @param  list<array{0: string, 1: Company|null, 2: string, 3: string}>  $lines  type of the account, company, debit, credit
     * @return array<string, mixed>
     */
    private function lines(string $on, array $lines): array
    {
        return ['lines' => array_map(fn (array $one): array => [
            'account_code' => $this->groupAccount($one[0]), 'company_id' => $one[1]?->id, 'debit' => $one[2], 'credit' => $one[3],
        ], $lines)] + $this->entry('equity', 'equity', '1', on: $on);
    }
}
