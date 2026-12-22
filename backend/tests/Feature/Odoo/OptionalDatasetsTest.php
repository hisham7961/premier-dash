<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\Providers\MockOdooProvider;
use App\Domain\Odoo\Support\FixtureStore;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\SyncRunner;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\SyncOdooStep;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\DocumentPaper;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeFieldsGet;
use Tests\Support\MirroredBooks;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * The three datasets an account may do without: bank statements, their lines, and that a document
 * has a file. What of them is copied, what never is, and that an account is as healthy without them.
 *
 * Every record here is invented, and nothing here reaches an Odoo server.
 */
final class OptionalDatasetsTest extends TestCase
{
    use RefreshDatabase;

    private const STEPS = [
        'bank_statements' => 'account.bank.statement',
        'bank_statement_lines' => 'account.bank.statement.line',
        'document_papers' => 'ir.attachment',
    ];

    /** Who paid, from which account, what was written about it, and what a file is or says. */
    private const NEVER_COPIED = [
        'account.bank.statement' => ['name', 'reference', 'problem_description'],
        'account.bank.statement.line' => [
            'partner_id', 'partner_name', 'account_number', 'partner_bank_id', 'payment_ref', 'ref', 'narration', 'transaction_type', 'transaction_details',
        ],
        'ir.attachment' => [
            'name', 'description', 'mimetype', 'datas', 'raw', 'db_datas', 'index_content', 'store_fname', 'checksum', 'file_size', 'url', 'create_uid', 'company_id',
        ],
    ];

    private const NO_ONE_MAY_READ = 'Invented Payer KW00FIXTURE';

    private OdooConnection $connection;

    private Company $home;

    private Company $sister;

