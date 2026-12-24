<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\AuditLog;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * An entry typed one at a time into the books of a company that is not on Odoo: it counts at once,
 * nobody changes it, and a mistake is undone by a second entry that says why.
 */
final class TypedEntriesTest extends TestCase
{
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const SALE = [
        'entry_date' => '2026-02-03', 'amount' => '1250.50', 'description' => 'Consulting', 'source_note' => 'Receipt 12',
        'debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => 'Fees', 'credit_type' => 'income', 'credit_code' => '4000',
    ];

    private LegalEntity $entity;

    private LegalEntity $second;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-06-20 10:00:00');
        $this->seedPermissions();
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting', 'formation_date' => '2026-01-10']);
        $this->second = $this->entityOf(null, ['name' => 'Example Components']);
        $this->clerk = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, ...self::KEEPS_OWN_BOOKS], $this->entity, $this->second);
    }

    #[Test]
    public function an_entry_counts_once_two_others_have_passed_it_and_a_second_one_undoes_it(): void
    {
        $written = $this->book(self::SALE)->assertCreated();
        $entry = $written->json('data');
        $this->assertSame(['1250.5000', 'AED', 'Bank', '4000', 'draft', false], [$entry['amount'], $entry['currency'], $entry['debit']['name'], $entry['credit']['code'], $entry['state'], $entry['may']['reverse']]);
        // A draft is in no figure and in no list of what is booked.
        $this->assertSame(['unknown', null, null], $this->february());
        $this->counted($written, $this->clerk);
        $this->assertSame(['booked', '1250.50', '0.00'], $this->february());
        // The next entry is offered both of its accounts, and told how many there are.
        $offered = $this->reading('books/months')->json('meta');
        $this->assertSame([['Bank', 'Fees'], 2], [array_column($offered['accounts'], 'name'), $offered['accounts_in_all']]);

        $reverse = $this->entityUrl($this->entity, 'books/entries/'.$entry['id'].'/reverse');
        $this->actingAs($this->clerk)->postJson($reverse)->assertUnprocessable()->assertJsonPath('problems', ['missing:reason']);
        $this->actingAs($this->clerk)->postJson($reverse, ['reason' => 'x', 'entry_date' => '2026-02-02'])->assertUnprocessable()->assertJsonPath('problems', ['before_the_entry:entry_date']);
        $undone = $this->actingAs($this->clerk)->postJson($reverse, ['reason' => 'The customer never paid'])->assertCreated();
        // It is asked for, and undoes nothing until somebody else has said yes.
        $this->assertSame(['booked', '1250.50', '0.00'], $this->february());
        $undone = $this->counted($undone, $this->clerk)->json('data');

        $this->assertSame(['Fees', 'Bank', $entry['id']], [$undone['debit']['name'], $undone['credit']['name'], $undone['reverses']['id']]);
        $this->assertSame(['booked', '0.00', '0.00'], $this->february());
        // Once, and never the reversal itself. Both stay to be read.
        $this->actingAs($this->clerk)->postJson($reverse, ['reason' => 'Again'])->assertUnprocessable()->assertJsonPath('problems', ['already_reversed:import']);
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/entries/'.$undone['id'].'/reverse'), ['reason' => 'x'])
            ->assertUnprocessable()->assertJsonPath('problems', ['a_reversal_stays:import']);
        $this->assertSame([$undone['id'], $entry['id']], array_column($this->reading('books/entries', 'month=2026-02')->json('data.entries'), 'id'));

        // Taking it away is not a way round that, on the route of the files or in the database.
        $this->bookStep($this->bookPerson(Permissions::BOOKS_APPROVE, $this->entity), $this->entity, $entry['id'], 'withdraw', ['reason' => 'x'])
            ->assertUnprocessable()->assertJsonPath('problems', ['a_typed_entry_is_reversed:import']);

        foreach (['update' => ['debit' => '9'], 'delete' => null] as $act => $with) {
            try {
                DB::transaction(static fn () => DB::table('legal_accounting_entries')->where('legal_accounting_import_id', $entry['id'])->{$act}(...($with === null ? [] : [$with])));
                $this->fail('a booked line took an '.$act);
            } catch (QueryException $refusal) {
                $this->assertStringContainsString('stays as it was booked', $refusal->getMessage());
            }
        }
    }

    #[Test]
    public function an_entry_that_does_not_stand_up_is_refused_with_every_reason(): void
    {
        $this->book([])->assertUnprocessable()->assertJsonPath('problems', [
            'missing:entry_date', 'missing:amount', 'say_what_it_rests_on:source_note',
            'missing:debit_name', 'missing:debit_type', 'missing:credit_name', 'missing:credit_type',
        ]);
        $this->book(['entry_date' => '2026-06-21', 'amount' => '1.255'] + self::SALE)->assertUnprocessable()
            ->assertJsonPath('problems', ['not_here_yet:entry_date', 'more_decimals_than_the_currency_has:amount']);
        $this->book(['credit_name' => 'BANK', 'credit_type' => 'asset', 'credit_code' => null] + self::SALE)->assertUnprocessable()->assertJsonPath('problems', ['same_account_twice:credit_name']);

        $this->counted($this->book(self::SALE), $this->clerk);
        // One account is of one kind, and one receipt is most often one entry.
        $this->book(['amount' => '5', 'credit_type' => 'liability'] + self::SALE)->assertUnprocessable()->assertJsonPath('problems', ['this_account_is_of_another_kind:credit_type']);
        $this->book(self::SALE)->assertUnprocessable()->assertJsonPath('problems', ['already_here:again']);
        $this->book(['again' => true] + self::SALE)->assertCreated();

        // A paper of another company is not one this can rest on, and is not said to exist.
        $theirs = $this->paperOf($this->second, 'bank_document', 'Statement');
        $this->book(['amount' => '7', 'source_note' => null, 'evidence_document_id' => $theirs->id] + self::SALE)
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:evidence_document_id']);
    }

    #[Test]
    public function books_are_written_by_whoever_may_and_never_across_companies(): void
    {
        $id = $this->counted($this->book(self::SALE), $this->clerk)->json('data.id');

        $reader = $this->granted([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], $this->entity);
        $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'books/months'))->assertOk();
        $this->actingAs($reader)->postJson($this->entityUrl($this->entity, 'books/entries'), self::SALE)->assertForbidden();
        $this->actingAs($reader)->postJson($this->entityUrl($this->entity, 'books/quiet-months'), ['from' => '2026-03', 'source_note' => 'x'])->assertForbidden();

        // Keeping the record of a company is not keeping its books, and neither is reading every figure of it.
        $noMoney = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, ...self::READS_OWN_BOOKS], $this->entity);
        $this->actingAs($noMoney)->postJson($this->entityUrl($this->entity, 'books/entries'), self::SALE)->assertForbidden();

        // Under the address of another company the entry is not there, and nothing of it is said.
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->second, 'books/entries/'.$id.'/reverse'), ['reason' => 'x'])->assertNotFound();
        $this->assertSame([], $this->actingAs($this->clerk)->getJson($this->entityUrl($this->second, 'books/entries', 'month=2026-02'))->json('data.entries'));
        $stranger = $this->granted([Permissions::LEGAL_VIEW, ...self::KEEPS_OWN_BOOKS], $this->second);
        $this->actingAs($stranger)->postJson($this->entityUrl($this->entity, 'books/entries'), self::SALE)->assertNotFound();
        $this->assertSame(1, LegalAccountingImport::query()->withoutGlobalScopes()->count());

        // The trail says that it was booked. What was booked is said in the books.
        $trail = AuditLog::query()->where('action', 'legal.books.entry_typed')->sole();
        $this->assertSame((int) $this->entity->id, (int) $trail->legal_entity_id);
        self::assertFigureNowhere('1250', $trail->toJson());
        $this->assertStringNotContainsString('Consulting', $trail->toJson());
    }

    /** A month's income and what is left of it ask for what the same report asks for. The entries ask for a right of their own. */
    #[Test]
    public function expenses_and_single_entries_open_with_what_the_same_reports_ask_for(): void
    {
        $this->factOn($this->entity, 'fiscal_period', ['start_month' => 1, 'start_day' => 1]);
        $this->counted($this->book(self::SALE), $this->clerk);
        $salary = $this->counted($this->book(['entry_date' => '2026-02-20', 'amount' => '777.00', 'description' => 'Salary of the manager', 'debit_name' => 'Salaries', 'debit_type' => 'expense', 'debit_code' => null,
            'credit_name' => 'Bank', 'credit_type' => 'asset', 'credit_code' => null] + self::SALE), $this->clerk)->json('data.id');
        $this->assertSame(['booked', '1250.50', '777.00'], $this->february());
        $this->assertCount(2, $this->reading('books/entries', 'month=2026-02')->json('data.entries'));

        // Whoever may read money and no more has the income of a month, and is told what the rest takes.
        $reader = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::FINANCE_VIEW], $this->entity);
        $ask = fn (string $path, string $query = ''): TestResponse => $this->actingAs($reader)->getJson($this->entityUrl($this->entity, $path, $query))->assertOk();
        $needs = ['not_permitted', Permissions::FINANCE_VIEW_EXPENSES];
        $reads = ['not_permitted', Permissions::BOOKS_VIEW_STATEMENTS];
        $said = static fn (?array $why): array => [$why['reason'] ?? null, $why['meta']['permission'] ?? null];

        $months = $ask('books/months');
        $february = collect($months->json('data'))->firstWhere('month', '2026-02');
        $this->assertSame('1250.50', $february['income']['value']);
        $this->assertSame([null, 'not_permitted'], [$february['expenses']['value'] ?? null, $february['expenses']['reason']]);
        $this->assertSame([$needs, $reads, [], true], [$said($months->json('meta.why_no_expenses')), $said($months->json('meta.why_no_entries')), $months->json('meta.accounts'), $months->json('meta.has_entries')]);

        $entries = $ask('books/entries', 'month=2026-02')->json('data');
        $this->assertSame([[], [], $reads], [$entries['entries'], $entries['lines'], $said($entries['why_not'])]);
        $checks = $ask('books/checks')->json('data');
        $this->assertSame([[], false, $reads], [$checks['findings'], $checks['clean'], $said($checks['why_not'])]);
        $twin = $ask('twin')->json('data.position.own_books.currencies.0');
        $this->assertSame(['1250.50', 'not_permitted', 'not_permitted'], [$twin['income']['value'], $twin['expenses']['reason'], $twin['net']['reason']]);

        foreach ([$months, $ask('books/entries', 'month=2026-02'), $ask('books/checks')] as $answer) {
            self::assertFigureNowhere('777', $answer->getContent());
            $this->assertStringNotContainsString('Salar', $answer->getContent());
        }

        // And nobody writes in them for reading money, or undoes and puts away what they may not read.
        $this->actingAs($reader)->postJson($this->entityUrl($this->entity, 'books/entries'), self::SALE)->assertForbidden();
        $this->actingAs($reader)->postJson($this->entityUrl($this->entity, 'books/entries/'.$salary.'/reverse'), ['reason' => 'x'])->assertNotFound();
        $this->callAs($reader, 'POST', $this->entityUrl($this->entity, 'books/'.$salary.'/withdraw'), ['reason' => 'x'])->assertForbidden();
        $this->assertSame(2, LegalAccountingImport::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_month_is_nought_only_once_somebody_has_said_so(): void
    {
        $this->counted($this->book(self::SALE), $this->clerk);
        $this->assertSame(['2026-06' => 'running', '2026-05' => 'unknown', '2026-04' => 'unknown', '2026-03' => 'unknown', '2026-02' => 'booked', '2026-01' => 'unknown'], $this->states());

        $say = fn (array $said): TestResponse => $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/quiet-months'), $said);
        $say(['from' => '2026-03'])->assertUnprocessable()->assertJsonPath('problems', ['say_what_it_rests_on:source_note']);
        $say(['from' => '2026-02', 'until' => '2026-03', 'source_note' => 'x'])->assertUnprocessable()->assertJsonPath('problems', ['something_was_booked_then:from']);
        $say(['from' => '2026-05', 'until' => '2026-06', 'source_note' => 'x'])->assertUnprocessable()->assertJsonPath('problems', ['that_month_is_not_over:until']);

        $word = $say(['from' => '2026-03', 'until' => '2026-05', 'source_note' => 'The shop was closed'])->assertCreated();
        $this->assertSame('unknown', $this->states()['2026-03']);
        $word = $this->counted($word, $this->clerk)->json('data.id');
        $this->assertSame(['quiet', 'quiet', 'quiet'], array_values(array_intersect_key($this->states(), ['2026-05' => 1, '2026-04' => 1, '2026-03' => 1])));

        // An entry that turns up later is what happened, and the word gives way to it.
        $this->counted($this->book(['entry_date' => '2026-04-02', 'amount' => '10'] + self::SALE), $this->clerk);
        $this->assertSame('booked', $this->states()['2026-04']);

        $this->bookStep($this->bookPerson(Permissions::BOOKS_APPROVE, $this->entity), $this->entity, $word, 'withdraw', ['reason' => 'It was open in May'])->assertOk();
        $this->assertSame(['unknown', 'booked', 'unknown'], array_values(array_intersect_key($this->states(), ['2026-05' => 1, '2026-04' => 1, '2026-03' => 1])));
    }

    /** The same receipt can be typed and stand in the accountant's file as well. Nobody finds that out for the reader. */
    #[Test]
    public function a_file_over_days_with_typed_entries_says_how_many_there_are(): void
    {
        $this->factOn($this->entity, 'accounting_source', ['label' => 'Example ledger', 'kind' => 'import']);
        $this->counted($this->book(self::SALE), $this->clerk);
        $file = "Date,Reference,Account code,Account name,Account type,Description,Debit,Credit,Currency\n2026-02-01,A,1100,Bank account,asset,x,5,,AED\n2026-02-28,A,4000,Fees,income,x,,5,AED\n";

        $read = $this->actingAs($this->clerk)->post($this->entityUrl($this->entity, 'books'), ['file' => UploadedFile::fake()->createWithContent('books.csv', $file)], ['Accept' => 'application/json'])->assertCreated();
        $read->assertJsonPath('data.typed_entries', 1);
        $this->assertSame(2, LegalAccountingEntry::query()->withoutGlobalScopes()->accepted()->count());
    }

    /** @param  array<string, mixed>  $said */
    private function book(array $said): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/entries'), $said);
    }

    private function reading(string $path, string $query = ''): TestResponse
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, $path, $query))->assertOk();
    }

    /** @return array{0: string, 1: ?string, 2: ?string} */
    private function february(): array
    {
        $month = collect($this->reading('books/months')->json('data'))->firstWhere('month', '2026-02');

        return [$month['state'], $month['income']['value'] ?? null, $month['expenses']['value'] ?? null];
    }

    /** @return array<string, string> */
    private function states(): array
    {
        return array_column($this->reading('books/months')->json('data'), 'state', 'month');
    }
}
