<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Operations\Views\OfWork;
use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;

/** What the views of what is improved and what is missing have in common, on the ground the views of work stand on. */
trait OfWorth
{
    use OfWork;

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_assure.'.$what, $with);
    }

    /** The one that was asked for, or that of the first company. */
    private static function currency(Ask $ask): string
    {
        $companies = self::companies($ask);

        return $ask->currency ?? app(InOneCurrency::class)->ofTheCompany(reset($companies));
    }

    /**
     * Amounts of several currencies in one, by the rates of each company's own books. One that cannot be turned leaves no sum.
     *
     * @param  list<object{company: int, currency: string}>  $some
     * @param  array<int, LegalEntity>  $companies
     */
    private static function sum(array $some, string $amount, array $companies, string $currency, string $day): Metric
    {
        $sum = BigDecimal::zero();

        foreach ($some as $one) {
            $money = app(InOneCurrency::class)->of($companies[(int) $one->company], Metric::ok(Money::fromDatabase((string) $one->{$amount}, $one->currency)), $currency, $day)['amount']->money();

            if ($money === null) {
                return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
            }

            $sum = $sum->plus($money->amount);
        }

        return Metric::ok(Money::fromDatabase((string) $sum, $currency));
    }
}
