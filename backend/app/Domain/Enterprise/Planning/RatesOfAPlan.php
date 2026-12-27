<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\EntityClock;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\Versions\PlanSubject;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\LegalEntity;

/** The rates a plan is made with: what one unit of each currency the figure came in lately is in the currency of the plan. */
final readonly class RatesOfAPlan
{
    private const MOST = 8;

    public function __construct(private FigureNow $figures, private CurrencyConverter $rates, private EntityClock $clock) {}

    /** @return array<string, string> */
    public function of(PlanSubject $subject, string $currency): array
    {
        if (! BudgetMeasure::definition($subject->measure)->supportsDimension('currency')) {
            return [];
        }

        $today = $this->clock->today(LegalEntity::query()->withoutGlobalScopes()->findOrFail($subject->entity));
        $rows = $this->figures->run($subject->entity, ['metrics' => [$subject->measure], 'dimensions' => ['currency'], 'filters' => $subject->filters(), 'limit' => self::MOST, 'totals' => false], $today->subYear()->toDateString(), $today->toDateString(), $currency)->rows;
        $found = [];

        foreach ($rows as $row) {
            $from = trim((string) ($row->keys['currency'] ?? ''));

            if (preg_match('/^[A-Z]{3}$/', $from) !== 1 || $from === $currency) {
                continue;
            }

            try {
                $found[$from] = (string) $this->rates->convert(Money::of('1', $from), $currency, $today, $subject->company)->amount->strippedOfTrailingZeros();
            } catch (MissingExchangeRateException) {
                // Without a rate of the plan the part of a difference that comes from it stays unknown, and is told so.
            }
        }

        ksort($found);

        return $found;
    }
}
