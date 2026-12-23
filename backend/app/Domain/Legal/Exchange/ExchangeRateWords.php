<?php

declare(strict_types=1);

namespace App\Domain\Legal\Exchange;

use App\Domain\Support\PeriodName;
use App\Models\LegalExchangeRate;

/** A published exchange rate the way it was printed, with the days it holds for, in both languages. */
final class ExchangeRateWords
{
    /**
     * @param  array<string, mixed>  $rate  {@see LegalExchangeRate::printed()}
     * @return array{en: string, ar: string}
     */
    public static function of(array $rate): array
    {
        $said = [];
        $oneDay = $rate['holds_from'] === $rate['holds_to'];

        foreach (['en', 'ar'] as $language) {
            $said[$language] = (string) __('legal_exchange.'.($oneDay ? 'rate_on' : 'rate_over'), [
                'of' => $rate['of_amount'].' '.$rate['of_currency'],
                'in' => $rate['in_amount'].' '.$rate['in_currency'],
                'from' => PeriodName::day((string) $rate['holds_from'], $language),
                'to' => PeriodName::day((string) $rate['holds_to'], $language),
            ], $language);
        }

        return $said;
    }

    /**
     * Why a list was not kept or not put in use, naming the currencies and the day where there is one.
     *
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function problems(array $problems): array
    {
        $said = [];

        foreach (array_unique($problems) as $problem) {
            [$key, $about] = array_pad(explode(':', $problem, 2), 2, '');
            [$pair, $day] = array_pad(explode(' ', $about, 2), 2, '');
            $sentence = ['code' => $problem];

            foreach (['en', 'ar'] as $language) {
                $sentence[$language] = (string) __('legal_exchange.problems.'.$key, [
                    'pair' => str_replace('/', $language === 'ar' ? ' و' : ' and ', $pair),
                    'day' => $day === '' ? '' : PeriodName::day($day, $language),
                ], $language);
            }

            if ($sentence['en'] !== 'legal_exchange.problems.'.$key) {
                $said[] = $sentence;
            }
        }

        return $said;
    }
}
