<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Metrics;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Metrics\Dictionary;
use App\Domain\Enterprise\Metrics\Figure;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** What a figure means, how it came about and which records are in it can be read by whoever may read the figure. */
final class TheWordsOfAFigureTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;

    private const string VIEWS = '/api/v1/enterprise/views/';

    private const array MAY = ['start' => '2026-05-01', 'end' => '2026-05-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TRUST, P::SALES_VIEW]);
        $this->everythingIsReadSince('2026-01-01');
    }

    #[Test]
    public function every_figure_is_told_in_both_languages_with_its_formula_and_its_basis(): void
    {
        $seen = [];

        foreach (Dictionary::all() as $id => $figure) {
            $this->assertSame($id, $figure->id);

            foreach ([$figure->en, $figure->aboutEn, $figure->formulaEn, $figure->basisEn] as $english) {
                $this->assertMatchesRegularExpression('/^[^\p{Arabic}]*[A-Za-z][^\p{Arabic}]*$/u', $english, $id);
            }

            foreach ([$figure->ar, $figure->aboutAr, $figure->formulaAr, $figure->basisAr] as $arabic) {
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $arabic, $id);
                $this->assertDoesNotMatchRegularExpression('/[٠-٩]/u', $arabic, $id);
            }

            $this->assertNotSame([], $figure->permissions, $id);
            $this->assertNotSame('', $figure->version, $id);
            // Two figures that differ never have one name.
            $this->assertArrayNotHasKey($figure->en, $seen);
            $seen[$figure->en] = $id;
        }

        $this->assertGreaterThan(100, count($seen));
        $this->assertSame([], array_values(array_diff(array_map(static fn ($one): string => $one->id, array_filter(MetricRegistry::all(), static fn ($one): bool => FactSource::isTold($one->source))), array_keys(Dictionary::all()))));
    }

    /** Whoever keeps a figure keeps its version. Another formula is another version, and the same one is the same. */
    #[Test]
    public function a_version_belongs_to_a_formula(): void
    {
        $this->assertSame(array_map(static fn (Figure $one): string => $one->version, Dictionary::all()), array_map(static fn (Figure $one): string => $one->version, Dictionary::all()));
        $this->assertNotSame(Dictionary::all()['store_sales']->version, Dictionary::all()['store_sales_net']->version);
    }

    #[Test]
    public function the_dictionary_shows_a_reader_only_what_they_may_read(): void
    {
        $open = array_column($this->ask('figures')->assertOk()->json('data.figures'), 'id');
        $this->assertContains('store_sales', $open);
        $this->assertSame([], array_values(array_intersect(['store_cost_of_goods', 'received', 'ad_spend', 'contribution'], $open)));
        $this->ask('figures/store_cost_of_goods')->assertNotFound();
        $this->ask('figures/no_such_figure')->assertNotFound();
        $this->ask('facts', ['figure' => 'store_cost_of_goods'])->assertNotFound();

        $page = $this->ask('data.figures', ['search' => 'store_sales_net'])->assertOk();
        $this->assertStringContainsString('store_sales_net', (string) $page->getContent());
        $this->assertStringNotContainsString('store_cost_of_goods', (string) $this->ask('data.figures', ['size' => 100])->getContent());
    }

    /** 30 dinars and 10 dollars at 3.25 dollars to the dinar. */
    #[Test]
    public function a_figure_says_what_it_was_made_of(): void
    {
        $this->mirror('ours')->rate('USD', '2026-05-01', '3.25');
        $this->sold($this->ours, ['1' => ['total' => '30'], '2' => ['total' => '10', 'currency' => 'USD']]);
        $told = $this->ask('figures/store_sales')->assertOk()->json('data');

        $this->assertSame(['33.077', 'KWD', Dictionary::all()['store_sales']->version], [$told['result']['value'], $told['currency'], $told['version']]);
        $this->assertSame([['30.000', 'KWD'], ['10.00', 'USD']], array_map(static fn (array $one): array => [$one['amount']['value'], $one['amount']['currency'] ?? $one['amount']['currency_code'] ?? null], $told['originally']));
        $this->assertNull($told['originally'][0]['rate']);
        $this->assertSame(['USD', 'KWD'], [$told['originally'][1]['rate']['of'], $told['originally'][1]['rate']['in']]);
        $this->assertStringContainsString('2026-05-01', json_encode($told['originally'][1]['rate']['rates'], JSON_THROW_ON_ERROR));
        $this->assertSame(['start' => '2026-05-01', 'end' => '2026-05-31', 'is_standing' => false], $told['period']);
        $this->assertSame([(int) $this->ours->id], $told['filters']['companies']);
        $this->assertSame('2026-01-01', $told['coverage']['store_orders']['known_from']);
        $this->assertNotSame([], $told['authority']['store_orders']['sources']);

        // The address it came from answers with the records that make it up.
        $behind = $this->actingAs($this->insider)->getJson($told['origin']['facts'])->assertOk()->json('data');
        $this->assertSame([2, ['2', '1']], [$behind['all'], array_column($behind['rows'], 'key')]);
        $this->assertSame(['10.000000', '30.000000'], array_map(static fn (string $one): string => bcadd($one, '0', 6), array_column($behind['rows'], 'counts')));
    }

    /** A share says both of its sides. Nothing is divided by what is not known. */
    #[Test]
    public function a_share_names_its_two_sides(): void
    {
        $this->sold($this->ours, ['1' => [], '2' => ['state' => 'cancelled'], '3' => [], '4' => []]);
        $told = $this->ask('figures/store_cancel_rate')->assertOk()->json('data');
        $this->assertSame(['25.00', 1, 4], [$told['result']['value'], $told['parts']['store_orders_cancelled']['value'], $told['parts']['store_orders_placed']['value']]);
    }

    #[Test]
    public function nothing_of_another_company_is_told(): void
    {
        $this->sold($this->ours, ['mine' => ['total' => '1']]);
        $this->sold($this->theirs, ['theirs' => ['total' => '7654321']]);

        $facts = $this->ask('facts', ['figure' => 'store_sales', 'companies' => 'all'], $this->ofOne)->assertOk();
        $this->assertSame(['mine'], array_column($facts->json('data.rows'), 'key'));
        // The source of another company, asked for by its number, has nothing to tell here.
        $other = (int) $this->sources($this->theirs)['store']->id;
        $this->assertSame([], $this->ask('facts', ['figure' => 'store_sales', 'source' => $other], $this->ofOne)->assertOk()->json('data.rows'));
        $this->assertSame('1.000', $this->ask('figures/store_sales', ['companies' => 'all'], $this->ofOne)->assertOk()->json('data.result.value'));
        $this->assertStringNotContainsString('7654321', (string) $this->ask('figures/store_sales', ['companies' => 'all'], $this->ofOne)->assertOk()->getContent());
        $refused = $this->ask('figures/store_sales', ['companies' => $this->theirs->id], $this->ofOne);
        $this->assertContains($refused->status(), [403, 404]);
    }

    /** A person without the right to add companies up is refused, whatever each of them says by itself. */
    #[Test]
    public function several_companies_are_added_up_only_for_who_may(): void
    {
        $this->sold($this->ours, ['1' => ['total' => '1']]);
        $this->sold($this->ownBooks, ['1' => ['total' => '2']]);
        $both = $this->ours->id.','.$this->ownBooks->id;
        $this->assertSame('3.000', $this->ask('figures/store_sales', ['companies' => $both])->assertOk()->json('data.result.value'));

        $plain = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW], [$this->books['ours']->id]);
        $this->letInto($plain, $this->ownBooks);
        $this->assertFalse($this->ask('figures/store_sales', ['companies' => $both], $plain)->isOk());
    }

    /** @param  array<string, array<string, mixed>>  $orders */
    private function sold(LegalEntity $company, array $orders): void
    {
        $rows = [];

        foreach ($orders as $key => $as) {
            $rows[] = $as + ['key' => (string) $key, 'number' => (string) $key, 'placed_at' => '2026-05-10T10:00:00Z', 'state' => 'completed', 'currency' => 'KWD', 'total' => '9'];
        }

        $this->takeIn($this->sources($company)['store'], 'orders', $rows);
    }

    /** @param  array<string, mixed>  $with */
    private function ask(string $what, array $with = [], ?User $as = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($as ?? $this->insider)->getJson(self::VIEWS.$what.'?'.http_build_query($with + ['companies' => $this->ours->id] + ($what === 'figures' || str_starts_with($what, 'data.') ? [] : self::MAY)));
    }
}
