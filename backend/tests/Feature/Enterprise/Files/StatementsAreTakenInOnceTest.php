<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Files;

use App\Domain\Connect\Files\ImportRefused;
use App\Models\ConnectImport;
use App\Models\ConnectImportRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesWorld;
use Tests\TestCase;

final class StatementsAreTakenInOnceTest extends TestCase
{
    use FilesWorld;
    use RefreshDatabase;

    private const JANUARY = [['2026-01-05', '100.500', 'A1'], ['2026-01-12', '-20.250', 'A2'], ['2026-01-20', '7.000', '']];

    /** The last week of January and the first of February: two of its movements stood in the statement before. */
    private const OVERLAP = [['2026-01-20', '7.000', ''], ['2026-02-02', '-5.000', 'B1']];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('premier.exports.disk', 'local'));
        $this->openTheEnterprise();
    }

    #[Test]
    public function a_statement_is_looked_at_first_and_then_its_movements_and_its_balance_stand(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->bring($source, 'january.sta', self::january());

        self::assertSame([ConnectImport::LOOKED, []], [$import->state, self::codes($import)]);
        self::assertSame([], $this->standing($source, 'movements'), 'looking takes nothing in');
        self::assertSame(['2026-01-05', '2026-01-31', '0300'], [$import->covers_from->toDateString(), $import->covers_to->toDateString(), $import->account_hint]);
        self::assertStringNotContainsString('0100200300', (string) json_encode($import->getAttributes()), 'the number of the account is nowhere');

        $import = $this->takeFile($source, $import);

        self::assertSame([ConnectImport::TAKEN, 4, 4, 0, 0], [$import->state, $import->rows_read, $import->rows_fresh, $import->rows_same, $import->rows_refused]);
        self::assertSame([['2026-01-05', '100.500000', 'KWD'], ['2026-01-12', '-20.250000', 'KWD'], ['2026-01-20', '7.000000', 'KWD']], array_map(static fn (object $one): array => [$one->booked_on, $one->amount, $one->currency], $this->standing($source, 'movements')));
        self::assertSame([['booked', '187.250000']], array_map(static fn (object $one): array => [$one->kind, $one->amount], $this->standing($source, 'balances')));
        self::assertNull($import->file_path);
        self::assertSame([], Storage::disk(config('premier.exports.disk', 'local'))->allFiles(), 'the file is gone once it is in');
    }

    #[Test]
    public function two_statements_that_share_a_week_bring_each_movement_once_whichever_comes_first(): void
    {
        $sorted = [];

        foreach ([[self::january(), self::february()], [self::february(), self::january()]] as $at => $order) {
            $source = $this->fileSource($at === 0 ? $this->ours : $this->ownBooks);

            foreach ($order as $contents) {
                $this->takeFile($source, $this->bring($source, 'statement.sta', $contents));
            }

            $sorted[$at] = array_map(static fn (object $one): array => [$one->key, $one->amount], $this->standing($source, 'movements'));
            self::assertCount(4, $sorted[$at]);
        }

        sort($sorted[0]);
        sort($sorted[1]);
        self::assertSame($sorted[0], $sorted[1]);
    }

    #[Test]
    public function the_same_file_is_not_taken_twice_unless_it_was_taken_back(): void
    {
        $source = $this->fileSource($this->ours);
        $first = $this->takeFile($source, $this->bring($source, 'january.sta', self::january()));
        $again = $this->bring($source, 'january (2).sta', self::january());

        self::assertContains('brought_before', self::codes($again));
        $this->assertRefused('something_stops_it', fn () => $this->takeFile($source, $again));

        $undone = $this->undoFile($source, $first);
        self::assertSame([ConnectImport::UNDONE, 4], [$undone->state, $undone->rows_gone]);
        self::assertSame([], $this->standing($source, 'movements'));

        $taken = $this->takeFile($source, $this->bring($source, 'january.sta', self::january()));
        self::assertSame([ConnectImport::TAKEN, 4], [$taken->state, $taken->rows_fresh]);
        self::assertCount(3, $this->standing($source, 'movements'), 'what was undone and is brought again stands again');
    }

    #[Test]
    public function taking_a_statement_back_leaves_what_another_one_says_too(): void
    {
        $source = $this->fileSource($this->ours);
        $january = $this->takeFile($source, $this->bring($source, 'january.sta', self::january()));
        $february = $this->takeFile($source, $this->bring($source, 'february.sta', self::february()));

        self::assertSame(1, $this->undoFile($source, $january)->undone_by === $this->owner->id ? 1 : 0);
        self::assertSame(['7.000000', '-5.000000'], array_column($this->standing($source, 'movements'), 'amount'));
        $this->undoFile($source, $february);
        self::assertSame([], $this->standing($source, 'movements'));
    }

    #[Test]
    public function a_balance_that_does_not_fit_is_taken_only_by_somebody_who_says_why(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->bring($source, 'january.sta', self::mt940('2026-01-01', '100.000', '2026-01-31', '190.000', self::JANUARY));

        self::assertSame(['does_not_fit'], self::codes($import));
        self::assertSame(['2.750', 'KWD'], [$import->found['findings'][0]['with']['difference'], $import->found['findings'][0]['with']['currency']]);
        $this->assertRefused('without_a_reason', fn () => $this->takeFile($source, $import, ' '));
        self::assertSame(ConnectImport::TAKEN, $this->takeFile($source, $import)->state);
        self::assertDatabaseHas('audit_logs', ['action' => 'enterprise.files.taken', 'subject_id' => $import->id]);
    }

    #[Test]
    public function a_gap_between_two_statements_is_told_from_their_balances(): void
    {
        $source = $this->fileSource($this->ours);
        $this->takeFile($source, $this->bring($source, 'january.sta', self::january()));
        $next = $this->bring($source, 'march.sta', self::mt940('2026-03-01', '150.000', '2026-03-31', '151.000', [['2026-03-05', '1.000', 'C1']]));

        self::assertSame(['does_not_go_on'], self::codes($next));
    }

    #[Test]
    public function a_statement_of_another_account_does_not_get_into_this_one(): void
    {
        $source = $this->fileSource($this->ours);
        $this->takeFile($source, $this->bring($source, 'january.sta', self::january()));
        $other = $this->bring($source, 'other.sta', self::mt940('2026-02-01', '0.000', '2026-02-28', '1.000', [['2026-02-05', '1.000', 'Z1']], '7777766666'));

        self::assertContains('another_account', self::codes($other));
        $this->assertRefused('something_stops_it', fn () => $this->takeFile($source, $other));
    }

    #[Test]
    public function two_companies_with_the_same_account_never_hear_of_each_other(): void
    {
        [$ours, $theirs] = [$this->fileSource($this->ours), $this->fileSource($this->theirs)];
        $one = $this->takeFile($ours, $this->bring($ours, 'january.sta', self::january()));
        $two = $this->bring($theirs, 'january.sta', self::january());

        self::assertSame([], self::codes($two), 'nothing says that somebody else has it');
        self::assertNotSame($one->account_digest, $two->account_digest);
        $this->takeFile($theirs, $two);
        $this->undoFile($theirs, $two);
        self::assertCount(3, $this->standing($ours, 'movements'));
        self::assertSame(1, $this->inCompany($this->ours, $this->owner, static fn (): int => ConnectImport::query()->count()));
        self::assertSame([$ours->id], $this->inCompany($this->ours, $this->owner, static fn (): array => ConnectImportRow::query()->distinct()->pluck('connect_source_id')->all()));
    }

    #[Test]
    public function what_was_still_to_come_and_never_came_goes_with_the_next_statement(): void
    {
        $this->travelTo('2027-02-10 09:00:00');
        $source = $this->fileSource($this->ours);
        $camt = (string) file_get_contents(base_path('tests/Fixtures/enterprise/files/statement.camt053.xml'));
        $taken = $this->takeFile($source, $this->bring($source, 'statement.xml', $camt));
        $pending = DB::table('fabric_movements')->where('legal_entity_id', $this->ours->id)->where('state', 'pending')->count();

        self::assertSame(ConnectImport::TAKEN, $taken->state);
        self::assertGreaterThan(0, $pending);
        // Made a day later, without the entry that was only announced.
        $later = (string) preg_replace('#<Ntry>(?:(?!</Ntry>).)*PDNG.*?</Ntry>#s', '', $camt);
        $later = (string) preg_replace_callback('#<CreDtTm>(\d{4}-\d{2}-\d{2})#', static fn (array $on): string => '<CreDtTm>'.date('Y-m-d', strtotime($on[1].' +1 day')), $later);
        $this->takeFile($source, $this->bring($source, 'later.xml', $later));

        self::assertSame(0, DB::table('fabric_movements')->where('legal_entity_id', $this->ours->id)->where('state', 'pending')->whereNull('gone_at')->count());
    }

    private static function january(): string
    {
        return self::mt940('2026-01-01', '100.000', '2026-01-31', '187.250', self::JANUARY);
    }

    private static function february(): string
    {
        return self::mt940('2026-01-20', '180.250', '2026-02-03', '182.250', self::OVERLAP, number: '2');
    }

    private function assertRefused(string $why, callable $ask): void
    {
        try {
            $ask();
            self::fail('it was not refused');
        } catch (ImportRefused $refused) {
            self::assertSame([$why], $refused->problems);
        }
    }
}
