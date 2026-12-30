<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Group;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\PortfolioRow;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Group\Performance;
use App\Domain\Strategy\Group\PortfolioFile;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksForAFigure;
use Tests\Support\WeighsCapital;
use Tests\TestCase;

/**
 * Companies beside one another, by May and June 2026 worked out by hand.
 *
 *                  April    May     costs in May   profit   margin
 * ours, KWD         500    1,000         400          600     60 %
 * gulf, AED           -      200           -          200    100 %
 * riyadh, SAR         -      300           -          300    100 %   the two are one company, and never 500 of anything
 * theirs, USD         -    7,777                                     nobody here is told of it
 */
final class PortfolioTest extends TestCase
{
    use LooksForAFigure;
    use RefreshDatabase;
    use WeighsCapital;

    private const MAY_2026 = 'from=2026-05-01&to=2026-05-31';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-10 09:00:00');
        $this->openTheStrategy([...self::MAY, P::STRATEGY_EXPORT, P::REPORTS_EXPORT, P::FINANCE_VIEW_BANK_BALANCES, P::FINANCE_VIEW_RECEIVABLES, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_EXPENSES]);
        $this->actingAs($this->insider);
        $this->sold('ours', '2026-04-10', '500');
        $this->sold('ours', '2026-05-10', '1000');
        $this->booked('ours', '2026-05-20', 'expense', 'asset_cash', '400');
        $this->sold('gulf', '2026-05-10', '200');
        $this->sold('riyadh', '2026-05-10', '300');
        $this->sold('theirs', '2026-05-10', '7777');
    }

    #[Test]
    public function each_company_stands_by_itself_and_two_accounts_are_not_added(): void
    {
        $body = $this->getJson($this->group('performance?'.self::MAY_2026, $this->ours, $this->twoBooks))->assertOk();
        [$ours, $two] = $body->json('data');

        $this->assertSame(['1000.000', '500.000', 'KWD'], [$ours['figures']['ledger_revenue']['figure']['metric']['value'], $ours['figures']['ledger_revenue']['before']['value'], $ours['currency']]);
        $this->assertSame(['600.000', '60.00'], [$ours['figures']['net_profit']['figure']['metric']['value'], $ours['net_margin']['value']]);
        $this->assertSame('unavailable', $two['figures']['ledger_revenue']['figure']['metric']['state']);
        $this->assertSame([['200.00', 'AED'], ['300.00', 'SAR']], array_map(static fn (array $part): array => [$part['metric']['value'], $part['metric']['currency']], $two['figures']['ledger_revenue']['figure']['parts']));
        $this->assertSame('unavailable', $two['net_margin']['state']);
        $this->assertSame([(int) $this->ours->id, (int) $this->twoBooks->id], array_column($body->json('scope.companies'), 'id'));
        $this->assertSame('Each company stands by itself and in its own currency. Nothing is added over companies.', $body->json('scope.said.0.text'));
        // Neither 500 of two currencies nor 1,500 of three.
        self::assertFigureNowhere('1500', $body->getContent());
    }

    #[Test]
    public function the_same_days_are_told_again_without_the_books_and_anew_once_one_of_them_is_another(): void
    {
        $asked = [];
        DB::listen(static function (QueryExecuted $one) use (&$asked): void {
            if (preg_match('/ as "?f"?\b|accounting_entry_lines/', $one->sql) === 1) {
                $asked[] = $one->sql;
            }
        });

        foreach (['performance', 'regions'] as $page) {
            $of = fn (): array => $this->getJson($this->group($page.'?'.self::MAY_2026, $this->ours))->assertOk()->json('data.0');
            $first = $of();
            $this->assertNotSame([], $asked, $page);
            $asked = [];
            $this->assertSame($first, $of(), $page);
            $this->assertSame([], $asked, $page);
        }

        $this->sold('ours', '2026-05-28', '50');
        KpiCacheVersion::raise((int) $this->books['ours']->odoo_connection_id);
        $this->getJson($this->group('performance?'.self::MAY_2026, $this->ours))->assertJsonPath('data.0.figures.ledger_revenue.figure.metric.value', '1050.000');
    }

    #[Test]
    public function days_that_are_not_over_or_were_not_read_say_so(): void
    {
        $this->getJson($this->group('performance?from=2026-07-01&to=2026-07-10', $this->ours))->assertStatus(422)->assertJsonPath('problems.0', 'days_not_over');
        $this->getJson($this->group('performance?from=2026-07-01', $this->ours))->assertStatus(422)->assertJsonValidationErrors('to');

        DB::table('sync_checkpoints')->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->update(['last_success_at' => '2026-05-15 09:00:00']);
        $of = $this->getJson($this->group('performance?'.self::MAY_2026, $this->ours))->assertOk()->json('data.0');
        $this->assertSame(['unavailable', '500.000', null], [$of['figures']['ledger_revenue']['figure']['metric']['state'], $of['figures']['ledger_revenue']['before']['value'], $of['net_margin']['value']]);
        $this->assertStringContainsString('14 May 2026', $of['figures']['ledger_revenue']['figure']['metric']['detail']);
        $this->getJson($this->group('regions?'.self::MAY_2026, $this->ours))->assertOk()->assertJsonPath('data.0.state', 'not_known');
    }

    #[Test]
    public function a_reader_of_one_company_learns_nothing_of_another(): void
    {
        $both = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::MAY], [$this->books['ours']->id]), $this->ownBooks);
        $this->ask($this->twoBooks, self::stated('9100', 'AED'));
        $this->ask($this->theirs, self::stated('9200', 'USD'), $this->owner);
        $this->actingAs($both);

        foreach (['overview', 'performance', 'ahead', 'regions', 'ground', 'capital', 'records', 'reports'] as $path) {
            $body = $this->getJson($this->group($path))->assertOk();
            $this->assertSame([(int) $this->ours->id, (int) $this->ownBooks->id], array_column($body->json('scope.companies'), 'id'), $path);
            $this->assertSame([], $body->json('scope.left_out'), $path);

            foreach (['Gulf', 'الخليج', '7777', '9100', '9200', '"200.00"', '"300.00"'] as $told) {
                $this->assertStringNotContainsString($told, $body->getContent(), $path);
            }
            $refused = $this->getJson($this->group($path, $this->ours, $this->twoBooks))->assertNotFound();
            $this->assertSame($refused->getContent(), $this->getJson('/api/v1/strategy/group/'.$path.'?entities='.$this->ours->id.',999999')->assertNotFound()->getContent(), $path);
        }

        $this->getJson($this->group('capital'))->assertJsonPath('meta.total', 0);
        // With one of its two books they are told of the company and of nothing in it.
        $this->actingAs($this->userWith([P::STRATEGY_VIEW, ...self::MAY], [$this->books['ours']->id, $this->books['gulf']->id]));
        $body = $this->getJson($this->group('performance?'.self::MAY_2026))->assertOk();
        $this->assertSame([[(int) $this->ours->id], 'part_of_the_books'], [array_column($body->json('data'), 'company_id'), $body->json('scope.left_out.0.why')]);
        $this->assertStringNotContainsString('200.00', $body->getContent());
    }

    #[Test]
    public function a_company_turned_off_or_given_away_is_gone_at_once(): void
    {
        $this->turnFor($this->twoBooks, false);
        $body = $this->getJson($this->group('performance?'.self::MAY_2026, $this->ours, $this->twoBooks))->assertOk();
        $this->assertSame([[(int) $this->ours->id], 'strategy_is_off'], [array_column($body->json('data'), 'company_id'), $body->json('scope.left_out.0.why')]);
        $this->getJson($this->group('overview', $this->twoBooks))->assertForbidden();

        UserLegalEntityAccess::query()->where('user_id', $this->insider->id)->where('legal_entity_id', $this->ownBooks->id)->delete();
        $this->actingAs($this->insider->refresh())->getJson($this->group('overview', $this->ours, $this->ownBooks))->assertNotFound();
    }

    #[Test]
    public function without_the_right_to_combine_or_to_figures_the_door_stays_shut(): void
    {
        foreach ([P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED] as $lacks) {
            $this->actingAs($this->userWith([P::STRATEGY_VIEW, ...array_diff(self::MAY, [$lacks])], [$this->books['ours']->id]))->getJson($this->group('overview'))->assertForbidden();
        }

        // Without the right to figures the overview is there, with nothing of the capital and no trace of whether there is any.
        $this->ask($this->ours, self::stated('9100', 'KWD'));
        $body = $this->actingAs($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id]))->getJson($this->group('overview'))->assertOk();
        $this->assertSame([true, []], [$body->json('data.companies.0.withheld'), array_filter(array_column($body->json('data.lines'), 'key'), static fn (string $key): bool => str_starts_with($key, 'group.'))]);

        foreach (['performance', 'ahead', 'regions', 'reports', 'capital'] as $path) {
            $this->getJson($this->group($path))->assertForbidden();
        }
        // Figures of the center without the right to those of the books: each says which right is missing.
        $body = $this->actingAs($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED, P::STRATEGY_VIEW_FINANCE], [$this->books['ours']->id]))->getJson($this->group('performance?'.self::MAY_2026))->assertOk();
        $this->assertSame([null, null, null], [$body->json('data.0.figures.ledger_revenue.figure.metric.value'), $body->json('data.0.figures.net_profit.figure.metric.value'), $body->json('data.0.net_margin.value')]);
        self::assertFigureNowhere('1000', $body->getContent());
        $this->getJson('/api/v1/strategy/group/overview')->assertStatus(422);
    }

    #[Test]
    public function what_a_part_says_of_one_company_is_not_filled_in_for_another_and_a_part_that_fails_stops_none(): void
    {
        $fails = (int) $this->twoBooks->id;
        $this->app->instance('a part', new class($fails) implements StandsInThePortfolio
        {
            public function __construct(private int $fails) {}

            public function row(LegalEntity $company, User $reader): PortfolioRow
            {
                return (int) $company->id === $this->fails ? throw new \RuntimeException('Secret 4711') : new PortfolioRow($company, [new PortfolioFact('test.fact', Said::of('strategy_group.capital.asked_for'), value: '7')]);
            }
        });
        $this->app->tag('a part', StandsInThePortfolio::class);

        $data = $this->getJson($this->group('overview', $this->ours, $this->twoBooks))->assertOk()->json('data');
        $line = collect($data['lines'])->firstWhere('key', 'test.fact');
        $this->assertSame(['7', null], [$line['of'][0]['fact']['value'], $line['of'][1]['fact']]);
        $this->assertSame('This could not be worked out just now. The other companies are not affected.', $line['of'][1]['why_none']['text']);
        $this->assertSame([0, 1], array_column($data['companies'], 'parts_that_failed'));
        $this->assertContains('group.capital_asked', array_column($data['lines'], 'key'));
        $this->assertStringNotContainsString('Secret', json_encode($data));
    }

    #[Test]
    public function months_to_come_are_carried_on_for_each_by_itself(): void
    {
        for ($month = now()->toImmutable()->startOfMonth()->subMonths(24); $month->lt('2026-07-01'); $month = $month->addMonth()) {
            $this->sold('gulf', $month->addDays(3)->toDateString(), '100');
        }

        $told = $this->getJson($this->group('ahead?figure=ledger_revenue&months=2', $this->ours, $this->twoBooks))->assertOk()->json('data');
        $this->assertSame([(int) $this->ours->id, (int) $this->twoBooks->id], array_column($told['companies'], 'company_id'));
        $this->assertSame(['told', '2026-06-30', 2], [$told['companies'][1]['state'], $told['companies'][1]['until'], count($told['companies'][1]['lines'])]);
        $this->assertSame([['AED', 2], ['SAR', 2]], array_map(static fn (array $line): array => [$line['currency'], $line['decimals']], $told['companies'][1]['lines']));
    }

    #[Test]
    public function where_companies_meet_is_told_out_of_what_each_reader_may_see_of_both(): void
    {
        $this->profile($this->ours, [...self::aShop(), Section::IDENTITY => [self::said('identity:model', ['codes' => ['sells_goods']])]]);
        $this->profile($this->ownBooks, [...self::aShop(), Section::MARKETS => [self::said('market:1', ['country' => 'KW', 'state' => 'present'])]]);
        foreach ([$this->ours, $this->ownBooks] as $company) {
            $this->unattended($company, function () use ($company): void {
                $party = app(PartyBook::class)->suggest($this->known($company), new PartyDraft(
                    'Bahar Supplies', 'look', [PartyRole::SUPPLIER => [Said::of('strategy_core.because.one_source')]], Confidence::of('low', Said::of('strategy_core.because.one_source')),
                    address: 'https://bahar.example.test/',
                ));
                $this->assertInstanceOf(StrategyParty::class, $party);
                app(PartyBook::class)->confirm($party, $this->owner);
            });
        }

        $told = $this->getJson($this->group('ground', $this->ours, $this->ownBooks, $this->twoBooks))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['same_market', 'same_activity', 'same_supply'], array_column($told['findings'], 'kind'));
        $this->assertSame([(int) $this->twoBooks->id], array_column($told['not_known'], 'company_id'));
        // What people named has both of its names, and a kind of business is told in words and not by its code.
        $this->assertSame('بيع مستحضرات التجميل', collect($told['findings'])->firstWhere('kind', 'same_activity')['name_ar']);
        $this->assertSame([['sells_goods', 'Sells goods', 'بيع البضائع']], array_map(static fn (array $one): array => [$one['key'], $one['name'], $one['name_ar']], $told['groups']['model']));
        $this->assertSame([], $this->getJson($this->group('ground', $this->ours))->assertOk()->json('data.findings'));
    }

    #[Test]
    public function where_companies_meet_is_told_as_a_guess_until_somebody_confirmed_it_in_each(): void
    {
        $parties = [];
        foreach ([[$this->ours, PartyRole::SUPPLIER], [$this->ownBooks, PartyRole::COMPETITOR]] as [$company, $role]) {
            $parties[] = [$company, $this->unattended($company, fn () => app(PartyBook::class)->suggest($this->known($company), new PartyDraft(
                'Bahar Supplies', 'look', [$role => [Said::of('strategy_core.because.one_source')]], Confidence::of('low', Said::of('strategy_core.because.one_source')), address: 'https://bahar.example.test/',
            )))];
        }
        $told = function (): array {
            $found = collect($this->getJson($this->group('ground', $this->ours, $this->ownBooks))->assertOk()->json('data.findings'))->firstWhere('kind', 'supplies_one_rivals_other');

            return [$found['is_confirmed'], $found['said']['text']];
        };
        $guess = [false, 'One party seems to supply one of these companies and to compete with another. Not all of this is confirmed.'];

        $this->assertSame($guess, $told());
        foreach ($parties as $at => [$company, $party]) {
            $this->unattended($company, fn () => app(PartyBook::class)->confirm($party, $this->owner));
            $this->assertSame($at === 0 ? $guess : [true, 'One party supplies one of these companies and competes with another.'], $told());
        }
    }

    #[Test]
    public function on_paper_a_row_is_a_figure_and_each_company_stands_in_a_column_of_its_own(): void
    {
        $companies = $this->ours->newCollection([$this->ours, $this->twoBooks]);
        $performance = app(Performance::class)->over($companies, $this->insider, DateRange::of('2026-05-01', '2026-05-31'));
        $built = static fn (bool $onPaper): array => PortfolioFile::build($companies, $performance, [], [], 'en', $onPaper);
        $sheet = $built(true);
        $rows = collect(iterator_to_array($sheet['rows'], false))->groupBy(0);

        $this->assertSame([$this->ours->displayName('en'), $this->twoBooks->displayName('en')], array_slice($sheet['headers'], 2, 2));
        $this->assertSame(['section', 'figure', 'company_'.$this->ours->id, 'company_'.$this->twoBooks->id, 'note'], $sheet['columns']);
        $may = $rows['May 2026']->keyBy(1);
        $this->assertSame('1000.000 KWD', $may['Revenue in the books'][2]);
        // The two books of the second company are told apart, each in its own currency, and nothing stands in the row of the other.
        $parts = $may->filter(static fn (array $row, string $name): bool => str_starts_with($name, 'Revenue in the books ('));
        $this->assertSame(['200.00 AED', '300.00 SAR'], $parts->pluck(3)->sort()->values()->all());
        $this->assertSame(['—'], $parts->pluck(2)->unique()->values()->all());
        $this->assertSame('500.000 KWD', $rows->first(static fn ($of, string $span): bool => str_contains($span, 'April'))->keyBy(1)['Revenue in the books'][2]);

        // No figure of the other formats is left out, and their lines stay as they are.
        $long = collect(iterator_to_array($built(false)['rows'], false));
        $this->assertSame(['company', 'what', 'from', 'to', 'value', 'currency', 'said'], $built(false)['columns']);
        $cells = $rows->flatten(1)->flatMap(static fn (array $row): array => array_slice($row, 2, 2))->reject('—');
        $this->assertCount($long->count(), $cells);
    }

    #[Test]
    public function a_file_holds_what_its_reader_saw_and_is_withdrawn_with_the_right_to_it(): void
    {
        $made = $this->postJson($this->group('export?'.self::MAY_2026, $this->ours, $this->twoBooks), ['format' => 'csv'])->assertCreated();
        $this->assertSame('completed', $made->json('data.status'));
        $address = $made->json('data.download_url');
        $file = $this->get($address)->assertOk()->streamedContent();
        $this->assertStringContainsString('1000.000', $file);
        $this->assertStringContainsString('Gulf Harbour', $file);
        $this->assertStringNotContainsString('7777', $file);

        // The center goes off for one of the two, and the file with it.
        $this->turnFor($this->twoBooks, false);
        $this->assertNotSame(200, $this->get($address)->getStatusCode());
        $this->turnFor($this->twoBooks, true);
        $this->get($address)->assertOk();

        $this->insider->permissionOverrides()->detach(DB::table('permissions')->where('key', P::STRATEGY_VIEW_FINANCE)->value('id'));
        $this->actingAs($this->insider->fresh());
        $this->assertNotSame(200, $this->get($address)->getStatusCode());
        $this->postJson($this->group('export', $this->ours), ['format' => 'csv'])->assertForbidden();
    }

    private function sold(string $which, string $day, string $amount): void
    {
        $this->booked($which, $day, 'asset_cash', 'income', $amount);
    }

    private function booked(string $which, string $day, string $debit, string $credit, string $amount): void
    {
        $books = $this->mirror($which);
        $account = fn (string $type): object => $this->accounts[$which.$type] ??= $books->account($type, $type);
        $books->entry(null, $day, [[$account($debit), $amount, '0'], [$account($credit), '0', $amount]]);
    }

    /** @var array<string, object> */
    private array $accounts = [];
}
