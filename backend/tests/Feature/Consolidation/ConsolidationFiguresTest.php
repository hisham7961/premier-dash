<?php

declare(strict_types=1);

namespace Tests\Feature\Consolidation;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Consolidation\Matching\MatchDesk;
use App\Domain\Consolidation\Matching\MatchFinder;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Domain\Consolidation\Papers\ReversalDesk;
use App\Domain\Consolidation\RunDesk;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunPart;
use App\Models\ConsolidationStructure;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\TestCase;

/**
 * The figures of a group, each worked out by hand from the books `ConsolidatesAGroup` keeps.
 *
 * On the last day of March 2026 a dollar is 0.305 dinars and a riyal is 0.082. The group owns the
 * whole of the company in dinars, four fifths of the one in dollars and half of the one in riyals,
 * which is taken in by that half.
 *
 *                      dinars     dollars                     riyals, half of each
 *   bank                 5180     1300 x 0.305  = 396.5       2600 x 0.082 = 213.2 -> 106.6
 *   shares                320
 *   capital              5000     1000 x 0.300  = 300         2000 x 0.080 = 160   ->  80
 *   sales                 700      400 x 0.3115 = 124.6        600 x 0.082 =  49.2 ->  24.6
 *   rent                  200      100 x 0.320  =  32
 *   translation                   1000 x 0.005 - 1.1 = 3.9    2000 x 0.002 =   4   ->   2
 */
