<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * One definition of a figure: what a legal page says the books hold is what the registered metric says.
 *
 * The legal module may not ask the analytics engine, so it says what it needs and a reader bound from
 * outside answers it with that engine's own figures. The two are held together here, over the same books,
 * on every kind of line that could part them: a credit note, a draft, a line Odoo no longer has, a document
 * without tax, another month and another company. The figures are small enough to add up by hand.
 */
final class LegalFiguresAgreeWithTheMetricsTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    private const FROM = '2026-11-01';

    private const TO = '2026-11-30';

    private User $reader;

    private LegalEntity $entity;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->entity = $this->legalEntity($first);
        $this->reader = $this->userWithEverything([$first->id, $second->id]);
        app(CompanyContext::class)->resolve($this->reader, [$first->id]);

        $books = (new MirroredBooks($first))->readEverything();
        $books->invoice('INV/1', '2026-11-05', ['untaxed' => '1000.000', 'tax' => '50.000']);
        $books->invoice('INV/2', '2026-11-28', ['untaxed' => '400.000']);
        $books->creditNote('RINV/1', '2026-11-20', ['untaxed' => '100.000', 'tax' => '5.000']);
        $books->bill('BILL/1', '2026-11-12', ['untaxed' => '300.000', 'tax' => '15.000']);
        $books->invoice('INV/0', '2026-10-05', ['untaxed' => '200.000', 'tax' => '10.000']);
        // Somebody's unfinished work, and a document Odoo no longer has.
        $books->invoice('INV/3', '2026-11-10', ['untaxed' => '9000.000', 'tax' => '450.000', 'state' => 'draft']);
        $gone = $books->invoice('INV/4', '2026-11-11', ['untaxed' => '7000.000', 'tax' => '350.000']);

        foreach (['invoices' => 'id', 'invoice_items' => 'invoice_id', 'invoice_taxes' => 'invoice_id'] as $table => $key) {
            $this->app['db']->table($table)->where($key, $gone->id)->update(['removed_at' => now()]);
        }

        // Another company's, on the same day and under the same name.
        (new MirroredBooks($second, 5000))->readEverything()->invoice('INV/1', '2026-11-05', ['untaxed' => '5000.00', 'tax' => '250.00']);
    }

    /** Charged 50 and gave 5 back; paid 15 on what it bought. */
    #[Test]
    public function the_tax_a_period_recorded_is_one_figure_wherever_it_is_read(): void
    {
        $legal = app(TaxPosition::class)->recorded($this->entity, self::FROM, self::TO, new TaxDisclosure(recorded: true, modelled: false));
        $metrics = $this->measured(['tax_collected', 'tax_paid', 'tax_net'], self::FROM, self::TO);

        foreach (['collected' => '45.000', 'paid' => '15.000', 'net' => '30.000'] as $name => $byHand) {
            self::assertSame($byHand, self::shown($legal[$name]), "legal {$name}");
            self::assertSame($byHand, self::shown($metrics['tax_'.$name]), "metric tax_{$name}");
        }
    }

    /** Twelve months to the end of November, October's sale among them. */
    #[Test]
    public function what_an_entity_sold_and_bought_is_what_the_metrics_say_of_its_books(): void
    {
        $derived = new DerivedFigures;
        $asOf = CarbonImmutable::parse(self::TO);
        $byHand = [
            // 1,000 + 400 - 100 + 200, and without the sale no tax was charged on.
            DerivedFigure::TURNOVER => ['invoiced_revenue', '1500.000'],
            DerivedFigure::TAXABLE_TURNOVER => ['taxable_base_collected', '1100.000'],
            DerivedFigure::TAXABLE_PURCHASES => ['taxable_base_paid', '300.000'],
        ];

        foreach ($byHand as $figure => [$metric, $expected]) {
            $legal = $derived->for($this->entity, $figure, 'rolling_12_months', $asOf);

            self::assertSame($expected, self::shown($legal['metric']), $figure);
            self::assertSame($expected, self::shown($this->measured([$metric], $legal['from'], $legal['to'])[$metric]), $metric);
        }
    }

    /**
     * A document and its lines are looked for apart when Odoo is read, so for a while the lines outlive it.
     * They are no sale any more, and the two readings have to leave them out on the same day.
     */
    #[Test]
    public function a_document_odoo_removed_counts_in_neither_while_its_lines_are_still_here(): void
    {
        $gone = (new MirroredBooks(Company::query()->findOrFail($this->companyId), 8000))->invoice('INV/5', '2026-11-15', ['untaxed' => '600.000', 'tax' => '30.000']);
        $asOf = CarbonImmutable::parse(self::TO);
        $read = fn (): array => [
            self::shown((new DerivedFigures)->for($this->entity, DerivedFigure::TURNOVER, 'rolling_12_months', $asOf)['metric']),
            self::shown($this->measured(['invoiced_revenue'], '2025-12-01', self::TO)['invoiced_revenue']),
            self::shown(app(TaxPosition::class)->recorded($this->entity, self::FROM, self::TO, new TaxDisclosure(recorded: true, modelled: false))['collected']),
            self::shown($this->measured(['tax_collected'], self::FROM, self::TO)['tax_collected']),
        ];

        self::assertSame(['2100.000', '2100.000', '75.000', '75.000'], $read());

        $this->app['db']->table('invoices')->where('id', $gone->id)->update(['removed_at' => now()]);

        self::assertSame(['1500.000', '1500.000', '45.000', '45.000'], $read());
    }

    /** @param  list<string>  $metrics @return array<string, Metric> */
    private function measured(array $metrics, string $from, string $to): array
    {
        $range = DateRange::of($from, $to);

        return app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray(['metrics' => $metrics, 'limit' => 50], $this->reader, $range),
            MetricContext::from(app(CompanyContext::class)->resolve($this->reader, [$this->companyId]), $range, 'KWD'),
        )->totals;
    }

    private static function shown(Metric $figure): ?string
    {
        return $figure->money()?->toResponseString();
    }
}