    private OdooConnection $elsewhere;

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->connection, $this->home, $this->sister, $this->elsewhere, $this->other] = $this->seedTwoConnections();
    }

    // ─── What is copied ───

    #[Test]
    public function what_the_bank_recorded_is_copied_and_never_who_paid(): void
    {
        $odoo = new TableOdooProvider([
            'account.bank.statement' => [self::statement(), self::statement([
                'id' => 71, 'journal_id' => false, 'date' => false, 'first_line_index' => false, 'balance_end_real' => 0.0, 'balance_end' => 100.0,
            ])],
            'account.bank.statement.line' => [self::line(), self::line([
                'id' => 501, 'amount' => -12.5, 'statement_id' => false, 'foreign_currency_id' => false, 'amount_currency' => 0.0, 'is_reconciled' => true, 'amount_residual' => 0.0,
            ])],
        ]);

        $this->succeeds($odoo, ['bank_statements', 'bank_statement_lines']);

        [$statement, $empty] = BankStatement::query()->withoutCompanyScope()->orderBy('odoo_id')->get()->all();
        self::assertEquals([$this->home->id, 9, '2026-03-31', 'KWD', '100', '300', '290'], [
            $statement->company_id, $statement->journal_odoo_id, $statement->date->toDateString(), $statement->currency_code,
            ...self::plain($statement->opening_balance, $statement->stated_balance, $statement->computed_balance),
        ]);
        self::assertEquals([null, null, null], [$empty->journal_odoo_id, $empty->date, $empty->order_key], 'A statement nobody filled in is copied as what it is.');

        [$open, $settled] = BankStatementLine::query()->withoutCompanyScope()->orderBy('odoo_id')->get()->all();
        self::assertEquals([$this->home->id, 9, 70, 900, '2026-03-04', 'KWD', 'USD', false, '200', '650', '-150'], [
            $open->company_id, $open->journal_odoo_id, $open->statement_odoo_id, $open->entry_odoo_id, $open->date->toDateString(),
            $open->currency_code, $open->foreign_currency_code, $open->is_reconciled,
            ...self::plain($open->amount, $open->amount_currency, $open->amount_residual),
        ]);
        self::assertEquals([null, null, null, true, '-12.5', '0'], [
            $settled->statement_odoo_id, $settled->foreign_currency_code, $settled->amount_currency, $settled->is_reconciled,
            ...self::plain($settled->amount, $settled->amount_residual),
        ], 'Odoo writes nought for an amount in no currency. Here it is none.');

        $this->keepsNothingPrivate($odoo);
    }

    /** On a document of the sister company, uploaded by somebody of the first. */
    #[Test]
    public function only_that_a_file_hangs_on_a_document_is_copied_with_the_company_of_the_document(): void
    {
        $sisters = new MirroredBooks($this->sister);
        $sisters->invoice('INV/1', '2026-03-01', ['odoo_id' => 900]);
        $cash = $sisters->account('asset_cash', 'Fixture bank');
        $sisters->entry('MISC/1', '2026-03-01', [[$cash, '1.00', '0'], [$cash, '0', '1.00']], ['odoo_id' => 901]);

        $odoo = new TableOdooProvider(['ir.attachment' => [
            self::file(1, 900),
            self::file(2, 901),
            self::file(3, 902),
            self::file(4, 900, ['res_model' => 'sale.order']),
            self::file(5, 900, ['res_field' => 'invoice_pdf_report_file']),
        ]]);
        $this->succeeds($odoo, ['document_papers']);

        $papers = DocumentPaper::query()->withoutCompanyScope()->orderBy('odoo_id')->get();
        self::assertEquals([[1, 900, $this->sister->id], [2, 901, $this->sister->id]], $papers->map(static fn (DocumentPaper $paper): array => [
            $paper->odoo_id, $paper->document_odoo_id, $paper->company_id,
        ])->all());
        self::assertSame('2026-03-02 08:00:00', $papers[0]->kept_since->toDateTimeString());
        $this->keepsNothingPrivate($odoo);

        // The third one's document had not come yet. The next full reading finds both.
        $sisters->invoice('INV/2', '2026-03-01', ['odoo_id' => 902]);
        $this->succeeds($odoo, ['document_papers']);
        self::assertSame([1, 2, 3], $this->copied('document_papers'));
    }

    /** Whoever adds one of these to the registry decides who may read it, and changes this list. */
    #[Test]
    public function nothing_private_is_ever_asked_of_odoo(): void
    {
        self::assertSame(array_values(self::STEPS), ModelRegistry::modelsThatMayBeLeftOut());
        self::assertSame(array_keys(self::STEPS), MapperRegistry::keysThatMayBeLeftOut());

        foreach (self::NEVER_COPIED as $model => $fields) {
            self::assertSame([], array_values(array_intersect(ModelRegistry::allFields($model), $fields)), $model);
        }
    }

    /** A version that offers only what the dataset cannot do without. */
    #[Test]
    public function what_a_server_does_not_offer_stays_unknown_and_is_not_asked_for(): void
    {
        $model = 'account.bank.statement.line';
        $required = ModelRegistry::get($model)['required'];
        OdooCapability::query()->create([
            'odoo_connection_id' => $this->connection->id, 'model' => $model, 'available' => true, 'readable' => true,
            'fields' => array_intersect_key(FakeFieldsGet::for($model), array_flip($required)), 'missing_fields' => [], 'probed_at' => now(),
        ]);
        $odoo = new TableOdooProvider([$model => [array_intersect_key(self::line(), array_flip($required))]]);

        $this->succeeds($odoo, ['bank_statement_lines']);

        self::assertEqualsCanonicalizing($required, $odoo->reads[0]['fields']);
        $line = BankStatementLine::query()->withoutCompanyScope()->sole();
        self::assertSame([null, null, null, null], [$line->entry_odoo_id, $line->order_key, $line->currency_code, $line->amount_residual]);
    }

    #[Test]
    public function two_accounts_with_the_same_ids_keep_their_own(): void
    {
        (new MirroredBooks($this->home))->invoice('INV/1', '2026-03-01', ['odoo_id' => 900]);
        (new MirroredBooks($this->other))->invoice('INV/1', '2026-03-01', ['odoo_id' => 900]);
        $holding = static fn (float $amount, float $closing): TableOdooProvider => new TableOdooProvider([
            'account.bank.statement' => [self::statement(['balance_end_real' => $closing])],
            'account.bank.statement.line' => [self::line(['amount' => $amount])],
            'ir.attachment' => [self::file(1, 900)],
        ]);

        foreach ([[$this->connection, 200.0, 300.0], [$this->elsewhere, 7.0, 8.0]] as [$connection, $amount, $closing]) {
            foreach (array_keys(self::STEPS) as $step) {
                self::assertSame('succeeded', (new SyncRunner($connection, $holding($amount, $closing)))->run($step, 'initial')->status);
            }
        }

        self::assertEquals(
            [[$this->home->id, '200', '300', 1], [$this->other->id, '7', '8', 1]],
            array_map(static fn (OdooConnection $connection): array => [
                BankStatementLine::query()->withoutCompanyScope()->where('odoo_connection_id', $connection->id)->sole()->company_id,
                ...self::plain(
                    BankStatementLine::query()->withoutCompanyScope()->where('odoo_connection_id', $connection->id)->sole()->amount,
                    BankStatement::query()->withoutCompanyScope()->where('odoo_connection_id', $connection->id)->sole()->stated_balance,
                ),
                DocumentPaper::query()->withoutCompanyScope()->where('odoo_connection_id', $connection->id)->count(),
            ], [$this->connection, $this->elsewhere]),
        );
    }

    /** It was there, and that it is gone is itself something the check has to say. */
    #[Test]
    public function what_is_deleted_in_odoo_is_marked_here_and_kept(): void
    {
        (new MirroredBooks($this->home))->invoice('INV/1', '2026-03-01', ['odoo_id' => 900]);
        $odoo = new TableOdooProvider([
            'account.bank.statement.line' => [self::line(), self::line(['id' => 501])], 'ir.attachment' => [self::file(1, 900), self::file(2, 900)],
        ]);
        $this->succeeds($odoo, ['bank_statement_lines', 'document_papers']);

        array_pop($odoo->tables['account.bank.statement.line']);
        array_pop($odoo->tables['ir.attachment']);
        $this->succeeds($odoo, ['bank_statement_lines', 'document_papers'], 'reconcile');

        self::assertSame([500], $this->copied('bank_statement_lines'));
        self::assertSame([1], $this->copied('document_papers'));
        self::assertSame([2, 2], [DB::table('bank_statement_lines')->count(), DB::table('document_papers')->count()]);
    }

    // ─── Where they are not offered ───

    /** @return array<string, array{0: string, 1: string}> */
    public static function waysNotToOfferThem(): array
    {
        return [
            'the user may not read them' => ['refused', OdooCapability::NOT_PERMITTED],
            'Odoo 19 has no such model' => ['absent', OdooCapability::NOT_INSTALLED],
            'an older Odoo has no such model' => ['absent in the words of an older Odoo', OdooCapability::NOT_INSTALLED],
            'they lack a field they cannot be copied without' => ['incomplete', OdooCapability::FIELDS_MISSING],
        ];
    }

    #[Test]
    #[DataProvider('waysNotToOfferThem')]
    public function an_account_without_them_is_as_healthy_as_it_was_and_is_not_asked_again_that_day(string $way, string $obstacle): void
    {
        $connection = $this->readyToSynchronise($this->connection);
        $health = static fn (): array => $connection->refresh()->only(['health_state', 'circuit_state', 'consecutive_failures', 'last_error']);
        $before = $health();
        $odoo = $this->odooThatDoesNotOfferThem($way);

        foreach (self::STEPS as $step => $model) {
            $job = (new SyncRunner($connection, $odoo))->run($step);
            self::assertSame('skipped', $job->status);
            self::assertStringContainsString($model, (string) $job->error_summary);
            self::assertSame($obstacle, OdooCapability::query()->where('model', $model)->sole()->obstacle());
        }

        self::assertSame([$before, 0, 0], [$health(), SyncError::query()->count(), SyncCheckpoint::query()->count()]);
        self::assertSame([], RunOdooSyncCycle::failedSteps($connection, array_keys(self::STEPS)), 'There is nothing to try again.');

        Bus::fake();
        $cycle = static fn () => (new RunOdooSyncCycle($connection->id, array_keys(self::STEPS)))->handle();
        $cycle();
        Bus::assertNothingDispatched();

        $this->travel(25)->hours();
        $cycle();
        Bus::assertChained([RunPostSyncPasses::class, SyncOdooStep::class, SyncOdooStep::class, SyncOdooStep::class]);
    }

    #[Test]
    public function the_first_import_is_finished_without_them(): void
    {
        $odoo = new TableOdooProvider(forbidden: array_values(self::STEPS));

        foreach (array_diff(MapperRegistry::keys(), array_keys(self::STEPS)) as $step) {
            self::assertNull($this->connection->refresh()->initial_sync_completed_at, $step);
            (new SyncRunner($this->connection, $odoo))->run($step, 'initial');
        }

        self::assertNotNull($this->connection->refresh()->initial_sync_completed_at);
    }

    /** Rights are asked about once a day, and can be taken away in between. */
    #[Test]
    public function a_right_taken_away_is_remembered_from_the_first_refusal_and_nothing_copied_is_lost(): void
    {
        $lines = ['account.bank.statement.line' => [self::line()]];
        $this->succeeds(new TableOdooProvider($lines), ['bank_statement_lines']);

        $job = (new SyncRunner($this->connection, new TableOdooProvider($lines, forbidden: ['account.bank.statement.line'])))->run('bank_statement_lines');

        self::assertSame(['skipped', 0, 0], [$job->status, SyncError::query()->count(), SyncCheckpoint::query()->count()]);
        self::assertSame(OdooCapability::NOT_PERMITTED, OdooCapability::query()->where('model', 'account.bank.statement.line')->sole()->obstacle());
        self::assertSame([500], $this->copied('bank_statement_lines'));

        // Given back, it is read from its beginning and not from where it had stopped.
        OdooCapability::query()->delete();
        $again = new TableOdooProvider($lines);
        $this->succeeds($again, ['bank_statement_lines'], 'incremental');
        self::assertSame([['write_date', '<=']], array_map(static fn (array $leaf): array => array_slice($leaf, 0, 2), $again->reads[0]['domain']));
    }

    /** That refusal is wrong for every dataset, so it has to be seen. */
    #[Test]
    public function being_refused_because_of_the_companies_is_still_a_failure(): void
    {
        $odoo = $this->createStub(OdooProvider::class);
        $odoo->method('fieldsGet')->willReturnCallback(static fn (string $model): array => FakeFieldsGet::for($model));
        $odoo->method('checkAccessRights')->willReturn(true);
        $odoo->method('searchRead')->willThrowException(new OdooPermissionException('Not in these companies.', ['category' => 'company_scope']));

        $job = (new SyncRunner($this->connection, $odoo))->run('bank_statement_lines');

        self::assertSame(['failed', 1], [$job->status, SyncError::query()->count()]);
        self::assertNull(OdooCapability::query()->where('model', 'account.bank.statement.line')->sole()->obstacle());
    }

    // ─── Helpers ───

    /** @param  list<string>  $steps */
    private function succeeds(OdooProvider $odoo, array $steps, string $mode = 'initial'): void
    {
        foreach ($steps as $step) {
            $job = (new SyncRunner($this->connection, $odoo))->run($step, $mode);
            self::assertSame('succeeded', $job->status, (string) $job->error_summary);
        }
    }

    private function odooThatDoesNotOfferThem(string $way): OdooProvider
    {
        if ($way === 'refused') {
            return new TableOdooProvider(forbidden: array_values(self::STEPS));
        }

        if ($way === 'absent') {
            return new MockOdooProvider(new FixtureStore(storage_path('framework/testing/an-odoo-with-nothing-in-it')));
        }

        $odoo = $this->createStub(OdooProvider::class);
        $odoo->method('checkAccessRights')->willReturn(true);
        $odoo->method('fieldsGet')->willReturnCallback($way === 'incomplete'
            ? static fn (string $model): array => FakeFieldsGet::for($model, ['balance_end_real', 'is_reconciled', 'res_field'])
            : static fn (string $model): array => throw new OdooRequestException("Object {$model} doesn't exist", 'odoo_error'));

        return $odoo;
    }

    /** @return list<int> the ids of what is held and not marked as gone */
    private function copied(string $table): array
    {
        return DB::table($table)->where('odoo_connection_id', $this->connection->id)->whereNull('removed_at')->orderBy('odoo_id')
            ->pluck('odoo_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /** Not asked for, and not kept although this Odoo sends it unasked. */
    private function keepsNothingPrivate(TableOdooProvider $odoo): void
    {
        foreach ($odoo->reads as $read) {
            self::assertSame([], array_values(array_intersect($read['fields'], self::NEVER_COPIED[$read['model']])));
        }

        foreach (['bank_statements', 'bank_statement_lines', 'document_papers', 'sync_jobs', 'odoo_capabilities'] as $table) {
            self::assertStringNotContainsString('Invented Payer', (string) json_encode(DB::table($table)->get()), $table);
        }
    }

    /** @return list<?string> each amount without its trailing noughts */
    private static function plain(?string ...$amounts): array
    {
        return array_map(static fn (?string $amount): ?string => $amount === null ? null : (string) BigDecimal::of($amount)->strippedOfTrailingZeros(), $amounts);
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function statement(array $with = []): array
    {
        return [
            'id' => 70, 'journal_id' => [9, 'Bank'], 'company_id' => [1, 'First Company'], 'date' => '2026-03-31',
            'first_line_index' => '2026030421474836460000000500', 'currency_id' => [1, 'KWD'],
            'balance_start' => 100.0, 'balance_end_real' => 300.0, 'balance_end' => 290.0, 'write_date' => '2026-04-01 10:00:00',
            ...array_fill_keys(self::NEVER_COPIED['account.bank.statement'], self::NO_ONE_MAY_READ), ...$with,
        ];
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function line(array $with = []): array
    {
        return [
            'id' => 500, 'journal_id' => [9, 'Bank'], 'company_id' => [1, 'First Company'], 'statement_id' => [70, 'BNK1 Statement'],
            'move_id' => [900, 'BNK1/2026/00001'], 'date' => '2026-03-04', 'internal_index' => '2026030421474836460000000500',
            'amount' => 200.0, 'currency_id' => [1, 'KWD'], 'foreign_currency_id' => [2, 'USD'], 'amount_currency' => 650.0,
            'is_reconciled' => false, 'amount_residual' => -150.0, 'write_date' => '2026-03-05 10:00:00',
            ...array_fill_keys(self::NEVER_COPIED['account.bank.statement.line'], self::NO_ONE_MAY_READ), ...$with,
        ];
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function file(int $id, int $document, array $with = []): array
    {
        return [
            ...array_fill_keys(self::NEVER_COPIED['ir.attachment'], self::NO_ONE_MAY_READ),
            'id' => $id, 'res_model' => 'account.move', 'res_id' => $document, 'res_field' => false, 'company_id' => [1, 'First Company'],
            'create_date' => '2026-03-02 08:00:00', 'write_date' => '2026-03-02 08:00:00', ...$with,
        ];
    }
}
