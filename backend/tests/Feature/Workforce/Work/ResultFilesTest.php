<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\Figures;
use App\Domain\Workforce\Work\Methods;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceDeliverable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Reporting\RequiresPdfToolchain;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** What a result is taken along as: a document somebody reads, a workbook with its tables, and lines for a program. */
final class ResultFilesTest extends TestCase
{
    use RefreshDatabase;
    use RequiresPdfToolchain;
    use SkillWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheSkills();
        $this->checksSay(true);
        $this->reviewsAreKept();
        Http::fake();
        Queue::fake([CarryARun::class]);
        $this->aMonthOfBooks();
    }

    #[Test]
    public function for_reading_it_is_a_document_that_says_what_it_is_about_who_made_it_and_what_is_not_known(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        $made = $this->made();
        $made->forceFill(['settled_by_user_id' => $this->insider->id])->save();
        $words = [
            'en' => ['Answer', 'Financial summary', 'How it was done', 'Sources', 'Period 2026-05-01 to 2026-05-31', 'Made by: Layla', '(AI employee)', 'Settled by: '.$this->insider->name],
            'ar' => ['الجواب', 'الملخص المالي', 'طريقة التنفيذ', 'المصادر', '2026-05-01', 'ليلى', $this->insider->name],
        ];

        foreach ($words as $locale => $all) {
            $said = $this->pages($made, $locale);
            $at = array_map(static fn (string $one): int|false => mb_strpos($said, $one), $all);
            self::assertSame([], array_values(array_filter($all, static fn (string $one): bool => ! str_contains($said, $one))), $locale);
            self::assertTrue($at[0] < $at[1] && $at[1] < $at[2] && $at[2] < $at[3], 'The answer comes first and what it rests on last.');
            self::assertStringContainsString('-40.000', $said);
            self::assertStringNotContainsString("'-", $said);
            // Its table has the headings of the statement, and no line with every cell run together.
            self::assertStringNotContainsString(' | ', $said);
        }

        $said = $this->pages($made, 'en');
        self::assertMatchesRegularExpression('/^\s*Gross profit \(orders\)\s+—\s.*No cost is recorded/mu', $said, 'What is not known is no nought.');
        self::assertDoesNotMatchRegularExpression('/^\s*Gross profit \(orders\)\s+0/mu', $said);
    }

    #[Test]
    public function worked_out_in_english_it_is_an_arabic_document_whose_every_heading_can_be_read_out_of_the_pdf(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        app()->setLocale('en');
        $made = $this->made();
        $result = $made->result();
        $read = static fn (string $one): string => (string) preg_replace('/[\s\x{0640}\x{064B}-\x{0652}]+/u', '', $one);
        $said = $read($this->pages($made, 'ar'));

        // Lam and alif are one sign on the page, and the reader of the file gives their two letters in either order.
        $holds = static fn (string $one, string $what): mixed => self::assertMatchesRegularExpression('/'.preg_replace('/ل([اأإآ])/u', '(?:ل$1|$1ل)', preg_quote($read($one), '/')).'/u', $said, $what);

        self::assertNotSame([], $result->tables);
        foreach ($result->tables as $table) {
            $holds($table['title']['ar'], 'the title of a table');
            foreach ($table['columns'] as $column) {
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $column['label']['ar']);
                // A long heading is broken over lines, so its words are looked for one by one.
                foreach (preg_split('/\s+/u', $column['label']['ar']) as $word) {
                    $holds($word, $column['key']);
                }
            }
        }
        // Why a figure is not known is read in Arabic too.
        self::assertStringNotContainsString($read('No product cost is recorded'), $said);
        self::assertStringNotContainsString($read('You do not have permission'), $said);

        foreach ($result->answer as $sentence) {
            $holds(trim(explode(' ', $sentence['ar'])[0], ':.'), $sentence['ar']);
        }
    }

    #[Test]
    public function in_a_workbook_every_table_has_a_sheet_with_its_own_columns_and_a_program_is_given_all_of_it_in_lines(): void
    {
        $made = $this->made();
        $sheets = $this->sheets($this->file($made, 'xlsx'));
        self::assertSame(['Result', 'Financial summary', 'Sales by product'], array_keys($sheets));
        self::assertContains(['Part', 'What', 'Value', 'Currency', 'As of'], $sheets['Result']);
        self::assertContains('Made by: Layla (AI employee)', array_column($sheets['Result'], 0));
        self::assertNotContains('Financial summary', array_column($sheets['Result'], 0), 'What has a sheet of its own is not said twice.');
        $books = $sheets['Financial summary'];
        self::assertSame('Figure', $books[0][0]);
        self::assertSame(array_unique($books[0]), $books[0]);
        $row = array_combine($books[0], array_pad(array_values(array_filter($books, static fn (array $one): bool => $one[0] === 'Revenue — Net invoiced sales'))[0], count($books[0]), ''));
        self::assertSame(['1000.500', 'KWD'], [$row['Value'], $row['Currency']], 'The money has a column, and an amount stays a number.');

        $lines = $this->file($made, 'csv');
        self::assertStringContainsString('Financial summary', $lines);
        self::assertStringContainsString('Figure: Revenue — Net invoiced sales', $lines);

        $table = $made->result()->tables[0];
        $alone = $this->file($made, 'csv', $table['part'].'.'.$table['key']);
        self::assertStringContainsString('"Revenue — Net invoiced sales"', $alone);
        self::assertStringNotContainsString('Figure: ', $alone);
    }

    #[Test]
    public function two_tables_of_one_name_have_two_sheets(): void
    {
        $long = 'A name that is longer than a sheet may have';
        $table = static fn (string $title): BundledTable => new BundledTable('one', $title, ['a' => ['A', 'text']], [['a' => 'x']]);
        $path = tempnam(sys_get_temp_dir(), 'sheets').'.xlsx';

        try {
            $made = app(ReportWriter::class)->write('xlsx', $path, 'Any', [], (static fn () => yield from [$table('Sales'), $table('sales'), $table('Sales'), $table($long), $table($long)])(), ['is_of_tables' => true]);
            self::assertSame(5, $made['rows']);
            $names = array_keys($this->sheets((string) file_get_contents($path)));
        } finally {
            @unlink($path);
        }

        self::assertSame(['Sales', 'sales 2', 'Sales 3', 'A name that is longer than a sh', 'A name that is longer than a 2'], $names);
        self::assertLessThanOrEqual(31, max(array_map(mb_strlen(...), $names)));
    }

    private function made(): WorkforceDeliverable
    {
        $skills = array_values(array_filter(array_map(static fn ($one): ?string => $one->skill, Methods::all()['finance_picture']->steps)));
        $order = $this->order($this->oursOffice, $this->employeeWith($this->oursOffice, $skills), ['stage' => 'queued', 'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'expects' => ['result' => 'The month']]);
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();

        return $this->results($order)->sole();
    }

    private function file(WorkforceDeliverable $made, string $format, ?string $table = null, string $locale = 'en'): string
    {
        $this->owner->forceFill(['locale' => $locale])->save();
        $file = $this->actingAs($this->owner, 'sanctum')->withHeader('Accept-Language', $locale)
            ->postJson("/api/v1/workforce/offices/{$this->oursOffice->id}/results/{$made->id}/files", ['format' => $format, ...$table === null ? [] : ['table' => $table]])->assertCreated()->json('data');

        return $this->get($file['download_url'])->assertOk()->streamedContent();
    }

    private function pages(WorkforceDeliverable $made, string $locale): string
    {
        $path = tempnam(sys_get_temp_dir(), 'result');

        try {
            file_put_contents($path, $this->file($made, 'pdf', locale: $locale));

            return (string) preg_replace('/[\x{2066}-\x{2069}\x{200e}\x{200f}\x{202a}-\x{202e}]/u', '', (string) shell_exec('pdftotext -layout '.escapeshellarg($path).' - 2>/dev/null'));
        } finally {
            @unlink($path);
        }
    }

    /** @return array<string, list<list<string>>> */
    private function sheets(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'sheets');
        file_put_contents($path, $bytes);
        $reader = new Reader;
        $reader->open($path);
        $all = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $all[$sheet->getName()][] = array_map(static fn (mixed $cell): string => Figures::plain((string) $cell), $row->toArray());
            }
        }

        $reader->close();
        @unlink($path);

        return $all;
    }
}
