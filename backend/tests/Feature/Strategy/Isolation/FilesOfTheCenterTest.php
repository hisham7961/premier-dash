<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Isolation;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Strategy\Board\ResearchReport;
use App\Domain\Strategy\Group\PortfolioFile;
use App\Domain\Strategy\Office\BriefFile;
use App\Domain\Support\ArtifactClass;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsTheCenter;
use Tests\TestCase;

/**
 * A file the center wrote is handed out for as long as its reader may open the page it was written from.
 */
final class FilesOfTheCenterTest extends TestCase
{
    use FillsTheCenter;
    use RefreshDatabase;

    /** Every address of the center that writes a file, and what the row of its file is known by. */
    private const WRITTEN_AT = [
        'companies/{entity}/opportunities/papers/{paper}/versions/{version}/export' => ReportPackages::FEASIBILITY,
        'companies/{entity}/office/briefs/{brief}/report' => BriefFile::VIEW,
        'companies/{entity}/research-report' => ResearchReport::VIEW,
        'group/export' => PortfolioFile::VIEW,
    ];

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake(ReportExport::disk());
        $this->openTheStrategy();
        $this->reader = $this->userWith(array_keys(Permissions::catalogue()), [$this->books['gulf']->id, $this->books['riyadh']->id]);
        $this->signIn($this->reader);
    }

    #[Test]
    public function every_address_of_the_center_that_writes_a_file_is_known_here(): void
    {
        $writes = [];

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/strategy/') && in_array('POST', $route->methods(), true)
                && array_filter($route->gatherMiddleware(), static fn (mixed $one): bool => is_string($one) && str_contains($one, Permissions::STRATEGY_EXPORT)) !== []) {
                $writes[] = substr($route->uri(), strlen('api/v1/strategy/'));
            }
        }

        $this->assertEqualsCanonicalizing(array_keys(self::WRITTEN_AT), $writes);
    }

    /** @return iterable<string, array{0: string}> */
    public static function files(): iterable
    {
        foreach (self::WRITTEN_AT as $uri => $known) {
            yield $uri => [$known];
        }
    }

    #[Test]
    #[DataProvider('files')]
    public function a_file_is_handed_out_only_while_its_reader_holds_the_whole_company_and_the_center_is_open_for_it(string $known): void
    {
        $address = '/api/v1/exports/download/'.$this->written($known)->download_token;
        $this->ask('GET', $address)->assertOk();
        $right = DB::table('permissions')->where('key', Permissions::STRATEGY_VIEW)->value('id');

        $given = [];

        foreach ([
            'one set of books' => fn () => $this->reader->companies()->detach($this->books['riyadh']->id),
            'the right to the center' => fn () => $this->reader->permissionOverrides()->detach($right),
            'the center for this company' => fn () => $this->turnFor($this->twoBooks, false),
            'the center' => fn () => $this->turnTheCenter(false),
        ] as $what => $taken) {
            DB::beginTransaction();
            $taken();
            $given[$what] = $this->ask('GET', $address)->getStatusCode();
            DB::rollBack();
        }

        $this->assertSame(array_fill_keys(array_keys($given), 403), $given);
    }

    private function written(string $known): ReportExport
    {
        $filters = ['legal_entity_id' => (int) $this->twoBooks->id];
        $build = static fn (): array => ['title' => 'Invented', 'columns' => ['a'], 'types' => ['text'], 'headers' => ['A'], 'rows' => (static fn (): \Generator => yield ['Invented'])(), 'class' => ArtifactClass::DRAFT];
        $runner = app(ReportRunner::class);
        $meta = ['locale' => 'en', 'period' => '2027', 'generated' => '2027-06-15 09:00', 'synced' => null];

        return $this->readingAs($this->reader, fn (): ReportExport => match ($known) {
            ReportPackages::FEASIBILITY => $runner->runPackage($this->reader, $known, 'csv', $filters, $meta, $build),
            BriefFile::VIEW, ResearchReport::VIEW => $runner->runView($this->reader, 'csv', ['view' => $known, 'relies_on' => []] + $filters, $meta, $build),
            PortfolioFile::VIEW => $runner->runView($this->reader, 'csv', [
                'view' => $known, 'companies' => CompanyAuthority::companiesBehind((int) $this->twoBooks->id), 'legal_entity_ids' => [(int) $this->twoBooks->id],
                'opened_by' => PortfolioFile::openedBy($this->reader, $this->twoBooks->newCollection([$this->twoBooks]), []),
            ], $meta, $build),
        });
    }
}
