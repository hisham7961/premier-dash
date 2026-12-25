<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Costs\CostFile;
use App\Models\AiSpend;
use App\Models\Company;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** The month of the page of costs as a file: its figures, its words, and who takes it away. */
final class TheCostsOfAMonthAsAFileTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    private const RIGHTS = [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED, P::WORKFORCE_VIEW_COSTS, P::REPORTS_EXPORT];

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-20 09:00:00');
        $this->openTheBooksOfCost();
        $this->clerk = $this->userWith([P::STRATEGY_VIEW, ...self::RIGHTS], array_map(static fn (Company $one): int => (int) $one->id, array_values($this->books)));
    }

    #[Test]
    public function the_file_says_what_was_charged_estimated_and_held_apart_and_what_has_no_price_is_not_known(): void
    {
        $this->budget($this->oursOffice, '50');
        $layla = $this->employ($this->oursOffice);
        $this->paid($this->employeeFor($this->oursOffice, $layla), '0.300000');
        $this->held($this->employeeFor($this->oursOffice, $layla), 500_000);
        $strange = $this->paid($this->employeeFor($this->oursOffice, $layla), '0.200000');
        AiSpend::query()->whereKey($strange->id)->update(['cost_known' => false, 'actual_cost' => null, 'estimated_cost' => 0]);

        $rows = $this->rowsOf($this->oursOffice, ['format' => 'csv', 'by' => 'deployment']);
        self::assertSame(['0.300000', '0.000000', '0.500000', '0.800000', 'USD'], array_slice($rows[1], 2, 5));
        self::assertStringContainsString($layla->employee->name_en, $rows[2][1]);
        self::assertSame($rows[1][5], $rows[2][5]);
        self::assertStringContainsString('is not known', $rows[1][10]);
        self::assertEquals(['by' => 'deployment', 'from' => '2027-03-01', 'to' => '2027-03-31'], array_intersect_key(ReportExport::query()->latest('id')->firstOrFail()->filters, ['by' => 1, 'from' => 1, 'to' => 1]));

        $this->clerk->update(['locale' => 'ar']);
        $arabic = $this->rowsOf($this->oursOffice, ['format' => 'csv', 'by' => 'deployment']);
        self::assertSame('محاسَب عليه', $arabic[0][2]);
        self::assertStringContainsString('غير معروف', $arabic[1][10]);
        self::assertDoesNotMatchRegularExpression('/[a-z]{3}/', implode(' ', $arabic[0]));

        self::assertSame('completed', $this->actingAs($this->clerk)->postJson($this->costs($this->oursOffice), ['format' => 'xlsx', 'by' => 'model'])->assertCreated()->json('data.status'));
        $this->postJson($this->costs($this->oursOffice), ['format' => 'csv', 'by' => 'nothing'])->assertUnprocessable();
        $this->postJson($this->costs($this->oursOffice), ['format' => 'csv', 'month' => 'March'])->assertUnprocessable();
    }

    #[Test]
    public function the_file_of_a_group_says_what_each_company_bears_and_goes_to_whoever_holds_every_company(): void
    {
        $this->budget($this->groupOffice, '50');
        $this->paid($this->employeeFor($this->groupOffice, $this->employ($this->groupOffice)), '9');
        $rows = $this->rowsOf($this->groupOffice, ['format' => 'csv']);
        $bears = array_values(array_filter($rows, static fn (array $row): bool => $row[0] === 'What each company bears'));
        self::assertEqualsWithDelta(9.0, array_sum(array_map(static fn (array $row): float => (float) $row[5], $bears)), 0.000001);
        self::assertSame($this->groupOffice->companyIds(), ReportExport::query()->sole()->legalEntityIds());

        $file = ReportExport::query()->sole();
        $half = $this->userWith([P::STRATEGY_VIEW, ...self::RIGHTS], [$this->books['ours']->id]);
        $this->actingAs($half)->postJson($this->costs($this->groupOffice), ['format' => 'csv'])->assertNotFound();
        $this->get('/api/v1/exports/download/'.$file->download_token)->assertNotFound();
    }

    #[Test]
    public function a_file_of_a_group_is_handed_out_while_its_reader_holds_every_right_the_office_asks(): void
    {
        $this->budget($this->groupOffice, '50');
        $this->paid($this->employeeFor($this->groupOffice, $this->employ($this->groupOffice)), '9');
        $address = $this->actingAs($this->clerk)->postJson($this->costs($this->groupOffice), ['format' => 'csv'])->assertCreated()->json('data.download_url');

        foreach ([P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED, P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS] as $right) {
            $id = Permission::query()->where('key', $right)->value('id');
            $this->clerk->permissionOverrides()->detach($id);
            $this->actingAs($this->clerk->fresh(['companies', 'permissionOverrides']))->get($address)->assertForbidden();
            $this->clerk->permissionOverrides()->attach($id, ['granted' => true]);
        }

        $this->actingAs($this->clerk->fresh(['companies', 'permissionOverrides']))->get($address)->assertOk();
    }

    #[Test]
    public function it_takes_both_rights_and_is_offered_to_whoever_holds_them_and_stands_on_the_trail(): void
    {
        $this->actingAs($this->clerk);
        self::assertContains('file', $this->getJson($this->costs($this->oursOffice, ''))->assertOk()->json('data.may'));
        $token = $this->postJson($this->costs($this->oursOffice), ['format' => 'csv'])->assertCreated()->json('data.download_url');
        $this->get($token)->assertOk();
        self::assertSame(CostFile::VIEW, ReportExport::query()->sole()->filters['view']);
        self::assertTrue(DB::table('audit_logs')->where('action', 'like', 'report%')->orWhere('action', 'like', 'export%')->exists());

        $this->clerk->permissionOverrides()->detach(Permission::query()->where('key', P::REPORTS_EXPORT)->pluck('id'));
        $this->actingAs($this->clerk->fresh(['companies', 'permissionOverrides']));
        self::assertNotContains('file', $this->getJson($this->costs($this->oursOffice, ''))->assertOk()->json('data.may'));
        $this->postJson($this->costs($this->oursOffice), ['format' => 'csv'])->assertForbidden();
        $this->get($token)->assertForbidden();
    }

    /** @return list<list<string|null>> the heading and the rows, without the lines above them */
    private function rowsOf(WorkforceOffice $office, array $asked): array
    {
        $made = $this->actingAs($this->clerk)->postJson($this->costs($office), $asked)->assertCreated()->json('data');
        self::assertSame('completed', $made['status']);
        $rows = array_map(str_getcsv(...), array_filter(explode("\n", str_replace("\r", '', $this->get($made['download_url'])->assertOk()->streamedContent()))));

        return array_values(array_filter($rows, static fn (array $row): bool => count($row) === 11));
    }

    private function costs(WorkforceOffice $office, string $rest = '/files'): string
    {
        return '/api/v1/workforce/offices/'.$office->id.'/costs'.$rest;
    }
}
