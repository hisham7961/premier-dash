<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\ReportFile;
use App\Domain\Reporting\ReportWriter;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What an exported file says about itself, and in whose words.
 *
 * A spreadsheet of amounts is read months later by somebody who did not ask for it. Without
 * the period, the currency, the tax basis and the date the data was last pulled from Odoo,
 * the figures in it are quotable and wrong. These tests open the files and look.
 */
final class ExportProvenanceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();

        // Enough invoices to run the PDF past one page, which is the only way to see whether
        // the page numbers count.
        for ($i = 1; $i <= 80; $i++) {
            $day = str_pad((string) (($i % 28) + 1), 2, '0', STR_PAD_LEFT);

            Invoice::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => 7000 + $i, 'company_id' => $first->id,
                'name' => 'INV/2026/'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'move_type' => 'out_invoice', 'state' => 'posted',
                'partner_odoo_id' => 900, 'commercial_partner_odoo_id' => 900,
                'partner_name' => 'مؤسسة النهضة التجارية',
                'date' => '2026-06-'.$day, 'invoice_date' => '2026-06-'.$day,
                'invoice_date_due' => '2026-07-10',
                'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => '1000.000000', 'amount_tax' => '0', 'amount_total' => '1000.000000',
                'amount_residual' => '250.000000', 'amount_total_signed' => '1000.000000',
                'payment_state' => 'partial', 'synced_at' => now(),
            ]);
        }

        $this->user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW], [$first->id]);
        $this->contextFor($this->user, [$first->id]);

        $this->dir = sys_get_temp_dir().'/premier-export-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->dir);

        parent::tearDown();
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function invoiceRegister(string $locale): array
    {
        $built = app(ReportFile::class)->build(
            ReportCatalogue::get('invoices'),
            ['from' => '2026-06-01', 'to' => '2026-06-30'],
            $this->user,
            $locale,
        );

        return [$built, [
            'locale' => $locale,
            'period' => '2026-06-01 → 2026-06-30',
            'companies' => 'First Company',
            'currency' => 'KWD',
            'generated' => '2026-12-14 04:40',
            'synced' => '2026-12-14 03:10',
            'notes' => $built['notes'],
            'column_types' => $built['types'],
        ]];
    }

    #[Test]
    public function a_spreadsheet_says_what_period_currency_and_sync_it_came_from(): void
    {
        [$built, $meta] = $this->invoiceRegister('en');
        $path = $this->dir.'/register.csv';

        app(ReportWriter::class)->write('csv', $path, $built['title'], $built['headers'], $built['rows'], $meta);

        $contents = (string) file_get_contents($path);

        self::assertStringContainsString('# Period: 2026-06-01 → 2026-06-30', $contents);
        self::assertStringContainsString('# Currency: KWD', $contents);
        self::assertStringContainsString('# Generated: 2026-12-14 04:40', $contents);
        self::assertStringContainsString('# Data synced: 2026-12-14 03:10', $contents);

        // The report's own methodology, so the file explains the two total columns it has.
        self::assertStringContainsString('must not be summed across currencies', $contents);

        // Three decimals, the Kuwaiti dinar's own precision — not the mirror's six.
        self::assertStringContainsString('1000.000,250.000', $contents);
        self::assertStringNotContainsString('1000.000000', $contents);
    }

    #[Test]
    public function a_file_spells_out_a_status_instead_of_repeating_odoos_code(): void
    {
        foreach (['en' => 'Partially paid', 'ar' => 'مدفوعة جزئياً'] as $locale => $word) {
            [$built, $meta] = $this->invoiceRegister($locale);
            $path = $this->dir.'/register-'.$locale.'.csv';

            app(ReportWriter::class)->write('csv', $path, $built['title'], $built['headers'], $built['rows'], $meta);

            $contents = (string) file_get_contents($path);

            self::assertStringContainsString($word, $contents, "the {$locale} file should say it in words");
            // `partial` is what the mirror holds and what the apps translate. A file has no
            // app to translate it, so a file that still says `partial` is not the view it
            // claims to be.
            self::assertStringNotContainsString(',partial,', $contents);
        }
    }

    #[Test]
    public function a_pdf_numbers_its_pages_in_the_readers_language(): void
    {
        if (ReportWriter::browser() === null) {
            self::markTestSkipped('No headless browser on this machine to render a PDF.');
        }

        // A pattern rather than a literal: poppler drops and inserts spaces around a
        // right-to-left run, so the extracted text of a perfectly correct Arabic footer is
        // "صفحة  1من 7". The rendered page says "صفحة 1 من 7"; this is the extractor's
        // spacing, not the document's.
        foreach (['en' => '/Page\s*1\s*of\s*7/u', 'ar' => '/صفحة\s*1\s*من\s*7/u'] as $locale => $expected) {
            [$built, $meta] = $this->invoiceRegister($locale);
            $path = $this->dir.'/register-'.$locale.'.pdf';

            app(ReportWriter::class)->write('pdf', $path, $built['title'], $built['headers'], $built['rows'], $meta);

            self::assertStringStartsWith('%PDF', (string) file_get_contents($path));
            self::assertMatchesRegularExpression($expected, $this->textOf($path), "{$locale}: no page number");
        }
    }

    /**
     * The PDF's text, by way of poppler where it is installed.
     *
     * The bidi control characters are stripped first. Poppler wraps every Arabic run in
     * embedding marks, so "صفحة 1 من 7" comes out with invisible characters between the word
     * and the number and a literal comparison fails on a footer that is perfectly correct.
     */
    private function textOf(string $path): string
    {
        exec('command -v pdftotext', $found, $status);

        if ($status !== 0) {
            self::markTestSkipped('pdftotext is not installed on this machine.');
        }

        exec('pdftotext '.escapeshellarg($path).' - 2>/dev/null', $lines);

        return (string) preg_replace(
            '/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u',
            '',
            implode("\n", $lines),
        );
    }
}
