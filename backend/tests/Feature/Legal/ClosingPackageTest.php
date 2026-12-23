<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\ArtifactClass;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\CalculationArtifact;
use App\Models\ClosingPackage;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ClosesBooks;
use Tests\Support\KeepsBooks;
use Tests\TestCase;
use ZipArchive;

/**
 * The file an accountant is handed at the end of a close.
 *
 * It outlives the screens it came from, so what matters is what it says on its own: which figures it
 * was made from, who had signed them, and that it is not an opinion on them.
 */
final class ClosingPackageTest extends TestCase
{
    use ClosesBooks;
    use KeepsBooks;
    use RefreshDatabase;

    private const URL = '/api/v1/legal/closing/periods/';

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        // Printing the copy for reading takes a browser. It has a test of its own.
        config(['premier.exports.chromium_binary' => '/nonexistent']);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWithEverything([(int) $this->company->id]);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->journalEntry($this->company, '2026-11-02', [['1010', '9000', '0'], ['3000', '0', '9000']], 'bank');
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');
        $this->document($this->company, '2026-11-12', '300.000', '15.000', 'in_invoice');
    }

    #[Test]
    public function a_package_of_a_signed_close_is_made_from_what_was_signed(): void
    {
        $id = $this->november();
        // Nothing about the period moved, and what the snapshot would say today is still different.
        $this->company->forceFill(['display_name_override' => 'Renamed since'])->save();
        $package = $this->make($id, 'audit_package');

        $signature = Approval::query()->where('operation', 'legal.closing_period.approve')->sole();
        self::assertTrue($package['made_from_approved_figures']);
        self::assertSame($signature->payload['figures_digest'], $package['figures_digest']);
        self::assertTrue($package['stands']);

        // Kept, because a signature rests on it.
        self::assertTrue($package['kept']);
        self::assertNull($package['expires_at']);

        $files = $this->opened($package);
        $manifest = json_decode($files['manifest.json'], true, 512, JSON_THROW_ON_ERROR);

        self::assertSame($package['content_digest'], $manifest['content_digest']);
        self::assertSame($package['figures_digest'], $manifest['made_from']['figures']);
        // Whoever prepared it is not whose name is on it.
        self::assertSame($this->closer($id, Permissions::LEGAL_APPROVE_CLOSING)->name, $manifest['approval']['decided_by']);
        self::assertSame(['number' => 1, 'stands' => true], $manifest['version']);
        self::assertSame(
            ['contents', 'checklist', 'ledger-checks', 'data-asked-for', 'trial-balance', 'balance-sheet', 'profit-and-loss',
                'cash-flow-statement', 'bank-and-cash', 'tax', 'tax-working-paper', 'rules-in-force', 'how-the-tax-was-worked-out',
                'how-each-figure-is-measured', 'documents', 'reviews-and-approvals', 'record-references'],
            array_map(static fn (array $file): string => substr($file['name'], 3, -4), $manifest['files']),
        );

        foreach ($manifest['files'] as $file) {
            self::assertSame($file['sha256'], hash('sha256', $files[$file['name']]), $file['name']);
        }

        // The statement in it is the statement the platform prints, to the last nought.
        self::assertStringContainsString('9000.000', $files['06-balance-sheet.csv']);
        self::assertStringContainsString('Final approval', $files['16-reviews-and-approvals.csv']);

        // The ledger's own figures are defined as the ledger's, not as the orders metric of the same name.
        self::assertStringContainsString('Debits less credits on cost-of-revenue accounts.', $files['14-how-each-figure-is-measured.csv']);
        // And a table with nothing in it says what that means.
        self::assertStringContainsString('Nothing was recorded as missing.', $files['04-data-asked-for.csv']);
        self::assertStringContainsString('No document is attached to this close.', $files['15-documents.csv']);
    }

    /** One entry for each posted entry and each tax line, by the number it has in Odoo. */
    #[Test]
    public function it_names_every_record_it_rests_on(): void
    {
        $files = $this->opened($this->make($this->november(), 'audit_package'));
        $stored = CalculationArtifact::query()->sole()->record_references;

        $named = [];

        foreach (self::table($files['17-record-references.csv']) as [$model, $record]) {
            $named[$model][] = (int) $record;
        }

        self::assertSame($stored, $named);
        self::assertCount(3, $named['account.move']);
        self::assertCount(2, $named['account.move.line']);
    }

    #[Test]
    public function made_again_from_the_same_figures_it_is_the_same_package(): void
    {
        $id = $this->november();
        $first = $this->make($id, 'audit_package');

        $this->travel(5)->hours();
        $second = $this->make($id, 'audit_package');

        self::assertNotSame($first['id'], $second['id']);
        self::assertSame($first['content_digest'], $second['content_digest']);

        // And it is a comparison that can fail: one more word anywhere is another digest.
        $this->travel(1)->minutes();
        $arabic = $this->callAs($this->owner, 'POST', self::URL.$id.'/packages?locale=ar', ['kind' => 'audit_package'])->assertCreated()->json('data');
        self::assertSame('ar', $arabic['language']);
        self::assertNotSame($first['content_digest'], $arabic['content_digest']);
        self::assertSame($first['figures_digest'], $arabic['figures_digest']);
    }

    /** Whoever opens one file of it, in either language, is told what it is not. */
    #[Test]
    public function every_file_in_it_carries_the_statement_in_both_languages(): void
    {
        $files = $this->opened($this->make($this->november(), 'audit_package'));
        unset($files['manifest.json']);

        foreach ($files as $name => $contents) {
            foreach (ClosingReadiness::disclaimer() as $language => $said) {
                self::assertStringContainsString(mb_substr($said, 0, 60), $contents, $name.' '.$language);
            }
        }

        self::assertStringContainsString((string) ArtifactClass::describe(ArtifactClass::ACCOUNTING_STATEMENT)['en'], $files['06-balance-sheet.csv']);
        self::assertStringContainsString((string) ArtifactClass::describe(ArtifactClass::WORKPAPER)['en'], $files['11-tax-working-paper.csv']);
    }

    #[Test]
    public function nothing_in_it_reads_as_an_opinion(): void
    {
        $id = $this->november();
        $text = implode("\n", $this->opened($this->make($id, 'audit_package')))
            .implode("\n", $this->opened($this->callAs($this->owner, 'POST', self::URL.$id.'/packages?locale=ar', ['kind' => 'audit_package'])->assertCreated()->json('data')));

        foreach (['in our opinion', 'true and fair', 'present fairly', 'fairly presented', 'we have audited', 'unqualified', 'free from material misstatement'] as $phrase) {
            self::assertStringNotContainsStringIgnoringCase($phrase, $text);
        }

        foreach (['في رأينا', 'بصورة عادلة', 'بعدالة', 'لقد دققنا', 'خالية من الأخطاء الجوهرية'] as $phrase) {
            self::assertStringNotContainsString($phrase, $text);
        }
    }

    #[Test]
    public function a_package_nobody_has_signed_says_so_and_does_not_last(): void
    {
        $id = $this->readiedPeriod($this->owner, $this->company, ClosingScope::MONTH, '2026-11-15');
        $package = $this->make($id, 'audit_package');

        self::assertFalse($package['made_from_approved_figures']);
        self::assertNotNull($package['expires_at']);

        foreach ($this->opened($package) as $name => $contents) {
            self::assertStringContainsString($name === 'manifest.json' ? '"approval": null' : 'Nobody has approved these figures yet.', $contents, $name);
        }

        $this->travel(3)->days();
        $this->artisan('premier:prune-exports')->assertSuccessful();
        $this->callAs($this->owner, 'GET', '/api/v1/legal/closing/packages/'.$package['id'].'/download')->assertStatus(410);
    }

    /** It is what was handed over, so it stays as it was. What it can no longer do is speak for the period. */
    #[Test]
    public function a_package_is_marked_once_the_period_says_something_else(): void
    {
        $id = $this->november();
        $package = $this->make($id, 'audit_package');

        $this->document($this->company, '2026-11-20', '400.000', '20.000');
        $this->booksRead($this->company, '2026-12-10 05:00:00');

        $listed = $this->listed($id)['packages'][0];
        self::assertFalse($listed['stands']);
        self::assertSame('The books or the checklist changed after this was made.', $listed['overtaken_because']);

        // The next one is made from the figures as they are now.
        self::assertNotSame($package['figures_digest'], $this->make($id, 'audit_package')['figures_digest']);
    }

    #[Test]
    public function a_package_is_marked_once_its_period_is_opened_again(): void
    {
        $id = $this->november();
        $package = $this->make($id, 'audit_package');
        $before = Storage::disk('local')->get((string) ReportExport::query()->sole()->file_path);

        $this->travel(1)->hours();
        $this->reopenPeriod($this->owner, $id, 'A late invoice.');

        $listed = $this->listed($id)['packages'][0];
        self::assertFalse($listed['stands']);
        self::assertSame('The period was opened again after this was made.', $listed['overtaken_because']);
        self::assertStringContainsString('أُعيد فتح', $listed['overtaken_because_ar']);

        // Still there, still the same bytes, long after an ordinary export would have gone.
        $this->travel(60)->days();
        $this->artisan('premier:prune-exports')->assertSuccessful();
        $sent = $this->callAs($this->owner, 'GET', (string) $listed['download_url'])->assertOk();
        self::assertSame($before, $sent->streamedContent());

        // And one can still be made of what was signed then. It says that it is that, on every file.
        $this->document($this->company, '2026-11-20', '400.000', '20.000');
        $then = $this->callAs($this->owner, 'POST', self::URL.$id.'/packages', ['kind' => 'audit_package', 'version' => 1])->assertCreated()->json('data');
        self::assertSame($package['figures_digest'], $then['figures_digest']);
        self::assertSame([1, false], [$then['version'], $then['stands']]);

        foreach ($this->opened($then) as $name => $contents) {
            self::assertStringContainsString($name === 'manifest.json' ? '"stands": false' : 'This is version 1 of the period as it was approved on', $contents, $name);
        }

        self::assertNotSame($package['figures_digest'], $this->make($id, 'audit_package')['figures_digest']);
        $this->callAs($this->owner, 'POST', self::URL.$id.'/packages', ['kind' => 'audit_package', 'version' => 2])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:version']);
    }

    #[Test]
    public function it_goes_through_the_one_export_link_and_stops_with_the_company(): void
    {
        $package = $this->make($this->november(), 'audit_package');
        $link = '/api/v1/exports/download/'.ReportExport::query()->sole()->download_token;

        $this->callAs($this->owner, 'GET', $link)->assertOk();
        self::assertSame((int) $this->company->id, (int) AuditLog::query()->where('action', 'export.downloaded')->sole()->company_id);

        $this->owner->companies()->detach();
        $this->owner->refresh();

        $this->callAs($this->owner, 'GET', $link)->assertForbidden()->assertJsonPath('error', 'company_revoked');
        $this->callAs($this->owner, 'GET', '/api/v1/legal/closing/packages/'.$package['id'].'/download')->assertNotFound();
    }

    /** A colleague who may see every figure in it may open it, and taking it away is on the record once. */
    #[Test]
    public function anybody_entitled_to_the_figures_may_take_it_and_nobody_else(): void
    {
        $id = $this->november();
        $package = $this->make($id, 'audit_package');
        $here = [(int) $this->company->id];
        $grants = [
            Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
            Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_EXPORT,
        ];
        $accountant = $this->userWith($grants, $here);
        $address = '/api/v1/legal/closing/packages/'.$package['id'].'/download';

        $this->callAs($accountant, 'GET', $address)->assertOk();

        $taken = AuditLog::query()->where('action', 'legal.closing_package_downloaded')->sole();
        self::assertSame([(int) $accountant->id, (int) $this->company->id], [(int) $taken->user_id, (int) $taken->company_id]);
        self::assertSame($package['sha256'], ReportExport::query()->findOrFail($taken->context['report_export_id'])->content_sha256);

        // One grant short of the figures in it, whichever one it is.
        foreach ([
            Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_EXPORT,
        ] as $missing) {
            $reader = $this->userWith(array_values(array_diff($grants, [$missing])), $here);

            $this->callAs($reader, 'GET', $address)->assertForbidden();
            $this->callAs($reader, 'POST', self::URL.$id.'/packages', ['kind' => 'audit_package'])->assertForbidden();

            $list = $this->callAs($reader, 'GET', self::URL.$id.'/packages')->assertOk()->json('data');
            self::assertSame(['not_permitted'], $list['may_be_made'][0]['problems']);
            self::assertSame([true, null], [$list['packages'][0]['withheld'], $list['packages'][0]['download_url']]);
        }

        self::assertSame(1, AuditLog::query()->where('action', 'legal.closing_package_downloaded')->count());
    }

    /** Somebody else's words go into these files. None of them may run, and no name escapes its own grant. */
    #[Test]
    public function what_people_typed_and_attached_is_carried_safely(): void
    {
        $this->entityOnRecord();
        $id = $this->openedPeriod($this->owner, $this->company, ClosingScope::YEAR, '2026-11-15');
        $this->callAs($this->owner, 'PUT', self::URL.$id.'/checklist/bank_and_cash_reconciled', [
            'note' => '=HYPERLINK("http://example.test","open")',
        ])->assertOk();

        // The second belongs to a step kept by whoever manages the entities, which this package does not take.
        foreach (['statement.csv' => 'bank_and_cash_reconciled', 'private-letter.csv' => 'related_parties_declared', 'count.csv' => 'bank_and_cash_reconciled'] as $name => $step) {
            $this->actingAs($this->owner)->post(self::URL.$id.'/documents', [
                'file' => UploadedFile::fake()->createWithContent($name, "a,b\n1,2\n".$step), 'item_key' => $step,
            ], ['Accept' => 'application/json'])->assertCreated();
        }
        AiAttachment::query()->where('original_name', 'count.csv')->sole()->forceFill([
            'scan_state' => 'quarantined', 'scan_engine' => 'test-scanner', 'scanned_at' => now(), 'state' => 'quarantined', 'text' => null,
        ])->save();

        $files = $this->opened($this->make($id, 'audit_package'));

        self::assertStringContainsString("'=HYPERLINK", $files['02-checklist.csv']);
        self::assertStringContainsString('statement.csv', $files['15-documents.csv']);
        self::assertStringContainsString('Name withheld', $files['15-documents.csv']);
        self::assertStringNotContainsString('private-letter', implode("\n", $files));
        // A file that a scan set aside supports nothing: nobody can have read it.
        self::assertSame(1, preg_match('/count\.csv,"?Nothing: a malware scan set it aside/', $files['15-documents.csv']));
    }

    // ── The annual report ─────────────────────────────────────────────────────────────

    #[Test]
    public function an_annual_report_names_what_each_statement_was_made_from(): void
    {
        $this->entityOnRecord();
        $this->travelTo(CarbonImmutable::parse('2027-02-10 09:00:00', 'Asia/Kuwait'));
        $this->booksRead($this->company, '2027-02-09 22:00:00');
        $id = $this->openedPeriod($this->owner, $this->company, ClosingScope::YEAR, '2026-11-15');

        $package = $this->make($id, 'annual_report');
        $files = $this->opened($package);
        $contents = self::table($files['01-contents.csv']);

        self::assertSame(
            ['02-balance-sheet.csv', '03-profit-and-loss.csv', '04-cash-flow-statement.csv', '05-the-entity.csv', '06-governance.csv', '07-registrations.csv', '08-decisions.csv'],
            array_column($contents, 0),
        );

        foreach ($contents as $row) {
            self::assertSame(['2026-01-01', '2026-12-31', 'No rule applied', substr($package['figures_digest'], 0, 12)], array_slice($row, 2));
        }

        self::assertStringContainsString('Fixture Holding WLL', $files['05-the-entity.csv']);

        $people = self::table($files['06-governance.csv']);
        self::assertSame(['Director', 'A. Director', 'role: Chair'], array_slice($people[0], 0, 3));
        self::assertSame('2026-01-20', $people[0][5]);
        // On record and confirmed by nobody, which is said and not left to be assumed.
        self::assertSame(['Shareholder', 'B. Shareholder', 'share %: 60', '2026-01-01', '', 'Not confirmed'], $people[1]);
        // The number of an identity document is nobody's business here.
        self::assertStringNotContainsString('ID-778', implode("\n", $files));

        self::assertSame($package['content_digest'], $this->make($id, 'annual_report')['content_digest']);
    }

    /** The rest of the report is theirs. What is not in it, and which permission it takes, is said in it. */
    #[Test]
    public function an_annual_report_leaves_tax_numbers_out_for_whoever_may_not_take_them_along(): void
    {
        $this->entityOnRecord();
        $entity = (int) LegalEntity::query()->withoutLegalEntityScope()->sole()->id;
        LegalEntity::query()->withoutLegalEntityScope()->whereKey($entity)->update(['tax_identification_number' => 'TAX-778']);

        foreach (['vat' => 'VAT-779', 'commercial_licence' => 'LIC-780'] as $kind => $number) {
            DB::table('legal_entity_registrations')->insert([
                'legal_entity_id' => $entity, 'kind' => $kind, 'number' => $number, 'status' => 'active', 'provenance' => 'asserted', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->travelTo(CarbonImmutable::parse('2027-02-10 09:00:00', 'Asia/Kuwait'));
        $this->booksRead($this->company, '2027-02-09 22:00:00');
        $id = $this->openedPeriod($this->owner, $this->company, ClosingScope::YEAR, '2026-11-15');
        $says = fn (User $by): string => implode("\n", $this->opened($this->make($id, 'annual_report', $by)));
        $whole = $says($this->owner);

        foreach (['TAX-778', 'VAT-779', 'LIC-780'] as $number) {
            self::assertStringContainsString($number, $whole);
        }

        foreach ([Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_EXPORT] as $permission) {
            $part = $says($this->userWith(array_values(array_diff(Permissions::all(), [$permission])), [(int) $this->company->id]));

            self::assertStringNotContainsString('TAX-778', $part, $permission);
            self::assertStringNotContainsString('VAT-779', $part, $permission);
            self::assertStringContainsString('LIC-780', $part, $permission);
            self::assertStringContainsString(Permissions::catalogue()[$permission][1], $part);
        }
    }

    #[Test]
    public function part_of_a_year_is_not_an_annual_report(): void
    {
        $id = $this->openedPeriod($this->owner, $this->company, ClosingScope::MONTH, '2026-11-15');

        $this->callAs($this->owner, 'POST', self::URL.$id.'/packages', ['kind' => 'annual_report'])
            ->assertStatus(422)->assertJsonPath('problems', ['not_a_year']);
        $this->callAs($this->owner, 'POST', self::URL.$id.'/packages', ['kind' => 'something_else'])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:kind']);
        self::assertSame(0, ReportExport::query()->count());
    }

    /** A copy to read, when this machine can print one. The files are the package either way. */
    #[Test]
    public function the_copy_for_reading_is_the_same_tables_printed(): void
    {
        config(['premier.exports.chromium_binary' => null]);
        $files = $this->opened($this->make($this->openedPeriod($this->owner, $this->company, ClosingScope::MONTH, '2026-11-15'), 'audit_package'));

        if (ReportWriter::browser() === null) {
            self::assertArrayNotHasKey('reading-copy.pdf', $files);
        } else {
            self::assertStringStartsWith('%PDF', $files['reading-copy.pdf']);
        }

        self::assertArrayHasKey('manifest.json', $files);
        self::assertSame([], Storage::disk('local')->directories('exports'), 'nothing is left behind of how it was made');
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    private function november(): int
    {
        return $this->signedPeriod($this->owner, $this->company, ClosingScope::MONTH, '2026-11-15');
    }

    /** @return array<string, mixed> */
    private function make(int $period, string $kind, ?User $by = null): array
    {
        return $this->callAs($by ?? $this->owner, 'POST', self::URL.$period.'/packages', ['kind' => $kind])->assertCreated()->json('data');
    }

    /** @return array<string, mixed> */
    private function listed(int $period): array
    {
        return $this->callAs($this->owner, 'GET', self::URL.$period.'/packages')->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $package
     * @return array<string, string>
     */
    private function opened(array $package): array
    {
        $export = ClosingPackage::query()->withoutGlobalScopes()->with('export')->findOrFail($package['id'])->export;
        $zip = new ZipArchive;
        self::assertTrue($zip->open(Storage::disk('local')->path((string) $export?->file_path)));
        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }

        $zip->close();

        return $files;
    }

    /**
     * The rows of a table, without the lines about it and without its headings.
     *
     * @return list<list<string>>
     */
    private static function table(string $csv): array
    {
        $rows = array_map(
            static fn (string $line): array => str_getcsv($line, escape: ''),
            array_filter(explode("\n", substr($csv, 3)), static fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#') && ! str_starts_with($line, '"# ') && $line !== '""'),
        );

        return array_slice(array_values($rows), 1);
    }

    private function entityOnRecord(): void
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Fixture Holding WLL', 'country_code' => 'KW', 'functional_currency' => 'KWD',
        ]);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $this->company->id,
            'odoo_connection_id' => $this->company->odoo_connection_id, 'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->owner->id, 'verified_at' => now(),
        ]);

        foreach ([
            [LegalFactKey::FISCAL_PERIOD, ['start_month' => 1, 'start_day' => 1], LegalFactKey::ASSERTED],
            [LegalFactKey::DIRECTOR, ['name' => 'A. Director', 'role' => 'Chair', 'identifier' => 'ID-778'], LegalFactKey::VERIFIED],
            [LegalFactKey::SHAREHOLDER, ['name' => 'B. Shareholder', 'percentage' => 60, 'identifier' => 'ID-778'], LegalFactKey::ASSERTED],
        ] as [$key, $value, $provenance]) {
            LegalEntityFact::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id, 'fact_key' => $key, 'value' => $value, 'provenance' => $provenance,
                'effective_from' => '2026-01-01', 'recorded_by' => $this->owner->id, 'recorded_at' => now(),
                ...($provenance === LegalFactKey::VERIFIED ? ['verified_by' => $this->owner->id, 'verified_at' => '2026-01-20 08:00:00'] : []),
            ]);
        }
    }
}
