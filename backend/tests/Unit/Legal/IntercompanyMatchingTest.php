<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\CrossBorder\IntercompanyMatching;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Which rows of two ledgers are one transaction, and what is said of the ones that are not.
 */
final class IntercompanyMatchingTest extends TestCase
{
    private int $id = 0;

    #[Test]
    public function our_number_on_their_bill_makes_the_two_one_transaction(): void
    {
        $rows = $this->match(
            [$this->row(name: 'INV/2026/0041', total: '1200')],
            [$this->row(name: 'BILL/77', reference: ' inv/2026/0041 ', total: '1200')],
        );

        self::assertCount(1, $rows);
        self::assertSame([IntercompanyMatching::BY_REFERENCE, []], [$rows[0]['basis'], $rows[0]['why']]);
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function whatCanDiffer(): iterable
    {
        yield 'the amount' => [['total' => '1190'], ['the_amounts_differ']];
        yield 'the tax alone' => [['total' => '1260', 'untaxed' => '1200'], ['only_the_tax_differs']];
        yield 'the currency' => [['currency' => 'AED'], ['the_currencies_differ']];
        yield 'a draft' => [['state' => 'draft'], ['it_is_not_posted_on_the_other_side']];
        yield 'a cancelled one' => [['state' => 'cancelled'], ['it_was_cancelled_on_the_other_side']];
        yield 'the period' => [['on' => '2027-01-04'], ['the_two_are_dated_in_different_periods']];
        yield 'two things' => [['total' => '1190', 'on' => '2027-01-04'], ['the_amounts_differ', 'the_two_are_dated_in_different_periods']];
    }

    /**
     * @param  array<string, mixed>  $theirs
     * @param  list<string>  $why
     */
    #[Test]
    #[DataProvider('whatCanDiffer')]
    public function two_ends_that_differ_are_still_one_transaction_and_say_how(array $theirs, array $why): void
    {
        $rows = $this->match(
            [$this->row(name: 'INV/2026/0041', total: '1200')],
            [$this->row(...['reference' => 'INV/2026/0041', 'total' => '1200', ...$theirs])],
        );

        self::assertCount(1, $rows);
        self::assertSame($why, $rows[0]['why']);
    }

    #[Test]
    public function one_amount_within_a_few_days_is_likely_only_when_nothing_else_could_be_meant(): void
    {
        $alone = $this->match([$this->row(total: '500')], [$this->row(total: '500.000', on: '2026-11-18')]);

        self::assertSame([IntercompanyMatching::BY_AMOUNT], array_column($alone, 'basis'));

        // Two rents of one amount in a week. Which is which is a question for a person.
        $two = $this->match(
            [$this->row(total: '500'), $this->row(total: '500', on: '2026-11-12')],
            [$this->row(total: '500', on: '2026-11-11')],
        );

        self::assertSame([null, null, null], array_column($two, 'basis'));
        self::assertSame([['several_could_be_it']], array_values(array_unique(array_column($two, 'why'), SORT_REGULAR)));

        $far = $this->match([$this->row(total: '500')], [$this->row(total: '500', on: '2026-11-21')]);

        self::assertSame([['not_found_on_the_other_side'], ['not_found_on_this_side']], array_column($far, 'why'));
    }

    #[Test]
    public function a_credit_note_is_never_the_other_end_of_an_invoice(): void
    {
        $rows = $this->match([$this->row(total: '500')], [$this->row(total: '500', reverses: true)]);

        self::assertSame([null, null], array_column($rows, 'basis'));
    }

    #[Test]
    public function what_a_person_paired_comes_before_what_a_reference_says(): void
    {
        $ours = [$this->row(name: 'INV/0001', total: '10'), $this->row(name: 'INV/0002', total: '20')];
        $theirs = [$this->row(reference: 'INV/0001', total: '10'), $this->row(name: 'BILL/9', total: '99')];

        $rows = $this->match($ours, $theirs, [[$ours[0]['key'], $theirs[1]['key'], 5]]);

        self::assertSame([IntercompanyMatching::BY_A_PERSON, 5, ['the_amounts_differ']], [$rows[0]['basis'], $rows[0]['link_id'], $rows[0]['why']]);
        self::assertSame([null, null], array_column(array_slice($rows, 1), 'basis'));
    }

    #[Test]
    public function a_short_word_both_quote_is_not_a_reference(): void
    {
        $rows = $this->match([$this->row(reference: 'adv', total: '10')], [$this->row(reference: 'ADV', total: '90')]);

        self::assertSame([null, null], array_column($rows, 'basis'));
    }

    #[Test]
    public function a_row_of_another_period_is_there_only_to_explain_one_of_this_period(): void
    {
        $rows = $this->match(
            [$this->row(name: 'INV/0001', total: '10', on: '2026-08-30'), $this->row(name: 'INV/0002', total: '20', state: 'draft')],
            [$this->row(total: '77', on: '2027-01-15')],
        );

        self::assertSame([], $rows);
    }

    /**
     * Whatever the two ledgers hold, nothing posted is lost or counted twice, and the difference is
     * made up of exactly what is alone on each side and what the pairs disagree by.
     */
    #[Test]
    public function the_difference_is_always_what_the_rows_say_it_is(): void
    {
        mt_srand(20261222);

        for ($round = 0; $round < 200; $round++) {
            $books = [];

            foreach (['ours', 'theirs'] as $side) {
                $books[$side] = array_map(fn (): array => $this->row(
                    name: 'DOC/'.str_pad((string) mt_rand(1, 9), 4, '0', STR_PAD_LEFT),
                    reference: mt_rand(0, 1) === 1 ? 'DOC/'.str_pad((string) mt_rand(1, 9), 4, '0', STR_PAD_LEFT) : null,
                    total: (string) (mt_rand(1, 6) * 100).'.125',
                    on: '2026-'.mt_rand(9, 12).'-'.str_pad((string) mt_rand(1, 28), 2, '0', STR_PAD_LEFT),
                    state: ['posted', 'posted', 'posted', 'draft', 'cancelled'][mt_rand(0, 4)],
                    reverses: mt_rand(0, 5) === 0,
                ), range(1, mt_rand(1, 12)));
            }

            $books = array_map(static fn (array $rows): array => array_map(static function (array $row): array {
                $row['on'] = preg_replace('/-(9)-/', '-09-', $row['on']);

                return $row;
            }, $rows), $books);

            $rows = $this->match($books['ours'], $books['theirs']);
            $seen = ['ours' => [], 'theirs' => []];
            $difference = BigDecimal::zero();

            foreach ($rows as $row) {
                foreach (['ours' => 1, 'theirs' => -1] as $side => $sign) {
                    if (IntercompanyMatching::counts($row[$side], '2026-10-01', '2026-12-31')) {
                        $seen[$side][] = $row[$side]['key'];
                        $difference = $difference->plus($this->signed($row[$side])->multipliedBy($sign));
                    }
                }

                if ($row['ours'] === null || $row['theirs'] === null) {
                    self::assertNotSame([], $row['why'], 'a row with nothing opposite says why');
                }
            }

            $expected = BigDecimal::zero();

            foreach (['ours' => 1, 'theirs' => -1] as $side => $sign) {
                $posted = array_filter($books[$side], static fn (array $row): bool => IntercompanyMatching::counts($row, '2026-10-01', '2026-12-31'));
                $keys = array_column($posted, 'key');
                sort($keys);
                sort($seen[$side]);

                self::assertSame($keys, $seen[$side], 'every posted row is there once');

                foreach ($posted as $row) {
                    $expected = $expected->plus($this->signed($row)->multipliedBy($sign));
                }
            }

            self::assertTrue($expected->isEqualTo($difference));
        }
    }

    /** @param  array<string, mixed>  $row */
    private function signed(array $row): BigDecimal
    {
        $amount = BigDecimal::of($row['total']);

        return $row['reverses'] ? $amount->negated() : $amount;
    }

    /**
     * @param  list<array<string, mixed>>  $ours
     * @param  list<array<string, mixed>>  $theirs
     * @param  list<array{0: string, 1: string, 2: int}>  $links
     * @return list<array<string, mixed>>
     */
    private function match(array $ours, array $theirs, array $links = []): array
    {
        return IntercompanyMatching::of($ours, $theirs, $links, '2026-10-01', '2026-12-31');
    }

    /** @return array<string, mixed> */
    private function row(
        ?string $name = null,
        ?string $reference = null,
        string $total = '100',
        ?string $untaxed = null,
        string $on = '2026-11-10',
        string $state = 'posted',
        string $currency = 'KWD',
        bool $reverses = false,
    ): array {
        $id = ++$this->id;

        return [
            'key' => 'document:'.$id, 'id' => $id, 'what' => 'document', 'name' => $name ?? 'ROW/'.$id, 'reference' => $reference,
            'on' => $on, 'state' => $state, 'reverses' => $reverses, 'currency' => $currency, 'total' => $total, 'untaxed' => $untaxed ?? $total,
        ];
    }
}
