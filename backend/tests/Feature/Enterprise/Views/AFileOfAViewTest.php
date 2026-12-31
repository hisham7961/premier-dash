<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Blocks\Trust;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Files\ViewTables;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Money\Money;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Strategy\Said;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AWrittenView;
use Tests\Support\EnterpriseWorld;
use Tests\Support\InventedBlocks;
use Tests\TestCase;
use ZipArchive;

/** A page taken away as a file, by hand and by plan: the same figures, what is missing named, and the right to it asked again. */
final class AFileOfAViewTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        Storage::fake('local');
        $this->openTheEnterprise([P::REPORTS_EXPORT, P::REPORTS_VIEW, P::ENTERPRISE_VIEW_COMMERCE]);
        AWrittenView::named('orders', static fn (Ask $ask): Answer => Building::for($ask)
            ->add(self::title('at_a_glance'), static fn (): Figures => new Figures('figures', self::title('at_a_glance'), [
                new Tile('sales', self::title('name'), Metric::ok(Money::of('1250.500', 'KWD')), Metric::unavailable('not_synced')),
            ]))
            ->add(self::title('table'), static fn (): Table => new Table('rows', self::title('table'), [new Column('who', self::title('name')), new Column('sum', self::title('seen'), Column::FIGURE)], [
                ['key' => '1', 'cells' => ['who' => '=HYPERLINK("https://elsewhere.example")', 'sum' => Metric::ok(Money::of('-12.250', 'KWD'))], 'link' => null, 'tone' => null],
                ['key' => '2', 'cells' => ['who' => '@SUM(A1:A9)', 'sum' => Metric::unavailable('not_synced')], 'link' => null, 'tone' => null],
            ], all: 3, sums: ['sum' => Metric::ok(Money::of('-12.250', 'KWD'))]))
            ->add(self::title('rests_on'), static fn (): Figures => new Figures('profit', self::title('rests_on'), [new Tile('profit', self::title('stands'), Metric::ok(Money::of('77.007', 'KWD')))]), P::FINANCE_VIEW_PROFIT)
            ->answer([new Covered(1, 'connect', null, Said::of('enterprise_ground.as_told', ['name' => 'An invented shop']), Covered::PARTIAL, seenAt: now()->toImmutable(), why: self::title('why.old'))], [self::title('nothing_connected')], self::title('method', ['hours' => 26])), ['filters' => [Filter::SEARCH]]);
    }

    #[Test]
    public function a_file_says_what_the_page_says_and_what_is_missing(): void
    {
        $this->turnTheEnterprise(false, $this->ownBooks);
        $csv = $this->contents($this->take(['companies' => $this->ours->id.','.$this->ownBooks->id, 'search' => 'abaya', 'against' => 'previous', 'range' => 'last_7_days'])->assertCreated());

        foreach ([
            $this->ours->displayName('en'), 'Not in this file: '.$this->ownBooks->displayName('en'), 'Some of what this rests on is missing.', 'An invented shop: some of it is missing.', 'Not known: Nothing is connected',
            'Shown only with a further permission: How far each can be relied on', 'Narrowed by search: abaya', 'Compared with', 'Amounts exclude tax', '1,250.500', 'Not known', '(KWD)', '-12.250', 'Only the first 2 rows', 'There are 3.',
        ] as $told) {
            $this->assertStringContainsString($told, $csv);
        }

        $this->assertStringNotContainsString('77.007', $csv, 'what its maker may not see is not in it');
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM", $csv);
        $this->assertDoesNotMatchRegularExpression('/(?:^|,|"|\n)[=@]/', $csv);
        $this->assertStringContainsString('المبالغ من دون الضريبة', $this->contents($this->take(['locale' => 'ar'])->assertCreated()));
    }

    #[Test]
    public function a_source_that_stands_in_a_table_of_the_file_is_not_told_of_above_it_as_well(): void
    {
        $of = static fn (string $name): Covered => new Covered(1, 'connect', null, Said::of('enterprise_ground.as_told', ['name' => $name]), Covered::PARTIAL, why: self::title('why.old'));
        AWrittenView::named('sources', static fn (Ask $ask): Answer => Building::for($ask)
            ->add(self::title('rests_on'), static fn (): Trust => new Trust('trust', self::title('rests_on'), [$of('A shop in the table')]))
            ->answer([$of('A shop in the table'), $of('A shop of nobody')]), ['permissions' => [P::ENTERPRISE_VIEW_COMMERCE]]);
        $csv = $this->contents($this->take(view: 'tower.sources')->assertCreated());

        $this->assertStringContainsString('A shop of nobody: some of it is missing.', $csv);
        $this->assertStringNotContainsString('A shop in the table: some of it is missing.', $csv);
        $this->assertMatchesRegularExpression('/A shop in the table"?,"?some of it is missing/', $csv);
    }

    #[Test]
    public function a_workbook_has_each_part_on_a_sheet_and_no_formula(): void
    {
        $made = $this->take(['format' => 'xlsx'])->assertCreated();
        $zip = new ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'ground');
        file_put_contents($path, $this->contents($made));
        $zip->open($path);
        $names = array_map(static fn (int $nth): string => (string) $zip->getNameIndex($nth), range(0, $zip->numFiles - 1));
        $sheets = array_filter($names, static fn (string $name): bool => str_starts_with($name, 'xl/worksheets/sheet'));
        $this->assertGreaterThanOrEqual(2, count($sheets));

        foreach ($sheets as $sheet) {
            $this->assertStringNotContainsString('<f>', (string) $zip->getFromName($sheet));
        }

        $zip->close();
        unlink($path);
    }

    #[Test]
    public function the_right_to_a_file_is_asked_when_it_is_made_and_when_it_is_taken(): void
    {
        $file = $this->take()->assertCreated()->json('data');
        $address = parse_url($file['download_url'], PHP_URL_PATH);
        $this->actingAs($this->insider)->get($address)->assertOk();
        $this->actingAs($this->ofOne)->get($address)->assertNotFound();

        // It is off for the company, and on again.
        $this->turnTheEnterprise(false, $this->ours);
        $this->assertNotSame(200, $this->actingAs($this->insider)->get($address)->status());
        $this->turnTheEnterprise(true, $this->ours);
        $this->actingAs($this->insider)->get($address)->assertOk();

        $this->insider = $this->without($this->insider, P::ENTERPRISE_VIEW);
        $this->assertNotSame(200, $this->actingAs($this->insider)->get($address)->status());

        // A right that opened one part of it counts like that of the page.
        $all = $this->take(as: $this->owner)->assertCreated()->json('data');
        $this->assertContains(P::FINANCE_VIEW_PROFIT, ReportExport::query()->findOrFail($all['id'])->filters['relies_on']);

        $this->ofOne = $this->without($this->ofOne, P::REPORTS_EXPORT);
        $this->take(as: $this->ofOne)->assertForbidden();
        AWrittenView::named('kept_here', static fn (): Answer => new Answer([]), ['isExported' => false]);
        $this->take(as: $this->owner, view: 'tower.kept_here')->assertStatus(422);
        $this->take(['colour' => 'blue'], $this->owner)->assertStatus(422);
        $this->take(['companies' => $this->theirs->id], $this->half)->assertNotFound();
    }

    #[Test]
    public function every_block_and_state_goes_into_a_file_in_both_languages(): void
    {
        foreach (InventedBlocks::all() as $name => $told) {
            foreach (['en', 'ar'] as $locale) {
                $tables = (new ViewTables($locale))->of($told->answer->blocks);
                in_array($name, ['leads', 'state_empty', 'state_withheld', 'state_unavailable'], true) ? $this->assertSame([], $tables, $name) : $this->assertNotSame([], $tables, $name);

                foreach ($tables as $table) {
                    $this->assertNotSame([], $table->columns, $name);

                    foreach ([$table->title, ...$table->headings(), ...$table->notes, ...array_merge(...iterator_to_array($table->lines(), false))] as $cell) {
                        $this->assertDoesNotMatchRegularExpression('/\b(?:enterprise|strategy)_[a-z]+\.|:[a-z]+\b/', (string) $cell, $name.' '.$locale);
                    }
                }
            }
        }
    }

    #[Test]
    public function a_file_keeps_the_units_and_the_words_that_stand_on_the_page(): void
    {
        $of = static fn (string $kind): BundledTable => (new ViewTables('en'))->of(InventedBlocks::all()[$kind]->answer->blocks)[0];

        $this->assertSame(['Expected at least (KWD)', 'Expected at most (KWD)'], array_slice($of('course')->headings(), -2));
        $this->assertSame(['Months after the beginning: 0', 'Months after the beginning: 1'], array_slice($of('cohorts')->headings(), 2, 2));
        $this->assertSame('Planned', $of('paths')->headings()[4]);
        $this->assertSame(['As planned', 'Not planned'], array_values(array_unique(array_column(array_map(array_values(...), iterator_to_array($of('paths')->lines(), false)), 4))));
        $this->assertContains('2026-12-20', array_merge(...array_map(array_values(...), iterator_to_array($of('timeline')->lines(), false))));
    }

    #[Test]
    public function a_view_is_planned_and_judged_again_each_time(): void
    {
        $plan = ['name' => 'Every morning', 'format' => 'csv', 'cadence' => 'daily', 'hour' => 0, 'report' => 'enterprise_view', 'view' => 'tower.orders', 'companies' => [$this->ours->id], 'question' => ['range' => 'yesterday', 'search' => 'abaya']];
        $post = fn (array $with = []): TestResponse => $this->actingAs($this->insider)->postJson('/api/v1/reports/schedules', $with + $plan);
        $post(['view' => 'tower.nothing'])->assertNotFound();
        $post(['companies' => [$this->theirs->id]])->assertNotFound();
        $post(['companies' => []])->assertStatus(422);
        $post(['question' => ['colour' => 'blue']])->assertStatus(422);
        $id = $post()->assertCreated()->assertJsonPath('data.definition.view', 'tower.orders')->assertJsonPath('data.definition.companies', [$this->ours->id])->json('data.id');
        $deliver = function () use ($id): ReportSchedule {
            ReportSchedule::query()->whereKey($id)->update(['last_slot' => null]);
            $this->artisan('premier:deliver-scheduled-reports', ['--id' => $id])->assertSuccessful();

            return ReportSchedule::query()->findOrFail($id);
        };

        $row = $deliver();
        $this->assertSame(['delivered', null], [$row->last_status, $row->last_reason]);
        $made = ReportExport::query()->findOrFail($row->last_export_id);
        $this->assertSame([now('Asia/Kuwait')->subDay()->toDateString(), [$this->ours->id]], [$made->filters['from'], $made->legalEntityIds()]);
        $this->assertStringContainsString('Narrowed by search: abaya', (string) $this->actingAs($this->insider)->get('/api/v1/exports/download/'.$made->download_token)->streamedContent());

        $this->turnTheEnterprise(false, $this->ours);
        $this->assertSame(['skipped', 'The connectivity center is no longer open to this account for a company of this report.'], [($row = $deliver())->last_status, $row->last_reason]);
        $this->turnTheEnterprise(true, $this->ours);
        $this->insider = $this->without($this->insider, P::ENTERPRISE_VIEW);
        $this->assertSame('skipped', $deliver()->last_status);
        $this->assertSame(1, ReportExport::query()->count());
    }

    /** @param  array<string, mixed>  $with */
    private function take(array $with = [], ?User $as = null, string $view = 'tower.orders'): TestResponse
    {
        $asked = $with + ['companies' => $this->ours->id, 'format' => 'csv', 'locale' => 'en'];

        return $this->actingAs($as ?? $this->insider)->postJson('/api/v1/enterprise/views/'.$view.'/file?companies='.$asked['companies'], array_diff_key($asked, ['companies' => 1]));
    }

    private function contents(TestResponse $made): string
    {
        $answer = $this->actingAs($this->insider)->get(parse_url($made->json('data.download_url'), PHP_URL_PATH))->assertOk();

        return (string) $answer->streamedContent();
    }

    private function without(User $person, string $permission): User
    {
        $person->permissionOverrides()->syncWithoutDetaching([Permission::query()->where('key', $permission)->value('id') => ['granted' => false]]);

        return $person->fresh(['companies', 'permissionOverrides']);
    }

    /** @param  array<string, string|int>  $with */
    private static function title(string $what, array $with = []): Said
    {
        return Said::of('enterprise_ground.sources_today.'.$what, $with);
    }
}