final class ConsolidationFiguresTest extends TestCase
{
    use ConsolidatesAGroup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
    }

    // -------------------------------------------------------------- translation

    #[Test]
    public function three_companies_in_three_currencies_agree_to_the_last_decimal(): void
    {
        $this->approveTheBasis();
        $run = $this->report();

        self::assertSame(ConsolidationRun::COMPLETED, $run->state);
        self::assertSame('KWD', $run->currency_code);
        $this->assertAmounts(['5180', '106.6', '396.5'], $this->partsOf($run, 'asset_cash'));
        $this->assertAmounts(['5000', '80', '300'], $this->partsOf($run, 'equity'));
        $this->assertAmounts(['700', '24.6', '124.6'], $this->partsOf($run, 'income'));
        $this->assertAmounts(['200', '32'], $this->partsOf($run, 'expense'));
        // The result was taken at 92.6 and is worth 91.5 at the closing rate, so 1.1 of the 5 is given back.
        self::assertEquals(['2', '3.9'], $this->plainParts($run, 'own:translation'));

        $this->assertTotals(['assets' => '6003.1', 'liabilities' => '0', 'equity' => '5385.9', 'income' => '849.2', 'expenses' => '232', 'result' => '617.2', 'net_worth' => '6003.1'], $run);

        // Sixteen days at 0.310 and fifteen at 0.3131.
        $january = $run->rates->first(fn ($rate): bool => (int) $rate->company_id === (int) $this->dollars->id && $rate->basis === ConsolidationPolicy::MONTHLY_AVERAGE && str_starts_with((string) $rate->period, '2026-01'));
        self::assertTrue(BigDecimal::of('0.3115')->isEqualTo((string) $january->rate));
    }

    #[Test]
    public function a_missing_rate_withholds_what_rests_on_it_and_names_the_two_currencies_and_the_day(): void
    {
        $this->approveTheBasis();
        // The one before it is from December, and is too old by the middle of January.
        DB::table('currency_rates')->where('company_id', $this->dollars->id)->where('rate_date', '2026-01-01')->delete();
        $run = $this->report();

        self::assertNull($this->stated($run, 'income'));
        self::assertNull($this->stated($run, 'result'));
        self::assertNull($this->stated($run, 'net_worth'));
        self::assertSame('6003.1', $this->plain($this->stated($run, 'assets')), 'balances take the rate of the last day, which is there');
        self::assertSame('232', $this->plain($this->stated($run, 'expenses')), 'the rent was in February');

        $reason = collect($run->companies->firstWhere('company_id', $this->dollars->id)->coverage['reasons'])->firstWhere('code', 'rate_missing');
        self::assertSame(['USD', 'KWD', '2026-01-16'], [$reason['with']['currency'], $reason['with']['into'], $reason['with']['on']]);
        self::assertFalse($run->is_complete);
        self::assertFalse($run->is_reconciled, 'nobody can say that a figure which is not there agrees');
    }

    #[Test]
    public function income_at_the_rate_of_its_day_is_another_policy_and_leaves_the_stored_report_as_it_was(): void
    {
        $this->approveTheBasis();
        $first = $this->report();
        $kept = [$first->digest, $first->totals];

        $this->approved(ConsolidationPolicy::class, $this->policy(['effective_from' => '2026-01-01', 'flows_rate' => ConsolidationPolicy::TRANSACTION_DATE]));
        $second = $this->report();

        // 400 x 0.310 on the tenth of January, in place of 400 x 0.3115.
        self::assertSame('848.6', $this->plain($this->stated($second, 'income')));
        self::assertSame('616.6', $this->plain($this->stated($second, 'result')));
        self::assertSame('5386.5', $this->plain($this->stated($second, 'equity')), 'what the result lost, translation gained');
        self::assertSame('6003.1', $this->plain($this->stated($second, 'assets')));
        self::assertSame([1, 2], [$first->policy->version, $second->policy->version]);

        $first = ConsolidationRun::query()->findOrFail($first->id);
        self::assertSame($kept, [$first->digest, $first->totals]);
    }

    // -------------------------------------------------------------- who belongs, and how

    #[Test]
    public function what_other_owners_have_is_stated_beside_the_totals(): void
    {
        $this->approveTheBasis();
        $this->takeOutTheInvestment($this->dollars, '240');
        $this->takeOutTheInvestment($this->riyals, '80');
        $run = $this->report();

        // A fifth of 396.5 and of 92.6. The riyals are in by the half that is owned, so nobody else has a part of them.
        self::assertSame('79.3', $this->plain($this->lineOf($run, 'own:outside_owners_net_worth')->amount));
        self::assertSame('18.52', $this->plain($this->lineOf($run, 'own:outside_owners_result')->amount));
        self::assertSame('5683.1', $this->plain($this->stated($run, 'net_worth')), 'and is not taken off them');
        self::assertTrue($run->is_complete);
        self::assertTrue($run->is_reconciled);
    }

    #[Test]
    public function a_company_the_group_only_influences_is_one_line_of_each_kind(): void
    {
        $this->approveTheBasis(members: [$this->riyals->id => ['control' => ConsolidationMember::INFLUENCE, 'method' => ConsolidationMember::EQUITY]]);
        $run = $this->report();

        self::assertSame('106.6', $this->plain($this->lineOf($run, 'own:share_of_net_worth')->amount));
        self::assertSame('24.6', $this->plain($this->lineOf($run, 'own:share_of_result')->amount));
        $this->assertAmounts(['5180', '396.5'], $this->partsOf($run, 'asset_cash'));
        $this->assertTotals(['assets' => '6003.1', 'equity' => '5385.9', 'result' => '617.2', 'net_worth' => '6003.1'], $run);
        self::assertTrue($run->is_reconciled);
    }

    /** What it sold in January, before it joined, is part of what it brought with it. */
    #[Test]
    public function a_company_that_joined_inside_the_period_earns_for_the_group_from_that_day(): void
    {
        $this->approveTheBasis(members: [$this->dollars->id => ['joined_on' => '2026-02-01']]);
        $run = $this->report();

        self::assertSame('724.6', $this->plain($this->stated($run, 'income')));
        self::assertSame('492.6', $this->plain($this->stated($run, 'result')));
        self::assertSame('6003.1', $this->plain($this->stated($run, 'assets')));
        self::assertSame('5510.5', $this->plain($this->stated($run, 'equity')));
        self::assertTrue($run->is_reconciled);
    }

    // -------------------------------------------------------------- duplicates

    #[Test]
    public function one_business_kept_in_two_accounts_is_added_only_after_somebody_says_which_one_counts(): void
    {
        DB::table('companies')->where('id', $this->head->id)->update(['vat' => 'XX-55512']);
        DB::table('companies')->where('id', $this->dollars->id)->update(['vat' => 'xx 55512']);
        $this->approved(ConsolidationPolicy::class, $this->policy());

        self::assertSame(['kept_twice'], $this->withheld($combined = $this->report(ConsolidationRun::COMBINED)));
        self::assertNull($combined->totals);
        self::assertCount(0, $combined->lines);

        // It cannot be put up without saying so, and the one that does not count has to be left out.
        $this->contextFor($this->preparer);
        [$draft] = app(PaperDesk::class)->draft(ConsolidationStructure::class, $this->group, $this->structure(), $this->preparer);
        self::assertContains('kept_twice_and_nobody_said', app(PaperDesk::class)->putUp($draft, $this->preparer, null)[1]);

        $ruling = [
            'company_id' => $this->head->id, 'other_company_id' => $this->dollars->id, 'verdict' => ConsolidationPairRuling::SAME,
            'counts_company_id' => $this->head->id, 'basis' => 'A fixture paper.',
        ];
        self::assertSame([], app(PaperDesk::class)->change($draft, $this->group, $this->structure() + ['rulings' => [$ruling]], $this->preparer)[1]);
        self::assertContains('the_copy_is_left_out', app(PaperDesk::class)->putUp($draft->fresh(), $this->preparer, null)[1]);

        $left = $this->structure([$this->dollars->id => ['method' => ConsolidationMember::EXCLUDED, 'basis' => 'The same business as the first.']]);
        self::assertSame([], app(PaperDesk::class)->change($draft->fresh(), $this->group, $left + ['rulings' => [$ruling]], $this->preparer)[1]);
        $this->putUpAndApproved($draft->fresh());

        // 5180 + 320 + 213.2, with all of the riyals because a combined view takes each company whole.
        $combined = $this->report(ConsolidationRun::COMBINED);
        self::assertSame('5713.2', $this->plain($this->stated($combined, 'assets')));
        self::assertSame('counted_through_the_other', $combined->companies->firstWhere('company_id', $this->dollars->id)->coverage['left_out']['code']);
    }

    #[Test]
    public function two_companies_somebody_ruled_to_be_two_both_count(): void
    {
        DB::table('companies')->whereIn('id', [$this->head->id, $this->dollars->id])->update(['legal_name' => 'One Name for Two']);
        $this->approved(ConsolidationStructure::class, $this->structure() + ['rulings' => [[
            'company_id' => $this->dollars->id, 'other_company_id' => $this->head->id, 'verdict' => ConsolidationPairRuling::DIFFERENT, 'basis' => 'A fixture paper.',
        ]]]);
        $this->approved(ConsolidationPolicy::class, $this->policy());
        $this->approveAccounts();

        self::assertSame('6003.1', $this->plain($this->stated($this->report(), 'assets')));
    }

    // -------------------------------------------------------------- dealings between companies

    /**
     * The first company invoiced 62 dinars in February and the second entered it as 200 dollars. In
     * February that is 64 of expense, and on the last day of March 61 still owed.
     */
    #[Test]
    public function a_verified_dealing_goes_out_on_both_sides_once_and_what_does_not_agree_stays(): void
    {
        $this->oneInvoicesTheOther();
        $this->approveTheBasis();
        $before = $this->report();
        $this->assertTotals(['assets' => '6065.1', 'liabilities' => '61', 'income' => '911.2', 'expenses' => '296', 'result' => '615.2', 'net_worth' => '6004.1'], $before);
        self::assertContains('dealings_left_in', $this->lacking($before, $this->head));

        $match = $this->proposed();
        self::assertSame(ConsolidationMatch::CANDIDATE, $match->state);
        self::assertSame('same_reference', $match->basis);
        $this->assertTotals(['assets' => '6065.1', 'liabilities' => '61', 'income' => '911.2'], $this->report());

        $this->decided($match, ConsolidationMatch::VERIFIED);
        $run = $this->report();
        $side = ConsolidationRunPart::ELIMINATIONS;

        self::assertSame(['-62', '-64', '-61'], [$this->plain($this->stated($run, 'income', $side)), $this->plain($this->stated($run, 'expenses', $side)), $this->plain($this->stated($run, 'liabilities', $side))]);
        self::assertSame('-2', $this->plain($this->lineOf($run, 'own:difference_in_dealings')->amount), '62 sold against 64 bought');
        self::assertSame('1', $this->plain($this->lineOf($run, 'own:difference_in_balances')->amount), '62 owed against 61 owing');
        $this->assertTotals(['assets' => '6004.1', 'liabilities' => '0', 'income' => '849.2', 'expenses' => '232', 'result' => '615.2', 'net_worth' => '6004.1'], $run);
        self::assertSame([(int) $match->id], $run->lines->flatMap->madeOf->where('side', $side)->pluck('consolidation_match_id')->map(intval(...))->unique()->values()->all());
        self::assertNotContains('dealings_left_in', $this->lacking($run, $this->head));
        self::assertTrue($run->is_reconciled);
    }

    #[Test]
    public function a_pair_somebody_refused_takes_nothing_out_and_is_not_proposed_again(): void
    {
        $this->oneInvoicesTheOther();
        $this->approveTheBasis();
        $this->decided($this->proposed(), ConsolidationMatch::REFUSED);

        self::assertSame('6065.1', $this->plain($this->stated($this->report(), 'assets')));
        $this->contextFor($this->preparer);
        self::assertSame(0, app(MatchFinder::class)->find($this->group, '2026-01-01', '2026-03-31', $this->preparer)['proposed']);
        self::assertSame(ConsolidationMatch::REFUSED, ConsolidationMatch::query()->sole()->state);
    }

    #[Test]
    public function a_verified_pair_stops_counting_once_one_of_its_documents_changes(): void
    {
        [, $bill] = $this->oneInvoicesTheOther();
        $this->approveTheBasis();
        $this->decided($this->proposed(), ConsolidationMatch::VERIFIED);
        DB::table('invoices')->where('id', $bill->id)->update(['amount_total' => '201']);
        $run = $this->report();

        self::assertSame('6065.1', $this->plain($this->stated($run, 'assets')));
        self::assertContains('dealings_changed', $this->lacking($run, $this->dollars));
        self::assertFalse($run->is_complete);
    }

    // -------------------------------------------------------------- entries of the group

    #[Test]
    public function an_entry_has_to_balance_and_counts_only_once_a_second_person_approved_it(): void
    {
        $this->approveTheBasis();
        $this->contextFor($this->preparer);
        $uneven = $this->entry('equity', 'asset_non_current', '240', $this->dollars);
        $uneven['lines'][1]['credit'] = '239.999';
        self::assertSame([null, ['entry_does_not_balance']], app(PaperDesk::class)->draft(ConsolidationAdjustment::class, $this->group, $uneven, $this->preparer));

        [$draft, $problems] = app(PaperDesk::class)->draft(ConsolidationAdjustment::class, $this->group, $this->entry('equity', 'asset_non_current', '240', $this->dollars), $this->preparer);
        self::assertSame([], $problems);
        self::assertSame('6003.1', $this->plain($this->stated($this->report(), 'assets')));

        $this->contextFor($this->preparer);
        [$waiting] = app(PaperDesk::class)->putUp($draft->fresh(), $this->preparer, null);
        self::assertNotSame([], app(ApprovalGate::class)->approve((int) $waiting->approval_id, $this->preparer, (string) $waiting->digest)[1]);
        self::assertSame('6003.1', $this->plain($this->stated($this->report(), 'assets')));

        $this->contextFor($this->approver);
        self::assertSame([], app(ApprovalGate::class)->approve((int) $waiting->approval_id, $this->approver, (string) $waiting->digest)[1]);
        $run = $this->report();
        self::assertSame(['5763.1', '-240'], [$this->plain($this->stated($run, 'assets')), $this->plain($this->stated($run, 'assets', ConsolidationRunPart::ADJUSTMENTS))]);
        self::assertTrue($run->is_reconciled);
    }

    #[Test]
    public function taking_an_entry_back_is_another_entry_and_both_stay_in_the_report(): void
    {
        $this->approveTheBasis();
        $entry = $this->takeOutTheInvestment($this->dollars, '240');
        $this->takeOutTheInvestment($this->riyals, '80');
        self::assertTrue($this->report()->is_complete);

        $this->contextFor($this->preparer);
        [$turned, $problems] = app(ReversalDesk::class)->draft($entry, '2026-03-31', 'Entered twice.', 'A fixture paper.', $this->preparer);
        self::assertSame([], $problems);
        $this->putUpAndApproved($turned);
        $run = $this->report();

        $entered = $this->lineOf($run, 'account:'.$this->groupAccount('asset_non_current'))->madeOf->where('side', ConsolidationRunPart::ADJUSTMENTS);
        $this->assertAmounts(['-240', '-80', '240'], $entered->pluck('amount')->all());
        self::assertSame('5923.1', $this->plain($this->stated($run, 'assets')));
        self::assertSame(['investment_not_taken_out'], $this->lacking($run, $this->dollars));
        self::assertSame(ConsolidationAdjustment::APPROVED, $entry->fresh()->status);
    }

    // -------------------------------------------------------------- the way back, and whether it adds up

    #[Test]
    public function every_line_is_exactly_what_its_parts_come_to_and_the_report_agrees_with_the_books(): void
    {
        $this->oneInvoicesTheOther();
        $this->approveTheBasis();
        $this->takeOutTheInvestment($this->dollars, '240');
        $this->decided($this->proposed(), ConsolidationMatch::VERIFIED);
        $run = $this->report();

        foreach ($run->lines as $line) {
            $sum = static fn (string $side): string => (string) $line->madeOf->where('side', $side)
                ->reduce(static fn (BigDecimal $sum, ConsolidationRunPart $part): BigDecimal => $sum->plus((string) $part->amount), BigDecimal::zero());

            foreach (ConsolidationRunPart::SIDES as $side) {
                self::assertTrue(BigDecimal::of($sum($side))->isEqualTo((string) $line->{$side.'_amount'}), $line->line_key.' '.$side);
            }
        }

        self::assertTrue($run->is_reconciled);
        self::assertSame(['agrees'], array_values(array_unique(array_column($run->reconciliation['measures'], 'state'))));
        self::assertSame('agrees', $run->reconciliation['balance']['state']);
        self::assertSame(0, $run->reconciliation['lines']['off']);
    }

    /** It is still a part of the bank and the total, so nothing disappears because nobody placed it. */
    #[Test]
    public function an_account_nobody_placed_is_listed_with_its_amount_and_stays_in_the_total(): void
    {
        $this->approveTheBasis();
        $this->booked($this->headBooks, '2026-03-10', ['asset_prepayments', 'Paid ahead'], ['asset_cash', 'Bank'], '50');
        $run = $this->report();
        $coverage = $run->companies->firstWhere('company_id', $this->head->id)->coverage;

        self::assertSame('50', $this->plain($this->lineOf($run, 'unplaced:asset')->amount));
        self::assertSame('6003.1', $this->plain($this->stated($run, 'assets')));
        self::assertSame(['Paid ahead'], array_column($coverage['accounts']['not_placed'], 'name'));
        self::assertSame([6, 5], [$coverage['accounts']['count'], $coverage['accounts']['placed']]);
        self::assertContains('accounts_not_placed', $this->lacking($run, $this->head));
        self::assertFalse($run->is_complete);
    }

    #[Test]
    public function a_company_whose_books_were_read_before_the_end_makes_the_report_incomplete(): void
    {
        $this->approveTheBasis();
        DB::table('sync_checkpoints')->where('odoo_connection_id', $this->dollars->odoo_connection_id)->update(['last_success_at' => '2026-03-20 08:00:00']);
        $run = $this->report();

        self::assertContains('books_read_before_the_end', $this->lacking($run, $this->dollars));
        self::assertFalse($run->is_complete);
    }

    // -------------------------------------------------------------- what has to be approved first

    #[Test]
    public function a_formal_consolidation_waits_for_each_thing_it_rests_on_and_says_which_is_missing(): void
    {
        self::assertSame(['no_structure', 'no_policy', 'no_accounts'], $this->withheld($this->report()));

        $this->approved(ConsolidationPolicy::class, $this->policy(['minority_method' => null]));
        $run = $this->report();
        self::assertSame(['no_structure', 'no_accounts'], $this->withheld($run));
        self::assertSame(ConsolidationRun::WITHHELD, $run->state);
        self::assertNull($run->totals);

        $this->approved(ConsolidationStructure::class, $this->structure());
        $this->approveAccounts();
        self::assertSame(['no_way_to_measure_other_owners'], $this->withheld($this->report()), 'a fifth of one company belongs to others');

        $this->approved(ConsolidationPolicy::class, $this->policy());
        self::assertSame(ConsolidationRun::COMPLETED, $this->report()->state);
    }

    /** A policy is enough for it: all of each company, no entries of the group, and it says what it is. */
    #[Test]
    public function a_combined_view_is_no_consolidation_and_says_so(): void
    {
        self::assertSame(['no_policy'], $this->withheld($this->report(ConsolidationRun::COMBINED)));
        $this->approved(ConsolidationPolicy::class, $this->policy());
        $run = $this->report(ConsolidationRun::COMBINED);

        self::assertSame('6109.7', $this->plain($this->stated($run, 'assets')), '5180 + 320 + 396.5 + 213.2');
        self::assertEqualsCanonicalizing(['it_is_no_consolidation', 'by_types_and_not_accounts'], array_column($run->coverage['notes'], 'code'));
        self::assertNull($this->lineOf($run, 'own:outside_owners_net_worth'));

        $this->approved(ConsolidationStructure::class, $this->structure());
        $this->approveAccounts();
        $this->takeOutTheInvestment($this->dollars, '240');
        self::assertSame('6109.7', $this->plain($this->stated($this->report(ConsolidationRun::COMBINED), 'assets')), 'an entry of the group belongs to the formal one');

        // Part of the group is a combined view and nothing else.
        $this->contextFor($this->preparer);
        self::assertSame(['formal_is_of_the_whole_group'], app(RunDesk::class)->ask($this->group, $this->preparer, ConsolidationRun::FORMAL, ConsolidationRun::ONE_COMPANY, [(int) $this->head->id], '2026-01-01', '2026-03-31')[1]);
    }

    #[Test]
    public function years_that_end_apart_are_shown_over_the_same_dates_or_withheld_as_the_policy_says(): void
    {
        $this->approveTheBasis();
        $this->yearOpensIn($this->head, 1);
        $this->yearOpensIn($this->riyals, 1);
        $this->yearOpensIn($this->dollars, 4);

        $run = $this->report();
        self::assertSame(ConsolidationRun::COMPLETED, $run->state);
        self::assertContains('years_end_apart', array_column($run->coverage['notes'], 'code'));

        $this->approved(ConsolidationPolicy::class, $this->policy(['effective_from' => '2026-01-01', 'period_alignment' => ConsolidationPolicy::SAME_YEAR_END]));
        $run = $this->report();
        self::assertSame(['year_ends_apart'], $this->withheld($run));
        self::assertSame(['2026-03-31', '2026-12-31'], [$run->withheld[0]['with']['on'], $run->withheld[0]['with']['other_on']]);

        LegalEntityFact::query()->withoutLegalEntityScope()->delete();
        self::assertSame(['year_end_not_known'], array_values(array_unique($this->withheld($this->report()))));
    }

    // --------------------------------------------------------------

    /** @return array{0: object, 1: object} the invoice of one and the bill of the other */
    private function oneInvoicesTheOther(): array
    {
        return [
            $this->headBooks->invoice('INV/2026/0001', '2026-02-10', ['untaxed' => '62', 'partner' => $this->headBooks->partner('Beta Second Company')]),
            $this->dollarBooks->bill('BILL/2026/0001', '2026-02-12', ['untaxed' => '200', 'partner' => $this->dollarBooks->partner('First Company'), 'ref' => 'INV/2026/0001']),
        ];
    }

    private function proposed(): ConsolidationMatch
    {
        $this->contextFor($this->preparer);
        self::assertSame(1, app(MatchFinder::class)->find($this->group, '2026-01-01', '2026-03-31', $this->preparer)['proposed']);

        return ConsolidationMatch::query()->sole();
    }

    private function decided(ConsolidationMatch $match, string $state): void
    {
        $this->contextFor($this->preparer);
        self::assertSame([], app(MatchDesk::class)->decide($match, $this->preparer, $state, null)[1]);
    }

    /** A verified link to a legal person of its own, whose year is on record. */
    private function yearOpensIn(Company $company, int $month): void
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Entity '.$company->id, 'country_code' => 'XA']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->approver->id, 'verified_at' => now(),
        ]);
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'fact_key' => LegalFactKey::FISCAL_PERIOD, 'value' => ['start_month' => $month, 'start_day' => 1],
            'provenance' => 'asserted', 'effective_from' => '2020-01-01', 'recorded_at' => now(),
        ]);
    }

    /** @return list<string> what each company brings to the line of one of Odoo's types, lowest company number first */
    private function partsOf(ConsolidationRun $run, string $type): array
    {
        return $this->lineOf($run, 'account:'.$this->groupAccount($type))->madeOf->where('side', ConsolidationRunPart::COMPANIES)->sortBy('company_id')->pluck('amount')->values()->all();
    }

    /** @return list<string> */
    private function plainParts(ConsolidationRun $run, string $key): array
    {
        return array_map($this->plain(...), $this->lineOf($run, $key)->madeOf->sortBy('company_id')->pluck('amount')->values()->all());
    }

    /** @param  array<string, string>  $expected */
    private function assertTotals(array $expected, ConsolidationRun $run): void
    {
        self::assertSame($expected, array_map(fn (string $what): string => $this->plain($this->stated($run, $what)), array_combine(array_keys($expected), array_keys($expected))));
    }

    /**
     * @param  list<string>  $expected
     * @param  list<string>  $amounts
     */
    private function assertAmounts(array $expected, array $amounts): void
    {
        self::assertSame($expected, array_map($this->plain(...), array_values($amounts)));
    }

    private function plain(?string $amount): string
    {
        return $amount === null ? 'none' : (string) BigDecimal::of($amount)->strippedOfTrailingZeros()->toBigDecimal();
    }
}
