<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Books\EntriesFile;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * The books of a company that is not on Odoo: read, shown, taken in whole, and never anybody else's.
 */
final class OwnBooksTest extends TestCase
{
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const HEADINGS = 'Date,Reference,Account code,Account name,Account type,Description,Debit,Credit,Currency';

    private Company $company;

    private LegalEntity $entity;

    private LegalEntity $second;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        // The books of these tests are of 2026, and what a page shows first is the year it is read in.
        $this->travelTo('2026-12-10 09:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting']);
        $this->second = $this->entityOf(null, ['name' => 'Example Components']);
        $this->clerk = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, ...self::KEEPS_OWN_BOOKS], $this->entity, $this->second);
    }

    #[Test]
    public function a_file_is_shown_first_and_counts_for_nothing_until_it_is_taken_in(): void
    {
        Http::fake();
        $this->booksAreKeptIn($this->entity);
        $mirrored = $this->mirrored();

        $read = $this->bring($this->entity, $this->sales())->assertCreated()->json('data');
        $this->assertSame(['read', true, ['read' => 4, 'new' => 4, 'repeated' => 0, 'refused' => 0]], [$read['state'], $read['may']['hand_in'], $read['rows']]);
        $this->assertSame(['2026-01-05', '2026-02-10'], [$read['covers_from'], $read['covers_to']]);
        $this->assertSame([['currency' => 'AED', 'debit' => '1750.2500', 'credit' => '1750.2500', 'balances' => true]], $read['totals']);
        $this->assertSame(['income', 'Income', 'إيراد'], array_values($read['lines'][1]['account_type']));
        $this->assertSame('none', $this->ownBooks()['state']);

        // Handed in it is on its way, and still in no figure.
        $this->bookStep($this->clerk, $this->entity, $read['id'], 'hand-in')->assertOk()->assertJsonPath('data.state', 'handed_in');
        $this->assertSame('none', $this->ownBooks()['state']);
        $this->pass($this->entity, $read['id']);

        $books = $this->ownBooks();
        $this->assertSame(['read', '2026-01-01'], [$books['state'], $books['from']]);
        // Income is what came in and expenses what went out, exactly, in their currency.
        $this->assertSame(['1500.25', '250.00', '1250.25', 4], [
            $this->figure($books['currencies'][0]['income']), $this->figure($books['currencies'][0]['expenses']),
            $this->figure($books['currencies'][0]['net']), $books['currencies'][0]['lines'],
        ]);

        // Nothing Odoo gave moved, and nothing was sent anywhere.
        $this->assertSame($mirrored, $this->mirrored());
        Http::assertNothingSent();
    }

    #[Test]
    public function the_same_lines_are_taken_in_once_however_many_files_they_come_in(): void
    {
        $this->booksAreKeptIn($this->entity);
        $first = $this->taken($this->entity, $this->sales());
        $this->bring($this->entity, $this->sales())->assertUnprocessable()->assertJsonPath('problems', ['this_file_is_already_in:file']);

        // A longer file of the same ledger: the four lines that are here, and two that say the same
        // thing as each other and are two lines all the same.
        $longer = $this->sales().
            "2026-03-01,INV-3,4000,Sales,income,A small sale,,10.00,AED\n".
            "2026-03-01,INV-3,4000,Sales,income,A small sale,,10.00,AED\n";
        $read = $this->bring($this->entity, $longer)->assertCreated()->json('data');
        $this->assertSame(['read' => 6, 'new' => 2, 'repeated' => 4, 'refused' => 0], $read['rows']);

        // Both files are in the list, each with who brought it.
        $listed = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books'))->assertOk()->json('data');
        $this->assertSame([$this->clerk->name, $this->clerk->name], array_column($listed, 'read_by'));

        $this->passed($this->entity, $read['id']);
        $this->assertSame('1520.25', $this->figure($this->ownBooks()['currencies'][0]['income']));

        // A third line that says the same is new: two of it are here, and the file has three.
        $longer .= "2026-03-01,INV-3,4000,Sales,income,A small sale,,10.00,AED\n";
        $this->assertSame(['read' => 7, 'new' => 1, 'repeated' => 6, 'refused' => 0], $this->bring($this->entity, $longer)->json('data.rows'));

        // Two files read side by side cannot both bring the same line.
        $one = $this->bring($this->entity, $longer."2026-03-02,INV-4,4000,Sales,income,Another,,5.00,AED\n")->json('data.id');
        $two = $this->bring($this->entity, "\u{FEFF}".$longer."2026-03-02,INV-4,4000,Sales,income,Another,,5.00,AED\n")->json('data.id');
        $this->bookStep($this->clerk, $this->entity, $two, 'hand-in')->assertOk();
        $this->passed($this->entity, $one);
        // What was handed in is not changed on the way. It goes back, and then nothing in it is new.
        $this->bookStep($this->bookPerson(Permissions::BOOKS_REVIEW, $this->entity), $this->entity, $two, 'review')->assertUnprocessable()->assertJsonPath('problems', ['nothing_new_in_it:import']);
        $this->bookStep($this->clerk, $this->entity, $two, 'return', ['reason' => 'It is in the other file'])->assertOk();
        $this->bookStep($this->clerk, $this->entity, $two, 'hand-in')
            ->assertUnprocessable()->assertJsonPath('problems', ['nothing_new_in_it:import']);

        // Taken back with a reason: its lines stay and stop counting, and it can come in again.
        $approver = $this->bookPerson(Permissions::BOOKS_APPROVE, $this->entity);
        $this->bookStep($this->clerk, $this->entity, $first, 'withdraw', ['reason' => 'x'])->assertForbidden();
        $this->bookStep($approver, $this->entity, $first, 'withdraw')->assertUnprocessable()->assertJsonPath('problems', ['missing:reason']);
        $this->bookStep($approver, $this->entity, $first, 'withdraw', ['reason' => 'The wrong year'])->assertOk()->assertJsonPath('data.state', 'withdrawn');
        $this->assertSame('35.00', $this->figure($this->ownBooks()['currencies'][0]['income']));
        $this->assertSame(4, LegalAccountingEntry::query()->withoutGlobalScopes()->where('legal_accounting_import_id', $first)->count());
        $this->assertSame(4, $this->bring($this->entity, $this->sales())->assertCreated()->json('data.rows.new'));
    }

    #[Test]
    public function every_line_that_cannot_be_read_is_named_and_a_file_is_taken_in_whole_or_not_at_all(): void
    {
        $this->booksAreKeptIn($this->entity);
        $read = $this->bring($this->entity, self::HEADINGS."\n".implode("\n", [
            '31/01/2026,A,4000,Sales,income,Two readings of a day,,10,AED',
            '2026-01-31,A,4000,Sales,income,A comma for a point,,"1.234,50",AED',
            '2026-01-31,A,4000,Sales,magic,No such kind,,10,AED',
            '2026-01-31,A,4000,Sales,income,Both sides,5,10,AED',
            '2026-01-31,A,,Sales,income,No account,,10,AED',
            '2026-01-31,A,4000,Sales,income,Five places,,10.00001,AED',
            '2026-01-31,A,4000,Sales,income,Whole,,"1,234.50",AED',
        ])."\n")->assertCreated()->json('data');

        $this->assertSame([2, 3, 4, 5, 6, 7], array_column($read['problems'], 'line'));
        $this->assertSame(['Date', 'Credit', 'Account type', 'Debit', 'Account code', 'Credit'], array_map(static fn (array $found): string => $found['column']['name'], $read['problems']));
        $this->assertSame('اكتب التاريخ بهذا الشكل: 2026-01-31.', $read['problems'][0]['text_ar']);
        $this->assertSame('Write one of these: asset, liability, equity, income, expense.', $read['problems'][2]['text']);
        $this->assertSame(['read' => 7, 'new' => 1, 'repeated' => 0, 'refused' => 6], $read['rows']);
        $this->assertSame('1234.5000', $read['lines'][0]['credit']);
        $this->assertFalse($read['may']['hand_in']);
        $this->bookStep($this->clerk, $this->entity, $read['id'], 'hand-in')
            ->assertUnprocessable()->assertJsonPath('problems', ['some_lines_cannot_be_read:import']);

        // Put aside: it never counted, so none of it is kept.
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/'.$read['id'].'/close'))->assertOk()->assertJsonPath('data.state', 'discarded');
        $this->assertSame(0, LegalAccountingEntry::query()->withoutGlobalScopes()->count());

        $this->bring($this->entity, "Date,Description\n2026-01-01,No accounts\n")->assertUnprocessable()
            ->assertJsonPath('problems', ['no_such_column:account_code', 'no_such_column:account_type', 'no_such_column:debit', 'no_such_column:credit']);
        $this->bring($this->entity, self::HEADINGS."\n")->assertUnprocessable()->assertJsonPath('problems', ['nothing_in_it:file']);
        $this->bring($this->entity, 'PK not really a workbook', 'books.xlsx')->assertUnprocessable()->assertJsonPath('problems', ['not_a_table:file']);
        $this->bring($this->entity, $this->sales(), 'books.php')->assertUnprocessable()->assertJsonPath('problems', ['not_a_table:file']);
    }

    #[Test]
    public function a_workbook_says_the_same_as_a_file_and_arabic_headings_are_read(): void
    {
        $this->booksAreKeptIn($this->entity);
        $path = (string) tempnam(sys_get_temp_dir(), 'books');
        $writer = new Writer;
        $writer->openToFile($path);

        foreach ([
            ['التاريخ', 'رمز الحساب', 'نوع الحساب', 'مدين', 'دائن', 'ملاحظة لا تخص أحدا'],
            [new \DateTimeImmutable('2026-01-05'), '4000', 'إيراد', '', 1000.25, 'x'],
            ['2026-02-10', '6000', 'مصروف', 250, null, ''],
        ] as $row) {
            $writer->addRow(Row::fromValuesWithStyles($row, null, [(new Style)->setFormat('yyyy-mm-dd')]));
        }

        $writer->close();
        $read = $this->bring($this->entity, (string) file_get_contents($path), 'books.xlsx')->assertCreated()->json('data');
        unlink($path);

        $this->assertSame(['read' => 2, 'new' => 2, 'repeated' => 0, 'refused' => 0], $read['rows']);
        // The amounts as the sheet shows them, and the company's own currency where the file has none.
        $this->assertSame([['2026-01-05', '0.0000', '1000.2500', 'AED'], ['2026-02-10', '250.0000', '0.0000', 'AED']], array_map(
            static fn (array $line): array => [$line['date'], $line['debit'], $line['credit'], $line['currency']], $read['lines'],
        ));
    }

    #[Test]
    public function currencies_are_never_added_and_an_entry_is_never_another_companys(): void
    {
        $this->booksAreKeptIn($this->entity);
        $this->booksAreKeptIn($this->second);
        $import = $this->taken($this->entity, $this->sales()."2026-02-11,INV-9,4000,Sales,income,Abroad,,300,USD\n");
        $this->taken($this->second, self::HEADINGS."\n2026-01-09,Z-1,4000,Sales,income,Theirs,,77777,AED\n");

        $this->assertSame([['AED', '1500.25'], ['USD', '300.00']], array_map(
            fn (array $books): array => [$books['currency'], $this->figure($books['income'])], $this->ownBooks()['currencies'],
        ));

        // A file says nothing about whose it is, and a request that says so is not listened to.
        $given = $this->actingAs($this->clerk)->post($this->entityUrl($this->entity, 'books'), [
            'file' => UploadedFile::fake()->createWithContent('more.csv', self::HEADINGS."\n2026-04-01,Q,4000,Sales,income,Mine,,1,AED\n"),
            'legal_entity_id' => $this->second->id,
        ])->assertCreated()->json('data.id');
        $this->assertSame((int) $this->entity->id, (int) LegalAccountingImport::query()->withoutGlobalScopes()->findOrFail($given)->legal_entity_id);

        // And no row can be moved to another company afterwards.
        try {
            DB::transaction(fn () => DB::table('legal_accounting_entries')->where('legal_accounting_import_id', $import)->update(['legal_entity_id' => $this->second->id]));
            $this->fail('entries were moved to another company');
        } catch (QueryException $refusal) {
            $this->assertStringContainsString('stays as it was booked', $refusal->getMessage());
        }

        // A file of one company is not there under the address of another.
        $this->actingAs($this->clerk)->getJson($this->entityUrl($this->second, 'books/'.$import))->assertNotFound();
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->second, 'books/'.$import.'/close'), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], $this->second))->getJson($this->entityUrl($this->entity, 'books'))->assertNotFound();

        // Nor is an entry written for one company out of the file of another.
        $row = (array) DB::table('legal_accounting_entries')->where('legal_accounting_import_id', $import)->orderBy('id')->first();

        try {
            DB::transaction(fn () => DB::table('legal_accounting_entries')->insert(
                ['legal_entity_id' => $this->second->id, 'line' => 9_999, 'digest' => hash('sha256', 'a line of its own')] + array_diff_key($row, ['id' => true]),
            ));
            $this->fail('an entry of one company came out of the file of another');
        } catch (QueryException $refusal) {
            $this->assertStringContainsString('legal_accounting_entries_import_foreign', $refusal->getMessage());
        }
    }

    #[Test]
    public function books_are_money_and_are_opened_by_whoever_may_read_money(): void
    {
        $this->booksAreKeptIn($this->entity);
        $this->taken($this->entity, $this->sales(), ['evidence_document_id' => $this->paperOf($this->entity, 'bank_document', 'Statement of Example Partner')->id]);

        $noMoney = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], $this->entity);
        $this->actingAs($noMoney)->getJson($this->entityUrl($this->entity, 'books'))->assertForbidden();
        $profile = $this->actingAs($noMoney)->getJson($this->entityUrl($this->entity, 'twin'))->assertOk();
        $this->assertSame(['withheld', []], [$profile->json('data.position.own_books.state'), $profile->json('data.position.own_books.currencies')]);

        $reader = $this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], $this->entity);
        $read = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'books'))->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        // The paper behind a file can name a party, and is titled only to whoever may read who they are.
        $this->assertSame([null, true], [$read['document']['title'], $read['document']['title_masked']]);
        $names = $this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], $this->entity);
        $this->assertSame('Statement of Example Partner', $this->actingAs($names)->getJson($this->entityUrl($this->entity, 'books/'.$read['id']))->json('data.document.title'));
        $this->actingAs($reader)->post($this->entityUrl($this->entity, 'books'), [])->assertForbidden();

        // What is in the books is not in the trail of who did what.
        $this->assertStringNotContainsString('1500.25', (string) AuditLog::query()->get()->toJson());
        $this->assertStringNotContainsString('Cable', (string) AuditLog::query()->get()->toJson());
    }

    #[Test]
    public function somebody_says_where_the_books_are_kept_before_any_are_taken_in(): void
    {
        $id = $this->bring($this->entity, $this->sales())->assertCreated()->json('data.id');
        $this->bookStep($this->clerk, $this->entity, $id, 'hand-in')->assertUnprocessable()->assertJsonPath('problems', ['say_where_the_books_are_first:import']);
        $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books'))->assertJsonPath('meta.source', null);

        $this->booksAreKeptIn($this->entity);
        $source = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'books'))->json('meta.source');
        // That it is on record is enough to go on. With whom the books are is told to whoever may read it on the company's page.
        $this->assertSame([null, null, true], [$source['label'], $source['kind'], $source['masked']]);
        $told = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::FINANCE_VIEW], $this->entity);
        $source = $this->actingAs($told)->getJson($this->entityUrl($this->entity, 'books'))->assertOk()->json('meta.source');
        $this->assertSame(['Example ledger', 'import', false], [$source['label'], $source['kind']['key'], $source['masked']]);
        $this->bookStep($this->clerk, $this->entity, $id, 'hand-in')->assertOk();
    }

    #[Test]
    public function every_reason_a_file_is_sent_back_for_is_a_sentence_in_both_languages(): void
    {
        $codes = [];

        foreach ([...glob(app_path('Domain/Legal/Books/*.php')) ?: [], app_path('Http/Controllers/Api/V1/Legal/EntityBooksController.php'), ...glob(app_path('Http/Controllers/Api/V1/Legal/Book[CR]*Controller.php')) ?: []] as $file) {
            preg_match_all("/'([a-z][a-z_]+):(?:[a-z_]+)?'/", (string) file_get_contents($file), $found);
            $codes = [...$codes, ...$found[1]];
        }

        $this->assertGreaterThan(15, count(array_unique($codes)));

        foreach (['en', 'ar'] as $locale) {
            $this->assertSame([], array_values(array_diff(array_unique($codes), array_keys(trans('legal_books.problems', [], $locale)))), 'no words in '.$locale);
            $this->assertSame(EntriesFile::columns(), array_keys(trans('legal_books.columns', [], $locale)));
            $this->assertSame(LegalAccountingEntry::TYPES, array_keys(trans('legal_books.types', [], $locale)));
        }
    }

    private function booksAreKeptIn(LegalEntity $entity): void
    {
        $this->factOn($entity, 'accounting_source', ['label' => 'Example ledger', 'kind' => 'import']);
        $this->factOn($entity, 'fiscal_period', ['start_month' => 1, 'start_day' => 1]);
    }

    private function sales(): string
    {
        return self::HEADINGS."\n".
            "2026-01-05,INV-1,1100,Receivables,asset,Cable,1500.25,,AED\n".
            "2026-01-05,INV-1,4000,Sales,income,Cable,,1500.25,AED\n".
            "2026-02-10,BILL-1,6000,Rent,expense,Office,250,,AED\n".
            "2026-02-10,BILL-1,2100,Payables,liability,Office,,250,AED\n";
    }

    /** @param  array<string, mixed>  $more */
    private function bring(LegalEntity $entity, string $content, string $name = 'books.csv', array $more = []): TestResponse
    {
        return $this->actingAs($this->clerk)->post($this->entityUrl($entity, 'books'), ['file' => UploadedFile::fake()->createWithContent($name, $content), ...$more], ['Accept' => 'application/json']);
    }

    /** @param  array<string, mixed>  $more */
    private function taken(LegalEntity $entity, string $content, array $more = []): int
    {
        $id = (int) $this->bring($entity, $content, more: $more)->assertCreated()->json('data.id');
        $this->passed($entity, $id);

        return $id;
    }

    private function passed(LegalEntity $entity, int $id): void
    {
        $this->bookStep($this->clerk, $entity, $id, 'hand-in')->assertOk();
        $this->pass($entity, $id);
    }

    /** @return array<string, mixed> */
    private function ownBooks(): array
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'twin'))->assertOk()->json('data.position.own_books');
    }

    /** @param  array<string, mixed>  $metric */
    private function figure(array $metric): ?string
    {
        return $metric['value'] ?? null;
    }

    /** @return array<string, int> */
    private function mirrored(): array
    {
        $counts = [];

        foreach (['invoices', 'accounting_entries', 'accounting_entry_lines', 'accounting_accounts', 'companies', 'partners'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
