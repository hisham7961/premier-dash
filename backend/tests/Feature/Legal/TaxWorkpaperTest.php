<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Support\ArtifactClass;
use App\Models\AdviserAssignment;
use App\Models\Company;
use App\Models\ReportExport;
use App\Models\User;
use App\Providers\Legal\TaxWorkpapers;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Outgoing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsBooks;
use Tests\Support\OpensAWorkpaper;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * A kept tax working as a file: what is in it, that it can be done again, and that nothing was filed.
 */
final class TaxWorkpaperTest extends TestCase
{
    use BuildsASale, EngagesAnAdviser, KeepsBooks, OpensAWorkpaper, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    private const READS = [
        P::LEGAL_VIEW, P::REPORTS_VIEW, P::REPORTS_EXPORT, P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE, P::TAX_EXPORT,
    ];

    private User $keeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-04-20 09:00:00', 'Asia/Kuwait'));
        Storage::fake((string) config('premier.exports.disk', 'local'));
        $this->openTheBooks();
        $this->booksRead($this->book, '2026-04-19 22:00:00');
        $this->keeper = $this->staffOf([...self::READS, P::TAX_PREPARE_CALCULATIONS]);
    }

    #[Test]
    public function the_file_opens_as_the_figures_that_were_kept_and_can_be_done_again_by_itself(): void
    {
        $this->aQuarterOfSales();
        $working = $this->kept();
        $made = $this->made($working);
        $files = $this->filesOf($made['id']);

        $came = $this->assertOpensAsItWasKept($files, $working);
        self::assertSame('57.813', $came['output_tax']);

        // The sale in dollars says which rate it was brought in at, and of which day.
        $abroad = collect(self::rowsOf($files, '02-steps.csv'))->firstWhere('Currency', 'USD');
        self::assertSame(['Sales lines', '500.00', '2026-02-10', '156.250', 'KWD'], [
            $abroad['Read from'], $abroad['Amount read'], $abroad['Rate of the day'], $abroad['Comes to'], $abroad['In'],
        ]);
        self::assertStringContainsString('divided by 3.2', $abroad['Exchange rate']);

        // The rule is named with the version that was in force and where it comes from.
        $rule = self::rowsOf($files, '03-rules.csv')[0];
        self::assertSame(['2026.01', '2026-01-01'], [$rule['Version'], $rule['In force from']]);
        self::assertNotSame('', $rule['Source']);

        // And each record by the number it has in the books.
        $records = array_column(self::rowsOf($files, '04-records.csv'), 'Record');
        self::assertEqualsCanonicalizing(DB::table('invoice_items')->pluck('odoo_id')->map(strval(...))->all(), $records);
    }

    /**
     * A line counted as a sale may have been the cost of one. The file says so where it gives the number
     * and where it lists the lines, and once Odoo has been asked it says which of them were.
     */
    #[Test]
    public function a_line_of_no_known_kind_is_not_passed_on_as_a_sale(): void
    {
        $this->aQuarterOfSales();
        DB::table('invoice_items')->where('price_subtotal', '400.000')->update(['display_type' => null]);
        $working = $this->kept();
        $files = $this->filesOf($this->made($working)['id']);

        self::assertSame(['0', '0', '1'], collect(self::rowsOf($files, '02-steps.csv'))->where('Read from', 'Sales lines')
            ->pluck('Of them of no known kind')->sort()->values()->all());
        self::assertStringContainsString('1 of these 3 lines', $files['02-steps.csv']);

        $said = static fn (array $files): array => array_count_values(array_column(self::rowsOf($files, '04-records.csv'), 'What Odoo says of it now'));
        self::assertSame(2, $said($files)['A line of the document']);
        self::assertSame(1, $said($files)['It has not said what kind of line this is, and it may be the cost of a sale']);

        // Asked again, Odoo leaves the cost of a sale out of the lines of its documents.
        DB::table('invoice_items')->whereNull('display_type')->update(['removed_at' => now()]);
        $later = $this->filesOf($this->made($working)['id']);

        self::assertSame(1, $said($later)['Not a line of the document: it was the cost of a sale, or it was deleted']);
        self::assertSame('57.813', $this->assertOpensAsItWasKept($later, $working)['output_tax']);
    }

    #[Test]
    public function it_is_a_working_paper_on_every_file_and_in_both_languages(): void
    {
        $this->aQuarterOfSales();
        $made = $this->made($this->kept());
        $files = $this->filesOf($made['id']);
        $index = json_decode($files['manifest.json'], true);

        self::assertSame([ArtifactClass::WORKPAPER, 'Workpaper'], [$made['artifact_class'], $made['artifact_label']['en']]);
        self::assertSame([ArtifactClass::WORKPAPER, false], [$index['class'], $index['submitted']]);
        self::assertSame($made['content_digest'], $index['content_digest']);
        self::assertCount(4, $index['files']);
        self::assertSame('2026-04-19T22:00:00+00:00', CarbonImmutable::parse($index['made_from']['books_read_at'])->utc()->toIso8601String());

        foreach ($index['files'] as $file) {
            self::assertSame(ArtifactClass::WORKPAPER, $file['class']);

            foreach ([...array_values(TaxWorkpapers::disclaimer()), 'Synthetic Taxed Entity', 'FIX.vat 2026.01', '2026-01-01 to 2026-03-31', 'came out the same'] as $line) {
                self::assertStringContainsString($line, $files[$file['name']], $file['name']);
            }
        }

        foreach (ArtifactClass::label(ArtifactClass::ACCEPTED_SUBMISSION) as $accepted) {
            self::assertStringNotContainsString($accepted, implode("\n", $files));
        }
    }

    #[Test]
    public function in_arabic_every_heading_and_label_is_arabic(): void
    {
        $this->aQuarterOfSales();
        $files = $this->filesOf($this->made($this->kept(), 'ar')['id']);

        foreach ([['01-figures.csv', 'الرقم'], ['02-steps.csv', 'سعر الصرف'], ['03-rules.csv', 'المصدر'], ['04-records.csv', 'السجل']] as [$name, $heading]) {
            $table = self::rowsOf($files, $name);
            self::assertArrayHasKey($heading, $table[0], $name);
            self::assertDoesNotMatchRegularExpression('/[A-Za-z]{3,}/', implode(' ', array_keys($table[0])), $name);
        }

        $steps = collect(self::rowsOf($files, '02-steps.csv'));
        self::assertSame('سطور البيع', $steps->first()['مصدره']);
        self::assertStringContainsString('مقسوماً على 3.2', $steps->pluck('سعر الصرف')->implode(' '));
        self::assertTrue(mb_check_encoding(implode('', array_filter($files, static fn (string $name): bool => ! str_ends_with($name, '.pdf'), ARRAY_FILTER_USE_KEY)), 'UTF-8'));
    }

    #[Test]
    public function making_it_files_nothing_and_sends_nothing(): void
    {
        $this->aQuarterOfSales();
        $working = $this->kept();
        Http::fake();
        Mail::fake();
        $posted = DB::table('invoice_taxes')->orderBy('id')->get()->toJson();

        $this->made($working);

        Http::assertNothingSent();
        Http::assertNotSent(static fn (Outgoing $request): bool => true);
        Mail::assertNothingOutgoing();
        self::assertSame([0, 0, 0], [
            DB::table('legal_filings')->count(), DB::table('legal_filing_submissions')->count(), DB::table('legal_filing_artifacts')->count(),
        ]);
        self::assertSame($posted, DB::table('invoice_taxes')->orderBy('id')->get()->toJson());
        self::assertSame(ArtifactClass::WORKPAPER, ReportExport::query()->withoutGlobalScopes()->sole()->artifact_class);
        self::assertTrue(DB::table('audit_logs')->where('action', 'export.created')->exists());
    }

    #[Test]
    public function a_file_made_after_the_books_moved_still_has_the_figures_that_were_kept(): void
    {
        $this->aQuarterOfSales();
        $working = $this->kept();
        $before = $this->made($working);

        $this->travel(2)->days();
        $this->booksRead($this->book, '2026-04-21 22:00:00');
        $this->sold('9000.000', category: 'Services', tax: '450.000');
        DB::table('invoice_items')->where('price_subtotal', '1000.000')->update(['price_subtotal' => '1.000', 'price_total' => '1.000']);
        $after = $this->made($working);

        self::assertSame($before['content_digest'], $after['content_digest']);
        $files = $this->filesOf($after['id']);
        self::assertSame('57.813', $this->assertOpensAsItWasKept($files, $working)['output_tax']);
        // It says which books it was made from, and those are not the ones there are now.
        self::assertStringContainsString('kept on 2026-04-20 09:00 from books last read on 2026-04-20 01:00.', $files['01-figures.csv']);
        self::assertStringNotContainsString('2026-04-22', $files['01-figures.csv']);
    }

    #[Test]
    public function a_figure_that_no_longer_follows_from_its_steps_is_marked_in_the_file(): void
    {
        $this->aQuarterOfSales();
        $row = (array) DB::table('calculation_artifacts')->where('id', $this->kept())->first();
        unset($row['id']);
        $payload = json_decode($row['payload'], true);

        foreach ($payload['lines'] as $at => $line) {
            $payload['lines'][$at]['amount'] = $line['key'] === 'output_tax' ? [...$line['amount'], 'value' => '5.000'] : $line['amount'];
        }

        $bytes = json_encode($payload);
        $altered = (int) DB::table('calculation_artifacts')->insertGetId([
            ...$row, 'payload' => $bytes, 'payload_digest' => hash('sha256', $bytes), 'artifact_key' => hash('sha256', 'another'),
        ]);

        $files = $this->filesOf($this->made($altered)['id']);
        $line = collect(self::rowsOf($files, '01-figures.csv'))->firstWhere('Line', 'output_tax');

        self::assertSame(['5.000', '57.813', 'No'], [$line['Amount'], $line['Done again from its steps'], $line['Comes out the same']]);
        self::assertStringContainsString('1 no longer follow from them', $files['01-figures.csv']);
        self::assertFalse(json_decode($files['manifest.json'], true)['agrees']);
    }

    /** A blank where a figure should be reads as nothing owed, so the reason stands in its place. */
    #[Test]
    #[DataProvider('languages')]
    public function a_figure_nobody_could_work_out_says_why_in_its_place(string $locale, string $missing, string $why): void
    {
        $this->vatRate('5', key: 'vat.standard');
        $this->sold('1000.000', category: 'Services', tax: '50.000');
        $this->sold('500.000', currency: 'USD', category: 'Services');

        $rows = self::rowsOf($this->filesOf($this->made($this->kept(), $locale)['id']), '01-figures.csv');
        [$key, $amount, $note] = $locale === 'ar' ? ['السطر', 'المبلغ', 'كيف احتُسب، أو سبب غياب الرقم'] : ['Line', 'Amount', 'How, or why there is no figure'];
        $total = collect($rows)->firstWhere($key, 'output_tax');

        self::assertSame($missing, $total[$amount]);
        self::assertStringContainsString($why, $total[$note]);
        self::assertStringContainsString('USD', implode(' ', array_column($rows, $note)));
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function languages(): iterable
    {
        yield 'English' => ['en', 'Not available', 'One of its lines has no figure'];
        yield 'Arabic' => ['ar', 'غير متاح', 'في أحد السطور رقم غير محسوم'];
    }

    #[Test]
    public function with_no_approved_rule_the_file_says_so_and_holds_no_figure(): void
    {
        $this->sold('1000.000', category: 'Services', tax: '50.000');
        $files = $this->filesOf($this->made($this->kept())['id']);

        self::assertSame([], self::rowsOf($files, '02-steps.csv'));
        self::assertStringContainsString('No approved rule states a value added tax rate', $files['01-figures.csv']);
        self::assertStringContainsString('No approved rule was used', $files['03-rules.csv']);
        self::assertStringNotContainsString('50.000', implode("\n", $files));
        self::assertStringNotContainsString('0.000', implode("\n", $files));
    }

    #[Test]
    public function it_takes_the_report_of_the_same_tax_and_the_grant_to_export(): void
    {
        $this->aQuarterOfSales();
        $working = $this->kept();

        foreach ([P::REPORTS_EXPORT, P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE, P::TAX_EXPORT] as $missing) {
            $without = $this->staffOf(array_values(array_diff(self::READS, [$missing])));

            $this->ask($without, 'POST', "tax-workings/{$working}/workpaper")->assertForbidden();
        }

        $this->ask($this->staffOf(self::READS), 'POST', "tax-workings/{$working}/workpaper")->assertCreated();

        $onlyReads = $this->staffOf(array_values(array_diff(self::READS, [P::REPORTS_EXPORT])));
        self::assertFalse($this->ask($onlyReads, 'GET', "tax-workings/{$working}")->assertOk()->json('data.may_export'));
        self::assertTrue($this->ask($this->keeper, 'GET', "tax-workings/{$working}")->assertOk()->json('data.may_export'));
    }

    #[Test]
    public function an_adviser_reads_a_kept_working_and_is_offered_no_file_of_it(): void
    {
        $this->aQuarterOfSales();
        $working = $this->kept();
        $adviser = $this->adviserFromOutside();
        $engagement = $this->engage($adviser, $this->entity, ['areas' => ['tax'], 'opens_accounting' => true, 'may_take_copies' => true]);
        $this->ask($adviser, 'GET', "tax-workings/{$working}")->assertForbidden()->assertJsonPath('error', 'not_assigned');
        $this->assign($engagement, AdviserAssignment::REGISTER, 'tax_position');
        $adviser = $adviser->fresh();
        self::assertNull(TaxWorkpapers::whatIsMissing('vat_return', $adviser), 'they hold every permission it asks for');

        self::assertFalse($this->ask($adviser, 'GET', "tax-workings/{$working}")->assertOk()->json('data.may_export'));
        $this->ask($adviser, 'POST', "tax-workings/{$working}/workpaper")->assertForbidden()->assertJsonPath('error', 'outside_engagement');
        self::assertSame(0, ReportExport::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_file_closes_with_the_grant_the_books_or_the_entity(): void
    {
        $this->aQuarterOfSales();
        $working = $this->kept();
        $url = parse_url($this->made($working)['download_url'], PHP_URL_PATH);

        $this->actingAs($this->keeper)->get($url)->assertOk();

        // Somebody else holding the same grants does not have this one's link.
        $this->actingAs($this->staffOf(self::READS))->get($url)->assertNotFound();

        $tax = DB::table('permissions')->where('key', P::FINANCE_VIEW_TAX)->value('id');
        $this->keeper->permissionOverrides()->detach($tax);
        $this->askedAfresh();
        $this->actingAs($this->keeper->fresh())->get($url)->assertForbidden()->assertJsonPath('error', 'not_permitted');

        $this->keeper->permissionOverrides()->attach($tax);
        DB::table('legal_entity_companies')->delete();
        DB::table('legal_accounting_imports')->delete();
        $this->askedAfresh();
        $this->actingAs($this->keeper->fresh())->get($url)->assertForbidden()->assertJsonPath('error', 'entity_revoked');
    }

    #[Test]
    public function another_companys_staff_reach_no_workpaper(): void
    {
        $this->aQuarterOfSales();
        $working = $this->kept();
        $elsewhere = (int) Company::query()->withoutGlobalScopes()->whereKeyNot($this->book->id)->value('id');
        $stranger = $this->userWith(self::READS, [$elsewhere]);

        $this->ask($stranger, 'POST', "tax-workings/{$working}/workpaper")->assertNotFound();
        $this->ask($this->keeper, 'POST', 'tax-workings/999999/workpaper')->assertNotFound();
        self::assertSame(0, ReportExport::query()->withoutGlobalScopes()->count());
    }

    // ------------------------------------------------------------------ helpers

    /** Sold 1,000 and 500 dollars at five in every hundred, and 400 of what is exempt. */
    private function aQuarterOfSales(): void
    {
        $this->vatRate('5', key: 'vat.standard', category: 'Services', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Bread');
        $this->exchange('USD', '3.2', '2026-02-01');
        $this->sold('1000.000', category: 'Services', tax: '50.000');
        $this->sold('500.000', currency: 'USD', category: 'Services');
        $this->sold('400.000', category: 'Bread');
    }

    private function kept(string $kind = 'vat_return'): int
    {
        return (int) $this->ask($this->keeper, 'POST', "entities/{$this->entity->id}/tax-workings", [
            'kind' => $kind, 'company_id' => (int) $this->book->id, 'from' => self::FROM, 'to' => self::TO,
        ])->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> */
    private function made(int $working, string $locale = 'en'): array
    {
        return $this->ask($this->keeper, 'POST', "tax-workings/{$working}/workpaper", locale: $locale)->assertCreated()->json('data');
    }

    /** The next request resolves everything again, as one does outside a test. */
    private function askedAfresh(): void
    {
        $this->app->forgetInstance(LegalEntityContext::class);
        $this->app->forgetScopedInstances();

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }
    }

    private function ask(User $as, string $method, string $path, array $body = [], string $locale = 'en'): TestResponse
    {
        return $this->actingAs($as)->json($method, '/api/v1/legal/'.$path, $body, ['X-Locale' => $locale]);
    }

    /** @param  list<string>  $permissions */
    private function staffOf(array $permissions): User
    {
        return $this->userWith($permissions, [(int) $this->book->id]);
    }
}
