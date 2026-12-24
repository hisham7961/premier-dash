<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Tax\PostedTaxLines;
use App\Domain\Legal\Tax\TradeLines;
use App\Models\Company;
use App\Providers\Legal\BooksReadTogether;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * Several books read at once: each is given what it would have been given alone, and nothing of another.
 *
 * In June the first company sold for 100 and 200 with 5 and 10 of tax and bought for 40 with 2. The
 * second sold for 700 with 35, on a document whose tax line is missing.
 */
final class BooksReadTogetherTest extends TestCase
{
    use RefreshDatabase;

    private const JUNE = ['2026-06-01', '2026-06-30'];

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();
        [, $this->first, $this->second] = $this->seedCompanies();

        $books = (new MirroredBooks($this->first, 100_000))->readEverything();
        $books->invoice('A/1', '2026-06-03', ['untaxed' => '100.000', 'tax' => '5.000']);
        $books->invoice('A/2', '2026-06-20', ['untaxed' => '200.000', 'tax' => '10.000']);
        $books->bill('B/1', '2026-06-05', ['untaxed' => '40.000', 'tax' => '2.000']);
        (new MirroredBooks($this->second, 200_000))->readEverything()
            ->invoice('C/1', '2026-06-03', ['untaxed' => '700.000', 'tax' => '35.000', 'tax_line' => false]);
    }

    #[Test]
    public function each_set_of_books_is_given_its_own_rows_of_one_reading(): void
    {
        $first = [(int) $this->first->id];
        $second = [(int) $this->second->id];
        $alone = [$this->asked($first), $this->asked($second)];

        self::assertSame([['100', '5'], ['200', '10']], $alone[0]['sold']);
        self::assertSame([['40', '2']], $alone[0]['bought']);
        self::assertSame(['300', 0], [$alone[0]['trade'], $alone[0]['missing']]);
        self::assertSame([], $alone[1]['sold']);
        self::assertSame(['700', 1], [$alone[1]['trade'], $alone[1]['missing']]);

        DB::enableQueryLog();
        $together = BooksReadTogether::during([...$first, ...$second], fn (): array => [$this->asked($first), $this->asked($second)]);
        $documents = array_filter(DB::getQueryLog(), static fn (array $one): bool => str_contains($one['query'], 'invoice'));

        self::assertSame($alone, $together);
        self::assertCount(4, $documents, 'the second is answered from what was read for the first');
    }

    #[Test]
    public function books_nobody_named_are_read_by_themselves_and_nothing_is_kept_afterwards(): void
    {
        $first = [(int) $this->first->id];
        $second = [(int) $this->second->id];

        self::assertSame('700', BooksReadTogether::during($first, fn (): string => $this->asked($second)['trade']));
        self::assertSame('300', BooksReadTogether::during([...$first, ...$second], fn (): string => $this->asked($first)['trade']));

        DB::table('invoice_items')->where('company_id', $this->first->id)->update(['removed_at' => now()]);
        self::assertSame('0', BooksReadTogether::during([...$first, ...$second], fn (): string => $this->asked($first)['trade']));
    }

    /**
     * @param  list<int>  $companies
     * @return array{trade: string, sold: list<array{0: string, 1: string}>, bought: list<array{0: string, 1: string}>, missing: int}
     */
    private function asked(array $companies): array
    {
        $plain = static fn (mixed $amount): string => (string) (0 + $amount);
        $pairs = static fn ($rows): array => $rows->map(static fn (\stdClass $row): array => [$plain($row->base), $plain($row->tax)])->values()->all();
        $taxes = app(PostedTaxLines::class);

        return [
            'trade' => $plain(app(TradeLines::class)->by([], $companies, ...self::JUNE)->sum('base')),
            'sold' => $pairs($taxes->charged(true, $companies, ...self::JUNE)),
            'bought' => $pairs($taxes->onPurchases($companies, ...self::JUNE)),
            'missing' => $taxes->missing(true, $companies, ...self::JUNE),
        ];
    }
}
