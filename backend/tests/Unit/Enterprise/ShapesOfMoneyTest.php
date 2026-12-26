<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise;

use App\Domain\Connect\Adapters\Shapes\Amounts;
use App\Domain\Connect\Adapters\Shapes\Holdings;
use App\Domain\Connect\Adapters\Shapes\MyFatoorah;
use App\Domain\Connect\Adapters\Shapes\PayoutSums;
use App\Domain\Connect\Adapters\Shapes\Tabby;
use App\Domain\Connect\Adapters\Shapes\Tamara;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What payment companies say in words of their own, before it is anybody's figure. */
final class ShapesOfMoneyTest extends TestCase
{
    /** @return array<string, array{0: mixed, 1: mixed, 2: ?int, 3: ?string}> */
    public static function smallest(): array
    {
        return [
            'two places' => [1050, 'usd', null, '10.50'], 'three places' => [1050, 'KWD', null, '1.050'], 'none' => [1050, 'JPY', null, '1050'],
            'as the provider counts it' => [1000, 'ISK', 2, '10.00'], 'what went back' => [-5, 'USD', null, '-0.05'],
            'a fraction of the smallest' => ['10.5', 'USD', null, null], 'no currency' => [1050, null, null, null], 'nothing' => [null, 'USD', null, null], 'a number with a comma lost' => [10.5, 'USD', null, null],
        ];
    }

    #[Test]
    #[DataProvider('smallest')]
    public function an_amount_in_the_smallest_unit_is_read_by_its_currency_or_not_at_all(mixed $given, mixed $currency, ?int $places, ?string $wanted): void
    {
        self::assertSame($wanted, Amounts::ofSmallest($given, $currency, $places));
    }

    #[Test]
    public function a_sum_with_one_part_missing_is_no_sum(): void
    {
        self::assertSame('0.30', Amounts::sum(['0.10', '0.20']));
        self::assertNull(Amounts::sum(['0.10', null]));
        self::assertNull(Amounts::less('1', null));
        self::assertSame(-1, Amounts::compare('9.5', '10'));
    }

    #[Test]
    public function a_payout_is_summed_up_only_where_all_of_it_is_told_in_one_currency(): void
    {
        $one = static fn (string $kind, ?string $amount, ?string $fee = null, string $currency = 'USD'): array => ['kind' => $kind, 'amount' => $amount, 'fee' => $fee, 'currency' => $currency, 'on' => '2026-12-24'];
        $sums = PayoutSums::of([$one('charge', '100.00', '3.00'), $one('refund', '-20.00', '-0.50'), $one('fee', '-1.00'), $one('reserve', '-10.00'), $one('release', '5.00'), $one('dispute', '-7.00')]);

        self::assertSame(['100.00', '3.50', '20.00', '10.00', '5.00', '-7.00'], array_values(array_intersect_key($sums, array_flip(['@gross', '@fees', '@refunds', '@held_back', '@released', '@other']))));
        // Gross less all that was taken from it is what is paid out: 100 - 3.50 - 20 - 10 + 5 - 7.
        self::assertSame('64.50', Amounts::sum(['100.00', '-3.50', '-20.00', '-10.00', '5.00', '-7.00']));
        self::assertSame(['@from', '@to'], array_keys(PayoutSums::of([$one('charge', null)])));
        self::assertSame([], PayoutSums::of([$one('charge', '1'), $one('charge', '1', null, 'EUR')]));
        self::assertSame([], PayoutSums::of([]));
    }

    #[Test]
    public function a_customer_of_whom_only_the_code_of_the_country_is_told_is_nobody(): void
    {
        $told = static fn (string $mobile, string $mail = ''): mixed => (new MyFatoorah)->shape('charges', ['Amount' => ['BaseCurrency' => 'KWD'], 'Transactions' => [['Status' => 'FAILED']], 'Customer' => ['Mobile' => $mobile, 'Email' => $mail]])[0]['@who'];

        self::assertNull($told('+965'));
        self::assertNull($told(''));
        self::assertSame('+96550000000', $told('+96550000000'));
        self::assertSame('a@shop.example', $told('+965', 'a@shop.example'));
    }

    #[Test]
    public function an_invoice_nobody_tried_to_pay_is_no_payment_and_one_told_in_another_shape_is_handed_on_to_be_refused(): void
    {
        self::assertSame([], (new MyFatoorah)->shape('charges', ['Amount' => ['BaseCurrency' => 'KWD'], 'Transactions' => []]));
        self::assertSame([['Something' => 'else']], (new MyFatoorah)->shape('charges', ['Something' => 'else']));
        self::assertSame([['something' => 'else']], (new Tabby)->shape('refunds', ['something' => 'else']));
    }

    #[Test]
    public function a_capture_without_an_amount_leaves_open_what_was_captured(): void
    {
        [$row] = (new Tabby)->shape('charges', ['id' => 'p', 'amount' => '10', 'status' => 'CLOSED', 'captures' => [['id' => 'c', 'amount' => '4'], ['id' => 'd']]]);

        self::assertNull($row['@captured']);
        self::assertSame('partly_captured', $row['@state']);
    }

    #[Test]
    public function a_claim_that_was_settled_in_part_goes_on(): void
    {
        $state = static fn (array $told): mixed => (new Tamara)->shape('disputes', $told)[0]['@state'];

        self::assertSame('under_review', $state(['claim_status' => 'under_review', 'sub_status' => 'refunded_from_merchant']));
        self::assertSame('refunded_from_merchant', $state(['claim_status' => 'closed', 'sub_status' => 'refunded_from_merchant']));
        self::assertSame('closed', $state(['claim_status' => 'closed', 'sub_status' => '']));
    }

    #[Test]
    public function a_balance_that_is_not_told_is_no_nought(): void
    {
        $shape = new Holdings(['available' => 'free', 'booked' => 'all']);

        self::assertSame([['@kind' => 'booked', '@amount' => 0]], array_map(static fn (array $one): array => array_intersect_key($one, ['@kind' => 1, '@amount' => 1]), $shape->shape('balances', ['all' => 0, 'free' => null])));
        self::assertSame([['id' => 1]], $shape->shape('movements', ['id' => 1]));
    }
}
