<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Reporting\AdHocView;
use App\Domain\Reporting\FigureStates;
use App\Domain\Reporting\Files\JsonShape;
use App\Models\Company;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * A quantity the engine calls an estimate leaves the building as one.
 *
 * A file is read months later by somebody who did not ask for it. While the invoice lines are being
 * read again a quantity may hold the cost of a sale beside the sale, and the file printed it as a bare
 * number.
 */
final class FileOfEstimatesTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->second->update(['currency_code' => 'KWD']);
        $this->reader = $this->userWithEverything([$this->first->id, $this->second->id]);

        // One sale in the first company and three in the second, a unit each.
        $this->document($this->first, '2026-11-10', '100.000');

        foreach (['11', '12', '13'] as $day) {
            $this->document($this->second, '2026-11-'.$day, '40.000');
        }

        $this->forgetTheKindOf(1);

        Storage::fake((string) config('premier.exports.disk'));
    }

    #[Test]
    public function a_custom_report_says_the_state_of_each_quantity_on_the_screen_and_in_its_file(): void
    {
        $id = $this->report();
        $answer = $this->actingAs($this->reader)->getJson($this->acrossCompanies("/api/v1/legal/custom-reports/{$id}/run"))->assertOk();

        self::assertSame(['First Company', 'Second Company'], array_column($answer->json('data.rows'), 0));
        self::assertSame(['ok', 'estimated'], array_map(static fn (array $row): string => $row[1]['state'], $answer->json('data.figures')));
        self::assertSame('3', $answer->json('data.figures.1.1.value'), 'counted as it always was, and divided by nothing');
        self::assertStringContainsString('1 of the 3 invoice lines', $answer->json('data.figures.1.1.basis'));
        self::assertSame('3 (estimate)', $answer->json('data.rows.1.1'), 'a client that reads only the text is told as well');
        self::assertStringContainsString('is an estimate for this period', $answer->json('meta.notes.0'));

        $file = $this->fileOf($id);

        self::assertStringContainsString('Invoiced quantity (net of returns): measured or estimate', $file);
        self::assertMatchesRegularExpression('/First Company"?,1,Measured/', $file);
        self::assertMatchesRegularExpression('/Second Company"?,3,Estimate/', $file, 'the number stays a number, with its state beside it');
        self::assertStringContainsString('is an estimate for this period and not a measured figure. 1 of the 4 invoice lines', $file);
    }

    #[Test]
    public function a_file_in_which_everything_was_measured_has_the_columns_it_always_had(): void
    {
        DB::table('invoice_items')->update(['display_type' => 'product']);
        $file = $this->fileOf($this->report());

        self::assertMatchesRegularExpression('/Second Company"?,3\R/', $file);
        self::assertStringNotContainsString('measured or estimate', $file);
        self::assertStringNotContainsString('Measured', $file);
    }

    #[Test]
    public function a_withheld_quantity_says_why_in_the_language_of_the_file(): void
    {
        $this->forgetTheKindOf(3);
        $file = $this->fileOf($this->report(), 'ar');

        self::assertStringContainsString('وينطبق ذلك على كل السطور الـ', $file);
        self::assertStringNotContainsString('That is so of', $file);
        self::assertStringContainsString('لا رقم للمجموع', $file, 'and above the rows, that the whole has no figure either');
    }

    /** A program has no eye to notice a word with, so what is an estimate and what is missing are fields. */
    #[Test]
    public function a_program_is_told_which_figures_are_estimates_and_which_are_missing(): void
    {
        $id = $this->report('json');
        $read = json_decode($this->fileOf($id), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(['company' => 'First Company', 'invoiced_qty' => '1', 'invoiced_qty_state' => 'measured', 'invoiced_qty_note' => null], $read['rows'][0]);
        self::assertSame(['Second Company', '3', 'estimated'], array_slice(array_values($read['rows'][1]), 0, 3));
        self::assertStringContainsString('1 of the 3 invoice lines', $read['rows'][1]['invoiced_qty_note']);
        self::assertStringContainsString('is an estimate for this period', implode(' ', $read['about']));
        self::assertSame('draft', $read['class']);
        self::assertSame([], JsonShape::problems($this->getJson("/api/v1/legal/custom-reports/{$id}/schema/json")->assertOk()->json(), $read));

        // Nobody knows what any of the three lines is, so there is no number, and no nought either.
        $this->forgetTheKindOf(3);
        self::assertSame($id, $this->report('xml'));
        $written = new DOMDocument;
        $written->loadXML($file = $this->fileOf($id));

        self::assertStringContainsString('<invoiced_qty xsi:nil="true"/>', $file);
        self::assertStringContainsString('<invoiced_qty_state>unavailable</invoiced_qty_state>', $file);
        self::assertMatchesRegularExpression('/<invoiced_qty_note>[^<]*That is so of all 3 of them/', $file);
        self::assertTrue($written->schemaValidateSource((string) $this->get("/api/v1/legal/custom-reports/{$id}/schema/xml")->assertOk()->getContent()));
    }

    /** Both come back without a row, and only one of them means that nothing was sold. */
    #[Test]
    public function a_report_nobody_could_answer_does_not_read_as_one_with_nothing_in_it(): void
    {
        $view = app(AdHocView::class);
        $quiet = DateRange::of(CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'), 'custom');
        $asked = AnalyticsQuery::fromArray(['metrics' => ['invoiced_qty'], 'dimensions' => ['company']], $this->reader, $quiet);
        $noCompany = MetricContext::from(app(CompanyContext::class)->resolve(null, []), $quiet, 'KWD');

        self::assertSame([], $view->firstRows($asked, $noCompany, 'en', 200)['rows']);
        self::assertNotNull($view->firstRows($asked, $noCompany, 'en', 200)['unanswered']);
        self::assertStringContainsString('does not mean that nothing was recorded', $view->records($asked, $noCompany, 'fixture')['notes'][0]);

        $both = MetricContext::from(app(CompanyContext::class)->resolve($this->reader, [$this->first->id, $this->second->id]), $quiet, 'KWD');

        self::assertSame([], $view->firstRows($asked, $both, 'en', 200)['rows']);
        self::assertNull($view->firstRows($asked, $both, 'en', 200)['unanswered']);
    }

    #[Test]
    public function an_estimate_further_on_than_the_columns_were_decided_from_still_says_what_it_is(): void
    {
        $sure = Metric::ok(BigDecimal::of('5'));
        $doubtful = CommercialBasis::decide(Metric::ok(BigDecimal::of('9')), [CommercialBasis::UNCLASSIFIED => 1, CommercialBasis::CLASSIFIED => 2]);
        $page = new QueryResult([$this->row($sure)], ['invoiced_qty' => $sure], ['invoiced_qty'], 1);

        self::assertSame(['9 (estimate)'], FigureStates::of($page, false, false)->cells('invoiced_qty', $doubtful));

        // A total nobody could work out says nothing about the rows to come, so the column is there.
        $unknown = new QueryResult([$this->row($sure)], ['invoiced_qty' => Metric::unavailable('data_not_available')], ['invoiced_qty'], 700);
        self::assertTrue(FigureStates::of($unknown, true, false)->told('invoiced_qty'));
        self::assertFalse(FigureStates::of($page, true, false)->told('invoiced_qty'));
    }

    #[Test]
    public function two_periods_side_by_side_say_which_of_them_is_the_estimate(): void
    {
        $sure = Metric::ok(BigDecimal::of('5'));
        $doubtful = CommercialBasis::decide(Metric::ok(BigDecimal::of('9')), [CommercialBasis::UNCLASSIFIED => 1, CommercialBasis::CLASSIFIED => 2]);
        $moved = Delta::between($sure, $doubtful);
        $states = FigureStates::ofPairs([['metrics' => ['invoiced_qty' => $moved->jsonSerialize()]]], ['invoiced_qty' => $moved], ['invoiced_qty'], false);

        self::assertSame(['5', 'Measured'], $states->cells('invoiced_qty', $moved->current));
        self::assertSame(['9', 'Estimate'], $states->cells('invoiced_qty', $moved->comparison));
        self::assertSame(['-4', '-44.44', 'Estimate'], $states->cells('invoiced_qty', $moved->absolute, $moved->percent));
        self::assertStringContainsString('for the period it is compared with', $states->notes()[0]);
        self::assertStringContainsString('A change worked out from an estimate', $states->notes()[1]);
    }

    /** What an Odoo that was not asked for the kind of its lines leaves behind. */
    private function forgetTheKindOf(int $lines): void
    {
        $ids = DB::table('invoice_items')->where('company_id', $this->second->id)->orderBy('id')->limit($lines)->pluck('id');
        DB::table('invoice_items')->whereIn('id', $ids)->update(['display_type' => null]);
    }

    private function report(string $format = 'csv'): int
    {
        return (int) $this->actingAs($this->reader)->postJson('/api/v1/legal/custom-reports', [
            'name' => 'Units invoiced', 'figures' => ['invoiced_qty'], 'grouping' => ['company'],
            'range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-30', 'format' => $format,
        ])->assertCreated()->json('data.id');
    }

    private function fileOf(int $report, string $locale = 'en'): string
    {
        $made = $this->actingAs($this->reader)->withHeader('X-Locale', $locale)
            ->postJson($this->acrossCompanies("/api/v1/legal/custom-reports/{$report}/export"))->assertCreated();

        return $this->get($made->json('data.download_url'))->assertOk()->streamedContent();
    }

    private function row(Metric $quantity): ResultRow
    {
        return new ResultRow([], [], null, ['invoiced_qty' => $quantity]);
    }
}
