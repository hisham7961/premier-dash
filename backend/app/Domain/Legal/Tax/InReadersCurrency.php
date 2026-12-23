<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What a tax figure comes to in the currency its reader works in.
 *
 * Only for reading. Every tax is worked out, compared and kept in the currency its law or its books
 * name, and nothing here goes back into one of them.
 */
final readonly class InReadersCurrency
{
    public function __construct(private CurrencyConverter $converter) {}

    /**
     * The figures that are in another currency than the reader's, each brought into it at the rate
     * these books hold for the last day of the period. An entity's own books hold none, and are read at
     * the rates its companies on Odoo share.
     *
     * @param  array<string, Metric|null>  $figures
     * @return array{currency: string, on: string, figures: array<string, Metric>}|null null where nothing needs it
     */
    public function of(array $figures, string $currency, string $on, Company|LegalEntity $book): ?array
    {
        $currency = strtoupper($currency);
        $shown = [];

        foreach ($figures as $key => $figure) {
            $money = $figure?->money();

            if ($money !== null && $money->currency !== $currency) {
                $shown[$key] = $this->one($figure, $currency, $on, $book);
            }
        }

        return $shown === [] ? null : ['currency' => $currency, 'on' => $on, 'figures' => $shown];
    }

    private function one(Metric $figure, string $currency, string $on, Company|LegalEntity $book): Metric
    {
        try {
            // Through the currency these books are kept in, which is what the converter reads of them.
            $converted = $this->converter->convert($figure->money(), $currency, CarbonImmutable::parse($on), Book::of($book)->companyId);
        } catch (MissingExchangeRateException $missing) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'These books hold no exchange rate between '.$figure->money()->currency.' and '.$currency.' for '.PeriodName::day($on, 'en').'.',
                [],
                'لا تحمل هذه الدفاتر سعر صرف بين '.$figure->money()->currency.' و'.$currency.' ليوم '.PeriodName::day($on, 'ar').'.',
            );
        }

        return Metric::estimated(
            $converted,
            'For reading only, at the exchange rate of '.PeriodName::day($on, 'en').'.',
            [],
            'للاطلاع فقط، بسعر صرف يوم '.PeriodName::day($on, 'ar').'.',
        );
    }
}
