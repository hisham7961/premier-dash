<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Models\SavedAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One table, two kinds of row, two route groups, two permissions — and the same answer either
 * way round.
 *
 * `saved_analyses` holds both a Data Explorer question (`kind = analysis`, behind
 * `dashboard.view`) and a Reports Centre setup (`kind = report`, behind `reports.view`).
 * `SavedReportController` pins the kind on every record route and has since it was written;
 * `SavedAnalysisController` pinned it nowhere, and took the kind of its LIST from the request.
 *
 * So the asymmetry was total in one direction: a holder of `dashboard.view` was answered 404
 * for any individual saved report at `/reports/saved/{id}` and was answered every shared saved
 * report at once — name, description, author and the whole stored definition — by
 * `GET /saved-analyses?kind=report`. An author's description is free business text, and a
 * stored definition carries filter values naming partners and products.
 *
 * The cases below are written as a matrix so neither direction can be fixed without the other.
 */
final class SavedRowKindSymmetryTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
    }

    private function row(string $kind, User $author): SavedAnalysis
    {
        return SavedAnalysis::query()->create([
            'user_id' => $author->id,
            'kind' => $kind,
            'name' => 'Q3 margin review '.uniqid(),
            // Free business text, which is why the list is a disclosure and not a schema dump.
            'description' => 'Q3 margin review for the clinics',
            'definition' => $kind === SavedAnalysis::KIND_REPORT
                ? ['report' => 'sales_by_customer', 'range' => 'last_30_days']
                : ['metrics' => ['revenue'], 'dimensions' => ['product'], 'range' => 'last_30_days'],
            'definition_version' => 1,
            'shared' => true,
        ]);
    }

    private function analysisReader(): User
    {
        return $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->companyId]);
    }

    private function reportReader(): User
    {
        return $this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS],
            [$this->companyId],
        );
    }

    /**
     * Each record route of each group, as a path template.
     *
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function routes(): iterable
    {
        foreach (['/api/v1/saved-analyses/%d', '/api/v1/reports/saved/%d'] as $group) {
            foreach ([['GET', ''], ['GET', '/run'], ['PUT', ''], ['DELETE', '']] as [$method, $suffix]) {
                yield $group.$suffix.' '.$method => [$method, $group.$suffix];
            }
        }
    }

    /**
     * A row of one kind addressed through the other group's routes must 404, both ways.
     *
     * The analysis-through-reports direction passed before this test existed; the
     * report-through-analyses direction answered 200 on `show`.
     */
    #[Test]
    #[DataProvider('routes')]
    public function a_row_addressed_through_the_other_groups_route_is_not_found(string $method, string $template): void
    {
        $analyses = str_contains($template, 'saved-analyses');

        // The row is of the kind the OTHER group owns, and the reader holds the permission
        // this group sits behind — so a 404 can only be about the kind.
        $row = $this->row(
            $analyses ? SavedAnalysis::KIND_REPORT : SavedAnalysis::KIND_ANALYSIS,
            $this->userWithEverything([$this->companyId]),
        );

        $reader = $analyses ? $this->analysisReader() : $this->reportReader();

        // A body each group's FormRequest accepts, so the refusal comes from the kind guard
        // in the controller and not from the validator — a 422 would hide the question being
        // asked here behind a different, correct answer.
        $body = $method === 'PUT'
            ? ($analyses
                ? ['name' => 'Renamed', 'definition' => ['metrics' => ['revenue'], 'range' => 'last_30_days']]
                : ['name' => 'Renamed', 'report' => 'sales_by_customer', 'range' => 'last_30_days'])
            : [];

        $this->actingAs($reader)
            ->json($method, sprintf($template, $row->id), $body)
            ->assertNotFound();
    }

    /** The control: the same route, with a row of its own kind, is not refused. */
    #[Test]
    public function the_matching_kind_is_still_reachable_through_its_own_group(): void
    {
        $owner = $this->userWithEverything([$this->companyId]);

        $analysis = $this->row(SavedAnalysis::KIND_ANALYSIS, $owner);
        $report = $this->row(SavedAnalysis::KIND_REPORT, $owner);

        $this->actingAs($this->analysisReader())
            ->getJson('/api/v1/saved-analyses/'.$analysis->id)
            ->assertOk()
            ->assertJsonPath('data.kind', SavedAnalysis::KIND_ANALYSIS);

        $this->actingAs($this->reportReader())
            ->getJson('/api/v1/reports/saved/'.$report->id)
            ->assertOk()
            ->assertJsonPath('data.kind', SavedAnalysis::KIND_REPORT);
    }

    /**
     * The bulk disclosure, which is the part the reviewer missed and the refuter raised: the
     * list took its kind from the caller, so one request returned every shared report.
     */
    #[Test]
    public function the_analysis_list_cannot_be_asked_for_the_other_kind(): void
    {
        $owner = $this->userWithEverything([$this->companyId]);

        $this->row(SavedAnalysis::KIND_REPORT, $owner);
        $this->row(SavedAnalysis::KIND_REPORT, $owner);
        $mine = $this->row(SavedAnalysis::KIND_ANALYSIS, $owner);

        $listed = $this->actingAs($this->analysisReader())
            ->getJson('/api/v1/saved-analyses?kind=report')
            ->assertOk();

        self::assertSame(
            [$mine->id],
            array_column((array) $listed->json('data'), 'id'),
            'asking the analyses list for reports returned reports',
        );
        self::assertSame(SavedAnalysis::KIND_ANALYSIS, $listed->json('meta.kind'));
    }

    #[Test]
    public function the_analyses_page_does_not_write_a_row_of_the_other_kind(): void
    {
        $this->actingAs($this->analysisReader())->postJson('/api/v1/saved-analyses', [
            'name' => 'Kept as a report', 'kind' => SavedAnalysis::KIND_REPORT,
            'definition' => ['metrics' => ['revenue'], 'range' => 'last_30_days'],
        ])->assertUnprocessable()->assertJsonValidationErrors('kind');

        self::assertSame(0, SavedAnalysis::query()->count());
    }

    /** And nothing a holder of dashboard.view asks returns a report row's description. */
    #[Test]
    public function no_analyses_route_discloses_a_saved_reports_description(): void
    {
        $report = $this->row(SavedAnalysis::KIND_REPORT, $this->userWithEverything([$this->companyId]));

        $reader = $this->analysisReader();

        foreach ([
            '/api/v1/saved-analyses',
            '/api/v1/saved-analyses?kind=report',
            '/api/v1/saved-analyses/'.$report->id,
        ] as $url) {
            $body = (string) $this->actingAs($reader)->getJson($url)->getContent();

            self::assertStringNotContainsString((string) $report->description, $body, "disclosed through {$url}");
            self::assertStringNotContainsString('sales_by_customer', $body, "disclosed through {$url}");
        }
    }
}
