<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\BalanceChain;
use App\Domain\Money\Money;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A balance worked out from an opening balance is never surer than that opening balance. */
final class BalanceChainTest extends TestCase
{
    #[Test]
    public function every_balance_after_an_estimated_opening_is_an_estimate_for_the_same_reason(): void
    {
        $chain = new BalanceChain(
            Metric::estimated(Money::of('100', 'KWD'), 'One account was never read.', basisAr: 'لم يُقرأ حساب واحد قط.'),
            'KWD',
        );
        $july = $chain->step('2026-07-01', $this->amount('40'), $this->amount('10'));

        foreach (['opening' => $july['opening'], 'closing' => $july['closing'], 'last' => $chain->closing(), 'lowest' => $chain->minimum()] as $name => $balance) {
            self::assertTrue($balance->isEstimated(), "The {$name} balance is surer than the one it was worked out from.");
            self::assertSame('One account was never read.', $balance->basisIn('en'));
            self::assertSame('لم يُقرأ حساب واحد قط.', $balance->basisIn('ar'));
        }

        self::assertSame('130.000', $chain->closing()->decimal());
    }

    #[Test]
    public function a_measured_opening_leaves_the_balances_measured_and_an_absent_one_leaves_none(): void
    {
        $measured = new BalanceChain($this->amount('100'), 'KWD');
        $absent = new BalanceChain(Metric::unavailable(Unavailable::NEVER_SYNCED), 'KWD');

        self::assertSame('ok', $measured->step('2026-07-01', $this->amount('40'), $this->amount('10'))['closing']->state);
        self::assertSame(Unavailable::NEVER_SYNCED, $absent->step('2026-07-01', $this->amount('40'), $this->amount('10'))['closing']->reason);
    }

    private function amount(string $value): Metric
    {
        return Metric::ok(Money::of($value, 'KWD'));
    }
}
