<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Executives\ExecutiveReview;
use App\Models\AccountingEntryLine;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalExecutiveRun;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;
use Tests\Support\SeedsTheLegalCorpus;
use Tests\TestCase;

/**
 * A finished review of the executives, asked for and read at its own addresses.
 *
 * The figures are those of the invented company worked out by hand in {@see LegalEvaluationCases}.
 * Whether the engines come to them is asked there. Here it is asked what a reader is given: who took a
 * step, which engine a figure is from and whether it is on record, what waits for a person, and that
 * nobody is told of a step what they may not see.
 */
final class ReviewByTheExecutivesTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTheLegalCorpus;

    private const PERIOD = ['from' => '2026-07-01', 'to' => '2026-09-30'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->seedCompanies();
        $this->seedTheLegalCorpus();
    }

    #[Test]
    public function every_step_says_who_took_it_which_engine_each_figure_is_from_and_what_is_worked_out(): void
    {
        $review = $this->reviewed($this->holding());

        $review->assertJsonPath('data.state.code', LegalExecutiveRun::FINISHED)->assertJsonPath('data.is_mine', true)
            ->assertJsonPath('data.conclusion.code', LegalExecutiveRun::UNKNOWN);
        self::assertSame([
            'evidence' => 'AI Internal Auditor', 'duties' => 'AI Compliance Officer', 'taxes' => 'AI Tax Advisor', 'liquidity' => 'AI CFO',
            'profitability' => 'AI Business Analyst', 'risks' => 'AI Risk Analyst', 'actions' => 'AI Compliance Officer',
        ], Arr::mapWithKeys($review->json('data.steps'), static fn (array $step): array => [$step['step'] => $step['role']['en']]));

        foreach ($review->json('data.steps') as $step) {
            self::assertNotEmpty($step['engine']['version'], $step['step']);
        }

        // What Odoo posted and what the rules come to are two figures under two names, each from its own engine.
        self::assertSame([
            'tax_collected' => ['40.000', 'measured', 'books'], 'tax_paid' => ['0.000', 'measured', 'books'], 'tax_net' => ['40.000', 'measured', 'books'],
            'tax_estimated' => ['56.000', 'estimated', 'tax_rules'], 'estimate_difference' => ['16.000', 'estimated', 'tax_rules'],
            'tax_owed' => [null, 'unknown', 'tax_balances'],
        ], $this->figures($review, 'taxes'));
        self::assertSame([
            'penalty_potential' => ['120.000', 'estimated', 'penalty_exposure'], 'penalty_imposed' => ['15.000', 'measured', 'penalty_exposure'],
        ], $this->figures($review, 'risks'));

        // The tax adviser could not say what is owed, so nobody after him says that the cash holds.
        self::assertSame(['tax_not_in_cash'], $this->found($review, 'liquidity'));
        self::assertContains('tax_not_in_cash', array_column($review->json('data.conclusion.because'), 'code'));
    }

    /** With the books read. There is no second statement of cash and no second profit: each figure is the one its own page shows. */
    #[Test]
    public function the_cash_and_the_profit_in_it_are_the_figures_of_their_own_pages(): void
    {
        $books = (new MirroredBooks($this->legalBooks['law'], 700000))->readEverything();
        $bank = $books->account('asset_cash', 'Bank');

        foreach ([
            ['OPEN/1', '2026-01-02', $bank, $books->account('equity', 'Capital'), '9000.000'],
            ['SALE/1', '2026-08-10', $bank, $books->account('income', 'Sales'), '1500.000'],
            ['GOODS/1', '2026-08-11', $books->account('expense_direct_cost', 'Goods sold'), $bank, '600.000'],
            ['RENT/1', '2026-08-31', $books->account('expense', 'Rent'), $bank, '250.000'],
        ] as [$name, $on, $into, $outOf, $amount]) {
            $books->entry($name, $on, [[$into, $amount, '0'], [$outOf, '0', $amount]], ['journal' => 'bank']);
        }

        $by = $this->holding();
        $review = $this->reviewed($by);
        $page = fn (string $address, array $asked): array => $this->actingAs($by->fresh())
            ->getJson("/api/v1/analytics/{$address}?".http_build_query(['companies' => [(int) $books->company->id], 'currency' => 'KWD', ...$asked]))
            ->assertOk()->json('data');
        $cash = $page('cash-flow', ['horizon' => ExecutiveReview::DAYS_AHEAD]);
        $profit = $page('what-if', [
            'range' => 'custom', 'start' => self::PERIOD['from'], 'end' => self::PERIOD['to'],
            'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '10']],
        ])['baseline'];

        self::assertSame(['9650.000', '650.000'], [$cash['closing_cash']['value'], $profit['net_profit']['value']]);

        foreach (['liquidity' => Arr::only($cash, ['opening_cash', 'minimum_cash', 'closing_cash']), 'profitability' => $profit] as $step => $shown) {
            foreach ($shown as $key => $metric) {
                self::assertSame($metric['value'], $this->figures($review, $step)[$key][0], $key);
            }
        }

        // A rate alone charges this tax. It has no day, so the statement cannot hold it, and nobody says that the cash does.
        self::assertSame(['56.000', 'estimated', 'tax_balances'], $this->figures($review, 'taxes')['tax_owed']);
        self::assertSame(['tax_not_in_cash'], $this->found($review, 'liquidity'));
    }

    #[Test]
    public function what_it_opens_waits_for_a_person_on_the_lists_of_work_and_is_opened_once(): void
    {
        $by = $this->holding();
        $made = collect($this->step($this->reviewed($by), 'actions')['made']);
        $of = static fn (string $kind, string $what): array => $made->where('kind.code', $kind)->pluck($what)->sort()->values()->all();

        self::assertSame([['open', 'open', 'open'], ['pending', 'pending', 'pending']], [$of('task', 'state.code'), $of('approval', 'state.code')]);
        // Two of the duties rest on an approved rule. Nobody knows yet whether the third applies.
        self::assertSame([3, 2], [count(array_filter($of('task', 'obligation_id'))), count(array_filter($of('task', 'rule_version_id')))]);

        // Kept in the language of whoever holds it, and said in both.
        $called = $made->where('kind.code', 'task')->pluck('title');
        self::assertEqualsCanonicalizing(Task::query()->withoutGlobalScopes()->whereKey($of('task', 'id'))->pluck('title')->all(), $called->pluck('en')->all());
        self::assertSame([], $called->pluck('ar')->reject(static fn (string $title): bool => preg_match('/\p{Arabic}/u', $title) === 1)->values()->all());

        $listed = fn (string $address): array => collect($this->actingAs($by->fresh())->getJson($address)->assertOk()->json('data'))->pluck('id')->all();
        self::assertSame([], array_diff($of('task', 'id'), $listed('/api/v1/legal/tasks')));
        self::assertSame([], array_diff($of('approval', 'id'), $listed('/api/v1/legal/approvals')));

        $count = static fn (): array => [Task::query()->withoutGlobalScopes()->count(), Approval::query()->withoutGlobalScopes()->count()];
        $before = $count();
        $again = collect($this->step($this->reviewed($by), 'actions')['made']);

        self::assertSame($before, $count(), 'a second review opened the same work again');
        self::assertSame([false], $again->pluck('new')->unique()->values()->all());
        self::assertEqualsCanonicalizing($made->pluck('id')->all(), $again->pluck('id')->all());
    }

    #[Test]
    public function a_step_a_reader_may_not_see_keeps_its_place_and_what_the_review_came_to_goes_with_it(): void
    {
        $review = $this->reviewed($this->holding());
        $address = $this->addressOf('law').'/'.$review->json('data.id');
        $read = $this->actingAs($this->userWith([Permissions::LEGAL_VIEW], [(int) $this->legalBooks['law']->id]))->getJson($address)->assertOk();

        self::assertSame(array_column($review->json('data.steps'), 'step'), array_column($read->json('data.steps'), 'step'));
        self::assertSame(['evidence', 'taxes', 'liquidity', 'profitability', 'risks', 'actions'], $this->withheld($read));
        $read->assertJsonPath('data.conclusion.withheld', true)->assertJsonPath('data.conclusion.code', null)->assertJsonPath('data.conclusion.because', []);

        foreach (['40.000', '56.000', '120.000', '15.000', 'tax_owed', 'risk_open'] as $kept) {
            self::assertStringNotContainsString($kept, (string) $read->getContent());
        }

        // The people of another company are not told that there is one.
        $this->actingAs($this->holding('law_elsewhere'))->getJson($address)->assertNotFound();
        $this->getJson($this->addressOf('law'))->assertNotFound();
    }

    /** An amount of tax takes two permissions. Whoever holds one of them was shown none, and keeps the rest of their review. */
    #[Test]
    public function half_of_what_an_amount_of_tax_takes_closes_nothing_to_whoever_asked(): void
    {
        $review = $this->reviewed($this->holding(without: Permissions::TAX_VIEW_EXPOSURE));
        $told = fn (TestResponse $read): array => array_values(array_unique(array_column(array_column($this->step($read, 'taxes')['figures'], 'amount'), 'detail', 'reason')));

        self::assertSame([], $this->withheld($review));
        self::assertSame([null], array_values(array_unique(array_column($this->figures($review, 'taxes'), 0))));
        self::assertStringContainsString('You do not have permission', $told($review)[0]);

        // Somebody who holds everything is not told that they may not see it.
        $other = $this->actingAs($this->holding())->getJson($this->addressOf('law').'/'.$review->json('data.id'))->assertOk();
        self::assertContains('Whoever this ran for may not see this figure, so the review does not hold it.', $told($other));
        self::assertStringNotContainsString('You do not have permission', (string) $other->getContent());
    }

    #[Test]
    public function a_step_with_no_books_to_read_says_so_and_calls_nothing_a_record(): void
    {
        // Books there are, and this person was let into the entity and into none of its companies.
        $outside = $this->letInto($this->legalPersons['law']);
        $read = $this->reviewed($outside);
        self::assertContains('books_not_theirs', $this->found($read, 'evidence'));
        self::assertStringNotContainsString('No set of books is confirmed', (string) $read->getContent());

        $bare = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Invented Alone', 'country_code' => 'XB', 'jurisdiction_id' => $this->legalPersons['law_elsewhere']->jurisdiction_id,
            'functional_currency' => 'KWD', 'status' => 'active',
        ]);
        $this->legalPersons['alone'] = $bare;
        $none = $this->reviewed($this->letInto($bare), 'alone');

        foreach ([[$read, 'books_not_theirs'], [$none, 'no_books']] as [$review, $why]) {
            foreach (['taxes', 'liquidity', 'profitability'] as $step) {
                self::assertSame([[], [$why], 'unknown'], [$this->figures($review, $step), $this->found($review, $step), $this->step($review, $step)['basis']['code']], $step);
            }

            $review->assertJsonPath('data.conclusion.code', LegalExecutiveRun::UNKNOWN);
        }
    }

    #[Test]
    public function to_have_it_put_into_words_takes_the_permission_to_use_the_assistant(): void
    {
        $this->actingAs($this->holding(without: Permissions::AI_USE))
            ->postJson($this->addressOf('law'), self::PERIOD + ['with_words' => true])->assertForbidden();

        self::assertSame(0, LegalExecutiveRun::query()->withoutGlobalScopes()->count());
    }

    /** 1,500 sold at a cost of 600, 250 of rent and 40 of nobody knows what: the 40 stand in the review under a name of their own. */
    #[Test]
    public function an_expense_of_a_kind_nobody_said_is_named_in_it_in_both_languages(): void
    {
        $books = (new MirroredBooks($this->legalBooks['law'], 700000))->readEverything();
        $bank = $books->account('asset_cash', 'Bank');

        foreach ([
            ['SALE/1', $bank, $books->account('income', 'Sales'), '1500.000'], ['GOODS/1', $books->account('expense_direct_cost', 'Goods sold'), $bank, '600.000'],
            ['RENT/1', $books->account('expense', 'Rent'), $bank, '250.000'], ['MISC/1', $books->account('expense', 'Sundries'), $bank, '40.000'],
        ] as [$name, $into, $outOf, $amount]) {
            $books->entry($name, '2026-08-10', [[$into, $amount, '0'], [$outOf, '0', $amount]], ['journal' => 'bank']);
        }

        AccountingEntryLine::query()->withoutGlobalScopes()->where('account_type', 'expense')->where('debit', '40')->update(['account_type' => null]);
        $figures = collect($this->step($this->reviewed($this->holding()), 'profitability')['figures'])->keyBy('key');

        self::assertSame(['250.000', '40.000', '610.000'], array_map(static fn (string $key): string => $figures[$key]['amount']['value'], ['operating_expenses', 'unclassified_expenses', 'net_profit']));
        self::assertSame('estimated', $figures['gross_profit']['basis']['code']);
        self::assertSame(['Expenses of a kind not known', 'مصروفات غير معروفة الصنف'], [$figures['unclassified_expenses']['label']['en'], $figures['unclassified_expenses']['label']['ar']]);

        foreach ($figures as $key => $figure) {
            self::assertStringNotContainsString('executives.', $figure['label']['en'].$figure['label']['ar'], $key);
        }
    }

    /** Somebody who holds everything about one of the invented companies, or everything but one permission. */
    private function holding(string $who = 'law', ?string $without = null): User
    {
        return $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), [$without])), [(int) $this->legalBooks[$who]->id]);
    }

    private function letInto(LegalEntity $entity): User
    {
        $person = $this->userWithEverything();
        UserLegalEntityAccess::query()->create(['user_id' => $person->id, 'legal_entity_id' => $entity->id]);

        return $person;
    }

    private function addressOf(string $who): string
    {
        return "/api/v1/legal/entities/{$this->legalPersons[$who]->id}/executive-reviews";
    }

    /** One that was asked for and has been gone through, as whoever asked reads it. */
    private function reviewed(User $by, string $who = 'law'): TestResponse
    {
        $asked = $this->actingAs($by)->postJson($this->addressOf($who), self::PERIOD)->assertAccepted();

        return $this->actingAs($by->fresh())->getJson($this->addressOf($who).'/'.$asked->json('data.id'))->assertOk();
    }

    /** @return array<string, mixed> */
    private function step(TestResponse $review, string $step): array
    {
        return collect($review->json('data.steps'))->firstWhere('step', $step);
    }

    /** @return array<string, array{0: ?string, 1: string, 2: string}> each figure: its value, how it is known, and its engine */
    private function figures(TestResponse $review, string $step): array
    {
        return Arr::mapWithKeys($this->step($review, $step)['figures'], static fn (array $figure): array => [
            $figure['key'] => [$figure['amount']['value'], $figure['basis']['code'], $figure['engine']['code']],
        ]);
    }

    /** @return list<string> */
    private function found(TestResponse $review, string $step): array
    {
        return array_column($this->step($review, $step)['findings'], 'code');
    }

    /** @return list<string> */
    private function withheld(TestResponse $review): array
    {
        return array_column(array_filter($review->json('data.steps'), static fn (array $step): bool => $step['withheld']), 'step');
    }
}
