<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Tower\GroupSum;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TowerOfTheWorld;
use Tests\TestCase;

final class SeveralCompaniesTogetherTest extends TestCase
{
    use RefreshDatabase;
    use TowerOfTheWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTower();
    }

    /** By hand: 100 KWD, 50 KWD and 1,000 USD at 4 dollars for a dinar make 100 + 50 + 250 = 400 KWD. */
    public function test_three_companies_and_two_currencies_are_added_at_the_rate_that_is_named(): void
    {
        $third = $this->thirdOfOurs();
        $this->mirror('ours')->rate('USD', '2026-05-10', '4');
        $companies = [$this->ours->id => $this->ours, $this->ownBooks->id => $this->ownBooks, $third->id => $third];
        $by = [$this->ours->id => Metric::ok(Money::of('100', 'KWD')), $this->ownBooks->id => Metric::ok(Money::of('50', 'KWD')), $third->id => Metric::ok(Money::of('1000', 'USD'))];
        $sum = $this->sumOf('store_sales', $by, $companies);
        self::assertSame('400 KWD', self::cell(json_decode(json_encode($sum['sum']), true)));
        self::assertSame(['USD', 'KWD', '2026-05-10'], [$sum['rates'][0]['from'], $sum['rates'][0]['to'], $sum['rates'][0]['on']]);
        self::assertSame('0.25', $sum['rates'][0]['rate']);

        // One that says nothing is named, and the sum says that it is of the others.
        $by[$this->ownBooks->id] = Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        $sum = $this->sumOf('store_sales', $by, $companies);
        self::assertSame([$this->ownBooks->id], $sum['silent']);
        self::assertStringStartsWith('~350 KWD', self::cell(json_decode(json_encode($sum['sum']), true)));

        // One without a rate is left out by name and not guessed.
        $by[$third->id] = Metric::ok(Money::of('1000', 'CHF'));
        $sum = $this->sumOf('store_sales', $by, $companies);
        self::assertSame([$third->id], $sum['without_rate']);
    }

    /** By hand: 291,000,000,000 pounds at 291,000 for a dinar are 1,000,000 KWD, and 427,000,000 at 4,270 are 100,000 KWD. */
    public function test_an_amount_in_a_currency_of_small_worth_is_changed_whole(): void
    {
        foreach ([['LBP', '291000', '291000000000', '1000000 KWD'], ['IQD', '4270', '427000000', '100000 KWD']] as [$currency, $rate, $amount, $worth]) {
            $this->mirror('ours')->rate($currency, '2026-04-20', $rate);
            $sum = $this->sumOf('store_sales', [$this->ours->id => Metric::ok(Money::of('0', 'KWD')), $this->ownBooks->id => Metric::ok(Money::of($amount, $currency))], [$this->ours->id => $this->ours, $this->ownBooks->id => $this->ownBooks]);
            self::assertSame($worth, str_replace(',', '', (string) self::cell(json_decode(json_encode($sum['sum']), true))));
            // Told the way round in which it can be read, and from the day it is of.
            self::assertSame(['from' => 'KWD', 'to' => $currency, 'rate' => $rate, 'on' => '2026-04-20'], $sum['rates'][0]);
        }
    }

    public function test_what_is_told_of_several_leads_to_the_same_several(): void
    {
        $this->allWasRead();

        foreach ([[$this->ownBooks, '100'], [$this->ours, '40']] as [$company, $total]) {
            $this->ordered($this->sources($company)['store'], 'o-'.$company->id, $total, '2026-05-10');
        }

        $both = [$this->ours, $this->ownBooks];
        $of = 'entities='.$this->ours->id.','.$this->ownBooks->id;
        $this->found($this->ownBooks);
        $areas = array_column($this->page('areas', $both, ['start' => '2026-05-01', 'end' => '2026-05-15'], $this->other)['blocks']['areas']['tiles'], 'link', 'key');
        self::assertSame('/enterprise/commerce?'.$of, $areas['commerce']);

        foreach ([$this->page('report', $both, by: $this->other)['blocks']['holds']['sentences'], $this->page('risks', $both, by: $this->other)['blocks']['by_area']['rows']] as $some) {
            self::assertNotEmpty($some);

            foreach ($some as $one) {
                self::assertStringContainsString($of, $one['link']);
            }
        }

        // The page of what is connected is of one company, and it is the one that has something to be done.
        $account = $this->accountOf($this->ownBooks, 'invented_shop');
        $this->giveSource($account, $this->ownBooks);
        $account->forceFill(['state' => 'needs_authority'])->saveQuietly();
        $this->app->forgetScopedInstances();
        self::assertSame('/enterprise/integrations?entity='.$this->ownBooks->id, $this->page('today', $both, by: $this->other)['blocks']['sources']['sentences'][0]['link']);
    }

    public function test_the_page_puts_companies_beside_each_other_and_says_that_a_sum_is_no_purse(): void
    {
        $this->allWasRead();

        foreach ([[$this->ownBooks, '100'], [$this->thirdOfOurs(), '40']] as [$company, $total]) {
            $source = $this->sources($company);
            $this->ordered($source['store'], 'o-'.$company->id, $total, '2026-05-10');
        }

        $told = $this->page('companies', [$this->ownBooks, $this->twoBooks], ['start' => '2026-05-01', 'end' => '2026-05-15'], $this->owner);
        self::assertCount(2, $told['blocks']['beside']['rows']);
        self::assertStringEndsWith('140 KWD', self::cell(array_column($told['blocks']['sums']['rows'], null, 'key')['store_sales']['cells']['sum'] ?? null));
        self::assertStringContainsString('may not spend what is in this sum', json_encode($told['blocks']['sums']));
        self::assertArrayNotHasKey('alike', $told['blocks'], 'What they do is not known, so nobody is held against another.');

        $alone = $this->page('companies', $this->ownBooks);
        self::assertArrayHasKey('one', $alone['blocks']);
        self::assertArrayNotHasKey('sums', $alone['blocks']);
    }

    public function test_whoever_has_one_company_sees_that_one(): void
    {
        $this->found($this->ours);
        $this->found($this->ownBooks);
        $this->ask('today', [$this->ours, $this->ownBooks], by: $this->ofOne)->assertNotFound();
        $told = $this->page('today', $this->ours, by: $this->ofOne);
        self::assertSame(1, count(array_filter(array_column($told['blocks']['now']['rows'], 'key'), static fn (string $one): bool => str_starts_with($one, 'guard.incident'))));
        self::assertStringNotContainsString('-'.$this->ownBooks->id.'"', json_encode($told['blocks']['now']));
    }

    /**
     * @param  array<int, Metric>  $by
     * @param  array<int, LegalEntity>  $companies
     * @return array<string, mixed>
     */
    private function sumOf(string $figure, array $by, array $companies): array
    {
        return $this->inCompany($this->ours, $this->owner, static fn (): array => app(GroupSum::class)->of($figure, $by, $companies, 'KWD', '2026-05-01', '2026-05-15', true));
    }
}
