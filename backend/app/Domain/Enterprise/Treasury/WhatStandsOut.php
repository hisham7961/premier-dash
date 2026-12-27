<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\MoneyAnomalies\FeeRate;
use App\Domain\Intelligence\MoneyAnomalies\MoneyAnomalies;
use App\Domain\Intelligence\MoneyAnomalies\Question;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Strategy\Said;
use App\Domain\Support\Figures;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** The questions about the money of some companies that somebody should look at, out of what their banks and payers told. */
final readonly class WhatStandsOut
{
    public function __construct(private Movements $movements, private FigureNow $figures) {}

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, object>  $banks  as `Holdings::banks` gives them
     * @param  array<int, string>  $today
     * @return array{questions: list<Question>, is_all: bool}
     */
    public function in(array $companies, array $banks, DateRange $days, array $today): array
    {
        $questions = [];
        $isAll = true;

        foreach ($companies as $id => $company) {
            $its = array_filter($banks, static fn (object $one): bool => (int) $one->legal_entity_id === $id);
            ['moved' => $moved, 'closing' => $closing, 'is_all' => $whole] = $this->movements->toLookAt([$id], $its, CarbonImmutable::parse($days->startDate())->subDays(MoneyAnomalies::LOOKS_BACK)->toDateString(), $days->endDate());
            $steps = MoneyAnomalies::steps($closing, $moved);
            array_push($questions, ...MoneyAnomalies::in($moved, $steps, [], $days->startDate(), $today[$id]));
            $isAll = $isAll && $whole;
        }

        $order = array_flip(MoneyAnomalies::KINDS);
        $questions = array_values(array_filter($questions, static fn (Question $one): bool => $one->day >= $days->startDate()));
        usort($questions, static fn (Question $one, Question $other): int => [$order[$one->kind], $other->day, $one->key] <=> [$order[$other->kind], $one->day, $other->key]);

        return ['questions' => $questions, 'is_all' => $isAll];
    }

    /**
     * What each payment company keeps of every hundred, held against as many days before.
     *
     * @return list<Question>
     */
    public function atThePayers(LegalEntity $company, DateRange $days, string $today): array
    {
        $told = fn (DateRange $in): array => array_column(array_map(static fn (ResultRow $one): array => ['source' => (int) ($one->keys['source'] ?? 0), 'rate' => $one->metrics['payment_fee_rate'] ?? null, 'count' => $one->metrics['payments_taken'] ?? null],
            $this->figures->run((int) $company->id, ['metrics' => ['payment_fee_rate', 'payments_taken'], 'dimensions' => ['source'], 'limit' => 50, 'totals' => false], $in->startDate(), $in->endDate(), FigureNow::currencyOf($company))->rows), null, 'source');
        $before = $told($days->previous());
        $none = Metric::unavailable(Unavailable::NO_ACTIVITY);
        $rates = array_map(static fn (array $one): FeeRate => new FeeRate($one['source'], $days->endDate(), $one['rate'] ?? $none, $before[$one['source']]['rate'] ?? $none, self::number($one['count']), self::number($before[$one['source']]['count'] ?? null)), array_values($told($days)));

        return MoneyAnomalies::in([], [], $rates, $days->startDate(), $today);
    }

    /** A question in words. What else explains it stands in the same sentence, and it says of nobody that they did wrong. */
    public static function said(Question $one, LegalEntity $company, string $account): Said
    {
        $money = $one->amount?->money();

        return Said::of('enterprise_treasury.asks.'.$one->kind, $one->with + [
            'amount' => $money === null ? '' : (string) Figures::money($money->abs()->amount, $money->currency), 'day' => $one->day, 'account' => $account, 'company' => ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')],
        ]);
    }

    /** One movement opens its own way, several open the list they stand in. */
    public static function link(Question $one, int $company): string
    {
        return '/enterprise/treasury/accounts?entity='.$company.'&account='.$one->source.($one->movements === [] ? '' : '&movement='.$one->movements[0]);
    }

    private static function number(?Metric $one): int
    {
        return (int) $one?->decimal();
    }
}
