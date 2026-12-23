<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Support\Figures;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalCase;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * The five registers of the centre as reports of the Reports Center: duties, licences, filings, cases
 * and the rules the duties rest on.
 *
 * Two companies, one in a place whose rules are approved and with one record of each kind, one in a
 * place without any and with nothing on record. Each register is asked for on the screen and as a file,
 * over the addresses every other report has.
 */
final class TheRegistersAsReportsTest extends TestCase
{
    use BuildsAnApprovedRule, LinksALegalEntity, RefreshDatabase, WritesDatedLegalRecords;

    private Company $first;

    private Company $second;

    private Jurisdiction $covered;

    private LegalRuleVersion $rule;

    private LegalEntity $here;

    private LegalEntity $there;

    private LegalObligation $owed;

    private LegalFiling $filing;

    private LegalCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('premier.exports.disk', 'local'));
        $this->travelTo('2026-12-15 09:00:00');
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        [$this->covered, $bare] = array_map(static fn (string $code): Jurisdiction => Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code,
            'name' => 'Place '.$code, 'name_ar' => 'مكان '.$code, 'timezone' => 'Asia/Kuwait',
        ]), ['ZZ', 'QM']);
        $this->rule = $this->approvedRule($this->covered, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent']);
        $this->here = $this->legalEntity($this->first, ['country_code' => 'ZZ', 'jurisdiction_id' => $this->covered->id]);
        $this->there = $this->legalEntity($this->second, ['country_code' => 'QM', 'jurisdiction_id' => $bare->id]);

        $this->owed = $this->duty($this->here, $this->covered, $this->rule, '2026-12-31', ['determined_rule_version_id' => $this->rule->id]);
        $this->registration($this->here, '2026-12-01', ['number' => 'CL-7001']);
        $this->case = $this->matter($this->here, ['action_deadline' => '2026-12-20']);
        $this->filing = $this->filingOf($this->owed);
    }

    /** @return iterable<string, array{string}> */
    public static function registers(): iterable
    {
        foreach ([LegalReports::DUTIES, LegalReports::LICENCES, LegalReports::FILINGS, LegalReports::CASES, LegalReports::RULES] as $register) {
            yield $register => [$register];
        }
    }

    #[Test]
    public function a_duty_is_listed_with_its_day_its_proof_and_the_version_of_its_rule(): void
    {
        [$row] = $this->rowsOf(LegalReports::DUTIES, $this->here);

        self::assertSame(['Place ZZ', '2026-12-31', 'Nothing accepted yet', null], [$row['place'], $row['due'], $row['proof'], $row['proof_on']]);
        self::assertSame(['Version '.$this->rule->version_label, 'لم يُقبل دليل بعد'], [$row['rule'], $row['proof_ar']]);
        self::assertSame('/legal/status/'.$this->owed->id.'?entity='.$this->here->id, $row['source']['page']);
        self::assertNotContains('', [(string) $row['duty'], (string) $row['status'], (string) $row['because'], (string) $row['because_ar']]);
    }

    #[Test]
    public function a_licence_that_has_run_out_is_never_called_in_date(): void
    {
        [$row] = $this->rowsOf(LegalReports::LICENCES, $this->here);

        self::assertSame(['CL-7001', '2026-12-01', 'It has run out', 'انتهت'], [$row['number'], $row['ends'], $row['state'], $row['state_ar']]);
        self::assertSame('Not on file', $row['paper']);
    }

    #[Test]
    public function a_filing_says_whose_books_it_is_from_and_that_nobody_handed_it_in(): void
    {
        [$row] = $this->rowsOf(LegalReports::FILINGS, $this->here);

        self::assertSame(['2026-11-01', '2026-11-30', '2026-12-31'], [$row['from'], $row['to'], $row['due']]);
        self::assertSame([$this->first->displayName(), 'Fixture Tax Authority'], [$row['books'], $row['authority']]);
        self::assertSame([null, null], [$row['handed_in'], $row['submission_reference']]);
        self::assertSame(LegalFiling::describe(LegalFiling::DRAFT)['en'], $row['state']);
        self::assertSame('/legal/filings/'.$this->filing->id.'?entity='.$this->here->id, $row['source']['page']);
    }

    #[Test]
    public function a_case_is_listed_without_what_it_is_called_and_who_the_other_side_is(): void
    {
        [$row] = $this->rowsOf(LegalReports::CASES, $this->here);

        self::assertSame(['Dispute', 'منازعة', '2026-12-20', 'An answer is due'], [$row['case'], $row['case_ar'], $row['next'], $row['next_is']]);
        self::assertStringNotContainsString('Saffron', (string) json_encode($row));

        // Closed, it is no longer one that is open, and the register says that there is none.
        $this->case->forceFill(['stage' => 'settled'])->save();
        self::assertSame([], $this->rowsOf(LegalReports::CASES, $this->here));
    }

    #[Test]
    public function a_rule_is_one_row_with_how_many_open_duties_stand_on_it(): void
    {
        $this->duty($this->here, $this->covered, $this->rule, '2027-01-31', ['determined_rule_version_id' => $this->rule->id]);
        $this->duty($this->here, $this->covered, $this->rule, '2026-09-30', ['determined_rule_version_id' => $this->rule->id, 'lifecycle_state' => LegalObligation::CLOSED, 'closure_reason' => 'Written by a fixture.']);

        $rows = $this->answer(LegalReports::RULES)['rows'];

        self::assertCount(1, $rows);
        self::assertSame(['Place ZZ', $this->rule->version_label, 2], [$rows[0]['place'], $rows[0]['version'], (int) $rows[0]['duties']]);
        self::assertSame($this->rule->effective_from->toDateString(), $rows[0]['from']);
    }

    /** An empty list would say that all is well with a company nobody has recorded anything about. */
    #[Test]
    public function a_company_with_nothing_on_record_is_named_and_so_is_a_place_without_rules(): void
    {
        foreach ([LegalReports::DUTIES, LegalReports::LICENCES, LegalReports::FILINGS, LegalReports::CASES] as $register) {
            $said = array_column(array_filter(
                $this->answer($register)['rows'], fn (array $row): bool => ($row['entity'] ?? null) === $this->there->displayName('en'),
            ), 'note');

            self::assertContains((string) __('legal_registers.nothing.'.$register, locale: 'en'), $said, $register);
            self::assertSame($register === LegalReports::DUTIES, in_array('No approved rules cover Place QM, so what is owed there is not known.', $said, true), $register);
        }
    }

    #[Test]
    #[DataProvider('registers')]
    public function a_reader_of_one_company_is_told_nothing_of_the_other(string $register): void
    {
        $reader = $this->reader([$this->second]);

        self::assertStringNotContainsString($this->here->displayName('en'), (string) json_encode($this->answer($register, $reader)));
        self::assertStringNotContainsString('CL-7001', $this->contentOf($this->fileOf($register, $reader)));

        // The rules are those the duties of their own companies rest on, and there is none.
        if ($register === LegalReports::RULES) {
            self::assertSame([null], array_column($this->answer($register, $reader)['rows'], 'version') ?: [null]);
        }
    }

    #[Test]
    #[DataProvider('registers')]
    public function it_leaves_by_the_one_way_out_and_is_removed_by_the_one_command(string $register): void
    {
        $reader = $this->reader([$this->first, $this->second]);

        $offered = (array) $this->formatsOf($register, $reader);
        self::assertContains('csv', $offered);
        self::assertContains('xlsx', $offered);

        foreach ($offered as $format) {
            $file = $this->fileOf($register, $reader, $format);

            self::assertSame([ReportExport::COMPLETED, $format, $register], [$file->status, $file->format, $file->report_key]);
            self::assertNotEmpty($file->download_token);
            self::assertEqualsCanonicalizing([$this->here->id, $this->there->id], $file->filters['legal_entity_ids']);
            $this->download($file, $reader)->assertOk();

            // Somebody else who holds the address holds nothing.
            $this->download($file, $this->reader([$this->first]))->assertNotFound();
        }

        // Whoever lost a company since is refused the file that names it.
        $last = ReportExport::query()->latest('id')->firstOrFail();
        $reader->companies()->sync([$this->first->id]);
        self::assertNotSame(200, $this->download($last, $reader->fresh())->getStatusCode());

        $kept = Storage::disk((string) config('premier.exports.disk', 'local'));
        self::assertTrue($kept->exists((string) $last->file_path));

        $this->travel(8)->days();
        $this->artisan('premier:prune-exports')->assertSuccessful();

        self::assertNotSame(ReportExport::COMPLETED, $last->fresh()?->status);
        self::assertFalse($kept->exists((string) $last->file_path));
    }

    #[Test]
    #[DataProvider('registers')]
    public function without_the_permission_it_is_neither_offered_nor_answered(string $register): void
    {
        $reader = $this->userWith([Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW_COMBINED], [$this->first->id, $this->second->id]);

        self::assertNull($this->formatsOf($register, $reader));
        $this->centre($reader, 'GET', $this->path($register, $reader))->assertNotFound();
        $this->centre($reader, 'POST', 'exports', $this->asked($register, 'csv', $reader))->assertForbidden();
        self::assertSame(0, ReportExport::query()->count());
    }

    /** @param  list<Company>  $companies */
    private function reader(array $companies): User
    {
        return $this->userWith([
            Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW_COMBINED, Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ], array_map(static fn (Company $one): int => (int) $one->id, $companies));
    }

    /** @param  array<string, mixed>  $body */
    private function centre(User $as, string $method, string $path, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($as, 'sanctum')->json($method, '/api/v1/'.$path, $body);
    }

    /** Every company the reader has, because one is what is answered for where none is named. */
    private function path(string $register, User $as): string
    {
        return "reports/{$register}?range=custom&start=2026-11-01&end=2026-11-30&per_page=100&locale=en&companies=".implode(',', self::companiesOf($as));
    }

    /** @return list<int> */
    private static function companiesOf(User $reader): array
    {
        return $reader->companies->map(static fn (Company $one): int => (int) $one->id)->values()->all();
    }

    /** @return array<string, mixed> */
    private function asked(string $register, string $format, User $as): array
    {
        return [
            'report' => $register, 'format' => $format, 'mode' => 'sync', 'from' => '2026-11-01', 'to' => '2026-11-30', 'locale' => 'en',
            'companies' => self::companiesOf($as),
        ];
    }

    /** @return array<string, mixed> the answer in the words it is read in, without what keeps them in order on a page */
    private function answer(string $register, ?User $as = null): array
    {
        $as ??= $this->reader([$this->first, $this->second]);
        $data = $this->centre($as, 'GET', $this->path($register, $as))->assertOk()->json('data');
        array_walk_recursive($data, static function (mixed &$cell): void {
            $cell = is_string($cell) ? Figures::plain($cell) : $cell;
        });

        return $data;
    }

    /** @return list<array<string, mixed>> what is on record of one company, without the remarks */
    private function rowsOf(string $register, LegalEntity $entity): array
    {
        return array_values(array_filter(
            $this->answer($register)['rows'],
            static fn (array $row): bool => $row['entity'] === $entity->displayName('en') && isset($row['source']),
        ));
    }

    private function fileOf(string $register, User $as, string $format = 'csv'): ReportExport
    {
        $this->centre($as, 'POST', 'exports', $this->asked($register, $format, $as))->assertCreated();

        return ReportExport::query()->latest('id')->firstOrFail();
    }

    private function contentOf(ReportExport $file): string
    {
        return (string) $file->file()?->contents();
    }

    private function download(ReportExport $file, User $by): TestResponse
    {
        return $this->centre($by, 'GET', 'exports/download/'.$file->download_token);
    }

    /** @return list<string>|null the formats the Reports Center offers it in, or null where it does not offer it */
    private function formatsOf(string $register, User $to): ?array
    {
        return collect($this->centre($to, 'GET', 'reports?companies='.implode(',', self::companiesOf($to)))->assertOk()->json('data'))
            ->flatMap(static fn (array $shelf): array => $shelf['reports'])->firstWhere('id', $register)['formats'] ?? null;
    }

    private function filingOf(LegalObligation $duty): LegalFiling
    {
        $authority = LegalAuthority::query()->create([
            'jurisdiction_id' => $this->covered->id, 'code' => 'FTA', 'kind' => 'tax', 'name' => 'Fixture Tax Authority', 'name_ar' => 'هيئة ضرائب مختلقة',
        ]);
        DB::table('legal_obligations')->where('id', $duty->id)->update(['period_start' => '2026-11-01', 'period_end' => '2026-11-30']);

        return LegalFiling::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $duty->legal_entity_id, 'company_id' => $this->first->id, 'jurisdiction_id' => $this->covered->id, 'authority_id' => $authority->id,
            'legal_obligation_id' => $duty->id, 'form_code' => 'FX-RETURN', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
            'status' => LegalFiling::DRAFT, 'version' => 1, 'answers' => [],
        ]);
    }
}
